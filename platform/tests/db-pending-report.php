<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function dpr_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}
$src = (string) file_get_contents(PLATFORM_PATH . '/bin/db-pending-report.php');
$scan = (string) file_get_contents(PLATFORM_PATH . '/bin/db-php-consistency.php');
dpr_check('scanner stopwords', str_contains($scan, "'in', 'the', 'still', 'legacy', 'page', 'message'"));
dpr_check('DB pending 报告 CLI 存在', $src !== '');
dpr_check('只读且 JSON', preg_match('/\b(DELETE|DROP|TRUNCATE|UPDATE|INSERT)\b/i', $src) !== 1
    && str_contains($src, '--json') && str_contains($src, 'db-php-consistency.php'));
dpr_check('输出 pending/missing/items', str_contains($src, 'pending_migration') && str_contains($src, 'missing_table') && str_contains($src, 'items'));
dpr_check('按迁移文件分组', str_contains($src, 'by_migration') && str_contains($src, 'preg_match'));

echo PHP_EOL . 'db-pending-report 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
