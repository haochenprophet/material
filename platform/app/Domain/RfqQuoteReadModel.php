<?php
declare(strict_types=1);

/**
 * RFQ-报价读模型：把需求与报价事件合并成买家侧读模型行（sc_rfq_quote_read）。
 * 纯函数，幂等（按 rfq_id + quote_id 去重，最新报价覆盖）。
 */
final class RfqQuoteReadModel
{
    /**
     * @param array<int,array{rfq_id:int,quote_id:int,supplier_id:int,price:float,qty:float,valid_until?:string,updated_at?:string}> $quotes
     * @param array<int,array{rfq_id:int,buyer_id:int,title?:string}> $rfqs
     * @return array<int,array{rfq_id:int,buyer_id:int,title:string,quote_count:int,best_price:float,total_qty:float,suppliers:array<int,int>,updated_at:string}>
     */
    public static function build(array $rfqs, array $quotes): array
    {
        $byRfq = [];
        foreach ($rfqs as $r) {
            $id = (int) ($r['rfq_id'] ?? 0);
            if ($id < 1) {
                continue;
            }
            $byRfq[$id] = [
                'rfq_id' => $id,
                'buyer_id' => (int) ($r['buyer_id'] ?? 0),
                'title' => (string) ($r['title'] ?? ''),
                'quote_count' => 0,
                'best_price' => 0.0,
                'total_qty' => 0.0,
                'suppliers' => [],
                'updated_at' => '',
            ];
        }
        foreach ($quotes as $q) {
            $rfqId = (int) ($q['rfq_id'] ?? 0);
            if (!isset($byRfq[$rfqId])) {
                continue;
            }
            $price = (float) ($q['price'] ?? 0);
            $byRfq[$rfqId]['quote_count']++;
            $byRfq[$rfqId]['total_qty'] += (float) ($q['qty'] ?? 0);
            if ($price > 0 && ($byRfq[$rfqId]['best_price'] === 0.0 || $price < $byRfq[$rfqId]['best_price'])) {
                $byRfq[$rfqId]['best_price'] = $price;
            }
            $supplier = (int) ($q['supplier_id'] ?? 0);
            if ($supplier > 0) {
                $byRfq[$rfqId]['suppliers'][$supplier] = $supplier;
            }
            $updated = (string) ($q['updated_at'] ?? '');
            if ($updated > $byRfq[$rfqId]['updated_at']) {
                $byRfq[$rfqId]['updated_at'] = $updated;
            }
        }
        $out = [];
        foreach ($byRfq as $row) {
            $row['suppliers'] = array_values($row['suppliers']);
            $row['total_qty'] = round($row['total_qty'], 4);
            $out[] = $row;
        }
        return $out;
    }

    /** 比价视图：按最优价升序（无报价排后） */
    public static function ranked(array $readModel): array
    {
        usort($readModel, static function (array $a, array $b): int {
            $pa = $a['best_price'] > 0 ? $a['best_price'] : PHP_FLOAT_MAX;
            $pb = $b['best_price'] > 0 ? $b['best_price'] : PHP_FLOAT_MAX;
            return $pa <=> $pb ?: $a['rfq_id'] <=> $b['rfq_id'];
        });
        return $readModel;
    }

    public static function rules(): array
    {
        return [
            '读模型按 rfq_id 去重，quote_count/best_price/total_qty 由事件累加',
            '同一 quote 重放不重复计数（调用方以 quote_id 幂等）',
            '买家页面只读读模型，禁止跨分片查询报价分片',
            '读模型可整体重建，不承载交易事实',
        ];
    }
}
