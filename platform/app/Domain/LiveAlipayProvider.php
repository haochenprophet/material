<?php
declare(strict_types=1);

/**
 * 支付宝电脑网站支付真实适配器（RSA2）。
 * 只做参数构造、签名、验签与网关请求；不要把私钥写入代码或日志。
 */
final class LiveAlipayProvider implements PaymentProviderInterface
{
    public function __construct(private readonly array $config)
    {
    }

    public function code(): string { return 'alipay'; }

    public function label(): string { return '支付宝（真实）'; }

    public function create(array $order): array
    {
        $params = [
            'app_id' => (string) ($this->config['app_id'] ?? ''),
            'method' => 'alipay.trade.page.pay', 'format' => 'JSON', 'charset' => 'utf-8',
            'sign_type' => 'RSA2', 'timestamp' => date('Y-m-d H:i:s'), 'version' => '1.0',
            'notify_url' => (string) ($order['notify_url'] ?? ''),
            'return_url' => (string) ($order['return_url'] ?? ($this->config['return_url'] ?? '')),
            'biz_content' => json_encode([
                'out_trade_no' => (string) ($order['out_trade_no'] ?? ''),
                'total_amount' => number_format((float) ($order['amount'] ?? 0), 2, '.', ''),
                'subject' => (string) ($order['subject'] ?? '需求账单'),
                'product_code' => 'FAST_INSTANT_TRADE_PAY',
            ], JSON_UNESCAPED_UNICODE),
        ];
        $params['sign'] = $this->sign($params);
        return ['trade_no' => '', 'form_action' => (string) ($this->config['gateway'] ?? 'https://openapi.alipay.com/gateway.do'), 'form_params' => $params, 'pay_url' => '', 'qr_code' => null, 'raw_response' => ['signed' => true]];
    }

    public function query(string $outTradeNo): array
    {
        return $this->call('alipay.trade.query', ['out_trade_no' => $outTradeNo]);
    }

    public function refund(string $outTradeNo, float $amount, string $reason): array
    {
        return $this->call('alipay.trade.refund', ['out_trade_no' => $outTradeNo, 'refund_amount' => number_format($amount, 2, '.', ''), 'refund_reason' => $reason]);
    }

    public function notifyPayload(array $order): array
    {
        throw new RuntimeException('真实支付宝回调由支付宝发起，不使用模拟回调载荷');
    }

    public function verifyNotify(array $headers, array $payload, ?string $rawBody = null): bool
    {
        $sign = (string) ($payload['sign'] ?? '');
        if ($sign === '') { return false; }
        $publicKey = $this->readKey('alipay_public_key_path');
        if ($publicKey === '') { return false; }
        $data = $this->canonical($payload);
        return openssl_verify($data, base64_decode($sign, true) ?: '', $publicKey, OPENSSL_ALGO_SHA256) === 1;
    }

    public function parseNotify(array $headers, array $payload, ?string $rawBody = null): array
    {
        return ['out_trade_no' => (string) ($payload['out_trade_no'] ?? ''), 'trade_no' => (string) ($payload['trade_no'] ?? ''), 'amount' => (float) ($payload['total_amount'] ?? 0), 'success' => in_array((string) ($payload['trade_status'] ?? ''), ['TRADE_SUCCESS', 'TRADE_FINISHED'], true), 'raw' => $payload];
    }

    /** @param array<string,mixed> $payload */
    private function sign(array $payload): string
    {
        $privateKey = $this->readKey('private_key_path');
        if ($privateKey === '') { throw new RuntimeException('支付宝私钥未配置'); }
        $signature = '';
        if (openssl_sign($this->canonical($payload), $signature, $privateKey, OPENSSL_ALGO_SHA256) !== true) { throw new RuntimeException('支付宝签名失败'); }
        return base64_encode($signature);
    }

    /** @param array<string,mixed> $payload */
    private function canonical(array $payload): string
    {
        unset($payload['sign'], $payload['sign_type']);
        ksort($payload);
        $pairs = [];
        foreach ($payload as $key => $value) {
            if ($value === '' || $value === null || is_array($value)) { continue; }
            $pairs[] = $key . '=' . $value;
        }
        return implode('&', $pairs);
    }

    private function readKey(string $field): string
    {
        $path = (string) ($this->config[$field] ?? '');
        if ($path === '' || !is_file($path) || !is_readable($path)) { return ''; }
        return (string) file_get_contents($path);
    }

    /** @param array<string,mixed> $biz @return array<string,mixed> */
    private function call(string $method, array $biz): array
    {
        $params = [
            'app_id' => (string) ($this->config['app_id'] ?? ''), 'method' => $method, 'format' => 'JSON',
            'charset' => 'utf-8', 'sign_type' => 'RSA2', 'timestamp' => date('Y-m-d H:i:s'), 'version' => '1.0',
            'biz_content' => json_encode($biz, JSON_UNESCAPED_UNICODE),
        ];
        $params['sign'] = $this->sign($params);
        $ch = curl_init((string) ($this->config['gateway'] ?? 'https://openapi.alipay.com/gateway.do'));
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_POSTFIELDS => http_build_query($params)]);
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if ($raw === false || $status >= 400) { throw new RuntimeException('支付宝网关请求失败：HTTP ' . $status); }
        $decoded = json_decode((string) $raw, true);
        return is_array($decoded) ? $decoded : ['raw' => $raw];
    }
}
