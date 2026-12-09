<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function rla_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}
$files = [
    'views/components/rnd-function-matrix-panel.php',
    'views/pages/rnd-program-detail.php',
    'views/pages/laptop-npi-program-detail.php',
    'views/pages/laptop-npi-programs.php',
    'views/pages/laptop-npi-readiness.php',
];
$wrapped = 0;
$leftSpanGroups = 0;
foreach ($files as $file) {
    $src = (string) file_get_contents(PLATFORM_PATH . '/' . $file);
    $wrapped += substr_count($src, '<label class="filter-group"><span>');
    $leftSpanGroups += substr_count($src, '<div class="filter-group"><span>');
}
rla_check('表单控件包装为 label', $wrapped >= 60, (string) $wrapped);
rla_check('未包装 span 组已大幅减少', $leftSpanGroups <= 40, (string) $leftSpanGroups);
rla_check('label 仍保留样式类', $wrapped > 0 && str_contains($files[0], 'rnd-function-matrix-panel.php'));
$missingAria = 0;
$ariaCount = 0;
foreach ($files as $file) {
    $src = (string) file_get_contents(PLATFORM_PATH . '/' . $file);
    $ariaCount += substr_count($src, 'aria-label="');
    $missingAria += preg_match_all('~<div class="filter-group"><span>[^<]*</span><(?:input|select)(?![^>]*aria-label=)[^>]*>~', $src);
}
rla_check('剩余复杂控件均有 aria-label', $missingAria === 0, (string) $missingAria);
rla_check('aria-label 覆盖数量', $ariaCount >= 30, (string) $ariaCount);
$readiness = (string) file_get_contents(PLATFORM_PATH . '/views/pages/laptop-npi-readiness.php');
rla_check('NPI 就绪页筛选已包装 label', substr_count($readiness, '<label class="filter-group"><span>') >= 2
    && !str_contains($readiness, '<div class="filter-group"><span>'));

echo PHP_EOL . 'rnd-label-a11y 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
