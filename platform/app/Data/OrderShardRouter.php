<?php
declare(strict_types=1);

/**
 * 订单分片路由：订单/支付/结算按 buyer_enterprise_id 落到 order 域分片。
 * 与 ScaleShardMap 不同：这里给出的是"读写模板 + 本地事务边界"，避免业务代码散落取模。
 */
final class OrderShardRouter
{
    private const TABLES = ['sales_order', 'sales_order_line', 'payment', 'settlement'];

    public function __construct(private readonly ScaleShardMap $map)
    {
    }

    /** 写订单：返回目标分片与本地事务建议 */
    public function writeTarget(int $buyerEnterpriseId): array
    {
        if ($buyerEnterpriseId < 1) {
            throw new InvalidArgumentException('buyer_enterprise_id 必须为正整数');
        }
        $shard = $this->map->shardFor('order', $buyerEnterpriseId);
        return [
            'shard' => $shard,
            'shard_dsn_key' => 'order_' . $shard,
            'local_tables' => self::TABLES,
            'transaction' => 'single_shard',
            'cross_shard' => false,
        ];
    }

    /** 读订单：按订单所属买家路由，避免广播查询 */
    public function readTarget(int $buyerEnterpriseId, string $table): array
    {
        if (!in_array($table, self::TABLES, true)) {
            throw new InvalidArgumentException('不属于订单域的读表：' . $table);
        }
        $write = $this->writeTarget($buyerEnterpriseId);
        return [
            'shard' => $write['shard'],
            'table' => $table,
            'sql' => 'SELECT * FROM ' . $table . ' WHERE buyer_enterprise_id = ? AND ... ORDER BY id DESC LIMIT ?',
            'args_head' => [$buyerEnterpriseId],
            'consistency' => 'shard_local_read',
        ];
    }

    /**
     * 卖家视角订单：订单按买家分片，卖家查询必须走读模型（搜索/宽表），
     * 不能按 seller_enterprise_id 直接路由。
     * @return array{allowed:bool,reason:string,suggest:string}
     */
    public function sellerView(int $sellerEnterpriseId): array
    {
        if ($sellerEnterpriseId < 1) {
            throw new InvalidArgumentException('seller_enterprise_id 必须为正整数');
        }
        return [
            'allowed' => false,
            'reason' => 'orders_sharded_by_buyer',
            'suggest' => '卖家订单列表走 sc_order_read_model / OpenSearch（按 seller_enterprise_id 索引），不要直连分片',
        ];
    }

    /** 批量取订单：按买家分组后逐分片 IN 查询，返回分组计划 */
    public function batchPlan(array $buyerIds): array
    {
        $byShard = [];
        foreach ($buyerIds as $id) {
            if ((int) $id < 1) {
                continue;
            }
            $shard = $this->map->shardFor('order', (int) $id);
            $byShard[$shard][] = (int) $id;
        }
        ksort($byShard);
        return [
            'groups' => array_map(static fn (array $ids, int $shard): array => ['shard' => $shard, 'buyer_enterprise_ids' => $ids], array_values($byShard), array_keys($byShard)),
            'shard_count' => count($byShard),
            'max_parallel' => min(8, max(1, count($byShard))),
        ];
    }

    public function rules(): array
    {
        return [
            '订单域分片键 = buyer_enterprise_id，保证买家侧下单/支付/结算单分片事务',
            '卖家视角订单必须走读模型，禁止按 seller_enterprise_id 直连分片',
            '跨分片批量查询按买家分组，逐分片 IN + 并发上限 8',
            '订单分片扩容用 ConsistentHashRing 双写迁移，禁止原地改分片键',
        ];
    }
}
