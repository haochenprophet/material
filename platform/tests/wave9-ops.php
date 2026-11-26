<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Wave 9：通知回执/重投、导入实跑守护、搜索页提供者、库存预警推送、发布门禁 验收（无库、无外发）。
 */
$pass = 0;
$fail = 0;
function w9_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}

echo 'Wave9 回执/守护/门禁 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// -------------------------------------------------- 回执 + 重投
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sc_notification_outbox (id INTEGER PRIMARY KEY AUTOINCREMENT, channel TEXT, template TEXT, recipient TEXT, subject TEXT, body TEXT, payload_json TEXT, dedupe_key TEXT UNIQUE, status TEXT DEFAULT "pending", attempts INTEGER DEFAULT 0, last_error TEXT, next_attempt_at TEXT, sent_at TEXT, created_at TEXT, updated_at TEXT)');
$queue = new NotificationQueue($pdo);
$queue->enqueue('kyc_verified', 'inapp', 'u:1', ['enterprise' => 'E1'], [], 'r1');
$queue->enqueue('kyc_verified', 'inapp', 'u:2', ['enterprise' => 'E2'], [], 'r2');
$queue->enqueue('kyc_verified', 'inapp', 'u:3', ['enterprise' => 'E3'], [], 'r3');
$receipt = new NotificationReceipt($queue);
$res = $receipt->apply([['id' => 1, 'ok' => true], ['id' => 2, 'ok' => false, 'error' => 'bounce'], ['id' => 999, 'ok' => true]]);
w9_check('回执发送/失败/忽略', $res['sent'] === 1 && $res['failed'] === 1 && $res['ignored'] === 1);
w9_check('回执写回状态', $queue->stats()['sent'] === 1 && $queue->stats()['pending'] === 2);
$queue->markFailed(2, 'again');
$queue->markFailed(2, 'again2');
w9_check('失败重投归零 attempts', $receipt->requeueFailed(10) === 1 && $queue->stats()['pending'] === 2);
w9_check('回执规则 4 条', count(NotificationReceipt::rules()) === 4);

// -------------------------------------------------- 导入实跑守护
$pdo2 = new PDO('sqlite::memory:');
$pdo2->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo2->exec('CREATE TABLE sc_material_import_batch (id INTEGER PRIMARY KEY AUTOINCREMENT, batch_no TEXT UNIQUE, source TEXT, total_rows INTEGER DEFAULT 0, ok_rows INTEGER DEFAULT 0, failed_rows INTEGER DEFAULT 0, status TEXT DEFAULT "pending", report_path TEXT, started_at TEXT, finished_at TEXT, created_at TEXT)');
$repo = new PdoMaterialScaleRepository($pdo2);
$session = new MaterialImportSession($repo, 'BATCH-W9-0001', 'legacy', 500, 100);
$limiter = new RateLimitedFetcher(static fn (int $o, int $l): array => array_fill(0, $l, ['id' => $o + 1]), 100_000.0, 100_000.0);
$runner = new ImportRunGuard(static fn (int $o, int $l): array => array_fill(0, $l, ['id' => $o + 1]), $limiter, $session, 100);
$run = $runner->run();
w9_check('导入实跑 5 批 500 行', $run['batches'] === 5 && $run['processed'] === 500 && $run['finished'] === true && $run['guard_ok'] === true);
w9_check('会话账本完成', $session->isFinished() && $repo->importBatch('BATCH-W9-0001')['status'] === 'done');
w9_check('守护规则 4 条', count(ImportRunGuard::rules()) === 4);

// -------------------------------------------------- 搜索页提供者
$terms = [['term' => '电阻 0603', 'hits' => 10]];
$okClient = new OpenSearchClient(static fn (string $m, string $p, string $b, array $h): array => [
    'status' => 200,
    'body' => json_encode(['hits' => ['total' => ['value' => 2], 'hits' => [['_id' => '11'], ['_id' => '12']]]]),
]);
$provider = new SearchPageProvider($okClient);
$normal = $provider->build(['q' => '电阻'], ['search_ok' => true, 'cache_ok' => true, 'db_ok' => true], $terms, []);
w9_check('正常搜索取到 ID', $normal['result_ids'] === [11, 12] && $normal['source'] === 'opensearch');
$deadClient = new OpenSearchClient(static fn (): array => throw new RuntimeException('down'));
$degraded = (new SearchPageProvider($deadClient))->build(['q' => '电阻'], ['search_ok' => true, 'cache_ok' => true, 'db_ok' => true], $terms, []);
w9_check('搜索异常自动降级', $degraded['mode'] === 'cache_only' && $degraded['result_ids'] === []);
w9_check('提供者规则 4 条', count(SearchPageProvider::rules()) === 4);

// -------------------------------------------------- 库存预警推送
$queue2 = new NotificationQueue($pdo);
$push = new InventoryAlertNotifier($queue2);
$plan = ['items' => [
    ['material_id' => 1, 'available' => 5, 'suggest_qty' => 35, 'level' => 'critical'],
    ['material_id' => 2, 'available' => 15, 'suggest_qty' => 25, 'level' => 'warn'],
]];
$pushed = $push->push($plan);
w9_check('critical 双渠道 + warn 单渠道入队', $pushed['queued'] === 3);
$again = $push->push($plan);
w9_check('预警推送幂等', $again['queued'] === 0 && $again['deduped'] === 3);
w9_check('预警推送规则 4 条', count(InventoryAlertNotifier::rules()) === 4);

// -------------------------------------------------- 发布门禁脚本
$out = [];
$code = 0;
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(PLATFORM_PATH . '/bin/release-gate.php') . ' --json 2>&1', $out, $code);
$gate = json_decode(implode("\n", $out), true);
w9_check('发布门禁可运行且放行', $code === 0 && is_array($gate) && ($gate['allowed'] ?? false) === true);
w9_check('门禁含四类检查', is_array($gate['checks'] ?? null) && count($gate['checks']) >= 4);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
