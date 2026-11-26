<?php
declare(strict_types=1);

/**
 * RFQ / 报价 / 比价授标 API（M05 F02 + F03）：method + path → [status, payload]。
 *
 * 契约（13 个路由）：
 * - GET  /api/v1/procurement/rfqs                             RFQ 列表（status/q/requirement_no/cursor/limit）
 * - POST /api/v1/procurement/rfqs                             幂等创建 RFQ（新建 201 / 重复 200）
 * - GET  /api/v1/procurement/rfqs/summary                      汇总 + KPI
 * - GET  /api/v1/procurement/rfqs/{rfq_no}                     RFQ 详情 + 需求行 + 报价与校验原因
 * - GET  /api/v1/procurement/rfqs/{rfq_no}/quotes              报价列表（status/cursor/limit）
 * - POST /api/v1/procurement/rfqs/{rfq_no}/quotes              提交报价（RfqEngine 校验，幂等 quote_no）
 * - POST /api/v1/procurement/rfqs/{rfq_no}/close               报价截止（越期报价单独标记）
 * - GET  /api/v1/procurement/rfqs/{rfq_no}/comparison          横向比价（落快照）
 * - POST /api/v1/procurement/rfqs/{rfq_no}/comparison          指定授标模式重算比价
 * - GET  /api/v1/procurement/rfqs/{rfq_no}/comparison/latest   最近一次比价快照
 * - POST /api/v1/procurement/rfqs/{rfq_no}/award               授标（single/split/auto，回写状态）
 * - GET  /api/v1/procurement/comparisons                       比价快照列表（游标分页）
 * - GET  /api/v1/procurement/comparisons/summary               比价汇总
 *
 * 错误码：invalid_request(422) / procurement_not_found(404) / procurement_conflict(409) /
 * procurement_unavailable(503) / route_not_found(404) / method_not_allowed(405)。
 * 鉴权与限流由 Api 层（ApiAuth + ApiRateLimiter）统一处理。
 */
final class RfqQuoteApi
{
    public function __construct(
        private readonly RfqQuoteService $rfqService,
        private readonly PriceComparisonService $comparisonService
    ) {
    }

