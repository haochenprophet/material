<?php
declare(strict_types=1);

/** 替代料推荐反馈：有用/无用，参与后续排序。 */
final class LegacyAlternativeFeedbackService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function record(string $sourcePart, string $candidatePart, bool $useful, array $viewer): void
    {
        if (Auth::user() === null && (int) ($viewer['id'] ?? 0) < 1) { throw new RuntimeException('需要登录后反馈'); }
        $sourcePart = trim($sourcePart); $candidatePart = trim($candidatePart);
        if ($sourcePart === '' || $candidatePart === '') { throw new InvalidArgumentException('料号不能为空'); }
        $this->pdo->prepare('INSERT INTO sc_legacy_alternative_feedback (source_part,candidate_part,useful,actor_id,created_at) VALUES (?,?,?,?,?)')
            ->execute([$sourcePart, $candidatePart, $useful ? 1 : 0, (int) ($viewer['id'] ?? 0), date('Y-m-d H:i:s')]);
    }

    /** @param array<int,string> $candidates @return array<string,int> */
    public function scores(string $sourcePart, array $candidates): array
    {
        if ($candidates === []) { return []; }
        try {
            $placeholders = implode(',', array_fill(0, count($candidates), '?'));
            $stmt = $this->pdo->prepare('SELECT candidate_part,SUM(CASE WHEN useful=1 THEN 1 ELSE -1 END) net FROM sc_legacy_alternative_feedback WHERE source_part=? AND candidate_part IN (' . $placeholders . ') GROUP BY candidate_part');
            $stmt->execute(array_merge([$sourcePart], $candidates));
            $out = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) { $out[(string) $row['candidate_part']] = (int) $row['net']; }
            return $out;
        } catch (Throwable) {
            return [];
        }
    }

    /** @return array<string,mixed> */
    public function stats(string $sourcePart): array
    {
        $out = ['useful' => 0, 'useless' => 0, 'top' => []];
        try {
            $stmt = $this->pdo->prepare('SELECT SUM(CASE WHEN useful=1 THEN 1 ELSE 0 END) useful,SUM(CASE WHEN useful=0 THEN 1 ELSE 0 END) useless FROM sc_legacy_alternative_feedback WHERE source_part=?');
            $stmt->execute([$sourcePart]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $out['useful'] = (int) ($row['useful'] ?? 0); $out['useless'] = (int) ($row['useless'] ?? 0);
            $stmt = $this->pdo->prepare('SELECT candidate_part,SUM(CASE WHEN useful=1 THEN 1 ELSE -1 END) net FROM sc_legacy_alternative_feedback WHERE source_part=? GROUP BY candidate_part ORDER BY net DESC LIMIT 3');
            $stmt->execute([$sourcePart]);
            $out['top'] = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {}
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    public function top(int $limit = 50): array
    {
        try {
            return $this->pdo->query('SELECT source_part,candidate_part,SUM(CASE WHEN useful=1 THEN 1 ELSE 0 END) useful,SUM(CASE WHEN useful=0 THEN 1 ELSE 0 END) useless,SUM(CASE WHEN useful=1 THEN 1 ELSE -1 END) net FROM sc_legacy_alternative_feedback GROUP BY source_part,candidate_part ORDER BY net DESC, useful DESC LIMIT ' . max(1, min(200, $limit)))->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            return [];
        }
    }
}
