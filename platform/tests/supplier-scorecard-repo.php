<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass = 0; $fail = 0;
function sdr_check(string $label, bool $ok): void { global $pass, $fail; if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; } else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; } }
echo 'Supplier scorecard repository tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sc_inspection (id INTEGER PRIMARY KEY, supplier_id INTEGER, result TEXT)');
$pdo->exec('CREATE TABLE sc_followup_case (id INTEGER PRIMARY KEY, supplier_id INTEGER, due_at TEXT, last_event_at TEXT)');
$pdo->exec('CREATE TABLE sc_rfq_quote (id INTEGER PRIMARY KEY, rfq_no TEXT, supplier_code TEXT, status TEXT, lines_json TEXT)');
$pdo->exec('CREATE TABLE sc_rfq_line (id INTEGER PRIMARY KEY, rfq_no TEXT, line_no INTEGER, target_price REAL)');
$pdo->exec("INSERT INTO sc_inspection (supplier_id,result) VALUES (7,'pass'),(7,'pass'),(7,'fail')");
$pdo->exec("INSERT INTO sc_followup_case (supplier_id,due_at,last_event_at) VALUES (7,'2026-01-01','2026-01-01'),(7,'2026-01-01','2026-01-02')");
$pdo->exec("INSERT INTO sc_rfq_line (rfq_no,line_no,target_price) VALUES ('RFQ-1',1,9)");
$pdo->exec("INSERT INTO sc_rfq_quote (rfq_no,supplier_code,status,lines_json) VALUES ('RFQ-1','S1','submitted','[{\"line_no\":1,\"unit_price\":10}]')");
$repo = new PdoSupplierScorecardRepository($pdo);
$q = $repo->qualityStats(7);
sdr_check('质量统计', $q['total'] === 3 && $q['pass'] === 2 && $q['fail'] === 1 && $q['rate'] === 66.67);
$d = $repo->deliveryStats(7);
sdr_check('交期统计', $d['total'] === 2 && $d['on_time'] === 1 && $d['late'] === 1 && $d['rate'] === 50.0);
$p = $repo->priceStats('S1');
sdr_check('价格统计', $p['total'] === 1 && $p['samples'] === 1 && $p['rate'] === 90.0);
sdr_check('空供应商 N/A', $repo->qualityStats(99)['rate'] === null && $repo->deliveryStats(99)['rate'] === null && $repo->priceStats('S9')['rate'] === null);
$qb = $repo->qualityStatsBatch([7, 99]);
$db = $repo->deliveryStatsBatch([7, 99]);
$pb = $repo->priceStatsBatch(['S1', 'S9']);
sdr_check('批量质量统计与单条一致', $qb[7] === $q && $qb[99]['total'] === 0);
sdr_check('批量交期统计与单条一致', $db[7] === $d && $db[99]['rate'] === null);
sdr_check('批量价格统计与单条一致', $pb['S1'] === $p && $pb['S9']['rate'] === null);
echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
