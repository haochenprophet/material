<?php
declare(strict_types=1);
/** 链头初始化 CLI：检查/回填 SQLite 夹具（子进程执行，不改生产库）。 */
$root = dirname(__DIR__);
$pass = 0;
$fail = 0;
function rehi_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}
function rehi_run(string $script, array $args, string $dsn): array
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

$file = sys_get_temp_dir() . '/rnd-head-init-' . getmypid() . '-' . bin2hex(random_bytes(4)) . '.sqlite';
try {
    $pdo = new PDO('sqlite:' . $file);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("CREATE TABLE sc_rnd_excellence_event (id INTEGER PRIMARY KEY AUTOINCREMENT, program_id INTEGER NOT NULL DEFAULT 0, entity_type TEXT NOT NULL DEFAULT '', entity_id INTEGER NOT NULL DEFAULT 0, action TEXT NOT NULL DEFAULT '', actor TEXT NOT NULL DEFAULT '', payload_json TEXT NOT NULL DEFAULT '{}', prev_hash TEXT NOT NULL DEFAULT '', row_hash TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL)");
    $pdo->exec("CREATE TABLE sc_rnd_excellence_event_head (chain_name TEXT PRIMARY KEY, last_hash TEXT NOT NULL DEFAULT '', updated_at TEXT NOT NULL)");
    $hash = str_repeat('a', 64);
    $pdo->prepare("INSERT INTO sc_rnd_excellence_event(program_id,entity_type,entity_id,action,actor,payload_json,prev_hash,row_hash,created_at) VALUES(0,'program',1,'test','QA','{}',?,?,?)")->execute([str_repeat('0', 64), $hash, date('Y-m-d H:i:s')]);

    $check = rehi_run($root . '/bin/rnd-event-head-init.php', ['--json'], 'sqlite:' . $file);
    $checkJson = json_decode($check['out'], true);
    rehi_check('只读检查发现需回填', $check['code'] === 1 && is_array($checkJson) && ($checkJson['needs_apply'] ?? false) === true, $check['out']);

    $refuse = rehi_run($root . '/bin/rnd-event-head-init.php', ['--apply'], 'sqlite:' . $file);
    rehi_check('--apply 缺少 --yes 拒绝', $refuse['code'] === 2 && str_contains($refuse['out'], 'REFUSED'));

    $apply = rehi_run($root . '/bin/rnd-event-head-init.php', ['--json', '--apply', '--yes'], 'sqlite:' . $file);
    $applyJson = json_decode($apply['out'], true);
    $head = (string) $pdo->query("SELECT last_hash FROM sc_rnd_excellence_event_head WHERE chain_name='rnd_excellence'")->fetchColumn();
    rehi_check('回填链头到末条 row_hash', $apply['code'] === 0 && ($applyJson['applied'] ?? false) === true && $head === $hash);

    $again = rehi_run($root . '/bin/rnd-event-head-init.php', ['--json'], 'sqlite:' . $file);
    $againJson = json_decode($again['out'], true);
    rehi_check('再次检查幂等无需回填', $again['code'] === 0 && ($againJson['needs_apply'] ?? true) === false);

    $src = (string) file_get_contents($root . '/bin/rnd-event-head-init.php');
    rehi_check('脚本无删除语句且写操作需确认', preg_match('/\b(DELETE|DROP|TRUNCATE)\b/i', $src) !== 1 && str_contains($src, '--apply') && str_contains($src, '--yes'));
} finally {
    @unlink($file);
}

echo PHP_EOL . 'rnd-event-head-init 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
