<?php
declare(strict_types=1);
/** healthcheck SQLite 行为测试：链头一致 PASS；链头篡改 FAIL（不连生产库）。 */
$root = dirname(__DIR__);
$pass = 0;
$fail = 0;
function rhce_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}
function rhce_run(string $dsn): array
{
    putenv('DB_DSN=' . $dsn);
    putenv('DB_USER=demo');
    putenv('DB_PASS=demo');
    $out = [];
    $code = 0;
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($GLOBALS['root'] . '/bin/rnd-excellence-healthcheck.php') . ' --json 2>&1', $out, $code);
    return ['code' => $code, 'json' => json_decode(implode("\n", $out), true), 'raw' => implode("\n", $out)];
}

$file = sys_get_temp_dir() . '/rnd-healthcheck-' . getmypid() . '-' . bin2hex(random_bytes(4)) . '.sqlite';
try {
    $pdo = new PDO('sqlite:' . $file);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("CREATE TABLE sc_rnd_excellence_assessment (id INTEGER PRIMARY KEY AUTOINCREMENT, program_id INTEGER NOT NULL UNIQUE, secrecy TEXT, dri_json TEXT, hardware_json TEXT, claims_json TEXT, updated_at TEXT)");
    $pdo->exec("CREATE TABLE sc_rnd_excellence_focus (id INTEGER PRIMARY KEY AUTOINCREMENT, program_id INTEGER)");
    $pdo->exec("CREATE TABLE sc_rnd_excellence_review (id INTEGER PRIMARY KEY AUTOINCREMENT, program_id INTEGER)");
    $pdo->exec("CREATE TABLE sc_rnd_excellence_event (id INTEGER PRIMARY KEY AUTOINCREMENT, program_id INTEGER NOT NULL DEFAULT 0, entity_type TEXT NOT NULL DEFAULT '', entity_id INTEGER NOT NULL DEFAULT 0, action TEXT NOT NULL DEFAULT '', actor TEXT NOT NULL DEFAULT '', payload_json TEXT NOT NULL DEFAULT '{}', prev_hash TEXT NOT NULL DEFAULT '', row_hash TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL)");
    $pdo->exec("CREATE TABLE sc_rnd_excellence_event_head (chain_name TEXT PRIMARY KEY, last_hash TEXT NOT NULL DEFAULT '', updated_at TEXT NOT NULL)");
    $genesis = str_repeat('0', 64);
    $pdo->prepare("INSERT INTO sc_rnd_excellence_event_head(chain_name,last_hash,updated_at) VALUES('rnd_excellence',?,?)")->execute([$genesis, date('Y-m-d H:i:s')]);

    $okRun = rhce_run('sqlite:' . $file);
    rhce_check('healthcheck 一致链头 exit 0', $okRun['code'] === 0 && ($okRun['json']['ok'] ?? false) === true, $okRun['raw']);
    rhce_check('链头 PASS 检查出现', is_array($okRun['json']) && str_contains(implode("\n", (array) ($okRun['json']['checks'] ?? [])), '链头'));

    $pdo->exec("UPDATE sc_rnd_excellence_event_head SET last_hash='" . str_repeat('f', 64) . "' WHERE chain_name='rnd_excellence'");
    $badRun = rhce_run('sqlite:' . $file);
    rhce_check('healthcheck 篡改链头 exit 1 且 fail>0', $badRun['code'] === 1 && (int) ($badRun['json']['fail'] ?? 0) > 0);
} finally {
    @unlink($file);
}

echo PHP_EOL . 'rnd-excellence-healthcheck-e2e 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
