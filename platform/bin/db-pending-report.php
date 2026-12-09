<?php
declare(strict_types=1);
/** 只读：汇总 PHP↔DB 一致性扫描的 pending migration / missing table，供 MySQL 窗口预检。 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';
$json = in_array('--json', $argv ?? [], true);
$cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(PLATFORM_PATH . '/bin/db-php-consistency.php') . ' --json 2>&1';
$out = [];
$code = 0;
exec($cmd, $out, $code);
$report = json_decode(implode("\n", $out), true);
if (!is_array($report)) {
    $result = ['ok' => false, 'error' => 'scanner_unavailable', 'exit' => $code];
} else {
    $counts = (array) ($report['issue_counts'] ?? []);
    $pending = (int) ($counts['table_missing_pending_migration'] ?? 0);
    $missing = (int) ($counts['table_missing'] ?? 0);
    $files = [];
    $byMigration = [];
    foreach ((array) ($report['issues'] ?? []) as $issue) {
        $kind = (string) ($issue['kind'] ?? '');
        if (in_array($kind, ['table_missing_pending_migration', 'table_missing'], true)) {
            $detail = (string) ($issue['detail'] ?? '');
            $files[$detail] = true;
            if (preg_match('/（([^）]+\\.sql)）/', $detail, $match) !== 1) {
                preg_match('/\\(([^)]+\\.sql)\\)/', $detail, $match);
            }
            if (isset($match[1])) {
                $byMigration[$match[1]] = (int) ($byMigration[$match[1]] ?? 0) + 1;
            }
        }
    }
    arsort($byMigration);
    $result = ['ok' => $pending === 0 && $missing === 0, 'pending_migration' => $pending, 'missing_table' => $missing, 'items' => array_slice(array_keys($files), 0, 20), 'by_migration' => $byMigration, 'database' => (string) ($report['database'] ?? '')];
}
if ($json) {
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
} else {
    echo 'database=' . ($result['database'] ?? '') . ' pending=' . ($result['pending_migration'] ?? '-') . ' missing=' . ($result['missing_table'] ?? '-') . ' ok=' . ($result['ok'] ?? false ? '1' : '0') . PHP_EOL;
    foreach ((array) ($result['items'] ?? []) as $item) {
        echo '- ' . $item . PHP_EOL;
    }
    foreach ((array) ($result['by_migration'] ?? []) as $migration => $count) {
        echo '  ' . $migration . ': ' . $count . PHP_EOL;
    }
}
exit(($result['ok'] ?? false) ? 0 : 1);
