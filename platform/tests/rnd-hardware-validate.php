<?php
declare(strict_types=1);
/**
 * 硬件 payload 校验器契约（静态；不启动子进程）。
 */
$root = dirname(__DIR__);
$pass = 0;
$fail = 0;
function hvc_check(string $label, bool $ok, string $detail = ''): void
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
$path = $root . '/bin/rnd-hardware-validate.php';
$src = is_file($path) ? (string) file_get_contents($path) : '';
hvc_check('校验器存在', $src !== '');
hvc_check('支持 --json/文件/stdin', str_contains($src, "'--json'") && str_contains($src, 'STDIN') && str_contains($src, 'file_get_contents($source)'));
hvc_check('调用 hardwareReadiness', str_contains($src, 'hardwareReadiness($payload)'));
hvc_check('退出码 0/1/2 契约', str_contains($src, "exit(\$result['ready'] ? 0 : 1)") && substr_count($src, 'exit(2)') >= 2);
hvc_check('只读无数据库/删除', !str_contains($src, 'Database::') && !str_contains($src, 'hardware_saved') && preg_match('/\b(DELETE|TRUNCATE|DROP)\b/i', $src) !== 1);
hvc_check('输出 gates/blockers/warnings', str_contains($src, "'gates' => \$result['gates']") && str_contains($src, "'blockers' =>") );
hvc_check('用法说明存在', str_contains($src, '用法：') && str_contains($src, '退出码'));

echo PHP_EOL . 'rnd-hardware-validate 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
