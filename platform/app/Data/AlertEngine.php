<?php
declare(strict_types=1);

/** Alerting: threshold rules, severity, cooldown/dedupe, escalation and silence windows. */
final class AlertEngine
{
    /** @var array<string,array{rule:string,severity:string,at:int,status:string}> */
    private array $open = [];
    /** @var array<string,int> */
    private array $silencedUntil = [];

    /** @param array<string,array{threshold:float,severity:string,cooldown?:int}> $rules */
    public function __construct(private readonly array $rules)
    {
        if ($rules === []) { throw new InvalidArgumentException('告警规则为空'); }
    }

    /** @return array<int,array<string,mixed>> */
    public function evaluate(array $metrics, int $now = 0): array
    {
        $now = $now > 0 ? $now : time();
        $out = [];
        foreach ($this->rules as $name => $rule) {
            if (!array_key_exists($name, $metrics)) { continue; }
            $value = (float) $metrics[$name];
            $threshold = (float) $rule['threshold'];
            if ($value < $threshold) { unset($this->open[$name]); continue; }
            $severity = (string) ($rule['severity'] ?? 'warning');
            $cooldown = (int) ($rule['cooldown'] ?? 300);
            $silenced = ($this->silencedUntil[$name] ?? 0) > $now;
            $existing = $this->open[$name] ?? null;
            if ($existing !== null && ($now - (int) $existing['at']) < $cooldown) { continue; }
            $this->open[$name] = ['rule' => $name, 'severity' => $severity, 'at' => $now, 'status' => $silenced ? 'silenced' : 'firing'];
            $out[] = ['rule' => $name, 'value' => $value, 'threshold' => $threshold, 'severity' => $severity, 'status' => $silenced ? 'silenced' : 'firing', 'escalate' => $severity === 'critical' && !$silenced];
        }
        return $out;
    }

    public function silence(string $rule, int $seconds, int $now = 0): void
    {
        if (!isset($this->rules[$rule]) || $seconds < 1) { throw new InvalidArgumentException('静默参数非法'); }
        $this->silencedUntil[$rule] = ($now > 0 ? $now : time()) + $seconds;
    }

    /** @return array<int,string> */
    public function firing(int $now = 0): array
    {
        $now = $now > 0 ? $now : time();
        return array_keys(array_filter($this->open, static fn(array $a): bool => $a['status'] === 'firing' && $a['at'] <= $now));
    }
}
