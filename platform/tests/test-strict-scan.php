<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function tss_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}

$script = PLATFORM_PATH . '/bin/test-strict-scan.php';
$src = is_file($script) ? (string) file_get_contents($script) : '';
tss_check('严格扫描 CLI 存在', $src !== '');
tss_check('设置严格退出环境并 JSON 输出', str_contains($src, 'DSH_CLI_STRICT_EXIT=1') && str_contains($src, '--json'));
tss_check('含 file_not_found/失败退出码', str_contains($src, 'file_not_found') && str_contains($src, 'exit($failed === 0'));
tss_check('只读：无删除/写库', preg_match('/\b(DELETE|DROP|TRUNCATE|UPDATE|INSERT)\b/i', $src) !== 1);

echo PHP_EOL . 'test-strict-scan 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
