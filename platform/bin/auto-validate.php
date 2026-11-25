<?php
declare(strict_types=1);

/**
 * 自动化校验入口：verify + 队列 + legacy 测试；--full 追加 release-check。
 * 用法：php platform/bin/auto-validate.php [--full] [--dry-run]
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$full = in_array('--full', $argv, true);
$dry = in_array('--dry-run', $argv, true);
$php = PHP_BINARY;
$root = dirname(__DIR__);
$commands = [
    $php . ' ' . escapeshellarg($root . '/bin/verify.php'),
    $php . ' ' . escapeshellarg($root . '/bin/queue-status.php'),
    $php . ' ' . escapeshellarg($root . '/tests/legacy-parts.php'),
];
if ($full) { $commands[] = $php . ' ' . escapeshellarg($root . '/bin/release-check.php'); }
$logDir = STORAGE_PATH . '/logs';
if (!is_dir($logDir)) { @mkdir($logDir, 0777, true); }
$log = $logDir . '/automation-' . date('Ymd-His') . '.log';
$allOk = true;
$lines = [];
foreach ($commands as $cmd) {
    $lines[] = '$ ' . $cmd;
    if ($dry) { echo $lines[count($lines) - 1] . PHP_EOL; continue; }
    $out = [];
    $code = 0;
    exec($cmd . ' 2>&1', $out, $code);
    $lines = array_merge($lines, $out, ['[exit ' . $code . ']']);
    echo implode(PHP_EOL, array_slice($out, -4)) . PHP_EOL;
    if ($code !== 0) { $allOk = false; }
}
if (!$dry) { @file_put_contents($log, implode(PHP_EOL, $lines) . PHP_EOL, FILE_APPEND); echo 'log: ' . $log . PHP_EOL; }
exit($allOk ? 0 : 1);
