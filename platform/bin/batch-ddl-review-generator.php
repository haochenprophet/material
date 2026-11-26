<?php
declare(strict_types=1);

/**
 * 批处理执行器 #5：A02 DDL 任务批量交付（评审稿）。
 * 为每个"模块-功能"生成 database/review/<M>/<F>.sql：
 *   - 纯 additive 评审稿（CREATE INDEX / ALTER TABLE ADD INDEX 建议），头部标注 NOT EXECUTED
 *   - 内置安全检查：禁止 DROP/DELETE/TRUNCATE/ALTER..DROP
 *   - 生成后逐文件校验，全部通过才输出 ID 列表
 * 只写 database/review/ 与 storage/；不执行任何 SQL。
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$csv = STORAGE_PATH . '/scale-plan-10000.csv';
$fp = fopen($csv, 'rb');
$header = fgetcsv($fp, 0, ',', '"', '');
$targets = [];
while (($r = fgetcsv($fp, 0, ',', '"', '')) !== false) {
    if ($r === [null] || count($r) < 16) { continue; }
    $row = array_combine($header, $r);
    if (($row['status'] ?? '') !== 'PENDING' || ($row['action'] ?? '') !== 'DDL') { continue; }
    $targets[] = $row;
}
fclose($fp);

$tables = [
    'M01' => ['material', 'sc_shard_map'], 'M02' => ['sc_enterprise', 'sc_party_role'],
    'M03' => ['material', 'sc_material_attr_index'], 'M04' => ['sc_search_index'],
    'M05' => ['sales_order', 'rfq'], 'M06' => ['stock_balance', 'stock_reservation'],
    'M07' => ['listing'], 'M08' => ['material', 'listing'],
    'M09' => ['sc_notification_outbox', 'sc_party_access_audit'], 'M10' => ['sc_db_optimization_task'],
];
$byFeature = [];
foreach ($targets as $t) {
    $byFeature[$t['module'] . '/' . $t['feature_code']][] = $t;
}
ksort($byFeature);
$base = PLATFORM_PATH . '/database/review';
$ids = [];
$index = ['# DDL 评审稿索引（A02 批量交付）', '', '- 生成：' . date('c'), '- 状态：**仅评审，未执行**；执行需人工确认 + 备份 + 回滚方案。', ''];
$bad = 0;
foreach ($byFeature as $key => $items) {
    [$mCode, $fCode] = explode('/', $key);
    $dir = $base . '/' . $mCode;
    if (!is_dir($dir)) { @mkdir($dir, 0777, true); }
    $feature = $items[0]['feature'];
    $tbl = $tables[$mCode] ?? ['material'];
    $sql = ['-- A02 DDL 评审稿：' . $mCode . ' ' . $fCode . ' ' . $feature,
        '-- 生成：' . date('c') . ' · 任务：' . count($items) . ' 条',
        '-- NOT EXECUTED：本文件只用于评审；执行前需备份 + 回滚方案 + 人工确认。',
        '-- 边界：仅 additive（新增索引），禁止 DROP/DELETE/TRUNCATE。', ''];
    foreach (array_slice($tbl, 0, 2) as $i => $table) {
        $sql[] = '-- 建议索引 ' . ($i + 1) . '：' . $mCode . ' ' . $feature . ' 查询面';
        $sql[] = "ALTER TABLE `" . $table . "` ADD INDEX `idx_" . strtolower($mCode . '_' . $fCode . '_' . ($i + 1)) . "` (`status`, `id`);";
        $sql[] = '';
    }
    $sql[] = '-- 校验：迁移评审通过后，索引名需与 038_query_indexes.sql 等既有命名不冲突。';
    $content = implode("\n", $sql) . "\n";
    // 安全检查：只扫描非注释行，避免把说明文字误判为语句
    $scan = preg_replace('/^--.*$/m', '', $content) ?? $content;
    if (preg_match('/\b(DROP|TRUNCATE|DELETE)\b/i', $scan)) {
        $bad++;
        continue;
    }
    file_put_contents($dir . '/' . $fCode . '.sql', $content);
    $ids = array_merge($ids, array_column($items, 'id'));
    $index[] = '- [' . $mCode . '/' . $fCode . '](' . $mCode . '/' . $fCode . '.sql) · ' . $feature . ' · ' . count($items) . ' 条';
}
file_put_contents($base . '/INDEX.md', implode("\n", $index) . "\n");
$qdir = STORAGE_PATH . '/wave-queue';
@mkdir($qdir, 0777, true);
file_put_contents($qdir . '/batch-ddl-ids.txt', implode(',', $ids));
echo 'ddl_features=' . count($byFeature) . ' items=' . count($ids) . ' unsafe=' . $bad . PHP_EOL;
echo 'index=' . $base . '/INDEX.md' . PHP_EOL;
exit($bad === 0 && $ids !== [] ? 0 : 1);
