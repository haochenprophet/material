<?php
declare(strict_types=1);

/** 支付渠道工厂：按 PAYMENT_MODE 选择模拟或真实适配器。 */
final class PaymentProviderFactory
{
    /** @var array<string,mixed> */
    private array $config;

    public function __construct(?array $config = null)
    {
        $file = PLATFORM_PATH . '/config/payment.php';
        $this->config = $config ?? (is_file($file) ? (array) require $file : ['mode' => 'mock', 'providers' => []]);
    }

    public function mode(): string
    {
        return (string) ($this->config['mode'] ?? 'mock');
    }

    public function make(string $code): PaymentProviderInterface
    {
        $code = strtolower(trim($code));
        if ($this->mode() === 'live') {
            $providerConfig = (array) ($this->config['providers'][$code] ?? []);
            return match ($code) {
                'alipay' => new LiveAlipayProvider($providerConfig),
                'wechat' => new LiveWechatProvider($providerConfig),
                'unionpay' => new LiveUnionPayProvider($providerConfig),
                default => throw new InvalidArgumentException('不支持的支付渠道：' . $code),
            };
        }
        return match ($code) {
            'alipay' => new MockAlipayProvider(),
            'wechat' => new MockWechatProvider(),
            'unionpay' => new MockUnionPayProvider(),
            default => throw new InvalidArgumentException('不支持的支付渠道：' . $code),
        };
    }

    /** @return array<string,PaymentProviderInterface> */
    public function all(): array
    {
        $out = [];
        foreach (['alipay', 'wechat', 'unionpay'] as $code) { $out[$code] = $this->make($code); }
        return $out;
    }
}
