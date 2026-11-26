<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Wave 6：通知队列 / 告警通知消费 / 导入演练 / 合并执行计划 验收（内存 SQLite）。
 */
$pass = 0;
$fail = 0;
function w6n_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}

echo 'Wave6 通知/导入演练 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sc_notification_outbox (id INTEGER PRIMARY KEY AUTOINCREMENT, channel TEXT, template TEXT, recipient TEXT, subject TEXT, body TEXT, payload_json TEXT, dedupe_key TEXT UNIQUE, status TEXT DEFAULT "pending", attempts INTEGER DEFAULT 0, last_error TEXT, next_attempt_at TEXT, sent_at TEXT, created_at TEXT, updated_at TEXT)');
$queue = new NotificationQueue($pdo);

// -------------------------------------------------- 通知队列
$e1 = $queue->enqueue('party_invitation', 'email', 'buyer@x.com', ['inviter' => '张三', 'enterprise' => '深圳智能终端', 'role' => 'buyer', 'link' => 'https://x/i/1', 'ttl' => 72], [], 'inv:1');
w6n_check('入队成功', $e1['ok'] === true && $e1['deduped'] === false && $e1['id'] > 0);
$e2 = $queue->enqueue('party_invitation', 'email', 'buyer@x.com', ['inviter' => '张三', 'enterprise' => '深圳智能终端', 'role' => 'buyer', 'link' => 'https://x/i/1', 'ttl' => 72], [], 'inv:1');
w6n_check('同业务键幂等', $e2['deduped'] === true && $e2['id'] === $e1['id']);
$e3 = $queue->enqueue('party_invitation', 'sms', 'buyer@x.com', ['inviter' => '张三'], [], 'inv:1');
w6n_check('缺变量不入队', $e3['ok'] === false && str_contains($e3['reason'], 'template_missing_vars'));
$pending = $queue->pending(10);
w6n_check('待发批次含正文', count($pending) === 1 && str_contains((string) $pending[0]['body'], '深圳智能终端'));
w6n_check('标记已发送', $queue->markSent($e1['id']) === true && $queue->stats()['sent'] === 1);
$e4 = $queue->enqueue('kyc_rejected', 'inapp', 'user:9', ['enterprise' => 'E1', 'reason' => '执照模糊'], [], 'kyc:9');
$f1 = $queue->markFailed($e4['id'], 'gateway timeout');
w6n_check('失败重试待定', $f1['status'] === 'pending' && $f1['attempts'] === 1 && $f1['retry_in'] > 0);
$f2 = $queue->markFailed($e4['id'], 'timeout');
$f3 = $queue->markFailed($e4['id'], 'timeout');
w6n_check('三次失败转 failed', $f3['status'] === 'failed' && $queue->stats()['failed'] === 1);
$e5 = $queue->enqueue('scale_alert', 'inapp', 'ops', ['level' => 'WARN', 'message' => 'x', 'at' => 't'], [], 'alert:x');
w6n_check('告警模板可入队', $e5['ok'] === true);
w6n_check('skip 不删除', $queue->skip($e5['id'], '测试') === true && $queue->stats()['skipped'] === 1);
w6n_check('通知规则 4 条', count(NotificationQueue::rules()) === 4);

// -------------------------------------------------- 告警通知消费
$notifier = new AlertNotifier($queue);
$stats = $notifier->consume([
    ['level' => 'critical', 'code' => 'disk_critical', 'message' => '磁盘 90%', 'at' => '2026-11-26T10:00:00+08:00'],
    ['level' => 'warn', 'code' => 'shard_rows_warn', 'message' => '分片 600 万行'],
    ['level' => 'info', 'code' => 'x', 'message' => '忽略'],
]);
w6n_check('critical 双渠道 + warn 单渠道', $stats['queued'] === 3);
$stats2 = $notifier->consume([
    ['level' => 'critical', 'code' => 'disk_critical', 'message' => '磁盘 90%', 'at' => '2026-11-26T10:00:00+08:00'],
]);
w6n_check('重复告警幂等', $stats2['queued'] === 0 && $stats2['deduped'] === 2);
w6n_check('info 级别跳过', $stats['skipped'] === 1);

// -------------------------------------------------- 导入演练
$plan = MaterialImportRehearsal::plan(10_000_000, 5_000, 2_000.0);
w6n_check('演练计划 2000 批', $plan['batches'] === 2000 && $plan['est_minutes'] > 0 && $plan['sample_rows'] >= 50);
$sample = MaterialImportRehearsal::sampleRows(100);
w6n_check('样本确定性', count($sample) === 100 && $sample[0]['part_number'] === 'SYN-00001' && $sample[0]['package'] === '0603');
$dupCount = count($sample) - count(array_unique(array_column($sample, 'part_number')));
w6n_check('样本含重复组', $dupCount === 80);
$run = MaterialImportRehearsal::runSample($sample);
w6n_check('演练报告指标', $run['checked'] === 100 && $run['dedup_pairs'] > 0 && $run['error_rate'] >= 0);
$badCount = false;
try { MaterialImportRehearsal::sampleRows(20_000); } catch (InvalidArgumentException) { $badCount = true; }
w6n_check('样本上限保护', $badCount);

// -------------------------------------------------- 合并执行计划
$merge = MaterialMergePlan::build([
    ['material_id' => 2, 'matched_material_id' => 1, 'status' => 'merged'],
    ['material_id' => 3, 'matched_material_id' => 2, 'status' => 'merged'],
    ['material_id' => 5, 'matched_material_id' => 4, 'status' => 'merged'],
    ['material_id' => 7, 'matched_material_id' => 6, 'status' => 'open'],
    ['material_id' => 9, 'matched_material_id' => 8, 'status' => 'dismissed'],
]);
w6n_check('合并分组并查集', count($merge['groups']) === 2 && $merge['merge_count'] === 3);
w6n_check('保留组内最小 ID', $merge['groups'][0]['keep'] === 1 && $merge['groups'][1]['keep'] === 4);
w6n_check('合并步骤 5 步', count($merge['groups'][0]['steps']) === 5);
w6n_check('仅 merged 进入计划', $merge['requires_human'] === true);
w6n_check('空计划不要求人工', MaterialMergePlan::build([])['requires_human'] === false);
w6n_check('合并规则 4 条', count(MaterialMergePlan::rules()) === 4);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
