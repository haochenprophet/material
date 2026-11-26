<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/** Wave 14：staging 演练报告落盘 / 巡检周报 验收（只读/演练）。 */
$pass = 0;
$fail = 0;
function w14_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}
echo 'Wave14 报告/周报 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

$stagingDir = STORAGE_PATH . '/staging';
$reportsDir = STORAGE_PATH . '/reports';
if (!is_dir($stagingDir)) { @mkdir($stagingDir, 0777, true); }
if (!is_dir($reportsDir)) { @mkdir($reportsDir, 0777, true); }
$csv = $stagingDir . '/w14-demo.csv';
file_put_contents($csv, "part_number,name,package\nA-1,物料1,0603\n");
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sc_material_dedup_candidate (id INTEGER PRIMARY KEY AUTOINCREMENT, dedup_key TEXT, material_id INTEGER, matched_material_id INTEGER, score REAL, status TEXT DEFAULT "open", reviewed_by INTEGER, created_at TEXT, updated_at TEXT, UNIQUE(dedup_key, material_id, matched_material_id))');
$pdo->exec('CREATE TABLE sc_material_quality_issue (id INTEGER PRIMARY KEY AUTOINCREMENT, material_id INTEGER, rule_code TEXT, severity TEXT, detail TEXT, status TEXT DEFAULT "open", created_at TEXT, updated_at TEXT)');
$pdo->exec('CREATE TABLE sc_material_import_batch (id INTEGER PRIMARY KEY AUTOINCREMENT, batch_no TEXT UNIQUE, source TEXT, total_rows INTEGER DEFAULT 0, ok_rows INTEGER DEFAULT 0, failed_rows INTEGER DEFAULT 0, status TEXT DEFAULT "pending", report_path TEXT, started_at TEXT, finished_at TEXT, created_at TEXT)');
$repo = new PdoMaterialScaleRepository($pdo);
$drill = (new StagingImportDrill($repo))->run(new StagingSourceAdapter($csv), 10);
w14_check('演练报告路径返回', isset($drill['report_path']) && str_contains((string) $drill['report_path'], 'staging-drill-'));
w14_check('演练报告已落盘', is_file((string) $drill['report_path']));
$report = json_decode((string) file_get_contents($drill['report_path']), true);
w14_check('报告含来源与统计', is_array($report) && isset($report['source'], $report['stats']['rows']));
@unlink($csv);

exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(PLATFORM_PATH . '/bin/query-audit-report.php') . ' --json 2>&1', $o1, $c1);
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(PLATFORM_PATH . '/bin/query-audit-trend.php') . ' --json 2>&1', $o2, $c2);
$out = [];
$code = 0;
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(PLATFORM_PATH . '/bin/query-audit-weekly.php') . ' --json 2>&1', $out, $code);
$weekly = json_decode(implode("\n", $out), true);
w14_check('巡检周报可运行', is_array($weekly) && isset($weekly['decision'], $weekly['entries']));
w14_check('周报文件生成', is_file(STORAGE_PATH . '/reports/query-audit-weekly.md'));
w14_check('周报窗口 7 天', ($weekly['window_days'] ?? 0) === 7);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
