<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/** Batch #8：M04 搜索管理服务 + M05 报价比价服务 验收。 */
$pass = 0;
$fail = 0;
function b8(string $l, bool $ok): void { global $pass, $fail; if ($ok) { $pass++; echo "  PASS  $l\n"; } else { $fail++; echo "  FAIL  $l\n"; } }
echo 'Batch8 M04/M05 服务 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

$client = new OpenSearchClient(static fn (string $m, string $p, string $b, array $h): array => [
    'status' => 200,
    'body' => json_encode(['hits' => ['total' => ['value' => 2], 'hits' => [['_id' => '1'], ['_id' => '2']]]]),
]);
$svc = new SearchAdminService(new SearchPageProvider($client));
$page = $svc->page(['q' => '电阻'], ['search_ok' => true, 'cache_ok' => true, 'db_ok' => true], [['term' => '电阻 0603', 'hits' => 10]], [['attr_code' => 'package', 'value_text' => '0603']]);
b8('搜索页数据含结果/建议/分面', $page['result_ids'] === [1, 2] && count($page['suggestions']) === 1 && isset($page['facets']['package']));
$deadSvc = new SearchAdminService(new SearchPageProvider(new OpenSearchClient(static fn (): array => throw new RuntimeException('down'))));
b8('搜索异常自动降级', $deadSvc->page(['q' => 'x'], ['search_ok' => true, 'cache_ok' => true, 'db_ok' => true])['mode'] === 'cache_only');
$plan = $svc->reindexPlan('materials_v1', array_map(static fn (int $i): array => ['id' => $i], range(1, 1200)), 500);
b8('重建计划 3 批/1200 文档', $plan['batches'] === 3 && $plan['documents'] === 1200 && $plan['batch_size'] === 500);
b8('重建批次切分', count($plan['plan'][2]) === 200);
$qualityEvents = [];
foreach (['电阻', '电容', '连接器', '二极管', '电感', '晶振', 'MCU', '电源', '接口', '传感器', '继电器', 'MOSFET'] as $kw) {
    $qualityEvents[] = ['event' => 'search_query', 'query' => $kw];
}
$qualityEvents[] = ['event' => 'result_click', 'position' => 2];
$qualityEvents[] = ['event' => 'result_click', 'position' => 3];
$qg = $svc->qualityGate($qualityEvents);
b8('质量门禁放行', $qg['gate']['decision'] === 'pass' && $qg['quality']['queries'] === 12);
$side = $svc->sideData([['term' => '电阻 0603', 'hits' => 5]], '电阻', [['attr_code' => 'package', 'value_text' => '0603']]);
b8('侧栏建议+分面', count($side['suggestions']) === 1 && isset($side['facets']['package']));
b8('搜索管理规则 4 条', count(SearchAdminService::rules()) === 4);

$policy = new RfqShardPolicy(new ScaleShardMap());
$trade = new TradeQuoteService($policy);
$cmp = $trade->compare(
    [['rfq_id' => 1, 'buyer_id' => 9, 'title' => '连接器'], ['rfq_id' => 2, 'buyer_id' => 9, 'title' => '电阻']],
    [['rfq_id' => 1, 'quote_id' => 11, 'supplier_id' => 21, 'price' => 3.2, 'qty' => 100, 'updated_at' => '2026-11-26']]
);
b8('比价页数据', $cmp['page']['stats']['total'] === 2 && $cmp['page']['items'][0]['best_price_text'] === '¥3.20');
b8('比价排序', $cmp['ranked'][0]['rfq_id'] === 1);
b8('报价写供应商分片', $trade->quoteTarget(21)['key'] === 'supplier_enterprise_id');
b8('需求写买家分片', $trade->rfqTarget(9)['key'] === 'buyer_enterprise_id');
b8('跨分片关联方案', isset($trade->linkage(1, 2)['strategy']));
b8('报价服务规则 4 条', count(TradeQuoteService::rules()) === 4);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
