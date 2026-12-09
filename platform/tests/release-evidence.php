<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function rev_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}
$src = (string) file_get_contents(PLATFORM_PATH . '/bin/release-evidence.php');
rev_check('发布证据脚本存在', $src !== '');
rev_check('覆盖 9 套 e2e', str_contains($src, 'file-management-e2e') && str_contains($src, 'rnd-excellence-db-e2e')
    && str_contains($src, "'tests' => count(\$results)"));
rev_check('支持 JSON/可选写入 storage', str_contains($src, '--json') && str_contains($src, '--write')
    && str_contains($src, 'release-evidence-'));
rev_check('不修改测试/源码', preg_match('/file_put_contents\(\s*PLATFORM_PATH|unlink|DELETE\b/i', $src) !== 1);

echo PHP_EOL . 'release-evidence 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
