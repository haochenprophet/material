<?php
declare(strict_types=1);

/**
 * 搜索降级与兜底领域服务（M04 F10）：健康判定 → 逐级降级 → 结果快照 → 结构化错误。
 *
 * 降级链路（SearchDegradationPolicy 决定目标模式）：
 *   normal → 主搜索（可注入 callable）
 *   cache_only → sc_search_fallback_result 最近可用结果快照
 *   db_fallback → 注入的数据库直查 callable
 *   filters_only → 只保留分类/属性筛选的空结果兜底（页面不白屏）
 *
 * 分层约定：页面/API 只依赖本服务；safe* 方法不抛异常，返回 {ok,data,error}；
 * 仓储可为空（CLI/演示/无数据库环境），此时自动跳过快照读写并把来源标记为 default。
 */
final class SearchFallbackService
{
    public const DEFAULT_LIMIT = 20;
    public const MAX_LIMIT = 100;
    public const MAX_HEALTH_LAG = 86400;

    public function __construct(private readonly ?PdoSearchFallbackRepository $snapshots = null)
    {
    }

    /**
     * 当前健康状态：显式覆盖 > 最新探针快照 > 全绿默认值。
     *
     * @param array<string,mixed> $override
     * @return array{search_ok:bool,cache_ok:bool,db_ok:bool,index_lag_seconds:int,source:string,captured_at:?string}
     */
    public function health(array $override = []): array
    {
        if ($override !== []) {
            foreach (['search_ok', 'cache_ok', 'db_ok'] as $key) {
                if (!array_key_exists($key, $override)) {
                    throw new InvalidArgumentException('健康状态缺少字段：' . $key);
                }
            }
            $lag = (int) ($override['index_lag_seconds'] ?? 0);
            if ($lag < 0 || $lag > self::MAX_HEALTH_LAG) {
                throw new InvalidArgumentException('index_lag_seconds 超出 0–' . self::MAX_HEALTH_LAG);
            }
            return [
                'search_ok' => (bool) $override['search_ok'],
                'cache_ok' => (bool) $override['cache_ok'],
                'db_ok' => (bool) $override['db_ok'],
                'index_lag_seconds' => $lag,
                'source' => 'override',
                'captured_at' => isset($override['captured_at']) ? (string) $override['captured_at'] : null,
            ];
        }
        $latest = $this->snapshots?->latestHealth();
        if ($latest !== null) {
            return [
                'search_ok' => (bool) $latest['search_ok'],
                'cache_ok' => (bool) $latest['cache_ok'],
                'db_ok' => (bool) $latest['db_ok'],
                'index_lag_seconds' => (int) $latest['index_lag_seconds'],
                'source' => 'health_snapshot',
                'captured_at' => (string) $latest['captured_at'],
            ];
        }
        return [
            'search_ok' => true,
            'cache_ok' => true,
            'db_ok' => true,
            'index_lag_seconds' => 0,
            'source' => 'default',
            'captured_at' => null,
        ];
    }

    /**
     * 降级状态读模型（页面/API 共用）。
     *
     * @param array<string,mixed> $override
     * @return array<string,mixed>
     */
    public function status(array $override = []): array
    {
        $health = $this->health($override);
        $decision = SearchDegradationPolicy::decide($health);
        $page = SearchDegradationPolicy::pagePolicy($health);
        $summary = $this->snapshots?->summary() ?? [
            'snapshots_total' => 0,
            'snapshots_active' => 0,
            'snapshots_expired' => 0,
            'health_snapshots' => 0,
        ];
        return [
            'mode' => $decision['mode'],
            'mode_label' => self::modeLabels()[$decision['mode']] ?? $decision['mode'],
            'allow_keyword' => (bool) $page['allow_keyword'],
            'max_results' => (int) $page['max_results'],
            'ttl' => (int) $decision['ttl'],
            'notice' => (string) $page['notice'],
            'health' => $health,
            'snapshots' => $summary,
            'lag_thresholds' => SearchDegradationPolicy::lagThresholds(),
            'cache_key_example' => SearchCachePolicy::key(['q' => '']),
            'source' => $this->snapshots !== null ? 'sc_search_fallback_result' : 'default',
            'generated_at' => date('c'),
        ];
    }

    /** @param array<string,mixed> $override @return array{ok:bool,data:mixed,error:?array<string,mixed>} */
    public function safeStatus(array $override = []): array
    {
        try {
            return ['ok' => true, 'data' => $this->status($override), 'error' => null];
        } catch (InvalidArgumentException $e) {
            return $this->failure('invalid_request', $e->getMessage(), 422);
        } catch (Throwable) {
            return $this->failure('degradation_error', '降级状态服务异常', 503);
        }
    }

