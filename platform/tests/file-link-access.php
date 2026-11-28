<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass = 0; $fail = 0;
function fl_check(string $label, bool $ok): void { global $pass, $fail; if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; } else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; } }
echo 'File link access tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sc_enterprise (id INTEGER PRIMARY KEY, org_id INTEGER)');
$pdo->exec('CREATE TABLE sc_enterprise_member (id INTEGER PRIMARY KEY, enterprise_id INTEGER, user_id INTEGER, status TEXT)');
$pdo->exec('CREATE TABLE store (id INTEGER PRIMARY KEY, org_id INTEGER)');
$pdo->exec('CREATE TABLE material (id INTEGER PRIMARY KEY, created_by INTEGER, deleted_at TEXT)');
$pdo->exec('CREATE TABLE listing (id INTEGER PRIMARY KEY, material_id INTEGER, store_id INTEGER, deleted_at TEXT)');
$pdo->exec("INSERT INTO sc_enterprise (id,org_id) VALUES (1,10)");
$pdo->exec("INSERT INTO sc_enterprise_member (enterprise_id,user_id,status) VALUES (1,1,'active')");
$pdo->exec("INSERT INTO store (id,org_id) VALUES (1,10),(2,20)");
$pdo->exec("INSERT INTO material (id,created_by,deleted_at) VALUES (1,1,NULL),(2,2,NULL)");
$pdo->exec("INSERT INTO listing (id,material_id,store_id,deleted_at) VALUES (1,1,1,NULL),(2,2,2,NULL)");
fl_check('本店物料可关联', FileLinkAccessPolicy::canAttach($pdo, 1, 'seller', 'material', '1'));
fl_check('他店物料不可关联', !FileLinkAccessPolicy::canAttach($pdo, 1, 'seller', 'material', '2'));
fl_check('本店 listing 可关联', FileLinkAccessPolicy::canAttach($pdo, 1, 'seller', 'listing', '1'));
fl_check('他店 listing 不可关联', !FileLinkAccessPolicy::canAttach($pdo, 1, 'seller', 'listing', '2'));
fl_check('管理员可关联', FileLinkAccessPolicy::canAttach($pdo, 9, 'admin', 'material', '2'));
fl_check('不存在对象拒绝', !FileLinkAccessPolicy::canAttach($pdo, 1, 'seller', 'material', '999'));
fl_check('未开放对象拒绝', !FileLinkAccessPolicy::canAttach($pdo, 1, 'seller', 'order', '1'));
fl_check('非法 ID 拒绝', !FileLinkAccessPolicy::canAttach($pdo, 1, 'seller', 'material', '1 OR 1=1'));
echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
