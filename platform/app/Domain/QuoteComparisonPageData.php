<?php
declare(strict_types=1);

/**
 * 比价页数据：RFQ 读模型 → 页面行（最优价、供应商数、更新时间、提示）。
 */
final class QuoteComparisonPageData
{
    /**
     * @param array<int,array<string,mixed>> $readModel RfqQuoteReadModel::build() 结果
     * @return array{items:array<int,array<string,mixed>>,stats:array<string,int>,empty:bool,notice:string}
     */
    public static function build(array $readModel): array
    {
        $ranked = RfqQuoteReadModel::ranked($readModel);
        $items = [];
        $withQuotes = 0;
        $bestTotal = 0.0;
        foreach ($ranked as $row) {
            $has = (int) ($row['quote_count'] ?? 0) > 0;
            if ($has) {
                $withQuotes++;
                $bestTotal += (float) ($row['best_price'] ?? 0);
            }
            $items[] = [
                'rfq_id' => (int) ($row['rfq_id'] ?? 0),
                'title' => (string) ($row['title'] ?? ''),
                'buyer_id' => (int) ($row['buyer_id'] ?? 0),
                'quote_count' => (int) ($row['quote_count'] ?? 0),
                'best_price' => $has ? (float) $row['best_price'] : null,
                'best_price_text' => $has ? '¥' . number_format((float) $row['best_price'], 2) : '待报价',
                'supplier_count' => count((array) ($row['suppliers'] ?? [])),
                'total_qty' => (float) ($row['total_qty'] ?? 0),
                'updated_at' => (string) ($row['updated_at'] ?? ''),
                'status' => $has ? 'quoted' : 'pending',
            ];
        }
        return [
            'items' => $items,
            'stats' => ['total' => count($items), 'quoted' => $withQuotes, 'pending' => count($items) - $withQuotes],
            'empty' => $items === [],
            'notice' => $items === [] ? '暂无需求，发布 RFQ 后供应商报价会汇总到这里' : '',
        ];
    }

    /** 页面只读读模型：不跨分片查报价分片 */
    public static function boundaries(): array
    {
        return [
            '比价页只读 sc_rfq_quote_read 读模型',
            '报价详情跳转按 supplier 维度读取，不在页面跨分片 JOIN',
            '最优价仅展示，不构成成交承诺',
        ];
    }
}
