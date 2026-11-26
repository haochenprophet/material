<?php
declare(strict_types=1);

/**
 * 搜索埋点领域服务（M04 F09）：事件受理、查询归一化、结构化错误、看板读模型。
 *
 * 分层约定：
 * - 页面/API 只依赖本服务，不直接接触 SQL；
 * - 所有 safe* 方法不抛异常，统一返回 {ok,data,error:{code,message,status}}；
 * - 仓储异常转换成固定文案，不把 PDO/SQL 细节泄漏到页面；
 * - event_id 为幂等键，重试写入返回同一行（created=false）。
 */
final class SearchAnalyticsService
{
    public const DEFAULT_LIMIT = 20;
    public const MAX_LIMIT = 100;
    public const MAX_QUERY_LENGTH = 120;
    public const WINDOWS = ['1h', '24h', '7d', '30d', 'all'];

    public function __construct(private readonly PdoSearchEventRepository $events)
    {
    }

    /**
     * 受理一条事件（校验 → PII 清洗 → 幂等写入）。可抛出 InvalidArgumentException。
     *
     * @param array<string,mixed> $input
     * @return array{event_id:string,event:string,query:string,surface:string,occurred_at:string,stored:bool,created:bool,duplicate:bool,reason:string}
     */
    public function record(array $input): array
    {
        $rawEvent = (string) ($input['event'] ?? '');
        $rate = 1.0;
        if (isset($input['sample_rate'])) {
            $rate = (float) $input['sample_rate'];
            if ($rate < 0.0 || $rate > 1.0) {
                throw new InvalidArgumentException('sample_rate 必须在 0–1');
            }
        }
        $built = SearchEventLogger::build($input, $rate);
        if (!$built['ok']) {
            if ($built['reason'] === 'sampled_out') {
                return [
                    'event_id' => '',
                    'event' => $rawEvent,
                    'query' => SearchEventLogger::sanitize((string) ($input['query'] ?? '')),
                    'surface' => (string) ($input['surface'] ?? 'search'),
                    'occurred_at' => '',
                    'stored' => false,
                    'created' => false,
                    'duplicate' => false,
                    'reason' => 'sampled_out',
                ];
            }
            throw new InvalidArgumentException('未知事件类型');
        }
        /** @var array<string,mixed> $event */
        $event = $built['event'];
        $eventId = trim((string) ($input['event_id'] ?? ''));
        if ($eventId === '') {
            // 客户端未提供幂等键时生成稳定随机键，重试语义由客户端负责
            $eventId = 'evt_' . bin2hex(random_bytes(12));
        }
        $stored = $this->events->record([
            'event_id' => $eventId,
            'event' => (string) $event['event'],
            'query' => (string) $event['query'],
            'surface' => (string) $event['surface'],
            'result_id' => (int) $event['result_id'],
            'position' => (int) $event['position'],
            'user_hash' => (string) $event['user_hash'],
            'shard_key' => (string) ($input['shard_key'] ?? ''),
            'occurred_at' => (string) ($input['occurred_at'] ?? date('Y-m-d H:i:s')),
        ]);
        return [
            'event_id' => $stored['event_id'],
            'event' => (string) $event['event'],
            'query' => (string) $event['query'],
            'surface' => (string) $event['surface'],
            'occurred_at' => (string) ($input['occurred_at'] ?? date('Y-m-d H:i:s')),
            'stored' => $stored['created'] || $stored['duplicate'],
            'created' => $stored['created'],
            'duplicate' => $stored['duplicate'],
            'reason' => $stored['duplicate'] ? 'duplicate' : 'created',
        ];
    }

    /** @param array<string,mixed> $input @return array{ok:bool,data:mixed,error:?array<string,mixed>} */
    public function safeRecord(array $input): array
    {
        try {
            return ['ok' => true, 'data' => $this->record($input), 'error' => null];
        } catch (InvalidArgumentException $e) {
            return $this->failure('event_rejected', $e->getMessage(), 422);
        } catch (PDOException) {
            return $this->failure('analytics_unavailable', '搜索埋点存储暂时不可用，请稍后重试', 503);
        } catch (Throwable) {
            return $this->failure('analytics_error', '搜索埋点服务异常，请稍后重试', 503);
        }
    }

