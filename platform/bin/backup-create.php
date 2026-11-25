<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$root = PLATFORM_PATH . '/storage/backups';
if (!is_dir($root) && !mkdir($root, 0775, true) && !is_dir($root)) { fwrite(STDERR, "backup dir failed\n"); exit(1); }
$stamp = date('Ymd_His');
$name = 'mats_backup_' . $stamp;
$logs = [];
$ok = true;

$mysqldump = 'C:\\Program Files\\MySQL\\MySQL Server 8.0\\bin\\mysqldump.exe';
if (!is_file($mysqldump)) { $mysqldump = trim((string) shell_exec('where mysqldump 2>NUL')); }
$dbFile = $root . DIRECTORY_SEPARATOR . $name . '.sql';
if (Database::configured() && $mysqldump !== '') {
    $env = 'set "MYSQL_PWD=' . str_replace('"', '', (string) (getenv('DB_PASS') ?: '')) . '" && ';
    $cmd = $env . escapeshellarg($mysqldump) . ' --single-transaction --routines --events --default-character-set=utf8mb4 -h ' . escapeshellarg((string) (getenv('DB_HOST') ?: '127.0.0.1')) . ' -u ' . escapeshellarg((string) (getenv('DB_USER') ?: 'root')) . ' ' . escapeshellarg((string) (getenv('DB_NAME') ?: '')) . ' > ' . escapeshellarg($dbFile);
    exec($cmd, $out, $code);
    $logs[] = 'db_dump=' . ($code === 0 ? 'ok' : 'failed:' . $code);
    if ($code !== 0 || !is_file($dbFile) || filesize($dbFile) === 0) { $ok = false; }
} else {
    $logs[] = 'db_dump=skipped';
}

$manifest = ['created_at' => date('c'), 'version' => APP_VERSION, 'database' => ['file' => is_file($dbFile) ? basename($dbFile) : null, 'bytes' => is_file($dbFile) ? filesize($dbFile) : 0, 'sha256' => is_file($dbFile) ? hash_file('sha256', $dbFile) : null], 'files' => []];
$count = 0;
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PLATFORM_PATH . '/app', FilesystemIterator::SKIP_DOTS)) as $f) {
    if (!$f->isFile()) { continue; }
    $rel = str_replace(PLATFORM_PATH . '/', '', $f->getPathname());
    $manifest['files'][$rel] = hash_file('sha256', $f->getPathname());
    $count++;
}
$manifest['file_count'] = $count;
$manifest['notes'] = 'read-only backup; restore requires manual confirmation; no database delete';
file_put_contents($root . DIRECTORY_SEPARATOR . $name . '.json', json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
file_put_contents($root . DIRECTORY_SEPARATOR . 'latest.txt', $name . PHP_EOL);
echo json_encode(['ok' => $ok, 'name' => $name, 'logs' => $logs, 'db_bytes' => $manifest['database']['bytes'], 'app_files' => $count, 'manifest' => $root . DIRECTORY_SEPARATOR . $name . '.json'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
exit($ok ? 0 : 1);
