<?php
declare(strict_types=1);

/** Data-service analytics snapshot over orders/settlements (read-only, pure arrays). */
final class AnalyticsSnapshot
{
    /** @param array<int,array<string,mixed>> $orders @param array<int,array<string,mixed>> $settlements */
    public function aggregate(array $orders, array $settlements = []): array
    {
        $gmv = 0.0; $paid = 0.0; $refund = 0.0; $units = 0; $buyers = []; $sellers = []; $completed = 0;
        foreach ($orders as $o) {
            $gmv += (float) ($o['total'] ?? 0);
            $paid += (float) ($o['paid_amount'] ?? 0);
            $refund += (float) ($o['refund_amount'] ?? 0);
            $units += (int) ($o['qty'] ?? 0);
            if (($o['status'] ?? '') === 'completed') { $completed++; }
            if (!empty($o['buyer_user_id'])) { $buyers[(int) $o['buyer_user_id']] = true; }
            if (!empty($o['seller_org_id'])) { $sellers[(int) $o['seller_org_id']] = true; }
        }
        $count = count($orders);
        $net = 0.0; $settled = 0.0; $pending = 0.0;
        foreach ($settlements as $s) {
            $net += (float) ($s['net_amount'] ?? 0);
            if (($s['status'] ?? '') === 'paid') { $settled += (float) ($s['net_amount'] ?? 0); }
            if (in_array((string) ($s['status'] ?? ''), ['pending', 'frozen', 'approved'], true)) { $pending += (float) ($s['net_amount'] ?? 0); }
        }
        return [
            'orders' => $count,
            'gmv' => round($gmv, 2),
            'paid' => round($paid, 2),
            'refund' => round($refund, 2),
            'outstanding' => round(max($gmv - $paid - $refund, 0), 2),
            'units' => $units,
            'aov' => $count > 0 ? round($gmv / $count, 2) : 0.0,
            'completed' => $completed,
            'completion_rate' => $count > 0 ? round($completed / $count, 4) : 0.0,
            'buyers' => count($buyers),
            'sellers' => count($sellers),
            'settlement_net' => round($net, 2),
            'settled' => round($settled, 2),
            'pending_settlement' => round($pending, 2),
        ];
    }

    /** @param array<string,mixed> $current @param array<string,mixed> $previous */
    public function compare(array $current, array $previous): array
    {
        $keys = ['gmv', 'orders', 'paid', 'refund', 'buyers', 'sellers', 'settled'];
        $growth = [];
        foreach ($keys as $k) {
            $c = (float) ($current[$k] ?? 0);
            $p = (float) ($previous[$k] ?? 0);
            $growth[$k] = $p == 0.0 ? null : round(($c - $p) / $p, 4);
        }
        return ['current' => $current, 'previous' => $previous, 'growth' => $growth];
    }

    /** @param array<int,array<string,mixed>> $orders */
    public function timeSeries(array $orders, string $field = 'created_at', string $granularity = 'day'): array
    {
        if (!in_array($granularity, ['day', 'month'], true)) { throw new InvalidArgumentException('granularity 仅支持 day/month'); }
        $buckets = [];
        foreach ($orders as $o) {
            $ts = (string) ($o[$field] ?? '');
            if ($ts === '') { continue; }
            $key = $granularity === 'month' ? substr($ts, 0, 7) : substr($ts, 0, 10);
            if (!isset($buckets[$key])) { $buckets[$key] = ['bucket' => $key, 'orders' => 0, 'gmv' => 0.0]; }
            $buckets[$key]['orders']++;
            $buckets[$key]['gmv'] += (float) ($o['total'] ?? 0);
        }
        ksort($buckets);
        return array_values(array_map(static function (array $b): array {
            $b['gmv'] = round($b['gmv'], 2);
            return $b;
        }, $buckets));
    }

    /** @param array<int,array<string,mixed>> $orders */
    public function top(array $orders, string $key, int $limit = 5): array
    {
        if ($limit < 1 || $limit > 100) { throw new InvalidArgumentException('limit 1–100'); }
        $agg = [];
        foreach ($orders as $o) {
            $id = (string) ($o[$key] ?? '');
            if ($id === '') { continue; }
            if (!isset($agg[$id])) { $agg[$id] = ['id' => $id, 'orders' => 0, 'gmv' => 0.0]; }
            $agg[$id]['orders']++;
            $agg[$id]['gmv'] += (float) ($o['total'] ?? 0);
        }
        usort($agg, static fn(array $a, array $b): int => $b['gmv'] <=> $a['gmv']);
        return array_slice(array_values(array_map(static function (array $a): array { $a['gmv'] = round($a['gmv'], 2); return $a; }, $agg)), 0, $limit);
    }

    public function exportJson(array $snapshot): string
    {
        $json = json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if ($json === false) { throw new RuntimeException('snapshot JSON 编码失败'); }
        return $json;
    }
}
