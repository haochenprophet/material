<?php
declare(strict_types=1);

/**
 * CI 守卫（只读）：跨库 SQL + 慢查询规则 + 计划队列完整性。
 * 用法：php platform/bin/ci-guards.php [--json]
 * 退出码：0 通过；1 失败。
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$json = in_array('--json', $argv, true);
$sqlGuard = static function (): array {
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(PLATFORM_PATH . '/bin/check-cross-shard-sql.php') . ' --json 2>&1';
    $out = [];
    $code = 0;
    exec($cmd, $out, $code);
    $report = json_decode(implode("\n", $out), true);
    return ['ok' => $code === 0 && is_array($report) && ($report['violations'] ?? 1) === 0, 'detail' => 'scanned=' . (int) ($report['scanned'] ?? 0) . ' violations=' . (int) ($report['violations'] ?? -1)];
};
$gateGuard = static function (): array {
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(PLATFORM_PATH . '/bin/release-gate.php') . ' --json 2>&1';
    $out = [];
    $code = 0;
    exec($cmd, $out, $code);
    $report = json_decode(implode("\n", $out), true);
    return ['ok' => $code === 0 && is_array($report) && ($report['allowed'] ?? false) === true, 'detail' => 'gate=' . (($report['allowed'] ?? false) ? 'ALLOW' : 'BLOCK')];
};
$result = CiGuardChecklist::run(
    $sqlGuard,
    static fn (): array => CiGuardChecklist::slowQuerySample(),
    static fn (): array => CiGuardChecklist::planIntegrity(STORAGE_PATH . '/scale-plan-10000.csv')
);
$gate = $gateGuard();
$result['checks'][] = ['name' => '发布门禁', 'ok' => $gate['ok'], 'detail' => $gate['detail']];
$result['ok'] = $result['ok'] && $gate['ok'];

$trendGuard = static function (): array {
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(PLATFORM_PATH . '/bin/query-audit-report.php') . ' --json 2>&1', $o1, $c1);
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(PLATFORM_PATH . '/bin/query-audit-trend.php') . ' --json 2>&1', $o2, $c2);
    $trend = json_decode(implode("\n", $o2), true);
    return ['ok' => $c2 === 0 && is_array($trend) && (($trend['trend']['decision'] ?? '') !== 'block'), 'detail' => 'trend=' . ($trend['trend']['direction'] ?? 'n/a')];
};
$tg = $trendGuard();
$result['checks'][] = ['name' => '巡检趋势', 'ok' => $tg['ok'], 'detail' => $tg['detail']];
$result['ok'] = $result['ok'] && $tg['ok'];

if ($json) {
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
    exit($result['ok'] ? 0 : 1);
}
echo 'CI guards' . PHP_EOL;
foreach ($result['checks'] as $c) {
    echo ($c['ok'] ? '  PASS  ' : '  FAIL  ') . $c['name'] . '  (' . $c['detail'] . ')' . PHP_EOL;
}
echo $result['ok'] ? 'OK: 全部通过' . PHP_EOL : 'FAIL: 存在未通过项' . PHP_EOL;
exit($result['ok'] ? 0 : 1);
