<?php
declare(strict_types=1);

/** 真实支付接入就绪检查：只读配置与证书存在性，不输出密钥内容。 */
final class PaymentLiveReadinessService
{
    /** @return array<string,mixed> */
    public function readiness(): array
    {
        $file = PLATFORM_PATH . '/config/payment.php';
        $config = is_file($file) ? (array) require $file : [];
        $mode = (string) ($config['mode'] ?? 'mock');
        $providers = (array) ($config['providers'] ?? []);
        $out = ['mode' => $mode, 'providers' => []];
        $required = [
            'alipay' => ['app_id', 'private_key_path', 'alipay_public_key_path'],
            'wechat' => ['mch_id', 'app_id', 'api_v3_key', 'merchant_private_key_path', 'merchant_cert_path', 'platform_cert_path'],
            'unionpay' => ['mer_id', 'cert_path', 'cert_password', 'public_cert_path'],
        ];
        foreach ($required as $provider => $keys) {
            $row = (array) ($providers[$provider] ?? []);
            $missing = [];
            foreach ($keys as $key) {
                $value = (string) ($row[$key] ?? '');
                if ($value === '') { $missing[] = $key; continue; }
                if (str_ends_with($key, '_path') && !is_file($value)) { $missing[] = $key . '（文件不存在）'; }
            }
            $out['providers'][$provider] = ['ready' => $missing === [], 'missing' => $missing];
        }
        return $out;
    }
}
