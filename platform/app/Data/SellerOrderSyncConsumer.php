<?php
declare(strict_types=1);

/**
 * 卖家订单读模型同步消费者：订单事件 → sc_seller_order_read 行（幂等 upsert）。
 * 存储由注入的 writer 执行（真实库/内存），本类只做转换与幂等去重。
 */
final class SellerOrderSyncConsumer
{
    /** @param callable(array<string,mixed>):bool $writer */
    private $writer;

    public function __construct(callable $writer, private readonly int $batch = 500)
    {
        $this->writer = $writer;
    }

    /**
     * @param array<int,array{seller_id:int,buyer_name?:string,order_no:string,status:string,total:float,updated_at?:string}> $events
     * @return array{received:int,upserted:int,skipped:int,duplicates:int}
     */
    public function consume(array $events): array
    {
        $out = ['received' => 0, 'upserted' => 0, 'skipped' => 0, 'duplicates' => 0];
        $seen = [];
        foreach ($events as $e) {
            $out['received']++;
            $orderNo = trim((string) ($e['order_no'] ?? ''));
            $seller = (int) ($e['seller_id'] ?? 0);
            if ($orderNo === '' || $seller < 1) {
                $out['skipped']++;
                continue;
            }
            $key = $seller . ':' . $orderNo;
            if (isset($seen[$key])) {
                $out['duplicates']++;
                continue;
            }
            $seen[$key] = ['seller_id' => $seller, 'order_no' => $orderNo, 'status' => (string) ($e['status'] ?? 'pending'), 'total' => (float) ($e['total'] ?? 0), 'buyer_name' => (string) ($e['buyer_name'] ?? ''), 'updated_at' => (string) ($e['updated_at'] ?? date('c'))];
        }
        foreach ($seen as $row) {
            try {
                if (($this->writer)($row) === true) {
                    $out['upserted']++;
                } else {
                    $out['skipped']++;
                }
            } catch (Throwable) {
                $out['skipped']++;
            }
        }
        return $out;
    }

    public function batch(): int
    {
        return $this->batch;
    }

    public static function rules(): array
    {
        return [
            '幂等键 seller_id + order_no，事件重放不重复写',
            '只写读模型，不修改订单事实表',
            '无效事件（缺卖家/单号）跳过并计数',
            '读模型可整体重建，不承载交易事实',
        ];
    }
}
