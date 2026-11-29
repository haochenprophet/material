<?php
declare(strict_types=1);

/** 支付核销：sc_trade_payment → 需求账单，多账单按订单金额顺序分摊。 */
final class DemandPaymentAllocationService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<int,array<string,mixed>> */
    public function syncBuyer(int $buyerId): array
    {
        if ($buyerId < 1) { return []; }
        $bills = (new DemandBillingService($this->pdo))->listByBuyer($buyerId, 200);
        $byOrder = [];
        foreach ($bills as $bill) { $byOrder[(string) ($bill['order_no'] ?? '')][] = $bill; }
        foreach ($byOrder as $orderNo => $orderBills) {
            if ($orderNo === '') { continue; }
            try {
                $stmt = $this->pdo->prepare("SELECT payment_no,amount,refunded_amount,status FROM sc_trade_payment WHERE order_no=? AND status IN ('captured','refunded') ORDER BY id ASC");
                $stmt->execute([$orderNo]);
                $payments = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            } catch (Throwable) { $payments = []; }
            foreach ($payments as $payment) {
                $remaining = max(0, (float) $payment['amount'] - (float) ($payment['refunded_amount'] ?? 0));
                if ($remaining <= 0) { continue; }
                foreach ($orderBills as $bill) {
                    if ($remaining <= 0) { break; }
                    $billAmount = (float) ($bill['amount'] ?? 0);
                    if ($billAmount <= 0) { continue; }
                    $allocated = min($remaining, $billAmount);
                    try {
                        $this->pdo->prepare('INSERT INTO sc_demand_payment_allocation (payment_no,bill_no,rfq_no,order_no,amount,status,created_at) VALUES (?,?,?,?,?,\'allocated\',?)')
                            ->execute([(string) $payment['payment_no'], (string) $bill['bill_no'], (string) $bill['rfq_no'], $orderNo, round($allocated, 2), date('Y-m-d H:i:s')]);
                        $remaining -= $allocated;
                    } catch (PDOException $e) {
                        if ((string) $e->getCode() !== '23000') { throw $e; }
                    }
                }
            }
        }
        return $this->listByBuyer($buyerId);
    }

    /** @return array<int,array<string,mixed>> */
    public function listByBuyer(int $buyerId, int $limit = 100): array
    {
        if ($buyerId < 1) { return []; }
        $limit = max(1, min(500, $limit));
        $stmt = $this->pdo->prepare('SELECT * FROM sc_demand_payment_allocation WHERE bill_no IN (SELECT bill_no FROM sc_demand_billing WHERE buyer_id=?) ORDER BY id DESC LIMIT ' . $limit);
        $stmt->execute([$buyerId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}