    /**
     * 事件列表（游标分页）。可抛出 InvalidArgumentException。
     *
     * @param array<string,mixed> $query
     * @return array{items:array<int,array<string,mixed>>,count:int,next_cursor:?string,has_more:bool,limit:int,query:array<string,mixed>}
     */
    public function listEvents(array $query): array
    {
        $normalized = $this->validateQuery($query);
        $page = $this->events->list($normalized, $normalized['cursor'] !== '' ? $normalized['cursor'] : null, $normalized['limit']);
        $items = [];
        foreach ($page['items'] as $row) {
            $items[] = $this->decorate($row);
        }
        return [
            'items' => $items,
            'count' => count($items),
            'next_cursor' => $page['next_cursor'],
            'has_more' => $page['next_cursor'] !== null,
            'limit' => $page['limit'],
            'query' => $normalized,
        ];
    }

    /** @param array<string,mixed> $query @return array{ok:bool,data:mixed,error:?array<string,mixed>} */
    public function safeList(array $query): array
    {
        return $this->guard(fn (): array => $this->listEvents($query));
    }

    /**
     * 汇总指标。可抛出 InvalidArgumentException。
     *
     * @param array<string,mixed> $query
     * @return array{summary:array<string,mixed>,top_queries:array<int,array<string,mixed>>,zero_results:array<int,array<string,mixed>>,query:array<string,mixed>,generated_at:string}
     */
    public function summary(array $query): array
    {
        $normalized = $this->validateQuery($query);
        $summary = $this->events->summary($normalized);
        return [
            'summary' => $summary,
            'top_queries' => $this->events->topQueries($normalized, 10),
            'zero_results' => $this->events->zeroResultQueries($normalized, 10),
            'query' => $normalized,
            'generated_at' => date('c'),
        ];
    }

    /** @param array<string,mixed> $query @return array{ok:bool,data:mixed,error:?array<string,mixed>} */
    public function safeSummary(array $query): array
    {
        return $this->guard(fn (): array => $this->summary($query));
    }

    /**
     * 看板读模型：KPI 汇总 + 当前页事件 + 热词/零结果榜。
     *
     * @param array<string,mixed> $query
     * @return array<string,mixed>
     */
    public function dashboard(array $query): array
    {
        $normalized = $this->validateQuery($query);
        $page = $this->listEvents($query);
        return [
            'summary' => $this->events->summary($normalized),
            'events' => $page,
            'top_queries' => $this->events->topQueries($normalized, 8),
            'zero_results' => $this->events->zeroResultQueries($normalized, 8),
            'query' => $normalized,
            'generated_at' => date('c'),
        ];
    }

    /** @param array<string,mixed> $query @return array{ok:bool,data:mixed,error:?array<string,mixed>} */
    public function safeDashboard(array $query): array
    {
        return $this->guard(fn (): array => $this->dashboard($query));
    }

