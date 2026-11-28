<?php
declare(strict_types=1);

/**
 * DB 详情映射测试。用法：php platform/tests/catalog-detail.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo 'CLI only';
    exit(1);
}

require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function check(string $name, bool $cond, string $detail = ''): void
{
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "  PASS  {$name}" . PHP_EOL;
    } else {
        $fail++;
        echo "  FAIL  {$name}" . ($detail !== '' ? "  ({$detail})" : '') . PHP_EOL;
    }
}

echo '格物致知 catalog detail tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$product = [
    'id' => 'p1',
    'title' => 'TE 170364-1 connector',
    'spec' => 'TE 170364-1 · A 级',
    'price' => '¥18.50',
    'unit' => '个',
    'stock' => '库存 1,240',
    'location' => '默认仓 DEFAULT',
    'badge' => 'A 级质检',
    'badgeKind' => 'ok',
    'lead_time_days' => 5,
    'warranty_days' => 30,
    'store_name' => '测试商家',
    'part_number' => '170364-1',
];
$d = (new CatalogDetailPresenter())->present($product);
check('标题', ($d['title'] ?? '') === 'TE 170364-1 connector');
check('价格/单位', ($d['price'] ?? '') === '¥18.50' && ($d['unit'] ?? '') === '个');
check('阶梯价不伪造', count($d['tier'] ?? []) === 1);
check('规格 5 条', count($d['specs'] ?? []) === 5);
check('badge 保留', ($d['badges'][0][0] ?? '') === 'A 级质检');
check('库存/卖家', ($d['stock'] ?? '') === '1,240' && ($d['seller'] ?? '') === '测试商家');
check('交期/质保来自字段', ($d['lead'] ?? '') === '5 天' && ($d['warranty'] ?? '') === '30 天');
check('价格口径不写死含税', str_contains((string) ($d['tax'] ?? ''), '未税'));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail > 0 ? 1 : 0);
