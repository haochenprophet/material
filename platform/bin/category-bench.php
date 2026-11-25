<?php
declare(strict_types=1);

/**
 * 品类报价查询压测（SQLite 合成 25,270 条）。
 * 用法：php platform/bin/category-bench.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE store (id INTEGER PRIMARY KEY,name TEXT,slug TEXT,rating REAL,rating_count INT)');
$pdo->exec('CREATE TABLE material (id INTEGER PRIMARY KEY,part_number TEXT,name TEXT,description TEXT,attributes_summary TEXT,subcategory_key TEXT,category_key TEXT,deleted_at TEXT)');
$pdo->exec('CREATE TABLE listing (id INTEGER PRIMARY KEY,title TEXT,price REAL,currency TEXT,quantity REAL,moq REAL,lead_time_days INT,grade TEXT,item_condition TEXT,warranty_days INT,status TEXT,deleted_at TEXT,material_id INT,store_id INT)');
$pdo->exec('CREATE INDEX idx_bench_material ON material(category_key,subcategory_key)');
$pdo->exec('CREATE INDEX idx_bench_listing ON listing(material_id,status,price)');
$stores = [['华强北工控优选','hqb'],['苏州余料科技','sz']];
$st = $pdo->prepare('INSERT INTO store VALUES (?,?,?,4.8,12)');
foreach ($stores as $i => $s) { $st->execute([$i + 1, $s[0], $s[1]]); }
$cats = array_keys(require PLATFORM_PATH . '/config/category-pages.php');
$total = 25270;
$pdo->beginTransaction();
$mi = $pdo->prepare('INSERT INTO material VALUES (?,?,?,?,?,?,?,NULL)');
$li = $pdo->prepare('INSERT INTO listing VALUES (?,?,?,?,?,?,?,?,?,?,?,NULL,?,?)');
for ($i = 1; $i <= $total; $i++) {
    $cat = $cats[$i % count($cats)];
    $mi->execute([$i, 'P' . $i, 'Part ' . $i, 'synthetic', '{}', 'other', $cat]);
    $li->execute([$i, 'Offer ' . $i, 0.01 + ($i % 500) / 100, 'CNY', 100 + ($i % 1000), 1, 1 + ($i % 20), 'A', 'surplus', 30, 'listed', $i, 1 + ($i % 2)]);
}
$pdo->commit();
$repo = new PdoCategoryCatalogRepository($pdo);
$times = [];
for ($i = 0; $i < 80; $i++) {
    $t = microtime(true);
    $repo->offers('resistor', ['sort' => 'price_asc'], 24, 0);
    $times[] = (microtime(true) - $t) * 1000;
}
sort($times);
$p95 = $times[(int) floor(count($times) * 0.95) - 1] ?? end($times);
printf("rows=%d queries=80 p50=%.2fms p95=%.2fms\n", $total, $times[40] ?? 0, $p95);
echo 'budget p95<300ms: ' . ($p95 < 300 ? 'PASS' : 'FAIL') . PHP_EOL;
exit($p95 < 300 ? 0 : 1);
