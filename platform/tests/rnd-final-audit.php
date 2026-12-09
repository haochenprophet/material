<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function rfa_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}
$cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(PLATFORM_PATH . '/bin/rnd-final-audit.php') . ' --json 2>&1';
$out = [];
$code = 0;
exec($cmd, $out, $code);
$result = json_decode(implode("\n", $out), true);
rfa_check('final audit 输出 JSON', $code === 0 && is_array($result) && ($result['ok'] ?? false) === true);
rfa_check('包含 manifest/需求/F3/哈希', is_array($result)
    && (int) ($result['manifest_files'] ?? 0) > 1000
    && (int) ($result['requirements'] ?? 0) > 200
    && isset($result['f3'], $result['hashes']['router']));
rfa_check('需求连续且 F3 明细可读', is_array($result)
    && ($result['requirements_continuous'] ?? false) === true
    && count($result['f3_decisions'] ?? []) === 4);
rfa_check('只读无写库/删除', preg_match('/INSERT|UPDATE|DELETE|DROP/i', (string) file_get_contents(PLATFORM_PATH . '/bin/rnd-final-audit.php')) !== 1);

echo PHP_EOL . 'rnd-final-audit 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