    /**
     * @param array<string,mixed> $query
     * @param array<string,mixed> $body
     * @return array{0:int,1:array<string,mixed>}
     */
    public function handle(string $method, string $path, array $query = [], array $body = []): array
    {
        $method = strtoupper(trim($method));
        $path = '/' . trim($path, '/');
        $rfqPrefix = '/api/v1/procurement/rfqs';
        $cmpPrefix = '/api/v1/procurement/comparisons';

        if ($path === $rfqPrefix || $path === $rfqPrefix . '/') {
            if ($method === 'GET') {
                return $this->respond($this->rfqService->safeList($query, $this->cursor($query), $this->limit($query)));
            }
            if ($method === 'POST') {
                $result = $this->rfqService->safeCreateRfq($body);
                $status = $result['ok'] && ($result['data']['created'] ?? false) ? 201 : 200;
                return $this->respond($result, $status);
            }
            return $this->methodNotAllowed();
        }
        if ($path === $rfqPrefix . '/summary') {
            return $method === 'GET' ? $this->respond($this->rfqService->safeSummary()) : $this->methodNotAllowed();
        }
        if ($path === $cmpPrefix) {
            return $method === 'GET'
                ? $this->respond($this->comparisonService->safeList($query, $this->cursor($query), $this->limit($query)))
                : $this->methodNotAllowed();
        }
        if ($path === $cmpPrefix . '/summary') {
            return $method === 'GET' ? $this->respond($this->comparisonService->safeSummary()) : $this->methodNotAllowed();
        }
        if (preg_match('#^' . preg_quote($rfqPrefix, '#') . '/(RFQ-[A-Z0-9-]{4,36})$#', $path, $m) === 1) {
            return $method === 'GET' ? $this->respond($this->rfqService->safeDetail($m[1])) : $this->methodNotAllowed();
        }
        if (preg_match('#^' . preg_quote($rfqPrefix, '#') . '/(RFQ-[A-Z0-9-]{4,36})/quotes$#', $path, $m) === 1) {
            if ($method === 'GET') {
                return $this->respond($this->quotes($m[1], $query));
            }
            if ($method === 'POST') {
                $payload = $body;
                $payload['rfq_no'] = $m[1];
                $result = $this->rfqService->safeSubmitQuote($payload);
                $status = $result['ok'] && ($result['data']['created'] ?? false) ? 201 : 200;
                return $this->respond($result, $status);
            }
            return $this->methodNotAllowed();
        }
        if (preg_match('#^' . preg_quote($rfqPrefix, '#') . '/(RFQ-[A-Z0-9-]{4,36})/close$#', $path, $m) === 1) {
            if ($method !== 'POST') {
                return $this->methodNotAllowed();
            }
            return $this->respond($this->rfqService->safeCloseRfq($m[1], $this->optionalDate($body)));
        }
        if (preg_match('#^' . preg_quote($rfqPrefix, '#') . '/(RFQ-[A-Z0-9-]{4,36})/comparison$#', $path, $m) === 1) {
            if ($method === 'GET' || $method === 'POST') {
                $options = [
                    'as_of' => $this->optionalDate($body) ?? $this->optionalDate($query),
                    'award_mode' => (string) ($body['award_mode'] ?? $query['award_mode'] ?? 'auto'),
                ];
                return $this->respond($this->comparisonService->safeCompare($m[1], $options));
            }
            return $this->methodNotAllowed();
        }
        if (preg_match('#^' . preg_quote($rfqPrefix, '#') . '/(RFQ-[A-Z0-9-]{4,36})/comparison/latest$#', $path, $m) === 1) {
            return $method === 'GET'
                ? $this->respond($this->comparisonService->safeLatest($m[1]))
                : $this->methodNotAllowed();
        }
        if (preg_match('#^' . preg_quote($rfqPrefix, '#') . '/(RFQ-[A-Z0-9-]{4,36})/award$#', $path, $m) === 1) {
            if ($method !== 'POST') {
                return $this->methodNotAllowed();
            }
            return $this->respond($this->comparisonService->safeAward($m[1], [
                'as_of' => $this->optionalDate($body),
                'award_mode' => (string) ($body['award_mode'] ?? 'auto'),
                'actor' => (string) ($body['actor'] ?? 'api'),
            ]));
        }
        return [404, ['data' => null, 'error' => ['code' => 'route_not_found', 'message' => '接口不存在']]];
    }

    /**
     * 报价列表（复用 detail 中的报价数据，保证与详情口径一致）。
     *
     * @param array<string,mixed> $query
     * @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>}
     */
    private function quotes(string $rfqNo, array $query): array
    {
        $result = $this->rfqService->safeDetail($rfqNo);
        if (!$result['ok']) {
            return $result;
        }
        $data = (array) $result['data'];
        $status = strtolower(trim((string) ($query['status'] ?? '')));
        $items = (array) ($data['quotes'] ?? []);
        if ($status !== '') {
            if (!in_array($status, PdoRfqQuoteRepository::QUOTE_STATUSES, true)) {
                return ['ok' => false, 'data' => null, 'error' => ['code' => 'invalid_request', 'message' => '报价状态非法', 'status' => 422]];
            }
            $items = array_values(array_filter($items, static fn (array $q): bool => (string) ($q['status'] ?? '') === $status));
        }
        $limit = $this->limit($query);
        $cursor = $this->cursor($query);
        $offset = 0;
        if ($cursor !== null) {
            $decoded = CursorPaginator::decode($cursor);
            if ($decoded === null || !ctype_digit($decoded['id'])) {
                return ['ok' => false, 'data' => null, 'error' => ['code' => 'invalid_request', 'message' => '游标非法', 'status' => 422]];
            }
            $offset = (int) $decoded['id'];
        }
        $slice = array_slice($items, $offset, $limit);
        $nextOffset = $offset + count($slice);
        return ['ok' => true, 'data' => [
            'rfq_no' => (string) ($data['rfq']['rfq_no'] ?? $rfqNo),
            'items' => $slice,
            'count' => count($slice),
            'total' => count($items),
            'next_cursor' => $nextOffset < count($items) ? CursorPaginator::encode(['id' => $nextOffset]) : null,
            'has_more' => $nextOffset < count($items),
            'limit' => $limit,
            'source' => 'repository',
        ], 'error' => null];
    }

