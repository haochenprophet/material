<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/** Batch #15：分片域 API 路由（统一入口 8 端点）验收。 */
$pass = 0;
$fail = 0;
function b15(string $l, bool $ok): void { global $pass, $fail; if ($ok) { $pass++; echo "  PASS  $l\n"; } else { $fail++; echo "  FAIL  $l\n"; } }
echo 'Batch15 API 路由 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

$cursor = CursorPaginator::encode(['id' => '1']);
$svc = new ShardApiService(
    new ScaleApiFacade(),
    new ScaleResourceApi(
        static fn (string $q, ?string $c, int $l): array => ['items' => [['id' => 1]], 'next_cursor' => $cursor],
        static fn (string $r, ?string $c, int $l): array => ['items' => [['id' => 2, 'role' => $r ?: 'enterprise']], 'next_cursor' => null],
        static fn (int $w, int $l): array => ['items' => [['material_id' => 1]]]
    )
);
[$s1, $b1] = $svc->handle('GET', '/api/v1/scale/plan');
b15('plan 路由 200', $s1 === 200 && $b1['ok'] === true && $b1['data']['total'] === 10000);
[$s2] = $svc->handle('GET', '/api/v1/scale/capacity');
b15('capacity 路由 200', $s2 === 200);
[$s3] = $svc->handle('GET', '/api/v1/scale/alerts');
b15('alerts 路由 200', $s3 === 200);
[$s4] = $svc->handle('GET', '/api/v1/scale/kpi');
b15('kpi 路由 200', $s4 === 200);
[$s5, $b5] = $svc->handle('POST', '/api/v1/scale/gate', [], ['slo_services' => ['api' => ['status' => 'healthy']]]);
b15('gate POST 放行', $s5 === 200 && $b5['data']['allowed'] === true);
[$s6] = $svc->handle('GET', '/api/v1/scale/gate');
b15('gate GET 405', $s6 === 405);
[$s7] = $svc->handle('GET', '/api/v1/unknown');
b15('未知路由 404', $s7 === 404);
[$s8, $b8] = $svc->handle('GET', '/api/v1/materials', ['q' => '电阻']);
b15('materials 路由 200', $s8 === 200 && $b8['data']['items'][0]['id'] === 1);
[$s9, $b9] = $svc->handle('GET', '/api/v1/enterprises', ['role' => 'seller']);
b15('enterprises 路由 200', $s9 === 200 && $b9['data']['items'][0]['role'] === 'seller');
[$s10] = $svc->handle('GET', '/api/v1/inventory', ['warehouse' => 1]);
b15('inventory 路由 200', $s10 === 200);
b15('路由总数 8', count(ShardApiService::routes()) === 8);
b15('路由规则 4 条', count(ShardApiService::rules()) === 4);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
