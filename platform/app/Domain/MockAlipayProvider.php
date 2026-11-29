<?php
declare(strict_types=1);

/** 支付宝模拟渠道：模拟 alipay.trade.page.pay / trade.query / trade.refund / 异步通知验签。 */
final class MockAlipayProvider implements PaymentProviderInterface
{
    private const SECRET = 'mock-alipay-rsa2-secret';

    public function code(): string { return 'alipay'; }

    public function label(): string { return '支付宝（模拟）'; }

    public function create(array $order): array
    {
        $payload = [
            'app_id' => '2026MOCKALIPAY', 'method' => 'alipay.trade.page.pay', 'charset' => 'utf-8',
            'sign_type' => 'MOCK_RSA2', 'version' => '1.0', 'notify_url' => (string) ($order['notify_url'] ?? ''),
            'biz_content' => json_encode(['out_trade_no' => (string) ($order['out_trade_no'] ?? ''), 'total_amount' => number_format((float) ($order['amount'] ?? 0), 2, '.', ''), 'subject' => (string) ($order['subject'] ?? '需求账单'), 'product_code' => 'FAST_INSTANT_TRADE_PAY'], JSON_UNESCAPED_UNICODE),
        ];
        $payload['sign'] = $this->sign($payload);
        return [
            'trade_no' => 'MOCK-ALI-' . strtoupper(substr(hash('sha256', (string) ($order['out_trade_no'] ?? '')), 0, 12)),
            'form_action' => '/demands/pay/mock/alipay', 'form_params' => $payload,
            'pay_url' => '/demands/pay/mock/alipay?out_trade_no=' . rawurlencode((string) ($order['out_trade_no'] ?? '')),
            'qr_code' => null, 'raw_response' => ['code' => '10000', 'msg' => 'Success', 'page_pay' => true],
        ];
    }

    public function query(string $outTradeNo): array
    {
        return ['code' => '10000', 'msg' => 'Success', 'out_trade_no' => $outTradeNo, 'trade_status' => 'TRADE_SUCCESS'];
    }

    public function refund(string $outTradeNo, float $amount, string $reason): array
    {
        return ['code' => '10000', 'msg' => 'Success', 'refund_fee' => number_format($amount, 2, '.', ''), 'out_trade_no' => $outTradeNo, 'reason' => $reason];
    }

    public function notifyPayload(array $order): array
    {
        $payload = [
            'app_id' => '2026MOCKALIPAY', 'out_trade_no' => (string) ($order['out_trade_no'] ?? ''),
            'trade_no' => (string) ($order['trade_no'] ?? ''), 'trade_status' => (string) ($order['trade_status'] ?? 'TRADE_SUCCESS'),
            'total_amount' => number_format((float) ($order['amount'] ?? 0), 2, '.', ''), 'sign_type' => 'MOCK_RSA2',
        ];
        $payload['sign'] = $this->sign($payload);
        return ['headers' => ['X-Mock-Alipay-Signature' => (string) $payload['sign'], 'Content-Type' => 'application/x-www-form-urlencoded'], 'payload' => $payload];
    }

    public function verifyNotify(array $headers, array $payload, ?string $rawBody = null): bool
    {
        $sign = (string) ($headers['X-Mock-Alipay-Signature'] ?? $headers['x-mock-alipay-signature'] ?? ($payload['sign'] ?? ''));
        return $sign !== '' && hash_equals($this->sign($payload), $sign);
    }

    public function parseNotify(array $headers, array $payload, ?string $rawBody = null): array
    {
        return [
            'out_trade_no' => (string) ($payload['out_trade_no'] ?? ''),
            'trade_no' => (string) ($payload['trade_no'] ?? ''),
            'amount' => (float) ($payload['total_amount'] ?? 0),
            'success' => in_array((string) ($payload['trade_status'] ?? ''), ['TRADE_SUCCESS', 'TRADE_FINISHED'], true),
            'raw' => $payload,
        ];
    }

    /** @param array<string,mixed> $payload */
    private function sign(array $payload): string
    {
        unset($payload['sign']);
        ksort($payload);
        $pairs = [];
        foreach ($payload as $key => $value) { if ($value !== '' && !is_array($value)) { $pairs[] = $key . '=' . $value; } }
        return hash_hmac('sha256', implode('&', $pairs), self::SECRET);
    }
}
