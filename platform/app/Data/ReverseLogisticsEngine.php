<?php
declare(strict_types=1);

/** Reverse logistics: return eligibility, reverse waybill, inspection and restock. */
final class ReverseLogisticsEngine
{
    /** @param array<string,mixed> $order @param array<string,mixed> $request */
    public function createReturn(array $order, array $request): array
    {
        $orderId = (string) ($order['order_id'] ?? '');
        $deliveredAt = (string) ($order['delivered_at'] ?? '');
        $reason = (string) ($request['reason'] ?? '');
        $qty = (int) ($request['qty'] ?? 0);
        $maxQty = (int) ($order['qty'] ?? 0);
        if ($orderId === '' || $deliveredAt === '') { throw new InvalidArgumentException('订单信息不完整'); }
        if ($reason === '' || $qty < 1 || $qty > $maxQty) { throw new InvalidArgumentException('退货原因/数量非法'); }
        $days = (int) floor((time() - strtotime($deliveredAt)) / 86400);
        if ($days > 30) { throw new RuntimeException('超过退货窗口'); }
        if (($order['status'] ?? '') !== 'delivered') { throw new RuntimeException('订单未签收'); }
        return ['return_no' => 'RT-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5)), 'order_id' => $orderId, 'qty' => $qty, 'reason' => $reason, 'status' => 'requested', 'label_fee' => ($request['buyer_pays'] ?? false) ? 12.00 : 0.00];
    }

    public function inspect(string $result, int $qty): array
    {
        $allowed = ['good' => 'restock', 'damaged' => 'scrap', 'wrong' => 'reject', 'missing' => 'claim'];
        if (!isset($allowed[$result]) || $qty < 1) { throw new InvalidArgumentException('验收结果/数量非法'); }
        return ['result' => $result, 'qty' => $qty, 'next' => $allowed[$result], 'refundable' => in_array($result, ['good', 'missing'], true)];
    }
}
