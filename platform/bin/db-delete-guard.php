<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$sql = '';
foreach ($argv as $i => $arg) {
    if (str_starts_with($arg, '--sql=')) { $sql = substr($arg, 6); }
    elseif ($arg === '--sql' && isset($argv[$i + 1])) { $sql = (string) $argv[$i + 1]; }
    elseif (str_starts_with($arg, '--file=')) {
        $file = substr($arg, 7);
        if (!is_file($file)) { fwrite(STDERR, "文件不存在: {$file}\n"); exit(2); }
        $sql = (string) file_get_contents($file);
    }
}
if (trim($sql) === '') {
    fwrite(STDERR, "用法：php platform/bin/db-delete-guard.php --sql=\"DELETE ...\" 或 --file=path.sql\n");
    exit(2);
}
$result = DatabaseDeleteGuard::inspect($sql);
echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
if ($result['blocked']) {
    fwrite(STDERR, "BLOCKED: 数据库删除/破坏性操作必须人工确认；本工具不执行 SQL。\n");
    exit(2);
}
echo "OK: 未发现删除/破坏性操作（本工具仍不执行 SQL）。\n";
exit(0);
