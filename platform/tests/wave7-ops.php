<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Wave 7：通知 worker / 邀请看板 / 导入限流与断点 / 搜索质量 / 卖家读模型 / 库存预警 / 巡检报告 / 容量报表。
 */
$pass = 0;
$fail = 0;
function w7_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}

echo 'Wave7 运营自动化 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// -------------------------------------------------- 通知 worker
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sc_notification_outbox (id INTEGER PRIMARY KEY AUTOINCREMENT, channel TEXT, template TEXT, recipient TEXT, subject TEXT, body TEXT, payload_json TEXT, dedupe_key TEXT UNIQUE, status TEXT DEFAULT "pending", attempts INTEGER DEFAULT 0, last_error TEXT, next_attempt_at TEXT, sent_at TEXT, created_at TEXT, updated_at TEXT)');
$queue = new NotificationQueue($pdo);
$queue->enqueue('party_invitation', 'email', 'a@x.com', ['inviter' => 'A', 'enterprise' => 'E', 'role' => 'buyer', 'link' => 'https://x/i', 'ttl' => 72], [], 'k1');
$queue->enqueue('kyc_verified', 'inapp', 'u:1', ['enterprise' => 'E1'], [], 'k2');
$sent = [];
$worker = new NotificationWorker($queue, static function (array $row) use (&$sent): array {
    $sent[] = (string) $row['id'];
    return ['ok' => true];
});
$run = $worker->run(10, 5);
w7_check('worker 全部发送成功', $run['processed'] === 2 && $run['sent'] === 2 && $queue->stats()['sent'] === 2);
$queue->enqueue('kyc_verified', 'inapp', 'u:2', ['enterprise' => 'E2'], [], 'k3');
$badWorker = new NotificationWorker($queue, static fn (array $row): array => ['ok' => false, 'error' => 'gateway down']);
$run2 = $badWorker->run(10, 5);
w7_check('网关失败记 failed/pending', $run2['failed'] === 1 && $queue->stats()['pending'] + $queue->stats()['failed'] === 1);
$queue->enqueue('kyc_verified', 'inapp', 'u:3', ['enterprise' => 'E3'], [], 'k4');
$dryWorker = new NotificationWorker($queue);
$run3 = $dryWorker->run(10, 1);
w7_check('默认网关安全失败', $run3['processed'] === 1 && $run3['sent'] === 0 && $run3['failed'] === 1);
w7_check('worker 规则 4 条', count(NotificationWorker::rules()) === 4);

// -------------------------------------------------- 邀请看板
$now = 1_700_000_000;
$board = InvitationStatusBoard::build([
    ['invite_role' => 'buyer', 'status' => 'pending', 'expires_at' => date('Y-m-d H:i:s', $now + 3600)],
    ['invite_role' => 'seller', 'status' => 'pending', 'expires_at' => date('Y-m-d H:i:s', $now - 60)],
    ['invite_role' => 'buyer', 'status' => 'accepted', 'expires_at' => date('Y-m-d H:i:s', $now + 99999)],
    ['invite_role' => 'admin', 'status' => 'revoked', 'expires_at' => date('Y-m-d H:i:s', $now + 99999)],
], $now);
w7_check('邀请状态统计', $board['stats']['pending'] === 2 && $board['stats']['accepted'] === 1 && $board['stats']['revoked'] === 1);
w7_check('24h 内到期清单', count($board['expiring_soon']) === 1 && $board['expiring_soon'][0]['invite_role'] === 'buyer');
w7_check('已过期未处理计数', $board['expired_pending'] === 1);
w7_check('按角色分组', $board['by_role']['buyer'] === 2);

// -------------------------------------------------- 限流 + 断点
$calls = 0;
$fetcher = new RateLimitedFetcher(static function (int $offset, int $limit) use (&$calls): array {
    $calls++;
    return [['id' => $offset + 1]];
}, 10_000.0, 10_000.0);
$rows = $fetcher(0, 100);
w7_check('限流取数返回数据', $calls === 1 && count($rows) === 1);
w7_check('令牌桶扣减', $fetcher->tokens() < 10_000.0);
w7_check('限流规则 4 条', count(RateLimitedFetcher::rules()) === 4);
$guard = new ImportResumeGuard(['offset' => 500, 'processed' => 500, 'total' => 1000, 'last_batch_no' => 'BATCH-01']);
w7_check('断点校验通过', $guard->validate()['ok'] === true && $guard->decide()['resume'] === true);
$badGuard = new ImportResumeGuard(['offset' => 900, 'processed' => 500, 'total' => 1000]);
w7_check('偏移越界拒绝续跑', $badGuard->validate()['ok'] === false && $badGuard->decide()['resume'] === false);
w7_check('批次号递增', ImportResumeGuard::nextBatchNo('BATCH-20261126-09') === 'BATCH-20261126-10');
$badBatch = false;
try { ImportResumeGuard::nextBatchNo('bad'); } catch (InvalidArgumentException) { $badBatch = true; }
w7_check('非法批次号拒绝', $badBatch);

