<?php
declare(strict_types=1);

/** 需求模板：保存常用采购需求，复制/复用。 */
final class PdoDemandTemplateRepository
{
    public const TABLE = 'sc_demand_template';

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param array<int,array<string,mixed>> $lines
     * @return array<string,mixed>
     */
    public function save(int $ownerId, string $name, array $input, array $lines): array
    {
        if ($ownerId < 1) { throw new InvalidArgumentException('模板归属用户非法'); }
        $name = mb_substr(trim($name), 0, 120);
        if ($name === '') { throw new InvalidArgumentException('模板名称不能为空'); }
        $title = mb_substr(trim((string) ($input['title'] ?? '')), 0, 160);
        $spec = trim((string) ($input['spec'] ?? ''));
        if (RichText::isRich($spec)) { $spec = RichText::sanitize($spec, 8000); }
        $quality = trim((string) ($input['quality_requirements'] ?? ''));
        if (RichText::isRich($quality)) { $quality = RichText::sanitize($quality, 4000); }
        if ($title === '' || RichText::plainText($spec) === '' || RichText::plainText($quality) === '' || $lines === []) {
            throw new InvalidArgumentException('模板需要标题、规格、品质要求和至少一行物料');
        }
        $now = date('Y-m-d H:i:s');
        $this->pdo->prepare('INSERT INTO ' . self::TABLE . ' (owner_id,name,title,category_key,spec_text,quality_requirements,package_price,currency,lines_json,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$ownerId, $name, $title, mb_substr(trim((string) ($input['category_key'] ?? '')), 0, 60), $spec, $quality, max(0, (float) ($input['package_price'] ?? 0)), strtoupper(substr(trim((string) ($input['currency'] ?? 'CNY')), 0, 3)), json_encode($lines, JSON_UNESCAPED_UNICODE), $now, $now]);
        $id = (int) $this->pdo->lastInsertId();
        return $this->find($id, $ownerId) ?? ['id' => $id, 'name' => $name];
    }

    /** @return array<string,mixed>|null */
    public function find(int $id, int $ownerId): ?array
    {
        if ($id < 1 || $ownerId < 1) { return null; }
        $stmt = $this->pdo->prepare('SELECT * FROM ' . self::TABLE . ' WHERE id=? AND owner_id=? LIMIT 1');
        $stmt->execute([$id, $ownerId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->cast($row) : null;
    }

    /** @return array<int,array<string,mixed>> */
    public function listFor(int $ownerId, int $limit = 20): array
    {
        if ($ownerId < 1) { return []; }
        $limit = max(1, min(50, $limit));
        $stmt = $this->pdo->prepare('SELECT * FROM ' . self::TABLE . ' WHERE owner_id=? ORDER BY id DESC LIMIT ' . $limit);
        $stmt->execute([$ownerId]);
        return array_map([$this, 'cast'], $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function cast(array $row): array
    {
        $lines = json_decode((string) ($row['lines_json'] ?? '[]'), true);
        return [
            'id' => (int) ($row['id'] ?? 0), 'owner_id' => (int) ($row['owner_id'] ?? 0),
            'name' => (string) ($row['name'] ?? ''), 'title' => (string) ($row['title'] ?? ''),
            'category_key' => (string) ($row['category_key'] ?? ''),
            'spec' => (string) ($row['spec_text'] ?? ''), 'quality_requirements' => (string) ($row['quality_requirements'] ?? ''),
            'package_price' => (float) ($row['package_price'] ?? 0), 'currency' => (string) ($row['currency'] ?? 'CNY'),
            'lines' => is_array($lines) ? $lines : [], 'created_at' => (string) ($row['created_at'] ?? ''),
        ];
    }
}
