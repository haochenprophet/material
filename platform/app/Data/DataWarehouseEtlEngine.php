<?php
declare(strict_types=1);

/** Data warehouse ETL: extract orders, transform daily facts, load snapshot and checkpoint. */
final class DataWarehouseEtlEngine
{
    /** @param array<int,array<string,mixed>> $orders */
    public function transformDaily(array $orders): array
    {
        $days = [];
        foreach ($orders as $o) {
            $at = (string) ($o['created_at'] ?? '');
            $day = substr($at, 0, 10);
            if (strlen($day) !== 10) { throw new InvalidArgumentException('订单日期非法'); }
            $total = (float) ($o['total'] ?? 0); $paid = (float) ($o['paid_amount'] ?? 0);
            if ($total < 0 || $paid < 0) { throw new InvalidArgumentException('订单金额非法'); }
            if (!isset($days[$day])) { $days[$day] = ['date' => $day, 'orders' => 0, 'gmv' => 0.0, 'paid' => 0.0]; }
            $days[$day]['orders']++; $days[$day]['gmv'] += $total; $days[$day]['paid'] += $paid;
        }
        ksort($days);
        foreach ($days as &$d) { $d['gmv'] = round($d['gmv'], 4); $d['paid'] = round($d['paid'], 4); }
        return array_values($days);
    }

    /** @return array<int,array<string,mixed>> */
    public function incremental(array $orders, int $afterId = 0): array
    {
        return array_values(array_filter($orders, static fn(array $o): bool => (int) ($o['id'] ?? 0) > $afterId));
    }

    public function load(string $path, array $facts, int $lastId = 0): array
    {
        if ($path === '') { throw new InvalidArgumentException('快照路径为空'); }
        $payload = ['generated_at' => date('c'), 'last_id' => $lastId, 'facts' => $facts];
        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) { throw new RuntimeException('快照目录不可创建'); }
        file_put_contents($path, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
        return $payload;
    }
}
