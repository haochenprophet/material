<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Wave 4：工作台页面数据 / 移动端视口 / 去重复核 / 导入流水线 验收（内存 SQLite）。
 */
$pass = 0;
$fail = 0;
function w4a_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}

echo 'Wave4 工作台/物料运维 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// -------------------------------------------------- 工作台页面数据
$empty = WorkbenchPageData::build(['buyer'], null, 'seller');
w4a_check('空态标记', $empty['empty'] === true && count($empty['kpis']) === 4);
w4a_check('偏好角色优先', $empty['active'] === 'seller' && count($empty['modules']) === 5);
$summary = [
    'enterprise' => ['scale' => 'medium', 'employee_count' => 120],
    'roles' => [['role' => 'buyer'], ['role' => 'seller']],
    'role_count' => 2,
    'kyc' => ['status' => 'verified'],
    'latest_metric' => ['gmv' => 12345.6, 'order_count' => 12],
];
$data = WorkbenchPageData::build(['buyer', 'seller'], $summary);
w4a_check('有库 KPI 数值', $data['empty'] === false && $data['kpis'][2]['value'] === '2' && $data['kpis'][3]['value'] === '¥12,345.60');
w4a_check('KYC 提示', $data['kpis'][1]['value'] === 'verified');
w4a_check('角色 tabs', count($data['tabs']) === 2 && $data['tabs'][0]['role'] === 'buyer');

// -------------------------------------------------- 移动端视口
$mobileOk = ViewportBudget::check(['viewport' => 390, 'columns' => 2, 'card_min_width' => 180, 'tap_target' => 44, 'table' => false]);
w4a_check('390px 2 列合规', $mobileOk['ok'] === true && $mobileOk['issues'] === []);
$overflow = ViewportBudget::check(['viewport' => 390, 'columns' => 3, 'card_min_width' => 180, 'tap_target' => 32, 'table' => true]);
w4a_check('多列/小点击/表格告警', in_array('columns_exceed_mobile:3', $overflow['issues'], true) && in_array('tap_target_below_44', $overflow['issues'], true) && in_array('table_requires_horizontal_scroll', $overflow['issues'], true));
w4a_check('窄屏建议', $overflow['suggest']['columns'] === 2 && $overflow['suggest']['use_card_list'] === true);
w4a_check('断点与规则', ViewportBudget::breakpoints() === [320, 390, 768, 1024, 1440] && count(ViewportBudget::rules()) === 4);

// -------------------------------------------------- 去重复核 + 导入流水线
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sc_material_dedup_candidate (id INTEGER PRIMARY KEY AUTOINCREMENT, dedup_key TEXT, material_id INTEGER, matched_material_id INTEGER, score REAL, status TEXT DEFAULT "open", reviewed_by INTEGER, created_at TEXT, updated_at TEXT, UNIQUE(dedup_key, material_id, matched_material_id))');
$pdo->exec('CREATE TABLE sc_material_attr_index (id INTEGER PRIMARY KEY AUTOINCREMENT, material_id INTEGER, attr_code TEXT, value_text TEXT, value_num REAL, weight INTEGER DEFAULT 100, created_at TEXT)');
$pdo->exec('CREATE TABLE sc_material_import_batch (id INTEGER PRIMARY KEY AUTOINCREMENT, batch_no TEXT UNIQUE, source TEXT, total_rows INTEGER DEFAULT 0, ok_rows INTEGER DEFAULT 0, failed_rows INTEGER DEFAULT 0, status TEXT DEFAULT "pending", report_path TEXT, started_at TEXT, finished_at TEXT, created_at TEXT)');
$pdo->exec('CREATE TABLE sc_material_quality_issue (id INTEGER PRIMARY KEY AUTOINCREMENT, material_id INTEGER, rule_code TEXT, severity TEXT, detail TEXT, status TEXT DEFAULT "open", created_at TEXT, updated_at TEXT)');
$repo = new PdoMaterialScaleRepository($pdo);
$dedup = new MaterialDedupReviewService($repo);
$rows = [
    ['id' => 1, 'part_number' => 'RC-0603-10K', 'brand' => 'Yageo', 'package' => '0603'],
    ['id' => 2, 'part_number' => 'RC 0603 10K', 'brand' => 'yageo', 'package' => '0603'],
    ['id' => 3, 'part_number' => 'CC-0603-100N', 'brand' => 'Murata', 'package' => '0603'],
    ['id' => 4, 'part_number' => 'RC-0603-10K', 'brand' => 'YAGEO', 'package' => '0603'],
];
$ingest1 = $dedup->ingest($rows);
$ingest2 = $dedup->ingest($rows);
w4a_check('候选生成幂等', $ingest1['created'] === 3 && $ingest2['created'] === 0);
w4a_check('待复核列表', count($dedup->pending(10)) === 3);
$noNote = $dedup->review(1, 'merged', '');
w4a_check('合并必须写备注', $noNote['ok'] === false && $noNote['reason'] === 'merge_note_required');
$merged = $dedup->review(1, 'merged', '同料号同封装');
w4a_check('合并复核成功', $merged['ok'] === true && count($dedup->pending(10)) === 2);
$again = $dedup->review(1, 'dismissed');
w4a_check('已决策不可再改', $again['ok'] === false);
$badDecision = false;
try { $dedup->review(1, 'auto_merge'); } catch (InvalidArgumentException) { $badDecision = true; }
w4a_check('非法结论拒绝', $badDecision);
w4a_check('规则 4 条', count(MaterialDedupReviewService::rules()) === 4);

$session = new MaterialImportSession($repo, 'BATCH-W4-0001', 'legacy-materiel', 6, 3);
$fetch = static function (int $offset, int $limit): array {
    $all = [
        ['id' => 101, 'part_number' => 'RC-0603-10K', 'name' => '电阻', 'package' => '0603', 'uom' => 'PCS', 'brand' => 'Yageo', 'attrs' => [['attr_code' => 'resistance', 'value_num' => 10000]]],
        ['id' => 102, 'part_number' => 'RC-0603-10K', 'name' => '电阻', 'package' => '0603', 'uom' => '', 'brand' => 'Yageo'],
        ['id' => 103, 'part_number' => 'CC-0603-100N', 'name' => '电容', 'package' => '0603', 'uom' => 'PCS', 'brand' => 'Murata'],
        ['id' => 104, 'part_number' => 'A-1', 'name' => '物料', 'package' => '0603', 'uom' => 'PCS', 'brand' => 'X'],
        ['id' => 105, 'part_number' => 'A-2', 'name' => '物料', 'package' => '0603', 'uom' => 'PCS', 'brand' => 'X'],
        ['id' => 106, 'part_number' => 'A-3', 'name' => '物料', 'package' => '0603', 'uom' => 'PCS', 'brand' => 'X'],
    ];
    return array_slice($all, $offset, $limit);
};
$pipeline = new MaterialImportPipeline($repo, $fetch);
$stats = $pipeline->run($session, 10);
w4a_check('流水线处理 6 行', $stats['processed'] === 6 && $stats['finished'] === true);
w4a_check('质量问题入账', $stats['issues'] >= 1 && count($repo->openIssues('warn')) >= 1);
w4a_check('属性写入', $stats['attrs'] === 1);
w4a_check('去重候选写入', $stats['dedup'] === 1);
$batch = $repo->importBatch('BATCH-W4-0001');
w4a_check('批次完成', $batch['status'] === 'done' && (int) $batch['ok_rows'] === 6);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
