<?php
declare(strict_types=1);

/**
 * 限流取数器：给千万级导入的分批取数加令牌桶与节流，保护源库/分片。
 * 只做节奏控制；真实取数函数由调用方注入。
 */
final class RateLimitedFetcher
{
    private float $tokens;
    private int $lastRefillMs;

    /**
     * @param callable(int $offset,int $limit):array<int,array<string,mixed>> $fetcher
     */
    public function __construct(
        private $fetcher,
        private readonly float $ratePerSecond = 200.0,
        private readonly float $burst = 400.0,
        private readonly int $sleepMicros = 0
    ) {
        if ($ratePerSecond <= 0 || $burst < 1) {
            throw new InvalidArgumentException('限流参数非法');
        }
        $this->tokens = $burst;
        $this->lastRefillMs = (int) floor(microtime(true) * 1000);
    }

    /** @return array<int,array<string,mixed>> */
    public function __invoke(int $offset, int $limit): array
    {
        $this->refill();
        $need = max(1.0, (float) $limit);
        if ($this->tokens < $need) {
            $waitMs = (int) ceil(($need - $this->tokens) / $this->ratePerSecond * 1000);
            if ($waitMs > 0 && $this->sleepMicros >= 0) {
                usleep(min(2_000_000, $waitMs * 1000));
            }
            $this->refill();
        }
        $this->tokens = max(0.0, $this->tokens - $need);
        $rows = ($this->fetcher)($offset, $limit);
        if ($this->sleepMicros > 0) {
            usleep(min(500_000, $this->sleepMicros));
        }
        return $rows;
    }

    public function tokens(): float
    {
        return round($this->tokens, 2);
    }

    private function refill(): void
    {
        $nowMs = (int) floor(microtime(true) * 1000);
        $elapsed = max(0, $nowMs - $this->lastRefillMs);
        $this->lastRefillMs = $nowMs;
        $this->tokens = min($this->burst, $this->tokens + $elapsed / 1000 * $this->ratePerSecond);
    }

    public static function rules(): array
    {
        return [
            '默认 200 行/秒、突发 400 行，保护源库与目标库',
            '按限制等待令牌，不直接抛错丢批次',
            '等待有上限（≤2s/批），避免长时间挂起',
            '限流器只包取数，不改变导入幂等与账本',
        ];
    }
}
