<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Wave 1：物料分区计划 / 千万级导入规划 / 去重键 / 质量账本 验收（内存 SQLite）。
 */
$pass = 0;
$fail = 0;
function mso_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}

echo '物料规模化运维 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// ------------------------------------------------------------------ 分区计划
$plan = MaterialPartitionPlanner::plan(10_000_000, 10_000_000);
mso_check('1000 万物料分 5 区', $plan['partitions'] === 5);
mso_check('分区边界 4 个且递增', count($plan['boundaries']) === 4 && $plan['boundaries'][0] === 2_000_000);
MaterialPartitionPlanner::assertValidBoundaries($plan['boundaries'], 10_000_000);
mso_check('分区边界校验通过', true);
mso_check('DDL 含 PARTITION BY RANGE', str_contains($plan['ddl'], 'PARTITION BY RANGE') && str_contains($plan['ddl'], 'MAXVALUE'));
mso_check('DDL 不执行（仅文本）', !str_contains($plan['ddl'], '; DROP'));
mso_check('单分区 200 万行', MaterialPartitionPlanner::rowsPerPartition(10_000_000, 5) === 2_000_000);
$badBoundary = false;
try { MaterialPartitionPlanner::assertValidBoundaries([500_000, 400_000], 10_000_000); } catch (InvalidArgumentException) { $badBoundary = true; }
mso_check('乱序边界拒绝', $badBoundary);
$badPlan = false;
try { MaterialPartitionPlanner::plan(0, 0); } catch (InvalidArgumentException) { $badPlan = true; }
mso_check('非法 maxId 拒绝', $badPlan);

// ------------------------------------------------------------------ 导入规划
$imp = MaterialImportPlanner::plan(10_000_000, 5_000);
mso_check('1000 万 / 5000 = 2000 批', $imp['batches'] === 2000 && $imp['strategy'] === 'keyset_by_id');
$chunk = MaterialImportPlanner::nextChunk(9_997_000, 10_000_000, 5_000);
mso_check('末批截断', $chunk['offset'] === 9_997_000 && $chunk['limit'] === 3_000);
mso_check('完成后下一批为 null', MaterialImportPlanner::nextChunk(10_000_000, 10_000_000) === null);
$progress = MaterialImportPlanner::progress(2_500_000, 10_000_000);
mso_check('进度百分比', $progress['pct'] === 25.0 && $progress['remaining'] === 7_500_000);
$eta = MaterialImportPlanner::eta(2_500_000, 10_000_000, 5_000.0);
mso_check('ETA 秒数', $eta['seconds'] === 1500.0 && $eta['human'] === '25m');
$badBatch = false;
try { MaterialImportPlanner::assertBatchNo('ab'); } catch (InvalidArgumentException) { $badBatch = true; }
mso_check('非法批次号拒绝', $badBatch);

// ------------------------------------------------------------------ 去重键
mso_check('料号归一化', MaterialDedupKey::normalizePartNumber('  abc-123_4 ') === 'ABC1234');
mso_check('品牌归一化', MaterialDedupKey::normalizeBrand('  RealTek  Corp ') === 'realtek corp');
$k1 = MaterialDedupKey::key(['part_number' => 'RC-0603-10K', 'brand' => 'Yageo', 'package' => '0603']);
$k2 = MaterialDedupKey::key(['part_number' => 'rc 0603 10k', 'brand' => 'yageo', 'package' => '0603']);
mso_check('同料号同键', $k1 === $k2 && strlen($k1) === 64);
mso_check('去重桶 2 位', MaterialDedupKey::bucket($k1) === substr($k1, 0, 2));
$rows = [
    ['id' => 1, 'part_number' => 'RC-0603-10K', 'brand' => 'Yageo', 'package' => '0603'],
    ['id' => 2, 'part_number' => 'RC 0603 10K', 'brand' => 'YAGEO', 'package' => '0603'],
    ['id' => 3, 'part_number' => 'CC-0603-100N', 'brand' => 'Murata', 'package' => '0603'],
    ['id' => 4, 'part_number' => 'rc-0603-10k', 'brand' => 'yageo', 'package' => '0603'],
];
$cands = MaterialDedupKey::candidates($rows);
mso_check('同桶候选对生成', count($cands) === 3 && $cands[0]['material_id'] === 1 && $cands[0]['matched_material_id'] === 2);
mso_check('不同料号不成对', !in_array(3, array_column(array_map(static fn ($c) => [$c['material_id'], $c['matched_material_id']], $cands), 0), true));
$emptyKey = false;
try { MaterialDedupKey::key(['part_number' => '   ']); } catch (InvalidArgumentException) { $emptyKey = true; }
mso_check('空料号拒绝', $emptyKey);

