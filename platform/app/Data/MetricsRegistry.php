<?php
declare(strict_types=1);

/** Process-local metrics registry with Prometheus text exposition. */
final class MetricsRegistry
{
    /** @var array<string,float> */
    private array $counters = [];
    /** @var array<string,float> */
    private array $gauges = [];
    /** @var array<string,array<int,float>> */
    private array $observations = [];

    public function increment(string $name, float $delta = 1.0, array $labels = []): void
    {
        $key = $this->key($name, $labels);
        $this->counters[$key] = ($this->counters[$key] ?? 0.0) + $delta;
    }

    public function gauge(string $name, float $value, array $labels = []): void
    {
        $this->gauges[$this->key($name, $labels)] = $value;
    }

    public function observe(string $name, float $value, array $labels = []): void
    {
        if ($value < 0) { throw new InvalidArgumentException('观测值不能为负'); }
        $this->observations[$this->key($name, $labels)][] = $value;
    }

    public function counter(string $name, array $labels = []): float
    {
        return $this->counters[$this->key($name, $labels)] ?? 0.0;
    }

    public function gaugeValue(string $name, array $labels = []): float
    {
        return $this->gauges[$this->key($name, $labels)] ?? 0.0;
    }

    /** @return array{p50:float,p95:float,p99:float,count:int,sum:float} */
    public function summary(string $name, array $labels = []): array
    {
        $vals = $this->observations[$this->key($name, $labels)] ?? [];
        sort($vals);
        $n = count($vals);
        $pick = static function (array $v, float $q): float {
            if ($v === []) { return 0.0; }
            $idx = (int) max(0, min(count($v) - 1, (int) ceil(count($v) * $q) - 1));
            return $v[$idx];
        };
        return ['p50' => $pick($vals, 0.5), 'p95' => $pick($vals, 0.95), 'p99' => $pick($vals, 0.99), 'count' => $n, 'sum' => array_sum($vals)];
    }

    public function render(): string
    {
        $out = "# HELP app_info application info\n# TYPE app_info gauge\napp_info{version=\"" . APP_VERSION . "\"} 1\n";
        foreach ($this->counters as $k => $v) { $out .= $k . ' ' . $v . "\n"; }
        foreach ($this->gauges as $k => $v) { $out .= $k . ' ' . $v . "\n"; }
        foreach ($this->observations as $k => $vals) {
            $s = $this->summaryFrom($vals);
            $out .= $k . '_count ' . $s['count'] . "\n" . $k . '_sum ' . $s['sum'] . "\n";
        }
        return $out;
    }

    private function summaryFrom(array $vals): array
    {
        sort($vals);
        return ['count' => count($vals), 'sum' => array_sum($vals)];
    }

    private function key(string $name, array $labels): string
    {
        $name = preg_replace('/[^a-zA-Z0-9_:]/', '_', trim($name));
        if ($name === '') { throw new InvalidArgumentException('指标名不能为空'); }
        if ($labels === []) { return $name; }
        ksort($labels);
        $parts = [];
        foreach ($labels as $k => $v) { $parts[] = preg_replace('/[^a-zA-Z0-9_]/', '_', (string) $k) . '="' . addslashes((string) $v) . '"'; }
        return $name . '{' . implode(',', $parts) . '}';
    }
}
