<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$checks = [];
$add = static function (string $name, string $status, string $detail) use (&$checks): void { $checks[] = ['name' => $name, 'status' => $status, 'detail' => $detail]; };
$add('php', PHP_VERSION_ID >= 80400 ? 'pass' : 'warn', PHP_VERSION);
$add('version', 'pass', APP_VERSION);
$add('backup_dir', is_dir(PLATFORM_PATH . '/storage/backups') ? 'pass' : 'warn', '平台备份目录');

if (Database::configured()) {
    try {
        $pdo = Database::pdo();
        $objects = (int) $pdo->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()')->fetchColumn();
        $add('database', 'pass', 'objects=' . $objects);
        $outbox = (int) $pdo->query("SELECT COUNT(*) FROM integration_outbox WHERE status='failed'")->fetchColumn();
        $add('outbox_failed', $outbox === 0 ? 'pass' : 'warn', 'failed=' . $outbox);
        $stuck = (int) $pdo->query("SELECT COUNT(*) FROM integration_inbox WHERE status='processing'")->fetchColumn();
        $add('inbox_processing', $stuck === 0 ? 'pass' : 'warn', 'processing=' . $stuck);
    } catch (Throwable $e) {
        $add('database', 'fail', $e->getMessage());
    }
} else {
    $add('database', 'warn', '未配置数据库');
}
$latest = PLATFORM_PATH . '/storage/backups/latest.txt';
if (is_file($latest)) {
    $name = trim((string) file_get_contents($latest));
    $file = PLATFORM_PATH . '/storage/backups/' . $name . '.sql';
    $age = is_file($file) ? time() - filemtime($file) : PHP_INT_MAX;
    $add('backup_age', $age <= 86400 ? 'pass' : 'warn', is_file($file) ? gmdate('H:i:s', $age) : 'missing');
} else {
    $add('backup_age', 'warn', 'no latest.txt');
}
$free = @disk_free_space(PLATFORM_PATH);
$add('disk_free', $free !== false && $free > 1024 * 1024 * 1024 ? 'pass' : 'warn', $free !== false ? (string) round($free / 1073741824, 2) . 'GB' : 'unknown');
$fail = count(array_filter($checks, static fn(array $c): bool => $c['status'] === 'fail'));
$warn = count(array_filter($checks, static fn(array $c): bool => $c['status'] === 'warn'));
$out = ['generated_at' => date('c'), 'ok' => $fail === 0, 'failed' => $fail, 'warnings' => $warn, 'checks' => $checks, 'notes' => 'read-only drill; no mutation/delete'];
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
exit($fail === 0 ? 0 : 1);
