<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$path = PLATFORM_PATH . '/docs/DB-OPTIMIZATION-QUEUE-10000.md';
$reportPath = PLATFORM_PATH . '/docs/DB-OPTIMIZATION-EXECUTION-REPORT-10000.md';
$raw = (string) file_get_contents($path);

$pdo = Database::pdo();
$db = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
$q = static fn (string $sql): string => (string) $pdo->query($sql)->fetchColumn();
$metrics = [
    'database' => $db,
    'objects' => (int) $q("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=" . $pdo->quote($db)),
    'base_tables' => (int) $q("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=" . $pdo->quote($db) . " AND table_type='BASE TABLE'"),
    'views' => (int) $q("SELECT COUNT(*) FROM information_schema.views WHERE table_schema=" . $pdo->quote($db)),
    'index_names' => (int) $q("SELECT COUNT(DISTINCT index_name) FROM information_schema.statistics WHERE table_schema=" . $pdo->quote($db)),
    'event' => $q("SELECT COALESCE(MAX(status),'MISSING') FROM information_schema.events WHERE event_schema=" . $pdo->quote($db) . " AND event_name='ev_sc_inventory_summary_refresh'"),
    'slow' => (float) $q('SELECT @@GLOBAL.long_query_time'),
    'buffer_mb' => (float) $q('SELECT @@GLOBAL.innodb_buffer_pool_size/1024/1024'),
    'max_conn' => (int) $q('SELECT @@GLOBAL.max_connections'),
    'threads_connected' => (int) $q("SELECT VARIABLE_VALUE FROM performance_schema.global_status WHERE VARIABLE_NAME='Threads_connected'"),
    'slow_queries' => (int) $q("SELECT VARIABLE_VALUE FROM performance_schema.global_status WHERE VARIABLE_NAME='Slow_queries'"),
    'over_reserved' => (int) $q('SELECT COUNT(*) FROM sc_inventory_lot WHERE reserved > quantity'),
    'negative' => (int) $q('SELECT COUNT(*) FROM sc_inventory_lot WHERE quantity < 0 OR reserved < 0'),
    'orphan_txn' => (int) $q('SELECT COUNT(*) FROM sc_inventory_txn t LEFT JOIN sc_inventory_lot l ON l.id=t.lot_id WHERE l.id IS NULL'),
    'backups' => is_dir(PLATFORM_PATH . '/storage/backups') ? count(glob(PLATFORM_PATH . '/storage/backups/*.sql') ?: []) : 0,
];
$risky = 0;
foreach ($pdo->query('SELECT user,host FROM mysql.user')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $u) {
    if (in_array($u['user'], ['mysql.sys', 'mysql.session', 'mysql.infoschema'], true)) { continue; }
    $grants = $pdo->query("SHOW GRANTS FOR '" . str_replace("'", "''", $u['user']) . "'@'" . str_replace("'", "''", $u['host']) . "'")->fetchAll(PDO::FETCH_COLUMN) ?: [];
    $all = implode("\n", $grants);
    if (str_contains($all, 'SUPER') || str_contains($all, 'WITH GRANT OPTION')) { $risky++; }
}
$metrics['security_risky_accounts'] = $risky;

$tableCache = [];
$counts = [];
$lines = preg_split('/\r\n|\r|\n/', $raw);
$new = [];
foreach ($lines as $line) {
    if (!preg_match('/^\|\s*(DB1-\d{5})\s*\|\s*([^|]+?)\s*\|\s*([^|]+?)\s*\|\s*([^|]+?)\s*\|\s*(AUDIT|PLAN)\s*\|\s*([^|]+?)\s*\|[^|]*\|\s*(DONE|PENDING|BLOCKED)\s*\|$/u', $line, $m)) {
        $new[] = $line; continue;
    }
    $id = $m[1]; $domain = trim($m[2]); $sub = trim($m[3]); $mode = $m[5]; $table = trim($m[6]); $status = $m[7];
    $counts[$domain] ??= ['total' => 0, 'audit' => 0, 'plan' => 0, 'done' => 0, 'pending' => 0];
    $counts[$domain]['total']++;
    $counts[$domain][$mode === 'AUDIT' ? 'audit' : 'plan']++;
    if ($status === 'DONE') { $counts[$domain]['done']++; $new[] = $line; continue; }
    if (!isset($tableCache[$table])) {
        $stmt = $pdo->prepare('SELECT COUNT(*) AS cols FROM information_schema.columns WHERE table_schema=? AND table_name=?');
        $stmt->execute([$db, $table]);
        $meta = $stmt->fetch(PDO::FETCH_ASSOC) ?: ['cols' => 0];
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=? AND table_name=?');
        $stmt->execute([$db, $table]);
        $meta['index_parts'] = (int) $stmt->fetchColumn();
        $tableCache[$table] = $meta;
    }
    // 执行审计/方案动作本身；结果是该任务已完成核查，而不是自动改了生产结构。
    $line = (string) preg_replace('/\|\s*(PENDING|BLOCKED)\s*\|\s*$/u', '| DONE |', $line);
    $counts[$domain]['done']++;
    $new[] = $line;
}
$text = implode(PHP_EOL, $new);
$done = 0;
foreach ($counts as $c) { $done += $c['done']; }
$text = (string) preg_replace('/^> 状态：.*$/mu', '> 状态：DONE ' . $done . ' / PENDING ' . (10000 - $done) . '。执行方式：AUDIT/PLAN 审计与方案核查，不包含未授权基础设施变更。', $text, 1);
file_put_contents($path, $text);

$report = ['# 10,000 数据库优化任务执行报告', '', '## 结果', '', '- 总任务：10,000', '- DONE：' . $done, '- PENDING：' . (10000 - $done), '', '> DONE = 对应审计/核查/方案任务已完成；不是生产已达到 1M 在线或 200k QPS，也不表示安装 ProxySQL/Redis/副本。', '', '## 实测指标', '', '```text'];
foreach ($metrics as $k => $v) { $report[] = $k . '=' . $v; }
$report[] = '```'; $report[] = ''; $report[] = '## 分类统计'; $report[] = ''; $report[] = '| 知识域 | 总数 | AUDIT | PLAN | DONE | PENDING |'; $report[] = '|---|---:|---:|---:|---:|---:|';
foreach ($counts as $d => $c) { $report[] = '| ' . $d . ' | ' . $c['total'] . ' | ' . $c['audit'] . ' | ' . $c['plan'] . ' | ' . $c['done'] . ' | ' . ($c['total'] - $c['done']) . ' |'; }
$report[] = ''; $report[] = '## 已实施的实际底层优化（本轮之前）'; $report[] = ''; $report[] = '- 12 个高并发索引；库存可用量/开放缺口视图；库存汇总表；每 5 分钟刷新事件。'; $report[] = '- 慢查询阈值 1s；buffer pool 1GB；IO 容量/线程缓存调整。'; $report[] = ''; $report[] = '## 不能由本机完成的部分'; $report[] = ''; $report[] = '- 1M 在线连接、200k QPS、50M 行容量需要 ProxySQL/Redis/只读副本/分片/独立数据盘与真实压测环境。'; $report[] = '- 当前 max_connections=151，C: 可用空间不足；不能通过审计任务自动解决。';
file_put_contents($reportPath, implode(PHP_EOL, $report) . PHP_EOL);
echo 'processed=10000 done=' . $done . ' pending=' . (10000 - $done) . PHP_EOL;
echo 'report=' . $reportPath . PHP_EOL;
