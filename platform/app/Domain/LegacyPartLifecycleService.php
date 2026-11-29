<?php
declare(strict_types=1);

/** 旧库料号生命周期：active/NRND/EOL 与替代料登记。 */
final class LegacyPartLifecycleService
{
    private const STATUSES = ['active', 'nrnd', 'eol', 'unknown'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @param array<int,string> $partNumbers @return array<string,array<string,mixed>> */
    public function mapFor(array $partNumbers): array
    {
        $partNumbers = array_values(array_unique(array_filter(array_map('strval', $partNumbers), static fn (string $p): bool => $p !== '')));
        if ($partNumbers === []) { return []; }
        $out = [];
        $chunks = array_chunk($partNumbers, 200);
        foreach ($chunks as $chunk) {
            try {
                $placeholders = implode(',', array_fill(0, count($chunk), '?'));
                $stmt = $this->pdo->prepare('SELECT * FROM sc_legacy_part_lifecycle WHERE part_number IN (' . $placeholders . ')');
                $stmt->execute($chunk);
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) { $out[(string) $row['part_number']] = $row; }
            } catch (Throwable) {}
        }
        return $out;
    }

    /** @return array<string,mixed> */
    public function save(string $partNumber, string $status, string $replacement, string $note, array $viewer): array
    {
        if (!in_array((string) ($viewer['role'] ?? ''), ['admin'], true)) { throw new RuntimeException('只有管理员可以维护生命周期'); }
        $partNumber = trim($partNumber);
        if ($partNumber === '') { throw new InvalidArgumentException('料号不能为空'); }
        if (!in_array($status, self::STATUSES, true)) { throw new InvalidArgumentException('生命周期状态非法'); }
        $now = date('Y-m-d H:i:s');
        $replacement = mb_substr(trim($replacement), 0, 191);
        $note = mb_substr(trim($note), 0, 500);
        try {
            $stmt = $this->pdo->prepare('SELECT id FROM sc_legacy_part_lifecycle WHERE part_number=? LIMIT 1');
            $stmt->execute([$partNumber]);
            $id = (int) ($stmt->fetchColumn() ?: 0);
            if ($id > 0) {
                $this->pdo->prepare('UPDATE sc_legacy_part_lifecycle SET lifecycle_status=?,replacement_part_no=?,note=?,updated_by=?,updated_at=? WHERE id=?')
                    ->execute([$status, $replacement, $note, (int) ($viewer['id'] ?? 0), $now, $id]);
            } else {
                $this->pdo->prepare('INSERT INTO sc_legacy_part_lifecycle (part_number,lifecycle_status,replacement_part_no,note,updated_by,created_at,updated_at) VALUES (?,?,?,?,?,?,?)')
                    ->execute([$partNumber, $status, $replacement, $note, (int) ($viewer['id'] ?? 0), $now, $now]);
            }
        } catch (Throwable $e) {
            throw new RuntimeException('生命周期保存失败：' . $e->getMessage());
        }
        return $this->mapFor([$partNumber])[$partNumber] ?? [];
    }

    public static function label(string $status): string
    {
        return match ($status) { 'active' => '在产', 'nrnd' => '不推荐新设计', 'eol' => '停产', default => '未登记' };
    }

    /** CSV：part_number,lifecycle_status,replacement_part_no,note @return array<string,mixed> */
    public function importCsv(string $csv, array $viewer): array
    {
        if (!in_array((string) ($viewer['role'] ?? ''), ['admin'], true)) { throw new RuntimeException('只有管理员可以导入生命周期'); }
        $imported = 0; $skipped = 0; $errors = [];
        $lines = preg_split('/\r\n|\r|\n/', trim($csv)) ?: [];
        foreach ($lines as $index => $line) {
            if (trim($line) === '') { continue; }
            $cols = array_map('trim', str_getcsv($line));
            if ($index === 0 && strtolower((string) ($cols[0] ?? '')) === 'part_number') { continue; }
            $part = (string) ($cols[0] ?? '');
            $status = strtolower((string) ($cols[1] ?? 'unknown'));
            if ($part === '' || !in_array($status, self::STATUSES, true)) { $skipped++; $errors[] = '第 ' . ($index + 1) . ' 行：料号或状态非法'; continue; }
            try { $this->save($part, $status, (string) ($cols[2] ?? ''), (string) ($cols[3] ?? ''), $viewer); $imported++; }
            catch (Throwable $e) { $skipped++; $errors[] = '第 ' . ($index + 1) . ' 行：' . $e->getMessage(); }
        }
        return ['imported' => $imported, 'skipped' => $skipped, 'errors' => array_slice($errors, 0, 20)];
    }
}
