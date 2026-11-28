<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass = 0; $fail = 0;
function cm_check(string $label, bool $ok): void { global $pass, $fail; if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; } else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; } }
echo 'Canonical materials tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE material (id INTEGER PRIMARY KEY, part_number TEXT, name TEXT, lifecycle_status TEXT, datasheet_status TEXT, category_key TEXT, deleted_at TEXT)');
$pdo->exec('CREATE TABLE listing (id INTEGER PRIMARY KEY, material_id INTEGER, price REAL, deleted_at TEXT)');
$pdo->exec('CREATE TABLE sc_file (id INTEGER PRIMARY KEY, status TEXT)');
$pdo->exec('CREATE TABLE sc_file_object_link (id INTEGER PRIMARY KEY, file_id INTEGER, object_type TEXT, object_id TEXT, link_role TEXT, unlinked_at TEXT)');
$pdo->exec("INSERT INTO material (id,part_number,name,lifecycle_status,datasheet_status,deleted_at) VALUES (1,'MPN-1','物料一','active','available',NULL),(2,'MPN-2','物料二','active','unknown',NULL)");
$pdo->exec("INSERT INTO listing (material_id,price,deleted_at) VALUES (1,10,NULL)");
$pdo->exec("INSERT INTO sc_file (id,status) VALUES (1,'active')");
$pdo->exec("INSERT INTO sc_file_object_link (file_id,object_type,object_id,link_role,unlinked_at) VALUES (1,'material','1','datasheet',NULL)");
$repo = new PdoCanonicalMaterialRepository($pdo);
$rows = $repo->list();
cm_check('真实物料列表', count($rows) === 2 && (int) $rows[1]['listing_id'] === 1);
cm_check('搜索过滤', count($repo->list('MPN-1')) === 1);
$s = $repo->summary();
cm_check('物料汇总', $s['total'] === 2 && $s['listed'] === 1 && $s['with_datasheet'] === 1 && $s['missing_datasheet'] === 1 && $s['linked_datasheet'] === 1 && $s['coverage'] === 50.0);
echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
