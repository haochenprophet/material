<?php
declare(strict_types=1);

/** Channel SPI: every sandbox/production adapter must implement this contract. */
interface PaymentChannelSpi
{
    public function code(): string;

    public function createOrder(array $intent): array;

    public function verifyCallback(array $payload, string $signature): bool;

    public function refund(array $payload): array;
}
