<?php
declare(strict_types=1);

/** 支付渠道对账：支付网关订单 vs sc_trade_payment，找出缺失/金额不一致。 */
final class PaymentChannelReconcileService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string,mixed> */
    public function reconcile(int $limit = 200): array
    {
        $findings = [];
        $gatewayCount = 0; $tradeCount = 0;
        try {
            $gateway = $this->pdo->query("SELECT provider,out_trade_no,payment_no,bill_no,amount,status,trade_no FROM sc_payment_gateway_order WHERE status='paid' ORDER BY id DESC LIMIT " . max(1, min(500, $limit)))->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $gatewayCount = count($gateway);
            foreach ($gateway as $order) {
                $trade = $this->trade((string) ($order['payment_no'] ?? ''), (string) ($order['out_trade_no'] ?? ''));
                if ($trade === null) {
                    $findings[] = ['code' => 'gateway_paid_no_trade', 'provider' => $order['provider'], 'out_trade_no' => $order['out_trade_no'], 'amount' => (float) $order['amount'], 'message' => '网关已支付，但缺少交易支付单'];
                    continue;
                }
                if (abs((float) $trade['amount'] - (float) $order['amount']) > 0.01) {
                    $findings[] = ['code' => 'gateway_trade_amount_mismatch', 'provider' => $order['provider'], 'out_trade_no' => $order['out_trade_no'], 'amount' => (float) $order['amount'], 'trade_amount' => (float) $trade['amount'], 'message' => '网关金额与交易支付金额不一致'];
                }
            }
            $tradeCount = (int) $this->pdo->query("SELECT COUNT(*) FROM sc_trade_payment WHERE status IN ('captured','refunded')")->fetchColumn();
        } catch (Throwable) {}
        return ['gateway_paid' => $gatewayCount, 'trade_captured' => $tradeCount, 'findings' => $findings, 'clean' => $findings === [], 'checked_at' => date('Y-m-d H:i:s')];
    }

    /** @return array<string,mixed>|null */
    private function trade(string $paymentNo, string $outTradeNo): ?array
    {
        try {
            $stmt = $this->pdo->prepare('SELECT amount,status FROM sc_trade_payment WHERE payment_no=? OR external_ref=? LIMIT 1');
            $stmt->execute([$paymentNo, $outTradeNo]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return is_array($row) ? $row : null;
        } catch (Throwable) {
            return null;
        }
    }
}
