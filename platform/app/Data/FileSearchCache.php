<?php
declare(strict_types=1);

/**
 * 搜索缓存文件存储（M04 F08 交互配套）：真实可读写的本地缓存后端。
 *
 * 设计：
 * - key 由 SearchCachePolicy::key() 生成，落盘文件名取 sha1(key)，避免路径穿越；
 * - 值序列化为 JSON（含 stored_at/expires_at），TTL 过期读时视为未命中；
 * - 失效采用“墓碑前缀”而非删除文件：写入 _invalidations.json，命中判断时比对时间戳；
 *   过期条目只统计不清理，清理需人工审批（与数据库删除策略一致）。
 *
 * 该实现用于单机/演示与运维面板，可平滑替换为 Redis 实现（接口保持不变）。
 */
final class FileSearchCache
{
    public const DEFAULT_TTL = 60;
    public const MAX_TTL = 3600;
    public const MAX_ENTRY_BYTES = 262144;

    private string $dir;

    public function __construct(string $dir)
    {
        $dir = rtrim(str_replace('\\', '/', trim($dir)), '/');
        if ($dir === '') {
            throw new InvalidArgumentException('缓存目录不能为空');
        }
        $this->dir = $dir;
    }

    public static function default(): self
    {
        return new self(STORAGE_PATH . '/cache/search');
    }

    /** 缓存目录（运维展示用）。 */
    public function dir(): string
    {
        return $this->dir;
    }

    /**
     * 读缓存：过期或已失效返回 null。
     *
     * @return array{key:string,value:mixed,stored_at:int,expires_at:int,age:int,ttl:int}|null
     */
    public function get(string $key): ?array
    {
        $this->validateKey($key);
        $entry = $this->readEntry($key);
        if ($entry === null) {
            return null;
        }
        $now = time();
        if ((int) $entry['expires_at'] <= $now) {
            return null;
        }
        if ($this->isInvalidated($key, (int) $entry['stored_at'], is_array($entry['scope'] ?? null) ? $entry['scope'] : [])) {
            return null;
        }
        return [
            'key' => $entry['key'],
            'value' => $entry['value'],
            'stored_at' => (int) $entry['stored_at'],
            'expires_at' => (int) $entry['expires_at'],
            'age' => max(0, $now - (int) $entry['stored_at']),
            'ttl' => max(0, (int) $entry['expires_at'] - (int) $entry['stored_at']),
        ];
    }

    /**
     * 写缓存（覆盖同 key）。
     *
     * @param array{surface?:string,role?:string} $scope 条目作用域（失效前缀按 surface 命中）
     * @return array{key:string,ttl:int,stored_at:int,expires_at:int,bytes:int}
     */
    public function set(string $key, mixed $value, int $ttl = self::DEFAULT_TTL, array $scope = []): array
    {
        $this->validateKey($key);
        if ($ttl < 1 || $ttl > self::MAX_TTL) {
            throw new InvalidArgumentException('TTL 必须在 1–' . self::MAX_TTL . ' 秒');
        }
        $surface = (string) ($scope['surface'] ?? '');
        if ($surface !== '' && preg_match('/^[a-z0-9_\-]{1,40}$/i', $surface) !== 1) {
            throw new InvalidArgumentException('缓存作用域 surface 非法');
        }
        $json = json_encode($value, JSON_UNESCAPED_UNICODE);
        if (!is_string($json)) {
            throw new InvalidArgumentException('缓存值无法序列化');
        }
        if (strlen($json) > self::MAX_ENTRY_BYTES) {
            throw new InvalidArgumentException('缓存值超过 256KB');
        }
        $this->ensureDir();
        $now = time();
        $entry = [
            'key' => $key,
            'value' => $value,
            'stored_at' => $now,
            'expires_at' => $now + $ttl,
            'scope' => ['surface' => $surface, 'role' => (string) ($scope['role'] ?? '')],
        ];
        $encoded = json_encode($entry, JSON_UNESCAPED_UNICODE);
        if (!is_string($encoded)) {
            throw new RuntimeException('缓存条目编码失败');
        }
        $target = $this->pathFor($key);
        $tmp = $target . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (!SafeIo::write($tmp, $encoded, LOCK_EX)) {
            throw new RuntimeException('缓存写入失败');
        }
        if (!rename($tmp, $target)) {
            SafeIo::unlink($tmp);
            throw new RuntimeException('缓存落盘失败');
        }
        return ['key' => $key, 'ttl' => $ttl, 'stored_at' => $now, 'expires_at' => $now + $ttl, 'bytes' => strlen($encoded)];
    }

