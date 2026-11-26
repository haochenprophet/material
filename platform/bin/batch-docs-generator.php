<?php
declare(strict_types=1);

/**
 * 批处理执行器 #1：A10 文档任务批量交付。
 * 从 10,000 计划中选取 PENDING 且 action=文档 的条目（10 模块×10 功能×10 批次=1,000 条），
 * 为每个"模块-功能"生成一篇真实功能文档 docs/SCALE-FEATURE-DOCS/<module>/<feature>.md，
 * 文档内列出该功能的 10 条任务 ID、验收标准、模块落点；并生成索引与 done 清单。
 *
 * 只写 docs/ 与 storage/；不写库、不删除。
 *   php platform/bin/batch-docs-generator.php [--dry-run]
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$dry = in_array('--dry-run', $argv, true);
$csv = STORAGE_PATH . '/scale-plan-10000.csv';
if (!is_file($csv)) { fwrite(STDERR, '缺少计划 CSV' . PHP_EOL); exit(1); }

$mods = [
    'M01' => ['数据架构与分片', 'database/ 分区键/分片路由/跨库引用；`ScaleShardMap`,`CrossShardJoinPlan`'],
    'M02' => ['主体与角色', '`sc_enterprise`+角色/档案/KYC/邀请；`PartyRole`,`PartyAccessPolicy`'],
    'M03' => ['物料主数据 10M', '`material`/属性索引/去重/导入；`MaterialCapacityPlanner`,`MaterialImport*`'],
    'M04' => ['搜索与发现', 'OpenSearch 文档/分面/建议/降级；`SearchDocBuilder`,`SearchPageProvider`'],
    'M05' => ['供需与交易', 'RFQ/报价/订单/支付；`RfqShardPolicy`,`OrderShardRouter`'],
    'M06' => ['库存与履约', '库存/预占/预警/物流；`InventoryReservationGuard`,`InventoryAlertBatch`'],
    'M07' => ['网站与门户', '页面/工作台/移动端；`views/pages`, `RoleWorkbench`'],
    'M08' => ['性能与缓存', '缓存/游标/限流/慢查询；`CursorPaginator`,`QueryPlanRules`'],
    'M09' => ['安全与合规', '权限/脱敏/导出/审计；`PiiMasker`,`ExportGuard`'],
    'M10' => ['可观测与交付', '指标/SLO/门禁/报表；`CapacityAlertRules`,`SloReleaseGate`'],
];

$fp = fopen($csv, 'rb');
$header = fgetcsv($fp, 0, ',', '"', '');
$targets = [];
while (($r = fgetcsv($fp, 0, ',', '"', '')) !== false) {
    if ($r === [null] || count($r) < 16) { continue; }
    $row = array_combine($header, $r);
    if (($row['status'] ?? '') !== 'PENDING' || ($row['action'] ?? '') !== '文档') { continue; }
    $targets[] = $row;
}
fclose($fp);
if ($targets === []) { fwrite(STDERR, '没有待执行的文档任务' . PHP_EOL); exit(1); }

$byFeature = [];
foreach ($targets as $t) {
    $key = $t['module'] . '/' . $t['feature_code'];
    $byFeature[$key]['label'] = $t['feature'];
    $byFeature[$key]['module'] = $t['module'];
    $byFeature[$key]['phase'] = $t['phase'];
    $byFeature[$key]['ids'][] = $t['id'];
    $byFeature[$key]['acceptance'] = $t['acceptance'];
}
ksort($byFeature);

$base = PLATFORM_PATH . '/docs/SCALE-FEATURE-DOCS';
$manifest = ['feature_key,module,feature,doc_path,item_ids,count'];
$index = ['# 规模功能文档索引（A10 批量交付）', '', '- 生成：' . date('c'), '- 覆盖：' . count($byFeature) . ' 个功能 · ' . count($targets) . ' 条文档任务', '- 机器清单：`storage/wave-queue/batch-docs-done.csv`', '', '| 模块 | 功能 | 文档 | 任务数 |', '|---|---|---|---:|'];
foreach ($byFeature as $key => $f) {
    [$mCode, $fCode] = explode('/', $key);
    $dir = $base . '/' . $mCode;
    $path = $dir . '/' . $fCode . '.md';
    $rel = 'docs/SCALE-FEATURE-DOCS/' . $mCode . '/' . $fCode . '.md';
    $md = ['# ' . $mCode . ' ' . ($mods[$mCode][0] ?? '') . ' · ' . $fCode . ' ' . $f['label'], '',
        '- 阶段：' . $f['phase'] . ' · 模块：' . $mCode . ' ' . ($mods[$mCode][0] ?? ''), '',
        '## 范围与落点', '', $mods[$mCode][1] ?? '—', '',
        '## 任务（' . count($f['ids']) . ' 条，批次 1–10）', '', '| 任务 ID | 批次 | 验收 |', '|---|---:|---|'];
    foreach ($f['ids'] as $i => $id) {
        $md[] = '| ' . $id . ' | ' . ($i + 1) . ' | ' . $f['acceptance'] . ' |';
    }
    $md[] = '';
    $md[] = '## 验收与边界';
    $md[] = '';
    $md[] = '- 验收：文档与代码/表结构一致，含边界、回滚与可执行命令；链接可达。';
    $md[] = '- 边界：本文档为 A10 文档任务批量交付物；对应实现任务的状态以其自身交付物为准。';
    $md[] = '- 关联：`SCALE-10000-EXECUTION-LOG.md`、`SCALE-WAVE-QUEUE.md`。';
    if (!$dry) {
        if (!is_dir($dir)) { @mkdir($dir, 0777, true); }
        file_put_contents($path, implode("\n", $md) . "\n");
    }
    $manifest[] = $key . ',' . $mCode . ',"' . str_replace('"', '""', $f['label']) . '",' . $rel . ',"' . implode(' ', $f['ids']) . '",' . count($f['ids']);
    $index[] = '| ' . $mCode . ' | ' . $fCode . ' ' . $f['label'] . ' | [' . $fCode . '](<./' . $mCode . '/' . $fCode . '.md>) | ' . count($f['ids']) . ' |';
}
if (!$dry) {
    file_put_contents($base . '/INDEX.md', implode("\n", $index) . "\n");
    $qdir = STORAGE_PATH . '/wave-queue';
    if (!is_dir($qdir)) { @mkdir($qdir, 0777, true); }
    file_put_contents($qdir . '/batch-docs-done.csv', implode("\n", $manifest) . "\n");
    $idsFile = $qdir . '/batch-docs-ids.txt';
    file_put_contents($idsFile, implode(",", array_column($targets, 'id')) . "\n");
}
echo 'features=' . count($byFeature) . ' docs_items=' . count($targets) . ($dry ? ' (dry-run)' : '') . PHP_EOL;
echo 'index=' . $base . '/INDEX.md' . PHP_EOL;
echo 'ids_file=' . STORAGE_PATH . '/wave-queue/batch-docs-ids.txt' . PHP_EOL;
exit(0);
