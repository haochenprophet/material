<?php
declare(strict_types=1);
/** strict 预扫 CLI SQLite 行为测试：无映射 NPI 被列出；--status 输出有效值。 */
$root = dirname(__DIR__);
$pass = 0;
$fail = 0;
function rsse_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}
function rsse_run(string $script, array $args, string $dsn): array
{
    putenv('DB_DSN=' . $dsn);
    putenv('DB_USER=demo');
    putenv('DB_PASS=demo');
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script);
    foreach ($args as $arg) { $cmd .= ' ' . escapeshellarg($arg); }
    $out = [];
    $code = 0;
    exec($cmd . ' 2>&1', $out, $code);
    return ['code' => $code, 'json' => json_decode(implode("\n", $out), true), 'raw' => implode("\n", $out)];
}

$file = sys_get_temp_dir() . '/rnd-strict-scan-' . getmypid() . '-' . bin2hex(random_bytes(4)) . '.sqlite';
try {
    $pdo = new PDO('sqlite:' . $file);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("CREATE TABLE sc_laptop_npi_program (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL DEFAULT '', project_id INTEGER NULL, status TEXT NOT NULL DEFAULT 'active', current_stage TEXT NOT NULL DEFAULT '')");
    $pdo->prepare("INSERT INTO sc_laptop_npi_program(name,project_id,status,current_stage) VALUES(?,?,?,?)")->execute(['No map NPI', 0, 'active', 'strategy']);

    $scan = rsse_run($root . '/bin/rnd-gate-strict-scan.php', ['--json'], 'sqlite:' . $file);
    rsse_check('预扫退出 0 且 ok=true', $scan['code'] === 0 && ($scan['json']['ok'] ?? false) === true, $scan['raw']);
    rsse_check('无映射程序被列出', ($scan['json']['scanned'] ?? 0) === 1 && ($scan['json']['blocked'] ?? 0) === 1
        && in_array('rnd_mapping_missing', (array) ($scan['json']['items'][0]['blockers'] ?? []), true));

    $status = rsse_run($root . '/bin/rnd-gate-strict-scan.php', ['--status', '--json'], 'sqlite:' . $file);
    rsse_check('--status 输出 strict/env/sapi', $status['code'] === 0 && array_key_exists('strict', (array) $status['json'])
        && array_key_exists('env_value', (array) $status['json']) && array_key_exists('sapi', (array) $status['json']));

    $src = (string) file_get_contents($root . '/bin/rnd-gate-strict-scan.php');
    rsse_check('预扫脚本只读无删除', preg_match('/\b(DELETE|DROP|TRUNCATE)\b/i', $src) !== 1);
} finally {
    @unlink($file);
}

echo PHP_EOL . 'rnd-gate-strict-scan-e2e 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
