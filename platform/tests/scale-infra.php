<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Wave 2：分片基础设施（一致性哈希/游标分页/订单路由/脱敏/SLO）验收。
 */
$pass = 0;
$fail = 0;
function si_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}

echo '规模基础设施 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// ---------------------------------------------------------- 一致性哈希环
$keys = [];
for ($i = 1; $i <= 2000; $i++) { $keys[] = 'E-' . $i; }
$ring = new ConsistentHashRing(['party0', 'party1', 'party2', 'party3']);
si_check('环分片数', $ring->shardCount() === 4);
$loc = $ring->locate('E-10086');
si_check('定位返回已知分片', in_array($loc, $ring->shards(), true));
si_check('同键稳定', $ring->locate('E-10086') === $loc);
$impact = $ring->expansionImpact($keys, 'party4');
si_check('扩容后分片数 5', $ring->shardCount() === 5);
si_check('扩容迁移比例 < 30%', $impact['moved'] > 0 && $impact['pct'] < 30.0);
$emptyRing = new ConsistentHashRing();
$throw = false;
try { $emptyRing->locate('x'); } catch (DomainException) { $throw = true; }
si_check('空环拒绝定位', $throw);
$dup = new ConsistentHashRing(['a', 'a']);
si_check('重复分片去重', $dup->shardCount() === 1);

// --------------------------------------------------------------- 游标分页
$c = CursorPaginator::encode(['id' => 'SCALE-00042', 'sort' => 'desc']);
si_check('游标编码/解码', CursorPaginator::decode($c)['id'] === 'SCALE-00042');
si_check('非法游标返回 null', CursorPaginator::decode('!!!') === null && CursorPaginator::decode('') === null);
$clause = CursorPaginator::clause($c, 'id', 'desc');
si_check('keyset 片段', str_contains($clause['clause'], 'id < ?') && $clause['args'] === ['SCALE-00042']);
si_check('空游标无片段', CursorPaginator::clause(null)['clause'] === '');
$rows = [['id' => 3], ['id' => 2], ['id' => 1]];
$page = CursorPaginator::paginate($rows, 2);
si_check('分页截断与 next_cursor', count($page['items']) === 2 && $page['next_cursor'] !== null);
si_check('末页无 next', CursorPaginator::paginate([['id' => 1]], 2)['next_cursor'] === null);
$deep = false;
try { CursorPaginator::assertPages(1001, 1000); } catch (DomainException) { $deep = true; }
si_check('深分页保护', $deep);

// --------------------------------------------------------------- 订单分片
$map = new ScaleShardMap();
$router = new OrderShardRouter($map);
$w = $router->writeTarget(12345);
si_check('订单写路由', $w['shard'] === 12345 % 16 && $w['transaction'] === 'single_shard' && $w['cross_shard'] === false);
$r = $router->readTarget(12345, 'sales_order');
si_check('订单读路由', $r['shard'] === $w['shard'] && str_contains($r['sql'], 'buyer_enterprise_id'));
$badTable = false;
try { $router->readTarget(1, 'material'); } catch (InvalidArgumentException) { $badTable = true; }
si_check('非订单表拒绝', $badTable);
$sv = $router->sellerView(9);
si_check('卖家视图走读模型', $sv['allowed'] === false && $sv['reason'] === 'orders_sharded_by_buyer');
$bp = $router->batchPlan([1, 2, 3, 16, 17, 32]);
si_check('批量按分片分组', $bp['shard_count'] >= 2 && $bp['max_parallel'] >= 2);
si_check('订单规则 4 条', count($router->rules()) === 4);

// --------------------------------------------------------------- 脱敏
si_check('邮箱脱敏', PiiMasker::email('zhangsan@example.com') === 'zh******@example.com');
si_check('手机脱敏', PiiMasker::phone('13812345678') === '138****5678');
si_check('身份证脱敏', (bool) preg_match('/^9144\*{9}678X$/', PiiMasker::idNumber('9144030012345678X')));
si_check('银行卡脱敏', PiiMasker::bankCard('6222 0202 0000 1234 567') === '6222' . str_repeat('*', 11) . '4567');
$masked = PiiMasker::row(['email' => 'a@b.com', 'phone' => '13800001111', 'name' => '张三']);
si_check('行级脱敏保留非敏感列', $masked['name'] === '张三' && $masked['email'] !== 'a@b.com' && $masked['phone'] !== '13800001111');
si_check('脱敏列审计', PiiMasker::auditColumns(['email' => 'x@y.com', 'name' => 'n']) === ['email']);

// --------------------------------------------------------------- SLO 预算
$slo = SloBudgetCalculator::assess(0.999, 30, 0.0005);
si_check('SLO 预算剩余', $slo['allowed_minutes'] > $slo['consumed_minutes'] && $slo['status'] === 'healthy');
$bad = SloBudgetCalculator::assess(0.999, 30, 0.002);
si_check('预算耗尽判定', $bad['status'] === 'exhausted' && $bad['gate_deny_release'] === true);
si_check('发布门禁拒绝', count(SloBudgetCalculator::releaseGate($bad)) >= 1);
si_check('门禁放行', SloBudgetCalculator::releaseGate($slo) === []);
$fleet = SloBudgetCalculator::fleet(['api' => $slo, 'search' => $bad]);
si_check('多服务取最差', $fleet['worst']['service'] === 'search' && $fleet['release_blocked'] === true);
$badTarget = false;
try { SloBudgetCalculator::assess(1.2); } catch (InvalidArgumentException) { $badTarget = true; }
si_check('非法目标拒绝', $badTarget);

// --------------------------------------------------------------- 跨分片 SQL 守卫脚本
$cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(PLATFORM_PATH . '/bin/check-cross-shard-sql.php') . ' --json 2>&1';
$out = [];
$code = 0;
exec($cmd, $out, $code);
$report = json_decode(implode("\n", $out), true);
si_check('跨库 SQL 守卫可运行', $code === 0 && is_array($report) && isset($report['scanned']));
si_check('守卫扫描到文件', ($report['scanned'] ?? 0) > 50);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