    /**
     * @param array{ok:bool,data:mixed,error:?array<string,mixed>} $result
     * @return array{0:int,1:array<string,mixed>}
     */
    private function respond(array $result, int $okStatus = 200): array
    {
        if ($result['ok']) {
            return [$okStatus, ['data' => $result['data'], 'error' => null]];
        }
        $error = $result['error'] ?? ['code' => 'procurement_unavailable', 'message' => '采购服务异常', 'status' => 503];
        return [(int) ($error['status'] ?? 503), [
            'data' => null,
            'error' => ['code' => (string) $error['code'], 'message' => (string) $error['message']],
        ]];
    }

    /** @param array<string,mixed> $query */
    private function cursor(array $query): ?string
    {
        $cursor = trim((string) ($query['cursor'] ?? ''));
        return $cursor === '' ? null : $cursor;
    }

    /** @param array<string,mixed> $query */
    private function limit(array $query): int
    {
        return max(1, min(PdoRfqQuoteRepository::MAX_LIMIT, (int) ($query['limit'] ?? PdoRfqQuoteRepository::DEFAULT_LIMIT)));
    }

    /** @param array<string,mixed> $body @return string|null */
    private function optionalDate(array $body): ?string
    {
        $value = trim((string) ($body['as_of'] ?? ''));
        return $value === '' ? null : $value;
    }

    /** @return array{0:int,1:array<string,mixed>} */
    private function methodNotAllowed(): array
    {
        return [405, ['data' => null, 'error' => ['code' => 'method_not_allowed', 'message' => '方法不允许']]];
    }

    /** @return array<int,array{method:string,path:string,purpose:string}> */
    public static function routes(): array
    {
        return [
            ['method' => 'GET', 'path' => '/api/v1/procurement/rfqs', 'purpose' => 'RFQ 列表（游标分页）'],
            ['method' => 'POST', 'path' => '/api/v1/procurement/rfqs', 'purpose' => '幂等创建 RFQ'],
            ['method' => 'GET', 'path' => '/api/v1/procurement/rfqs/summary', 'purpose' => 'RFQ 汇总与 KPI'],
            ['method' => 'GET', 'path' => '/api/v1/procurement/rfqs/{rfq_no}', 'purpose' => 'RFQ 详情与报价'],
            ['method' => 'GET', 'path' => '/api/v1/procurement/rfqs/{rfq_no}/quotes', 'purpose' => '报价列表'],
            ['method' => 'POST', 'path' => '/api/v1/procurement/rfqs/{rfq_no}/quotes', 'purpose' => '提交报价（引擎校验）'],
            ['method' => 'POST', 'path' => '/api/v1/procurement/rfqs/{rfq_no}/close', 'purpose' => '报价截止'],
            ['method' => 'GET', 'path' => '/api/v1/procurement/rfqs/{rfq_no}/comparison', 'purpose' => '横向比价'],
            ['method' => 'POST', 'path' => '/api/v1/procurement/rfqs/{rfq_no}/comparison', 'purpose' => '指定模式重算比价'],
            ['method' => 'GET', 'path' => '/api/v1/procurement/rfqs/{rfq_no}/comparison/latest', 'purpose' => '最近比价快照'],
            ['method' => 'POST', 'path' => '/api/v1/procurement/rfqs/{rfq_no}/award', 'purpose' => '授标并回写状态'],
            ['method' => 'GET', 'path' => '/api/v1/procurement/comparisons', 'purpose' => '比价快照列表'],
            ['method' => 'GET', 'path' => '/api/v1/procurement/comparisons/summary', 'purpose' => '比价汇总'],
        ];
    }

    /** @return array<int,string> */
    public static function rules(): array
    {
        return [
            '统一响应 {data,error}；未知路由 404 route_not_found，方法不符 405 method_not_allowed',
            'POST rfqs 以 rfq_no/dedupe_key 幂等：新建 201，重复 200 且 created=false',
            'POST quotes 先由 RfqEngine 校验；无效报价仍 201 落库（valid=false + reasons），RFQ 状态 draft→open',
            'close 后不再接收报价（409 procurement_conflict）；越期报价在 close 响应中单独列出',
            'comparison 以 comparison_key 幂等覆盖快照；GET 与 POST 同构，POST 可指定 award_mode',
            'award 只回写报价状态与 RFQ 状态，不删除数据；鉴权/限流由 Api 层统一处理',
        ];
    }
}
