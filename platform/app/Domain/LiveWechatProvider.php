<?php
declare(strict_types=1);

/**
 * 微信支付 APIv3 真实适配器。
 * 请求：商户私钥 RSA-SHA256 签名；应答/回调：微信平台证书验签；回调 resource：AES-256-GCM 解密。
 * 所有密钥只从配置路径读取，不写入日志。
 */
final class LiveWechatProvider implements PaymentProviderInterface
{
    public function __construct(private readonly array $config)
    {
    }

    public function code(): string { return 'wechat'; }

    public function label(): string { return '微信支付（真实）'; }

    public function create(array $order): array
    {
        $body = json_encode([
            'appid' => (string) ($this->config['app_id'] ?? ''),
            'mchid' => (string) ($this->config['mch_id'] ?? ''),
            'description' => (string) ($order['subject'] ?? '需求账单'),
            'out_trade_no' => (string) ($order['out_trade_no'] ?? ''),
            'notify_url' => (string) ($order['notify_url'] ?? ''),
            'amount' => ['total' => (int) round((float) ($order['amount'] ?? 0) * 100), 'currency' => 'CNY'],
        ], JSON_UNESCAPED_UNICODE);
        $response = $this->request('POST', '/v3/pay/transactions/native', $body);
        return [
            'trade_no' => (string) ($response['transaction_id'] ?? ''), 'form_action' => '', 'form_params' => [],
            'pay_url' => '', 'qr_code' => (string) ($response['code_url'] ?? ''),
            'raw_response' => $response,
        ];
    }

    public function query(string $outTradeNo): array
    {
        return $this->request('GET', '/v3/pay/transactions/out-trade-no/' . rawurlencode($outTradeNo) . '?mchid=' . rawurlencode((string) ($this->config['mch_id'] ?? '')), '');
    }

    public function refund(string $outTradeNo, float $amount, string $reason): array
    {
        $body = json_encode([
            'out_trade_no' => $outTradeNo,
            'out_refund_no' => 'REF-' . strtoupper(substr(hash('sha256', $outTradeNo . ':' . $amount . ':' . microtime(true)), 0, 16)),
            'reason' => $reason,
            'amount' => ['refund' => (int) round($amount * 100), 'total' => (int) round($amount * 100), 'currency' => 'CNY'],
        ], JSON_UNESCAPED_UNICODE);
        return $this->request('POST', '/v3/refund/domestic/refunds', $body);
    }

    public function notifyPayload(array $order): array
    {
        throw new RuntimeException('真实微信支付回调由微信支付发起，不使用模拟回调载荷');
    }

    public function verifyNotify(array $headers, array $payload, ?string $rawBody = null): bool
    {
        $timestamp = (string) ($headers['wechatpay-timestamp'] ?? $headers['Wechatpay-Timestamp'] ?? '');
        $nonce = (string) ($headers['wechatpay-nonce'] ?? $headers['Wechatpay-Nonce'] ?? '');
        $signature = (string) ($headers['wechatpay-signature'] ?? $headers['Wechatpay-Signature'] ?? '');
        if ($timestamp === '' || $nonce === '' || $signature === '') { return false; }
        if (!ctype_digit($timestamp) || abs(time() - (int) $timestamp) > 300) { return false; }
        $body = $rawBody ?? json_encode($payload, JSON_UNESCAPED_UNICODE);
        $platformKey = $this->readPublicKey('platform_cert_path');
        if ($platformKey === '') { return false; }
        return openssl_verify($timestamp . "\n" . $nonce . "\n" . $body . "\n", base64_decode($signature, true) ?: '', $platformKey, OPENSSL_ALGO_SHA256) === 1;
    }

    public function parseNotify(array $headers, array $payload, ?string $rawBody = null): array
    {
        if (!$this->verifyNotify($headers, $payload, $rawBody)) { throw new RuntimeException('微信回调验签失败'); }
        $resource = (array) ($payload['resource'] ?? []);
        $plain = $this->decryptResource($resource);
        return [
            'out_trade_no' => (string) ($plain['out_trade_no'] ?? ''),
            'trade_no' => (string) ($plain['transaction_id'] ?? ''),
            'amount' => ((int) ($plain['amount']['total'] ?? 0)) / 100,
            'success' => (string) ($plain['trade_state'] ?? '') === 'SUCCESS',
            'raw' => $plain,
        ];
    }

    /** 供离线测试/排查使用：生成请求签名头。 */
    public function authorization(string $method, string $path, string $body): string
    {
        $timestamp = (string) time();
        $nonce = bin2hex(random_bytes(16));
        $message = strtoupper($method) . "\n" . $path . "\n" . $timestamp . "\n" . $nonce . "\n" . $body . "\n";
        $privateKey = $this->readPrivateKey();
        if ($privateKey === '') { throw new RuntimeException('微信商户私钥未配置'); }
        $signature = '';
        if (openssl_sign($message, $signature, $privateKey, OPENSSL_ALGO_SHA256) !== true) { throw new RuntimeException('微信请求签名失败'); }
        $serial = (string) ($this->config['serial_no'] ?? '');
        return 'WECHATPAY2-SHA256-RSA2048 mchid="' . (string) ($this->config['mch_id'] ?? '') . '",nonce_str="' . $nonce . '",signature="' . base64_encode($signature) . '",timestamp="' . $timestamp . '",serial_no="' . $serial . '"';
    }

    /** @return array<string,mixed> */
    private function request(string $method, string $path, string $body): array
    {
        $ch = curl_init('https://api.mch.weixin.qq.com' . $path);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json', 'Authorization: ' . $this->authorization($method, $path, $body)],
        ]);
        if ($body !== '') { curl_setopt($ch, CURLOPT_POSTFIELDS, $body); }
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        if ($raw === false || $status >= 400) { throw new RuntimeException('微信支付网关请求失败：' . ($error !== '' ? $error : 'HTTP ' . $status)); }
        $decoded = json_decode((string) $raw, true);
        return is_array($decoded) ? $decoded : ['raw' => $raw];
    }

    /** @param array<string,mixed> $resource @return array<string,mixed> */
    private function decryptResource(array $resource): array
    {
        $key = (string) ($this->config['api_v3_key'] ?? '');
        if (strlen($key) !== 32) { throw new RuntimeException('微信 APIv3 Key 必须为 32 字节'); }
        $ciphertext = base64_decode((string) ($resource['ciphertext'] ?? ''), true);
        if ($ciphertext === false || strlen($ciphertext) <= 16) { throw new RuntimeException('微信回调密文非法'); }
        $tag = substr($ciphertext, -16);
        $cipher = substr($ciphertext, 0, -16);
        $plain = openssl_decrypt($cipher, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, base64_decode((string) ($resource['nonce'] ?? ''), true) ?: '', $tag, (string) ($resource['associated_data'] ?? ''));
        if ($plain === false) { throw new RuntimeException('微信回调解密失败'); }
        $decoded = json_decode($plain, true);
        return is_array($decoded) ? $decoded : [];
    }

    private function readPrivateKey(): string
    {
        $path = (string) ($this->config['merchant_private_key_path'] ?? '');
        return $path !== '' && is_file($path) ? (string) file_get_contents($path) : '';
    }

    private function readPublicKey(string $field): string
    {
        $path = (string) ($this->config[$field] ?? '');
        if ($path === '' || !is_file($path)) { return ''; }
        $contents = (string) file_get_contents($path);
        if (str_contains($contents, 'BEGIN CERTIFICATE')) { return openssl_pkey_get_public($contents) ?: ''; }
        return $contents;
    }
}
