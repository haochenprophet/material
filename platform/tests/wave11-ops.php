<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Wave 11：通知看板 / staging 源适配 / 卖家订单页 / 预警-SLO 联动 / 巡检趋势归档 验收。
 */
$pass = 0;
$fail = 0;
function w11_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}

echo 'Wave11 看板/源/页面 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// -------------------------------------------------- 通知看板
$board = NotificationBoard::build(['pending' => 3, 'sent' => 10, 'failed' => 1, 'skipped' => 0], [
    ['id' => 1, 'status' => 'failed', 'channel' => 'email', 'template' => 'party_invitation', 'attempts' => 3, 'last_error' => 'bounce'],
]);
w11_check('看板统计', $board['total'] === 14 && $board['stats']['sent'] === 10);
w11_check('失败样本与健康度', count($board['failed_samples']) === 1 && $board['health'] === 'attention');
w11_check('积压判定', NotificationBoard::build(['pending' => 600, 'sent' => 0, 'failed' => 0, 'skipped' => 0])['health'] === 'backlog');
w11_check('看板规则 4 条', count(NotificationBoard::rules()) === 4);

// -------------------------------------------------- staging 源适配
$stagingDir = STORAGE_PATH . '/staging';
if (!is_dir($stagingDir)) { @mkdir($stagingDir, 0777, true); }
$csv = $stagingDir . '/w11-demo.csv';
file_put_contents($csv, "part_number,name,package,brand\nRC-0603-10K,电阻,0603,Yageo\nCC-0603-100N,电容,0603,Murata\n");
$adapter = new StagingSourceAdapter($csv, 100);
$rows = $adapter->read(0, 1);
w11_check('staging CSV 表头映射', count($rows) === 1 && $rows[0]['part_number'] === 'RC-0603-10K');
w11_check('staging 分页读取', count($adapter->read(1, 10)) === 1);
$jsonl = $stagingDir . '/w11-demo.jsonl';
file_put_contents($jsonl, "{\"part_number\":\"A-1\",\"name\":\"物料\"}\n");
w11_check('staging JSONL 读取', (new StagingSourceAdapter($jsonl))->read()[0]['part_number'] === 'A-1');
$outside = false;
try { new StagingSourceAdapter(PLATFORM_PATH . '/app/Router.php'); } catch (InvalidArgumentException) { $outside = true; }
w11_check('白名单外拒绝', $outside);
@unlink($csv);
@unlink($jsonl);
w11_check('源适配规则 4 条', count(StagingSourceAdapter::rules()) === 4);

// -------------------------------------------------- 预警—SLO 联动
$link = AlertGateLink::link([['level' => 'critical', 'message' => '磁盘']], ['api' => ['status' => 'healthy']]);
w11_check('critical 阻断并双渠道', $link['block'] === true && $link['notify']['level'] === 'critical' && $link['notify']['channels'] === ['inapp', 'email']);
$link2 = AlertGateLink::link([['level' => 'warn', 'message' => 'x']], ['api' => ['status' => 'healthy']]);
w11_check('warn 只通知不阻断', $link2['block'] === false && $link2['notify']['channels'] === ['inapp']);
$link3 = AlertGateLink::link([], ['search' => ['status' => 'exhausted']]);
w11_check('SLO 耗尽阻断', $link3['block'] === true && $link3['signals']['slo_exhausted'] === 1);
w11_check('联动规则 4 条', count(AlertGateLink::rules()) === 4);

// -------------------------------------------------- 巡检趋势归档
$out = [];
$code = 0;
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(PLATFORM_PATH . '/bin/query-audit-report.php') . ' --json 2>&1', $out, $code);
$out2 = [];
$code2 = 0;
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(PLATFORM_PATH . '/bin/query-audit-trend.php') . ' --json 2>&1', $out2, $code2);
$trend = json_decode(implode("\n", $out2), true);
w11_check('趋势任务可运行', $code2 === 0 && is_array($trend) && is_file(STORAGE_PATH . '/reports/query-audit-trend.json'));

// -------------------------------------------------- 卖家订单页
$_SESSION['auth_user'] = ['id' => 1, 'account' => 'admin@demo', 'name' => 'Admin', 'role' => 'admin'];
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/seller/orders';
$_SERVER['HTTP_HOST'] = '127.0.0.1';
$_GET = [];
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
w11_check('卖家订单页渲染', $ok && strlen($html) > 3000 && str_contains($html, '卖家订单'));
Auth::logout();
unset($_SESSION['auth_user']);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
