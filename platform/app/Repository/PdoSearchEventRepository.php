<?php
declare(strict_types=1);

/**
 * 搜索埋点仓储（M04 F09）：sc_search_event 的幂等写入 + keyset 游标分页 + 聚合汇总。
 *
 * 约定：
 * - 写入以 event_id 为幂等键：重复写入返回同一行（created=false），不产生重复事件；
 * - 列表禁用 LIMIT OFFSET 深分页，统一走 CursorPaginator（id DESC）；
 * - 查询词只存 SearchEventLogger::sanitize 之后的文本，避免 PII 落库；
 * - 非法参数抛 InvalidArgumentException，由领域服务转成结构化错误；
 * - 保留策略只声明归档窗口，不在仓储里做任何删除。
 */
final class PdoSearchEventRepository
{
    public const TABLE = 'sc_search_event';
    public const MAX_LIMIT = 100;
    public const MAX_QUERY_LENGTH = 200;
    public const RETENTION_DAYS = 90;

    private const COLUMNS = 'id,event_id,event_type,query_text,surface,result_id,position,user_hash,shard_key,occurred_at';

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * 幂等写入一条搜索事件。
     *
     * @param array{event_id?:string,event?:string,query?:string,surface?:string,result_id?:int,position?:int,user_hash?:string,shard_key?:string,occurred_at?:string} $event
     * @return array{id:int,event_id:string,created:bool,duplicate:bool}
     */
    public function record(array $event): array
    {
        $normalized = $this->validateEvent($event);
        $existing = $this->findByEventId($normalized['event_id']);
        if ($existing !== null) {
            return ['id' => (int) $existing['id'], 'event_id' => $normalized['event_id'], 'created' => false, 'duplicate' => true];
        }
        $stmt = $this->pdo->prepare(
            'INSERT INTO ' . self::TABLE . ' (event_id,event_type,query_text,surface,result_id,position,user_hash,shard_key,occurred_at)
             VALUES (?,?,?,?,?,?,?,?,?)'
        );
        try {
            $stmt->execute([
                $normalized['event_id'],
                $normalized['event'],
                $normalized['query'],
                $normalized['surface'],
                $normalized['result_id'],
                $normalized['position'],
                $normalized['user_hash'],
                $normalized['shard_key'],
                $normalized['occurred_at'],
            ]);
            return ['id' => (int) $this->pdo->lastInsertId(), 'event_id' => $normalized['event_id'], 'created' => true, 'duplicate' => false];
        } catch (PDOException $e) {
            // 并发下唯一键冲突：按幂等语义返回已有行，其它 PDO 错误继续抛出
            $again = $this->findByEventId($normalized['event_id']);
            if ($again !== null) {
                return ['id' => (int) $again['id'], 'event_id' => $normalized['event_id'], 'created' => false, 'duplicate' => true];
            }
            throw $e;
        }
    }

