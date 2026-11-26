<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Wave 5：搜索缓存策略 / OpenSearch 客户端 / 告警落库 验收（传输与目录均注入，不连云、不写生产）。
 */
$pass = 0;
$fail = 0;
function w5o_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}

echo 'Wave5 搜索/告警运维 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// -------------------------------------------------- 缓存策略
$k1 = SearchCachePolicy::key(['q' => '电阻 0603', 'filters' => ['package' => '0603', 'brand' => 'Yageo'], 'surface' => 'search', 'role' => 'public']);
$k2 = SearchCachePolicy::key(['q' => '  电阻 0603 ', 'filters' => ['brand' => 'Yageo', 'package' => '0603'], 'surface' => 'search', 'role' => 'public']);
w5o_check('缓存 key 规范化稳定', $k1 === $k2 && strlen($k1) === 34);
w5o_check('角色/场景影响 key', SearchCachePolicy::key(['q' => 'x', 'role' => 'buyer']) !== SearchCachePolicy::key(['q' => 'x', 'role' => 'public']));
$normal = SearchCachePolicy::ttlFor(['results' => 5]);
$empty = SearchCachePolicy::ttlFor(['results' => 0]);
$hot = SearchCachePolicy::ttlFor(['results' => 5, 'hot' => true]);
$fallback = SearchCachePolicy::ttlFor(['results' => 3, 'mode' => 'db_fallback']);
$filters = SearchCachePolicy::ttlFor(['results' => 3, 'mode' => 'filters_only']);
w5o_check('TTL 分级', $normal['ttl'] === 60 && $hot['ttl'] === 10 && $empty['ttl'] === 30 && $fallback['ttl'] === 5);
w5o_check('空结果负缓存', $empty['negative'] === true && $normal['negative'] === false);
w5o_check('filters_only 不缓存', $filters['cacheable'] === false);
w5o_check('失效前缀', SearchCachePolicy::invalidationPrefixes('search') === ['s:search:']);

// -------------------------------------------------- OpenSearch 客户端
$client = new OpenSearchClient();
w5o_check('默认禁止外连', $client->health()['ok'] === false && str_contains($client->health()['error'], '未配置'));
$hits = ['hits' => ['total' => ['value' => 2], 'hits' => [['_id' => '101'], ['_id' => '102']]]];
$hitCalls = [];
$okClient = new OpenSearchClient(static function (string $m, string $p, string $b, array $h) use (&$hitCalls, $hits): array {
    $hitCalls[] = ['method' => $m, 'path' => $p, 'body' => $b];
    return ['status' => 200, 'body' => json_encode($hits)];
});
$health = $okClient->health();
w5o_check('注入传输健康检查', $health['ok'] === true && $hitCalls[0]['path'] === '/_cluster/health');
$search = $okClient->search('materials_v1', ['q' => '电阻', 'filters' => ['package' => '0603'], 'size' => 24]);
w5o_check('搜索返回 ID 列表', $search['ok'] === true && $search['ids'] === [101, 102] && $search['total'] === 2);
w5o_check('搜索请求体含过滤', str_contains($hitCalls[1]['body'], '"package"') && str_contains($hitCalls[1]['body'], '"from":0'));
$badIndex = false;
try { OpenSearchClient::buildQuery('bad index!', []); } catch (InvalidArgumentException) { $badIndex = true; }
w5o_check('非法索引拒绝', $badIndex);
$queryAll = OpenSearchClient::buildQuery('materials_v1', ['size' => 500, 'from' => 20000]);
w5o_check('分页上限保护', $queryAll['body']['size'] === 100 && $queryAll['body']['from'] === 10000);

// -------------------------------------------------- 告警落库（临时目录，不写生产）
$tmp = sys_get_temp_dir() . '/dsh-alerts-' . getmypid() . '-' . random_int(1000, 9999);
$sink = new AlertSink($tmp);
$r1 = $sink->write([
    ['level' => 'critical', 'code' => 'disk_critical', 'message' => '磁盘 90%'],
    ['level' => 'warn', 'code' => 'shard_rows_warn', 'message' => '分片 600 万行'],
    ['level' => 'info', 'code' => 'x', 'message' => '忽略'],
]);
w5o_check('告警写入 2 条', $r1['written'] === 2 && $r1['skipped'] === 1 && is_file($r1['path']));
$r2 = $sink->write([['level' => 'critical', 'code' => 'disk_critical', 'message' => '磁盘 90%']]);
w5o_check('去重窗口跳过重复', $r2['written'] === 0 && $r2['skipped'] === 1);
$tail = $sink->tail(10);
w5o_check('读取最近告警', count($tail) === 2 && $tail[0]['level'] === 'warn' && $tail[1]['level'] === 'critical');
$r3 = $sink->write([['level' => 'warn', 'code' => 'disk_critical', 'message' => '磁盘 90%']], 0);
w5o_check('窗口 0 可重复写', $r3['written'] === 1);
w5o_check('告警规则 4 条', count(AlertSink::rules()) === 4);
// 清理本次临时文件（仅测试自建临时目录，不涉及项目数据）
foreach (glob($tmp . '/*') ?: [] as $f) { @unlink($f); }
@rmdir($tmp);

// -------------------------------------------------- verify 已接入慢查询巡检
$verifyCode = (string) file_get_contents(PLATFORM_PATH . '/bin/verify.php');
w5o_check('verify 含慢查询巡检', str_contains($verifyCode, '慢查询规则巡检') && str_contains($verifyCode, 'QueryPlanRules'));
$runbook = (string) file_get_contents(PLATFORM_PATH . '/docs/ONCALL-RUNBOOK-SCALE.md');
w5o_check('值班手册存在且含 RPO/RTO', str_contains($runbook, 'RPO') && str_contains($runbook, 'RestoreDrillPlan'));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
