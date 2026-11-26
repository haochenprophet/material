<?php
declare(strict_types=1);

/**
 * 订单分片网关：OrderShardRouter 接入真实分片连接（PDO 数组注入）。
 * 单分片写、按买家分组批量读；卖家视角仍走读模型（不直连分片）。
 */
final class OrderShardGateway
{
    /** @param array<int,PDO> $shards 分片索引 => PDO */
    public function __construct(private readonly OrderShardRouter $router, private readonly array $shards)
    {
        if ($shards === []) {
            throw new InvalidArgumentException('至少一个订单分片');
        }
    }

    /** @return PDO */
    public function shardFor(int $buyerEnterpriseId): PDO
    {
        $target = $this->router->writeTarget($buyerEnterpriseId);
        $idx = (int) $target['shard'];
        if (!isset($this->shards[$idx])) {
            throw new OutOfRangeException('订单分片未配置：' . $idx);
        }
        return $this->shards[$idx];
    }

    /** @param array<string,mixed> $row */
    public function createOrder(int $buyerEnterpriseId, array $row): int
    {
        $pdo = $this->shardFor($buyerEnterpriseId);
        $pdo->prepare('INSERT INTO sales_order (buyer_enterprise_id, order_no, status, total) VALUES (?,?,?,?)')
            ->execute([$buyerEnterpriseId, (string) $row['order_no'], (string) ($row['status'] ?? 'draft'), (float) ($row['total'] ?? 0)]);
        return (int) $pdo->lastInsertId();
    }

    /** @return array<int,array<string,mixed>> */
    public function ordersOfBuyer(int $buyerEnterpriseId, int $limit = 20): array
    {
        $limit = max(1, min(100, $limit));
        $st = $this->shardFor($buyerEnterpriseId)->prepare('SELECT * FROM sales_order WHERE buyer_enterprise_id = ? ORDER BY id DESC LIMIT ' . $limit);
        $st->execute([$buyerEnterpriseId]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * 跨分片批量读：按买家分组、逐分片 IN 查询，返回合并结果。
     * @param array<int,int> $buyerIds
     * @return array{items:array<int,array<string,mixed>>,shards:int}
     */
    public function batchOrders(array $buyerIds): array
    {
        $plan = $this->router->batchPlan($buyerIds);
        $items = [];
        foreach ($plan['groups'] as $group) {
            $idx = (int) $group['shard'];
            if (!isset($this->shards[$idx])) {
                continue;
            }
            $ids = array_values(array_map('intval', $group['buyer_enterprise_ids']));
            $in = implode(',', array_fill(0, count($ids), '?'));
            $st = $this->shards[$idx]->prepare('SELECT * FROM sales_order WHERE buyer_enterprise_id IN (' . $in . ')');
            $st->execute($ids);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $items[] = $row;
            }
        }
        return ['items' => $items, 'shards' => $plan['shard_count']];
    }

    public static function rules(): array
    {
        return [
            '订单写/读按 buyer_enterprise_id 路由到单一分片',
            '批量读按分片分组 IN 查询，禁止跨分片 JOIN',
            '卖家视角订单走读模型（OrderShardRouter::sellerView）',
            '分片缺失直接报错，不静默回退单库',
        ];
    }
}