    /**
     * 逐级降级执行搜索。可抛出 InvalidArgumentException（查询参数非法）。
     *
     * @param array{q?:string,filters?:array<string,string>,surface?:string,role?:string} $query
     * @param callable():array<string,mixed> $primary 主搜索（OpenSearch 等）
     * @param callable():(array<string,mixed>|null)|null $dbFallback 数据库直查
     * @param array<string,mixed> $healthOverride
     * @return array<string,mixed>
     */
    public function resolve(array $query, callable $primary, ?callable $dbFallback = null, array $healthOverride = []): array
    {
        $q = trim((string) ($query['q'] ?? ''));
        if (mb_strlen($q) > 200) {
            throw new InvalidArgumentException('查询词最长 200 字符');
        }
        $surface = trim((string) ($query['surface'] ?? 'search'));
        if (preg_match('/^[a-z0-9_\-]{1,40}$/i', $surface) !== 1) {
            throw new InvalidArgumentException('surface 非法');
        }
        $cacheKey = SearchCachePolicy::key([
            'q' => $q,
            'filters' => (array) ($query['filters'] ?? []),
            'surface' => $surface,
            'role' => (string) ($query['role'] ?? 'public'),
        ]);
        $health = $this->health($healthOverride);
        $decision = SearchDegradationPolicy::decide($health);
        $mode = (string) $decision['mode'];
        $attempts = [];

        if ($mode === 'normal') {
            try {
                $raw = $primary();
                $attempts[] = 'primary_ok';
                return $this->result($mode, 'primary', $this->items($raw), $this->total($raw), (string) $decision['notice'], $cacheKey, 0, $attempts, $health, $q, $surface);
            } catch (Throwable) {
                $attempts[] = 'primary_failed';
                $this->recordHealthQuiet(['search_ok' => false, 'cache_ok' => $health['cache_ok'], 'db_ok' => $health['db_ok'], 'index_lag_seconds' => $health['index_lag_seconds']]);
                $health['search_ok'] = false;
                $mode = $health['cache_ok'] ? 'cache_only' : ($health['db_ok'] ? 'db_fallback' : 'filters_only');
            }
        }
        if ($mode === 'cache_only') {
            $snapshot = null;
            if ($this->snapshots !== null && $health['cache_ok']) {
                try {
                    $snapshot = $this->snapshots->findSnapshot($cacheKey);
                } catch (Throwable) {
                    $snapshot = null;
                }
            }
            if ($snapshot !== null) {
                $attempts[] = 'cache_hit';
                $payload = is_array($snapshot['payload'] ?? null) ? $snapshot['payload'] : [];
                $items = is_array($payload['items'] ?? null) ? array_values($payload['items']) : [];
                return $this->result('cache_only', 'cache_snapshot', $items, count($items), (string) SearchDegradationPolicy::decide($health)['notice'], $cacheKey, (int) $snapshot['expires_in'], $attempts, $health, $q, $surface);
            }
            $attempts[] = 'cache_miss';
            $mode = $health['db_ok'] ? 'db_fallback' : 'filters_only';
        }
        if ($mode === 'db_fallback' && $dbFallback !== null) {
            try {
                $raw = $dbFallback();
                if (is_array($raw)) {
                    $attempts[] = 'db_hit';
                    return $this->result('db_fallback', 'db_query', $this->items($raw), $this->total($raw), '已降级为关键词直查，结果可能不完整', $cacheKey, SearchCachePolicy::TTL_FALLBACK, $attempts, $health, $q, $surface);
                }
                $attempts[] = 'db_empty';
            } catch (Throwable) {
                $attempts[] = 'db_failed';
            }
        }
        $attempts[] = 'filters_only';
        $notice = (string) SearchDegradationPolicy::pagePolicy($health)['notice'];
        if ($notice === '') {
            $notice = '搜索服务暂不可用，已降级为分类/属性筛选';
        }
        return $this->result('filters_only', 'filters', [], 0, $notice, $cacheKey, 0, $attempts, $health, $q, $surface);
    }

