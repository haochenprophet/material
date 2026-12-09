<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function rui_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}
$css = (string) file_get_contents(PLATFORM_PATH . '/public/assets/css/app.source.css');
$js = (string) file_get_contents(PLATFORM_PATH . '/public/assets/js/app.js');
rui_check('筛选按钮可换行', str_contains($css, '.filter-actions{display:flex;align-items:center;gap:6px;padding-bottom:1px;flex-wrap:wrap}'));
rui_check('移动端表格不强制 720px', str_contains($css, '.table-wrap table{min-width:0}'));
rui_check('cat-filter 提交加载态', str_contains($js, 'form.filter-bar, form.drop-form, form.cat-filter'));
rui_check('按钮提交时 aria-busy/禁用', str_contains($js, "setAttribute('aria-busy', 'true')")
    && str_contains($js, 'disabled = true'));

echo PHP_EOL . 'rnd-ui-mobile 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
