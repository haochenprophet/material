<?php
declare(strict_types=1);
/** 只读 live gate：DB 已配置且健康/严格预检/live smoke/F3 全部通过才 exit 0；SKIP 视为 UNVERIFIED。 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';
$json = in_array('--json', $argv ?? [], true);
$dbConfigured = Database::configured();
$checks = [];
$run = static function (string $script, array $args = []) : array {
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(PLATFORM_PATH . '/' . $script);
    foreach ($args as $arg) {
        $cmd .= ' ' . escapeshellarg($arg);
    }
    $out = [];
    $code = 0;
    exec($cmd . ' 2>&1', $out, $code);
    return ['exit' => $code, 'output' => implode("\n", $out)];
};
if ($dbConfigured) {
    $hc = $run('bin/rnd-excellence-healthcheck.php', ['--json']);
    $hcDecoded = json_decode($hc['output'], true);
    $checks['healthcheck'] = [
        'ok' => $hc['exit'] === 0 && is_array($hcDecoded) && ($hcDecoded['ok'] ?? false) === true && (int) ($hcDecoded['fail'] ?? 1) === 0,
        'detail' => is_array($hcDecoded) ? 'pass=' . (int) ($hcDecoded['pass'] ?? 0) . ' fail=' . (int) ($hcDecoded['fail'] ?? 0) : 'invalid-json',
    ];
    $strict = $run('bin/rnd-strict-preflight.php', ['--json']);
    $strictDecoded = json_decode($strict['output'], true);
    $checks['strict_preflight'] = [
        'ok' => $strict['exit'] === 0 && is_array($strictDecoded) && ($strictDecoded['ok'] ?? false) === true,
        'detail' => is_array($strictDecoded) ? 'blocked=' . (int) ($strictDecoded['blocked'] ?? 0) : 'invalid-json',
    ];
    $smoke = $run('tests/rnd-live-db-smoke.php');
    $checks['live_smoke'] = [
        'ok' => $smoke['exit'] === 0 && !str_contains($smoke['output'], 'SKIP'),
        'detail' => 'exit=' . $smoke['exit'] . ' out=' . mb_substr(preg_replace('/\s+/', ' ', $smoke['output']) ?? '', 0, 120),
    ];
    $f3 = $run('bin/rnd-f3-status.php', ['--json']);
    $f3Decoded = json_decode($f3['output'], true);
    $checks['f3_status'] = [
        'ok' => $f3['exit'] === 0 && is_array($f3Decoded) && ($f3Decoded['ok'] ?? false) === true
            && ($f3Decoded['members_table_ready'] ?? false) === true && ($f3Decoded['fail_closed'] ?? false) === true,
        'detail' => is_array($f3Decoded) ? 'members=' . (int) ($f3Decoded['member_rows'] ?? 0) . ' signed=' . (($f3Decoded['f3_signed'] ?? false) ? '1' : '0') : 'invalid-json',
    ];
    $window = $run('bin/rnd-mysql-window-report.php', ['--json']);
    $windowDecoded = json_decode($window['output'], true);
    $checks['window_report'] = [
        'ok' => $window['exit'] === 0 && is_array($windowDecoded) && ($windowDecoded['ready'] ?? false) === true,
        'detail' => is_array($windowDecoded) ? 'ready=' . (($windowDecoded['ready'] ?? false) ? '1' : '0') : 'invalid-json',
    ];
} else {
    foreach (['healthcheck', 'strict_preflight', 'live_smoke', 'f3_status', 'window_report'] as $name) {
        $checks[$name] = ['ok' => false, 'detail' => 'UNVERIFIED: DB 未配置'];
    }
}
$ok = $dbConfigured;
foreach ($checks as $check) {
    if (($check['ok'] ?? false) !== true) {
        $ok = false;
    }
}
$result = ['ok' => $ok, 'db_configured' => $dbConfigured, 'generated_at' => date('c'), 'checks' => $checks];
if ($json) {
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
} else {
    foreach ($checks as $name => $check) {
        echo (($check['ok'] ?? false) ? 'PASS ' : 'FAIL ') . $name . ' ' . (string) ($check['detail'] ?? '') . PHP_EOL;
    }
    echo 'live_gate=' . ($ok ? 'PASS' : 'FAIL') . ' db_configured=' . ($dbConfigured ? '1' : '0') . PHP_EOL;
}
exit($ok ? 0 : 1);
