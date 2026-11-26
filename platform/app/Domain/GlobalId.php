<?php
declare(strict_types=1);

/**
 * 全局 ID（Snowflake 精简版）：41bit 毫秒 + 10bit 分片 + 12bit 序列。
 *
 * 用途：买家/卖家/商家/企业/物料分布在多个库与分片时，避免各库自增 ID 冲突；
 * 生成结果可直接存 BIGINT UNSIGNED（19 位十进制），也可安全用作分片键。
 * 边界：单进程单毫秒 4096 个；时钟回拨时复用上一毫秒并继续递增，不阻塞。
 */
final class GlobalId
{
    /** 2024-01-01T00:00:00Z，压缩 ID 位宽 */
    public const EPOCH_MS = 1704067200000;
    public const SHARD_BITS = 10;
    public const SEQ_BITS = 12;
    public const MAX_SHARD = 1023;
    public const MAX_SEQ = 4095;

    private static int $lastMs = 0;
    private static int $seq = 0;

    public static function next(int $shard = 0): string
    {
        if ($shard < 0 || $shard > self::MAX_SHARD) {
            throw new InvalidArgumentException('分片号超出 0..1023：' . $shard);
        }
        $ms = (int) floor(microtime(true) * 1000);
        if ($ms <= self::$lastMs) {
            // 同一毫秒（或时钟回拨）继续用 lastMs，序列 +1；序列耗尽则等待下一毫秒
            $ms = self::$lastMs;
            self::$seq++;
            if (self::$seq > self::MAX_SEQ) {
                do {
                    usleep(200);
                    $now = (int) floor(microtime(true) * 1000);
                } while ($now <= self::$lastMs);
                $ms = $now;
                self::$seq = 0;
            }
        } else {
            self::$seq = 0;
        }
        self::$lastMs = $ms;
        $raw = (($ms - self::EPOCH_MS) << (self::SHARD_BITS + self::SEQ_BITS))
            | (($shard & self::MAX_SHARD) << self::SEQ_BITS)
            | (self::$seq & self::MAX_SEQ);
        return (string) $raw;
    }

    /** @return array{ms:int,shard:int,seq:int,timestamp:string,datetime:string} */
    public static function parse(string $id): array
    {
        if (!self::isValid($id)) {
            throw new InvalidArgumentException('不是合法的全局 ID：' . $id);
        }
        $raw = (int) $id;
        $shard = ($raw >> self::SEQ_BITS) & self::MAX_SHARD;
        $seq = $raw & self::MAX_SEQ;
        $ms = ($raw >> (self::SHARD_BITS + self::SEQ_BITS)) + self::EPOCH_MS;
        return [
            'ms' => $ms,
            'shard' => $shard,
            'seq' => $seq,
            'timestamp' => date('c', (int) floor($ms / 1000)),
            'datetime' => date('Y-m-d H:i:s', (int) floor($ms / 1000)) . '.' . str_pad((string) ($ms % 1000), 3, '0', STR_PAD_LEFT),
        ];
    }

    public static function isValid(string $id): bool
    {
        if ($id === '' || strlen($id) > 19 || !ctype_digit($id)) {
            return false;
        }
        return (int) $id > 0;
    }

    /** 从 ID 取分片号（跨库路由用，不需要查表） */
    public static function shardOf(string $id, int $shardCount): int
    {
        if ($shardCount < 1) {
            throw new InvalidArgumentException('分片数必须 ≥ 1');
        }
        return self::parse($id)['shard'] % $shardCount;
    }

    /** 稳定映射：把业务键（如企业 code）压成 0..1023 的分片号，便于手工复现 */
    public static function shardForKey(string $key, int $shardCount = 4): int
    {
        if ($shardCount < 1) {
            throw new InvalidArgumentException('分片数必须 ≥ 1');
        }
        return (int) (sprintf('%u', crc32(trim($key))) % self::MAX_SHARD) % $shardCount;
    }
}
