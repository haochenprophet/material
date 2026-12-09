<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Batch #18 · M05 F03 比价与选择（仓储 3 条）
 *
 * 覆盖：比价快照仓储（comparison_key 幂等 upsert、命中/未命中、游标分页、非法参数、汇总）、
 *      比价/授标服务链路（引擎计算 + 快照留痕 + 报价状态回写）、API 契约、DDL 与文档。
 */
ob_start();
putenv('DB_USER=');
putenv('DB_DSN=');
putenv('API_REQUIRE_TOKEN=0');

$pass = 0;
$fail = 0;
function pc_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo '  PASS  ' . $label . PHP_EOL;
    } else {
        $fail++;
        echo '  FAIL  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL;
    }
}
function pc_throws(callable $fn): bool
{
    try {
        $fn();
        return false;
    } catch (InvalidArgumentException) {
        return true;
    } catch (Throwable) {
        return false;
    }
}
function pc_no_sql_leak(string $text): bool
{
    foreach (['SQLSTATE', 'SELECT ', 'INSERT INTO', 'PDOException', 'sc_price_comparison'] as $needle) {
        if (stripos($text, $needle) !== false) {
            return false;
        }
    }
    return true;
}

echo 'Batch18 比价与选择 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// ---------------------------------------------------------------- 建表
putenv('DB_DSN=sqlite::memory:');
putenv('DB_USER=batch18');
$pdo = Database::pdo();
$pdo->exec('CREATE TABLE sc_rfq (id INTEGER PRIMARY KEY AUTOINCREMENT, rfq_no TEXT NOT NULL UNIQUE, requirement_no TEXT NOT NULL DEFAULT \'\', buyer_id INTEGER NOT NULL DEFAULT 0, title TEXT NOT NULL, currency TEXT NOT NULL DEFAULT \'CNY\', status TEXT NOT NULL DEFAULT \'draft\', deadline TEXT, invited_count INTEGER NOT NULL DEFAULT 0, quote_count INTEGER NOT NULL DEFAULT 0, dedupe_key TEXT UNIQUE, note TEXT NOT NULL DEFAULT \'\', created_at TEXT NOT NULL, updated_at TEXT NOT NULL, closed_at TEXT, awarded_at TEXT)');
$pdo->exec('CREATE TABLE sc_rfq_line (id INTEGER PRIMARY KEY AUTOINCREMENT, rfq_no TEXT NOT NULL, line_no INTEGER NOT NULL, material_part TEXT NOT NULL, material_name TEXT NOT NULL DEFAULT \'\', quantity REAL NOT NULL DEFAULT 0, unit TEXT NOT NULL DEFAULT \'pcs\', target_price REAL NOT NULL DEFAULT 0, need_date TEXT, note TEXT NOT NULL DEFAULT \'\', created_at TEXT NOT NULL, UNIQUE(rfq_no,line_no))');
$pdo->exec("ALTER TABLE sc_rfq_line ADD COLUMN brand TEXT NOT NULL DEFAULT ''");
$pdo->exec("ALTER TABLE sc_rfq_line ADD COLUMN package_type TEXT NOT NULL DEFAULT ''");
$pdo->exec("ALTER TABLE sc_rfq_line ADD COLUMN params_text TEXT NOT NULL DEFAULT ''");
$pdo->exec('CREATE TABLE sc_rfq_quote (id INTEGER PRIMARY KEY AUTOINCREMENT, quote_no TEXT NOT NULL UNIQUE, rfq_no TEXT NOT NULL, supplier_id INTEGER NOT NULL DEFAULT 0, supplier_code TEXT NOT NULL, supplier_name TEXT NOT NULL DEFAULT \'\', currency TEXT NOT NULL DEFAULT \'CNY\', status TEXT NOT NULL DEFAULT \'submitted\', tax_rate REAL NOT NULL DEFAULT 0, payment_days INTEGER NOT NULL DEFAULT 0, lead_days_max INTEGER NOT NULL DEFAULT 0, subtotal REAL NOT NULL DEFAULT 0, total_amount REAL NOT NULL DEFAULT 0, valid_until TEXT, lines_json TEXT NOT NULL, reasons_json TEXT NOT NULL, valid INTEGER NOT NULL DEFAULT 1, dedupe_key TEXT UNIQUE, submitted_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
$pdo->exec('CREATE TABLE sc_price_comparison (id INTEGER PRIMARY KEY AUTOINCREMENT, comparison_key TEXT NOT NULL UNIQUE, rfq_no TEXT NOT NULL, award_mode TEXT NOT NULL DEFAULT \'auto\', status TEXT NOT NULL DEFAULT \'computed\', eligible_count INTEGER NOT NULL DEFAULT 0, quote_count INTEGER NOT NULL DEFAULT 0, best_supplier_code TEXT NOT NULL DEFAULT \'\', lowest_total REAL NOT NULL DEFAULT 0, awarded_total REAL NOT NULL DEFAULT 0, savings_amount REAL NOT NULL DEFAULT 0, ranking_json TEXT NOT NULL, award_json TEXT NOT NULL, reasons_json TEXT NOT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');

$repo = new PdoPriceComparisonRepository($pdo);
$rfqRepo = new PdoRfqQuoteRepository($pdo);
$rfqService = new RfqQuoteService($rfqRepo);
$service = new PriceComparisonService($rfqRepo, $repo);

// ---------------------------------------------------------------- 仓储：幂等 upsert
$keyA = 'CMP-RFQ-20261126-0001-abcdef123456';
$payload = [
    'comparison_key' => $keyA,
    'rfq_no' => 'RFQ-20261126-0001',
    'award_mode' => 'auto',
    'status' => 'computed',
    'eligible_count' => 2,
    'quote_count' => 3,
    'best_supplier_code' => 'S2',
    'lowest_total' => 965.0,
    'awarded_total' => 0.0,
    'savings_amount' => 120.5,
    'ranking' => [
        ['supplier_code' => 'S2', 'rank' => 1, 'composite_score' => 96.73],
        ['supplier_code' => 'S1', 'rank' => 2, 'composite_score' => 79.0],
    ],
    'award' => [],
    'reasons' => [['code' => 'RFQ_EARLY_CLOSE', 'severity' => 'info', 'message' => '提前截止']],
];
$first = $repo->upsert($payload);
pc_check('首次 upsert 新建快照', $first['created'] === true && $first['comparison_key'] === $keyA && $first['id'] > 0);
$second = $repo->upsert(array_replace($payload, ['eligible_count' => 3, 'best_supplier_code' => 'S1', 'status' => 'awarded']));
pc_check('同 key 再次 upsert 幂等覆盖', $second['created'] === false && $second['id'] === $first['id']);
pc_check('覆盖后内容更新', $repo->find($keyA)['eligible_count'] === 3 && $repo->find($keyA)['status'] === 'awarded');
pc_check('快照行数不重复', $repo->countComparisons() === 1);

// 命中 / 未命中 / 非法参数
pc_check('命中快照含解析后的 ranking', count($repo->find($keyA)['ranking']) === 2 && $repo->find($keyA)['ranking'][0]['supplier_code'] === 'S2');
pc_check('未命中返回 null', $repo->find('CMP-RFQ-21111111-ZZZZZZ-000000000000') === null);
pc_check('非法 key 拒绝', pc_throws(static fn () => $repo->find('bad key!')));
pc_check('空 key 拒绝', pc_throws(static fn () => $repo->upsert(['rfq_no' => 'RFQ-20261126-0001'])));
pc_check('非法 RFQ 编号拒绝', pc_throws(static fn () => $repo->upsert(['comparison_key' => 'CMP-KEY-000001', 'rfq_no' => 'nope'])));
pc_check('非法授标模式拒绝', pc_throws(static fn () => $repo->upsert(['comparison_key' => 'CMP-KEY-000001', 'rfq_no' => 'RFQ-20261126-0001', 'award_mode' => 'weird'])));
pc_check('非法状态拒绝', pc_throws(static fn () => $repo->upsert(['comparison_key' => 'CMP-KEY-000001', 'rfq_no' => 'RFQ-20261126-0001', 'status' => 'weird'])));
pc_check('负数金额拒绝', pc_throws(static fn () => $repo->upsert(['comparison_key' => 'CMP-KEY-000001', 'rfq_no' => 'RFQ-20261126-0001', 'lowest_total' => -1])));
pc_check('非数组 ranking 拒绝', pc_throws(static fn () => $repo->upsert(['comparison_key' => 'CMP-KEY-000001', 'rfq_no' => 'RFQ-20261126-0001', 'ranking' => 'x'])));

// latestForRfq
pc_check('按 RFQ 取最近快照', $repo->latestForRfq('RFQ-20261126-0001')['comparison_key'] === $keyA);
pc_check('无快照 RFQ 返回 null', $repo->latestForRfq('RFQ-20261126-0002') === null);
pc_check('latestForRfq 非法编号拒绝', pc_throws(static fn () => $repo->latestForRfq('nope')));

// 游标分页 + 过滤 + 汇总
$keyB = 'CMP-RFQ-20261126-0002-123456abcdef';
$repo->upsert(array_replace($payload, ['comparison_key' => $keyB, 'rfq_no' => 'RFQ-20261126-0002', 'award_mode' => 'split', 'status' => 'awarded', 'savings_amount' => 40.0]));
$keyC = 'CMP-RFQ-20261126-0003-abcdefabcdef';
$repo->upsert(array_replace($payload, ['comparison_key' => $keyC, 'rfq_no' => 'RFQ-20261126-0003', 'award_mode' => 'single', 'status' => 'no_award', 'awarded_total' => 0.0]));
pc_check('快照计数 3', $repo->countComparisons() === 3);
$page1 = $repo->listComparisons([], null, 2);
pc_check('快照游标分页首页', count($page1['items']) === 2 && $page1['next_cursor'] !== null && $page1['cursor_applied'] === false);
$page2 = $repo->listComparisons([], $page1['next_cursor'], 2);
pc_check('快照第二页不重叠', count($page2['items']) === 1 && array_intersect(array_column($page1['items'], 'id'), array_column($page2['items'], 'id')) === []);
pc_check('快照非法游标拒绝', pc_throws(static fn () => $repo->listComparisons([], 'bad', 5)));
pc_check('按 RFQ 过滤', count($repo->listComparisons(['rfq_no' => 'RFQ-20261126-0002'], null, 10)['items']) === 1);
pc_check('按模式过滤', count($repo->listComparisons(['award_mode' => 'split'], null, 10)['items']) === 1);
pc_check('按状态过滤', count($repo->listComparisons(['status' => 'no_award'], null, 10)['items']) === 1);
pc_check('非法模式过滤拒绝', pc_throws(static fn () => $repo->listComparisons(['award_mode' => 'weird'])));
pc_check('非法 limit 截断', $repo->listComparisons([], null, 0)['limit'] === 1 && $repo->listComparisons([], null, 999)['limit'] === 100);
$summary = $repo->summary();
pc_check('汇总统计', $summary['total'] === 3 && $summary['awarded'] === 2 && $summary['no_award'] === 1);
pc_check('汇总按模式分布', $summary['by_mode']['auto'] === 1 && $summary['by_mode']['split'] === 1 && $summary['by_mode']['single'] === 1);
pc_check('汇总节省金额', abs($summary['savings_total'] - 281.0) < 0.01);
pc_check('仓储健康检查', $repo->healthCheck() === true);
pc_check('保留策略不自动删除', $repo->retentionPolicy()['auto_delete'] === false);

// ---------------------------------------------------------------- 服务链路：RFQ + 3 份报价
$rfqService->createRfq([
    'rfq_no' => 'RFQ-20261126-1001',
    'requirement_no' => 'PR-20261126-1001',
    'title' => '比价测试询价',
    'currency' => 'CNY',
    'deadline' => date('Y-m-d', time() + 86400 * 5),
    'supplier_codes' => ['S1', 'S2', 'S3'],
    'lines' => [
        ['line_no' => 1, 'material_part' => 'PART-A', 'quantity' => 100, 'unit' => '个', 'target_price' => 20.0],
        ['line_no' => 2, 'material_part' => 'PART-B', 'quantity' => 200, 'unit' => '个', 'target_price' => 5.0],
    ],
]);
$makeQuote = static function (string $quoteNo, string $supplier, float $priceA, float $priceB, int $leadA, int $leadB, float $tax = 0.13) use ($rfqService): array {
    return $rfqService->submitQuote([
        'rfq_no' => 'RFQ-20261126-1001',
        'quote_no' => $quoteNo,
        'supplier_code' => $supplier,
        'supplier_name' => '供应商' . $supplier,
        'tax_rate' => $tax,
        'payment_days' => 30,
        'lines' => [
            ['line_no' => 1, 'unit_price' => $priceA, 'lead_days' => $leadA, 'moq' => 10],
            ['line_no' => 2, 'unit_price' => $priceB, 'lead_days' => $leadB, 'moq' => 20],
        ],
    ]);
};
$makeQuote('Q-S1-1001', 'S1', 17.0, 6.5, 5, 30);
$makeQuote('Q-S2-1001', 'S2', 22.0, 4.5, 25, 5);
$makeQuote('Q-S3-1001', 'S3', 18.0, 5.0, 10, 10);

$comparison = $service->compare('RFQ-20261126-1001');
pc_check('比价计算有效报价数', $comparison['summary']['eligible_count'] === 3 && $comparison['summary']['quote_count'] === 3);
pc_check('比价排名有序', count($comparison['ranking']) === 3 && $comparison['ranking'][0]['rank'] === 1);
pc_check('比价快照首次创建', $comparison['snapshot']['created'] === true && $comparison['snapshot']['persisted'] === true);
pc_check('比价快照 best/lowest', $comparison['snapshot']['row']['best_supplier_code'] !== '' && $comparison['summary']['lowest_total'] > 0);
$key = $comparison['comparison_key'];
pc_check('comparison_key 指纹稳定', $key === PriceComparisonService::comparisonKey('RFQ-20261126-1001', []) || str_starts_with($key, 'CMP-RFQ-20261126-1001-'));
$comparison2 = $service->compare('RFQ-20261126-1001');
pc_check('重复比价幂等覆盖同一快照', $comparison2['comparison_key'] === $key && $comparison2['snapshot']['created'] === false && $comparison2['snapshot']['id'] === $comparison['snapshot']['id']);
pc_check('快照行数不因重算增长', $repo->countComparisons() === 4);

$award = $service->award('RFQ-20261126-1001', ['award_mode' => 'single']);
pc_check('单授权标完成', $award['awarded'] === true && $award['mode'] === 'single');
pc_check('授标回写报价 accepted/rejected', $award['quote_updates'] !== [] && in_array('accepted', array_column($award['quote_updates'], 'status'), true));
pc_check('授标回写 RFQ awarded', $rfqRepo->findRfq('RFQ-20261126-1001')['status'] === 'awarded');
pc_check('授标快照状态 awarded', $repo->latestForRfq('RFQ-20261126-1001')['status'] === 'awarded');
pc_check('未中标清单有原因码', count((array) $award['not_awarded']) >= 1 && isset($award['not_awarded'][0]['reason_code']));
$splitAward = $service->award('RFQ-20261126-1001', ['award_mode' => 'split']);
pc_check('拆单授标仍成功（幂等可重算）', $splitAward['awarded'] === true && in_array($splitAward['mode'], ['split', 'single'], true));
pc_check('非法授标模式 422', $service->safeAward('RFQ-20261126-1001', ['award_mode' => 'byzantine'])['error']['code'] === 'invalid_request');
pc_check('未知 RFQ 404', $service->safeCompare('RFQ-21111111-ZZZZ')['error']['code'] === 'procurement_not_found');
pc_check('非法 RFQ 编号 422', $service->safeCompare('bad')['error']['code'] === 'invalid_request');
pc_check('非法 as_of 422', $service->safeCompare('RFQ-20261126-1001', ['as_of' => '2026-13-01'])['error']['code'] === 'invalid_request');
$noQuotes = $rfqService->createRfq([
    'rfq_no' => 'RFQ-20261126-1002',
    'title' => '无报价询价',
    'deadline' => date('Y-m-d', time() + 86400 * 5),
    'lines' => [['line_no' => 1, 'material_part' => 'PART-C', 'quantity' => 10, 'target_price' => 9.0]],
]);
pc_check('无报价 RFQ 比价 409', $service->safeCompare('RFQ-20261126-1002')['error']['code'] === 'procurement_conflict');
$latest = $service->latest('RFQ-20261126-1001');
pc_check('latest 命中快照', $latest['found'] === true && $latest['snapshot']['rfq_no'] === 'RFQ-20261126-1001');
pc_check('latest 未命中结构完整', $service->latest('RFQ-20261126-9999')['found'] === false);
$serviceList = $service->list([], null, 2);
pc_check('服务快照列表分页', $serviceList['count'] === 2 && $serviceList['has_more'] === true && $serviceList['kpis'] !== []);
pc_check('服务快照非法过滤 422', $service->safeList(['status' => 'weird'])['error']['code'] === 'invalid_request');
pc_check('服务汇总 KPI 四项', count($service->summary()['kpis']) === 4);
pc_check('无仓储服务可用', (new PriceComparisonService())->safeList()['ok'] === true && (new PriceComparisonService())->safeLatest('RFQ-20261126-0001')['data']['found'] === false);
pc_check('错误码表 4 项', count(PriceComparisonService::errorCodes()) === 4);
pc_check('规则 5 条', count(PriceComparisonService::rules()) === 5);

// 仓储故障 → 结构化 503（空库模拟，不删表）
$brokenRepo = new PdoPriceComparisonRepository(new PDO('sqlite::memory:'));
$brokenService = new PriceComparisonService(new PdoRfqQuoteRepository(new PDO('sqlite::memory:')), $brokenRepo);
$broken = $brokenService->safeList();
pc_check('仓储故障 503 且无 SQL 泄漏', $broken['ok'] === false && $broken['error']['code'] === 'procurement_unavailable' && pc_no_sql_leak($broken['error']['message']));

// ---------------------------------------------------------------- API 契约（比价/授标路径）
$cmpApi = new RfqQuoteApi($rfqService, $service);
[$status, $payload] = $cmpApi->handle('GET', '/api/v1/procurement/rfqs/RFQ-20261126-1001/comparison');
pc_check('API 比价 GET 200', $status === 200 && ($payload['error'] ?? null) === null && $payload['data']['summary']['eligible_count'] >= 1 && count($payload['data']['ranking']) >= 1);
[$status, $payload] = $cmpApi->handle('POST', '/api/v1/procurement/rfqs/RFQ-20261126-1001/comparison', [], ['award_mode' => 'auto']);
pc_check('API 比价 POST 幂等覆盖', $status === 200 && $payload['data']['snapshot']['created'] === false);
[$status, $payload] = $cmpApi->handle('GET', '/api/v1/procurement/rfqs/RFQ-20261126-1001/comparison/latest');
pc_check('API latest 命中', $status === 200 && $payload['data']['found'] === true);
[$status, $payload] = $cmpApi->handle('GET', '/api/v1/procurement/comparisons', ['limit' => 2]);
pc_check('API 快照列表分页', $status === 200 && count($payload['data']['items']) === 2 && $payload['data']['has_more'] === true);
[$status, $payload] = $cmpApi->handle('GET', '/api/v1/procurement/comparisons/summary');
pc_check('API 快照汇总', $status === 200 && $payload['data']['summary']['total'] >= 4);
[$status, $payload] = $cmpApi->handle('GET', '/api/v1/procurement/comparisons', ['status' => 'weird']);
pc_check('API 非法过滤 422', $status === 422 && $payload['error']['code'] === 'invalid_request');
[$status, $payload] = $cmpApi->handle('GET', '/api/v1/procurement/rfqs/RFQ-20261126-1002/comparison');
pc_check('API 无报价 409', $status === 409 && $payload['error']['code'] === 'procurement_conflict');

// ---------------------------------------------------------------- 文档 / DDL
$openapi = json_decode((string) file_get_contents(PLATFORM_PATH . '/api/openapi.json'), true);
pc_check('OpenAPI 声明比价接口', is_array($openapi) && isset(
    $openapi['paths']['/api/v1/procurement/rfqs/{rfq_no}/comparison']['get'],
    $openapi['paths']['/api/v1/procurement/rfqs/{rfq_no}/comparison/latest']['get'],
    $openapi['paths']['/api/v1/procurement/comparisons']['get'],
    $openapi['paths']['/api/v1/procurement/comparisons/summary']['get']
));
$doc = PLATFORM_PATH . '/docs/PRICE-COMPARISON.md';
pc_check('比价文档存在且含幂等说明', is_file($doc) && str_contains((string) file_get_contents($doc), 'comparison_key') && str_contains((string) file_get_contents($doc), '游标'));
$ddl = (string) file_get_contents(PLATFORM_PATH . '/database/074_price_comparison.sql');
$ddlBody = preg_replace('/^\s*--.*$/m', '', $ddl) ?? $ddl;
pc_check('DDL 仅新增且无删除/CASCADE', preg_match('/^\s*(DROP|TRUNCATE|DELETE)\b/im', $ddlBody) !== 1 && stripos($ddlBody, 'ON DELETE CASCADE') === false);
pc_check('DDL 幂等键与游标索引', str_contains($ddl, 'UNIQUE KEY uk_sc_price_comparison_key') && str_contains($ddl, 'idx_sc_price_comparison_cursor'));
pc_check('DDL 快照字段完整', str_contains($ddl, 'ranking_json') && str_contains($ddl, 'award_json') && str_contains($ddl, 'savings_amount'));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
$buffered = (string) ob_get_clean();
echo $buffered;
exit($fail === 0 ? 0 : 1);
