<?php
declare(strict_types=1);

/** Multi-warehouse allocation: stock netting, split shipments, cost/proximity preference and backorder. */
final class MultiWarehouseAllocator
{
    /** @param array<string,array{stock:int,cost:float,priority?:int,region?:string}> $warehouses */
    public function __construct(private readonly array $warehouses)
    {
        if ($warehouses === []) { throw new InvalidArgumentException('仓库为空'); }
    }

    /** @return array{allocations:array<int,array{warehouse:string,qty:int,cost:float}>,fulfilled:int,backorder:int,cost:float} */
    public function allocate(int $qty, string $region = ''): array
    {
        if ($qty < 1) { throw new InvalidArgumentException('需求数量非法'); }
        $candidates = [];
        foreach ($this->warehouses as $name => $w) {
            $stock = (int) ($w['stock'] ?? 0);
            if ($stock < 1) { continue; }
            $sameRegion = $region !== '' && ($w['region'] ?? '') === $region ? 1 : 0;
            $candidates[] = ['name' => (string) $name, 'stock' => $stock, 'cost' => (float) ($w['cost'] ?? 0), 'priority' => (int) ($w['priority'] ?? 0), 'same' => $sameRegion];
        }
        usort($candidates, static fn(array $a, array $b): int => $b['same'] <=> $a['same'] ?: $b['priority'] <=> $a['priority'] ?: $a['cost'] <=> $b['cost']);
        $left = $qty; $allocations = []; $cost = 0.0;
        foreach ($candidates as $c) {
            if ($left <= 0) { break; }
            $take = min($left, $c['stock']);
            $allocations[] = ['warehouse' => $c['name'], 'qty' => $take, 'cost' => round($take * $c['cost'], 2)];
            $cost += $take * $c['cost'];
            $left -= $take;
        }
        return ['allocations' => $allocations, 'fulfilled' => $qty - $left, 'backorder' => $left, 'cost' => round($cost, 2)];
    }
}
