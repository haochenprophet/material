<?php
declare(strict_types=1);

final class CircuitOpenException extends RuntimeException
{
}

/** Failure isolation: closed → open → half-open → closed. */
final class CircuitBreaker
{
    private string $state = 'closed';
    private int $failures = 0;
    private int $halfOpenSuccesses = 0;
    private float $openedAt = 0.0;
    private Closure $clock;

    public function __construct(
        private readonly string $name = 'default',
        private readonly int $failureThreshold = 5,
        private readonly int $cooldownSeconds = 30,
        private readonly int $halfOpenSuccessesRequired = 2,
        ?callable $clock = null
    ) {
        if ($failureThreshold < 1 || $cooldownSeconds < 1) { throw new InvalidArgumentException('熔断阈值/冷却时间非法'); }
        $this->clock = $clock !== null ? Closure::fromCallable($clock) : static fn(): float => microtime(true);
    }

    public function state(): string
    {
        $this->refresh();
        return $this->state;
    }

    public function allow(): bool
    {
        $this->refresh();
        return $this->state !== 'open';
    }

    public function call(callable $fn, ?callable $fallback = null): mixed
    {
        if (!$this->allow()) {
            if ($fallback !== null) { return $fallback(); }
            throw new CircuitOpenException('circuit open: ' . $this->name);
        }
        try {
            $result = $fn();
            $this->recordSuccess();
            return $result;
        } catch (Throwable $e) {
            $this->recordFailure();
            throw $e;
        }
    }

    public function recordSuccess(): void
    {
        if ($this->state === 'half-open') {
            $this->halfOpenSuccesses++;
            if ($this->halfOpenSuccesses >= $this->halfOpenSuccessesRequired) { $this->reset(); }
            return;
        }
        $this->failures = 0;
    }

    public function recordFailure(): void
    {
        $this->failures++;
        if ($this->state === 'half-open' || $this->failures >= $this->failureThreshold) {
            $this->state = 'open';
            $this->openedAt = ($this->clock)();
        }
    }

    private function refresh(): void
    {
        if ($this->state === 'open' && (($this->clock)() - $this->openedAt) >= $this->cooldownSeconds) {
            $this->state = 'half-open';
            $this->halfOpenSuccesses = 0;
        }
    }

    private function reset(): void
    {
        $this->state = 'closed';
        $this->failures = 0;
        $this->halfOpenSuccesses = 0;
    }
}