// -------------------------------------------------------------- 仓储（SQLite）
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sc_material_attr_index (id INTEGER PRIMARY KEY AUTOINCREMENT, material_id INTEGER, attr_code TEXT, value_text TEXT, value_num REAL, weight INTEGER DEFAULT 100, created_at TEXT)');
$pdo->exec('CREATE TABLE sc_material_import_batch (id INTEGER PRIMARY KEY AUTOINCREMENT, batch_no TEXT UNIQUE, source TEXT, total_rows INTEGER DEFAULT 0, ok_rows INTEGER DEFAULT 0, failed_rows INTEGER DEFAULT 0, status TEXT DEFAULT "pending", report_path TEXT, started_at TEXT, finished_at TEXT, created_at TEXT)');
$pdo->exec('CREATE TABLE sc_material_quality_issue (id INTEGER PRIMARY KEY AUTOINCREMENT, material_id INTEGER, rule_code TEXT, severity TEXT DEFAULT "warn", detail TEXT, status TEXT DEFAULT "open", created_at TEXT, updated_at TEXT)');
$repo = new PdoMaterialScaleRepository($pdo);
$a1 = $repo->upsertAttr(1, 'voltage', '5V', 5.0);
$a2 = $repo->upsertAttr(1, 'voltage', '5V', 5.5);
$attrs = $repo->attrsOf(1);
mso_check('属性 upsert 幂等', $a1 === $a2 && count($attrs) === 1 && abs((float) $attrs[0]['value_num'] - 5.5) < 0.001);
$repo->upsertAttr(1, 'capacitance', '100nF', null);
mso_check('文本属性写入', count($repo->attrsOf(1)) === 2);
$bulk = $repo->bulkAttrs(2, [['attr_code' => 'voltage', 'value_num' => 3.3], ['attr_code' => '', 'value_text' => 'bad'], ['attr_code' => 'tolerance', 'value_text' => '1%']]);
mso_check('批量属性 ok/failed', $bulk['ok'] === 2 && $bulk['failed'] === 1);
$filtered = $repo->filterByAttr('voltage', 5.0, 6.0);
mso_check('属性筛选', in_array(1, $filtered, true));
$bid = $repo->openImportBatch('BATCH-20261126-01', 'legacy-materiel', 10_000_000);
$bid2 = $repo->openImportBatch('BATCH-20261126-01', 'legacy-materiel', 10_000_000);
mso_check('导入批次幂等', $bid === $bid2);
$repo->finishImportBatch($bid2, 9_999_000, 1_000, 'done', '/tmp/report.csv');
$batch = $repo->importBatch('BATCH-20261126-01');
mso_check('批次完成记账', $batch['status'] === 'done' && (int) $batch['ok_rows'] === 9_999_000);
$i1 = $repo->recordIssue(1, 'missing_datasheet', 'warn', '数据手册缺失');
$repo->recordIssue(2, 'missing_package', 'error', '封装缺失');
$sum = $repo->issueSummary();
mso_check('质量问题记录', $i1 > 0 && $sum['open_total'] === 2 && $sum['by_severity']['error'] === 1);
mso_check('按严重度过滤', count($repo->openIssues('error')) === 1);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
