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
$pdo->exec("INSERT INTO sc_inspection (supplier_id,result) VALUES (7,'pass'),(7,'pass'),(7,'fail')");
$pdo->exec("INSERT INTO sc_followup_case (supplier_id,due_at,last_event_at) VALUES (7,'2026-01-01','2026-01-01'),(7,'2026-01-01','2026-01-02')");
$repo = new PdoSupplierScorecardRepository($pdo);
$q = $repo->qualityStats(7);
sdr_check('质量统计', $q['total'] === 3 && $q['pass'] === 2 && $q['fail'] === 1 && $q['rate'] === 66.67);
$d = $repo->deliveryStats(7);
sdr_check('交期统计', $d['total'] === 2 && $d['on_time'] === 1 && $d['late'] === 1 && $d['rate'] === 50.0);
sdr_check('空供应商 N/A', $repo->qualityStats(99)['rate'] === null && $repo->deliveryStats(99)['rate'] === null);
echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
