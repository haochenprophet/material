<?php
declare(strict_types=1);

/** 银联全渠道模拟渠道：模拟网关支付表单、查询、退款、后台通知验签。 */
final class MockUnionPayProvider implements PaymentProviderInterface
{
    private const SECRET = 'mock-unionpay-secret';

    public function code(): string { return 'unionpay'; }

    public function label(): string { return '银联全渠道（模拟）'; }

    public function create(array $order): array
    {
        $outTradeNo = (string) ($order['out_trade_no'] ?? '');
        $payload = [
            'version' => '5.1.0', 'encoding' => 'utf-8', 'txnType' => '01', 'txnSubType' => '01',
            'bizType' => '000201', 'signMethod' => 'MOCK_SHA256', 'channelType' => '07',
            'orderId' => $outTradeNo, 'txnAmt' => (string) (int) round((float) ($order['amount'] ?? 0) * 100),
            'currencyCode' => '156', 'frontUrl' => '/demands/pay/mock/unionpay', 'backUrl' => (string) ($order['notify_url'] ?? ''),
        ];
        $payload['signature'] = $this->sign($payload);
        return [
            'trade_no' => 'MOCK-UP-' . strtoupper(substr(hash('sha256', $outTradeNo), 0, 12)),
            'form_action' => '/demands/pay/mock/unionpay', 'form_params' => $payload,
            'pay_url' => '/demands/pay/mock/unionpay?orderId=' . rawurlencode($outTradeNo), 'qr_code' => null,
            'raw_response' => ['respCode' => '00', 'respMsg' => 'Success', 'form' => true],
        ];
    }

    public function query(string $outTradeNo): array
    {
        return ['respCode' => '00', 'origRespCode' => '00', 'orderId' => $outTradeNo];
    }

    public function refund(string $outTradeNo, float $amount, string $reason): array
    {
        return ['respCode' => '00', 'orderId' => $outTradeNo, 'txnAmt' => (string) (int) round($amount * 100), 'reason' => $reason];
    }

    public function notifyPayload(array $order): array
    {
        $payload = [
            'orderId' => (string) ($order['out_trade_no'] ?? ''), 'queryId' => (string) ($order['trade_no'] ?? ''),
            'respCode' => (string) ($order['respCode'] ?? '00'), 'txnAmt' => (string) (int) round((float) ($order['amount'] ?? 0) * 100),
            'txnTime' => date('YmdHis'), 'signMethod' => 'MOCK_SHA256',
        ];
        $payload['signature'] = $this->sign($payload);
        return ['headers' => ['X-Mock-UnionPay-Signature' => (string) $payload['signature'], 'Content-Type' => 'application/x-www-form-urlencoded'], 'payload' => $payload];
    }

    public function verifyNotify(array $headers, array $payload, ?string $rawBody = null): bool
    {
        $signature = (string) ($headers['X-Mock-UnionPay-Signature'] ?? $headers['x-mock-unionpay-signature'] ?? ($payload['signature'] ?? ''));
        return $signature !== '' && hash_equals($this->sign($payload), $signature);
    }

    public function parseNotify(array $headers, array $payload, ?string $rawBody = null): array
    {
        return [
            'out_trade_no' => (string) ($payload['orderId'] ?? ''),
            'trade_no' => (string) ($payload['queryId'] ?? ''),
            'amount' => ((int) ($payload['txnAmt'] ?? 0)) / 100,
            'success' => (string) ($payload['respCode'] ?? '') === '00',
            'raw' => $payload,
        ];
    }

    /** @param array<string,mixed> $payload */
    private function sign(array $payload): string
    {
        unset($payload['signature']);
        ksort($payload);
        $pairs = [];
        foreach ($payload as $key => $value) { if ($value !== '' && !is_array($value)) { $pairs[] = $key . '=' . $value; } }
        return hash_hmac('sha256', implode('&', $pairs), self::SECRET);
    }
}
