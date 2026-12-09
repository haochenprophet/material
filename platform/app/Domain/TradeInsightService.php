<?php
declare(strict_types=1);

/**
 * 交易洞察（脱敏聚合）：活跃买家、最近成交、近期物料统计。
 * 只输出聚合值或脱敏单号/金额区间，不输出买家、卖家、联系人、联系方式。
 */
final class TradeInsightService
{
    public function __construct(private readonly ?PDO $pdo = null)
    {
    }

    /** @return array<string,mixed> */
    public function activeBuyers(int $days = 90): array
    {
        $empty = ['days' => $days, 'buyers' => 0, 'orders' => 0, 'repeat_buyers' => 0, 'segments' => []];
        if ($this->pdo === null) { return $empty; }
        try {
            $since = max(1, min(365, $days));
            $cutoff = date('Y-m-d H:i:s', time() - $since * 86400);
            $stmt = $this->pdo->prepare("SELECT COUNT(DISTINCT COALESCE(NULLIF(buyer_org_id,0), NULLIF(buyer_user_id,0), id)) AS buyers, COUNT(*) AS orders FROM sales_order WHERE created_at >= ?");
            $stmt->execute([$cutoff]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $repeat = 0;
            $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM (SELECT COALESCE(NULLIF(buyer_org_id,0), NULLIF(buyer_user_id,0), id) AS buyer_key, COUNT(*) AS c FROM sales_order WHERE created_at >= ? GROUP BY buyer_key HAVING c > 1) t");
            $stmt->execute([$cutoff]);
            $repeat = (int) ($stmt->fetchColumn() ?: 0);
            $segments = [];
            $stmt = $this->pdo->prepare("SELECT status, COUNT(*) AS c FROM sales_order WHERE created_at >= ? GROUP BY status ORDER BY c DESC");
            $stmt->execute([$cutoff]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $segment) {
                $segments[] = ['label' => (string) ($segment['status'] ?? ''), 'count' => (int) ($segment['c'] ?? 0)];
            }
            return ['days' => $since, 'buyers' => (int) ($row['buyers'] ?? 0), 'orders' => (int) ($row['orders'] ?? 0), 'repeat_buyers' => $repeat, 'segments' => $segments];
        } catch (Throwable) {
            return $empty;
        }
    }

    /** @return array<int,array<string,mixed>> */
    public function recentDeals(int $limit = 12): array
    {
        if ($this->pdo === null) { return []; }
        try {
            $limit = max(1, min(50, $limit));
            $stmt = $this->pdo->query('SELECT order_no,status,total,currency,created_at FROM sales_order ORDER BY created_at DESC LIMIT ' . $limit);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            return array_map(static fn (array $row): array => [
                'order_no' => self::maskOrderNo((string) ($row['order_no'] ?? '')),
                'status' => (string) ($row['status'] ?? ''),
                'amount_band' => self::amountBand((float) ($row['total'] ?? 0)),
                'currency' => (string) ($row['currency'] ?? 'CNY'),
                'created_at' => (string) ($row['created_at'] ?? ''),
            ], $rows);
        } catch (Throwable) {
            return [];
        }
    }

    /** @return array<int,array<string,mixed>> */
    public function materialStats(int $limit = 10): array
    {
        if ($this->pdo === null) { return []; }
        try {
            $limit = max(1, min(30, $limit));
            $stmt = $this->pdo->query('SELECT COALESCE(m.part_number,"") AS part_number, COALESCE(m.name,"") AS material_name, COUNT(DISTINCT l.order_id) AS order_count, ROUND(SUM(l.qty),2) AS qty FROM sales_order_line l LEFT JOIN material m ON m.id=l.material_id GROUP BY l.material_id,m.part_number,m.name ORDER BY qty DESC LIMIT ' . $limit);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            return [];
        }
    }

    public static function maskOrderNo(string $orderNo): string
    {
        $orderNo = trim($orderNo);
        if ($orderNo === '') { return '****'; }
        if (strlen($orderNo) <= 8) { return substr($orderNo, 0, 2) . '****'; }
        return substr($orderNo, 0, 6) . '****' . substr($orderNo, -4);
    }

    public static function amountBand(float $amount): string
    {
        if ($amount <= 0) { return '未披露'; }
        if ($amount < 10000) { return '< ¥1 万'; }
        if ($amount < 50000) { return '¥1–5 万'; }
        if ($amount < 200000) { return '¥5–20 万'; }
        if ($amount < 1000000) { return '¥20–100 万'; }
        return '≥ ¥100 万';
    }
}
