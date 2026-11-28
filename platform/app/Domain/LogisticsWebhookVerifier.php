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

    public static function timestampValid(int $timestamp, int $now, int $windowSeconds = 300): bool
    {
        if ($windowSeconds < 1) { return false; }
        return $timestamp > 0 && abs($now - $timestamp) <= $windowSeconds;
    }

    /** v2：签名覆盖 timestamp 与 nonce，防止头被替换。 */
    public static function signV2(string $payload, int $timestamp, string $nonce, string $secret): string
    {
        return 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $nonce . '.' . $payload, $secret);
    }

    public static function verifyV2(string $payload, int $timestamp, string $nonce, string $signature, string $secret): bool
    {
        if ($secret === '' || $signature === '' || $timestamp < 1 || $nonce === '') { return false; }
        return hash_equals(self::signV2($payload, $timestamp, $nonce, $secret), trim($signature));
    }
}
