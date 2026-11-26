<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Wave 4：bulk 发送器 / 搜索埋点 / RFQ 读模型 / 预占批量释放 / 慢查询规则 / 恢复演练 验收。
 */
$pass = 0;
$fail = 0;
function w4b_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}

echo 'Wave4 搜索/交易/运维 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// -------------------------------------------------- bulk 发送器
$sender = new SearchBulkSender();
$ops = [['type' => 'material', 'id' => 1, 'op' => 'upsert', 'index' => SearchDocBuilder::INDEX_MATERIAL, 'payload' => ['id' => 1]]];
$blocked = $sender->sendOps($ops);
w4b_check('默认禁止外连', $blocked['ok'] === false && str_contains((string) $blocked['error'], '未配置'));
$okSender = new SearchBulkSender(static fn (string $m, string $p, string $b, array $h): array => ['status' => 200, 'body' => '{"errors":false}']);
$okRes = $okSender->sendOps($ops);
w4b_check('注入 transport 成功', $okRes['ok'] === true && $okRes['status'] === 200 && $okRes['lines'] === 2);
$errSender = new SearchBulkSender(static fn (string $m, string $p, string $b, array $h): array => ['status' => 200, 'body' => '{"errors":true}']);
w4b_check('bulk errors=true 视为失败', $errSender->sendOps($ops)['ok'] === false);
$hit = [];
$headerSender = new SearchBulkSender(static function (string $m, string $p, string $b, array $h) use (&$hit): array {
    $hit = ['method' => $m, 'path' => $p, 'headers' => $h];
    return ['status' => 201, 'body' => '{"errors":false}'];
});
$headerSender->sendOps($ops);
w4b_check('请求方法/路径/头', $hit['method'] === 'POST' && $hit['path'] === '/_bulk' && in_array('Content-Type: application/x-ndjson', $hit['headers'], true));
w4b_check('空批次直接成功', $sender->send(['body' => '', 'lines' => 0, 'bytes' => 0, 'actions' => []])['ok'] === true);
$badEndpoint = false;
try { new SearchBulkSender(null, 'ftp://x'); } catch (InvalidArgumentException) { $badEndpoint = true; }
w4b_check('非法地址拒绝', $badEndpoint);
w4b_check('发送器规则 4 条', count(SearchBulkSender::rules()) === 4);

// -------------------------------------------------- 搜索埋点
$ev = SearchEventLogger::build(['event' => 'search_query', 'query' => '电阻 0603 张三@x.com 13800001111', 'surface' => 'search']);
w4b_check('事件构造与 PII 剔除', $ev['ok'] === true && str_contains((string) $ev['event']['query'], '[email]') && str_contains((string) $ev['event']['query'], '[phone]'));
w4b_check('用户哈希截断', strlen((string) $ev['event']['user_hash']) === 16);
w4b_check('未知事件拒绝', SearchEventLogger::build(['event' => 'x'])['ok'] === false);
w4b_check('采样率 0 全部丢弃', SearchEventLogger::build(['event' => 'search_query', 'query' => 'abc'], 0.0)['reason'] === 'sampled_out');
w4b_check('事件采样率分级', SearchEventLogger::sampleRateFor('zero_result') === 1.0 && SearchEventLogger::sampleRateFor('search_query') === 0.2);
w4b_check('埋点 sanitize 长数字', SearchEventLogger::sanitize('9144030012345678') === '[id]');

// -------------------------------------------------- RFQ 读模型 + 预占批量释放
$readModel = RfqQuoteReadModel::build(
    [['rfq_id' => 1, 'buyer_id' => 10, 'title' => '连接器'], ['rfq_id' => 2, 'buyer_id' => 11, 'title' => '电阻']],
    [
        ['rfq_id' => 1, 'quote_id' => 100, 'supplier_id' => 21, 'price' => 3.5, 'qty' => 100, 'updated_at' => '2026-11-26 10:00:00'],
        ['rfq_id' => 1, 'quote_id' => 101, 'supplier_id' => 22, 'price' => 3.2, 'qty' => 200, 'updated_at' => '2026-11-26 11:00:00'],
        ['rfq_id' => 2, 'quote_id' => 102, 'supplier_id' => 21, 'price' => 0.1, 'qty' => 50, 'updated_at' => '2026-11-26 09:00:00'],
    ]
);
w4b_check('读模型聚合', count($readModel) === 2 && $readModel[0]['quote_count'] === 2 && abs($readModel[0]['best_price'] - 3.2) < 0.001);
w4b_check('供应商去重', $readModel[0]['suppliers'] === [21, 22] && $readModel[0]['total_qty'] === 300.0);
w4b_check('比价排序', RfqQuoteReadModel::ranked($readModel)[0]['rfq_id'] === 2);
w4b_check('读模型规则 4 条', count(RfqQuoteReadModel::rules()) === 4);