    /** @return array<string,mixed>|null */
    public function findByEventId(string $eventId): ?array
    {
        $eventId = trim($eventId);
        if ($eventId === '') {
            throw new InvalidArgumentException('event_id 不能为空');
        }
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM ' . self::TABLE . ' WHERE event_id=? LIMIT 1');
        $stmt->execute([$eventId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->castRow($row) : null;
    }

    /**
     * 游标分页列表（id DESC keyset）。
     *
     * @param array{event?:string,surface?:string,q?:string,since?:string,until?:string} $filters
     * @return array{items:array<int,array<string,mixed>>,next_cursor:?string,limit:int,cursor_applied:bool}
     */
    public function list(array $filters = [], ?string $cursor = null, int $limit = 20): array
    {
        $limit = max(1, min(self::MAX_LIMIT, $limit));
        [$where, $args] = $this->where($filters);
        $cursorApplied = false;
        if ($cursor !== null && $cursor !== '') {
            $decoded = CursorPaginator::decode($cursor);
            if ($decoded === null || !ctype_digit((string) $decoded['id'])) {
                throw new InvalidArgumentException('游标非法');
            }
            $where[] = 'id<?';
            $args[] = (int) $decoded['id'];
            $cursorApplied = true;
        }
        $sql = 'SELECT ' . self::COLUMNS . ' FROM ' . self::TABLE . ' WHERE ' . implode(' AND ', $where)
            . ' ORDER BY id DESC LIMIT ' . ($limit + 1);
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($args);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $rows = array_map(fn (array $row): array => $this->castRow($row), $rows);
        $page = CursorPaginator::paginate($rows, $limit, 'desc');
        return [
            'items' => array_values($page['items']),
            'next_cursor' => $page['next_cursor'],
            'limit' => $limit,
            'cursor_applied' => $cursorApplied,
        ];
    }

    /** @param array{event?:string,surface?:string,q?:string,since?:string,until?:string} $filters */
    public function count(array $filters = []): int
    {
        [$where, $args] = $this->where($filters);
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM ' . self::TABLE . ' WHERE ' . implode(' AND ', $where));
        $stmt->execute($args);
        return (int) $stmt->fetchColumn();
    }

    /**
     * 汇总：事件总量、分类计数、独立查询词、零结果率、点击率。
     *
     * @param array{event?:string,surface?:string,q?:string,since?:string,until?:string} $filters
     * @return array{total:int,by_event:array<string,int>,unique_queries:int,zero_result_rate:float,click_through_rate:float}
     */
    public function summary(array $filters = []): array
    {
        [$where, $args] = $this->where($filters);
        $clause = implode(' AND ', $where);
        $byEvent = ['search_query' => 0, 'result_click' => 0, 'zero_result' => 0];
        $sql = 'SELECT event_type,COUNT(*) AS n,NULL AS unique_queries FROM ' . self::TABLE . ' WHERE ' . $clause . ' GROUP BY event_type'
            . ' UNION ALL '
            . 'SELECT NULL AS event_type,0 AS n,COUNT(DISTINCT query_text) AS unique_queries FROM ' . self::TABLE . " WHERE {$clause} AND query_text<>''";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(array_merge($args, $args));
        $total = 0;
        $uniqueQueries = 0;
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            if ($row['event_type'] === null) {
                $uniqueQueries = (int) $row['unique_queries'];
                continue;
            }
            $type = (string) $row['event_type'];
            $count = (int) $row['n'];
            $byEvent[$type] = ($byEvent[$type] ?? 0) + $count;
            $total += $count;
        }
        $searches = (int) ($byEvent['search_query'] ?? 0);
        return [
            'total' => $total,
            'by_event' => $byEvent,
            'unique_queries' => $uniqueQueries,
            'zero_result_rate' => $searches > 0 ? round(((int) ($byEvent['zero_result'] ?? 0)) / $searches, 4) : 0.0,
            'click_through_rate' => $searches > 0 ? round(((int) ($byEvent['result_click'] ?? 0)) / $searches, 4) : 0.0,
        ];
    }

    /**
     * 高频查询词（按事件次数降序）。
     *
     * @param array{event?:string,surface?:string,q?:string,since?:string,until?:string} $filters
     * @return array<int,array{query:string,count:int,zero_results:int}>
     */
    public function topQueries(array $filters = [], int $limit = 10): array
    {
        $limit = max(1, min(50, $limit));
        [$where, $args] = $this->where($filters);
        $where[] = "query_text<>''";
        $sql = 'SELECT query_text,COUNT(*) n,SUM(CASE WHEN event_type=? THEN 1 ELSE 0 END) z FROM ' . self::TABLE
            . ' WHERE ' . implode(' AND ', $where)
            . ' GROUP BY query_text ORDER BY n DESC, query_text ASC LIMIT ' . $limit;
        array_unshift($args, 'zero_result');
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($args);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[] = [
                'query' => (string) $row['query_text'],
                'count' => (int) $row['n'],
                'zero_results' => (int) $row['z'],
            ];
        }
        return $out;
    }

