<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Wave 3：分区计划账本 / 搜索同步服务 / 搜索降级 / RFQ 分片 / 预占守卫 / 工作台 / 导出 / 容量告警 验收。
 */
$pass = 0;
$fail = 0;
function w3_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}

echo 'Wave3 运营底座 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// -------------------------------------------------- 分区计划账本
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sc_material_partition_plan (id INTEGER PRIMARY KEY AUTOINCREMENT, table_name TEXT, partition_name TEXT, range_min INTEGER, range_max INTEGER, strategy TEXT, status TEXT DEFAULT "planned", ddl_text TEXT, created_at TEXT, UNIQUE(table_name, partition_name))');
$planRepo = new PdoMaterialPartitionPlanRepository($pdo);
$plan = MaterialPartitionPlanner::plan(10_000_000, 10_000_000);
$ids = $planRepo->record($plan);
w3_check('计划记录 5 个分区', count($ids) === 5 && count($planRepo->listByTable('material')) === 5);
w3_check('计划幂等', count($planRepo->record($plan)) === 5 && count($planRepo->listByTable('material')) === 5);
w3_check('区间覆盖校验', $planRepo->assertCoverage('material') === true);
w3_check('标记 applied', $planRepo->markApplied('material') === 5 && $planRepo->listByTable('material')[0]['status'] === 'applied');
w3_check('重复标记 0 行', $planRepo->markApplied('material') === 0);
$emptyPlan = false;
try { $planRepo->assertCoverage('nope'); } catch (DomainException) { $emptyPlan = true; }
w3_check('无计划拒绝覆盖校验', $emptyPlan);

// -------------------------------------------------- 搜索同步服务（注入式发送器）
$calls = 0;
$failTwice = 2;
$sender = function (array $bulk) use (&$calls, &$failTwice): array {
    $calls++;
    if ($failTwice > 0) { $failTwice--; return ['ok' => false, 'status' => 503]; }
    return ['ok' => true, 'status' => 200];
};
$sync = new SearchSyncService($sender, 3);
$events = [];
for ($i = 1; $i <= 3; $i++) { $events[] = ['type' => 'material', 'id' => $i, 'op' => 'upsert']; }
$result = $sync->sync($events);
w3_check('同步重试后成功', $result['sent'] === 1 && $result['retried'] === 2 && $calls === 3);
w3_check('bulk 行数统计', $result['lines'] === 6);
$calls2 = 0;
$bad = new SearchSyncService(function (array $b) use (&$calls2): array { $calls2++; return ['ok' => false, 'status' => 400]; }, 5);
$r400 = $bad->sync($events);
w3_check('4xx 不重试', $r400['failed'] === 1 && $r400['dead'] === 3 && $calls2 === 1);
w3_check('退避序列', SearchSyncService::retryDelayMs(1) === 200 && SearchSyncService::retryDelayMs(3) === 800 && SearchSyncService::retryDelayMs(9) === 12800);
w3_check('同步规则 4 条', count(SearchSyncService::rules()) === 4);

// -------------------------------------------------- 搜索降级
w3_check('正常搜索', SearchDegradationPolicy::decide(['search_ok' => true, 'cache_ok' => true, 'db_ok' => true])['mode'] === 'normal');
w3_check('索引延迟降级缓存', SearchDegradationPolicy::decide(['search_ok' => true, 'cache_ok' => true, 'db_ok' => true, 'index_lag_seconds' => 120])['mode'] === 'cache_only');
w3_check('搜索不可用降级 DB', SearchDegradationPolicy::decide(['search_ok' => false, 'cache_ok' => false, 'db_ok' => true])['mode'] === 'db_fallback');
w3_check('全不可用仅筛选', SearchDegradationPolicy::decide(['search_ok' => false, 'cache_ok' => false, 'db_ok' => false])['mode'] === 'filters_only');
w3_check('页面策略结果上限', SearchDegradationPolicy::pagePolicy(['search_ok' => false, 'cache_ok' => false, 'db_ok' => true])['max_results'] === 20);