    /**
     * 查询参数归一化：裁剪、白名单、上限收敛；非法输入抛 InvalidArgumentException。
     *
     * @param array<string,mixed> $query
     * @return array{event:string,surface:string,q:string,window:string,since:string,until:string,cursor:string,limit:int}
     */
    public function validateQuery(array $query): array
    {
        $event = trim((string) ($query['event'] ?? ''));
        if ($event !== '' && !in_array($event, SearchEventLogger::EVENTS, true)) {
            throw new InvalidArgumentException('事件类型非法');
        }
        $surface = trim((string) ($query['surface'] ?? ''));
        if ($surface !== '' && preg_match('/^[a-z0-9_\-]{1,40}$/i', $surface) !== 1) {
            throw new InvalidArgumentException('surface 非法');
        }
        $q = trim((string) ($query['q'] ?? ''));
        if (mb_strlen($q) > self::MAX_QUERY_LENGTH) {
            $q = mb_substr($q, 0, self::MAX_QUERY_LENGTH);
        }
        $window = (string) ($query['window'] ?? '24h');
        if (!in_array($window, self::WINDOWS, true)) {
            $window = '24h';
        }
        $cursor = trim((string) ($query['cursor'] ?? ''));
        if (mb_strlen($cursor) > 256) {
            throw new InvalidArgumentException('游标非法');
        }
        $limit = (int) ($query['limit'] ?? self::DEFAULT_LIMIT);
        $limit = max(1, min(self::MAX_LIMIT, $limit));
        return [
            'event' => $event,
            'surface' => $surface,
            'q' => $q,
            'window' => $window,
            'since' => self::windowStart($window),
            'until' => '',
            'cursor' => $cursor,
            'limit' => $limit,
        ];
    }

    /** @return array<int,string> */
    public static function surfaces(): array
    {
        return ['search', 'suggest', 'category', 'page', 'api'];
    }

    /** @return array<string,string> */
    public static function eventLabels(): array
    {
        return [
            'search_query' => '搜索请求',
            'result_click' => '结果点击',
            'zero_result' => '零结果',
        ];
    }

    /** @return array<string,string> */
    public static function errorCodes(): array
    {
        return [
            'event_rejected' => '事件字段非法（事件类型/event_id/时间格式）',
            'invalid_request' => '查询参数非法（事件/场景/游标/时间）',
            'analytics_unavailable' => '埋点存储不可用（不泄漏 SQL）',
            'analytics_error' => '埋点服务异常',
        ];
    }

    /** @return array<string,string> */
    public static function rules(): array
    {
        return [
            'event_id 为幂等键：重复写入不产生重复事件（created=false）',
            '查询词落库前经 SearchEventLogger::sanitize 清洗邮箱/手机/长数字',
            '列表统一 keyset 游标分页（id DESC），禁止 LIMIT OFFSET',
            '零结果率 = zero_result / search_query；点击率 = result_click / search_query',
            '保留 90 天只归档不自动删除，清理需人工审批',
        ];
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private function decorate(array $row): array
    {
        $labels = self::eventLabels();
        $type = (string) ($row['event_type'] ?? '');
        $row['event_label'] = $labels[$type] ?? $type;
        $row['detail_url'] = '/admin/search-analytics?event=' . rawurlencode($type) . '&q=' . rawurlencode((string) ($row['query_text'] ?? ''));
        return $row;
    }

    /**
     * @param callable():array<string,mixed> $work
     * @return array{ok:bool,data:mixed,error:?array<string,mixed>}
     */
    private function guard(callable $work): array
    {
        try {
            return ['ok' => true, 'data' => $work(), 'error' => null];
        } catch (InvalidArgumentException $e) {
            return $this->failure('invalid_request', $e->getMessage(), 422);
        } catch (PDOException) {
            return $this->failure('analytics_unavailable', '搜索埋点数据暂时不可用，请稍后重试', 503);
        } catch (Throwable) {
            return $this->failure('analytics_error', '搜索埋点服务异常，请稍后重试', 503);
        }
    }

    /** @return array{ok:false,data:null,error:array{code:string,message:string,status:int}} */
    private function failure(string $code, string $message, int $status): array
    {
        return ['ok' => false, 'data' => null, 'error' => ['code' => $code, 'message' => $message, 'status' => $status]];
    }

    private static function windowStart(string $window): string
    {
        $now = time();
        return match ($window) {
            '1h' => date('Y-m-d H:i:s', $now - 3600),
            '7d' => date('Y-m-d H:i:s', $now - 7 * 86400),
            '30d' => date('Y-m-d H:i:s', $now - 30 * 86400),
            'all' => '',
            default => date('Y-m-d H:i:s', $now - 86400),
        };
    }
}
