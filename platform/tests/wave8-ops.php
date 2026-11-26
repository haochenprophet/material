<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Wave 8：通知网关/演练、导入限流断点演练、搜索质量门禁、卖家读模型同步、库存预警策略、
 * 巡检趋势、报表归档、SLO 发布门禁 验收（无库、无真实外发）。
 */
$pass = 0;
$fail = 0;
function w8_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}

echo 'Wave8 守门与自动化 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// -------------------------------------------------- 邮件网关 + 演练
$gw = new MailGateway();
$ok = $gw->send(['channel' => 'email', 'recipient' => 'a@example.test', 'body' => 'hi', 'subject' => 's']);
w8_check('dry-run 网关发送', $ok['ok'] === true && str_starts_with((string) $ok['message_id'], 'dry-run-'));
w8_check('缺收件人失败', $gw->send(['channel' => 'email', 'recipient' => '', 'body' => 'x'])['ok'] === false);
w8_check('未知渠道失败', $gw->send(['channel' => 'fax', 'recipient' => 'x', 'body' => 'y'])['ok'] === false);
$boom = new MailGateway(static function (): array { throw new RuntimeException('smtp down'); });
w8_check('transport 异常安全返回', $boom->send(['channel' => 'email', 'recipient' => 'a@b.test', 'body' => 'x'])['ok'] === false);
w8_check('网关规则 4 条', count(MailGateway::rules()) === 4);

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sc_notification_outbox (id INTEGER PRIMARY KEY AUTOINCREMENT, channel TEXT, template TEXT, recipient TEXT, subject TEXT, body TEXT, payload_json TEXT, dedupe_key TEXT UNIQUE, status TEXT DEFAULT "pending", attempts INTEGER DEFAULT 0, last_error TEXT, next_attempt_at TEXT, sent_at TEXT, created_at TEXT, updated_at TEXT)');
$queue = new NotificationQueue($pdo);
$worker = new NotificationWorker($queue, (new MailGateway())->send(...));
$drill = new NotificationDrill($queue, $worker);
$drill1 = $drill->run(NotificationDrill::samples('w8-1'));
w8_check('演练入队 4 条并发送', $drill1['queued'] === 4 && $drill1['worker']['sent'] === 4);
$drill2 = $drill->run(NotificationDrill::samples('w8-1'));
w8_check('演练幂等不重复', $drill2['queued'] === 0 && $drill2['deduped'] === 4 && $drill2['worker']['processed'] === 0);
w8_check('演练规则 4 条', count(NotificationDrill::rules()) === 4);

// -------------------------------------------------- 导入限流断点演练
$limitDrill = ImportLimitDrill::run(1_000, 100);
w8_check('限流演练 10 批 1000 行', $limitDrill['batches'] === 10 && $limitDrill['rows'] === 1_000 && $limitDrill['guard_ok'] === true);
$badDrill = false;
try { ImportLimitDrill::run(0, 100); } catch (InvalidArgumentException) { $badDrill = true; }
w8_check('演练参数保护', $badDrill);
w8_check('限流演练规则 4 条', count(ImportLimitDrill::rules()) === 4);

// -------------------------------------------------- 搜索质量门禁
$goodQ = ['queries' => 100, 'zero_result_rate' => 5.0, 'click_rate' => 20.0, 'grade' => 'A'];
$badQ = ['queries' => 100, 'zero_result_rate' => 25.0, 'click_rate' => 3.0, 'grade' => 'C'];
w8_check('质量门禁放行', SearchQualityGate::decide($goodQ)['decision'] === 'pass');
$blocked = SearchQualityGate::decide($badQ);
w8_check('质量门禁阻断', $blocked['decision'] === 'block' && count($blocked['reasons']) >= 2);
w8_check('样本过小阻断', SearchQualityGate::decide(['queries' => 3, 'zero_result_rate' => 0, 'click_rate' => 50])['decision'] === 'block');