$now = 1_700_000_000;
$plan = ReservationBatchPlanner::plan([
    ['id' => 1, 'expires_at' => date('Y-m-d H:i:s', $now - 60), 'qty' => 10],
    ['id' => 2, 'expires_at' => date('Y-m-d H:i:s', $now + 600), 'qty' => 20],
    ['id' => 3, 'expires_at' => date('Y-m-d H:i:s', $now - 60), 'qty' => 5],
    ['id' => 4, 'expires_at' => date('Y-m-d H:i:s', $now - 60), 'qty' => 1, 'status' => 'released'],
], $now, 2);
w4b_check('过期释放计划', $plan['release'] === [1, 3] && $plan['keep'] === [2]);
w4b_check('回收数量与批次数', $plan['reclaim_qty'] === 15.0 && $plan['batches'] === 1);
w4b_check('批次切分', count(ReservationBatchPlanner::chunk([1, 2, 3, 4, 5], 2)) === 3);
w4b_check('预占计划规则 4 条', count(ReservationBatchPlanner::rules()) === 4);

// -------------------------------------------------- 慢查询规则 + 恢复演练
$fullScan = QueryPlanRules::classify(['table' => 'material', 'type' => 'ALL', 'key' => null, 'rows' => 500, 'extra' => 'Using where; Using filesort']);
w4b_check('全表扫描+filesort 告警', $fullScan['level'] === 'warn' && in_array('full_scan', $fullScan['codes'], true) && in_array('filesort', $fullScan['codes'], true));
$critical = QueryPlanRules::classify(['table' => 'listing', 'type' => 'range', 'key' => 'idx', 'rows' => 2_000_000, 'extra' => 'Using where']);
w4b_check('百万行 critical', $critical['level'] === 'critical' && in_array('rows_critical', $critical['codes'], true));
$audit = QueryPlanRules::audit([
    ['table' => 'material', 'type' => 'ref', 'key' => 'idx', 'rows' => 10, 'extra' => ''],
    ['table' => 'listing', 'type' => 'ALL', 'key' => null, 'rows' => 500_000, 'extra' => 'Using temporary'],
], 5);
w4b_check('巡检汇总', $audit['checked'] === 2 && $audit['warn'] === 1 && $audit['ok'] === 1 && count($audit['top']) === 1);
w4b_check('慢查询阈值', QueryPlanRules::thresholds()['rows_critical'] === 1_000_000);

$drill = RestoreDrillPlan::plan([
    'backup_path' => 'storage/backups/mats_platform_next2_20261126.sql',
    'backup_ts' => date('Y-m-d H:i:s'),
    'target_db' => 'mats_platform_drill_20261126',
    'checksum_ok' => true,
]);
w4b_check('恢复演练计划通过', $drill['verdict']['ok'] === true && count($drill['steps']) === 6);
$bad = RestoreDrillPlan::plan([
    'backup_path' => '',
    'backup_ts' => date('Y-m-d H:i:s', time() - 3600),
    'target_db' => 'mats_platform_next2',
    'checksum_ok' => false,
]);
w4b_check('非法演练被拒', $bad['verdict']['ok'] === false && count($bad['verdict']['reasons']) >= 4);
w4b_check('备份年龄计算', RestoreDrillPlan::ageMinutes(date('Y-m-d H:i:s', time() - 600)) >= 10);
w4b_check('演练规则 4 条', count(RestoreDrillPlan::rules()) === 4);

// -------------------------------------------------- /workbench KPI 渲染
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/workbench?roles=buyer,seller&role=seller';
$_SERVER['HTTP_HOST'] = '127.0.0.1';
$_GET = ['roles' => 'buyer,seller', 'role' => 'seller'];
ob_start();
try {
    CuiRouter::dispatch();
    $html = (string) ob_get_clean();
    $ok = true;
} catch (Throwable) {
    ob_end_clean();
    $html = '';
    $ok = false;
}
w4b_check('工作台 KPI 渲染', $ok && str_contains($html, '企业规模') && str_contains($html, '实名认证') && str_contains($html, '未绑定企业'));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