// -------------------------------------------------- RFQ 分片 + 预占
$map = new ScaleShardMap();
$rfq = new RfqShardPolicy($map);
$r = $rfq->rfqTarget(12345);
w3_check('RFQ 按买家分片', $r['shard'] === 12345 % 16 && $r['key'] === 'buyer_enterprise_id');
$q = $rfq->quoteTarget(54321);
w3_check('报价按供应商分片', $q['key'] === 'supplier_enterprise_id');
$sameShard = $rfq->matchPlan(10, 10);
w3_check('同分片允许 JOIN', $sameShard['strategy'] === 'same_shard_join_allowed');
$diffShard = $rfq->matchPlan(1, 2);
w3_check('跨分片走事件读模型', $diffShard['strategy'] === 'event_driven_read_model' && count($diffShard['steps']) === 3);
$key = InventoryReservationGuard::key(7, 3, 11);
w3_check('预占键', $key === 'r:7:3:11');
w3_check('可用量不为负', InventoryReservationGuard::available(100, 130) === 0.0 && InventoryReservationGuard::available(100, 30) === 70.0);
w3_check('预占允许', InventoryReservationGuard::canReserve(70, 50)['allowed'] === true);
w3_check('库存不足拒绝', InventoryReservationGuard::canReserve(10, 50)['reason'] === 'insufficient_available');
$exp = InventoryReservationGuard::expiresAt(30, 1_700_000_000);
w3_check('过期时间计算', $exp === date('Y-m-d H:i:s', 1_700_000_000 + 1800));
w3_check('过期判定', InventoryReservationGuard::isExpired($exp, 1_700_000_000 + 1801) === true);
w3_check('续期', InventoryReservationGuard::extend($exp, 10, 1_700_000_000) === date('Y-m-d H:i:s', 1_700_000_000 + 2400));
w3_check('规则 4 条', count(InventoryReservationGuard::rules()) === 4 && count($rfq->rules()) === 4);

// -------------------------------------------------- 工作台 + 导出 + 容量告警
w3_check('买家工作台 5 模块', count(RoleWorkbench::modules('buyer')) === 5);
w3_check('多角色切换', RoleWorkbench::forRoles(['buyer', 'seller'])['tabs'][1]['role'] === 'seller');
w3_check('模块可见性', RoleWorkbench::canSee('seller', 'listings') && !RoleWorkbench::canSee('buyer', 'listings'));
w3_check('角色模块汇总', RoleWorkbench::summary()['merchant'] === 5);

$export = ExportGuard::plan(['rows' => 500, 'columns' => ['id', 'name', 'email'], 'purpose' => '月度对账', 'role' => 'buyer']);
w3_check('导出允许并标记脱敏列', $export['allowed'] === true && $export['masked_columns'] === ['email']);
$blocked = ExportGuard::plan(['rows' => 10, 'columns' => ['id', 'password'], 'purpose' => 'x', 'role' => 'buyer']);
w3_check('禁止列拦截', $blocked['allowed'] === false && in_array('blocked_columns:password', $blocked['reasons'], true));
$tooMany = ExportGuard::plan(['rows' => 60_000, 'columns' => ['id'], 'purpose' => 'x', 'role' => 'admin', 'tenant_scope' => true]);
w3_check('超行数拦截', $tooMany['allowed'] === false);
$noPurpose = ExportGuard::plan(['rows' => 10, 'columns' => ['id'], 'purpose' => '', 'role' => 'buyer']);
w3_check('缺用途拦截', $noPurpose['reasons'] === ['purpose_required']);

$healthy = CapacityAlertRules::evaluate(['shard_rows' => ['party0' => 100_000], 'disk_used_pct' => 40.0, 'plan_blocked' => 0, 'plan_total' => 100]);
w3_check('容量正常无告警', $healthy === [] && CapacityAlertRules::isHealthy($healthy));
$alerts = CapacityAlertRules::evaluate(['shard_rows' => ['material3' => 11_000_000], 'disk_used_pct' => 90.0, 'plan_blocked' => 5, 'plan_total' => 100]);
w3_check('严重告警优先', count($alerts) >= 3 && $alerts[0]['level'] === 'critical' && CapacityAlertRules::isHealthy($alerts) === false);
w3_check('阈值导出', CapacityAlertRules::thresholds()['shard_critical_rows'] === 10_000_000);

// -------------------------------------------------- /workbench 页面
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/workbench?roles=buyer,seller&role=seller';
$_SERVER['HTTP_HOST'] = '127.0.0.1';
$_GET = ['roles' => 'buyer,seller', 'role' => 'seller'];
ob_start();
try {
    CuiRouter::dispatch();
    $html = (string) ob_get_clean();
    $ok = true;
} catch (Throwable) {
    ob_end_clean();
    $html = '';
    $ok = false;
}
w3_check('工作台页面渲染', $ok && strlen($html) > 3000 && str_contains($html, '角色工作台'));
w3_check('工作台角色切换与模块', str_contains($html, '卖家') && str_contains($html, '我的物料'));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
