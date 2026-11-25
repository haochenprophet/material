<?php
declare(strict_types=1);

/** Graceful degradation: dependency health, fallback handlers, read-only mode. */
final class DegradationManager
{
    private string $mode = 'normal';
    /** @var array<string,array{healthy:bool,failures:int,fallback:?callable}> */
    private array $deps = [];

    public function register(string $name, ?callable $fallback = null): void
    {
        if (trim($name) === '') { throw new InvalidArgumentException('依赖名不能为空'); }
        $this->deps[$name] = ['healthy' => true, 'failures' => 0, 'fallback' => $fallback];
    }

    public function call(string $name, callable $primary): mixed
    {
        if (!isset($this->deps[$name])) { throw new InvalidArgumentException('未注册依赖'); }
        if ($this->mode === 'offline') { return $this->fallback($name, new RuntimeException('offline')); }
        try {
            $v = $primary();
            $this->deps[$name]['healthy'] = true;
            $this->deps[$name]['failures'] = 0;
            return $v;
        } catch (Throwable $e) {
            $this->deps[$name]['failures']++;
            $this->deps[$name]['healthy'] = false;
            return $this->fallback($name, $e);
        }
    }

    public function degrade(string $dependency): void
    {
        if (!isset($this->deps[$dependency])) { throw new InvalidArgumentException('未注册依赖'); }
        $this->deps[$dependency]['healthy'] = false;
    }

    public function setMode(string $mode): void
    {
        if (!in_array($mode, ['normal', 'degraded', 'read_only', 'offline'], true)) { throw new InvalidArgumentException('降级模式非法'); }
        $this->mode = $mode;
    }

    public function mode(): string
    {
        return $this->mode;
    }

    public function canWrite(): bool
    {
        return $this->mode === 'normal' || $this->mode === 'degraded';
    }

    /** @return array<string,array{healthy:bool,failures:int}> */
    public function status(): array
    {
        $out = [];
        foreach ($this->deps as $k => $d) { $out[$k] = ['healthy' => $d['healthy'], 'failures' => $d['failures']]; }
        return $out;
    }

    private function fallback(string $name, Throwable $e): mixed
    {
        $fb = $this->deps[$name]['fallback'];
        if ($fb !== null) { return $fb($e); }
        throw new RuntimeException('依赖不可用且无 fallback: ' . $name, 0, $e);
    }
}
