<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function rgss_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}

$path = PLATFORM_PATH . '/bin/rnd-gate-strict-scan.php';
$src = is_file($path) ? (string) file_get_contents($path) : '';
rgss_check('预扫 CLI 存在', $src !== '');
rgss_check('使用 GateGuard 与 JSON', str_contains($src, 'RndGateGuard::npiBlockers') && str_contains($src, '--json'));
rgss_check('--status 输出当前有效值', str_contains($src, "in_array('--status'") && str_contains($src, 'strictEnabled()'));
rgss_check('只读：无删除/写 SQL', preg_match('/\b(DELETE|DROP|TRUNCATE|UPDATE|INSERT)\b/i', preg_replace('/^\s*\/\/.*$/m', '', $src)) !== 1);
rgss_check('覆盖无映射/无评估/空硬件/未评估', str_contains($src, "'mapped'")
    && str_contains($src, "'excellence_assessed'") && str_contains($src, "'hardware_payload'")
    && str_contains($src, "'not_evaluated'"));

echo PHP_EOL . 'rnd-gate-strict-scan 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
