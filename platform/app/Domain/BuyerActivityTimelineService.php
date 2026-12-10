<?php
declare(strict_types=1);

/** 买家个人中心动态：订单 + 支付，只读聚合。 */
final class BuyerActivityTimelineService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<int,array<string,mixed>> */
    public function timeline(int $userId, ?int $buyerOrgId = null, int $limit = 20): array
    {
        if ($userId < 1) { return []; }
        $events = [];
        try {
            $orders = (new PdoSalesOrderRepository($this->pdo))->listForBuyer($userId, $buyerOrgId, 30);
            foreach ($orders as $order) {
                $status = (string) ($order['status'] ?? '');
                $events[] = [
                    'at' => (string) ($order['created_at'] ?? ''),
                    'title' => '订单 ' . (string) ($order['order_no'] ?? '') . ' · ' . $status,
                    'description' => '订单金额 ¥' . number_format((float) ($order['total'] ?? 0), 2),
                    'type' => '订单',
                    'tone' => self::tone($status),
                    'href' => '/orders/' . rawurlencode((string) ($order['order_no'] ?? '')),
                    'meta' => ['已付 ¥' . number_format((float) ($order['paid_amount'] ?? 0), 2)],
                ];
            }
            $payments = (new PdoSalesOrderRepository($this->pdo))->listPaymentsForBuyer($userId, $buyerOrgId, 30);
            foreach ($payments as $payment) {
                $status = (string) ($payment['status'] ?? '');
                $events[] = [
                    'at' => (string) ($payment['created_at'] ?? ''),
                    'title' => '支付 ' . (string) ($payment['payment_no'] ?? '') . ' · ' . $status,
                    'description' => '订单 ' . (string) ($payment['order_no'] ?? '') . ' · ¥' . number_format((float) ($payment['amount'] ?? 0), 2),
                    'type' => '支付',
                    'tone' => self::tone($status),
                    'href' => '/orders/' . rawurlencode((string) ($payment['order_no'] ?? '')),
                    'meta' => [(string) ($payment['channel'] ?? '')],
                ];
            }
        } catch (Throwable) {
            return [];
        }
        $events = array_values(array_filter($events, static fn (array $event): bool => (string) ($event['at'] ?? '') !== ''));
        usort($events, static fn (array $a, array $b): int => strtotime((string) $b['at']) <=> strtotime((string) $a['at']));
        return array_slice($events, 0, max(1, min(50, $limit)));
    }

    private static function tone(string $status): string
    {
        $status = strtolower($status);
        if (in_array($status, ['completed', 'received', 'paid', 'success', 'succeeded'], true)) { return 'ok'; }
        if (in_array($status, ['failed', 'cancelled', 'canceled', 'refunded'], true)) { return 'danger'; }
        if (in_array($status, ['pending_payment', 'created', 'authorized'], true)) { return 'warn'; }
        return 'info';
    }
}
