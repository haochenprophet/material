<?php
declare(strict_types=1);
/**
 * 搜索索引只读体检：判断 sc_search_index / FULLTEXT / 源表是否具备回填条件。
 * 不执行 DDL/DML/删除；输出建议 SQL 供人工评审。
 *   php platform/bin/search-index-doctor.php [--json]
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$json = in_array('--json', $argv, true);
if (!Database::configured()) {
    $out = ['ok' => false, 'status' => 'db_unconfigured', 'notes' => '数据库未配置'];
    echo $json ? json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL : 'SKIP: 数据库未配置' . PHP_EOL;
    exit(0);
}
$pdo = Database::pdo();
$driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
$tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
$out = ['ok' => true, 'driver' => $driver, 'tables' => [], 'fulltext' => false, 'row_count' => 0, 'sources' => [], 'suggested_ddl' => [], 'notes' => []];
if (!in_array('sc_search_event', $tables, true)) {
    $out['notes'][] = 'sc_search_event 不存在：搜索埋点/零结果分析将降级为空数据';
}

if (!in_array('sc_search_index', $tables, true)) {
    $out['ok'] = false;
    $out['notes'][] = 'sc_search_index 不存在';
} else {
    $indexes = $pdo->query('SHOW INDEX FROM sc_search_index')->fetchAll(PDO::FETCH_ASSOC);
    $columns = [];
    foreach ($indexes as $idx) {
        $columns[$idx['Key_name']][] = $idx['Column_name'];
        if (($idx['Index_type'] ?? '') === 'FULLTEXT') { $out['fulltext'] = true; }
    }
    $out['indexes'] = array_map(static fn(array $cols): array => array_values(array_unique($cols)), $columns);
    $out['row_count'] = (int) $pdo->query('SELECT COUNT(*) FROM sc_search_index')->fetchColumn();
    if (!$out['fulltext']) {
        $out['suggested_ddl'][] = 'ALTER TABLE sc_search_index ADD FULLTEXT INDEX ft_search_doc (title, body, tags) WITH PARSER ngram;';
        $out['notes'][] = '缺少 FULLTEXT，建议先执行 083 评审稿';
    }
}
foreach (['listing', 'material', 'sc_enterprise'] as $table) {
    if (!in_array($table, $tables, true)) { $out['sources'][$table] = 'MISSING'; continue; }
    try {
        if ($table === 'listing') {
            $count = (int) $pdo->query("SELECT COUNT(*) FROM listing WHERE status='listed' AND deleted_at IS NULL AND (expires_at IS NULL OR expires_at > CURRENT_TIMESTAMP)")->fetchColumn();
        } elseif ($table === 'material') {
            $count = (int) $pdo->query('SELECT COUNT(*) FROM material WHERE deleted_at IS NULL')->fetchColumn();
        } else {
            $count = (int) $pdo->query("SELECT COUNT(*) FROM sc_enterprise WHERE status='active'")->fetchColumn();
        }
        $out['sources'][$table] = $count;
    } catch (Throwable $e) {
        $out['sources'][$table] = 'ERR';
        $out['notes'][] = $table . ': ' . $e->getMessage();
    }
}
if ($out['row_count'] === 0) {
    $out['suggested_ddl'][] = 'php platform/bin/search-index-backfill.php --execute（先完成 DDL 评审并设置 ALLOW_SEARCH_INDEX_BACKFILL=1）';
    $out['notes'][] = '索引为空，搜索目前主要依赖实时多源召回';
}
$out['status'] = $out['fulltext'] && $out['row_count'] > 0 ? 'ready' : 'needs_review';
$dir = STORAGE_PATH . '/audit';
if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
file_put_contents($dir . '/search-index-doctor-latest.json', json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL);
if ($json) { echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL; exit(0); }
echo 'search index doctor · status=' . $out['status'] . PHP_EOL;
echo 'fulltext=' . ($out['fulltext'] ? 'yes' : 'no') . ' rows=' . $out['row_count'] . PHP_EOL;
foreach ($out['sources'] as $k => $v) { echo 'source ' . $k . '=' . $v . PHP_EOL; }
foreach ($out['notes'] as $n) { echo 'note: ' . $n . PHP_EOL; }
echo 'report: ' . $dir . '/search-index-doctor-latest.json' . PHP_EOL;
exit(0);
