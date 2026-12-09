<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function rms_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}
$cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(PLATFORM_PATH . '/bin/rnd-migration-safety.php') . ' --json 2>&1';
$out = [];
$code = 0;
exec($cmd, $out, $code);
$result = json_decode(implode("\n", $out), true);
rms_check('迁移安全扫描可运行', $code === 0 && is_array($result) && ($result['ok'] ?? false) === true);
rms_check('覆盖 R&D 迁移文件', is_array($result) && ($result['files'] ?? 0) >= 8, (string) ($result['files'] ?? 0));
rms_check('无破坏性语句', is_array($result) && ($result['failed'] ?? -1) === 0);
$src = (string) file_get_contents(PLATFORM_PATH . '/bin/rnd-migration-safety.php');
rms_check('只读无写库', preg_match('/->(?:exec|query)\(|new PDO|file_put_contents/i', $src) !== 1);

echo PHP_EOL . 'rnd-migration-safety 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
