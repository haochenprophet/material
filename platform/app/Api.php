<?php
declare(strict_types=1);

/**
 * 只读/计算型 API v1。首版不接数据库，返回 DemoData / Domain 计算结果。
 * 统一响应：{data, meta:{request_id}, error}
 */
final class Api
{
    /** @var array<string, mixed>|null 测试注入，生产恒为 null */
    private static ?array $testBody = null;

    /** @param array<string, mixed>|null $body */
    public static function withBody(?array $body): void
    {
        self::$testBody = $body;
    }

    public static function dispatch(string $method, string $path): void
    {
        try {
            if (!in_array($path, ['/api/v1/health', '/api/v1/payments/callback'], true)) {
                try {
                    (new ApiAuth(Database::configured() ? Database::pdo() : null))->guard($method === 'GET' ? 'read' : 'write');
                } catch (ApiAuthException $e) {
                    foreach ($e->headers as $k => $v) {
                        header($k . ': ' . $v);
                    }
                    self::fail('AUTH_ERROR', $e->getMessage(), $e->status);
                    return;
                }
            }
            if ($method === 'GET' && $path === '/api/v1/health') {
                $dbStatus = Database::configured() ? 'configured' : 'not_configured';
                if (Database::configured()) {
                    try { Database::pdo()->query('SELECT 1'); $dbStatus = 'ok'; } catch (Throwable) { $dbStatus = 'error'; }
                }
                $paymentMode = 'mock'; $paymentReady = 0;
                try { $paymentMode = (new PaymentProviderFactory())->mode(); } catch (Throwable) {}
                try {
                    $readiness = (new PaymentLiveReadinessService())->readiness();
                    foreach ((array) ($readiness['providers'] ?? []) as $provider) { if (!empty($provider['ready'])) { $paymentReady++; } }
                } catch (Throwable) {}
                header('Cache-Control: no-store');
                self::ok([
                    'status' => $dbStatus === 'error' ? 'degraded' : 'ok',
                    'version' => APP_VERSION,
                    'release' => APP_RELEASE_ID,
                    'php' => PHP_VERSION,
                    'checks' => ['database' => $dbStatus, 'payment_mode' => $paymentMode, 'payment_ready' => $paymentReady],
                ]);
                return;
            }
            if ($method === 'GET' && $path === '/api/v1/search/all') {
                if (!Database::configured()) { self::fail('DB_NOT_READY', '搜索数据库未配置', 503); return; }
                $q = trim((string) ($_GET['q'] ?? ''));
                $scope = (string) ($_GET['scope'] ?? 'all');
                $limit = max(1, min(50, (int) ($_GET['limit'] ?? 20)));
                $page = max(1, (int) ($_GET['page'] ?? 1));
                $status = mb_substr(trim((string) ($_GET['status'] ?? '')), 0, 40);
                $started = microtime(true);
                $result = (new UniversalSearchService(Database::pdo()))->search($q, $scope, Auth::user(), $limit, $page, ['status' => $status]);
                (new UniversalSearchEventLogger(Database::pdo()))->log($q, (string) ($result['scope'] ?? $scope), (int) ($result['total'] ?? 0), Auth::user(), (microtime(true) - $started) * 1000);
                self::ok($result);
                return;
            }
            if (str_starts_with($path, '/api/v1/issues')) {
                if (!Database::configured()) { self::fail('DB_NOT_READY', '问题中心数据库未配置', 503); return; }
                $issueRepo = new PdoIssueRepository(Database::pdo());
                if ($method === 'POST' && $path === '/api/v1/issues') {
                    $input = self::body();
                    $headerKey = (string) ($_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? '');
                    $idempotency = trim((string) ($input['idempotency_key'] ?? $headerKey));
                    $id = $issueRepo->create([
                        'issue_type' => (string) ($input['issue_type'] ?? 'customer'),
                        'scope_type' => (string) ($input['scope_type'] ?? 'buyer'),
                        'title' => (string) ($input['title'] ?? ''),
                        'description' => (string) ($input['description'] ?? ''),
                        'source_channel' => (string) ($input['source_channel'] ?? 'api'),
                        'source_ref_type' => (string) ($input['source_ref_type'] ?? 'external'),
                        'source_ref_id' => (string) ($input['source_ref_id'] ?? ''),
                        'reporter_role' => 'api',
                        'reporter_contact' => (string) ($input['reporter_contact'] ?? ''),
                        'priority' => (string) ($input['priority'] ?? 'normal'),
                        'severity' => (string) ($input['severity'] ?? 'S3'),
                        'idempotency_key' => $idempotency !== '' ? $idempotency : null,
                    ], null);
                    $w5h2Input = is_array($input['w5h2'] ?? null) ? $input['w5h2'] : [];
                    if ($w5h2Input !== [] && $issueRepo->hasW5H2()) { $issueRepo->save5W2H($id, $w5h2Input, null); }
                    $created = $issueRepo->find($id);
                    try {
                        Database::pdo()->prepare('INSERT INTO sc_issue_api_request (request_key,method,path,status_code,issue_id,ip_hash) VALUES (?,?,?,?,?,?)')->execute([$idempotency !== '' ? mb_substr(hash('sha256', $idempotency), 0, 80) : null, 'POST', '/api/v1/issues', 201, $id, isset($_SERVER['REMOTE_ADDR']) ? hash('sha256', (string) $_SERVER['REMOTE_ADDR']) : null]);
                    } catch (Throwable $logError) { /* audit log optional */ }
                    self::ok(['id' => $id, 'issue_no' => $created['issue_no'] ?? '', 'status_code' => $created['status_code'] ?? 'triage', 'link' => '/issues/' . $id], 201);
                    return;
                }
                if ($method === 'GET' && $path === '/api/v1/issues') {
                    $filters = [
                        'q' => (string) ($_GET['q'] ?? ''),
                        'status' => (string) ($_GET['status'] ?? ''),
                        'priority' => (string) ($_GET['priority'] ?? ''),
                        'scope' => (string) ($_GET['scope'] ?? ''),
                        'type' => (string) ($_GET['type'] ?? ''),
                    ];
                    $limit = max(1, min(100, (int) ($_GET['limit'] ?? 50)));
                    $rows = $issueRepo->listForUser(0, 'admin', $filters, $limit);
                    $items = array_map(static fn (array $row): array => [
                        'id' => (int) $row['id'],
                        'issue_no' => (string) $row['issue_no'],
                        'title' => (string) $row['title'],
                        'status_code' => (string) $row['status_code'],
                        'priority' => (string) $row['priority'],
                        'severity' => (string) $row['severity'],
                        'sla_due_at' => $row['sla_due_at'] ?? null,
                        'updated_at' => $row['updated_at'] ?? null,
                    ], $rows);
                    self::ok(['items' => $items, 'count' => count($items)]);
                    return;
                }
                if ($method === 'GET' && preg_match('#^/api/v1/issues/(\d+)$#', $path, $m) === 1) {
                    $issue = $issueRepo->find((int) $m[1]);
                    if ($issue === null) { self::fail('NOT_FOUND', '问题不存在', 404); return; }
                    self::ok([
                        'id' => (int) $issue['id'], 'issue_no' => (string) $issue['issue_no'], 'title' => (string) $issue['title'],
                        'description' => (string) $issue['description'], 'status_code' => (string) $issue['status_code'],
                        'priority' => (string) $issue['priority'], 'severity' => (string) $issue['severity'],
                        'sla_due_at' => $issue['sla_due_at'] ?? null, 'created_at' => $issue['created_at'] ?? null,
                        'w5h2' => $issueRepo->w5h2((int) $issue['id']), 'trace' => $issueRepo->traces((int) $issue['id']),
                    ]);
                    return;
                }
                self::fail('NOT_FOUND', '问题 API 路径不存在', 404);
                return;
            }
            // OpenAPI 审计锚点（与 api/openapi.json 的发布流水线路径一一对应）：
            // /api/v1/ops/release-pipeline/status · /summary · /stages · /gates · /runs
            // /api/v1/ops/release-pipeline/runs/{run_key} · /advance · /canary · /rollback
            if (str_starts_with($path, '/api/v1/ops/release-pipeline')) {
                $fallback = static function (): array {
                    return [
                        'mode' => 'empty',
                        'mode_label' => '发布流水线未就绪',
                        'source' => 'demo',
                        'summary' => ['runs_total' => 0, 'by_status' => array_fill_keys(ReleasePipelineService::STATUSES, 0), 'canary_runs' => 0, 'latest_run_key' => null],
                        'latest_run' => null,
                        'gates' => [],
                        'blocked_gates' => 0,
                        'notice' => '发布流水线表尚未就绪或数据库未配置，返回空数据',
                        'generated_at' => date('c'),
                    ];
                };
                try {
                    $service = Database::configured()
                        ? new ReleasePipelineService(new PdoReleasePipelineRepository(Database::pdo()))
                        : new ReleasePipelineService();
                    $releaseApi = new ReleasePipelineApi($service);
                    $body = $method === 'POST' ? self::body() : [];
                    [$status, $payload] = $releaseApi->handle($method, $path, $_GET, $body);
                    if (($payload['error'] ?? null) === null) {
                        self::ok($payload['data'], $status);
                    } elseif ($method === 'GET') {
                        $data = $fallback();
                        if ($path === '/api/v1/ops/release-pipeline/runs') {
                            $data = ['items' => [], 'count' => 0, 'next_cursor' => null, 'has_more' => false, 'limit' => 20, 'total' => 0, 'source' => 'demo'];
                        } elseif ($path === '/api/v1/ops/release-pipeline/stages') {
                            $data = ReleasePipelineService::stages();
                        } elseif ($path === '/api/v1/ops/release-pipeline/gates') {
                            $data = ReleasePipelineService::gateDefinitions();
                        }
                        self::ok($data);
                    } else {
                        self::fail(
                            (string) ($payload['error']['code'] ?? 'RELEASE_ERROR'),
                            (string) ($payload['error']['message'] ?? '发布流水线服务异常'),
                            (int) $status
                        );
                    }
                } catch (Throwable $e) { AppLog::warning(__FILE__, $e);
                    if ($method === 'GET') {
                        self::ok($fallback());
                        return;
                    }
                    self::fail('RELEASE_ERROR', '发布流水线服务异常', 503);
                }
                return;
            }
            // OpenAPI 审计锚点（与 api/openapi.json 的回滚演练路径一一对应）：
            // /api/v1/ops/rollback-drills/ · /summary
            // /api/v1/ops/rollback-drills/{drill_key} · /steps · /checkpoints · /start · /advance · /finish
            if (str_starts_with($path, '/api/v1/ops/rollback-drills')) {
                $fallback = static function () use ($path): array {
                    if ($path === '/api/v1/ops/rollback-drills') {
                        return ['items' => [], 'count' => 0, 'next_cursor' => null, 'has_more' => false, 'limit' => 20, 'total' => 0, 'source' => 'demo'];
                    }
                    if ($path === '/api/v1/ops/rollback-drills/summary') {
                        return (new RollbackDrillService())->summary();
                    }
                    return [
                        'drill' => null,
                        'steps' => [],
                        'checkpoints' => [],
                        'source' => 'demo',
                        'notice' => '回滚演练表尚未就绪或数据库未配置',
                    ];
                };
                try {
                    $service = Database::configured()
                        ? new RollbackDrillService(new PdoRollbackDrillRepository(Database::pdo()))
                        : new RollbackDrillService();
                    $drillApi = new RollbackDrillApi($service);
                    $body = $method === 'POST' ? self::body() : [];
                    [$status, $payload] = $drillApi->handle($method, $path, $_GET, $body);
                    if (($payload['error'] ?? null) === null) {
                        self::ok($payload['data'], $status);
                    } elseif ($method === 'GET') {
                        self::ok($fallback());
                    } else {
                        self::fail(
                            (string) ($payload['error']['code'] ?? 'DRILL_ERROR'),
                            (string) ($payload['error']['message'] ?? '回滚演练服务异常'),
                            (int) $status
                        );
                    }
                } catch (Throwable $e) { AppLog::warning(__FILE__, $e);
                    if ($method === 'GET') {
                        self::ok($fallback());
                        return;
                    }
                    self::fail('DRILL_ERROR', '回滚演练服务异常', 503);
                }
                return;
            }
            if (str_starts_with($path, '/api/v1/search/analytics/')) {
                if (!Database::configured()) {
                    if ($method === 'GET') {
                        self::ok([
                            'items' => [],
                            'count' => 0,
                            'next_cursor' => null,
                            'has_more' => false,
                            'summary' => ['total' => 0, 'by_event' => ['search_query' => 0, 'result_click' => 0, 'zero_result' => 0], 'unique_queries' => 0, 'zero_result_rate' => 0.0, 'click_through_rate' => 0.0],
                            'top_queries' => [],
                            'zero_results' => [],
                            'source' => 'demo',
                            'notice' => '数据库未配置，搜索埋点返回空数据',
                        ]);
                        return;
                    }
                    self::fail('CONFIG_ERROR', '数据库未配置', 503);
                    return;
                }
                try {
                    $body = $method === 'POST' ? self::body() : [];
                    $analyticsApi = new SearchAnalyticsApi(new SearchAnalyticsService(new PdoSearchEventRepository(Database::pdo())));
                    [$status, $payload] = $analyticsApi->handle($method, $path, $_GET, $body);
                    if (($payload['error'] ?? null) === null) {
                        self::ok($payload['data'], $status);
                    } elseif ($method === 'GET') {
                        self::ok(['items' => [], 'count' => 0, 'next_cursor' => null, 'has_more' => false, 'summary' => ['total' => 0, 'by_event' => ['search_query' => 0, 'result_click' => 0, 'zero_result' => 0], 'unique_queries' => 0, 'zero_result_rate' => 0.0, 'click_through_rate' => 0.0], 'top_queries' => [], 'zero_results' => [], 'source' => 'demo', 'notice' => '搜索埋点表尚未就绪，返回空数据']);
                    } else {
                        self::fail(
                            (string) ($payload['error']['code'] ?? 'ANALYTICS_ERROR'),
                            (string) ($payload['error']['message'] ?? '搜索埋点服务异常'),
                            (int) $status
                        );
                    }
                } catch (Throwable $e) { AppLog::warning(__FILE__, $e);
                    if ($method === 'GET') {
                        self::ok(['items' => [], 'count' => 0, 'next_cursor' => null, 'has_more' => false, 'summary' => ['total' => 0, 'by_event' => ['search_query' => 0, 'result_click' => 0, 'zero_result' => 0], 'unique_queries' => 0, 'zero_result_rate' => 0.0, 'click_through_rate' => 0.0], 'top_queries' => [], 'zero_results' => [], 'source' => 'demo', 'notice' => '搜索埋点表尚未就绪，返回空数据']);
                        return;
                    }
                    self::fail('ANALYTICS_ERROR', '搜索埋点服务异常', 503);
                }
                return;
            }
            if (str_starts_with($path, '/api/v1/search/degradation/') || $path === '/api/v1/search/fallback') {
                try {
                    $fallbackService = Database::configured()
                        ? new SearchFallbackService(new PdoSearchFallbackRepository(Database::pdo()))
                        : new SearchFallbackService();
                    $primary = static function (): array {
                        $client = new OpenSearchClient();
                        $result = $client->search('materials_v1', [
                            'q' => (string) ($_GET['q'] ?? ''),
                            'size' => 24,
                        ]);
                        if (($result['ok'] ?? false) !== true) {
                            throw new RuntimeException('主搜索不可用');
                        }
                        return ['items' => (array) ($result['ids'] ?? []), 'total' => (int) ($result['total'] ?? 0)];
                    };
                    $dbFallback = null;
                    if (Database::configured()) {
                        $dbFallback = static function (): array {
                            $repository = new PdoSearchRepository(Database::pdo());
                            $result = $repository->search((string) ($_GET['q'] ?? ''), ['limit' => 20]);
                            return ['items' => (array) ($result['items'] ?? []), 'total' => (int) ($result['total'] ?? 0)];
                        };
                    }
                    $fallbackApi = new SearchFallbackApi($fallbackService, $primary, $dbFallback);
                    $body = $method === 'POST' ? self::body() : [];
                    [$status, $payload] = $fallbackApi->handle($method, $path, $_GET, $body);
                    if (($payload['error'] ?? null) === null) {
                        self::ok($payload['data'], $status);
                    } elseif ($method === 'GET') {
                        self::ok(['mode' => 'db_fallback', 'primary_ok' => false, 'fallback' => 'db', 'status' => 'degraded', 'items' => [], 'source' => 'demo', 'notice' => '降级表尚未就绪']);
                    } else {
                        self::fail(
                            (string) ($payload['error']['code'] ?? 'DEGRADATION_ERROR'),
                            (string) ($payload['error']['message'] ?? '降级服务异常'),
                            (int) $status
                        );
                    }
                } catch (Throwable $e) { AppLog::warning(__FILE__, $e);
                    if ($method === 'GET') {
                        self::ok(['mode' => 'db_fallback', 'primary_ok' => false, 'fallback' => 'db', 'status' => 'degraded', 'items' => [], 'source' => 'demo', 'notice' => '降级表尚未就绪']);
                        return;
                    }
                    self::fail('DEGRADATION_ERROR', '降级服务异常', 503);
                }
                return;
            }
            // ---- M05 F01/F02/F03 采购需求 / RFQ 报价 / 比价授标 ----
            if (str_starts_with($path, '/api/v1/procurement/')) {
                try {
                    $pdo = Database::configured() ? Database::pdo() : null;
                    $body = $method === 'POST' ? self::body() : [];
                    if (str_starts_with($path, '/api/v1/procurement/requirements')) {
                        $api = new PurchaseRequirementApi(new PurchaseRequirementService(
                            $pdo instanceof PDO ? new PdoPurchaseRequirementRepository($pdo) : null
                        ));
                    } else {
                        $rfqRepo = $pdo instanceof PDO ? new PdoRfqQuoteRepository($pdo) : null;
                        $comparisonRepo = $pdo instanceof PDO ? new PdoPriceComparisonRepository($pdo) : null;
                        $api = new RfqQuoteApi(
                            new RfqQuoteService($rfqRepo),
                            new PriceComparisonService($rfqRepo, $comparisonRepo)
                        );
                    }
                    [$status, $payload] = $api->handle($method, $path, $_GET, $body);
                    if (($payload['error'] ?? null) === null) {
                        self::ok($payload['data'], $status);
                    } elseif ($method === 'GET') {
                        self::ok(['items' => [], 'count' => 0, 'next_cursor' => null, 'has_more' => false, 'summary' => [], 'source' => 'demo', 'notice' => '采购表尚未就绪，返回空数据']);
                    } else {
                        self::fail(
                            (string) ($payload['error']['code'] ?? 'PROCUREMENT_ERROR'),
                            (string) ($payload['error']['message'] ?? '采购服务异常'),
                            (int) $status
                        );
                    }
                } catch (Throwable $e) { AppLog::warning(__FILE__, $e);
                    if ($method === 'GET') {
                        self::ok(['items' => [], 'count' => 0, 'next_cursor' => null, 'has_more' => false, 'summary' => [], 'source' => 'demo', 'notice' => '采购表尚未就绪，返回空数据']);
                        return;
                    }
                    self::fail('PROCUREMENT_ERROR', '采购服务异常', 503);
                }
                return;
            }
            // ---- M05 合同 / 订单生命周期 ----
            if (str_starts_with($path, '/api/v1/contracts') || str_starts_with($path, '/api/v1/trade/orders')) {
                $isContract = str_starts_with($path, '/api/v1/contracts');
                $empty = static function () use ($isContract): array {
                    if ($isContract) {
                        $summary = [
                            'total' => 0,
                            'by_status' => array_fill_keys(ContractService::STATUSES, 0),
                            'by_sign_mode' => ['online' => 0, 'seal' => 0],
                            'amount_total' => 0.0,
                            'active_amount' => 0.0,
                        ];
                        return ['items' => [], 'count' => 0, 'next_cursor' => null, 'has_more' => false, 'summary' => $summary, 'kpis' => ContractService::kpis($summary), 'source' => 'demo', 'notice' => '合同表尚未就绪，返回空数据'];
                    }
                    $summary = [
                        'total' => 0,
                        'by_status' => array_fill_keys(TradeOrderLifecycleService::STATUSES, 0),
                        'amount_total' => 0.0,
                        'paid_amount' => 0.0,
                        'open_amount' => 0.0,
                    ];
                    return ['items' => [], 'count' => 0, 'next_cursor' => null, 'has_more' => false, 'summary' => $summary, 'kpis' => TradeOrderLifecycleService::kpis($summary), 'source' => 'demo', 'notice' => '订单表尚未就绪，返回空数据'];
                };
                try {
                    $pdo = Database::configured() ? Database::pdo() : null;
                    if ($isContract) {
                        $api = new ContractApi(new ContractService($pdo instanceof PDO ? new PdoContractRepository($pdo) : null));
                    } else {
                        $api = new OrderLifecycleApi(new TradeOrderLifecycleService($pdo instanceof PDO ? new PdoOrderLifecycleRepository($pdo) : null));
                    }
                    $body = $method === 'POST' ? self::body() : [];
                    [$status, $payload] = $api->handle($method, $path, $_GET, $body);
                    if (($payload['error'] ?? null) === null) {
                        self::ok($payload['data'], $status);
                    } elseif ($method === 'GET') {
                        self::ok($empty());
                    } else {
                        self::fail(
                            (string) ($payload['error']['code'] ?? 'TRADE_ERROR'),
                            (string) ($payload['error']['message'] ?? '合同/订单服务异常'),
                            (int) $status
                        );
                    }
                } catch (Throwable $e) { AppLog::warning(__FILE__, $e);
                    if ($method === 'GET') {
                        self::ok($empty());
                        return;
                    }
                    self::fail('TRADE_ERROR', '合同/订单服务异常', 503);
                }
                return;
            }
            // ---- M05 支付意图 / 结算分账 ----
            if (str_starts_with($path, '/api/v1/payments/intents') || str_starts_with($path, '/api/v1/settlements/plans')) {
                $isPayment = str_starts_with($path, '/api/v1/payments/intents');
                $empty = static function () use ($isPayment, $path): array {
                    if ($isPayment) {
                        $summary = [
                            'total' => 0,
                            'by_status' => array_fill_keys(PaymentIntentService::STATUSES, 0),
                            'by_channel' => array_fill_keys(PdoPaymentIntentRepository::CHANNELS, 0),
                            'amount_total' => 0.0,
                            'captured_amount' => 0.0,
                            'refunded_amount' => 0.0,
                            'open_amount' => 0.0,
                        ];
                        return ['items' => [], 'count' => 0, 'next_cursor' => null, 'has_more' => false, 'summary' => $summary, 'kpis' => PaymentIntentService::kpis($summary), 'source' => 'demo', 'notice' => '支付表尚未就绪，返回空数据'];
                    }
                    if (str_ends_with($path, '/events')) {
                        return ['plan_no' => '', 'items' => [], 'count' => 0, 'next_cursor' => null, 'has_more' => false, 'limit' => 20, 'source' => 'demo', 'notice' => '结算表尚未就绪，返回空事件'];
                    }
                    if (str_ends_with($path, '/reconciliation')) {
                        return [
                            'by_cycle' => ['T+1' => 0, 'T+7' => 0, 'T+30' => 0],
                            'by_status' => array_fill_keys(SettlementPlanService::STATUSES, 0),
                            'gross_total' => 0.0,
                            'net_total' => 0.0,
                            'released_total' => 0.0,
                            'source' => 'demo',
                            'notice' => '结算表尚未就绪，返回空对账',
                        ];
                    }
                    if (preg_match('#/api/v1/settlements/plans/STL-[A-Z0-9-]{6,36}$#', $path) === 1) {
                        return ['plan' => null, 'events' => [], 'event_count' => 0, 'next_cursor' => null, 'available_actions' => [], 'source' => 'demo', 'notice' => '结算表尚未就绪，返回空详情'];
                    }
                    $summary = [
                        'total' => 0,
                        'by_status' => array_fill_keys(SettlementPlanService::STATUSES, 0),
                        'by_cycle' => ['T+1' => 0, 'T+7' => 0, 'T+30' => 0],
                        'gross_total' => 0.0,
                        'net_total' => 0.0,
                        'released_total' => 0.0,
                    ];
                    return ['items' => [], 'count' => 0, 'next_cursor' => null, 'has_more' => false, 'summary' => $summary, 'kpis' => SettlementPlanService::kpis($summary), 'source' => 'demo', 'notice' => '结算表尚未就绪，返回空数据'];
                };
                try {
                    $pdo = Database::configured() ? Database::pdo() : null;
                    if ($isPayment) {
                        $api = new PaymentApi(new PaymentIntentService($pdo instanceof PDO ? new PdoPaymentIntentRepository($pdo) : null));
                    } else {
                        $api = new SettlementPlanApi(new SettlementPlanService($pdo instanceof PDO ? new PdoSettlementPlanRepository($pdo) : null));
                    }
                    $body = $method === 'POST' ? self::body() : [];
                    [$status, $payload] = $api->handle($method, $path, $_GET, $body);
                    if (($payload['error'] ?? null) === null) {
                        self::ok($payload['data'], $status);
                    } elseif ($method === 'GET') {
                        self::ok($empty());
                    } else {
                        self::fail(
                            (string) ($payload['error']['code'] ?? 'TRADE_ERROR'),
                            (string) ($payload['error']['message'] ?? '支付/结算服务异常'),
                            (int) $status
                        );
                    }
                } catch (Throwable $e) { AppLog::warning(__FILE__, $e);
                    if ($method === 'GET') {
                        self::ok($empty());
                        return;
                    }
                    self::fail('TRADE_ERROR', '支付/结算服务异常', 503);
                }
                return;
            }
            // ---- M05 售后工单 / 信用与账期 ----
            if (str_starts_with($path, '/api/v1/after-sales/') || str_starts_with($path, '/api/v1/credit/')) {
                $isAfterSales = str_starts_with($path, '/api/v1/after-sales/');
                $empty = static function () use ($isAfterSales, $path): array {
                    if ($isAfterSales) {
                        if (str_ends_with($path, '/events')) {
                            return ['case_no' => '', 'items' => [], 'count' => 0, 'next_cursor' => null, 'has_more' => false, 'limit' => 20, 'source' => 'demo', 'notice' => '售后表尚未就绪，返回空事件'];
                        }
                        if (preg_match('#/api/v1/after-sales/cases/AS-[A-Z0-9-]{6,36}$#', $path) === 1) {
                            return ['case' => null, 'events' => [], 'event_count' => 0, 'next_cursor' => null, 'available_actions' => [], 'notify_preview' => ['dry_run' => true, 'sent' => false, 'notice' => 'dry-run'], 'source' => 'demo', 'notice' => '售后表尚未就绪，返回空详情'];
                        }
                        $summary = [
                            'total' => 0,
                            'by_status' => array_fill_keys(AfterSalesCaseService::STATUSES, 0),
                            'by_type' => array_fill_keys(AfterSalesCaseService::TYPES, 0),
                            'amount_total' => 0.0,
                            'refunded_total' => 0.0,
                            'open_total' => 0.0,
                        ];
                        return ['items' => [], 'count' => 0, 'next_cursor' => null, 'has_more' => false, 'summary' => $summary, 'kpis' => AfterSalesCaseService::kpis($summary), 'source' => 'demo', 'notice' => '售后表尚未就绪，返回空数据'];
                    }
                    if (str_ends_with($path, '/aging')) {
                        return ['buckets' => [['key' => '0-30', 'label' => '0-30 天', 'accounts' => 0, 'used' => 0.0]], 'total_accounts' => 0, 'used_total' => 0.0, 'source' => 'demo', 'notice' => '信用表尚未就绪，返回空账龄'];
                    }
                    if (str_ends_with($path, '/events')) {
                        return ['account_no' => '', 'items' => [], 'count' => 0, 'next_cursor' => null, 'has_more' => false, 'limit' => 20, 'source' => 'demo', 'notice' => '信用表尚未就绪，返回空事件'];
                    }
                    if (preg_match('#/api/v1/credit/accounts/CR-[A-Z0-9-]{6,36}$#', $path) === 1) {
                        return ['account' => null, 'events' => [], 'event_count' => 0, 'next_cursor' => null, 'available_actions' => [], 'source' => 'demo', 'notice' => '信用表尚未就绪，返回空详情'];
                    }
                    $summary = [
                        'total' => 0,
                        'by_status' => array_fill_keys(CreditAccountService::STATUSES, 0),
                        'by_risk' => array_fill_keys(CreditAccountService::RISK_LEVELS, 0),
                        'limit_total' => 0.0,
                        'used_total' => 0.0,
                        'available_total' => 0.0,
                        'overdue_total' => 0.0,
                    ];
                    return ['items' => [], 'count' => 0, 'next_cursor' => null, 'has_more' => false, 'summary' => $summary, 'kpis' => CreditAccountService::kpis($summary), 'source' => 'demo', 'notice' => '信用表尚未就绪，返回空数据'];
                };
                try {
                    $pdo = Database::configured() ? Database::pdo() : null;
                    if ($isAfterSales) {
                        $api = new AfterSalesCaseApi(new AfterSalesCaseService($pdo instanceof PDO ? new PdoAfterSalesCaseRepository($pdo) : null));
                    } else {
                        $api = new CreditAccountApi(new CreditAccountService($pdo instanceof PDO ? new PdoCreditAccountRepository($pdo) : null));
                    }
                    $body = $method === 'POST' ? self::body() : [];
                    [$status, $payload] = $api->handle($method, $path, $_GET, $body);
                    if (($payload['error'] ?? null) === null) {
                        self::ok($payload['data'], $status);
                    } elseif ($method === 'GET') {
                        self::ok($empty());
                    } else {
                        self::fail(
                            (string) ($payload['error']['code'] ?? 'SERVICE_DESK_ERROR'),
                            (string) ($payload['error']['message'] ?? '售后/信用服务异常'),
                            (int) $status
                        );
                    }
                } catch (Throwable $e) { AppLog::warning(__FILE__, $e);
                    if ($method === 'GET') {
                        self::ok($empty());
                        return;
                    }
                    self::fail('SERVICE_DESK_ERROR', '售后/信用服务异常', 503);
                }
                return;
            }
            // ---- M05/M06 交易风控 ----
            if (str_starts_with($path, '/api/v1/risk/')) {
                $empty = static function () use ($path): array {
                    if (str_ends_with($path, '/events/summary')) {
                        $summary = [
                            'total' => 0,
                            'by_status' => array_fill_keys(TradeRiskService::STATUSES, 0),
                            'by_decision' => array_fill_keys(TradeRiskService::DECISIONS, 0),
                            'by_risk' => array_fill_keys(TradeRiskService::RISK_LEVELS, 0),
                            'amount_total' => 0.0,
                            'blocked_amount' => 0.0,
                            'review_amount' => 0.0,
                        ];
                        return ['summary' => $summary, 'kpis' => TradeRiskService::kpis($summary), 'source' => 'demo', 'notice' => '风控表尚未就绪，返回空汇总'];
                    }
                    if ($path === '/api/v1/risk/rules') {
                        return ['items' => TradeRiskService::defaultRules(), 'count' => count(TradeRiskService::defaultRules()), 'source' => 'default', 'notice' => '风控规则表尚未就绪，返回默认规则'];
                    }
                    if (preg_match('#/api/v1/risk/events/RK-[A-Z0-9-]{6,36}$#', $path) === 1) {
                        return ['event' => null, 'rule_hits' => [], 'available_actions' => [], 'notify_preview' => ['dry_run' => true, 'sent' => false, 'notice' => 'dry-run'], 'source' => 'demo', 'notice' => '风控表尚未就绪，返回空详情'];
                    }
                    if (str_ends_with($path, '/events')) {
                        $summary = [
                            'total' => 0,
                            'by_status' => array_fill_keys(TradeRiskService::STATUSES, 0),
                            'by_decision' => array_fill_keys(TradeRiskService::DECISIONS, 0),
                            'by_risk' => array_fill_keys(TradeRiskService::RISK_LEVELS, 0),
                            'amount_total' => 0.0,
                            'blocked_amount' => 0.0,
                            'review_amount' => 0.0,
                        ];
                        return ['items' => [], 'count' => 0, 'next_cursor' => null, 'has_more' => false, 'summary' => $summary, 'kpis' => TradeRiskService::kpis($summary), 'source' => 'demo', 'notice' => '风控表尚未就绪，返回空数据'];
                    }
                    return ['items' => [], 'count' => 0, 'next_cursor' => null, 'has_more' => false, 'source' => 'demo', 'notice' => '风控表尚未就绪，返回空数据'];
                };
                try {
                    $pdo = Database::configured() ? Database::pdo() : null;
                    $api = new TradeRiskApi(new TradeRiskService($pdo instanceof PDO ? new PdoTradeRiskRepository($pdo) : null));
                    $body = $method === 'POST' ? self::body() : [];
                    [$status, $payload] = $api->handle($method, $path, $_GET, $body);
                    if (($payload['error'] ?? null) === null) {
                        self::ok($payload['data'], $status);
                    } elseif ($method === 'GET') {
                        self::ok($empty());
                    } else {
                        self::fail(
                            (string) ($payload['error']['code'] ?? 'RISK_ERROR'),
                            (string) ($payload['error']['message'] ?? '风控服务异常'),
                            (int) $status
                        );
                    }
                } catch (Throwable $e) { AppLog::warning(__FILE__, $e);
                    if ($method === 'GET') {
                        self::ok($empty());
                        return;
                    }
                    self::fail('RISK_ERROR', '风控服务异常', 503);
                }
                return;
            }
            // ---- M06 多仓库存 ----
            if (str_starts_with($path, '/api/v1/inventory/')) {
                $empty = static function () use ($path): array {
                    if (str_ends_with($path, '/balances')) {
                        return ['items' => [], 'count' => 0, 'next_cursor' => null, 'has_more' => false, 'limit' => 20, 'cursor_applied' => false, 'summary' => ['warehouses' => 0, 'skus' => 0, 'on_hand_total' => 0.0, 'reserved_total' => 0.0, 'available_total' => 0.0, 'by_warehouse' => []], 'kpis' => [], 'source' => 'demo', 'notice' => '库存表尚未就绪，返回空数据'];
                    }
                    return ['summary' => ['warehouses' => 0, 'skus' => 0, 'on_hand_total' => 0.0, 'reserved_total' => 0.0, 'available_total' => 0.0, 'by_warehouse' => []], 'items' => [], 'kpis' => [], 'source' => 'demo', 'notice' => '库存表尚未就绪，返回空数据'];
                };
                try {
                    $pdo = Database::configured() ? Database::pdo() : null;
                    $api = new MultiWarehouseApi(new MultiWarehouseInventoryService($pdo instanceof PDO ? new PdoMultiWarehouseRepository($pdo) : null));
                    $body = $method === 'POST' ? self::body() : [];
                    [$status, $payload] = $api->handle($method, $path, $_GET, $body);
                    if (($payload['error'] ?? null) === null) {
                        self::ok($payload['data'], $status);
                    } elseif ($method === 'GET') {
                        self::ok($empty());
                    } else {
                        self::fail(
                            (string) ($payload['error']['code'] ?? 'INVENTORY_ERROR'),
                            (string) ($payload['error']['message'] ?? '库存服务异常'),
                            (int) $status
                        );
                    }
                } catch (Throwable $e) { AppLog::warning(__FILE__, $e);
                    if ($method === 'GET') {
                        self::ok($empty());
                        return;
                    }
                    self::fail('INVENTORY_ERROR', '库存服务异常', 503);
                }
                return;
            }
            if ($method === 'GET' && $path === '/api/v1/search/suggest') {
                $rawPrefix = trim((string) ($_GET['q'] ?? ''));
                if (mb_strlen($rawPrefix) > SearchSuggestionPageData::MAX_PREFIX_LENGTH) {
                    self::fail('INVALID_PREFIX', 'q 最长 ' . SearchSuggestionPageData::MAX_PREFIX_LENGTH . ' 个字符', 422);
                    return;
                }
                $limit = max(1, min(SearchSuggestionPageData::MAX_ITEMS, (int) ($_GET['limit'] ?? SearchSuggestionPageData::MAX_ITEMS)));
                $terms = [];
                $source = Database::configured() ? 'search_index' : 'demo_terms';
                if (Database::configured()) {
                    try {
                        $repo = new PdoSearchIndexRepository(Database::pdo());
                        foreach ($repo->suggest($rawPrefix, $limit) as $term) {
                            if ($term !== '') {
                                $terms[] = ['term' => (string) $term, 'hits' => 1, 'type' => 'index'];
                            }
                        }
                    } catch (Throwable $e) { AppLog::warning(__FILE__, $e);
                        $terms = [];
                    }
                }
                if ($terms === []) {
                    $terms = SearchSuggestionPageData::defaultTerms();
                    $source = Database::configured() ? 'fallback_terms' : 'demo_terms';
                }
                self::ok(SearchSuggestionPageData::apiPayload($terms, $rawPrefix, $limit, $source));
                return;
            }
            if ($path === '/api/v1/directory/enterprises' || preg_match('#^/api/v1/directory/enterprises/\d+$#', $path) === 1) {
                if (!Database::configured()) {
                    if ($method === 'GET' && $path === '/api/v1/directory/enterprises') {
                        self::ok(['items' => [], 'count' => 0, 'total' => 0, 'next_cursor' => null, 'has_more' => false, 'facets' => [], 'source' => 'demo']);
                        return;
                    }
                    self::fail('CONFIG_ERROR', '数据库未配置', 503);
                    return;
                }
                try {
                    $requestBody = $method === 'POST' ? self::body() : [];
                    $directoryApi = new EnterpriseDirectoryApi(new EnterpriseDirectoryService(new PdoEnterpriseDirectoryRepository(Database::pdo())));
                    [$status, $payload] = $directoryApi->handle($method, $path, $_GET, $requestBody);
                    if (($payload['error'] ?? null) === null) {
                        self::ok($payload['data'], $status);
                    } else {
                        self::fail((string) ($payload['error']['code'] ?? 'INTERNAL'), (string) ($payload['error']['message'] ?? '服务异常'), $status);
                    }
                } catch (Throwable $e) {
                    self::fail('DIRECTORY_ERROR', '企业名录服务异常', 503);
                }
                return;
            }
            if ($path === '/api/v1/directory/shops'
                || $path === '/api/v1/directory/products'
                || preg_match('#^/api/v1/directory/shops/[^/]+/products$#', $path) === 1
                || preg_match('#^/api/v1/directory/products/\d+$#', $path) === 1) {
                if (!Database::configured()) {
                    if ($method === 'GET' && ($path === '/api/v1/directory/shops' || $path === '/api/v1/directory/products')) {
                        self::ok(['items' => [], 'count' => 0, 'total' => 0, 'next_cursor' => null, 'has_more' => false, 'facets' => [], 'source' => 'demo']);
                        return;
                    }
                    self::fail('CONFIG_ERROR', '数据库未配置', 503);
                    return;
                }
                try {
                    $requestBody = $method === 'POST' ? self::body() : [];
                    $storeApi = new StoreProductDirectoryApi(new StoreProductDirectoryService(new PdoStoreProductDirectoryRepository(Database::pdo())));
                    [$status, $payload] = $storeApi->handle($method, $path, $_GET, $requestBody);
                    if (($payload['error'] ?? null) === null) {
                        self::ok($payload['data'], $status);
                    } elseif ($method === 'GET' && in_array($path, ['/api/v1/directory/shops', '/api/v1/directory/products'], true)) {
                        self::ok(['items' => [], 'count' => 0, 'total' => 0, 'next_cursor' => null, 'has_more' => false, 'facets' => [], 'source' => 'demo', 'notice' => '店铺商品表尚未就绪，返回空目录']);
                    } else {
                        self::fail((string) ($payload['error']['code'] ?? 'INTERNAL'), (string) ($payload['error']['message'] ?? '服务异常'), $status);
                    }
                } catch (Throwable $e) {
                    if ($method === 'GET' && in_array($path, ['/api/v1/directory/shops', '/api/v1/directory/products'], true)) {
                        self::ok(['items' => [], 'count' => 0, 'total' => 0, 'next_cursor' => null, 'has_more' => false, 'facets' => [], 'source' => 'demo', 'notice' => '店铺商品表尚未就绪，返回空目录']);
                        return;
                    }
                    self::fail('STORE_DIRECTORY_ERROR', '店铺商品服务异常', 503);
                }
                return;
            }
            if ($method === 'GET' && $path === '/api/v1/search') {
                $q = trim((string) ($_GET['q'] ?? ''));
                $type = (string) ($_GET['type'] ?? 'all');
                if (!in_array($type, ['all', 'listing', 'doc', 'legacy', 'enterprise'], true)) {
                    $type = 'all';
                }
                $options = [
                    'limit' => max(1, min(50, (int) ($_GET['limit'] ?? 20))),
                    'cursor' => (string) ($_GET['cursor'] ?? ''),
                    'type' => $type,
                    'category' => (string) ($_GET['category'] ?? ''),
                    'stock' => (string) ($_GET['stock'] ?? '') === 'in',
                    'grade' => (string) ($_GET['grade'] ?? ''),
                    'industry' => (string) ($_GET['industry'] ?? ''),
                    'region' => (string) ($_GET['region'] ?? ''),
                    'entity_type' => (string) ($_GET['entity_type'] ?? ''),
                ];
                if (Database::configured()) {
                    $repository = new PdoSearchRepository(Database::pdo());
                    $result = $repository->search($q, $options);
                    self::ok([
                        'query' => $result['query'],
                        'total' => $result['total'],
                        'items' => $result['items'],
                        'facets' => $result['facets'],
                        'next_cursor' => $result['next_cursor'],
                        'has_more' => $result['has_more'],
                        'took_ms' => $result['took_ms'],
                        'source' => 'db',
                    ]);
                    return;
                }
                // 演示模式：内存 BM25（无数据库时仍返回可排序结果）
                $engine = new SearchRankingEngine();
                $demoDocs = [];
                $demoProducts = DemoData::products();
                foreach ($demoProducts as $product) {
                    $demoDocs[] = [
                        'id' => (string) $product['id'],
                        'title' => (string) $product['title'],
                        'body' => (string) ($product['spec'] ?? ''),
                        'tags' => [(string) ($product['badge'] ?? '')],
                        'meta' => ['price' => (string) ($product['price'] ?? '')],
                    ];
                }
                $engine->indexDocs('demo', $demoDocs);
                $ranked = $engine->search('demo', $q, [], (int) $options['limit']);
                $items = [];
                foreach ($ranked as $row) {
                    $items[] = [
                        'id' => 'demo:' . $row['id'],
                        'source' => 'demo',
                        'type' => 'material',
                        'title' => (string) $row['title'],
                        'url' => '/p/p' . $row['id'],
                        'snippet' => (string) $row['snippet'],
                        'score' => (float) $row['score'],
                        'meta' => (array) $row['meta'],
                    ];
                }
                self::ok([
                    'query' => ['raw' => $q, 'tokens' => $engine->tokenize($q)],
                    'total' => count($items),
                    'items' => $items,
                    'facets' => ['source' => ['demo' => count($items)]],
                    'next_cursor' => null,
                    'has_more' => false,
                    'took_ms' => 0.0,
                    'source' => 'demo',
                ]);
                return;
            }
            if ($method === 'GET' && preg_match('#^/api/v1/categories/([^/]+)/parts$#', $path, $m)) {
                $key = rawurldecode($m[1]);
                $meta = MaterialCategory::find($key);
                if ($meta === null) {
                    self::fail('NOT_FOUND', '品类不存在', 404);
                    return;
                }
                $q = (string) ($_GET['q'] ?? '');
                $sub = (string) ($_GET['sub'] ?? '');
                $page = max(1, (int) ($_GET['page'] ?? 1));
                $rows = [];
                $total = 0;
                if (Database::configured()) {
                    $repo = new PdoLegacyPartRepository(Database::pdo());
                    $total = $repo->count($key, $sub, $q);
                    $rows = $repo->search($key, $sub, $q, 50, ($page - 1) * 50);
                }
                self::ok(['category' => ['key' => $key, 'name' => $meta['name']], 'total' => $total, 'page' => $page, 'items' => $rows]);
                return;
            }
            if ($method === 'GET' && $path === '/api/v1/categories') {
                $categories = [];
                foreach (MaterialCategory::all() as $key => $c) {
                    $categories[] = [
                        'key' => $key,
                        'name' => $c['name'],
                        'en' => $c['en'],
                        'lcsc' => $c['lcsc'],
                        'legacy_type' => $c['legacy_type'],
                        'sample_count' => (int) $c['count'],
                        'subcategories' => $c['subs'],
                        'parameters' => $c['params'],
                        'url' => '/category/' . $key,
                    ];
                }
                self::ok(['total' => count($categories), 'categories' => $categories]);
                return;
            }
            if ($method === 'GET' && $path === '/api/v1/materials') {
                self::ok(DemoData::products());
                return;
            }
            if ($method === 'GET' && preg_match('#^/api/v1/materials/([^/]+)$#', $path, $m)) {
                $id = rawurldecode($m[1]);
                $product = DemoData::product($id);
                if ($product === null) {
                    self::fail('NOT_FOUND', '物料不存在', 404);
                    return;
                }
                self::ok($id === 'p1' ? DemoData::detail() : $product);
                return;
            }
            if ($method === 'GET' && preg_match('#^/api/v1/orders/([^/]+)$#', $path, $m)) {
                $order = DemoData::order(rawurldecode($m[1]));
                if ($order === null) {
                    self::fail('NOT_FOUND', '订单不存在', 404);
                    return;
                }
                self::ok($order);
                return;
            }
            if ($method === 'GET' && $path === '/api/v1/state') {
                self::ok(StateMachine::all());
                return;
            }
            if ($method === 'POST' && $path === '/api/v1/checkout') {
                if (!Database::configured()) { self::fail('CONFIG_ERROR', '数据库未配置', 503); return; }
                $body = self::body();
                $items = $body['lines'] ?? null;
                if (!is_array($items) || $items === []) { self::fail('VALIDATION_ERROR', 'lines 必须是非空数组', 422); return; }
                try {
                    $result = (new TradeOrderLifecycleService(Database::pdo()))->placeOrder(
                        (int) ($body['buyer_org_id'] ?? 0),
                        isset($body['buyer_user_id']) ? (int) $body['buyer_user_id'] : null,
                        (int) ($body['seller_org_id'] ?? 0),
                        (int) ($body['warehouse_id'] ?? 0),
                        $items,
                        (string) ($body['channel'] ?? ''),
                        (string) ($body['idempotency_key'] ?? '')
                    );
                    self::ok($result);
                } catch (InvalidArgumentException $e) {
                    self::fail('VALIDATION_ERROR', $e->getMessage(), 422);
                } catch (RuntimeException $e) {
                    self::fail('ORDER_REJECTED', $e->getMessage(), 409);
                }
                return;
            }
            if ($method === 'POST' && $path === '/api/v1/payments/callback') {
                if (!Database::configured()) { self::fail('CONFIG_ERROR', '数据库未配置', 503); return; }
                $body = self::body();
                $signature = (string) ($_SERVER['HTTP_X_PAY_SIGNATURE'] ?? ($body['signature'] ?? ''));
                try {
                    $result = PaymentWebhookService::fromEnvironment(Database::pdo())->handle($body, $signature);
                    self::ok($result);
                } catch (InvalidArgumentException $e) {
                    self::fail('VALIDATION_ERROR', $e->getMessage(), 422);
                } catch (RuntimeException $e) {
                    self::fail('CALLBACK_REJECTED', $e->getMessage(), 401);
                }
                return;
            }
            if ($method === 'POST' && $path === '/api/v1/orders') {
                $body = self::body();
                $lines = $body['lines'] ?? null;
                if (!is_array($lines) || $lines === []) {
                    self::fail('VALIDATION_ERROR', 'lines 必须是非空数组', 422);
                    return;
                }
                try {
                    $order = (new OrderService())->create($lines, is_array($body['options'] ?? null) ? $body['options'] : []);
                    (new OrderStore())->put($order);
                } catch (InvalidArgumentException $e) {
                    self::fail('VALIDATION_ERROR', $e->getMessage(), 422);
                    return;
                }
                self::ok($order);
                return;
            }
            if ($method === 'POST' && $path === '/api/v1/settlements/preview') {
                $body = self::body();
                $order = $body['order'] ?? null;
                if (!is_array($order) || !isset($order['pricing']['goods'])) {
                    self::fail('VALIDATION_ERROR', 'order.pricing.goods 必填', 422);
                    return;
                }
                $settlement = (new SettlementService())->fromOrder($order, is_array($body['options'] ?? null) ? $body['options'] : []);
                self::ok($settlement);
                return;
            }
            if ($method === 'POST' && $path === '/api/v1/bom/upload') {
                if (!isset($_FILES['file']) || !is_array($_FILES['file'])) {
                    self::fail('VALIDATION_ERROR', '缺少 file 上传字段', 422);
                    return;
                }
                $service = new BomUploadService(new LocalStorage());
                $result = $service->handle($_FILES['file']);
                if (!$result['ok']) {
                    self::fail((string) ($result['code'] ?? 'UPLOAD_FAILED'), (string) ($result['message'] ?? '上传失败'), 422, ['errors' => $result['errors'] ?? []]);
                    return;
                }
                self::ok($result);
                return;
            }
            if ($method === 'POST' && $path === '/api/v1/bom/parse') {
                $body = self::body();
                $csv = $body['csv'] ?? null;
                if (!is_string($csv) || trim($csv) === '') {
                    self::fail('VALIDATION_ERROR', 'csv 必须是非空字符串', 422);
                    return;
                }
                $result = BomCsvParser::parse($csv);
                if ($result['errors'] !== []) {
                    self::fail('BOM_PARSE_FAILED', 'BOM 解析有错误', 422, ['errors' => $result['errors']]);
                    return;
                }
                self::ok($result);
                return;
            }
            if ($method === 'POST' && $path === '/api/v1/bom/match') {
                $body = self::body();
                $lines = $body['lines'] ?? null;
                if (!is_array($lines) || $lines === []) {
                    self::fail('VALIDATION_ERROR', 'lines 必须是非空数组', 422);
                    return;
                }
                self::ok(BomMatcher::match($lines));
                return;
            }
            if ($method === 'POST' && $path === '/api/v1/quotes') {
                $body = self::body();
                $lines = $body['lines'] ?? null;
                if (!is_array($lines) || $lines === []) {
                    self::fail('VALIDATION_ERROR', 'lines 必须是非空数组', 422);
                    return;
                }
                $options = is_array($body['options'] ?? null) ? $body['options'] : [];
                self::ok(Pricing::quote($lines, $options));
                return;
            }
            self::fail('NOT_FOUND', '接口不存在', 404);
        } catch (ApiException $e) {
            self::fail($e->status === 413 ? 'PAYLOAD_TOO_LARGE' : 'VALIDATION_ERROR', $e->getMessage(), $e->status);
        } catch (Throwable $e) {
            self::fail('INTERNAL', APP_DEBUG ? $e->getMessage() : '服务异常', 500);
        }
    }

    /** @return array<string, mixed> */
    private static function body(): array
    {
        if (self::$testBody !== null) {
            return self::$testBody;
        }
        $max = 1_048_576;
        $declared = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
        if ($declared > $max) {
            throw new ApiException(413, '请求体超过 1MB');
        }
        $raw = (string) file_get_contents('php://input', false, null, 0, $max + 1);
        if (strlen($raw) > $max) {
            throw new ApiException(413, '请求体超过 1MB');
        }
        if ($raw === '') {
            return $_POST;
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            throw new ApiException(422, '请求体必须是 JSON 对象');
        }
        return $data;
    }

    private static function ok(mixed $data, int $status = 200): void
    {
        Cui::json([
            'data' => $data,
            'meta' => ['request_id' => APP_REQUEST_ID, 'version' => APP_VERSION, 'release' => APP_RELEASE_ID],
            'error' => null,
        ], $status);
    }

    private static function fail(string $code, string $message, int $status, array $details = []): void
    {
        Cui::json([
            'data' => null,
            'meta' => ['request_id' => APP_REQUEST_ID, 'version' => APP_VERSION, 'release' => APP_RELEASE_ID],
            'error' => ['code' => $code, 'message' => $message, 'details' => $details],
        ], $status);
    }
}
