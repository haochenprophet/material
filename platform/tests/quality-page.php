<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass = 0; $fail = 0;
function qp_check(string $label, bool $ok): void { global $pass, $fail; if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; } else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; } }
echo 'Quality page data tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE project (id INTEGER PRIMARY KEY, name TEXT)');
$pdo->exec('CREATE TABLE sc_supplier (id INTEGER PRIMARY KEY, name TEXT)');
$pdo->exec('CREATE TABLE sc_inventory_lot (id INTEGER PRIMARY KEY, project_id INTEGER, material_part TEXT, material_name TEXT, warehouse TEXT, lot_no TEXT, quantity REAL, reserved REAL, unit_cost REAL, status TEXT, created_at TEXT, updated_at TEXT)');
$pdo->exec('CREATE TABLE sc_inspection (id INTEGER PRIMARY KEY, lot_id INTEGER, project_id INTEGER, supplier_id INTEGER, inspection_type TEXT, quantity REAL, result TEXT, inspector TEXT, defect_code TEXT, notes TEXT, created_at TEXT)');
$pdo->exec("INSERT INTO project (id,name) VALUES (1,'测试项目')");
$pdo->exec("INSERT INTO sc_inventory_lot (id,project_id,material_part,material_name,lot_no,quantity,status) VALUES (10,1,'MPN1','物料1','LOT-1',100,'available')");
$pdo->exec("INSERT INTO sc_inspection (lot_id,project_id,inspection_type,quantity,result,inspector,defect_code,notes,created_at) VALUES (10,1,'IQC',10,'pass','王工',NULL,'OK','2026-01-01')");
$pdo->exec("INSERT INTO sc_inspection (lot_id,project_id,inspection_type,quantity,result,inspector,defect_code,notes,created_at) VALUES (10,1,'IQC',5,'fail','王工','外观','划伤','2026-01-02')");
$pdo->exec("INSERT INTO sc_inspection (lot_id,project_id,inspection_type,quantity,result,inspector,defect_code,notes,created_at) VALUES (10,1,'IQC',2,'concession','李工','尺寸','让步','2026-01-03')");
$data = new QualityPageData($pdo);
$one = $data->inspection(2);
qp_check('质检记录命中', is_array($one) && $one['result'] === 'fail' && $one['lot_no'] === 'LOT-1');
$s = $data->summary();
qp_check('检验总数', $s['total'] === 3 && $s['pass'] === 1 && $s['fail'] === 1 && $s['concession'] === 1);
qp_check('合格率', $s['rate'] === 33.33);
qp_check('缺陷码聚合', count($s['defects']) === 1 && $s['defects'][0]['defect_code'] === '外观');
qp_check('批次状态', count($s['lots']) === 1 && $s['lots'][0]['status'] === 'available');
$empty = (new QualityPageData(new PDO('sqlite::memory:')))->summary();
qp_check('空库 N/A', $empty['rate'] === null && $empty['total'] === 0);
$routerSrc = (string) file_get_contents(dirname(__DIR__) . '/app/Router.php');
$pageSrc = (string) file_get_contents(dirname(__DIR__) . '/views/pages/quality-analytics.php');
qp_check('质检写入路由', str_contains($routerSrc, "'/quality/inspection/create'") && str_contains($routerSrc, 'quality.inspection.create'));
qp_check('质检写入表单', str_contains($pageSrc, '/quality/inspection/create') && str_contains($pageSrc, 'Cui::csrfField()'));
echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
