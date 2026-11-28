<?php
declare(strict_types=1);

/**
 * 搜索降级与兜底仓储（M04 F10）：
 * - sc_search_health_snapshot：依赖健康探针快照（snapshot_id 幂等）；
 * - sc_search_fallback_result：最近可用结果快照（cache_key 幂等 upsert，TTL 过期即视为未命中）。
 *
 * 约定：
 * - 列表统一 keyset 游标分页（id DESC），禁止 LIMIT OFFSET；
 * - 快照过期只做“读时忽略 + 过期计数”，不自动删除数据；
 * - 非法参数抛 InvalidArgumentException，由领域服务转结构化错误。
 */
final class PdoSearchFallbackRepository
{
    public const HEALTH_TABLE = 'sc_search_health_snapshot';
    public const SNAPSHOT_TABLE = 'sc_search_fallback_result';
    public const MAX_LIMIT = 100;
    public const MAX_TTL = 3600;
    public const MAX_PAYLOAD_BYTES = 65535;

    private const HEALTH_COLUMNS = 'id,snapshot_id,search_ok,cache_ok,db_ok,index_lag_seconds,mode,notice,shard_key,captured_at';
    private const SNAPSHOT_COLUMNS = 'id,cache_key,query_text,mode,result_count,expires_at,updated_at';

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * 幂等写入健康快照。
     *
     * @param array{snapshot_id?:string,search_ok?:mixed,cache_ok?:mixed,db_ok?:mixed,index_lag_seconds?:int,mode?:string,notice?:string,shard_key?:string,captured_at?:string} $health
     * @return array{id:int,snapshot_id:string,created:bool,duplicate:bool}
     */
    public function recordHealth(array $health): array
    {
        $normalized = $this->validateHealth($health);
        $existing = $this->findHealthBySnapshotId($normalized['snapshot_id']);
        if ($existing !== null) {
            return ['id' => (int) $existing['id'], 'snapshot_id' => $normalized['snapshot_id'], 'created' => false, 'duplicate' => true];
        }
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO ' . self::HEALTH_TABLE . ' (snapshot_id,search_ok,cache_ok,db_ok,index_lag_seconds,mode,notice,shard_key,captured_at)
                 VALUES (?,?,?,?,?,?,?,?,?)'
            );
            $stmt->execute([
                $normalized['snapshot_id'],
                $normalized['search_ok'],
                $normalized['cache_ok'],
                $normalized['db_ok'],
                $normalized['index_lag_seconds'],
                $normalized['mode'],
                $normalized['notice'],
                $normalized['shard_key'],
                $normalized['captured_at'],
            ]);
            return ['id' => (int) $this->pdo->lastInsertId(), 'snapshot_id' => $normalized['snapshot_id'], 'created' => true, 'duplicate' => false];
        } catch (PDOException $e) {
            $again = $this->findHealthBySnapshotId($normalized['snapshot_id']);
            if ($again !== null) {
                return ['id' => (int) $again['id'], 'snapshot_id' => $normalized['snapshot_id'], 'created' => false, 'duplicate' => true];
            }
            throw $e;
        }
    }

    /** @return array<string,mixed>|null */
    public function findHealthBySnapshotId(string $snapshotId): ?array
    {
        $snapshotId = trim($snapshotId);
        if ($snapshotId === '') {
            throw new InvalidArgumentException('snapshot_id 不能为空');
        }
        $stmt = $this->pdo->prepare('SELECT ' . self::HEALTH_COLUMNS . ' FROM ' . self::HEALTH_TABLE . ' WHERE snapshot_id=? LIMIT 1');
        $stmt->execute([$snapshotId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->castHealth($row) : null;
    }

    /** @return array<string,mixed>|null 最新一条健康快照 */
    public function latestHealth(): ?array
    {
        $stmt = $this->pdo->query('SELECT ' . self::HEALTH_COLUMNS . ' FROM ' . self::HEALTH_TABLE . ' ORDER BY id DESC LIMIT 1');
        $row = $stmt !== false ? $stmt->fetch(PDO::FETCH_ASSOC) : false;
        if (!is_array($row)) {
            return null;
        }
        $row = $this->castHealth($row);
        $captured = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', (string) $row['captured_at']);
        // 时间损坏时不要伪装成“刚刚探活”，返回 null 让监控能识别未知年龄。
        $row['age_seconds'] = $captured !== false && $captured->format('Y-m-d H:i:s') === (string) $row['captured_at']
            ? max(0, time() - $captured->getTimestamp())
            : null;
        return $row;
    }

    /**
     * 健康历史（游标分页）。
     *
     * @return array{items:array<int,array<string,mixed>>,next_cursor:?string,limit:int,cursor_applied:bool}
     */
    public function listHealth(?string $cursor = null, int $limit = 20): array
    {
        $limit = max(1, min(self::MAX_LIMIT, $limit));
        [$where, $args, $applied] = $this->cursorWhere($cursor);
        $stmt = $this->pdo->prepare('SELECT ' . self::HEALTH_COLUMNS . ' FROM ' . self::HEALTH_TABLE . ' WHERE ' . implode(' AND ', $where)
            . ' ORDER BY id DESC LIMIT ' . ($limit + 1));
        $stmt->execute($args);
        $rows = array_map(fn (array $row): array => $this->castHealth($row), $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
        $page = CursorPaginator::paginate($rows, $limit, 'desc');
        return ['items' => array_values($page['items']), 'next_cursor' => $page['next_cursor'], 'limit' => $limit, 'cursor_applied' => $applied];
    }

    /**
     * 幂等写入最近可用结果快照（cache_key 唯一）。
     *
     * @param array{cache_key?:string,query?:string,mode?:string,items?:array<int,mixed>,payload?:array<string,mixed>,result_count?:int,ttl?:int,now?:string} $snapshot
     * @return array{id:int,cache_key:string,created:bool,ttl:int,expires_at:string,result_count:int}
     */
    public function upsertSnapshot(array $snapshot): array
    {
        $normalized = $this->validateSnapshot($snapshot);
        $existing = $this->findSnapshotRow($normalized['cache_key']);
        if ($existing !== null) {
            $stmt = $this->pdo->prepare('UPDATE ' . self::SNAPSHOT_TABLE . ' SET query_text=?,mode=?,payload=?,result_count=?,expires_at=?,updated_at=? WHERE id=?');
            $stmt->execute([
                $normalized['query_text'],
                $normalized['mode'],
                $normalized['payload_json'],
                $normalized['result_count'],
                $normalized['expires_at'],
                $normalized['updated_at'],
                (int) $existing['id'],
            ]);
            return [
                'id' => (int) $existing['id'],
                'cache_key' => $normalized['cache_key'],
                'created' => false,
                'ttl' => $normalized['ttl'],
                'expires_at' => $normalized['expires_at'],
                'result_count' => $normalized['result_count'],
            ];
        }
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO ' . self::SNAPSHOT_TABLE . ' (cache_key,query_text,mode,payload,result_count,expires_at,updated_at) VALUES (?,?,?,?,?,?,?)'
            );
            $stmt->execute([
                $normalized['cache_key'],
                $normalized['query_text'],
                $normalized['mode'],
                $normalized['payload_json'],
                $normalized['result_count'],
                $normalized['expires_at'],
                $normalized['updated_at'],
            ]);
            return [
                'id' => (int) $this->pdo->lastInsertId(),
                'cache_key' => $normalized['cache_key'],
                'created' => true,
                'ttl' => $normalized['ttl'],
                'expires_at' => $normalized['expires_at'],
                'result_count' => $normalized['result_count'],
            ];
        } catch (PDOException $e) {
            $again = $this->findSnapshotRow($normalized['cache_key']);
            if ($again !== null) {
                return [
                    'id' => (int) $again['id'],
                    'cache_key' => $normalized['cache_key'],
                    'created' => false,
                    'ttl' => $normalized['ttl'],
                    'expires_at' => $normalized['expires_at'],
                    'result_count' => $normalized['result_count'],
                ];
            }
            throw $e;
        }
    }

    /**
     * 读取结果快照；默认过期即视为未命中（不删除）。
     *
     * @return array<string,mixed>|null
     */
    public function findSnapshot(string $cacheKey, bool $onlyFresh = true): ?array
    {
        $cacheKey = trim($cacheKey);
        if ($cacheKey === '') {
            throw new InvalidArgumentException('cache_key 不能为空');
        }
        $row = $this->findSnapshotRow($cacheKey);
        if ($row === null) {
            return null;
        }
        $expires = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', (string) $row['expires_at']);
        $expired = $expires === false || $expires->getTimestamp() <= time();
        if ($expired && $onlyFresh) {
            return null;
        }
        $payload = json_decode((string) $row['payload'], true);
        $row['payload'] = is_array($payload) ? $payload : [];
        $row['expired'] = $expired;
        $row['expires_in'] = $expires !== false ? max(0, $expires->getTimestamp() - time()) : 0;
        return $row;
    }

    /**
     * 结果快照列表（游标分页，不返回完整 payload）。
     *
     * @param array{mode?:string,q?:string} $filters
     * @return array{items:array<int,array<string,mixed>>,next_cursor:?string,limit:int,cursor_applied:bool}
     */
    public function listSnapshots(array $filters = [], ?string $cursor = null, int $limit = 20): array
    {
        $limit = max(1, min(self::MAX_LIMIT, $limit));
        [$where, $args, $applied] = $this->cursorWhere($cursor);
        $mode = trim((string) ($filters['mode'] ?? ''));
        if ($mode !== '') {
            if (!in_array($mode, SearchDegradationPolicy::MODES, true)) {
                throw new InvalidArgumentException('降级模式非法');
            }
            $where[] = 'mode=?';
            $args[] = $mode;
        }
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_substr($q, 0, 120));
            $where[] = "query_text LIKE ? ESCAPE '!'";
            $args[] = '%' . $escaped . '%';
        }
        $stmt = $this->pdo->prepare('SELECT ' . self::SNAPSHOT_COLUMNS . ' FROM ' . self::SNAPSHOT_TABLE . ' WHERE ' . implode(' AND ', $where)
            . ' ORDER BY id DESC LIMIT ' . ($limit + 1));
        $stmt->execute($args);
        $rows = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $expires = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', (string) $row['expires_at']);
            $rows[] = [
                'id' => (int) $row['id'],
                'cache_key' => (string) $row['cache_key'],
                'query' => (string) $row['query_text'],
                'mode' => (string) $row['mode'],
                'result_count' => (int) $row['result_count'],
                'expires_at' => (string) $row['expires_at'],
                'updated_at' => (string) $row['updated_at'],
                'expired' => $expires === false || $expires->getTimestamp() <= time(),
            ];
        }
        $page = CursorPaginator::paginate($rows, $limit, 'desc');
        return ['items' => array_values($page['items']), 'next_cursor' => $page['next_cursor'], 'limit' => $limit, 'cursor_applied' => $applied];
    }

    /** @param array{mode?:string,q?:string} $filters */
    public function countSnapshots(array $filters = []): int
    {
        $where = ['1=1'];
        $args = [];
        $mode = trim((string) ($filters['mode'] ?? ''));
        if ($mode !== '') {
            if (!in_array($mode, SearchDegradationPolicy::MODES, true)) {
                throw new InvalidArgumentException('降级模式非法');
            }
            $where[] = 'mode=?';
            $args[] = $mode;
        }
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_substr($q, 0, 120));
            $where[] = "query_text LIKE ? ESCAPE '!'";
            $args[] = '%' . $escaped . '%';
        }
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM ' . self::SNAPSHOT_TABLE . ' WHERE ' . implode(' AND ', $where));
        $stmt->execute($args);
        return (int) $stmt->fetchColumn();
    }

    /**
     * 汇总：快照总数 / 可用数 / 过期数 / 健康快照数（只读统计，不做清理）。
     *
     * @return array{snapshots_total:int,snapshots_active:int,snapshots_expired:int,health_snapshots:int}
     */
    public function summary(): array
    {
        $now = date('Y-m-d H:i:s');
        $total = 0;
        $active = 0;
        $health = 0;
        try {
            $stmt = $this->pdo->prepare('SELECT COUNT(*) AS total,
                COALESCE(SUM(CASE WHEN expires_at>? THEN 1 ELSE 0 END),0) AS active,
                (SELECT COUNT(*) FROM ' . self::HEALTH_TABLE . ') AS health
                FROM ' . self::SNAPSHOT_TABLE);
            $stmt->execute([$now]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $total = (int) ($row['total'] ?? 0);
            $active = (int) ($row['active'] ?? 0);
            $health = (int) ($row['health'] ?? 0);
        } catch (Throwable) {
            // health 表尚未迁移时，快照统计仍应可用。
            try {
                $stmt = $this->pdo->prepare('SELECT COUNT(*) AS total,
                    COALESCE(SUM(CASE WHEN expires_at>? THEN 1 ELSE 0 END),0) AS active
                    FROM ' . self::SNAPSHOT_TABLE);
                $stmt->execute([$now]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
                $total = (int) ($row['total'] ?? 0);
                $active = (int) ($row['active'] ?? 0);
            } catch (Throwable) {
                $total = 0;
                $active = 0;
            }
        }
        return [
            'snapshots_total' => $total,
            'snapshots_active' => $active,
            'snapshots_expired' => max(0, $total - $active),
            'health_snapshots' => $health,
        ];
    }

    /** 数据面健康检查（只读）。 */
    public function healthCheck(): bool
    {
        try {
            $this->pdo->query('SELECT 1 FROM ' . self::SNAPSHOT_TABLE . ' LIMIT 1');
            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * 保留策略：过期快照只统计不删除，清理需人工审批。
     *
     * @return array{auto_delete:bool,expired_scan:string,max_payload_bytes:int}
     */
    public function retentionPolicy(): array
    {
        return ['auto_delete' => false, 'expired_scan' => 'read_only_count', 'max_payload_bytes' => self::MAX_PAYLOAD_BYTES];
    }

    /**
     * @param array<string,mixed> $health
     * @return array{snapshot_id:string,search_ok:int,cache_ok:int,db_ok:int,index_lag_seconds:int,mode:string,notice:string,shard_key:string,captured_at:string}
     */
    public function validateHealth(array $health): array
    {
        $snapshotId = trim((string) ($health['snapshot_id'] ?? ''));
        if ($snapshotId === '') {
            $snapshotId = 'hs_' . bin2hex(random_bytes(8));
        }
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_\-:.]{5,63}$/', $snapshotId) !== 1) {
            throw new InvalidArgumentException('snapshot_id 必须为 6–64 位字母/数字/_:.-');
        }
        $flags = [];
        foreach (['search_ok', 'cache_ok', 'db_ok'] as $key) {
            if (!array_key_exists($key, $health)) {
                throw new InvalidArgumentException('健康状态缺少字段：' . $key);
            }
            $flags[$key] = $this->toBoolFlag($health[$key]);
        }
        $lag = (int) ($health['index_lag_seconds'] ?? 0);
        if ($lag < 0 || $lag > 86400) {
            throw new InvalidArgumentException('index_lag_seconds 超出 0–86400');
        }
        $mode = trim((string) ($health['mode'] ?? ''));
        if ($mode !== '' && !in_array($mode, SearchDegradationPolicy::MODES, true)) {
            throw new InvalidArgumentException('降级模式非法');
        }
        $notice = trim((string) ($health['notice'] ?? ''));
        if (mb_strlen($notice) > 255) {
            $notice = mb_substr($notice, 0, 255);
        }
        $shardKey = trim((string) ($health['shard_key'] ?? ''));
        if (mb_strlen($shardKey) > 64) {
            throw new InvalidArgumentException('shard_key 超长');
        }
        $capturedAt = trim((string) ($health['captured_at'] ?? ''));
        if ($capturedAt === '') {
            $capturedAt = date('Y-m-d H:i:s');
        }
        $parsed = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $capturedAt);
        if ($parsed === false || $parsed->format('Y-m-d H:i:s') !== $capturedAt) {
            throw new InvalidArgumentException('captured_at 需为 Y-m-d H:i:s');
        }
        return [
            'snapshot_id' => $snapshotId,
            'search_ok' => $flags['search_ok'],
            'cache_ok' => $flags['cache_ok'],
            'db_ok' => $flags['db_ok'],
            'index_lag_seconds' => $lag,
            'mode' => $mode,
            'notice' => $notice,
            'shard_key' => $shardKey,
            'captured_at' => $capturedAt,
        ];
    }

    /**
     * @param array<string,mixed> $snapshot
     * @return array{cache_key:string,query_text:string,mode:string,payload_json:string,result_count:int,ttl:int,expires_at:string,updated_at:string}
     */
    public function validateSnapshot(array $snapshot): array
    {
        $cacheKey = trim((string) ($snapshot['cache_key'] ?? ''));
        if (preg_match('/^s:[a-f0-9]{32}$/', $cacheKey) !== 1) {
            throw new InvalidArgumentException('cache_key 必须为 SearchCachePolicy::key() 输出');
        }
        $payload = $snapshot['payload'] ?? null;
        if ($payload === null && isset($snapshot['items']) && is_array($snapshot['items'])) {
            $payload = ['items' => array_values($snapshot['items'])];
        }
        if (!is_array($payload)) {
            throw new InvalidArgumentException('payload 必须是对象');
        }
        $payloadJson = json_encode($payload, JSON_UNESCAPED_UNICODE);
        if (!is_string($payloadJson)) {
            throw new InvalidArgumentException('payload 无法序列化');
        }
        if (strlen($payloadJson) > self::MAX_PAYLOAD_BYTES) {
            throw new InvalidArgumentException('payload 超过 64KB');
        }
        $mode = trim((string) ($snapshot['mode'] ?? 'cache_only'));
        if (!in_array($mode, SearchDegradationPolicy::MODES, true)) {
            throw new InvalidArgumentException('降级模式非法');
        }
        $queryText = trim((string) ($snapshot['query'] ?? ''));
        if (mb_strlen($queryText) > 200) {
            $queryText = mb_substr($queryText, 0, 200);
        }
        $ttl = (int) ($snapshot['ttl'] ?? SearchCachePolicy::TTL_EMPTY);
        if ($ttl < 1 || $ttl > self::MAX_TTL) {
            throw new InvalidArgumentException('ttl 超出 1–' . self::MAX_TTL);
        }
        $now = trim((string) ($snapshot['now'] ?? ''));
        $nowParsed = $now === '' ? null : DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $now);
        if ($now !== '' && ($nowParsed === false || $nowParsed->format('Y-m-d H:i:s') !== $now)) {
            throw new InvalidArgumentException('now 需为 Y-m-d H:i:s');
        }
        $base = $nowParsed instanceof DateTimeImmutable ? $nowParsed : new DateTimeImmutable();
        $resultCount = isset($snapshot['result_count'])
            ? max(0, (int) $snapshot['result_count'])
            : (isset($payload['items']) && is_array($payload['items']) ? count($payload['items']) : 0);
        return [
            'cache_key' => $cacheKey,
            'query_text' => $queryText,
            'mode' => $mode,
            'payload_json' => $payloadJson,
            'result_count' => $resultCount,
            'ttl' => $ttl,
            'expires_at' => $base->modify('+' . $ttl . ' seconds')->format('Y-m-d H:i:s'),
            'updated_at' => $base->format('Y-m-d H:i:s'),
        ];
    }

    /** @return array{0:array<int,string>,1:array<int,mixed>,2:bool} */
    private function cursorWhere(?string $cursor): array
    {
        $where = ['1=1'];
        $args = [];
        $applied = false;
        if ($cursor !== null && $cursor !== '') {
            $decoded = CursorPaginator::decode($cursor);
            if ($decoded === null || !ctype_digit((string) $decoded['id'])) {
                throw new InvalidArgumentException('游标非法');
            }
            $where[] = 'id<?';
            $args[] = (int) $decoded['id'];
            $applied = true;
        }
        return [$where, $args, $applied];
    }

    /** @return array<string,mixed>|null */
    private function findSnapshotRow(string $cacheKey): ?array
    {
        $stmt = $this->pdo->prepare('SELECT ' . self::SNAPSHOT_COLUMNS . ',payload FROM ' . self::SNAPSHOT_TABLE . ' WHERE cache_key=? LIMIT 1');
        $stmt->execute([$cacheKey]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private function castHealth(array $row): array
    {
        $row['id'] = (int) $row['id'];
        foreach (['search_ok', 'cache_ok', 'db_ok'] as $key) {
            $row[$key] = (bool) (int) $row[$key];
        }
        $row['index_lag_seconds'] = (int) $row['index_lag_seconds'];
        return $row;
    }

    private function toBoolFlag(mixed $value): int
    {
        if (is_bool($value)) {
            return $value ? 1 : 0;
        }
        if (is_int($value) || is_float($value)) {
            return (int) $value !== 0 ? 1 : 0;
        }
        $text = strtolower(trim((string) $value));
        return in_array($text, ['1', 'true', 'yes', 'ok'], true) ? 1 : 0;
    }
}
