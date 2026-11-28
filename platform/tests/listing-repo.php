<?php
declare(strict_types=1);

/**
 * 真实 listing+material 仓储测试（SQLite 内存，不连 MySQL）。
 * 用法：php platform/tests/listing-repo.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo 'CLI only';
    exit(1);
}

require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function check(string $name, bool $cond, string $detail = ''): void
{
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "  PASS  {$name}" . PHP_EOL;
    } else {
        $fail++;
        echo "  FAIL  {$name}" . ($detail !== '' ? "  ({$detail})" : '') . PHP_EOL;
    }
}

echo '格物致知 listing repository tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE material (id INTEGER PRIMARY KEY, part_number TEXT, description TEXT, category_key TEXT, deleted_at TEXT, brand_id INT)');
$pdo->exec('CREATE TABLE brand (id INTEGER PRIMARY KEY, name TEXT)');
$pdo->exec('CREATE TABLE material_attachment (id INTEGER PRIMARY KEY, material_id INT, type TEXT, path TEXT, is_primary INT, sort INT, deleted_at TEXT)');
$pdo->exec('CREATE TABLE material_credit (material_id INTEGER PRIMARY KEY, avg_rating REAL, review_count INT)');
$pdo->exec('CREATE TABLE listing (id INTEGER PRIMARY KEY, material_id INT, store_id INT, title TEXT, grade TEXT, price REAL, quantity REAL, warehouse_id INT, location_id INT, lead_time_days INT, status TEXT, deleted_at TEXT, expires_at TEXT, warranty_days INT, moq INT, qc_status TEXT, item_condition TEXT, certifications TEXT)');
$pdo->exec('CREATE TABLE warehouse (id INTEGER PRIMARY KEY, name TEXT)');
$pdo->exec('CREATE TABLE store (id INTEGER PRIMARY KEY, name TEXT)');
$pdo->exec('CREATE TABLE location (id INTEGER PRIMARY KEY, code TEXT)');
$pdo->exec("INSERT INTO material (id,part_number,description,deleted_at,brand_id) VALUES (1,'TE 170364-1','4Pin',NULL,1)");
$pdo->exec("INSERT INTO material (id,part_number,description,deleted_at,brand_id) VALUES (2,'GRM188','0402',NULL,2)");
$pdo->exec("INSERT INTO brand VALUES (1,'TE Connectivity'),(2,'Murata')");
$pdo->exec("INSERT INTO material_attachment VALUES (1,1,'image','/storage/materials/te.svg',1,0,NULL)");
$pdo->exec("INSERT INTO material_credit VALUES (1,4.7,18)");
$pdo->exec("INSERT INTO warehouse VALUES (1,'深圳仓')");
$pdo->exec("INSERT INTO location VALUES (1,'A-03')");
$pdo->exec("INSERT INTO listing (id,material_id,store_id,title,grade,price,quantity,warehouse_id,location_id,lead_time_days,status,deleted_at,expires_at) VALUES (1,1,1,'TE 连接器','A',18.50,1240,1,1,2,'listed',NULL,NULL)");
$pdo->exec("INSERT INTO listing (id,material_id,store_id,title,grade,price,quantity,warehouse_id,location_id,lead_time_days,status,deleted_at,expires_at) VALUES (2,2,2,'Murata 电容','B',0.12,86000,1,1,3,'listed',NULL,NULL)");
$pdo->exec("INSERT INTO listing (id,material_id,store_id,title,grade,price,quantity,warehouse_id,location_id,lead_time_days,status,deleted_at,expires_at) VALUES (3,2,2,'待审 listing','NA',1.0,10,1,1,1,'pending_review',NULL,NULL)");
$pdo->exec("INSERT INTO listing (id,material_id,store_id,title,grade,price,quantity,warehouse_id,location_id,lead_time_days,status,deleted_at,expires_at) VALUES (4,1,1,'过期连接器','A',1.0,10,1,1,1,'listed',NULL,'2020-01-01 00:00:00')");
$repo = new PdoListingRepository($pdo);

check('all 2 条', count($repo->all()) === 2);
check('pending_review 不进目录', $repo->find('p3') === null);
$one = $repo->find('p1');
check('find p1', ($one['title'] ?? '') === 'TE 连接器');
check('价格格式化', ($one['price'] ?? '') === '¥18.50');
check('库存格式化', ($one['stock'] ?? '') === '库存 1,240');
check('A 级 badge', ($one['badge'] ?? '') === 'A 级质检');
check('位置合并', str_contains((string) ($one['location'] ?? ''), '深圳仓'));
check('品牌映射', ($one['brand_name'] ?? '') === 'TE Connectivity');
check('主图映射', ($one['image_path'] ?? '') === '/storage/materials/te.svg');
check('评分映射', ($one['rating'] ?? 0) === 4.7 && ($one['review_count'] ?? 0) === 18);
check('find 不存在', $repo->find('p999') === null);
check('过期 listing 不进入目录', $repo->find('p4') === null);
check('非数字 id 拒绝', $repo->find("p1' OR '1'='1") === null);
check('接口实现', $repo instanceof MaterialRepository);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail > 0 ? 1 : 0);
