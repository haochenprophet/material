<?php
declare(strict_types=1);
/** strict 预检 CLI 的 SQLite 行为测试：链头一致通过；链头篡改阻断。 */
$root = dirname(__DIR__);
$pass = 0;
$fail = 0;
function rspe_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}
function rspe_run(string $script, string $dsn): array
{
    putenv('DB_DSN=' . $dsn);
    putenv('DB_USER=demo');
    putenv('DB_PASS=demo');
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' --json 2>&1';
    $out = [];
    $code = 0;
    exec($cmd, $out, $code);
    return ['code' => $code, 'json' => json_decode(implode("\n", $out), true), 'raw' => implode("\n", $out)];
}

$file = sys_get_temp_dir() . '/rnd-preflight-' . getmypid() . '-' . bin2hex(random_bytes(4)) . '.sqlite';
try {
    $pdo = new PDO('sqlite:' . $file);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("CREATE TABLE sc_rnd_excellence_event (id INTEGER PRIMARY KEY AUTOINCREMENT, program_id INTEGER NOT NULL DEFAULT 0, entity_type TEXT NOT NULL DEFAULT '', entity_id INTEGER NOT NULL DEFAULT 0, action TEXT NOT NULL DEFAULT '', actor TEXT NOT NULL DEFAULT '', payload_json TEXT NOT NULL DEFAULT '{}', prev_hash TEXT NOT NULL DEFAULT '', row_hash TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL)");
    $pdo->exec("CREATE TABLE sc_rnd_excellence_event_head (chain_name TEXT PRIMARY KEY, last_hash TEXT NOT NULL DEFAULT '', updated_at TEXT NOT NULL)");
    $pdo->exec("CREATE TABLE sc_laptop_npi_program (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL DEFAULT '', project_id INTEGER NULL, status TEXT NOT NULL DEFAULT 'active', current_stage TEXT NOT NULL DEFAULT '')");
    $genesis = str_repeat('0', 64);
    $pdo->prepare("INSERT INTO sc_rnd_excellence_event_head(chain_name,last_hash,updated_at) VALUES('rnd_excellence',?,?)")->execute([$genesis, date('Y-m-d H:i:s')]);

    $okRun = rspe_run($root . '/bin/rnd-strict-preflight.php', 'sqlite:' . $file);
    rspe_check('预检正常退出且 ok=true', $okRun['code'] === 0 && ($okRun['json']['ok'] ?? false) === true, $okRun['raw']);
    rspe_check('预检包含链/链头 PASS', is_array($okRun['json']) && in_array('event_chain', array_column($okRun['json']['checks'] ?? [], 'name'), true)
        && in_array('event_head', array_column($okRun['json']['checks'] ?? [], 'name'), true));

    $pdo->exec("UPDATE sc_rnd_excellence_event_head SET last_hash='" . str_repeat('f', 64) . "' WHERE chain_name='rnd_excellence'");
    $badRun = rspe_run($root . '/bin/rnd-strict-preflight.php', 'sqlite:' . $file);
    rspe_check('链头篡改时预检 exit 1 且 ok=false', $badRun['code'] === 1 && ($badRun['json']['ok'] ?? true) === false);

    $src = (string) file_get_contents($root . '/bin/rnd-strict-preflight.php');
    rspe_check('预检脚本只读无删除', preg_match('/\b(DELETE|DROP|TRUNCATE)\b/i', $src) !== 1);
} finally {
    @unlink($file);
}

echo PHP_EOL . 'rnd-strict-preflight-e2e 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
