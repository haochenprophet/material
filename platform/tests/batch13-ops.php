<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/** Batch #13：资源查询 API 契约测试。 */
$pass = 0;
$fail = 0;
function b13(string $l, bool $ok): void { global $pass, $fail; if ($ok) { $pass++; echo "  PASS  $l\n"; } else { $fail++; echo "  FAIL  $l\n"; } }
echo 'Batch13 资源API tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

$cursor = CursorPaginator::encode(['id' => '42']);
$api = new ScaleResourceApi(
    static fn (string $q, ?string $c, int $l): array => ['items' => [['id' => 1, 'name' => '电阻']], 'next_cursor' => $cursor],
    static fn (string $role, ?string $c, int $l): array => ['items' => [['id' => 9, 'role' => $role ?: 'enterprise']], 'next_cursor' => null],
    static fn (int $w, int $l): array => ['items' => [['material_id' => 1, 'on_hand' => 100]]]
);
[$s1, $b1] = $api->materials(['q' => '电阻', 'limit' => 10]);
b13('物料查询 200 与游标', $s1 === 200 && $b1['data']['limit'] === 10 && is_string($b1['data']['next_cursor']));
[$s2, $b2] = $api->materials(['cursor' => 'invalid!!']);
b13('非法游标 400', $s2 === 400 && $b2['error'] === 'invalid_cursor');
[$s3, $b3] = $api->materials(['limit' => 999]);
b13('limit 上限 100', $s3 === 200 && $b3['data']['limit'] === 100);
[$s4, $b4] = $api->enterprises(['role' => 'seller']);
b13('企业按角色查询', $s4 === 200 && $b4['data']['items'][0]['role'] === 'seller');
[$s5, $b5] = $api->enterprises(['role' => 'admin']);
b13('非法角色 422', $s5 === 422 && $b5['error'] === 'invalid_role');
[$s6, $b6] = $api->inventory(['warehouse' => 3, 'limit' => 20]);
b13('库存按仓库查询', $s6 === 200 && $b6['data']['items'][0]['on_hand'] === 100);
[$s7, $b7] = $api->inventory([]);
b13('缺仓库 400', $s7 === 400 && $b7['error'] === 'warehouse_required');
b13('路由清单 3 条', count(ScaleResourceApi::routes()) === 3);
b13('资源 API 规则 4 条', count(ScaleResourceApi::rules()) === 4);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
