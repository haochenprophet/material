<?php
declare(strict_types=1);

/**
 * 报价与比价服务：RFQ 读模型聚合、比价页数据、分片路由提示（不写报价）。
 */
final class TradeQuoteService
{
    public function __construct(private readonly RfqShardPolicy $policy)
    {
    }

    /**
     * @param array<int,array{rfq_id:int,buyer_id:int,title?:string}> $rfqs
     * @param array<int,array{rfq_id:int,quote_id:int,supplier_id:int,price:float,qty:float,updated_at?:string}> $quotes
     * @return array{page:array<string,mixed>,ranked:array<int,array<string,mixed>>}
     */
    public function compare(array $rfqs, array $quotes): array
    {
        $model = RfqQuoteReadModel::build($rfqs, $quotes);
        return ['page' => QuoteComparisonPageData::build($model), 'ranked' => RfqQuoteReadModel::ranked($model)];
    }

    /** 报价写入路由（卖家分片） */
    public function quoteTarget(int $supplierId): array
    {
        return $this->policy->quoteTarget($supplierId);
    }

    /** 需求写入路由（买家分片） */
    public function rfqTarget(int $buyerId): array
    {
        return $this->policy->rfqTarget($buyerId);
    }

    /** 跨分片报价-需求关联方案 */
    public function linkage(int $buyerId, int $supplierId): array
    {
        return $this->policy->matchPlan($buyerId, $supplierId);
    }

    public static function rules(): array
    {
        return [
            '比价只读读模型，不跨分片 JOIN',
            '报价写供应商分片，需求写买家分片',
            '跨分片关联走 outbox + 读模型',
            '最优价仅展示，不构成成交承诺',
        ];
    }
}
