<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Wave 10：卖家订单页数据、四个只读任务安全跳过、搜索质量报表、CI 门禁接入、月报归档 验收。
 */
$pass = 0;
$fail = 0;
function w10_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}

echo 'Wave10 页面数据/任务化 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// -------------------------------------------------- 卖家订单页数据
$page = SellerOrderPageData::build([
    ['seller_id' => 9, 'buyer_name' => '张三', 'order_no' => 'SO-1', 'status' => 'completed', 'total' => 100],
    ['seller_id' => 9, 'buyer_name' => '李四', 'order_no' => 'SO-2', 'status' => 'pending', 'total' => 50],
], 9);
w10_check('页面统计', $page['stats']['orders'] === 2 && abs($page['stats']['gmv'] - 150.0) < 0.01);
w10_check('状态中文标签', $page['items'][0]['status_label'] === '已完成' && $page['items'][1]['status_label'] === '待处理');
w10_check('空态提示', SellerOrderPageData::build([], 9)['notice'] !== '');
w10_check('页面边界 3 条', count(SellerOrderPageData::boundaries()) === 3);

// -------------------------------------------------- 任务安全跳过（无库）
$tasks = [
    '/bin/notification-worker.php' => ['SKIP', 'DRY-RUN', 'outbox pending='],
    '/bin/material-import-run.php' => ['SKIP-DB', 'DRY-RUN import'],
    '/bin/inventory-alert-push.php' => ['SKIP', 'DRY-RUN', 'planned=', '入队：'],
];
foreach ($tasks as $rel => $needles) {
    $out = [];
    $code = 0;
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(PLATFORM_PATH . $rel) . ' 2>&1', $out, $code);
    $text = implode("\n", $out);
    $matched = false;
    foreach ($needles as $needle) { if (str_contains($text, $needle)) { $matched = true; break; } }
    w10_check('任务安全跳过/只读 ' . $rel, $code === 0 && $matched);
}
$denied = 0;
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(PLATFORM_PATH . '/bin/notification-worker.php') . ' --send 2>&1', $out2, $denied);
w10_check('--send 无授权拒绝', $denied === 2);
$denied2 = 0;
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(PLATFORM_PATH . '/bin/material-import-run.php') . ' --execute 2>&1', $out3, $denied2);
w10_check('--execute 无授权拒绝', $denied2 === 2);

// -------------------------------------------------- 搜索质量报表
$out4 = [];
$code4 = 0;
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(PLATFORM_PATH . '/bin/search-quality-report.php') . ' --json 2>&1', $out4, $code4);
$q = json_decode(implode("\n", $out4), true);
w10_check('质量报表可运行', $code4 === 0 && is_array($q) && isset($q['quality'], $q['gate']));
w10_check('质量报表门禁放行', ($q['gate']['decision'] ?? '') !== 'block');

// -------------------------------------------------- CI 门禁 + 月报归档
$out5 = [];
$code5 = 0;
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(PLATFORM_PATH . '/bin/ci-guards.php') . ' --json 2>&1', $out5, $code5);
$ci = json_decode(implode("\n", $out5), true);
w10_check('CI 含 ≥4 项检查', $code5 === 0 && is_array($ci) && count($ci['checks']) >= 4);
$names = array_column($ci['checks'], 'name');
w10_check('CI 含发布门禁', in_array('发布门禁', $names, true));
$report = CapacityReportBuilder::build(['total' => 10000, 'done' => 199, 'blocked' => 0, 'progress_pct' => 1.99]);
$tmp = sys_get_temp_dir() . '/dsh-w10-' . getmypid();
$archive = new CapacityReportArchive($tmp);
$archived = $archive->archive($report);
w10_check('月报归档任务化', is_file($archived['path']) && $archive->months() !== []);
foreach (glob($tmp . '/archive/*') ?: [] as $f) { @unlink($f); }
@rmdir($tmp . '/archive');
@rmdir($tmp);
w10_check('归档规则 4 条', count(CapacityReportArchive::rules()) === 4);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
