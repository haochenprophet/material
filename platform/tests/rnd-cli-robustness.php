<?php
declare(strict_types=1);
/** CLI 异常路径：坏库/缺失 SQLite 文件必须非 0 退出且不创建文件。 */
$root = dirname(__DIR__);
$pass = 0;
$fail = 0;
function rcr_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}
function rcr_run(string $script, array $args, string $dsn): array
{
    putenv('DB_DSN=' . $dsn);
    putenv('DB_USER=demo');
    putenv('DB_PASS=demo');
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script);
    foreach ($args as $arg) { $cmd .= ' ' . escapeshellarg($arg); }
    $out = [];
    $code = 0;
    exec($cmd . ' 2>&1', $out, $code);
    return ['code' => $code, 'out' => implode("\n", $out)];
}

$missing = sys_get_temp_dir() . '/rnd-missing-' . getmypid() . '-' . bin2hex(random_bytes(4)) . '.sqlite';
$preflight = rcr_run($root . '/bin/rnd-strict-preflight.php', ['--json'], 'sqlite:' . $missing);
rcr_check('缺失 SQLite 文件预检 exit 2', $preflight['code'] === 2 && !is_file($missing), $preflight['out']);

$corrupt = sys_get_temp_dir() . '/rnd-corrupt-' . getmypid() . '-' . bin2hex(random_bytes(4)) . '.sqlite';
file_put_contents($corrupt, 'not a sqlite database');
$headInit = rcr_run($root . '/bin/rnd-event-head-init.php', ['--json'], 'sqlite:' . $corrupt);
rcr_check('坏库 head-init 非 0 退出', $headInit['code'] !== 0 && !str_contains($headInit['out'], 'Internal Server Error'), $headInit['out']);
@unlink($corrupt);
@unlink($missing);

echo PHP_EOL . 'rnd-cli-robustness 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
