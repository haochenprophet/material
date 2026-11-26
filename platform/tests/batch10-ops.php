<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/** Batch #10：M07 工作台服务 + M10 交付报表服务 验收。 */
$pass = 0;
$fail = 0;
function b10(string $l, bool $ok): void { global $pass, $fail; if ($ok) { $pass++; echo "  PASS  $l\n"; } else { $fail++; echo "  FAIL  $l\n"; } }
echo 'Batch10 M07/M10 服务 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

$wb = new WorkbenchService();
$view = $wb->buyerSellerView(['buyer', 'seller'], null, [
    ['seller_id' => 9, 'buyer_name' => '张三', 'order_no' => 'SO-1', 'status' => 'completed', 'total' => 100],
], 9);
b10('工作台页面数据', $view['page']['empty'] === true && count($view['page']['tabs']) === 2);
b10('卖家订单页数据', $view['seller_orders']['stats']['orders'] === 1 && $view['seller_orders']['items'][0]['buyer'] === '**');
b10('模块映射', $view['modules']['buyer'] === 5 && $view['modules']['seller'] === 5);
b10('移动端合规', $wb->mobileCheck()['ok'] === true);
b10('移动端多列告警', in_array('columns_exceed_mobile:3', $wb->mobileCheck(390, 3)['issues'], true));
b10('角色可见性', $wb->canSee('seller', 'listings') && !$wb->canSee('buyer', 'listings'));
b10('工作台规则 4 条', count(WorkbenchService::rules()) === 4);

$dr = new DeliveryReportService(new AlertSink(sys_get_temp_dir() . '/dsh-b10-' . getmypid()));
$report = $dr->capacityReport(['total' => 10000, 'done' => 5242, 'blocked' => 0, 'progress_pct' => 52.42]);
b10('容量报表结构', $report['health'] === 'healthy' && count($report['capacity']) === 8);
$gate = $dr->releaseGate(['api' => ['status' => 'healthy']], ['queries' => 100, 'zero_result_rate' => 5, 'click_rate' => 20, 'grade' => 'A'], ['decision' => 'pass'], []);
b10('发布门禁放行', $gate['allowed'] === true && $gate['reasons'] === []);
$blocked = $dr->releaseGate(['search' => ['status' => 'exhausted']], ['queries' => 100, 'zero_result_rate' => 5, 'click_rate' => 20, 'grade' => 'A'], ['decision' => 'pass'], []);
b10('SLO 耗尽阻断', $blocked['allowed'] === false);
$alerts = $dr->recordAlerts([['level' => 'warn', 'code' => 'shard_rows_warn', 'message' => '分片 600 万行']]);
b10('告警落盘', $alerts['write']['written'] === 1 && count($alerts['tail']) === 1);
$arch = $dr->archive($report);
b10('报表归档', is_file($arch['path']) && $arch['month'] === date('Y-m'));
b10('报表规则 4 条', count(DeliveryReportService::rules()) === 4);
foreach (glob(sys_get_temp_dir() . '/dsh-b10-' . getmypid() . '/*') ?: [] as $f) { @unlink($f); }
@rmdir(sys_get_temp_dir() . '/dsh-b10-' . getmypid());
foreach (glob(sys_get_temp_dir() . '/dsh-b10-' . getmypid() . '/archive/*') ?: [] as $f) { @unlink($f); }
@rmdir(sys_get_temp_dir() . '/dsh-b10-' . getmypid() . '/archive');

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
