<?php
declare(strict_types=1);

/** 需求文档导入质量报表：只读聚合，不修改任何批次。 */
final class DemandImportAnalyticsService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string,mixed> */
    public function summary(int $ownerId = 0, int $days = 30): array
    {
        $out = ['batches' => 0, 'rows' => 0, 'groups' => 0, 'created' => 0, 'duplicates' => 0, 'failed' => 0, 'error_rate' => 0.0, 'top_errors' => []];
        try {
            $since = date('Y-m-d H:i:s', time() - max(1, $days) * 86400);
            $sql = 'SELECT COUNT(*) AS batches,COALESCE(SUM(total_rows),0) AS rows,COALESCE(SUM(groups_created),0) AS created,COALESCE(SUM(groups_duplicate),0) AS duplicates,COALESCE(SUM(groups_failed),0) AS failed FROM sc_demand_import_batch WHERE created_at>=?';
            $args = [$since];
            if ($ownerId > 0) { $sql .= ' AND owner_id=?'; $args[] = $ownerId; }
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($args);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $out['batches'] = (int) ($row['batches'] ?? 0);
            $out['rows'] = (int) ($row['rows'] ?? 0);
            $out['created'] = (int) ($row['created'] ?? 0);
            $out['duplicates'] = (int) ($row['duplicates'] ?? 0);
            $out['failed'] = (int) ($row['failed'] ?? 0);
            $out['groups'] = $out['created'] + $out['duplicates'] + $out['failed'];
            $out['error_rate'] = $out['groups'] > 0 ? round($out['failed'] / $out['groups'] * 100, 1) : 0.0;
            $sql = 'SELECT errors_json FROM sc_demand_import_batch WHERE created_at>=?';
            $args = [$since];
            if ($ownerId > 0) { $sql .= ' AND owner_id=?'; $args[] = $ownerId; }
            $sql .= ' ORDER BY id DESC LIMIT 200';
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($args);
            $counts = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $batchRow) {
                $errors = json_decode((string) ($batchRow['errors_json'] ?? '[]'), true);
                if (!is_array($errors)) { continue; }
                foreach ($errors as $error) {
                    $text = trim((string) $error);
                    if ($text === '') { continue; }
                    $key = mb_substr($text, 0, 160);
                    $counts[$key] = ($counts[$key] ?? 0) + 1;
                }
            }
            arsort($counts);
            $i = 0;
            foreach ($counts as $text => $hits) {
                $out['top_errors'][] = ['message' => $text, 'hits' => $hits];
                if (++$i >= 10) { break; }
            }
        } catch (Throwable) {
            // 表未就绪时返回空报表。
        }
        return $out;
    }
}
