<?php
declare(strict_types=1);

/** 微信支付 APIv3 模拟渠道：模拟 Native 下单、查询、退款、回调验签（真实环境使用 RSA 与 AES-GCM）。 */
final class MockWechatProvider implements PaymentProviderInterface
{
    private const API_V3_KEY = 'mock-wechat-apiv3-key-32bytes!!';

    public function code(): string { return 'wechat'; }

    public function label(): string { return '微信支付（模拟）'; }

    public function create(array $order): array
    {
        $outTradeNo = (string) ($order['out_trade_no'] ?? '');
        $payload = [
            'appid' => 'wxmock2026', 'mchid' => '1900000001', 'description' => (string) ($order['subject'] ?? '需求账单'),
            'out_trade_no' => $outTradeNo,
            'notify_url' => (string) ($order['notify_url'] ?? ''),
            'amount' => ['total' => (int) round((float) ($order['amount'] ?? 0) * 100), 'currency' => 'CNY'],
        ];
        $codeUrl = 'weixin://wxpay/bizpayurl?pr=MOCK' . strtoupper(substr(hash('sha256', $outTradeNo), 0, 10));
        return [
            'trade_no' => 'MOCK-WX-' . strtoupper(substr(hash('sha256', $outTradeNo), 0, 12)),
            'form_action' => '', 'form_params' => [], 'pay_url' => '/demands/pay/mock/wechat?out_trade_no=' . rawurlencode($outTradeNo),
            'qr_code' => $codeUrl, 'raw_response' => ['code' => 'SUCCESS', 'message' => 'OK', 'code_url' => $codeUrl, 'request' => $payload],
        ];
    }

    public function query(string $outTradeNo): array
    {
        return ['code' => 'SUCCESS', 'out_trade_no' => $outTradeNo, 'trade_state' => 'SUCCESS'];
    }

    public function refund(string $outTradeNo, float $amount, string $reason): array
    {
        return ['code' => 'SUCCESS', 'out_trade_no' => $outTradeNo, 'refund' => (int) round($amount * 100), 'reason' => $reason];
    }

    public function notifyPayload(array $order): array
    {
        $payload = [
            'id' => 'mock-notify-' . substr(hash('sha256', (string) ($order['out_trade_no'] ?? '')), 0, 12),
            'event_type' => (string) ($order['trade_state'] ?? 'TRANSACTION.SUCCESS'),
            'resource' => [
                'out_trade_no' => (string) ($order['out_trade_no'] ?? ''),
                'transaction_id' => (string) ($order['trade_no'] ?? ''),
                'trade_state' => (string) ($order['trade_state'] ?? 'SUCCESS'),
                'amount' => ['total' => (int) round((float) ($order['amount'] ?? 0) * 100)],
            ],
        ];
        $timestamp = (string) time(); $nonce = bin2hex(random_bytes(8));
        $headers = ['Wechatpay-Timestamp' => $timestamp, 'Wechatpay-Nonce' => $nonce, 'Wechatpay-Signature' => $this->sign($timestamp, $nonce, $payload)];
        return ['headers' => $headers, 'payload' => $payload];
    }

    public function verifyNotify(array $headers, array $payload, ?string $rawBody = null): bool
    {
        $timestamp = (string) ($headers['Wechatpay-Timestamp'] ?? $headers['wechatpay-timestamp'] ?? '');
        $nonce = (string) ($headers['Wechatpay-Nonce'] ?? $headers['wechatpay-nonce'] ?? '');
        $signature = (string) ($headers['Wechatpay-Signature'] ?? $headers['wechatpay-signature'] ?? '');
        return $timestamp !== '' && $nonce !== '' && $signature !== '' && hash_equals($this->sign($timestamp, $nonce, $payload), $signature);
    }

    public function parseNotify(array $headers, array $payload, ?string $rawBody = null): array
    {
        $resource = (array) ($payload['resource'] ?? []);
        return [
            'out_trade_no' => (string) ($resource['out_trade_no'] ?? ''),
            'trade_no' => (string) ($resource['transaction_id'] ?? ''),
            'amount' => ((int) ($resource['amount']['total'] ?? 0)) / 100,
            'success' => (string) ($resource['trade_state'] ?? ($payload['event_type'] ?? '')) === 'SUCCESS' || (string) ($payload['event_type'] ?? '') === 'TRANSACTION.SUCCESS',
            'raw' => $payload,
        ];
    }

    /** @param array<string,mixed> $payload */
    private function sign(string $timestamp, string $nonce, array $payload): string
    {
        return hash_hmac('sha256', $timestamp . "\n" . $nonce . "\n" . json_encode($payload, JSON_UNESCAPED_UNICODE) . "\n", self::API_V3_KEY);
    }
}
