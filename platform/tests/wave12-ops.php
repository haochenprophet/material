<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Wave 12：staging 端到端演练、发布门禁通知信号、CI 巡检趋势 验收。
 */
$pass = 0;
$fail = 0;
function w12_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}

echo 'Wave12 staging/门禁 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// -------------------------------------------------- staging 端到端演练
$stagingDir = STORAGE_PATH . '/staging';
if (!is_dir($stagingDir)) { @mkdir($stagingDir, 0777, true); }
$csv = $stagingDir . '/w12-demo.csv';
file_put_contents($csv, "part_number,name,package,uom,brand\nRC-0603-10K,电阻,0603,PCS,Yageo\nRC 0603 10K,电阻,0603,PCS,YAGEO\nBAD 0001,坏数据,,PCS,X\n");
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sc_material_dedup_candidate (id INTEGER PRIMARY KEY AUTOINCREMENT, dedup_key TEXT, material_id INTEGER, matched_material_id INTEGER, score REAL, status TEXT DEFAULT "open", reviewed_by INTEGER, created_at TEXT, updated_at TEXT, UNIQUE(dedup_key, material_id, matched_material_id))');
$pdo->exec('CREATE TABLE sc_material_quality_issue (id INTEGER PRIMARY KEY AUTOINCREMENT, material_id INTEGER, rule_code TEXT, severity TEXT, detail TEXT, status TEXT DEFAULT "open", created_at TEXT, updated_at TEXT)');
$pdo->exec('CREATE TABLE sc_material_import_batch (id INTEGER PRIMARY KEY AUTOINCREMENT, batch_no TEXT UNIQUE, source TEXT, total_rows INTEGER DEFAULT 0, ok_rows INTEGER DEFAULT 0, failed_rows INTEGER DEFAULT 0, status TEXT DEFAULT "pending", report_path TEXT, started_at TEXT, finished_at TEXT, created_at TEXT)');
$repo = new PdoMaterialScaleRepository($pdo);
$source = new StagingSourceAdapter($csv, 100);
$drill = (new StagingImportDrill($repo))->run($source, 2);
w12_check('staging 演练读取 3 行', $drill['rows'] === 3 && $drill['batches'] === 2);
w12_check('演练产生质量工单', $drill['issues'] >= 1 && count($repo->openIssues('warn')) >= 1);
w12_check('演练生成去重候选', $drill['dedup'] === 1);
w12_check('演练写批次账本', $drill['finished'] === true && $repo->importBatch('STG-' . date('YmdHis')) !== null);
w12_check('演练规则 4 条', count(StagingImportDrill::rules()) === 4);
@unlink($csv);

// -------------------------------------------------- 发布门禁通知信号
$out = [];
$code = 0;
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(PLATFORM_PATH . '/bin/release-gate.php') . ' --json 2>&1', $out, $code);
$gate = json_decode(implode("\n", $out), true);
w12_check('门禁 JSON 含 notify/signals', is_array($gate) && isset($gate['notify'], $gate['signals']));
w12_check('门禁通知级别与通道', in_array($gate['notify']['level'], ['none', 'warn', 'critical'], true) && is_array($gate['notify']['channels']));

// -------------------------------------------------- CI 巡检趋势
$out2 = [];
$code2 = 0;
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(PLATFORM_PATH . '/bin/ci-guards.php') . ' --json 2>&1', $out2, $code2);
$ci = json_decode(implode("\n", $out2), true);
$names = array_column($ci['checks'] ?? [], 'name');
w12_check('CI 含 5 项检查', $code2 === 0 && count($ci['checks'] ?? []) === 5);
w12_check('CI 含巡检趋势', in_array('巡检趋势', $names, true));
w12_check('趋势文件已生成', is_file(STORAGE_PATH . '/reports/query-audit-trend.json'));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
