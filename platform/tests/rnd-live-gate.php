<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function rlg_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}
$cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(PLATFORM_PATH . '/bin/rnd-live-gate.php') . ' --json 2>&1';
$out = [];
$code = 0;
exec($cmd, $out, $code);
$result = json_decode(implode("\n", $out), true);
rlg_check('live gate 可执行并输出 JSON', is_array($result) && isset($result['checks']));
rlg_check('五项 live 检查', is_array($result) && count($result['checks'] ?? []) === 5
    && isset($result['checks']['healthcheck'], $result['checks']['strict_preflight'], $result['checks']['live_smoke'], $result['checks']['f3_status'], $result['checks']['window_report']));
if (!Database::configured()) {
    rlg_check('无 DB 时 UNVERIFIED/exit1', $code === 1 && ($result['db_configured'] ?? true) === false
        && ($result['ok'] ?? true) === false && str_contains((string) ($result['checks']['live_smoke']['detail'] ?? ''), 'UNVERIFIED'));
} else {
    rlg_check('有 DB 时四检查均通过', $code === 0 && ($result['ok'] ?? false) === true);
}
$src = (string) file_get_contents(PLATFORM_PATH . '/bin/rnd-live-gate.php');
rlg_check('只读无写库/删除', preg_match('/INSERT|UPDATE|DELETE|DROP|->exec\(/i', $src) !== 1);
$release = (string) file_get_contents(PLATFORM_PATH . '/bin/release-check.php');
rlg_check('release-check 可选 live gate 接线', str_contains($release, "'RND_LIVE_DB'") && str_contains($release, "rnd_live_gate"));

echo PHP_EOL . 'rnd-live-gate 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
