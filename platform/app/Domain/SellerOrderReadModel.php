<?php
declare(strict_types=1);

/**
 * 卖家订单读模型：按 seller_enterprise_id 聚合订单/金额/状态，供卖家工作台与列表页。
 * 输入为读模型行（由 outbox 消费者维护），不在页面跨分片查询。
 */
final class SellerOrderReadModel
{
    /**
     * @param array<int,array{seller_id:int,buyer_id?:int,buyer_name?:string,order_no:string,status:string,total:float,created_at?:string}> $rows
     * @return array{items:array<int,array<string,mixed>>,stats:array<string,int|float>,empty:bool}
     */
    public static function build(array $rows, int $sellerId = 0): array
    {
        $items = [];
        $stats = ['orders' => 0, 'gmv' => 0.0, 'pending' => 0, 'shipped' => 0, 'completed' => 0];
        foreach ($rows as $r) {
            if ($sellerId > 0 && (int) ($r['seller_id'] ?? 0) !== $sellerId) {
                continue;
            }
            $total = (float) ($r['total'] ?? 0);
            $status = (string) ($r['status'] ?? 'pending');
            $stats['orders']++;
            $stats['gmv'] = round($stats['gmv'] + $total, 2);
            if (isset($stats[$status])) {
                $stats[$status]++;
            }
            $items[] = [
                'order_no' => (string) ($r['order_no'] ?? ''),
                'buyer' => self::maskBuyer((string) ($r['buyer_name'] ?? '')),
                'status' => $status,
                'total' => $total,
                'total_text' => '¥' . number_format($total, 2),
                'created_at' => (string) ($r['created_at'] ?? ''),
            ];
        }
        return ['items' => $items, 'stats' => $stats, 'empty' => $items === []];
    }

    public static function maskBuyer(string $name): string
    {
        $len = mb_strlen($name);
        if ($len <= 2) {
            return str_repeat('*', max(1, $len));
        }
        return mb_substr($name, 0, 1) . str_repeat('*', $len - 2) . mb_substr($name, -1);
    }

    public static function rules(): array
    {
        return [
            '卖家订单只读读模型，不直连买家分片',
            '买家名称脱敏展示',
            'GMV 按订单总额汇总，不扣退款（退款单独指标）',
            '读模型可整体重建，不承载交易事实',
        ];
    }
}