    /**
     * 零结果查询词（搜索体验优化输入）。
     *
     * @param array{event?:string,surface?:string,q?:string,since?:string,until?:string} $filters
     * @return array<int,array{query:string,count:int}>
     */
    public function zeroResultQueries(array $filters = [], int $limit = 10): array
    {
        $limit = max(1, min(50, $limit));
        $filters['event'] = 'zero_result';
        [$where, $args] = $this->where($filters);
        $where[] = "query_text<>''";
        $stmt = $this->pdo->prepare(
            'SELECT query_text,COUNT(*) n FROM ' . self::TABLE . ' WHERE ' . implode(' AND ', $where)
            . ' GROUP BY query_text ORDER BY n DESC, query_text ASC LIMIT ' . $limit
        );
        $stmt->execute($args);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[] = ['query' => (string) $row['query_text'], 'count' => (int) $row['n']];
        }
        return $out;
    }

    /** 数据面健康检查（只读，不修改数据）。 */
    public function healthCheck(): bool
    {
        try {
            $this->pdo->query('SELECT 1 FROM ' . self::TABLE . ' LIMIT 1');
            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * 保留策略：埋点数据只归档不自动删除，清理需单独人工审批。
     *
     * @return array{retention_days:int,auto_delete:bool,archive_target:string}
     */
    public function retentionPolicy(): array
    {
        return [
            'retention_days' => self::RETENTION_DAYS,
            'auto_delete' => false,
            'archive_target' => 'sc_search_event_archive',
        ];
    }

    /**
     * @param array{event_id?:string,event?:string,query?:string,surface?:string,result_id?:int,position?:int,user_hash?:string,shard_key?:string,occurred_at?:string} $event
     * @return array{event_id:string,event:string,query:string,surface:string,result_id:int,position:int,user_hash:string,shard_key:string,occurred_at:string}
     */
    public function validateEvent(array $event): array
    {
        $eventId = trim((string) ($event['event_id'] ?? ''));
        if ($eventId === '' || preg_match('/^[A-Za-z0-9][A-Za-z0-9_\-:.]{7,63}$/', $eventId) !== 1) {
            throw new InvalidArgumentException('event_id 必须为 8–64 位字母/数字/_:.-');
        }
        $type = (string) ($event['event'] ?? '');
        if (!in_array($type, SearchEventLogger::EVENTS, true)) {
            throw new InvalidArgumentException('事件类型非法');
        }
        $query = SearchEventLogger::sanitize((string) ($event['query'] ?? ''));
        if (mb_strlen($query) > self::MAX_QUERY_LENGTH) {
            $query = mb_substr($query, 0, self::MAX_QUERY_LENGTH);
        }
        $surface = trim((string) ($event['surface'] ?? 'search'));
        if ($surface === '') {
            $surface = 'search';
        }
        if (preg_match('/^[a-z0-9_\-]{1,40}$/i', $surface) !== 1) {
            throw new InvalidArgumentException('surface 非法');
        }
        $resultId = (int) ($event['result_id'] ?? 0);
        $position = (int) ($event['position'] ?? 0);
        if ($resultId < 0 || $position < 0 || $position > 1000) {
            throw new InvalidArgumentException('result_id/position 非法');
        }
        $userHash = trim((string) ($event['user_hash'] ?? 'anon'));
        $userHash = $userHash === '' ? 'anon' : substr(preg_replace('/[^A-Za-z0-9]/', '', $userHash) ?? 'anon', 0, 16);
        if ($userHash === '') {
            $userHash = 'anon';
        }
        $shardKey = trim((string) ($event['shard_key'] ?? ''));
        if (mb_strlen($shardKey) > 64) {
            throw new InvalidArgumentException('shard_key 超长');
        }
        $occurredAt = trim((string) ($event['occurred_at'] ?? ''));
        if ($occurredAt === '') {
            $occurredAt = date('Y-m-d H:i:s');
        }
        $parsed = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $occurredAt);
        if ($parsed === false || $parsed->format('Y-m-d H:i:s') !== $occurredAt) {
            throw new InvalidArgumentException('occurred_at 需为 Y-m-d H:i:s');
        }
        return [
            'event_id' => $eventId,
            'event' => $type,
            'query' => $query,
            'surface' => $surface,
            'result_id' => $resultId,
            'position' => $position,
            'user_hash' => $userHash,
            'shard_key' => $shardKey,
            'occurred_at' => $occurredAt,
        ];
    }

    /**
     * @param array{event?:string,surface?:string,q?:string,since?:string,until?:string} $filters
     * @return array{0:array<int,string>,1:array<int,mixed>}
     */
    private function where(array $filters): array
    {
        $where = ['1=1'];
        $args = [];
        $event = trim((string) ($filters['event'] ?? ''));
        if ($event !== '') {
            if (!in_array($event, SearchEventLogger::EVENTS, true)) {
                throw new InvalidArgumentException('事件类型非法');
            }
            $where[] = 'event_type=?';
            $args[] = $event;
        }
        $surface = trim((string) ($filters['surface'] ?? ''));
        if ($surface !== '') {
            if (preg_match('/^[a-z0-9_\-]{1,40}$/i', $surface) !== 1) {
                throw new InvalidArgumentException('surface 非法');
            }
            $where[] = 'surface=?';
            $args[] = $surface;
        }
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_substr($q, 0, 120));
            $where[] = "query_text LIKE ? ESCAPE '!'";
            $args[] = '%' . $escaped . '%';
        }
        foreach (['since' => '>=', 'until' => '<='] as $key => $op) {
            $value = trim((string) ($filters[$key] ?? ''));
            if ($value === '') {
                continue;
            }
            $parsed = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $value);
            if ($parsed === false || $parsed->format('Y-m-d H:i:s') !== $value) {
                throw new InvalidArgumentException($key . ' 时间格式非法');
            }
            $where[] = 'occurred_at ' . $op . ' ?';
            $args[] = $parsed->format('Y-m-d H:i:s');
        }
        return [$where, $args];
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private function castRow(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['result_id'] = (int) $row['result_id'];
        $row['position'] = (int) $row['position'];
        return $row;
    }
}
