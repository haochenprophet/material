<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Wave 2：物料质量规则 + 可恢复导入会话 验收（内存 SQLite）。
 */
$pass = 0;
$fail = 0;
function mq_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}

echo '物料质量/导入会话 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// ------------------------------------------------------------ 质量规则
$good = ['id' => 1, 'part_number' => 'RC0603-10K', 'name' => 'MLCC 10K', 'package' => '0603', 'uom' => 'PCS', 'datasheet_url' => 'https://x.test/a.pdf', 'lifecycle_status' => 'active', 'brand' => 'Yageo'];
mq_check('合格物料 0 问题', MaterialQualityRules::check($good) === []);
$bad = ['id' => 2, 'part_number' => '', 'name' => '', 'package' => '', 'uom' => '', 'datasheet_url' => 'J:\\DataSheet\\a.pdf', 'lifecycle_status' => 'unknown'];
$codes = array_column(MaterialQualityRules::check($bad), 'rule_code');
mq_check('缺料号/名称/封装/单位', in_array('part_number_required', $codes, true) && in_array('name_required', $codes, true) && in_array('package_required', $codes, true) && in_array('uom_required', $codes, true));
mq_check('非 http 数据手册告警', in_array('datasheet_url_scheme', $codes, true));
mq_check('未知生命周期告警', in_array('lifecycle_status_valid', $codes, true));
$spaces = ['id' => 3, 'part_number' => 'A-1', 'name' => '电容  0603', 'package' => '0603', 'uom' => 'PCS', 'what' => 'x'];
$codes2 = array_column(MaterialQualityRules::check($spaces), 'rule_code');
mq_check('连续空格提示', in_array('name_duplicate_spaces', $codes2, true));
$batch = MaterialQualityRules::checkBatch([$good, $bad, $spaces], 5);
mq_check('批量质量汇总', $batch['checked'] === 3 && $batch['issues'] >= 5 && count($batch['samples']) <= 5);
mq_check('严重度汇总', ($batch['by_severity']['error'] ?? 0) >= 2);
mq_check('规则清单 9 条', count(MaterialQualityRules::RULES) === 9);

// ------------------------------------------------------------ 导入会话
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sc_material_import_batch (id INTEGER PRIMARY KEY AUTOINCREMENT, batch_no TEXT UNIQUE, source TEXT, total_rows INTEGER DEFAULT 0, ok_rows INTEGER DEFAULT 0, failed_rows INTEGER DEFAULT 0, status TEXT DEFAULT "pending", report_path TEXT, started_at TEXT, finished_at TEXT, created_at TEXT)');
$repo = new PdoMaterialScaleRepository($pdo);
$session = new MaterialImportSession($repo, 'BATCH-TEST-0001', 'legacy-materiel', 12_000, 5_000);
mq_check('会话创建批次', $session->batchId() > 0 && $session->processed() === 0);
$chunk1 = $session->nextChunk();
mq_check('首批 0–5000', $chunk1 === ['offset' => 0, 'limit' => 5000]);
$session->advance(5_000, 10);
$chunk2 = $session->nextChunk();
mq_check('二批 5000–10000', $chunk2 === ['offset' => 5000, 'limit' => 5000]);
$session->advance(5_000, 5);
$chunk3 = $session->nextChunk();
mq_check('末批截断 2000', $chunk3 === ['offset' => 10000, 'limit' => 2000]);
$session->advance(2_000, 0);
mq_check('完成后无批次', $session->nextChunk() === null);
$prog = $session->progress();
mq_check('进度与失败计数', $prog['done'] === 12_000 && $prog['pct'] === 100.0 && $prog['failed'] === 15);
$eta = $session->eta(1_000.0);
mq_check('ETA 归零', $eta['seconds'] === 0.0);
mq_check('完成写账本', $session->finish('/tmp/report.csv') === true);
$row = $repo->importBatch('BATCH-TEST-0001');
mq_check('账本状态 done', $row['status'] === 'done' && (int) $row['ok_rows'] === 12_000 && (int) $row['failed_rows'] === 15);
$session2 = new MaterialImportSession($repo, 'BATCH-TEST-0002', 'materiel', 1_000, 500);
$session2->advance(500, 0);
mq_check('失败终止记账', $session2->abort('err.log') === true && $repo->importBatch('BATCH-TEST-0002')['status'] === 'failed');
$emptySession = new MaterialImportSession($repo, 'BATCH-TEST-0003', 'materiel', 100, 50);
$noFinish = false;
try { $emptySession->finish(); } catch (DomainException) { $noFinish = true; }
mq_check('未处理不能标记完成', $noFinish);
$over = false;
try { $session->advance(9_999); } catch (InvalidArgumentException) { $over = true; }
mq_check('推进超批拒绝', $over);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
