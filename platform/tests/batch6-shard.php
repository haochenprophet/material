<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/** Batch #6：分片注册仓储 + 容量服务 验收（内存 SQLite，不执行迁移）。 */
$pass = 0;
$fail = 0;
function b6(string $l, bool $ok): void { global $pass, $fail; if ($ok) { $pass++; echo "  PASS  $l\n"; } else { $fail++; echo "  FAIL  $l\n"; } }
echo 'Batch6 分片注册/容量服务 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sc_shard_map (id INTEGER PRIMARY KEY AUTOINCREMENT, entity_type TEXT, shard_no INTEGER, hash_min INTEGER, hash_max INTEGER, dsn_hint TEXT, status TEXT DEFAULT "planned", created_at TEXT, updated_at TEXT, UNIQUE(entity_type, shard_no))');
$repo = new PdoShardRegistryRepository($pdo);
$id1 = $repo->register('enterprise', 0, 'shard-enterprise-0', 'online');
$id2 = $repo->register('enterprise', 0, 'shard-enterprise-0', 'online');
b6('注册幂等', $id1 === $id2 && count($repo->of('enterprise')) === 1);
b6('非法状态拒绝', (static function () use ($repo): bool { try { $repo->setStatus(1, 'gone'); } catch (InvalidArgumentException) { return true; } return false; })());
$repo->setStatus($id1, 'draining');
b6('状态迁移', $repo->of('enterprise')[0]['status'] === 'draining');
b6('同状态幂等', $repo->setStatus($id1, 'draining') === true);
$missingShard=false;try{$repo->setStatus(99999,'online');}catch(RuntimeException){$missingShard=true;}
b6('不存在分片拒绝', $missingShard);
$repo->register('material', 0, 'm0', 'planned');
$s = $repo->summary();
b6('汇总统计', $s['total'] === 2 && $s['planned'] === 1);
b6('注册规则 4 条', count(PdoShardRegistryRepository::rules()) === 4);

$svc = new CapacityService($repo);
$n = $svc->ensureDefaultPlan();
b6('默认分片规划注册 36 片', $n === 36);
$dash = $svc->dashboard();
b6('看板分片/容量/告警', isset($dash['shards']['material'], $dash['capacity']['material']) && is_array($dash['alerts']));
b6('看板健康', $dash['health'] === 'healthy');
b6('迁移检查：目标未 online 拒绝', $svc->assertMigratable('enterprise', 0, 2)['ok'] === false);
$repo->register('enterprise', 2, 'shard-enterprise-2', 'online');
b6('迁移检查：目标 online 放行', $svc->assertMigratable('enterprise', 0, 2)['ok'] === true);
b6('容量服务规则 4 条', count(CapacityService::rules()) === 4);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
