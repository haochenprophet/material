<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass = 0; $fail = 0;
function shard_check(string $label, bool $ok): void { global $pass, $fail; if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; } else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; } }
echo '分片路由 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$shards = [];
for ($i = 0; $i < 4; $i++) {
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('CREATE TABLE orders (id INTEGER PRIMARY KEY, buyer_org_id INTEGER)');
    $shards[] = $pdo;
}
$router = new ShardRouter($shards);
shard_check('4 个分片', $router->shardCount() === 4);
$k = 'buyer:1001';
$idx = $router->shardKey($k);
shard_check('稳定命中', $router->shardKey($k) === $idx && $router->shard($k) === $shards[$idx]);
shard_check('不同键可不同分片', $router->shardKey('buyer:2002') !== $idx || $router->shardKey('buyer:3003') !== $idx);
$shard = $router->shard($k);
$shard->exec("INSERT INTO orders (id,buyer_org_id) VALUES (1,1001)");
$counts = $router->fanout(fn(PDO $pdo) => ['n' => (int) $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn()]);
shard_check('fanout 聚合', array_sum(array_column($counts, 'n')) === 1);
$empty = false; try { new ShardRouter([]); } catch (InvalidArgumentException) { $empty = true; }
shard_check('空分片拒绝', $empty);
$bad = false; try { $router->shardKey('   '); } catch (InvalidArgumentException) { $bad = true; }
shard_check('空键拒绝', $bad);
$dist = [];
foreach (['buyer:1','buyer:2','buyer:3','buyer:4','project:1','project:2'] as $key) { $dist[$router->shardKey($key)] = true; }
shard_check('键可分散', count($dist) >= 2);
shard_check('字符串分片支持', (new ShardRouter(['shard-a','shard-b']))->shard('buyer:1') !== null);
echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