    /**
     * @param array<string,mixed> $query
     * @return array{ok:bool,data:mixed,error:?array<string,mixed>}
     */
    public function safeResolve(array $query, callable $primary, ?callable $dbFallback = null, array $healthOverride = []): array
    {
        try {
            return ['ok' => true, 'data' => $this->resolve($query, $primary, $dbFallback, $healthOverride), 'error' => null];
        } catch (InvalidArgumentException $e) {
            return $this->failure('invalid_request', $e->getMessage(), 422);
        } catch (Throwable) {
            return $this->failure('fallback_unavailable', '搜索降级服务异常', 503);
        }
    }

    /**
     * 写入最近可用结果快照（cache_key 幂等）。可抛出 InvalidArgumentException。
     *
     * @param array<string,mixed> $input
     * @return array{id:int,cache_key:string,created:bool,ttl:int,expires_at:string,result_count:int}
     */
    public function recordSnapshot(array $input): array
    {
        if ($this->snapshots === null) {
            throw new InvalidArgumentException('当前环境未启用结果快照存储');
        }
        $query = is_array($input['query'] ?? null) ? $input['query'] : ['q' => (string) ($input['q'] ?? '')];
        $cacheKey = trim((string) ($input['cache_key'] ?? ''));
        if ($cacheKey === '') {
            $cacheKey = SearchCachePolicy::key([
                'q' => (string) ($query['q'] ?? ''),
                'filters' => (array) ($query['filters'] ?? []),
                'surface' => (string) ($query['surface'] ?? 'search'),
                'role' => (string) ($query['role'] ?? 'public'),
            ]);
        }
        $items = $input['items'] ?? null;
        if (!is_array($items)) {
            throw new InvalidArgumentException('items 必须是数组');
        }
        $mode = (string) ($input['mode'] ?? 'cache_only');
        $ttl = (int) ($input['ttl'] ?? SearchCachePolicy::TTL_EMPTY);
        return $this->snapshots->upsertSnapshot([
            'cache_key' => $cacheKey,
            'query' => (string) ($query['q'] ?? ''),
            'mode' => $mode,
            'items' => array_values($items),
            'result_count' => count($items),
            'ttl' => $ttl,
        ]);
    }

    /** @param array<string,mixed> $input @return array{ok:bool,data:mixed,error:?array<string,mixed>} */
    public function safeRecordSnapshot(array $input): array
    {
        try {
            return ['ok' => true, 'data' => $this->recordSnapshot($input), 'error' => null];
        } catch (InvalidArgumentException $e) {
            return $this->failure('invalid_request', $e->getMessage(), 422);
        } catch (PDOException) {
            return $this->failure('degradation_unavailable', '结果快照存储暂时不可用，请稍后重试', 503);
        } catch (Throwable) {
            return $this->failure('degradation_error', '结果快照服务异常', 503);
        }
    }

    /**
     * 结果快照列表 + 汇总。
     *
     * @param array<string,mixed> $query
     * @return array<string,mixed>
     */
    public function snapshots(array $query): array
    {
        $normalized = $this->validateListQuery($query);
        $page = ['items' => [], 'next_cursor' => null, 'limit' => $normalized['limit'], 'cursor_applied' => false];
        $summary = ['snapshots_total' => 0, 'snapshots_active' => 0, 'snapshots_expired' => 0, 'health_snapshots' => 0];
        if ($this->snapshots !== null) {
            $page = $this->snapshots->listSnapshots($normalized, $normalized['cursor'] !== '' ? $normalized['cursor'] : null, $normalized['limit']);
            $summary = $this->snapshots->summary();
        }
        return [
            'items' => $page['items'],
            'count' => count($page['items']),
            'next_cursor' => $page['next_cursor'],
            'has_more' => $page['next_cursor'] !== null,
            'limit' => $page['limit'],
            'summary' => $summary,
            'query' => $normalized,
            'retention' => $this->snapshots?->retentionPolicy() ?? ['auto_delete' => false, 'expired_scan' => 'read_only_count', 'max_payload_bytes' => 65535],
        ];
    }

    /** @param array<string,mixed> $query @return array{ok:bool,data:mixed,error:?array<string,mixed>} */
    public function safeSnapshots(array $query): array
    {
        try {
            return ['ok' => true, 'data' => $this->snapshots($query), 'error' => null];
        } catch (InvalidArgumentException $e) {
            return $this->failure('invalid_request', $e->getMessage(), 422);
        } catch (PDOException) {
            return $this->failure('degradation_unavailable', '结果快照数据暂时不可用，请稍后重试', 503);
        } catch (Throwable) {
            return $this->failure('degradation_error', '结果快照服务异常', 503);
        }
    }

