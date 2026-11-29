<?php
declare(strict_types=1);

/** 渠道退款业务结果守卫：HTTP 成功不代表退款成功。 */
final class PaymentProviderResultGuard
{
    /** @param array<string,mixed> $result */
    public static function assertRefundAccepted(string $providerCode, array $result): void
    {
        if ($providerCode === 'alipay') {
            $response = (array) ($result['alipay_trade_refund_response'] ?? []);
            if ($response !== [] && (string) ($response['code'] ?? '') !== '10000') {
                throw new RuntimeException('支付宝退款失败：' . (string) ($response['sub_msg'] ?? $response['msg'] ?? '未知错误'));
            }
        } elseif ($providerCode === 'wechat') {
            if ((string) ($result['code'] ?? '') !== '') {
                throw new RuntimeException('微信退款失败：' . (string) ($result['message'] ?? $result['code']));
            }
        } elseif ($providerCode === 'unionpay') {
            if (isset($result['respCode']) && (string) $result['respCode'] !== '00') {
                throw new RuntimeException('银联退款失败：' . (string) ($result['respMsg'] ?? $result['respCode']));
            }
        }
    }
}
