<?php
declare(strict_types=1);

/** Stable hash shard router for enterprise/project/order keys. */
final class ShardRouter
{
    /** @var array<int,PDO|string> */
    private array $shards;

    /** @param array<int,PDO|string> $shards */
    public function __construct(array $shards)
    {
        $this->shards = array_values($shards);
        if ($this->shards === []) { throw new InvalidArgumentException('至少需要一个分片'); }
    }

    public function shardKey(string $key): int
    {
        $key = trim($key);
        if ($key === '') { throw new InvalidArgumentException('分片键不能为空'); }
        return (int) (sprintf('%u', crc32($key)) % count($this->shards));
    }

    /** @return PDO|string */
    public function shard(string $key): PDO|string
    {
        return $this->shards[$this->shardKey($key)];
    }

    public function shardCount(): int
    {
        return count($this->shards);
    }

    /**
     * 跨分片只读聚合：由调用方保证查询可独立执行。
     * @param callable(PDO|string):array $fn
     * @return array<int,array<mixed>>
     */
    public function fanout(callable $fn): array
    {
        $out = [];
        foreach ($this->shards as $i => $shard) {
            $out[$i] = $fn($shard);
        }
        return $out;
    }
}
