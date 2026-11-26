<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Wave 2：搜索规模化（分面聚合/建议/bulk 构造）验收。
 */
$pass = 0;
$fail = 0;
function ssc_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}

echo '搜索规模化 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// --------------------------------------------------------------- 分面聚合
$rows = [
    ['attr_code' => 'package', 'value_text' => '0603'],
    ['attr_code' => 'package', 'value_text' => '0603'],
    ['attr_code' => 'package', 'value_text' => '0805'],
    ['attr_code' => 'voltage', 'value_num' => 5.0],
    ['attr_code' => 'voltage', 'value_num' => 25.0],
    ['attr_code' => 'voltage', 'value_num' => 50.0],
    ['attr_code' => 'tolerance', 'value_text' => '1%'],
];
$facets = FacetAggregator::byAttr($rows, [], 10);
ssc_check('分面按属性分组', isset($facets['package'], $facets['voltage'], $facets['tolerance']));
ssc_check('分面按计数降序', $facets['package'][0] === ['value' => '0603', 'count' => 2]);
$whitelist = FacetAggregator::byAttr($rows, ['package' => 1], 10);
ssc_check('白名单+桶上限', array_keys($whitelist) === ['package'] && count($whitelist['package']) === 1);
$ranges = FacetAggregator::numericRanges($rows, 'voltage', [0, 10, 30, 100]);
ssc_check('数值区间分桶', count($ranges) === 3 && $ranges[0]['count'] === 1 && $ranges[2]['count'] === 1);
ssc_check('区间标签', $ranges[1]['label'] === '10–30');
$badEdges = false;
try { FacetAggregator::numericRanges($rows, 'voltage', [1]); } catch (InvalidArgumentException) { $badEdges = true; }
ssc_check('单边界拒绝', $badEdges);

// --------------------------------------------------------------- 搜索建议
$terms = [
    ['term' => '电阻 0603', 'hits' => 100, 'type' => 'material'],
    ['term' => '电阻 0805', 'hits' => 60, 'type' => 'material'],
    ['term' => '电容 0603', 'hits' => 30, 'type' => 'material'],
    ['term' => '电阻科技', 'hits' => 5, 'type' => 'enterprise'],
];
$sug = SearchSuggestionBuilder::suggest($terms, '电阻', 10);
ssc_check('前缀建议命中', count($sug) === 3 && $sug[0]['term'] === '电阻 0603');
ssc_check('建议按热度排序', $sug[1]['term'] === '电阻 0805');
ssc_check('空前缀无建议', SearchSuggestionBuilder::suggest($terms, '  ') === []);
ssc_check('建议上限', count(SearchSuggestionBuilder::suggest($terms, '电阻', 1)) === 1);
$mixed = SearchSuggestionBuilder::mixed($terms, '电阻', 1);
ssc_check('混合建议按类型限流', count($mixed) === 2);
ssc_check('限制说明', SearchSuggestionBuilder::limits()['max_suggestions'] === 10);

// --------------------------------------------------------------- bulk 构造
$ops = [
    ['type' => 'material', 'id' => 1, 'op' => 'upsert', 'index' => SearchDocBuilder::INDEX_MATERIAL, 'payload' => ['id' => 1, 'title' => '电阻']],
    ['type' => 'enterprise', 'id' => 2, 'op' => 'tombstone', 'index' => SearchDocBuilder::INDEX_ENTERPRISE, 'payload' => []],
];
$bulk = SearchBulkBuilder::build($ops);
ssc_check('bulk 行数 = 2×操作数', $bulk['lines'] === 4);
ssc_check('bulk 动作统计', $bulk['actions'] === ['upsert' => 1, 'tombstone' => 1]);
ssc_check('bulk NDJSON 结尾换行', str_ends_with($bulk['body'], "\n"));
$lines = explode("\n", trim($bulk['body']));
ssc_check('upsert 用 index 动作', str_contains($lines[0], '"index"') && str_contains($lines[1], '"title"'));
ssc_check('tombstone 用 update 软删', str_contains($lines[2], '"update"') && str_contains($lines[3], 'tombstone'));
$many = [];
for ($i = 1; $i <= 1200; $i++) {
    $many[] = ['type' => 'material', 'id' => $i, 'op' => 'upsert', 'index' => SearchDocBuilder::INDEX_MATERIAL, 'payload' => ['id' => $i]];
}
$chunks = SearchBulkBuilder::chunk($many, 500);
ssc_check('批量切分 500/500/200', count($chunks) === 3 && count($chunks[0]) === 500 && count($chunks[2]) === 200);
$badOp = false;
try { SearchBulkBuilder::build([['type' => 'material', 'id' => 1, 'op' => 'delete', 'index' => 'x']]); } catch (InvalidArgumentException) { $badOp = true; }
ssc_check('物理 delete 拒绝', $badOp);
$badIndex = false;
try { SearchBulkBuilder::build([['type' => 'material', 'id' => 1, 'op' => 'upsert', 'index' => '']]); } catch (InvalidArgumentException) { $badIndex = true; }
ssc_check('缺索引拒绝', $badIndex);
ssc_check('bulk 规则 4 条', count(SearchBulkBuilder::rules()) === 4);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
