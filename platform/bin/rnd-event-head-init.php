<?php
declare(strict_types=1);
/** 链头初始化/回填（幂等）：默认只读检查；--apply --yes 才写链头行。不删除任何数据。 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}
putenv('DSH_CLI_STRICT_EXIT=1');
require dirname(__DIR__) . '/app/bootstrap.php';

$json = in_array('--json', $argv ?? [], true);
$apply = in_array('--apply', $argv ?? [], true);
$yes = in_array('--yes', $argv ?? [], true);
if ($apply && !$yes) {
    echo 'REFUSED  --apply requires --yes' . PHP_EOL;
    exit(2);
}
$genesis = str_repeat('0', 64);
$chain = 'rnd_excellence';
try {
    Database::assertSqliteFileExists();
    $pdo = Database::pdo();
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
} catch (Throwable $e) {
    echo ($json ? json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_SLASHES) : 'ERROR ' . $e->getMessage()) . PHP_EOL;
    exit(2);
}
$tableExists = static function (PDO $pdo, string $table, string $driver): bool {
    $stmt = $driver === 'sqlite'
        ? $pdo->prepare("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name=?")
        : $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');
    $stmt->execute([$table]);
    return (int) $stmt->fetchColumn() > 0;
};
foreach (['sc_rnd_excellence_event', 'sc_rnd_excellence_event_head'] as $table) {
    if (!$tableExists($pdo, $table, $driver)) {
        echo ($json ? json_encode(['ok' => false, 'error' => 'missing_table:' . $table], JSON_UNESCAPED_SLASHES) : 'ERROR missing table ' . $table) . PHP_EOL;
        exit(1);
    }
}
$eventCount = (int) $pdo->query('SELECT COUNT(*) FROM sc_rnd_excellence_event')->fetchColumn();
$lastRowHash = (string) ($pdo->query('SELECT row_hash FROM sc_rnd_excellence_event ORDER BY id DESC LIMIT 1')->fetchColumn() ?: '');
$headHash = (string) ($pdo->query("SELECT last_hash FROM sc_rnd_excellence_event_head WHERE chain_name='{$chain}'")->fetchColumn() ?: '');
$desired = $eventCount > 0 ? $lastRowHash : $genesis;
if ($eventCount > 0 && $lastRowHash === '') {
    echo ($json ? json_encode(['ok' => false, 'error' => 'legacy_last_row_empty', 'events' => $eventCount], JSON_UNESCAPED_SLASHES) : 'ERROR legacy last row empty') . PHP_EOL;
    exit(1);
}
$out = ['ok' => true, 'events' => $eventCount, 'head_hash' => $headHash, 'desired_hash' => $desired, 'needs_apply' => $headHash !== $desired, 'applied' => false];
if ($out['needs_apply'] && $apply) {
    $sql = $driver === 'sqlite'
        ? "INSERT INTO sc_rnd_excellence_event_head(chain_name,last_hash,updated_at) VALUES(?,?,?) ON CONFLICT(chain_name) DO UPDATE SET last_hash=excluded.last_hash,updated_at=excluded.updated_at"
        : 'INSERT INTO sc_rnd_excellence_event_head(chain_name,last_hash,updated_at) VALUES(?,?,?) ON DUPLICATE KEY UPDATE last_hash=VALUES(last_hash),updated_at=VALUES(updated_at)';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$chain, $desired, date('Y-m-d H:i:s')]);
    $out['applied'] = true;
    $headStmt = $pdo->prepare("SELECT last_hash FROM sc_rnd_excellence_event_head WHERE chain_name=?");
    $headStmt->execute([$chain]);
    $out['head_hash'] = (string) $headStmt->fetchColumn();
    $out['ok'] = $out['head_hash'] === $desired;
}
echo ($json ? json_encode($out, JSON_UNESCAPED_SLASHES) : ('events=' . $out['events'] . ' head=' . ($out['head_hash'] === '' ? '(none)' : substr($out['head_hash'], 0, 12)) . ' desired=' . substr($desired, 0, 12) . ' needs_apply=' . ($out['needs_apply'] ? '1' : '0') . ' applied=' . ($out['applied'] ? '1' : '0'))) . PHP_EOL;
exit(($out['ok'] && (!$out['needs_apply'] || $out['applied'])) ? 0 : 1);
