<?php
declare(strict_types=1);
/**
 * 统一预发校验入口契约（静态）。
 */
$root = dirname(__DIR__);
$pass = 0;
$fail = 0;
function pfw_check(string $label, bool $ok, string $detail = ''): void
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
$src = (string) file_get_contents($root . '/bin/rnd-preflight.php');
pfw_check('入口存在', $src !== '');
pfw_check('支持 hardware/finance/--json/stdin', str_contains($src, "'hardware', 'finance'") && str_contains($src, "'--json'") && str_contains($src, 'STDIN'));
pfw_check('支持 all 双文件模式', str_contains($src, "'all'") && str_contains($src, '$needSources = $kind === \'all\' ? 2 : 1') && str_contains($src, "array_merge(['kind' => \$kind, 'ok' => \$ok]"));
pfw_check('支持 --human 单行汇总', str_contains($src, "'--human'") && str_contains($src, "'preflight ' . \$kind . ': ' . (\$ok ? 'PASS' : 'FAIL')") && str_contains($src, 'blockers=') && str_contains($src, 'consistency='));
pfw_check('财务校验复用非负数字校验', str_contains($src, '必须为非负数字') && str_contains($src, "array_key_exists('volume'"));
pfw_check('复用硬件/财务引擎', str_contains($src, 'hardwareReadiness($input)') && str_contains($src, 'financeConsistency($history)') && str_contains($src, 'financeTrendFromHistory($history)'));
pfw_check('退出码 0/1/2', str_contains($src, "exit(\$ok ? 0 : 1)") && substr_count($src, 'exit(2)') >= 2);
pfw_check('只读无数据库/删除', !str_contains($src, 'Database::') && preg_match('/\b(DELETE|TRUNCATE|DROP)\b/i', $src) !== 1);
pfw_check('JSON 输出含 kind/ok', str_contains($src, "array_merge(['kind' => \$kind, 'ok' => \$ok]") && str_contains($src, 'JSON_UNESCAPED_UNICODE'));
$ops = (string) file_get_contents($root . '/docs/RND-EXCELLENCE-OPERATIONS.md');
pfw_check('运营手册引用统一入口', str_contains($ops, 'rnd-preflight.php'));
pfw_check('运营手册含 all 双项命令', str_contains($ops, 'rnd-preflight.php all --json'));
pfw_check('运营手册含 --human 示例', str_contains($ops, '--human'));

echo PHP_EOL . 'rnd-preflight 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
