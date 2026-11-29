<?php
declare(strict_types=1);

/** 支付渠道适配器统一接口：真实渠道与模拟渠道共用。 */
interface PaymentProviderInterface
{
    public function code(): string;

    public function label(): string;

    /** @param array<string,mixed> $order @return array<string,mixed> */
    public function create(array $order): array;

    /** @return array<string,mixed> */
    public function query(string $outTradeNo): array;

    /** @return array<string,mixed> */
    public function refund(string $outTradeNo, float $amount, string $reason): array;

    /** @param array<string,mixed> $order @return array{headers:array<string,string>,payload:array<string,mixed>} */
    public function notifyPayload(array $order): array;

    /** @param array<string,string> $headers @param array<string,mixed> $payload */
    public function verifyNotify(array $headers, array $payload, ?string $rawBody = null): bool;

    /** @param array<string,string> $headers @param array<string,mixed> $payload @return array<string,mixed> */
    public function parseNotify(array $headers, array $payload, ?string $rawBody = null): array;
}