// -------------------------------------------------- 搜索质量
$quality = SearchQualityEvaluator::evaluate([
    ['event' => 'search_query', 'query' => '电阻'],
    ['event' => 'search_query', 'query' => '电阻'],
    ['event' => 'search_query', 'query' => '电容'],
    ['event' => 'zero_result', 'query' => '不存在'],
    ['event' => 'result_click', 'position' => 2],
    ['event' => 'result_click', 'position' => 4],
]);
w7_check('质量指标', $quality['queries'] === 3 && $quality['zero_result_rate'] === 33.33 && $quality['click_rate'] === 66.67);
w7_check('平均点击位次', $quality['avg_position'] === 3.0);
w7_check('质量等级 C（零结果高）', $quality['grade'] === 'C');
w7_check('质量规则 4 条', count(SearchQualityEvaluator::rules()) === 4);

// -------------------------------------------------- 卖家读模型
$seller = SellerOrderReadModel::build([
    ['seller_id' => 9, 'buyer_name' => '张三', 'order_no' => 'SO-1', 'status' => 'completed', 'total' => 100.5],
    ['seller_id' => 9, 'buyer_name' => '李四', 'order_no' => 'SO-2', 'status' => 'pending', 'total' => 50],
    ['seller_id' => 8, 'buyer_name' => '王五', 'order_no' => 'SO-3', 'status' => 'pending', 'total' => 1],
], 9);
w7_check('卖家订单过滤', $seller['stats']['orders'] === 2 && abs($seller['stats']['gmv'] - 150.5) < 0.01);
w7_check('买家名称脱敏', $seller['items'][0]['buyer'] === '**' && $seller['items'][1]['buyer'] === '**');
w7_check('状态计数', $seller['stats']['completed'] === 1 && $seller['stats']['pending'] === 1);

// -------------------------------------------------- 库存预警
$alert = InventoryAlertBatch::plan([
    ['material_id' => 1, 'warehouse_id' => 1, 'on_hand' => 5, 'reserved' => 0, 'safety_stock' => 10, 'reorder_point' => 20],
    ['material_id' => 2, 'warehouse_id' => 1, 'on_hand' => 15, 'reserved' => 0, 'safety_stock' => 10, 'reorder_point' => 20],
    ['material_id' => 3, 'warehouse_id' => 1, 'on_hand' => 100, 'reserved' => 0, 'safety_stock' => 10, 'reorder_point' => 20],
]);
w7_check('库存预警分级', $alert['stats']['critical'] === 1 && $alert['stats']['warn'] === 1 && $alert['stats']['ok'] === 1);
w7_check('补货建议', count($alert['items']) === 2 && $alert['items'][0]['suggest_qty'] > 0);

// -------------------------------------------------- 巡检报告 + 容量报表
$tmp = sys_get_temp_dir() . '/dsh-qr-' . getmypid();
$qr = QueryAuditReport::write([
    ['table' => 'material', 'type' => 'ALL', 'key' => null, 'rows' => 500, 'extra' => 'Using filesort'],
], $tmp);
w7_check('巡检报告落盘', is_file($qr['json_path']) && is_file((string) $qr['md_path']) && $qr['audit']['warn'] === 1);
foreach (glob($tmp . '/*') ?: [] as $f) { @unlink($f); }
@rmdir($tmp);
$report = CapacityReportBuilder::build(['total' => 10000, 'done' => 160, 'blocked' => 0, 'progress_pct' => 1.6]);
w7_check('容量报表结构', $report['health'] === 'healthy' && count($report['capacity']) === 8);
$md = CapacityReportBuilder::toMarkdown($report);
w7_check('容量报表 Markdown', str_contains($md, '规模容量与 SLO 报表') && str_contains($md, '分片规划'));
w7_check('报表规则 4 条', count(CapacityReportBuilder::rules()) === 4);

// -------------------------------------------------- 脚本入口（只读/安全）
$out = [];
$code = 0;
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(PLATFORM_PATH . '/bin/inventory-alert-batch.php') . ' --json 2>&1', $out, $code);
$inv = json_decode(implode("\n", $out), true);
w7_check('库存预警任务无库跳过', $code === 0 && is_array($inv) && (($inv['skipped'] ?? false) === true || (($inv['skipped'] ?? true) === false && isset($inv['stats']))));
$out2 = [];
$code2 = 0;
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(PLATFORM_PATH . '/bin/query-audit-report.php') . ' --json 2>&1', $out2, $code2);
$qr2 = json_decode(implode("\n", $out2), true);
w7_check('巡检任务可运行', $code2 === 0 && is_array($qr2) && isset($qr2['audit']));
$out3 = [];
$code3 = 0;
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(PLATFORM_PATH . '/bin/scale-capacity-report.php') . ' --json 2>&1', $out3, $code3);
$cap = json_decode(implode("\n", $out3), true);
w7_check('容量报表任务可运行', $code3 === 0 && is_array($cap) && is_file(PLATFORM_PATH . '/docs/SCALE-CAPACITY-REPORT.md'));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
