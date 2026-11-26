<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$checks = [];
$add = static function (string $name, string $value, string $threshold, string $status, string $detail) use (&$checks): void { $checks[] = ['name' => $name, 'value' => $value, 'threshold' => $threshold, 'status' => $status, 'detail' => $detail]; };
$statusFor = static function (float $pct): string { return $pct >= 95 ? 'critical' : ($pct >= 85 ? 'warn' : 'pass'); };

$diskFree = @disk_free_space(PLATFORM_PATH);
$diskTotal = @disk_total_space(PLATFORM_PATH);
if ($diskFree !== false && $diskTotal !== false && $diskTotal > 0) {
    $usedPct = (1 - $diskFree / $diskTotal) * 100;
    $add('disk_used', number_format($usedPct, 1) . '%', '85%/95%', $statusFor($usedPct), 'free=' . round($diskFree / 1073741824, 2) . 'GB');
}
$mem = (string) ini_get('memory_limit');
$memBytes = (int) $mem * 1024 * 1024;
$add('php_memory', $mem, '256M+', $memBytes >= 256 * 1024 * 1024 ? 'pass' : 'warn', 'peak=' . round(memory_get_peak_usage(true) / 1048576, 2) . 'MB');

if (!Database::configured()) {
    // 数据库未配置时仍输出 db_size 维度（skip），保证容量水位报表结构稳定
    $add('db_size', 'n/a', '1GB/10GB', 'warn', 'database not configured (skip)');
}
if (Database::configured()) {
    try {
        $pdo = Database::pdo();
        $row = $pdo->query("SELECT ROUND(SUM(data_length+index_length)/1048576,2) mb, COUNT(*) tables FROM information_schema.tables WHERE table_schema=DATABASE()")->fetch(PDO::FETCH_ASSOC) ?: [];
        $dbMb = (float) ($row['mb'] ?? 0);
        $add('db_size', $dbMb . 'MB', '1GB/10GB', $dbMb >= 10240 ? 'critical' : ($dbMb >= 1024 ? 'warn' : 'pass'), 'tables=' . (int) ($row['tables'] ?? 0));
        $max = (int) $pdo->query("SHOW VARIABLES LIKE 'max_connections'")->fetch(PDO::FETCH_ASSOC)['Value'] ?? 0;
        $add('mysql_connections', (string) $max, '151+', $max >= 151 ? 'pass' : 'warn', 'max_connections');
        $top = $pdo->query("SELECT table_name, ROUND((data_length+index_length)/1048576,2) mb FROM information_schema.tables WHERE table_schema=DATABASE() ORDER BY data_length+index_length DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $add('top_tables', count($top) . ' rows', 'observe', 'pass', json_encode($top, JSON_UNESCAPED_UNICODE));
        $rows = (int) $pdo->query("SELECT COALESCE(SUM(table_rows),0) FROM information_schema.tables WHERE table_schema=DATABASE()")->fetchColumn();
        $add('estimated_rows', (string) $rows, 'capacity model', $rows > 10000000 ? 'warn' : 'pass', 'information_schema estimate');
    } catch (Throwable $e) {
        $add('database', 'error', 'must pass', 'fail', $e->getMessage());
    }
}
$fail = count(array_filter($checks, static fn(array $c): bool => $c['status'] === 'fail'));
$crit = count(array_filter($checks, static fn(array $c): bool => $c['status'] === 'critical'));
$warn = count(array_filter($checks, static fn(array $c): bool => $c['status'] === 'warn'));
$out = [
    'generated_at' => date('c'),
    'version' => APP_VERSION,
    'ok' => $fail === 0 && $crit === 0,
    'failed' => $fail,
    'critical' => $crit,
    'warnings' => $warn,
    'checks' => $checks,
    'notes' => 'read-only capacity waterline; no mutation/delete',
];
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
exit($out['ok'] ? 0 : 1);
