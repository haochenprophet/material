<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/** Batch #14：卖家订单读模型仓储 验收（搜索索引沿用既有已提交仓储，未覆盖）。 */
$pass = 0;
$fail = 0;
function b14(string $l, bool $ok): void { global $pass, $fail; if ($ok) { $pass++; echo "  PASS  $l\n"; } else { $fail++; echo "  FAIL  $l\n"; } }
echo 'Batch14 卖家订单读模型仓储 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sc_seller_order_read (id INTEGER PRIMARY KEY AUTOINCREMENT, seller_id INTEGER, order_no TEXT, status TEXT, total REAL, buyer_name TEXT, updated_at TEXT, UNIQUE(seller_id, order_no))');
$repo = new PdoSellerOrderReadModelRepository($pdo);
$x = $repo->upsert(['seller_id' => 9, 'order_no' => 'SO-1', 'status' => 'pending', 'total' => 100, 'buyer_name' => '张*']);
$y = $repo->upsert(['seller_id' => 9, 'order_no' => 'SO-1', 'status' => 'completed', 'total' => 120, 'buyer_name' => '张*']);
b14('读模型 upsert 幂等', $x === $y && count($repo->ofSeller(9)) === 1);
b14('读模型状态更新', $repo->ofSeller(9)[0]['status'] === 'completed' && (float) $repo->ofSeller(9)[0]['total'] === 120.0);
b14('卖家汇总', $repo->totals(9) === ['orders' => 1, 'gmv' => 120.0]);
b14('空卖家汇总', $repo->totals(8) === ['orders' => 0, 'gmv' => 0.0]);
b14('非法参数拒绝', (static function () use ($repo): bool { try { $repo->upsert(['seller_id' => 0, 'order_no' => '', 'status' => 'x', 'total' => 0]); } catch (InvalidArgumentException) { return true; } return false; })());
$repo->upsert(['seller_id' => 8, 'order_no' => 'SO-2', 'status' => 'shipped', 'total' => 50]);
b14('多卖家务隔离', $repo->totals(8)['orders'] === 1 && $repo->totals(9)['orders'] === 1);
b14('读模型规则 3 条', count(PdoSellerOrderReadModelRepository::rules()) === 3);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