// -------------------------------------------------- 卖家读模型同步
$store = [];
$consumer = new SellerOrderSyncConsumer(static function (array $row) use (&$store): bool {
    $store[$row['seller_id'] . ':' . $row['order_no']] = $row;
    return true;
});
$sync = $consumer->consume([
    ['seller_id' => 9, 'order_no' => 'SO-1', 'status' => 'completed', 'total' => 100],
    ['seller_id' => 9, 'order_no' => 'SO-1', 'status' => 'completed', 'total' => 100],
    ['seller_id' => 9, 'order_no' => '', 'status' => 'x', 'total' => 0],
    ['seller_id' => 9, 'order_no' => 'SO-2', 'status' => 'pending', 'total' => 50],
]);
w8_check('同步幂等去重', $sync['received'] === 4 && $sync['upserted'] === 2 && $sync['duplicates'] === 1 && $sync['skipped'] === 1);
w8_check('读模型行写入', count($store) === 2 && $store['9:SO-1']['total'] === 100.0);
w8_check('同步规则 4 条', count(SellerOrderSyncConsumer::rules()) === 4);

// -------------------------------------------------- 库存预警策略
$policy = new InventoryAlertPolicy(['capacitor' => ['safety_stock' => 50, 'reorder_point' => 100]]);
w8_check('默认阈值', $policy->thresholds()['reorder_point'] === 20.0 && $policy->thresholds('capacitor')['safety_stock'] === 50.0);
$applied = $policy->apply([['material_id' => 1, 'warehouse_id' => 1, 'on_hand' => 80, 'reserved' => 0]], 'capacitor');
w8_check('策略补齐阈值', $applied[0]['safety_stock'] === 50.0 && $applied[0]['reorder_point'] === 100.0);
$alertPlan = InventoryAlertBatch::plan($applied);
w8_check('按覆盖阈值判 warn', $alertPlan['stats']['warn'] === 1);
w8_check('推送路由', InventoryAlertPolicy::pushRouting('critical')['channels'] === ['inapp', 'email'] && InventoryAlertPolicy::pushRouting('ok')['channels'] === []);
$badPolicy = false;
try { new InventoryAlertPolicy(['x' => ['safety_stock' => 10, 'reorder_point' => 5]]); } catch (InvalidArgumentException) { $badPolicy = true; }
w8_check('非法覆盖拒绝', $badPolicy);

// -------------------------------------------------- 巡检趋势 + 报表归档 + SLO 门禁
$trend = QueryAuditTrend::compare(['ok' => 5, 'warn' => 2, 'critical' => 0], ['ok' => 4, 'warn' => 8, 'critical' => 1, 'by_code' => ['rows_critical' => 1]]);
w8_check('趋势判恶化并阻断', $trend['direction'] === 'worse' && $trend['decision'] === 'block' && $trend['delta']['critical'] === 1);
$improved = QueryAuditTrend::compare(['ok' => 2, 'warn' => 8, 'critical' => 2], ['ok' => 8, 'warn' => 2, 'critical' => 0]);
w8_check('趋势判改善放行', $improved['direction'] === 'improved' && $improved['decision'] === 'pass');

$tmp = sys_get_temp_dir() . '/dsh-arch-' . getmypid();
$archive = new CapacityReportArchive($tmp);
$report = CapacityReportBuilder::build(['total' => 10000, 'done' => 178, 'blocked' => 0, 'progress_pct' => 1.78]);
$a1 = $archive->archive($report);
a1_check: {
    w8_check('归档写入当月文件', is_file($a1['path']) && is_file($a1['index']));
}
w8_check('归档索引含月份', count($archive->months()) === 1 && $archive->months()[0] === date('Y-m'));
$a2 = $archive->archive($report);
w8_check('同月重复归档覆盖', $a2['overwritten'] === true && count($archive->months()) === 1);
foreach (glob($tmp . '/archive/*') ?: [] as $f) { @unlink($f); }
@rmdir($tmp . '/archive');
@rmdir($tmp);

$gate = SloReleaseGate::decide([
    'slo_services' => ['api' => ['status' => 'healthy'], 'search' => ['status' => 'exhausted']],
    'search_quality' => $goodQ,
    'audit_trend' => $improved,
    'alerts' => [['level' => 'critical', 'message' => '磁盘']],
]);
w8_check('SLO 门禁阻断汇总', $gate['allowed'] === false && count($gate['reasons']) >= 2 && $gate['checks']['capacity_alerts'] === 'critical:1');
$gateOk = SloReleaseGate::decide(['slo_services' => ['api' => ['status' => 'healthy']], 'search_quality' => $goodQ, 'audit_trend' => $improved, 'alerts' => []]);
w8_check('SLO 门禁放行', $gateOk['allowed'] === true && $gateOk['reasons'] === []);
w8_check('SLO 门禁规则 4 条', count(SloReleaseGate::rules()) === 4 && count(QueryAuditTrend::rules()) === 4 && count(CapacityReportArchive::rules()) === 4);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
