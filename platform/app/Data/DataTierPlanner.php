<?php
declare(strict_types=1);

/** Read-only hot/warm/cold tier classification. */
final class DataTierPlanner
{
    private const ALLOWED = [
        'sales_order' => 'created_at',
        'payment' => 'created_at',
        'stock_txn' => 'occurred_at',
        'sc_project_event' => 'event_at',
        'integration_outbox' => 'created_at',
    ];

    public function __construct(private readonly PDO $pdo, private readonly int $hotDays = 30, private readonly int $warmDays = 365)
    {
        if ($hotDays < 1 || $warmDays <= $hotDays) { throw new InvalidArgumentException('分层天数非法'); }
    }

    /** @return array<string,mixed> */
    public function classify(string $table, string $now): array
    {
        if (!isset(self::ALLOWED[$table])) { throw new InvalidArgumentException('不允许分层的表'); }
        $ts = strtotime($now);
        if ($ts === false) { throw new InvalidArgumentException('now 时间格式非法'); }
        $now = date('Y-m-d H:i:s', $ts);
        $col = self::ALLOWED[$table];
        $hot = date('Y-m-d H:i:s', strtotime($now . ' -' . $this->hotDays . ' days'));
        $warm = date('Y-m-d H:i:s', strtotime($now . ' -' . $this->warmDays . ' days'));
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM {$table} WHERE {$col} >= ?");
        $stmt->execute([$hot]); $hotCount = (int) $stmt->fetchColumn();
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM {$table} WHERE {$col} < ? AND {$col} >= ?");
        $stmt->execute([$hot, $warm]); $warmCount = (int) $stmt->fetchColumn();
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM {$table} WHERE {$col} < ?");
        $stmt->execute([$warm]); $coldCount = (int) $stmt->fetchColumn();
        $stmt = $this->pdo->query("SELECT COUNT(*) FROM {$table}"); $total = (int) $stmt->fetchColumn();
        return [
            'table' => $table, 'date_column' => $col,
            'hot_days' => $this->hotDays, 'warm_days' => $this->warmDays,
            'hot_rows' => $hotCount, 'warm_rows' => $warmCount, 'cold_rows' => $coldCount,
            'total_rows' => $total,
            'policy' => $coldCount > 0 ? '冷数据可归档/只读；热数据保留在主库' : '无需分层',
            'executed' => false,
        ];
    }

    /** @return array<int,array<string,mixed>> */
    public function classifyAll(string $now): array
    {
        $out = [];
        foreach (array_keys(self::ALLOWED) as $table) {
            try { $out[] = $this->classify($table, $now); } catch (Throwable $e) { $out[] = ['table' => $table, 'error' => $e->getMessage()]; }
        }
        return $out;
    }
}
