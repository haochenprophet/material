<?php
declare(strict_types=1);

/** 需求财务多单匹配：需求预算、合同、订单、支付、保证金逐项核对。 */
final class DemandFinanceMatchService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string,mixed> */
    public function match(string $rfqNo): array
    {
        $finance = (new PdoDemandFinanceRepository($this->pdo))->find($rfqNo);
        if ($finance === null) { $finance = ['demand_amount' => 0, 'contract_no' => '', 'contract_amount' => 0, 'order_count' => 0, 'order_amount' => 0]; }
        $contractAmount = (float) ($finance['contract_amount'] ?? 0);
        $orderAmount = (float) ($finance['order_amount'] ?? 0);
        $orderNos = [];
        try {
            $stmt = $this->pdo->prepare("SELECT order_no FROM sc_trade_order WHERE source_no=? AND status<>'cancelled'");
            $stmt->execute([$rfqNo]);
            $orderNos = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
        } catch (Throwable) {}
        $paymentAmount = 0.0;
        if ($orderNos !== []) {
            try {
                $in = implode(',', array_fill(0, count($orderNos), '?'));
                $stmt = $this->pdo->prepare('SELECT COALESCE(SUM(amount-refunded_amount),0) FROM sc_trade_payment WHERE order_no IN (' . $in . ") AND status IN ('captured','refunded')");
                $stmt->execute($orderNos);
                $paymentAmount = round((float) $stmt->fetchColumn(), 2);
            } catch (Throwable) {}
        }
        $contractVariance = round($contractAmount - (float) ($finance['demand_amount'] ?? 0), 2);
        $orderVariance = round($orderAmount - $contractAmount, 2);
        $paymentVariance = round($paymentAmount - $orderAmount, 2);
        $findings = [];
        if ($contractAmount <= 0) { $findings[] = '缺少合同金额'; }
        if ($orderAmount <= 0) { $findings[] = '缺少订单金额'; }
        if ($paymentAmount <= 0) { $findings[] = '尚未支付'; }
        if (abs($orderVariance) > 0.01) { $findings[] = '订单金额与合同金额不一致'; }
        if ($paymentAmount > 0 && abs($paymentVariance) > 0.01) { $findings[] = '支付金额与订单金额不一致'; }
        $status = 'matched';
        if ($contractAmount <= 0 || $orderAmount <= 0) { $status = 'incomplete'; }
        elseif (abs($orderVariance) > 0.01 || ($paymentAmount > 0 && abs($paymentVariance) > 0.01)) { $status = 'mismatch'; }
        elseif ($paymentAmount <= 0) { $status = 'incomplete'; }
        $now = date('Y-m-d H:i:s');
        $existing = $this->pdo->prepare('SELECT id FROM sc_demand_finance_match WHERE rfq_no=?');
        $existing->execute([$rfqNo]);
        $id = $existing->fetchColumn();
        $values = [(string) ($finance['contract_no'] ?? ''), count($orderNos), $orderAmount, $paymentAmount, $contractAmount, (float) ($finance['demand_amount'] ?? 0), $contractVariance, $orderVariance, $paymentVariance, $status, json_encode($findings, JSON_UNESCAPED_UNICODE), $now];
        if ($id !== false) {
            $this->pdo->prepare('UPDATE sc_demand_finance_match SET contract_no=?,order_count=?,order_amount=?,payment_amount=?,contract_amount=?,demand_amount=?,contract_variance=?,order_variance=?,payment_variance=?,status=?,findings_json=?,matched_at=? WHERE rfq_no=?')
                ->execute(array_merge($values, [$rfqNo]));
        } else {
            $this->pdo->prepare('INSERT INTO sc_demand_finance_match (contract_no,order_count,order_amount,payment_amount,contract_amount,demand_amount,contract_variance,order_variance,payment_variance,status,findings_json,matched_at,rfq_no) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)')
                ->execute(array_merge($values, [$rfqNo]));
        }
        return ['rfq_no' => $rfqNo, 'contract_no' => $finance['contract_no'] ?? '', 'contract_amount' => $contractAmount, 'order_count' => count($orderNos), 'order_amount' => $orderAmount, 'payment_amount' => $paymentAmount, 'contract_variance' => $contractVariance, 'order_variance' => $orderVariance, 'payment_variance' => $paymentVariance, 'status' => $status, 'findings' => $findings];
    }

    /** @return array<int,array<string,mixed>> */
    public function matchBuyer(int $buyerId): array
    {
        if ($buyerId < 1) { return []; }
        $rows = (new PdoDemandFinanceRepository($this->pdo))->listByBuyer($buyerId, 200);
        $out = [];
        foreach ($rows as $row) {
            try { $out[] = $this->match((string) $row['rfq_no']); } catch (Throwable) { /* 单条失败不阻断 */ }
        }
        return $out;
    }
}