    /**
     * 健康探针历史。
     *
     * @param array<string,mixed> $query
     * @return array<string,mixed>
     */
    public function history(array $query): array
    {
        $limit = max(1, min(self::MAX_LIMIT, (int) ($query['limit'] ?? self::DEFAULT_LIMIT)));
        $cursor = trim((string) ($query['cursor'] ?? ''));
        if (mb_strlen($cursor) > 256) {
            throw new InvalidArgumentException('游标非法');
        }
        $page = ['items' => [], 'next_cursor' => null, 'limit' => $limit, 'cursor_applied' => false];
        if ($this->snapshots !== null) {
            $page = $this->snapshots->listHealth($cursor !== '' ? $cursor : null, $limit);
        }
        return [
            'items' => $page['items'],
            'count' => count($page['items']),
            'next_cursor' => $page['next_cursor'],
            'has_more' => $page['next_cursor'] !== null,
            'limit' => $page['limit'],
            'query' => ['cursor' => $cursor, 'limit' => $limit],
        ];
    }

    /** @param array<string,mixed> $query @return array{ok:bool,data:mixed,error:?array<string,mixed>} */
    public function safeHistory(array $query): array
    {
        try {
            return ['ok' => true, 'data' => $this->history($query), 'error' => null];
        } catch (InvalidArgumentException $e) {
            return $this->failure('invalid_request', $e->getMessage(), 422);
        } catch (PDOException) {
            return $this->failure('degradation_unavailable', '健康探针数据暂时不可用，请稍后重试', 503);
        } catch (Throwable) {
            return $this->failure('degradation_error', '健康探针服务异常', 503);
        }
    }

    /**
     * 记录一次健康探针并返回降级决策。可抛出 InvalidArgumentException。
     *
     * @param array<string,mixed> $input
     * @return array{snapshot:array<string,mixed>,status:array<string,mixed>}
     */
    public function probe(array $input): array
    {
        $health = [
            'search_ok' => $input['search_ok'] ?? true,
            'cache_ok' => $input['cache_ok'] ?? true,
            'db_ok' => $input['db_ok'] ?? true,
            'index_lag_seconds' => (int) ($input['index_lag_seconds'] ?? 0),
        ];
        $recorded = ['id' => 0, 'snapshot_id' => '', 'created' => false, 'duplicate' => false];
        if ($this->snapshots !== null) {
            $recorded = $this->snapshots->recordHealth([
                'snapshot_id' => (string) ($input['snapshot_id'] ?? ''),
                'search_ok' => $health['search_ok'],
                'cache_ok' => $health['cache_ok'],
                'db_ok' => $health['db_ok'],
                'index_lag_seconds' => $health['index_lag_seconds'],
                'mode' => (string) ($input['mode'] ?? ''),
                'notice' => (string) ($input['notice'] ?? ''),
                'shard_key' => (string) ($input['shard_key'] ?? ''),
            ]);
            $health = $this->health();
        }
        return ['snapshot' => $recorded, 'status' => $this->status($health)];
    }

    /** @param array<string,mixed> $input @return array{ok:bool,data:mixed,error:?array<string,mixed>} */
    public function safeProbe(array $input): array
    {
        try {
            return ['ok' => true, 'data' => $this->probe($input), 'error' => null];
        } catch (InvalidArgumentException $e) {
            return $this->failure('invalid_request', $e->getMessage(), 422);
        } catch (PDOException) {
            return $this->failure('degradation_unavailable', '健康探针写入暂时不可用，请稍后重试', 503);
        } catch (Throwable) {
            return $this->failure('degradation_error', '健康探针服务异常', 503);
        }
    }

    /** @return array<string,mixed> */
    public function diagnostics(): array
    {
        return [
            'status' => $this->status(),
            'snapshots' => $this->snapshots(['limit' => 5]),
            'history' => $this->history(['limit' => 5]),
            'policy' => self::rules(),
            'generated_at' => date('c'),
        ];
    }

    /** @return array<string,mixed> @return array{ok:bool,data:mixed,error:?array<string,mixed>} */
    public function safeDiagnostics(): array
    {
        try {
            return ['ok' => true, 'data' => $this->diagnostics(), 'error' => null];
        } catch (Throwable) {
            return $this->failure('degradation_error', '降级诊断服务异常', 503);
        }
    }

    /** @return array<string,string> */
    public static function modeLabels(): array
    {
        return [
            'normal' => '正常',
            'cache_only' => '仅缓存',
            'db_fallback' => '数据库直查',
            'filters_only' => '仅筛选',
        ];
    }

