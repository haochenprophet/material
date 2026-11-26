<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * 10 万买家/卖家/商家/企业 + 1000 万物料 的规模底座验收。
 * 覆盖：全局 ID、分片映射、角色模型、角色仓储、容量估算、跨库关联规则。
 * 使用内存 SQLite，不连接任何真实数据库，不写任何生产数据。
 */

$pass = 0;
$fail = 0;
function sc_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}

echo '规模底座 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// ---------------------------------------------------------------- 1. GlobalId
$ids = [];
$unique = true;
for ($i = 0; $i < 2000; $i++) {
    $id = GlobalId::next(3);
    if (isset($ids[$id])) { $unique = false; }
    $ids[$id] = true;
}
sc_check('全局 ID 2000 个不重复', $unique && count($ids) === 2000);
$one = (string) array_key_first($ids);
$parsed = GlobalId::parse($one);
sc_check('全局 ID 可解析分片', $parsed['shard'] === 3);
sc_check('全局 ID 长度适配 BIGINT', strlen($one) <= 19 && ctype_digit($one));
sc_check('全局 ID 非法值拒绝', !GlobalId::isValid('abc') && !GlobalId::isValid('') && GlobalId::isValid($one));
sc_check('全局 ID 分片取模', GlobalId::shardOf($one, 4) === 3);
$k1 = GlobalId::shardForKey('E-10086', 4);
$k2 = GlobalId::shardForKey('E-10086', 4);
sc_check('业务键分片稳定', $k1 === $k2 && $k1 >= 0 && $k1 < 4);
$tooBigShard = false;
try { GlobalId::next(2000); } catch (InvalidArgumentException) { $tooBigShard = true; }
sc_check('分片号越界拒绝', $tooBigShard);

// ------------------------------------------------------------- 2. ScaleShardMap
$map = new ScaleShardMap();
sc_check('默认分片规划 4/8/16', $map->shardCount('enterprise') === 4 && $map->shardCount('material') === 8 && $map->shardCount('order') === 16);
sc_check('分片键名称', $map->shardKeyName('enterprise') === 'enterprise_id' && $map->shardKeyName('material') === 'material_id');
$buckets = [0, 0, 0, 0];
for ($i = 1; $i <= 10000; $i++) { $buckets[$map->shardFor('enterprise', $i)]++; }
sc_check('数字键取模均匀', $buckets === [2500, 2500, 2500, 2500]);
sc_check('物料 1000 万 → 8 分片', $map->describe(['material' => 10_000_000])['material']['rows_per_shard_at_scale'] === 1_250_000);
$unknown = false;
try { $map->shardFor('invoice', 1); } catch (InvalidArgumentException) { $unknown = true; }
sc_check('未知实体类型拒绝', $unknown);
$emptyKey = false;
try { $map->shardFor('enterprise', ''); } catch (InvalidArgumentException) { $emptyKey = true; }
sc_check('空分片键拒绝', $emptyKey);
$textKey = $map->shardFor('enterprise', 'E-10086');
sc_check('文本键可路由', $textKey >= 0 && $textKey < 4);

// ---------------------------------------------------------------- 3. PartyRole
sc_check('四种商业角色', count(PartyRole::ROLES) === 4 && PartyRole::label('buyer') === '买家');
sc_check('角色档案表映射', PartyRole::profileTable('seller') === 'sc_seller_profile');
sc_check('状态机 active→suspended', PartyRole::canTransition('active', 'suspended'));
sc_check('状态机 closed 为终态', !PartyRole::canTransition('closed', 'active'));
$badTrans = false;
try { PartyRole::assertTransition('pending', 'suspended'); } catch (DomainException) { $badTrans = true; }
sc_check('非法状态迁移拒绝', $badTrans);
sc_check('双角色识别', PartyRole::summary(['buyer', 'seller'])['dual_role'] === true);
sc_check('单角色非双角色', PartyRole::summary(['buyer'])['dual_role'] === false);
$badRole = false;
try { PartyRole::assertRole('admin'); } catch (InvalidArgumentException) { $badRole = true; }
sc_check('非法角色拒绝', $badRole);

