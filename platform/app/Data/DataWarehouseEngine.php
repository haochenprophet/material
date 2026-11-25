<?php
declare(strict_types=1);

/** Lightweight star-schema warehouse for analytics snapshots. */
final class DataWarehouseEngine
{
    /** @var array<string,array<string,mixed>> */
    private array $dimensions = [];
    /** @var array<int,array<string,mixed>> */
    private array $facts = [];

    /** @param array<int,array<string,mixed>> $rows */
    public function loadFact(string $name, array $rows, array $keys = []): int
    {
        if (trim($name) === '') { throw new InvalidArgumentException('事实表名非法'); }
        if ($rows === []) { return 0; }
        $clean = [];
        foreach ($rows as $r) {
            if (!is_array($r)) { throw new InvalidArgumentException('事实行非法'); }
            foreach ($keys as $k) { if (!array_key_exists($k, $r)) { throw new InvalidArgumentException('缺少键: ' . $k); } }
            $clean[] = $r;
        }
        $this->facts[$name] = array_merge($this->facts[$name] ?? [], $clean);
        return count($clean);
    }

    public function dimension(string $name, string $key, array $rows): void
    {
        $map = [];
        foreach ($rows as $r) { $map[(string) ($r[$key] ?? '')] = $r; }
        $this->dimensions[$name] = $map;
    }

    public function aggregate(string $fact, string $dimension, string $dimKey, string $measure, string $agg = 'sum'): array
    {
        if ($agg === 'count') {
            $counts = [];
            foreach ($this->facts[$fact] ?? [] as $r) { $k = (string) ($r[$dimKey] ?? 'unknown'); $counts[$k] = ($counts[$k] ?? 0) + 1; }
            ksort($counts);
            return $counts;
        }
        $out = [];
        foreach ($this->facts[$fact] ?? [] as $r) {
            $k = (string) ($r[$dimKey] ?? 'unknown');
            $v = (float) ($r[$measure] ?? 0);
            if (!isset($out[$k])) { $out[$k] = 0.0; }
            $out[$k] += $v;
        }
        if ($agg === 'avg') { foreach ($out as $k => $v) { $count = 0; foreach ($this->facts[$fact] as $r) { if ((string) ($r[$dimKey] ?? 'unknown') === $k) { $count++; } } $out[$k] = $count > 0 ? round($v / $count, 4) : 0.0; } }
        if ($agg === 'count') { foreach ($out as $k => $v) { $out[$k] = (int) $v; } }
        ksort($out);
        return $out;
    }

    public function facts(string $name): int
    {
        return count($this->facts[$name] ?? []);
    }

    public function dimensionsCount(): int
    {
        return count($this->dimensions);
    }
}
