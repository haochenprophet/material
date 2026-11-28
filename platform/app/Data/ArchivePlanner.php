<?php
declare(strict_types=1);

/**
 * Read-only archive/partition planner.
 * 只生成计划与 SQL，不执行 DELETE/INSERT/MOVE；删除仍需人工确认。
 */
final class ArchivePlanner
{
    private const ALLOWED = [
        'sales_order' => 'created_at',
        'payment' => 'created_at',
        'stock_txn' => 'occurred_at',
        'sc_project_event' => 'event_at',
        'integration_outbox' => 'created_at',
    ];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string,mixed> */
    public function plan(string $table, string $cutoff, int $retentionDays = 365): array
    {
        if (!isset(self::ALLOWED[$table])) { throw new InvalidArgumentException('不允许归档该表'); }
        if ($retentionDays < 1) { throw new InvalidArgumentException('保留天数非法'); }
        $cutoffTs = strtotime($cutoff);
        if ($cutoffTs === false) { throw new InvalidArgumentException('归档截止时间格式非法'); }
        $cutoff = date('Y-m-d H:i:s', $cutoffTs);
        $dateCol = self::ALLOWED[$table];
        $where = "{$dateCol} < ?";
        $stmt = $this->pdo->prepare("SELECT COUNT(*) AS total, COALESCE(SUM(CASE WHEN {$dateCol} < ? THEN 1 ELSE 0 END),0) AS eligible FROM {$table}");
        $stmt->execute([$cutoff]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $eligible = (int) ($row['eligible'] ?? 0);
        $total = (int) ($row['total'] ?? 0);
        $archive = 'archive_' . $table;
        $ddl = "CREATE TABLE IF NOT EXISTS {$archive} LIKE {$table};";
        $move = "INSERT INTO {$archive} SELECT * FROM {$table} WHERE {$where};";
        $delete = "DELETE FROM {$table} WHERE {$where};";
        return [
            'table' => $table,
            'date_column' => $dateCol,
            'cutoff' => $cutoff,
            'retention_days' => $retentionDays,
            'total_rows' => $total,
            'eligible_rows' => $eligible,
            'archive_table' => $archive,
            'archive_ddl' => $ddl,
            'move_sql' => $move,
            'delete_sql' => $delete,
            'requires_human_confirmation' => true,
            'executed' => false,
        ];
    }

    /** @return array<int,array<string,mixed>> */
    public function planAll(string $cutoff, int $retentionDays = 365): array
    {
        $out = [];
        foreach (array_keys(self::ALLOWED) as $table) {
            try { $out[] = $this->plan($table, $cutoff, $retentionDays); } catch (Throwable $e) { $out[] = ['table' => $table, 'error' => $e->getMessage()]; }
        }
        return $out;
    }
}