// ------------------------------------------------- 4. PdoPartyRepository (SQLite)
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sc_enterprise (id INTEGER PRIMARY KEY)');
$pdo->exec('CREATE TABLE sc_party_role (id INTEGER PRIMARY KEY AUTOINCREMENT, enterprise_id INTEGER NOT NULL, role TEXT NOT NULL, status TEXT NOT NULL DEFAULT "pending", activated_at TEXT, created_at TEXT, updated_at TEXT, UNIQUE(enterprise_id, role))');
$pdo->exec('CREATE TABLE sc_buyer_profile (id INTEGER PRIMARY KEY AUTOINCREMENT, enterprise_id INTEGER NOT NULL UNIQUE, procurement_categories TEXT, monthly_budget_level TEXT DEFAULT "small", payment_terms_days INTEGER DEFAULT 0, preferred_regions TEXT, procurement_note TEXT, created_at TEXT, updated_at TEXT)');
$pdo->exec('CREATE TABLE sc_seller_profile (id INTEGER PRIMARY KEY AUTOINCREMENT, enterprise_id INTEGER NOT NULL UNIQUE, supply_categories TEXT, capacity_note TEXT, lead_time_days INTEGER DEFAULT 0, delivery_regions TEXT, supply_note TEXT, created_at TEXT, updated_at TEXT)');
$pdo->exec('CREATE TABLE sc_merchant_profile (id INTEGER PRIMARY KEY AUTOINCREMENT, enterprise_id INTEGER NOT NULL UNIQUE, store_name TEXT, store_slug TEXT, commission_plan TEXT DEFAULT "standard", settlement_cycle TEXT DEFAULT "monthly", store_status TEXT DEFAULT "none", created_at TEXT, updated_at TEXT)');
$pdo->exec('CREATE TABLE sc_enterprise_profile (id INTEGER PRIMARY KEY AUTOINCREMENT, enterprise_id INTEGER NOT NULL UNIQUE, legal_name TEXT, registration_no TEXT, tax_no TEXT, capital REAL DEFAULT 0, founded_year INTEGER DEFAULT 0, employee_count INTEGER DEFAULT 0, qualification_note TEXT, created_at TEXT, updated_at TEXT)');
$repo = new PdoPartyRepository($pdo);
$r1 = $repo->openRole(1, 'buyer');
$r1again = $repo->openRole(1, 'buyer');
sc_check('角色开通幂等', $r1['created'] === true && $r1again['created'] === false && $r1again['id'] === $r1['id']);
sc_check('角色初始 pending', $repo->statusOf(1, 'buyer') === 'pending');
sc_check('pending→active', $repo->setStatus(1, 'buyer', 'active') === true && $repo->statusOf(1, 'buyer') === 'active');
$badSet = false;
try { $repo->setStatus(1, 'buyer', 'pending'); } catch (DomainException) { $badSet = true; }
sc_check('非法状态迁移拒绝', $badSet);
$closed = $repo->setStatus(1, 'buyer', 'closed');
$cannotReactivate = false;
try { $repo->setStatus(1, 'buyer', 'active'); } catch (DomainException) { $cannotReactivate = true; }
sc_check('closed 后不可再激活', $closed && $cannotReactivate);
$repo->openRole(2, 'seller');
$repo->openRole(2, 'merchant');
$repo->openRole(3, 'buyer');
sc_check('多角色主体', count($repo->rolesOf(2)) === 2);
$counts = $repo->countByRole();
sc_check('按角色计数', $counts['buyer'] === 2 && $counts['seller'] === 1 && $counts['merchant'] === 1 && $counts['enterprise'] === 0);
for ($i = 10; $i < 35; $i++) { $repo->openRole($i, 'seller', 'active'); }
$page1 = $repo->listByRole('seller', null, 10);
sc_check('角色游标分页', count($page1['items']) === 10 && is_int($page1['next_cursor']));
$page2 = $repo->listByRole('seller', $page1['next_cursor'], 10);
sc_check('游标第二页不重叠', count($page2['items']) === 10 && (int) $page2['items'][0]['id'] > (int) $page1['items'][9]['id']);
$pid = $repo->upsertProfile(1, 'buyer', ['procurement_categories' => '电阻/电容', 'payment_terms_days' => 30, 'evil_column' => 'x']);
$pid2 = $repo->upsertProfile(1, 'buyer', ['procurement_categories' => '电阻/电容/连接器', 'payment_terms_days' => 45]);
$profile = $repo->profileOf(1, 'buyer');
sc_check('买家档案 upsert', $pid > 0 && $pid2 === $pid && $profile['procurement_categories'] === '电阻/电容/连接器' && (int) $profile['payment_terms_days'] === 45);
$blankProfile = $repo->profileOf(2, 'buyer');
sc_check('未建档返回 null', $blankProfile === null);
$badOpen = false;
try { $repo->openRole(5, 'admin'); } catch (InvalidArgumentException) { $badOpen = true; }
sc_check('仓储非法角色拒绝', $badOpen);

