<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$source = PLATFORM_PATH . '/storage/backups';
$latestFile = $source . '/latest.txt';
if (!is_file($latestFile)) { echo json_encode(['ok' => false, 'error' => '没有本地备份，先运行 backup-create.php'], JSON_UNESCAPED_UNICODE) . PHP_EOL; exit(1); }
$name = trim((string) file_get_contents($latestFile));
$sql = $source . '/' . $name . '.sql';
$manifest = $source . '/' . $name . '.json';
if (!is_file($sql) || !is_file($manifest)) { echo json_encode(['ok' => false, 'error' => '备份文件缺失'], JSON_UNESCAPED_UNICODE) . PHP_EOL; exit(1); }
$target = (string) getenv('BACKUP_OFFSITE_DIR');
$target = $target !== '' ? $target : $source . '/offsite';
if (!is_dir($target) && !mkdir($target, 0775, true) && !is_dir($target)) { echo json_encode(['ok' => false, 'error' => '异地目录不可创建'], JSON_UNESCAPED_UNICODE) . PHP_EOL; exit(1); }
$copied = [];
foreach ([$sql => 'sql', $manifest => 'manifest'] as $file => $kind) {
    $dest = $target . '/' . basename($file);
    if (!copy($file, $dest)) { echo json_encode(['ok' => false, 'error' => '复制失败: ' . basename($file)], JSON_UNESCAPED_UNICODE) . PHP_EOL; exit(1); }
    $srcHash = hash_file('sha256', $file); $dstHash = hash_file('sha256', $dest);
    if (!hash_equals((string) $srcHash, (string) $dstHash)) { echo json_encode(['ok' => false, 'error' => '校验失败: ' . basename($file)], JSON_UNESCAPED_UNICODE) . PHP_EOL; exit(1); }
    $copied[] = ['file' => basename($dest), 'kind' => $kind, 'bytes' => filesize($dest), 'sha256' => $srcHash];
}
$out = ['ok' => true, 'name' => $name, 'target' => $target, 'copied' => $copied, 'notes' => 'local offsite copy; not a remote object store; no delete'];
file_put_contents($target . '/offsite-manifest.json', json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
