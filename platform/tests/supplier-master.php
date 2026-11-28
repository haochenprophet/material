<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0; $fail = 0;
function sup_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}

echo '格物致知 supplier master tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sc_supplier (id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT UNIQUE NOT NULL, name TEXT NOT NULL, supplier_type TEXT DEFAULT \'distributor\', owner TEXT, status TEXT DEFAULT \'prospect\', rating REAL DEFAULT 0, lead_days INTEGER DEFAULT 0, credit_days INTEGER DEFAULT 0, email TEXT, phone TEXT, org_id INTEGER, store_id INTEGER, note TEXT, created_at TEXT, updated_at TEXT)');
$pdo->exec('CREATE TABLE sc_supplier_qualification (id INTEGER PRIMARY KEY AUTOINCREMENT, supplier_id INTEGER NOT NULL, qualification_type TEXT NOT NULL, certificate_no TEXT, valid_until TEXT, status TEXT DEFAULT \'pending\', note TEXT, created_at TEXT)');

$repo = new PdoSupplierRepository($pdo);
$service = new SupplierService($repo);
$id = $service->supplier('SUP-001', '华强北工控优选', 'distributor', 'buyer01', 4.6, 5, 30);
$same = $service->supplier('SUP-001', '华强北工控优选（升级）', 'distributor', 'buyer01', 4.8, 7, 45);
sup_check('供应商创建', $id > 0);
sup_check('供应商编码幂等', $same === $id && count($repo->suppliers()) === 1);
sup_check('供应商更新', abs((float) $repo->findSupplier($id)['rating'] - 4.8) < 0.001 && (int) $repo->findSupplier($id)['lead_days'] === 7);
$qid = $service->qualification($id, 'ISO9001', 'CERT-001', '2027-12-31');
sup_check('资质创建', $qid > 0 && count($repo->qualifications($id)) === 1);
sup_check('资质默认有效', (string) $repo->qualifications($id)[0]['status'] === 'valid');
$orphanQ=false;try{$repo->qualify(99999, 'ISO9001', 'CERT-X');}catch(RuntimeException){$orphanQ=true;}
sup_check('供应商不存在拒绝资质', $orphanQ);
$batchQ = $repo->qualificationsBatch([$id, 99999]);
sup_check('批量资质与单条一致', count($batchQ[$id]) === 1 && $batchQ[99999] === []);
$summary = $repo->summary();
sup_check('供应商汇总', $summary['suppliers'] === 1 && $summary['valid_qualifications'] === 1);

$invalid = false;
try { $service->supplier('', '非法供应商'); } catch (InvalidArgumentException) { $invalid = true; }
sup_check('空编码拒绝', $invalid);
$badRating = false;
try { $service->supplier('SUP-002', '非法评分', 'distributor', '', 6); } catch (InvalidArgumentException) { $badRating = true; }
sup_check('评分范围拒绝', $badRating);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