// ------------------------------------------------- 5. MaterialCapacityPlanner
$m = MaterialCapacityPlanner::estimate(10_000_000, ['row_bytes' => 1_200, 'index_factor' => 0.9]);
sc_check('1000 万物料走分区', $m['mode'] === 'partitioned' && $m['partitions'] === 5 && $m['shards'] === 1);
sc_check('1000 万物料体量合理', $m['data_gb'] > 10 && $m['data_gb'] < 15 && $m['total_gb'] > $m['per_replica_gb']);
$p = MaterialCapacityPlanner::estimate(400_000, ['row_bytes' => 900]);
sc_check('40 万主体单表', $p['mode'] === 'single_table' && $p['partitions'] === 1);
$l = MaterialCapacityPlanner::estimate(30_000_000, ['row_bytes' => 700]);
sc_check('3000 万条目分片', $l['mode'] === 'sharded' && $l['shards'] >= 2);
$ds = MaterialCapacityPlanner::targetDataset();
sc_check('目标数据集覆盖 8 类', count($ds) === 8 && isset($ds['material']) && isset($ds['enterprise']));
$decision = MaterialCapacityPlanner::partyDecision(400_000);
sc_check('主体不拆 4 库的结论', $decision['decision'] === 'same_database_multi_role' && $decision['shards'] <= 4);
$neg = false;
try { MaterialCapacityPlanner::estimate(-1); } catch (InvalidArgumentException) { $neg = true; }
sc_check('负行数拒绝', $neg);

// --------------------------------------------------- 6. CrossShardJoinPlan
$planner = new CrossShardJoinPlan();
$plan = $planner->plan(['left' => 'material', 'right' => 'enterprise', 'keys' => range(1, 1200)]);
sc_check('跨库关联取数步骤', count($plan['steps']) === 4 && $plan['batch'] === 500 && $plan['merge'] === 'hash_join_in_app');
sc_check('跨库关联禁用清单', isset($plan['forbidden']['cross_database_join']) && isset($plan['forbidden']['distributed_transaction']));
$okSql = $planner->inspectSql('SELECT * FROM sc_party_role r JOIN sc_buyer_profile p ON p.enterprise_id = r.enterprise_id');
sc_check('同库 JOIN 允许', $okSql['ok'] === true && $okSql['blocked'] === false);
$badSql = $planner->inspectSql('SELECT * FROM sc_party_role r JOIN shard2.sc_buyer_profile p ON p.enterprise_id = r.enterprise_id');
sc_check('跨库 JOIN 拦截', $badSql['blocked'] === true && count($badSql['reasons']) >= 1);
$xaSql = $planner->inspectSql('XA START "x1"');
sc_check('XA 事务拦截', $xaSql['blocked'] === true);
sc_check('边界规则 5 条', count($planner->rules()) === 5);
$badPlan = false;
try { $planner->plan(['left' => 'material', 'right' => '']); } catch (InvalidArgumentException) { $badPlan = true; }
sc_check('缺实体拒绝', $badPlan);

// ------------------------------------------------- 7. 页面：/scale 架构容量看板
Auth::attempt(Auth::source() === 'db' ? 'dbadmin@demo' : 'admin@demo', 'demo123');
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/scale';
$_SERVER['HTTP_HOST'] = '127.0.0.1';
ob_start();
try {
    CuiRouter::dispatch();
    $scaleHtml = (string) ob_get_clean();
    $scaleOk = true;
} catch (Throwable $e) {
    ob_end_clean();
    $scaleHtml = '';
    $scaleOk = false;
}
sc_check('页面 /scale 渲染 200', $scaleOk && strlen($scaleHtml) > 5000);
sc_check('页面含关键规模数字', str_contains($scaleHtml, '10,000,000') && str_contains($scaleHtml, 'material_id')
    && str_contains($scaleHtml, '100,000') && str_contains($scaleHtml, '跨库'));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
