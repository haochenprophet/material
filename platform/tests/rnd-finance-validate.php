<?php
declare(strict_types=1);
/**
 * 财务快照校验器契约（静态）。
 */
$root = dirname(__DIR__);
$pass = 0;
$fail = 0;
function fvc_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo "  PASS  {$label}\n";
    } else {
        $fail++;
        echo "  FAIL  {$label}" . ($detail !== '' ? ' — ' . $detail : '') . "\n";
    }
}
$path = $root . '/bin/rnd-finance-validate.php';
$src = is_file($path) ? (string) file_get_contents($path) : '';
fvc_check('校验器存在', $src !== '');
fvc_check('支持 --json/文件/stdin', str_contains($src, "'--json'") && str_contains($src, 'STDIN'));
fvc_check('支持单快照与 history', str_contains($src, "isset(\$input['history'])") && str_contains($src, '$history = [$input]'));
fvc_check('复用财务引擎/一致性/趋势', str_contains($src, 'financeSummary($latest)') && str_contains($src, 'financeConsistency($history)') && str_contains($src, 'financeTrendFromHistory($history)'));
fvc_check('负值/非数字拒绝', str_contains($src, '不能为负') && str_contains($src, '必须为数字') && substr_count($src, 'exit(2)') >= 4);
fvc_check('退出码 0/1 契约', str_contains($src, "exit(\$ok ? 0 : 1)"));
fvc_check('只读无数据库/删除', !str_contains($src, 'Database::') && preg_match('/\b(DELETE|TRUNCATE|DROP)\b/i', $src) !== 1);

echo PHP_EOL . 'rnd-finance-validate 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
