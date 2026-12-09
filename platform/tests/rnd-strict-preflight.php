<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function rspf_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}

$preflight = PLATFORM_PATH . '/bin/rnd-strict-preflight.php';
$src = is_file($preflight) ? (string) file_get_contents($preflight) : '';
rspf_check('strict 预检 CLI 存在', $src !== '');
rspf_check('包含开关/迁移/链/链头/预扫', str_contains($src, 'RndGateGuard::strictEnabled')
    && str_contains($src, 'sc_rnd_excellence_event_head') && str_contains($src, 'verifyEventChain')
    && str_contains($src, 'verifyChainHead') && str_contains($src, 'RndGateGuard::npiBlockers'));
rspf_check('只读：无写 SQL', preg_match('/\b(DELETE|DROP|TRUNCATE|UPDATE|INSERT)\b/i', preg_replace('/^\s*\/\/.*$/m', '', $src)) !== 1);
rspf_check('支持 --json 与退出码', str_contains($src, '--json') && str_contains($src, "exit(\$out['ok']"));

$f3 = PLATFORM_PATH . '/docs/RND-F3-AUTHZ-DECISIONS.md';
$f3src = is_file($f3) ? (string) file_get_contents($f3) : '';
rspf_check('F3 决策表含四问/136/验收', str_contains($f3src, '四个必须回答的问题')
    && str_contains($f3src, '136') && str_contains($f3src, '验收'));

echo PHP_EOL . 'rnd-strict-preflight 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