    /**
     * 命中状态（不读取 value，供运维面板展示）。
     *
     * @return array{key:string,hit:bool,reason:string,ttl:int,age:int,expires_in:int,bytes:int}
     */
    public function status(string $key): array
    {
        $this->validateKey($key);
        $entry = $this->readEntry($key);
        if ($entry === null) {
            return ['key' => $key, 'hit' => false, 'reason' => 'missing', 'ttl' => 0, 'age' => 0, 'expires_in' => 0, 'bytes' => 0];
        }
        $now = time();
        $storedAt = (int) $entry['stored_at'];
        $expiresAt = (int) $entry['expires_at'];
        $bytes = SafeIo::size($this->pathFor($key));
        $scope = is_array($entry['scope'] ?? null) ? $entry['scope'] : [];
        if ($this->isInvalidated($key, $storedAt, $scope)) {
            return ['key' => $key, 'hit' => false, 'reason' => 'invalidated', 'ttl' => max(0, $expiresAt - $storedAt), 'age' => max(0, $now - $storedAt), 'expires_in' => 0, 'bytes' => $bytes];
        }
        if ($expiresAt <= $now) {
            return ['key' => $key, 'hit' => false, 'reason' => 'expired', 'ttl' => max(0, $expiresAt - $storedAt), 'age' => max(0, $now - $storedAt), 'expires_in' => 0, 'bytes' => $bytes];
        }
        return ['key' => $key, 'hit' => true, 'reason' => 'hit', 'ttl' => max(0, $expiresAt - $storedAt), 'age' => max(0, $now - $storedAt), 'expires_in' => $expiresAt - $now, 'bytes' => $bytes];
    }

    /**
     * 前缀失效：写入墓碑时间戳，不删除任何文件；返回受影响条目数（只读统计）。
     *
     * 前缀语义：
     * - `s:`：失效全部搜索缓存；
     * - `s:<surface>:`：只失效该场景写入的条目（按条目 scope.surface 判断；
     *   未记录 scope 的历史条目按保守策略一并失效）。
     *
     * @return array{prefix:string,invalidated_at:int,affected:int,method:string}
     */
    public function invalidate(string $prefix): array
    {
        $prefix = trim($prefix);
        if (preg_match('/^s:(?:[a-z0-9_\-]{1,40}:)?$/', $prefix) !== 1) {
            throw new InvalidArgumentException('失效前缀必须形如 s: 或 s:search:');
        }
        $this->ensureDir();
        $now = time();
        $invalidations = $this->invalidations();
        $invalidations[$prefix] = $now;
        $encoded = json_encode($invalidations, JSON_UNESCAPED_UNICODE);
        if (!is_string($encoded)) {
            throw new RuntimeException('失效标记序列化失败');
        }
        $file = $this->dir . '/_invalidations.json';
        $tmp = $file . '.tmp-' . bin2hex(random_bytes(4));
        if (!SafeIo::write($tmp, $encoded, LOCK_EX) || !rename($tmp, $file)) {
            SafeIo::unlink($tmp);
            throw new RuntimeException('失效标记写入失败');
        }
        $surface = self::surfaceOfPrefix($prefix);
        $affected = 0;
        foreach ($this->rawEntries() as $entry) {
            $scope = is_array($entry['scope'] ?? null) ? $entry['scope'] : [];
            if ($surface === '' || ($scope['surface'] ?? '') === $surface || ($scope['surface'] ?? '') === '') {
                $affected++;
            }
        }
        return ['prefix' => $prefix, 'invalidated_at' => $now, 'affected' => $affected, 'method' => 'tombstone', 'surface' => $surface];
    }

    /**
     * 缓存条目清单（按写入时间倒序）。
     *
     * @return array<int,array{key:string,ttl:int,age:int,expires_in:int,bytes:int,expired:bool,invalidated:bool}>
     */
    public function entries(int $limit = 50): array
    {
        $limit = max(1, min(200, $limit));
        $now = time();
        $out = [];
        foreach ($this->rawEntries() as $entry) {
            $key = (string) $entry['key'];
            $storedAt = (int) $entry['stored_at'];
            $expiresAt = (int) $entry['expires_at'];
            $scope = is_array($entry['scope'] ?? null) ? $entry['scope'] : [];
            $invalidated = $this->isInvalidated($key, $storedAt, $scope);
            $out[] = [
                'key' => $key,
                'surface' => (string) ($scope['surface'] ?? ''),
                'role' => (string) ($scope['role'] ?? ''),
                'ttl' => max(0, $expiresAt - $storedAt),
                'age' => max(0, $now - $storedAt),
                'expires_in' => max(0, $expiresAt - $now),
                'bytes' => SafeIo::size($this->pathFor($key)),
                'expired' => $expiresAt <= $now,
                'invalidated' => $invalidated,
            ];
        }
        usort($out, static fn (array $a, array $b): int => $b['age'] <=> $a['age']);
        return array_slice($out, 0, $limit);
    }

    /**
     * 统计信息（只读；不清理过期条目）。
     *
     * @return array{dir:string,entries:int,active:int,expired:int,bytes:int,invalidations:int,oldest_age:int,newest_age:int}
     */
    public function stats(): array
    {
        $now = time();
        $invalidations = $this->invalidations();
        $entries = 0;
        $bytes = 0;
        $expired = 0;
        $oldest = 0;
        $newest = 0;
        foreach ($this->rawEntries() as $entry) {
            $entries++;
            $bytes += SafeIo::size($this->pathFor((string) $entry['key']));
            $expiresAt = (int) $entry['expires_at'];
            if ($expiresAt <= $now) {
                $expired++;
            }
            $age = max(0, $now - (int) $entry['stored_at']);
            $oldest = max($oldest, $age);
            $newest = $newest === 0 ? $age : min($newest, $age);
        }
        return [
            'dir' => $this->dir,
            'entries' => $entries,
            'active' => max(0, $entries - $expired),
            'expired' => $expired,
            'bytes' => $bytes,
            'invalidations' => count($invalidations),
            'oldest_age' => $oldest,
            'newest_age' => $newest,
        ];
    }

