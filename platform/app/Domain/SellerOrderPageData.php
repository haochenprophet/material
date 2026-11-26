<?php
declare(strict_types=1);

/**
 * 卖家订单页数据：把 SellerOrderReadModel 行转成页面表格/统计（只读读模型）。
 */
final class SellerOrderPageData
{
    /**
     * @param array<int,array<string,mixed>> $rows
     * @return array{items:array<int,array<string,mixed>>,stats:array<string,int|float>,empty:bool,notice:string}
     */
    public static function build(array $rows, int $sellerId = 0): array
    {
        $model = SellerOrderReadModel::build($rows, $sellerId);
        $items = array_map(static fn (array $r): array => [
            'order_no' => $r['order_no'],
            'buyer' => $r['buyer'],
            'status' => $r['status'],
            'total_text' => $r['total_text'],
            'status_label' => match ($r['status']) {
                'pending' => '待处理',
                'shipped' => '已发货',
                'completed' => '已完成',
                default => (string) $r['status'],
            },
        ], $model['items']);
        return [
            'items' => $items,
            'stats' => $model['stats'],
            'empty' => $model['empty'],
            'notice' => $model['empty'] ? '暂无订单；买家下单后会汇总到这里' : '',
        ];
    }

    public static function boundaries(): array
    {
        return [
            '卖家订单只读读模型，不直连买家分片',
            '买家名称脱敏后展示',
            '只读页面，不提供取消/退款操作入口',
        ];
    }
}
