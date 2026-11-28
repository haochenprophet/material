<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass = 0; $fail = 0;
function sc_check(string $label, bool $ok): void { global $pass, $fail; if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; } else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; } }
echo 'Service charge tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sc_service_charge (id INTEGER PRIMARY KEY AUTOINCREMENT, charge_no TEXT, order_no TEXT, charge_type TEXT, amount REAL, cost REAL, status TEXT, source_ref TEXT, note TEXT, created_by INTEGER, created_at TEXT)');
$repo = new PdoServiceChargeRepository($pdo);
$svc = new ServiceChargeService($repo);
$id = $svc->create('SO-1', 'quality', 80, 50, 'IQC');
sc_check('创建质检服务单', $id > 0 && (int) $pdo->query('SELECT COUNT(*) FROM sc_service_charge')->fetchColumn() === 1);
$bad = false; try { $svc->create('SO-1', 'bogus', 10, 1); } catch (Throwable) { $bad = true; }
sc_check('非法类型拒绝', $bad);
$bad = false; try { $svc->create('SO-1', 'quality', 0, 1); } catch (Throwable) { $bad = true; }
sc_check('零收入拒绝', $bad);
$q1 = $svc->qualityForInspection(5, 1);
$q2 = $svc->qualityForInspection(5, 1);
sc_check('IQC 自动服务单幂等', $q1 !== null && $q2 === null);
$s = $repo->summary();
sc_check('服务毛利汇总', $s['count'] === 2 && $s['amount'] === 160.0 && $s['cost'] === 100.0 && $s['margin'] === 60.0);
echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
