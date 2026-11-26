<?php
declare(strict_types=1);

/** Sandbox channel adapter: HMAC callback + RSA public-key verification foundation. */
final class SandboxPaymentChannel implements PaymentChannelSpi
{
    public function __construct(private readonly string $secret, private readonly string $merchantId)
    {
        if (strlen($secret) < 16 || $merchantId === '') { throw new InvalidArgumentException('沙箱渠道配置非法'); }
    }

    public function code(): string
    {
        return 'sandbox';
    }

    public function createOrder(array $intent): array
    {
        foreach (['order_no', 'amount', 'currency'] as $k) { if (!isset($intent[$k])) { throw new InvalidArgumentException('缺少下单字段: ' . $k); } }
        if ((float) $intent['amount'] <= 0) { throw new InvalidArgumentException('金额非法'); }
        $channelOrderNo = 'SBX-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(5)), 0, 10));
        $canonical = $channelOrderNo . '|' . $this->merchantId . '|' . number_format((float) $intent['amount'], 4, '.', '') . '|' . (string) $intent['currency'];
        return ['channel' => 'sandbox', 'merchant_id' => $this->merchantId, 'channel_order_no' => $channelOrderNo, 'pay_params' => ['channel_order_no' => $channelOrderNo], 'signature' => hash_hmac('sha256', $canonical, $this->secret)];
    }

    public function verifyCallback(array $payload, string $signature): bool
    {
        $canonical = implode('|', [(string) ($payload['channel_order_no'] ?? ''), (string) ($payload['transaction_id'] ?? ''), number_format((float) ($payload['amount'] ?? 0), 4, '.', ''), (string) ($payload['status'] ?? ''), (string) (int) ($payload['timestamp'] ?? 0)]);
        return $signature !== '' && hash_equals(hash_hmac('sha256', $canonical, $this->secret), $signature);
    }

    public function refund(array $payload): array
    {
        if ((float) ($payload['amount'] ?? 0) <= 0) { throw new InvalidArgumentException('退款金额非法'); }
        return ['channel' => 'sandbox', 'status' => 'processing', 'refund_no' => 'SBR-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8))];
    }

    public function verifyRsa(string $data, string $signature, string $publicKey): bool
    {
        if ($publicKey === '' || $signature === '') { return false; }
        $key = openssl_pkey_get_public($publicKey);
        if ($key === false) { return false; }
        $raw = base64_decode($signature, true);
        if ($raw === false) { return false; }
        return openssl_verify($data, $raw, $key, OPENSSL_ALGO_SHA256) === 1;
    }
}
