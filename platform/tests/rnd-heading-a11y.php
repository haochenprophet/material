<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function rh_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}
$empty = (string) file_get_contents(PLATFORM_PATH . '/framework/components/CuiEmpty.php');
$rndList = (string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd-programs.php');
$npiList = (string) file_get_contents(PLATFORM_PATH . '/views/pages/laptop-npi-programs.php');
$rndDetail = (string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd-program-detail.php');
$npiDetail = (string) file_get_contents(PLATFORM_PATH . '/views/pages/laptop-npi-program-detail.php');
rh_check('空态标题为 h2', str_contains($empty, '<h2>') && !str_contains($empty, '<h3>'));
rh_check('R&D 列表节标题 h2', str_contains($rndList, '<h2>行业筛选</h2>') && str_contains($rndList, '<h2>程序列表</h2>'));
rh_check('NPI 列表节标题 h2', str_contains($npiList, '<h2>筛选与搜索</h2>') && str_contains($npiList, '<h2>NPI 项目列表</h2>'));
rh_check('错误页有 h1', str_contains($rndDetail, '<h1>程序不存在</h1>')
    && str_contains($npiDetail, '<h1>NPI 项目不存在</h1>'));

echo PHP_EOL . 'rnd-heading-a11y 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
