<?php
declare(strict_types=1);
/** 承运商 webhook 签名：HMAC-SHA256，常量时间比较。 */
final class LogisticsWebhookVerifier
{
    public static function sign(string $payload, string $secret): string
    {
        return 'sha256=' . hash_hmac('sha256', $payload, $secret);
    }

    public static function verify(string $payload, string $signature, string $secret): bool
    {
        if ($secret === '' || $signature === '') { return false; }
        $expected = self::sign($payload, $secret);
        return hash_equals($expected, trim($signature));
    }
}
