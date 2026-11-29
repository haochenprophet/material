<?php
declare(strict_types=1);

/** 保证金对账：保证金、支付记录、支付单三方状态/金额核对，只报告不自动修数据。 */
final class DemandDepositReconciliationService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array{checked:int,findings:array<int,array<string,mixed>>,clean:bool} */
    public function run(int $limit = 500): array
    {
        $limit = max(1, min(2000, $limit));
        $sql = 'SELECT d.rfq_no,d.supplier_id,d.amount,d.status AS deposit_status,'
            . ' dp.payment_no,dp.amount AS payment_amount,dp.status AS payment_row_status,'
            . ' p.amount AS intent_amount,p.status AS intent_status'
            . ' FROM sc_demand_deposit d'
            . ' LEFT JOIN sc_demand_deposit_payment dp ON dp.rfq_no=d.rfq_no AND dp.supplier_id=d.supplier_id'
            . ' LEFT JOIN sc_trade_payment p ON p.payment_no=dp.payment_no'
            . ' ORDER BY d.id DESC LIMIT ' . $limit;
        $rows = $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $findings = [];
        foreach ($rows as $row) {
            $rfq = (string) $row['rfq_no'];
            $sid = (int) $row['supplier_id'];
            $amount = (float) $row['amount'];
            $depositStatus = (string) $row['deposit_status'];
            $paymentRow = (string) ($row['payment_row_status'] ?? '');
            $intent = (string) ($row['intent_status'] ?? '');
            $base = ['rfq_no' => $rfq, 'supplier_id' => $sid, 'deposit_status' => $depositStatus, 'payment_status' => $intent, 'amount' => $amount];
            if ($depositStatus === 'confirmed' && $paymentRow !== 'paid') {
                $findings[] = $base + ['code' => 'confirmed_without_paid_record', 'message' => '保证金已确认但无已支付记录'];
            }
            if ($depositStatus === 'confirmed' && !in_array($intent, ['captured'], true)) {
                $findings[] = $base + ['code' => 'confirmed_without_captured_payment', 'message' => '保证金已确认但支付单未扣款'];
            }
            if ($paymentRow === 'paid' && $intent !== 'captured') {
                $findings[] = $base + ['code' => 'paid_record_without_captured_payment', 'message' => '支付记录已支付但支付单未扣款'];
            }
            if ($paymentRow === 'paid' && abs((float) ($row['payment_amount'] ?? 0) - $amount) > 0.0001) {
                $findings[] = $base + ['code' => 'amount_mismatch', 'message' => '支付记录金额与保证金金额不一致'];
            }
            if ($intent === 'captured' && abs((float) ($row['intent_amount'] ?? 0) - $amount) > 0.0001) {
                $findings[] = $base + ['code' => 'intent_amount_mismatch', 'message' => '支付单金额与保证金金额不一致'];
            }
            if ($depositStatus === 'refunded' && $paymentRow !== 'refunded') {
                $findings[] = $base + ['code' => 'refunded_without_refund_record', 'message' => '保证金已退款但支付记录未退款'];
            }
        }
        return ['checked' => count($rows), 'findings' => $findings, 'clean' => $findings === []];
    }
}
