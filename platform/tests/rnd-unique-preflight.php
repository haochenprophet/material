<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function rup_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}
function rup_run(string $dsn): array
{
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/bin/rnd-unique-preflight.php') . ' --json 2>&1';
    $env = ['DB_DSN' => $dsn, 'DB_USER' => 'demo', 'DB_PASS' => 'demo'];
    $out = [];
    $code = 0;
    exec('set DB_DSN=' . $dsn . '&& set DB_USER=demo&& set DB_PASS=demo&& ' . $cmd, $out, $code);
    return ['code' => $code, 'json' => json_decode(implode("\n", $out), true)];
}
$file = sys_get_temp_dir() . '/rnd-unique-' . getmypid() . '.sqlite';
@unlink($file);
$pdo = new PDO('sqlite:' . $file);
$pdo->exec('CREATE TABLE sc_rnd_program (id INTEGER PRIMARY KEY AUTOINCREMENT, program_no TEXT, project_id INTEGER)');
$pdo->exec("INSERT INTO sc_rnd_program(program_no,project_id) VALUES('P1',7),('P2',7),('P3',0)");
$dup = rup_run('sqlite:' . $file);
rup_check('重复 project_id 检测 exit 1', $dup['code'] === 1 && ($dup['json']['ok'] ?? true) === false
    && ($dup['json']['duplicates'][0]['project_id'] ?? 0) === 7, (string) ($dup['json']['duplicates'][0]['count'] ?? ''));
$pdo->exec("UPDATE sc_rnd_program SET project_id=9 WHERE program_no='P2'");
$clean = rup_run('sqlite:' . $file);
rup_check('无重复 exit 0', $clean['code'] === 0 && ($clean['json']['ok'] ?? false) === true);
@unlink($file);
$src = (string) file_get_contents(PLATFORM_PATH . '/bin/rnd-unique-preflight.php');
rup_check('只读无写库', preg_match('/->(?:exec|query)\(/i', $src) === 1 && !str_contains($src, 'INSERT'));

echo PHP_EOL . 'rnd-unique-preflight 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
