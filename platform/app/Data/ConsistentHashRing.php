<?php
declare(strict_types=1);

/**
 * 一致性哈希环（虚拟节点）：分片扩容时把迁移比例控制在 K/N。
 * 用途：ScaleShardMap 的按模路由在扩容时需要全量重排；本类用于"加机器少搬数据"。
 * 约束：同一实体类型独立建环（enterprise 4→8、material 8→16 互不干扰）。
 */
final class ConsistentHashRing
{
    private const VNODES = 160;

    /** @var array<int,array{point:int,shard:string}> */
    private array $ring = [];
    /** @var array<int,int> 排序后的 point 列表（与 ring 同步） */
    private array $points = [];
    /** @var array<string,bool> */
    private array $shards = [];

    /** @param array<int,string> $shards 分片标识（如 party0..party3） */
    public function __construct(array $shards = [], int $vnodes = self::VNODES)
    {
        $vnodes = max(1, $vnodes);
        foreach ($shards as $s) {
            $this->addShard((string) $s, $vnodes);
        }
        $this->sortRing();
    }

    public function addShard(string $shard, int $vnodes = self::VNODES): void
    {
        $shard = trim($shard);
        if ($shard === '') {
            throw new InvalidArgumentException('分片标识不能为空');
        }
        if (isset($this->shards[$shard])) {
            return;
        }
        $this->shards[$shard] = true;
        for ($i = 0; $i < max(1, $vnodes); $i++) {
            $point = (int) (sprintf('%u', crc32($shard . '#' . $i)));
            $this->ring[$point] = ['point' => $point, 'shard' => $shard];
        }
        $this->sortRing();
    }

    public function shardCount(): int
    {
        return count($this->shards);
    }

    /** @return array<int,string> */
    public function shards(): array
    {
        return array_keys($this->shards);
    }

    public function locate(string $key): string
    {
        $key = trim($key);
        if ($key === '') {
            throw new InvalidArgumentException('路由键不能为空');
        }
        if ($this->points === []) {
            throw new DomainException('哈希环为空');
        }
        $point = (int) (sprintf('%u', crc32($key)));
        $idx = $this->upperBound($point);
        if ($idx >= count($this->points)) {
            $idx = 0;
        }
        return $this->ring[$this->points[$idx]]['shard'];
    }

    /**
     * 扩容影响评估：对给定键集合，返回迁移比例（0–100）。
     * @param array<int,string> $keys
     * @return array{moved:int,total:int,pct:float}
     */
    public function expansionImpact(array $keys, string $newShard): array
    {
        if ($keys === []) {
            throw new InvalidArgumentException('键集合不能为空');
        }
        $before = [];
        foreach ($keys as $k) {
            $before[$k] = $this->locate((string) $k);
        }
        $this->addShard($newShard, self::VNODES);
        $moved = 0;
        foreach ($keys as $k) {
            if ($this->locate((string) $k) !== $before[$k]) {
                $moved++;
            }
        }
        return ['moved' => $moved, 'total' => count($keys), 'pct' => round($moved * 100 / count($keys), 2)];
    }

    private function sortRing(): void
    {
        $points = array_keys($this->ring);
        sort($points, SORT_NUMERIC);
        $this->points = array_values(array_unique($points));
    }

    private function upperBound(int $point): int
    {
        $lo = 0;
        $hi = count($this->points) - 1;
        while ($lo <= $hi) {
            $mid = intdiv($lo + $hi, 2);
            if ($this->points[$mid] < $point) {
                $lo = $mid + 1;
            } else {
                $hi = $mid - 1;
            }
        }
        return $lo;
    }
}
