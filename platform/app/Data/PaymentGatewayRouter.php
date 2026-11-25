<?php
declare(strict_types=1);

/** Payment gateway routing: capability, health, fee and priority with fallback. */
final class PaymentGatewayRouter
{
    /** @param array<string,array{methods:array<int,string>,min:float,max:float,fee_rate:float,fixed_fee:float,priority:int,healthy:bool}> $gateways */
    public function __construct(private readonly array $gateways)
    {
        if ($gateways === []) { throw new InvalidArgumentException('支付网关为空'); }
    }

    /** @return array<int,array{gateway:string,fee:float}> */
    public function route(string $method, float $amount): array
    {
        if ($amount <= 0) { throw new InvalidArgumentException('金额非法'); }
        $out = [];
        foreach ($this->gateways as $name => $g) {
            if (!in_array($method, $g['methods'] ?? [], true)) { continue; }
            if ($amount < (float) ($g['min'] ?? 0) || $amount > (float) ($g['max'] ?? PHP_FLOAT_MAX)) { continue; }
            if (($g['healthy'] ?? true) !== true) { continue; }
            $fee = round($amount * (float) ($g['fee_rate'] ?? 0) + (float) ($g['fixed_fee'] ?? 0), 2);
            if ($fee < 0) { throw new InvalidArgumentException('费率非法'); }
            $out[] = ['gateway' => (string) $name, 'fee' => $fee, 'priority' => (int) ($g['priority'] ?? 0)];
        }
        usort($out, static fn(array $a, array $b): int => $b['priority'] <=> $a['priority'] ?: $a['fee'] <=> $b['fee']);
        return array_map(static fn(array $r): array => ['gateway' => $r['gateway'], 'fee' => $r['fee']], $out);
    }

    public function primary(string $method, float $amount): array
    {
        $routes = $this->route($method, $amount);
        if ($routes === []) { throw new RuntimeException('无可用支付网关'); }
        return $routes[0];
    }
}
