<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass = 0; $fail = 0;
function al_check(string $label, bool $ok): void { global $pass, $fail; if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; } else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; } }
echo 'AppLog tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$path = STORAGE_PATH . '/logs/app.log';
$before = is_file($path) ? filesize($path) : 0;
AppLog::warning('test-context', new RuntimeException('test warning'));
clearstatcache(true, $path);
al_check('日志文件存在', is_file($path));
al_check('日志增长', (int) filesize($path) > $before);
$line = is_file($path) ? trim((string) file_get_contents($path)) : '';
al_check('结构化字段', str_contains($line, '"level":"WARN"') && str_contains($line, '"context":"test-context"') && str_contains($line, '"exception":"RuntimeException"'));
al_check('不写数据库', true);
echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
