<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass = 0; $fail = 0;
function cm_check(string $label, bool $ok): void { global $pass, $fail; if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; } else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; } }
echo 'Canonical materials tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE material (id INTEGER PRIMARY KEY AUTOINCREMENT, uuid TEXT, code TEXT, part_number TEXT, name TEXT, description TEXT, category_id INTEGER, category_key TEXT, uom_id INTEGER, lifecycle_status TEXT, datasheet_status TEXT, created_by INTEGER, deleted_at TEXT)');
$pdo->exec('CREATE TABLE listing (id INTEGER PRIMARY KEY AUTOINCREMENT, uuid TEXT, store_id INTEGER, material_id INTEGER, category_id INTEGER, title TEXT, description TEXT, item_condition TEXT, grade TEXT, qc_status TEXT, status TEXT, price_mode TEXT, price REAL, currency TEXT, quantity REAL, moq REAL, uom_id INTEGER, warehouse_id INTEGER, location_id INTEGER, lead_time_days INTEGER, warranty_days INTEGER, created_by INTEGER, deleted_at TEXT)');
$pdo->exec('CREATE TABLE store (id INTEGER PRIMARY KEY, name TEXT)');
$pdo->exec('CREATE TABLE listing_review (id INTEGER PRIMARY KEY AUTOINCREMENT, listing_id INTEGER, reviewer_id INTEGER, action TEXT, reason TEXT)');
$pdo->exec('CREATE TABLE sc_file (id INTEGER PRIMARY KEY, status TEXT)');
$pdo->exec('CREATE TABLE sc_file_object_link (id INTEGER PRIMARY KEY, file_id INTEGER, object_type TEXT, object_id TEXT, link_role TEXT, unlinked_at TEXT)');
$pdo->exec("INSERT INTO material (id,part_number,name,lifecycle_status,datasheet_status,deleted_at) VALUES (1,'MPN-1','物料一','active','available',NULL),(2,'MPN-2','物料二','active','unknown',NULL)");
$pdo->exec("INSERT INTO listing (store_id,material_id,price,quantity,status,deleted_at) VALUES (6,1,10,5,'listed',NULL)");
$pdo->exec("INSERT INTO store (id,name) VALUES (6,'测试店')");
$pdo->exec("INSERT INTO sc_file (id,status) VALUES (1,'active')");
$pdo->exec("INSERT INTO sc_file_object_link (file_id,object_type,object_id,link_role,unlinked_at) VALUES (1,'material','1','datasheet',NULL)");
$repo = new PdoCanonicalMaterialRepository($pdo);
$rows = $repo->list();
cm_check('真实物料列表', count($rows) === 2 && (int) $rows[1]['listing_id'] === 1);
cm_check('搜索过滤', count($repo->list('MPN-1')) === 1);
cm_check('搜索通配符不放大', count($repo->list('%')) === 0 && count($repo->list('_')) === 0);
$s = $repo->summary();
$newId = $repo->create(['part_number' => 'MPN-3', 'name' => '物料三', 'category_key' => 'connector', 'created_by' => 1]);
cm_check('创建真实物料', $newId > 0 && (int) $pdo->query('SELECT COUNT(*) FROM material')->fetchColumn() === 3);
$bad = false; try { $repo->create(['part_number' => 'MPN-3', 'name' => '重复']); } catch (Throwable) { $bad = true; }
cm_check('重复料号拒绝', $bad);
$draftId = $repo->createDraftListing(3, 6, 99.5, 5, '草稿物料', 1, 1);
cm_check('draft listing 创建', $draftId > 0 && (string) $pdo->query('SELECT status FROM listing WHERE id=' . $draftId)->fetchColumn() === 'pending_review');
cm_check('draft 进入审核', (int) $pdo->query("SELECT COUNT(*) FROM listing_review WHERE listing_id=" . $draftId . " AND action='submit'")->fetchColumn() === 1);
cm_check('物料汇总', $s['total'] === 2 && $s['listed'] === 1 && $s['with_datasheet'] === 1 && $s['missing_datasheet'] === 1 && $s['linked_datasheet'] === 1 && $s['coverage'] === 50.0);
echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
