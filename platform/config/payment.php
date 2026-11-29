<?php
declare(strict_types=1);

/**
 * 支付渠道配置。
 * 当前默认 mock：不发起真实网络请求，不保存真实密钥。
 * 上线时：mode 改为 live，补齐各渠道商户号/证书路径/回调域名，并实现对应 Live Provider。
 * 不要把私钥、APIv3 Key、证书密码提交到仓库。
 */
return [
    'mode' => getenv('PAYMENT_MODE') ?: 'mock',
    'notify_base_url' => getenv('PAYMENT_NOTIFY_BASE_URL') ?: '',
    'providers' => [
        'alipay' => [
            'label' => '支付宝',
            'app_id' => '',
            'gateway' => 'https://openapi.alipay.com/gateway.do',
            'notify_path' => '/demands/pay/notify/alipay',
            'private_key_path' => '',
            'alipay_public_key_path' => '',
        ],
        'wechat' => [
            'label' => '微信支付',
            'mch_id' => '',
            'app_id' => '',
            'api_v3_key' => '',
            'merchant_private_key_path' => '',
            'serial_no' => '',
            'merchant_cert_path' => '',
            'platform_cert_path' => '',
            'notify_path' => '/demands/pay/notify/wechat',
        ],
        'unionpay' => [
            'label' => '银联全渠道',
            'mer_id' => '',
            'cert_path' => '',
            'cert_password' => '',
            'public_cert_path' => '',
            'cert_id' => '',
            'gateway' => 'https://gateway.95516.com/gateway/api/frontTransReq.do',
            'backend_gateway' => 'https://gateway.95516.com/gateway/api/backTransReq.do',
            'notify_path' => '/demands/pay/notify/unionpay',
        ],
    ],
];
