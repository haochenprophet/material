<?php
declare(strict_types=1);

/**
 * RFQ/报价分片策略：需求按买家分片写；报价按供应商分片写；
 * 读取用读模型（按买家或供应商索引），禁止跨分片 JOIN。
 */
final class RfqShardPolicy
{
    public function __construct(private readonly ScaleShardMap $map)
    {
    }

    /** 需求（rfq）写：按 buyer_enterprise_id */
    public function rfqTarget(int $buyerEnterpriseId): array
    {
        if ($buyerEnterpriseId < 1) {
            throw new InvalidArgumentException('buyer_enterprise_id 必须为正整数');
        }
        $shard = $this->map->shardFor('order', $buyerEnterpriseId);
        return ['shard' => $shard, 'key' => 'buyer_enterprise_id', 'tables' => ['rfq', 'rfq_line'], 'transaction' => 'single_shard'];
    }

    /** 报价（quote）写：按 supplier_enterprise_id（与需求不同分片，靠事件关联） */
    public function quoteTarget(int $supplierEnterpriseId): array
    {
        if ($supplierEnterpriseId < 1) {
            throw new InvalidArgumentException('supplier_enterprise_id 必须为正整数');
        }
        $shard = $this->map->shardFor('order', $supplierEnterpriseId);
        return ['shard' => $shard, 'key' => 'supplier_enterprise_id', 'tables' => ['quote', 'quote_line'], 'transaction' => 'single_shard'];
    }

    /**
     * 需求→报价关联计划：两侧可能在不同分片，返回事件/读模型方案。
     * @return array{strategy:string,steps:array<int,string>,read_model:string}
     */
    public function matchPlan(int $buyerEnterpriseId, int $supplierEnterpriseId): array
    {
        $rfq = $this->rfqTarget($buyerEnterpriseId);
        $quote = $this->quoteTarget($supplierEnterpriseId);
        $same = $rfq['shard'] === $quote['shard'];
        return [
            'strategy' => $same ? 'same_shard_join_allowed' : 'event_driven_read_model',
            'steps' => $same
                ? ['同分片：rfq JOIN quote 可用']
                : [
                    '1. 报价落供应商分片后发 outbox 事件（rfq_id, quote_id, supplier_id）',
                    '2. 消费者更新买家侧读模型 sc_rfq_quote_read（按 rfq_id）',
                    '3. 买家页面只读读模型，不跨分片 JOIN',
                ],
            'read_model' => 'sc_rfq_quote_read',
        ];
    }

    public function rules(): array
    {
        return [
            'RFQ 按买家分片，报价按供应商分片，二者可不同分片',
            '跨分片需求-报价关联走 outbox + 买家侧读模型',
            '报价比价页只读读模型，禁止跨分片查询',
            '分片键不可变更；迁移用双写 + 回放',
        ];
    }
}
