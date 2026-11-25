<?php
declare(strict_types=1);

/** Read-only EXPLAIN auditor for hot queries. */
final class QueryPlanAuditor
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @param array<int,string> $queries @return array<int,array<string,mixed>> */
    public function audit(array $queries): array
    {
        $out = [];
        foreach ($queries as $sql) {
            try {
                $row = $this->pdo->query('EXPLAIN ' . $sql)->fetch(PDO::FETCH_ASSOC) ?: [];
                $type = (string) ($row['type'] ?? '');
                $key = (string) ($row['key'] ?? '');
                $detail = (string) ($row['detail'] ?? '');
                $rows = (int) ($row['rows'] ?? 0);
                $extra = (string) ($row['Extra'] ?? $detail);
                $suggest = '';
                if ($type === 'ALL' || $detail === '' && $key === '' || str_contains(strtoupper($detail), 'SCAN')) { $suggest = '检查全表扫描/增加覆盖索引'; }
                if (str_contains($extra, 'Using filesort')) { $suggest .= ($suggest ? '；' : '') . '排序可考虑索引'; }
                $out[] = ['sql' => $sql, 'type' => $type, 'key' => $key, 'rows' => $rows, 'extra' => $extra, 'suggestion' => $suggest];
            } catch (Throwable $e) {
                $out[] = ['sql' => $sql, 'error' => $e->getMessage()];
            }
        }
        return $out;
    }
}