    /** @return array<string,string> */
    public static function modeDescriptions(): array
    {
        return [
            'normal' => '主搜索可用且索引延迟 ≤60s；全量关键词搜索。',
            'cache_only' => '主搜索不可用但缓存可用；展示最近可用结果快照（TTL 30s）。',
            'db_fallback' => '主搜索与缓存均不可用但数据库可用；关键词直查，结果可能不完整。',
            'filters_only' => '依赖全部不可用；只保留分类/属性筛选，页面不白屏。',
        ];
    }

    /** @return array<string,string> */
    public static function errorCodes(): array
    {
        return [
            'invalid_request' => '查询/探针参数非法（模式、游标、TTL、payload）',
            'degradation_unavailable' => '降级快照/探针存储不可用（不泄漏 SQL）',
            'degradation_error' => '降级服务异常',
            'fallback_unavailable' => '降级执行异常',
        ];
    }

    /** @return array<int,string> */
    public static function rules(): array
    {
        return [
            '降级顺序固定：normal → cache_only → db_fallback → filters_only，不跳级',
            '主搜索失败自动记录健康探针（search_ok=false），next 请求直接走缓存',
            '结果快照以 SearchCachePolicy::key() 为幂等键，过期读时忽略、不自动删除',
            'filters_only 兜底返回空结果 + notice，页面不白屏、仍可筛选',
            '错误统一结构化 {code,message,status}，不把 PDO/SQL 泄漏到页面/API',
        ];
    }

    /**
     * @param callable():array<string,mixed>|null $dbFallback
     * @return array<string,mixed>
     */
    private function result(string $mode, string $source, array $items, int $total, string $notice, string $cacheKey, int $ttl, array $attempts, array $health, string $q, string $surface): array
    {
        return [
            'mode' => $mode,
            'mode_label' => self::modeLabels()[$mode] ?? $mode,
            'degraded' => $mode !== 'normal',
            'source' => $source,
            'items' => $items,
            'count' => count($items),
            'total' => $total,
            'notice' => $notice,
            'cache_key' => $cacheKey,
            'ttl' => $ttl,
            'attempts' => $attempts,
            'health' => $health,
            'query' => ['q' => $q, 'surface' => $surface],
            'generated_at' => date('c'),
        ];
    }

    /** @return array{ok:true,data:array<string,mixed>,error:null} */
    private function success(array $data): array
    {
        return ['ok' => true, 'data' => $data, 'error' => null];
    }


    /** @param array<string,mixed> $raw @return array<int,mixed> */
    private function items(array $raw): array
    {
        return is_array($raw['items'] ?? null) ? array_values($raw['items']) : [];
    }

    /** @param array<string,mixed> $raw */
    private function total(array $raw): int
    {
        return max(count($this->items($raw)), (int) ($raw['total'] ?? 0));
    }

    /** @param array<string,mixed> $health */
    private function recordHealthQuiet(array $health): void
    {
        if ($this->snapshots === null) {
            return;
        }
        try {
            $this->snapshots->recordHealth($health);
        } catch (Throwable) {
            // 探针写入失败不影响降级主链路
        }
    }

    /**
     * @param array<string,mixed> $query
     * @return array{mode:string,q:string,cursor:string,limit:int}
     */
    private function validateListQuery(array $query): array
    {
        $mode = trim((string) ($query['mode'] ?? ''));
        if ($mode !== '' && !in_array($mode, SearchDegradationPolicy::MODES, true)) {
            throw new InvalidArgumentException('降级模式非法');
        }
        $q = trim((string) ($query['q'] ?? ''));
        if (mb_strlen($q) > 120) {
            $q = mb_substr($q, 0, 120);
        }
        $cursor = trim((string) ($query['cursor'] ?? ''));
        if (mb_strlen($cursor) > 256) {
            throw new InvalidArgumentException('游标非法');
        }
        $limit = max(1, min(self::MAX_LIMIT, (int) ($query['limit'] ?? self::DEFAULT_LIMIT)));
        return ['mode' => $mode, 'q' => $q, 'cursor' => $cursor, 'limit' => $limit];
    }

    /** @return array{ok:false,data:null,error:array{code:string,message:string,status:int}} */
    private function failure(string $code, string $message, int $status): array
    {
        return ['ok' => false, 'data' => null, 'error' => ['code' => $code, 'message' => $message, 'status' => $status]];
    }
}
