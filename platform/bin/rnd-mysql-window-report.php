<?php
declare(strict_types=1);
/** 只读：MySQL 窗口前一键汇总四类预检（健康/待迁移/SQL 安全/132 唯一）。 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';
$json = in_array('--json', $argv ?? [], true);
$tools = [
    'healthcheck' => 'rnd-excellence-healthcheck.php',
    'pending' => 'db-pending-report.php',
    'migration_safety' => 'rnd-migration-safety.php',
    'unique_132' => 'rnd-unique-preflight.php',
];
$results = [];
$dbConfigured = Database::configured();
$ready = $dbConfigured;
foreach ($tools as $key => $script) {
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(PLATFORM_PATH . '/bin/' . $script) . ' --json 2>&1';
    $out = [];
    $code = 0;
    exec($cmd, $out, $code);
    $decoded = json_decode(implode("\n", $out), true);
    $ok = is_array($decoded) && (($decoded['ok'] ?? false) === true || ($decoded['skipped'] ?? false) === true);
    if (!$ok) {
        $ready = false;
    }
    $results[$key] = ['ok' => $ok, 'exit' => $code, 'report' => $decoded];
}
$result = ['ready' => $ready, 'db_configured' => $dbConfigured, 'generated_at' => date('c'), 'checks' => $results];
if ($json) {
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
} else {
    foreach ($results as $key => $row) {
        echo ($row['ok'] ? 'PASS ' : 'FAIL ') . $key . ' exit=' . $row['exit'] . PHP_EOL;
    }
    echo 'ready=' . ($ready ? '1' : '0') . ' db_configured=' . ($dbConfigured ? '1' : '0') . PHP_EOL;
}
exit($ready ? 0 : 1);
