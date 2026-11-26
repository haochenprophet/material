<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/** Batch #9：M06 库存履约服务 + M09 安全合规服务 验收。 */
$pass = 0;
$fail = 0;
function b9(string $l, bool $ok): void { global $pass, $fail; if ($ok) { $pass++; echo "  PASS  $l\n"; } else { $fail++; echo "  FAIL  $l\n"; } }
echo 'Batch9 M06/M09 服务 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

$svc = new InventoryFulfilmentService();
b9('可用量', $svc->available(100, 30) === 70.0 && $svc->available(10, 20) === 0.0);
$r = $svc->reserve(70, 50);
b9('预占成功带过期', $r['allowed'] === true && $r['expires_at'] !== null);
$r2 = $svc->reserve(10, 50);
b9('库存不足拒绝', $r2['allowed'] === false && $r2['shortage'] === 40.0);
$now = time();
$plan = $svc->releasePlan([
    ['id' => 1, 'expires_at' => date('Y-m-d H:i:s', $now - 60), 'qty' => 5],
    ['id' => 2, 'expires_at' => date('Y-m-d H:i:s', $now + 600), 'qty' => 8],
], $now);
b9('释放计划', $plan['release'] === [1] && $plan['reclaim_qty'] === 5.0);
$replenish = $svc->replenishPlan([['material_id' => 1, 'warehouse_id' => 1, 'on_hand' => 5, 'reserved' => 0, 'safety_stock' => 10, 'reorder_point' => 20]]);
b9('补货建议', $replenish['stats']['critical'] === 1 && $replenish['items'][0]['suggest_qty'] > 0);
b9('SLA 分级', $svc->deliverySla(12)['level'] === 'ok' && $svc->deliverySla(40)['level'] === 'tight' && $svc->deliverySla(72)['breach'] === true);
b9('库存履约规则 4 条', count(InventoryFulfilmentService::rules()) === 4);

$sec = new SecurityComplianceService();
$risk = $sec->accountRisk(['password_age_days' => 200, 'mfa' => false, 'failed_logins' => 6, 'role' => 'owner']);
b9('高风险账号', $risk['level'] === 'high' && $risk['require_reset'] === true && count($risk['reasons']) >= 3);
$low = $sec->accountRisk(['password_age_days' => 10, 'mfa' => true, 'failed_logins' => 0]);
b9('低风险账号', $low['level'] === 'low' && $low['score'] === 0);
$export = $sec->exportCheck(['rows' => 10, 'columns' => ['id', 'email'], 'purpose' => '对账', 'role' => 'buyer']);
b9('导出合规含脱敏列', $export['allowed'] === true && $export['masked_columns'] === ['email']);
$masked = $sec->maskRow(['email' => 'a@b.com', 'phone' => '13800001111', 'name' => '张三']);
b9('行级脱敏', $masked['masked']['name'] === '张三' && $masked['columns'] === ['email', 'phone']);
$e1 = ['payload' => 'a'];
$e1['hash'] = hash('sha256', '|a');
$e2 = ['payload' => 'b'];
$e2['hash'] = hash('sha256', $e1['hash'] . '|b');
b9('审计链完整', $sec->auditChainOk([$e1, $e2])['ok'] === true);
b9('审计链断裂检出', $sec->auditChainOk([$e1, ['payload' => 'b', 'hash' => 'bad']])['ok'] === false);
b9('安全合规规则 4 条', count(SecurityComplianceService::rules()) === 4);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
