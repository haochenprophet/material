<?php
declare(strict_types=1);

/**
 * 财务/订单只读聚合：把真实表映射为页面与 PaymentReconciliation 输入。
 * 所有方法只读；表不存在时返回空结构，不抛 500。
 */
final class FinanceTracePageData
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string,mixed>|null */
    public function orderTrace(string $ref): ?array
    {
        $ref = trim($ref);
        if ($ref === '') { return null; }
        try {
            $stmt = $this->pdo->prepare('SELECT * FROM sales_order WHERE order_no=? OR id=? LIMIT 1');
            $stmt->execute([$ref, ctype_digit($ref) ? (int) $ref : 0]);
            $order = $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable) { return null; }
        if (!is_array($order)) { return null; }
        $orderId = (int) ($order['id'] ?? 0);
        $orderNo = (string) ($order['order_no'] ?? $ref);
        $out = [
            'order' => $order,
            'order_id' => $orderId,
            'order_no' => $orderNo,
            'lines' => [],
            'payments' => [],
            'refunds' => [],
            'settlements' => [],
            'links' => [
                'payment' => '/buyer/payments?order_no=' . rawurlencode($orderNo),
                'settlement' => '/finance/settlements?order_no=' . rawurlencode($orderNo),
                'contract' => '/buyer/contracts?order_no=' . rawurlencode($orderNo),
                'issue' => '/issues/new?source_channel=order&source_ref_type=order&source_ref_id=' . rawurlencode($orderNo) . '&title=' . rawurlencode('订单 ' . $orderNo . ' 问题'),
            ],
            'totals' => ['paid' => 0.0, 'refunded' => 0.0, 'settled' => 0.0],
        ];
        try {
            $stmt = $this->pdo->prepare('SELECT l.*, m.part_number, m.name AS material_name FROM sales_order_line l LEFT JOIN material m ON m.id=l.material_id WHERE l.order_id=? ORDER BY l.line_no, l.id');
            $stmt->execute([$orderId]);
            $out['lines'] = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) { }
        try {
            $stmt = $this->pdo->prepare('SELECT * FROM payment WHERE order_id=? ORDER BY id');
            $stmt->execute([$orderId]);
            $out['payments'] = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            foreach ($out['payments'] as $p) { $out['totals']['paid'] += (float) ($p['amount'] ?? 0); }
        } catch (Throwable) { }
        try {
            $stmt = $this->pdo->prepare('SELECT * FROM refund WHERE order_id=? ORDER BY id');
            $stmt->execute([$orderId]);
            $out['refunds'] = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            foreach ($out['refunds'] as $r) { if ((string) ($r['status'] ?? '') === 'succeeded') { $out['totals']['refunded'] += (float) ($r['amount'] ?? 0); } }
        } catch (Throwable) { }
        try {
            $stmt = $this->pdo->prepare('SELECT sl.*, s.settlement_no, s.status AS settlement_status FROM settlement_line sl JOIN settlement s ON s.id=sl.settlement_id WHERE sl.order_id=? ORDER BY sl.id');
            $stmt->execute([$orderId]);
            $out['settlements'] = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            foreach ($out['settlements'] as $s) { $out['totals']['settled'] += (float) ($s['net_amount'] ?? 0); }
        } catch (Throwable) { }
        return $out;
    }

    /** @return array{findings:array<int,array<string,mixed>>,summary:array<string,mixed>,counts:array<string,int>} */
    public function reconciliation(int $limit = 500): array
    {
        $limit = max(1, min(2000, $limit));
        $orders = [];
        $payments = [];
        $refunds = [];
        $settlements = [];
        try { $orders = $this->pdo->query('SELECT id,order_no,status,total,paid_amount,refund_amount FROM sales_order ORDER BY id DESC LIMIT ' . $limit)->fetchAll(PDO::FETCH_ASSOC) ?: []; } catch (Throwable) { }
        try { $payments = $this->pdo->query('SELECT id,payment_no,order_id,amount,status,external_id,idempotency_key FROM payment ORDER BY id DESC LIMIT ' . $limit)->fetchAll(PDO::FETCH_ASSOC) ?: []; } catch (Throwable) { }
        try { $refunds = $this->pdo->query('SELECT id,refund_no,payment_id,order_id,amount,status FROM refund ORDER BY id DESC LIMIT ' . $limit)->fetchAll(PDO::FETCH_ASSOC) ?: []; } catch (Throwable) { }
        try { $settlements = $this->pdo->query('SELECT sl.id,sl.order_id,sl.gross_amount,sl.commission,sl.service_fee,sl.refund_amount,sl.net_amount,s.settlement_no,s.status FROM settlement_line sl LEFT JOIN settlement s ON s.id=sl.settlement_id ORDER BY sl.id DESC LIMIT ' . $limit)->fetchAll(PDO::FETCH_ASSOC) ?: []; } catch (Throwable) { }
        $result = (new PaymentReconciliation())->reconcile([
            'orders' => $orders,
            'payments' => $payments,
            'refunds' => $refunds,
            'settlements' => $settlements,
        ]);
        $result['counts'] = [
            'orders' => count($orders),
            'payments' => count($payments),
            'refunds' => count($refunds),
            'settlements' => count($settlements),
        ];
        return $result;
    }

    /** @return array{rows:array<int,array<string,mixed>>,summary:array<string,float|int>} */
    public function invoices(int $limit = 100): array
    {
        $limit = max(1, min(500, $limit));
        $rows = [];
        try { $rows = $this->pdo->query('SELECT * FROM invoice ORDER BY id DESC LIMIT ' . $limit)->fetchAll(PDO::FETCH_ASSOC) ?: []; } catch (Throwable) { }
        $summary = ['count' => count($rows), 'amount' => 0.0, 'tax' => 0.0, 'issued' => 0, 'pending' => 0];
        foreach ($rows as $r) {
            $summary['amount'] += (float) ($r['amount'] ?? 0);
            $summary['tax'] += (float) ($r['tax_amount'] ?? 0);
            if ((string) ($r['status'] ?? '') === 'issued') { $summary['issued']++; }
            if (in_array((string) ($r['status'] ?? ''), ['pending', 'draft'], true)) { $summary['pending']++; }
        }
        return ['rows' => $rows, 'summary' => $summary];
    }
}