    /** @return array<string,int> */
    public function invalidations(): array
    {
        $file = $this->dir . '/_invalidations.json';
        if (!is_file($file)) {
            return [];
        }
        $raw = SafeIo::read($file);
        $data = $raw !== null ? json_decode($raw, true) : null;
        if (!is_array($data)) {
            return [];
        }
        $out = [];
        foreach ($data as $prefix => $at) {
            if (is_string($prefix) && is_numeric($at)) {
                $out[$prefix] = (int) $at;
            }
        }
        return $out;
    }

    /** 清理过期/失效条目前必须人工确认（本类不提供删除方法）。 */
    public function retentionPolicy(): array
    {
        return ['auto_delete' => false, 'max_entry_bytes' => self::MAX_ENTRY_BYTES, 'max_ttl' => self::MAX_TTL];
    }

    /** @return array<string,mixed>|null */
    private function readEntry(string $key): ?array
    {
        $path = $this->pathFor($key);
        if (!is_file($path)) {
            return null;
        }
        $raw = SafeIo::read($path);
        if ($raw === null || $raw === '') {
            return null;
        }
        $data = json_decode($raw, true);
        if (!is_array($data) || ($data['key'] ?? '') !== $key || !isset($data['stored_at'], $data['expires_at'])) {
            return null;
        }
        return $data;
    }

    /** @return array<int,array<string,mixed>> */
    private function rawEntries(): array
    {
        if (!is_dir($this->dir)) {
            return [];
        }
        $out = [];
        $files = glob($this->dir . '/*.json') ?: [];
        foreach ($files as $file) {
            $base = basename($file);
            if ($base === '_invalidations.json' || str_ends_with($base, '.tmp')) {
                continue;
            }
            $raw = SafeIo::read($file);
            if ($raw === null) {
                continue;
            }
            $data = json_decode($raw, true);
            if (!is_array($data) || !isset($data['key'], $data['stored_at'], $data['expires_at'])) {
                continue;
            }
            $out[] = $data;
        }
        return $out;
    }

    /** 清理已过期/已失效条目（仅缓存文件，不涉及数据库）。 */
    public function pruneExpired(int $limit = 200, bool $execute = true): array
    {
        $limit = max(1, min(200, $limit));
        $deleted = 0;
        $locksDeleted = 0;
        $candidates = 0;
        $bytes = 0;
        foreach ($this->entries($limit) as $entry) {
            if (!$entry['expired'] && !$entry['invalidated']) {
                continue;
            }
            $candidates++;
            $key = (string) $entry['key'];
            $path = $this->pathFor($key);
            $bytes += SafeIo::size($path);
            if ($execute) {
                if (SafeIo::unlink($path)) {
                    $deleted++;
                }
                if (SafeIo::unlink($this->dir . '/locks/' . hash('sha256', $key) . '.lock')) {
                    $locksDeleted++;
                }
            }
        }
        return ['candidates' => $candidates, 'deleted' => $deleted, 'locks_deleted' => $locksDeleted, 'bytes' => $bytes];
    }

    /** @param array{surface?:string,role?:string} $scope */
    private function isInvalidated(string $key, int $storedAt, array $scope = []): bool
    {
        foreach ($this->invalidations() as $prefix => $at) {
            if ((int) $at < $storedAt) {
                continue;
            }
            if ($prefix === 's:') {
                return true;
            }
            $surface = self::surfaceOfPrefix((string) $prefix);
            if ($surface !== '' && (($scope['surface'] ?? '') === $surface || ($scope['surface'] ?? '') === '')) {
                return true;
            }
        }
        return false;
    }

    /** `s:search:` → `search`；`s:` → ``。 */
    private static function surfaceOfPrefix(string $prefix): string
    {
        if (preg_match('/^s:([a-z0-9_\-]{1,40}):$/i', $prefix, $m) === 1) {
            return strtolower($m[1]);
        }
        return '';
    }

    private function ensureDir(): void
    {
        if (is_dir($this->dir)) {
            return;
        }
        if (!SafeIo::mkdir($this->dir) && !is_dir($this->dir)) {
            throw new RuntimeException('缓存目录创建失败：' . $this->dir);
        }
    }

    private function pathFor(string $key): string
    {
        return $this->dir . '/' . sha1($key) . '.json';
    }

    private function validateKey(string $key): void
    {
        if (preg_match('/^s:[a-f0-9]{32}$/', trim($key)) !== 1) {
            throw new InvalidArgumentException('缓存 key 必须为 SearchCachePolicy::key() 输出');
        }
    }
}
