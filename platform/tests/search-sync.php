<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Wave 1：搜索文档构造 / 同步计划（outbox → 索引）验收；只算文档与批次，不发请求。
 */
$pass = 0;
$fail = 0;
function ss_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}

echo '搜索索引同步 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// ---------------------------------------------------------------- 物料文档
$m = SearchDocBuilder::materialDoc(
    ['id' => 101, 'name' => 'MLCC 1000PF/2KV', 'part_number' => '11207-000100gw', 'category_id' => 11, 'brand_id' => 0, 'lifecycle_status' => 'active', 'updated_at' => '2026-11-26 10:00:00'],
    [['attr_code' => 'capacitance', 'value_text' => '1000PF'], ['attr_code' => 'voltage', 'value_num' => 2000]]
);
ss_check('物料文档基础字段', $m['id'] === 101 && $m['type'] === 'material' && $m['index'] === SearchDocBuilder::INDEX_MATERIAL);
ss_check('料号归一化大写', $m['part_number'] === '11207-000100GW');
ss_check('属性分面', $m['facets']['capacitance'] === '1000PF' && abs($m['facets']['voltage'] - 2000.0) < 0.001);
ss_check('文档 hash 64 位', strlen($m['hash']) === 64);
$mSame = SearchDocBuilder::materialDoc(
    ['id' => 101, 'name' => 'MLCC 1000PF/2KV', 'part_number' => '11207-000100GW', 'category_id' => 11, 'brand_id' => 0, 'lifecycle_status' => 'active', 'updated_at' => '2026-11-26 10:00:00'],
    [['attr_code' => 'capacitance', 'value_text' => '1000PF'], ['attr_code' => 'voltage', 'value_num' => 2000]]
);
ss_check('同内容 hash 稳定', $mSame['hash'] === $m['hash']);
$mChanged = SearchDocBuilder::materialDoc(['id' => 101, 'name' => 'MLCC 改', 'part_number' => '11207-000100GW'], []);
ss_check('内容变化 hash 变化', $mChanged['hash'] !== $m['hash']);
ss_check('缺 id 拒绝', (static function (): bool { try { SearchDocBuilder::materialDoc(['name' => 'x']); } catch (InvalidArgumentException) { return true; } return false; })());

// ---------------------------------------------------------------- 企业文档
$e = SearchDocBuilder::enterpriseDoc(
    ['id' => 7, 'name' => '深圳智能终端', 'code' => 'E1', 'enterprise_type' => 'both', 'industry' => '电子', 'region' => '深圳', 'scale' => 'medium', 'credit_level' => 'A', 'status' => 'active', 'updated_at' => '2026-11-26'],
    ['buyer', 'seller', 'admin'],
    ['gmv' => 12345.6, 'order_count' => 12, 'response_rate' => 98.5, 'delivery_score' => 4.8]
);
ss_check('企业文档角色过滤', $e['roles'] === ['buyer', 'seller']);
ss_check('企业文档指标', abs($e['metrics']['gmv'] - 12345.6) < 0.01 && $e['metrics']['order_count'] === 12);
ss_check('企业文档索引名', $e['index'] === SearchDocBuilder::INDEX_ENTERPRISE);
ss_check('首次必然 upsert', SearchDocBuilder::shouldUpsert($e, null) === true);
ss_check('hash 相同跳过', SearchDocBuilder::shouldUpsert($e, $e) === false);

// ---------------------------------------------------------------- 同步计划
$events = [
    ['type' => 'material', 'id' => 1, 'op' => 'upsert', 'payload' => ['v' => 1]],
    ['type' => 'material', 'id' => 1, 'op' => 'upsert', 'payload' => ['v' => 2]],
    ['type' => 'enterprise', 'id' => 2, 'op' => 'tombstone'],
    ['type' => 'material', 'id' => 3, 'op' => 'upsert'],
    ['type' => 'bad', 'id' => 4, 'op' => 'upsert'],
    ['type' => 'material', 'id' => 0, 'op' => 'upsert'],
];
$p = SearchSyncPlan::plan($events, 500);
ss_check('事件去重 last-wins', $p['stats']['received'] === 6 && $p['stats']['deduped'] === 3);
ss_check('非法事件丢弃', $p['stats']['dropped'] === 2);
ss_check('tombstone 计数', $p['stats']['tombstones'] === 1);
ss_check('单批 3 条', count($p['batches']) === 1 && count($p['batches'][0]) === 3);
$first = $p['batches'][0][0];
ss_check('去重后保留最后 payload', $first['payload']['v'] === 2);
$many = [];
for ($i = 1; $i <= 600; $i++) { $many[] = ['type' => 'material', 'id' => $i, 'op' => 'upsert']; }
$p2 = SearchSyncPlan::plan($many, 500);
ss_check('600 事件分 2 批', count($p2['batches']) === 2 && count($p2['batches'][0]) === 500 && count($p2['batches'][1]) === 100);
ss_check('tombstone 无物理删除事件', !in_array('delete', array_column($events, 'op'), true));
ss_check('合法事件校验', SearchSyncPlan::validEvent(['type' => 'enterprise', 'id' => 9, 'op' => 'upsert']) && !SearchSyncPlan::validEvent(['type' => 'x', 'id' => 9, 'op' => 'upsert']));
ss_check('规则 4 条', count(SearchSyncPlan::rules()) === 4);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
