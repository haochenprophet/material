<?php
declare(strict_types=1);

/** 模拟支付网关：统一支付宝/微信/银联的下单、支付、回调、查询、退款，真实渠道可按同一接口替换。 */
final class MockPaymentGatewayService
{
    /** @var array<string,PaymentProviderInterface> */
    private array $providers = [];

    public function __construct(private readonly PDO $pdo)
    {
        $factory = new PaymentProviderFactory();
        $this->providers = $factory->all();
        $this->mode = $factory->mode();
    }

    private readonly string $mode;

    /** @return array<string,string> */
    public function providerLabels(): array
    {
        $out = [];
        foreach ($this->providers as $code => $provider) { $out[$code] = $provider->label(); }
        return $out;
    }

    /** @return array<string,mixed> */
    public function createForBill(string $billNo, string $providerCode, array $viewer): array
    {
        $provider = $this->provider($providerCode);
        $billing = (new DemandBillingService($this->pdo))->find($billNo);
        if ($billing === null) { throw new RuntimeException('账单不存在'); }
        if (!in_array((string) $billing['status'], ['draft', 'issued'], true)) { throw new RuntimeException('当前账单状态不可支付：' . (string) $billing['status']); }
        $existing = $this->findByBill($billNo, $providerCode);
        if ($existing !== null && (string) $existing['status'] === 'paid') { return $existing + ['duplicate' => true]; }
        $paymentNo = 'PAY-GW-' . strtoupper(substr(hash('sha256', $billNo . ':' . $providerCode), 0, 14));
        $outTradeNo = 'GW-' . strtoupper(substr(hash('sha256', $billNo . ':' . $providerCode . ':' . $paymentNo), 0, 20));
        $intent = new PaymentIntentService(new PdoPaymentIntentRepository($this->pdo));
        $created = $intent->create([
            'payment_no' => $paymentNo, 'order_no' => (string) $billing['order_no'], 'buyer_id' => (int) $billing['buyer_id'],
            'channel' => $providerCode, 'amount' => (float) $billing['amount'], 'currency' => (string) $billing['currency'],
            'idempotency_key' => 'gateway:' . $billNo . ':' . $providerCode,
            'note' => '模拟网关支付 ' . $provider->label(),
            'actor' => 'user:' . (int) ($viewer['id'] ?? 0),
        ]);
        if ($existing !== null) { return $existing + ['payment' => $created['payment'] ?? [], 'duplicate' => true]; }
        $notifyPath = '/demands/pay/notify/' . rawurlencode($providerCode);
        $notifyBase = rtrim((string) (getenv('PAYMENT_NOTIFY_BASE_URL') ?: ''), '/');
        $notifyUrl = $notifyBase !== '' ? $notifyBase . $notifyPath : Cui::absoluteUrl($notifyPath);
        $result = $provider->create([
            'out_trade_no' => $outTradeNo, 'amount' => (float) $billing['amount'],
            'subject' => '需求账单 ' . $billNo, 'notify_url' => $notifyUrl,
            'return_url' => Cui::absoluteUrl('/demands/finance'),
        ]);
        $now = date('Y-m-d H:i:s');
        $this->pdo->prepare('INSERT INTO sc_payment_gateway_order (provider,out_trade_no,payment_no,bill_no,rfq_no,amount,currency,status,trade_no,pay_url,raw_request,raw_response,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$providerCode, $outTradeNo, $paymentNo, $billNo, (string) $billing['rfq_no'], (float) $billing['amount'], (string) $billing['currency'], 'created', (string) ($result['trade_no'] ?? ''), (string) ($result['pay_url'] ?? ''), json_encode(['out_trade_no' => $outTradeNo, 'amount' => (float) $billing['amount'], 'notify_url' => $notifyUrl], JSON_UNESCAPED_UNICODE), json_encode($result, JSON_UNESCAPED_UNICODE), $now, $now]);
        return $this->find($outTradeNo) + ['payment' => $created['payment'] ?? [], 'raw' => $result];
    }

    /** 自动路由下单：失败自动切换备用渠道。 @return array<string,mixed> */
    public function createForBillWithRouting(string $billNo, string $preferred, array $viewer): array
    {
        $preferred = strtolower(trim($preferred));
        if ($preferred !== '' && isset($this->providers[$preferred])) { return $this->createForBill($billNo, $preferred, $viewer) + ['routed' => false]; }
        $routing = (new PaymentRoutingService($this->pdo))->choose(0.0, '');
        $attempts = [];
        foreach ((array) ($routing['candidates'] ?? []) as $candidate) {
            try {
                $result = $this->createForBill($billNo, (string) $candidate['provider'], $viewer);
                $attempts[] = ['provider' => $candidate['provider'], 'ok' => true];
                try { (new PaymentRouteDecisionService($this->pdo))->record($billNo, (string) $candidate['provider'], (float) ((new DemandBillingService($this->pdo))->find($billNo)['amount'] ?? 0), $routing); } catch (Throwable) {}
                return $result + ['routed' => true, 'route_attempts' => $attempts, 'route_reason' => $routing];
            } catch (Throwable $e) {
                $attempts[] = ['provider' => $candidate['provider'], 'ok' => false, 'error' => $e->getMessage()];
            }
        }
        throw new RuntimeException('所有支付渠道均不可用：' . json_encode($attempts, JSON_UNESCAPED_UNICODE));
    }

    /** @return array<string,mixed>|null */
    public function find(string $outTradeNo): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_payment_gateway_order WHERE out_trade_no=? LIMIT 1');
        $stmt->execute([$outTradeNo]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<string,mixed>|null */
    public function findByBill(string $billNo, string $providerCode): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_payment_gateway_order WHERE bill_no=? AND provider=? ORDER BY id DESC LIMIT 1');
        $stmt->execute([$billNo, $providerCode]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<string,mixed> */
    public function simulate(string $outTradeNo, bool $success): array
    {
        if ($this->mode === 'live') { throw new RuntimeException('真实支付模式不允许模拟支付，请通过渠道收银台完成支付'); }
        $order = $this->find($outTradeNo);
        if ($order === null) { throw new RuntimeException('支付交易不存在'); }
        if ((string) $order['status'] === 'paid') { return $order + ['duplicate' => true]; }
        $provider = $this->provider((string) $order['provider']);
        $notifyOrder = [
            'out_trade_no' => $outTradeNo, 'amount' => (float) $order['amount'], 'trade_no' => (string) $order['trade_no'],
            'trade_status' => $success ? 'TRADE_SUCCESS' : 'TRADE_CLOSED',
            'trade_state' => $success ? 'SUCCESS' : 'CLOSED',
            'respCode' => $success ? '00' : '05',
        ];
        $notify = $provider->notifyPayload($notifyOrder);
        return $this->handleNotify((string) $order['provider'], $notify['headers'], $notify['payload']);
    }

    /** @param array<string,string> $headers @param array<string,mixed> $payload @return array<string,mixed> */
    public function handleNotify(string $providerCode, array $headers, array $payload, ?string $rawBody = null): array
    {
        $provider = $this->provider($providerCode);
        $valid = $provider->verifyNotify($headers, $payload, $rawBody);
        $parsed = $provider->parseNotify($headers, $payload, $rawBody);
        $outTradeNo = (string) ($parsed['out_trade_no'] ?? '');
        $this->logNotify($providerCode, $outTradeNo, $headers, $payload, $valid);
        if (!$valid) { throw new RuntimeException('支付回调验签失败'); }
        $order = $this->find($outTradeNo);
        if ($order === null) { throw new RuntimeException('支付交易不存在'); }
        if (abs((float) $parsed['amount'] - (float) $order['amount']) > 0.01) { throw new RuntimeException('支付回调金额不一致'); }
        $now = date('Y-m-d H:i:s');
        if ((string) $order['status'] === 'paid') { return $order + ['duplicate' => true]; }
        if (!empty($parsed['success'])) {
            $intent = new PaymentIntentService(new PdoPaymentIntentRepository($this->pdo));
            $paymentNo = (string) $order['payment_no'];
            $current = (new PdoPaymentIntentRepository($this->pdo))->findPayment($paymentNo);
            $status = (string) ($current['status'] ?? 'created');
            if ($status === 'created') { $intent->transition($paymentNo, 'authorize', ['actor' => 'gateway:' . $providerCode, 'external_ref' => (string) $parsed['trade_no']]); $status = 'authorized'; }
            if ($status === 'authorized') { $intent->transition($paymentNo, 'capture', ['actor' => 'gateway:' . $providerCode, 'external_ref' => (string) $parsed['trade_no']]); }
            $this->pdo->prepare("UPDATE sc_payment_gateway_order SET status='paid',trade_no=?,paid_at=?,updated_at=? WHERE out_trade_no=?")
                ->execute([(string) ($parsed['trade_no'] ?? $order['trade_no']), $now, $now, $outTradeNo]);
            try { (new DemandBillingService($this->pdo))->syncPayments((string) $order['bill_no'], ['id' => 0, 'role' => 'finance', 'name' => '模拟网关']); } catch (Throwable) {}
            try {
                $stmt = $this->pdo->prepare('SELECT amount,received_amount FROM sc_demand_receivable WHERE bill_no=? LIMIT 1');
                $stmt->execute([(string) $order['bill_no']]);
                $ar = $stmt->fetch(PDO::FETCH_ASSOC);
                $outstanding = $ar ? (float) $ar['amount'] - (float) $ar['received_amount'] : 0.0;
                if ($outstanding > 0) { (new DemandArApService($this->pdo))->recordReceipt((string) $order['bill_no'], min($outstanding, (float) $order['amount']), ['id' => 0, 'role' => 'finance', 'name' => '模拟网关'], '模拟网关自动收款'); }
            } catch (Throwable) {}
            return $this->find($outTradeNo) ?? $order;
        }
        $intent = new PaymentIntentService(new PdoPaymentIntentRepository($this->pdo));
        $intent->transition((string) $order['payment_no'], 'fail', ['actor' => 'gateway:' . $providerCode, 'failure_reason' => '模拟支付失败']);
        $this->pdo->prepare("UPDATE sc_payment_gateway_order SET status='failed',updated_at=? WHERE out_trade_no=?")->execute([$now, $outTradeNo]);
        return $this->find($outTradeNo) ?? $order;
    }

    /** @return array<string,mixed> */
    public function refund(string $outTradeNo, float $amount, string $reason, array $viewer): array
    {
        if (!in_array((string) ($viewer['role'] ?? ''), ['admin', 'finance'], true)) { throw new RuntimeException('只有财务/管理员可以退款'); }
        $order = $this->find($outTradeNo);
        if ($order === null) { throw new RuntimeException('支付交易不存在'); }
        if ((string) $order['status'] !== 'paid') { throw new RuntimeException('只有已支付交易可以退款'); }
        if ($amount <= 0 || $amount > (float) $order['amount']) { throw new InvalidArgumentException('退款金额非法'); }
        $provider = $this->provider((string) $order['provider']);
        $result = $provider->refund($outTradeNo, $amount, $reason);
        PaymentProviderResultGuard::assertRefundAccepted((string) $order['provider'], $result);
        $refundNo = 'REF-GW-' . strtoupper(substr(hash('sha256', $outTradeNo . ':' . $amount . ':' . microtime(true)), 0, 12));
        $now = date('Y-m-d H:i:s');
        $this->pdo->prepare("INSERT INTO sc_payment_gateway_refund (provider,out_trade_no,refund_no,amount,reason,status,trade_no,created_at) VALUES (?,?,?,?,?,'success',?,?)")
            ->execute([(string) $order['provider'], $outTradeNo, $refundNo, $amount, mb_substr($reason, 0, 255), (string) ($result['trade_no'] ?? ''), $now]);
        $this->pdo->prepare("UPDATE sc_payment_gateway_order SET status='refunded',updated_at=? WHERE out_trade_no=?")->execute([$now, $outTradeNo]);
        $intent = new PaymentIntentService(new PdoPaymentIntentRepository($this->pdo));
        $intent->transition((string) $order['payment_no'], 'refund', ['refund_amount' => $amount, 'reason' => $reason, 'actor' => 'user:' . (int) ($viewer['id'] ?? 0)]);
        try { (new DemandBillingService($this->pdo))->syncPayments((string) $order['bill_no'], $viewer); } catch (Throwable) {}
        return ['refund_no' => $refundNo, 'amount' => $amount, 'raw' => $result];
    }

    /** @return array<int,array<string,mixed>> */
    public function list(int $limit = 50): array
    {
        $limit = max(1, min(200, $limit));
        try { return $this->pdo->query('SELECT * FROM sc_payment_gateway_order ORDER BY id DESC LIMIT ' . $limit)->fetchAll(PDO::FETCH_ASSOC) ?: []; } catch (Throwable) { return []; }
    }

    /** @return array<int,array<string,mixed>> */
    public function notifications(int $limit = 50): array
    {
        $limit = max(1, min(200, $limit));
        try { return $this->pdo->query('SELECT * FROM sc_payment_gateway_notify ORDER BY id DESC LIMIT ' . $limit)->fetchAll(PDO::FETCH_ASSOC) ?: []; } catch (Throwable) { return []; }
    }

    private function provider(string $code): PaymentProviderInterface
    {
        $code = strtolower(trim($code));
        if (!isset($this->providers[$code])) { throw new InvalidArgumentException('不支持的支付渠道：' . $code); }
        return $this->providers[$code];
    }

    /** @param array<string,string> $headers @param array<string,mixed> $payload */
    private function logNotify(string $provider, string $outTradeNo, array $headers, array $payload, bool $valid): void
    {
        try {
            $this->pdo->prepare('INSERT INTO sc_payment_gateway_notify (provider,out_trade_no,headers_json,payload_json,signature_valid,processed,message,created_at) VALUES (?,?,?,?,?,0,?,?)')
                ->execute([$provider, $outTradeNo, json_encode($headers, JSON_UNESCAPED_UNICODE), json_encode($payload, JSON_UNESCAPED_UNICODE), $valid ? 1 : 0, $valid ? '验签通过' : '验签失败', date('Y-m-d H:i:s')]);
        } catch (Throwable) {}
    }
}
