<?php
declare(strict_types=1);

/**
 * 银联全渠道真实适配器。
 * 网关支付表单签名、后台通知验签；密钥/证书只从部署路径读取。
 */
final class LiveUnionPayProvider implements PaymentProviderInterface
{
    public function __construct(private readonly array $config)
    {
    }

    public function code(): string { return 'unionpay'; }

    public function label(): string { return '银联全渠道（真实）'; }

    public function create(array $order): array
    {
        $params = [
            'version' => '5.1.0', 'encoding' => 'utf-8', 'signMethod' => '01', 'txnType' => '01', 'txnSubType' => '01',
            'bizType' => '000201', 'channelType' => '07', 'accessType' => '0', 'currencyCode' => '156',
            'merId' => (string) ($this->config['mer_id'] ?? ''), 'orderId' => (string) ($order['out_trade_no'] ?? ''),
            'txnTime' => date('YmdHis'), 'txnAmt' => (string) (int) round((float) ($order['amount'] ?? 0) * 100),
            'frontUrl' => (string) ($this->config['front_url'] ?? ''), 'backUrl' => (string) ($order['notify_url'] ?? ''),
            'certId' => (string) ($this->config['cert_id'] ?? ''),
        ];
        $params['signature'] = $this->sign($params);
        return ['trade_no' => '', 'form_action' => (string) ($this->config['gateway'] ?? 'https://gateway.95516.com/gateway/api/frontTransReq.do'), 'form_params' => $params, 'pay_url' => '', 'qr_code' => null, 'raw_response' => ['signed' => true]];
    }

    public function query(string $outTradeNo): array
    {
        return $this->call(['txnType' => '00', 'orderId' => $outTradeNo]);
    }

    public function refund(string $outTradeNo, float $amount, string $reason): array
    {
        return $this->call(['txnType' => '04', 'orderId' => $outTradeNo, 'txnAmt' => (string) (int) round($amount * 100), 'reason' => $reason]);
    }

    public function notifyPayload(array $order): array
    {
        throw new RuntimeException('真实银联回调由银联发起，不使用模拟回调载荷');
    }

    public function verifyNotify(array $headers, array $payload, ?string $rawBody = null): bool
    {
        $signature = (string) ($payload['signature'] ?? '');
        if ($signature === '') { return false; }
        $publicKey = $this->readPublicKey();
        if ($publicKey === '') { return false; }
        $data = $this->canonical($payload);
        return openssl_verify($data, base64_decode($signature, true) ?: '', $publicKey, OPENSSL_ALGO_SHA256) === 1;
    }

    public function parseNotify(array $headers, array $payload, ?string $rawBody = null): array
    {
        return [
            'out_trade_no' => (string) ($payload['orderId'] ?? ''), 'trade_no' => (string) ($payload['queryId'] ?? ''),
            'amount' => ((int) ($payload['txnAmt'] ?? 0)) / 100,
            'success' => (string) ($payload['respCode'] ?? '') === '00',
            'raw' => $payload,
        ];
    }

    /** @param array<string,mixed> $payload */
    private function sign(array $payload): string
    {
        $privateKey = $this->readPrivateKey();
        if ($privateKey === '') { throw new RuntimeException('银联私钥未配置'); }
        $signature = '';
        if (openssl_sign($this->canonical($payload), $signature, $privateKey, OPENSSL_ALGO_SHA256) !== true) { throw new RuntimeException('银联签名失败'); }
        return base64_encode($signature);
    }

    /** @param array<string,mixed> $payload */
    private function canonical(array $payload): string
    {
        unset($payload['signature']);
        ksort($payload);
        $pairs = [];
        foreach ($payload as $key => $value) {
            if (in_array($value, ['', null], true) || is_array($value)) { continue; }
            $pairs[] = $key . '=' . $value;
        }
        return implode('&', $pairs);
    }

    /** @param array<string,mixed> $extra @return array<string,mixed> */
    private function call(array $extra): array
    {
        $params = array_merge([
            'version' => '5.1.0', 'encoding' => 'utf-8', 'signMethod' => '01', 'bizType' => '000201',
            'channelType' => '07', 'accessType' => '0', 'currencyCode' => '156',
            'merId' => (string) ($this->config['mer_id'] ?? ''), 'txnTime' => date('YmdHis'),
        ], $extra);
        $params['signature'] = $this->sign($params);
        $ch = curl_init((string) ($this->config['backend_gateway'] ?? 'https://gateway.95516.com/gateway/api/backTransReq.do'));
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_POSTFIELDS => http_build_query($params)]);
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if ($raw === false || $status >= 400) { throw new RuntimeException('银联网关请求失败：HTTP ' . $status); }
        parse_str((string) $raw, $parsed);
        return is_array($parsed) ? $parsed : ['raw' => $raw];
    }

    private function readPrivateKey(): string
    {
        $path = (string) ($this->config['cert_path'] ?? '');
        if ($path === '' || !is_file($path)) { return ''; }
        $contents = (string) file_get_contents($path);
        $password = (string) ($this->config['cert_password'] ?? '');
        $key = openssl_pkey_get_private($contents, $password);
        return $key === false ? '' : $contents;
    }

    private function readPublicKey(): string
    {
        $path = (string) ($this->config['public_cert_path'] ?? '');
        if ($path === '' || !is_file($path)) { return ''; }
        $contents = (string) file_get_contents($path);
        if (str_contains($contents, 'BEGIN CERTIFICATE')) { return openssl_pkey_get_public($contents) ?: ''; }
        return $contents;
    }
}
