<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/** Batch #11：规模 API 门面契约测试。 */
$pass = 0;
$fail = 0;
function b11(string $l, bool $ok): void { global $pass, $fail; if ($ok) { $pass++; echo "  PASS  $l\n"; } else { $fail++; echo "  FAIL  $l\n"; } }
echo 'Batch11 规模API tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

$api = new ScaleApiFacade();
[$s1, $b1] = $api->plan();
b11('plan 200 且含进度', $s1 === 200 && $b1['ok'] === true && $b1['data']['total'] === 10000 && $b1['data']['progress_pct'] > 0);
[$s2, $b2] = $api->capacity();
b11('capacity 200 含分片/容量', $s2 === 200 && isset($b2['data']['shards']['material'], $b2['data']['capacity']['material']));
[$s3, $b3] = $api->alerts();
b11('alerts 200 结构', $s3 === 200 && is_array($b3['data']['alerts']) && isset($b3['data']['count']));
[$s4, $b4] = $api->kpi();
b11('kpi 200 含健康度', $s4 === 200 && in_array($b4['data']['health'], ['healthy', 'attention'], true));
[$s5, $b5] = $api->gate(['slo_services' => ['api' => ['status' => 'healthy']], 'alerts' => []]);
b11('gate 200 放行', $s5 === 200 && $b5['data']['allowed'] === true);
[$s6, $b6] = $api->gate([]);
b11('gate 空载荷 400', $s6 === 400 && $b6['error'] === 'invalid_payload');
[$s7, $b7] = $api->gate(['evil' => 1]);
b11('gate 未知字段 422', $s7 === 422 && str_contains((string) $b7['error'], 'unknown_field'));
$blocked = $api->gate(['slo_services' => ['search' => ['status' => 'exhausted']]]);
b11('gate SLO 耗尽阻断', $blocked[1]['data']['allowed'] === false);
b11('路由清单 5 条', count(ScaleApiFacade::routes()) === 5);
b11('API 规则 4 条', count(ScaleApiFacade::rules()) === 4);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
