<?php
declare(strict_types=1);

/**
 * 企业/物料搜索索引导出测试（纯数组，不连接数据库）。
 *
 * 用法：php material/platform/tests/enterprise-search-indexer.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo 'CLI only';
    exit(1);
}

require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;

function si_check(string $name, bool $condition, string $detail = ''): void
{
    global $pass, $fail;
    if ($condition) {
        $pass++;
        echo "  PASS  {$name}" . PHP_EOL;
    } else {
        $fail++;
        echo "  FAIL  {$name}" . ($detail !== '' ? "  ({$detail})" : '') . PHP_EOL;
    }
}

function si_throws(callable $callback): bool
{
    try {
        $callback();
    } catch (InvalidArgumentException) {
        return true;
    } catch (Throwable) {
        return false;
    }
    return false;
}

echo '企业/物料搜索索引导出 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

$indexer = new EnterpriseSearchIndexer(2);

// ---------------------------------------------------------------- 文档映射
$enterprise = [
    'id' => 101,
    'code' => 'ENT-001',
    'name' => '深圳智能终端有限公司',
    'enterprise_type' => 'buyer',
    'status' => 'active',
    'industry' => '电子',
    'region' => '深圳',
    'scale' => 'medium',
    'credit_level' => 'A',
    'updated_at' => '2026-11-24 09:00:00',
];
$doc = $indexer->enterpriseDocument($enterprise);

si_check(
    '企业文档 id/type',
    $doc['id'] === 'enterprise:101' && $doc['source_id'] === '101' && $doc['type'] === 'enterprise'
);
si_check(
    '企业文档基础字段',
    $doc['name'] === '深圳智能终端有限公司'
        && $doc['code'] === 'ENT-001'
        && $doc['status'] === 'active'
        && $doc['deleted'] === false
);
si_check('企业更新时间规范化', $doc['updated_at'] === '2026-11-24 09:00:00.000000');
si_check('企业标签派生', $doc['tags'] === ['buyer', '电子', '深圳', 'medium', 'a']);

$tagged = $indexer->enterpriseDocument(
    $enterprise + ['tags' => ['VIP', 'buyer', ' 电子 ']]
);
si_check(
    '显式标签合并去重',
    $tagged['tags'] === ['vip', 'buyer', '电子', '深圳', 'medium', 'a'],
    implode(',', $tagged['tags'])
);

$legacyMaterial = [
    'id' => 9001,
    'code' => 'M-1001',
    'part_number' => 'RC0402-10K',
    'name' => '贴片电阻 10K',
    'category' => '被动器件',
    'brand' => 'Yageo',
    'lifecycle_status' => 'active',
    'updated_at' => '2026-11-24 10:30:00',
];
$material = $indexer->materialDocument($legacyMaterial);
si_check(
    '物料旧表映射',
    $material['id'] === 'material:9001'
        && $material['code'] === 'M-1001'
        && $material['type'] === 'material'
        && $material['status'] === 'active'
        && $material['tags'] === ['被动器件', 'yageo']
);

$scMaterial = $indexer->materialDocument([
    'id' => 9002,
    'part_no' => 'STM32F103C8T6',
    'name' => 'MCU 32bit',
    'category' => '集成电路',
    'brand' => 'ST',
    'status' => 'published',
    'updated_at' => '2026-11-24 11:00:00',
]);
si_check(
    'sc_material 回退映射',
    $scMaterial['code'] === 'STM32F103C8T6' && $scMaterial['status'] === 'published'
);

$cleaned = $indexer->materialDocument([
    'id' => 9004,
    'code' => 'C-1',
    'name' => "  贴片\n\t电阻  ",
    'updated_at' => '2026-11-24 12:00:00',
]);
si_check('名称空白净化', $cleaned['name'] === '贴片 电阻', $cleaned['name']);

$long = $indexer->materialDocument([
    'id' => 9003,
    'name' => str_repeat('芯', 260),
    'code' => str_repeat('A', 80),
    'tags' => [str_repeat('B', 40)],
    'updated_at' => '2026-11-24 12:00:00',
]);
si_check('名称截断 200', mb_strlen($long['name']) === EnterpriseSearchIndexer::MAX_NAME_LENGTH);
si_check('编码截断 64', strlen($long['code']) === EnterpriseSearchIndexer::MAX_CODE_LENGTH);
si_check(
    '标签截断 32',
    count($long['tags']) === 1 && mb_strlen($long['tags'][0]) === EnterpriseSearchIndexer::MAX_TAG_LENGTH
);

$manyTags = array_map(static fn (int $i): string => 'tag' . $i, range(1, 20));
$manyDoc = $indexer->enterpriseDocument([
    'id' => 102,
    'code' => 'E2',
    'name' => '多标签企业',
    'tags' => $manyTags,
    'updated_at' => '2026-11-24 12:00:00',
]);
si_check(
    '标签上限 16',
    count($manyDoc['tags']) === EnterpriseSearchIndexer::MAX_TAGS && $manyDoc['tags'][15] === 'tag16'
);

// ---------------------------------------------------------------- 字段校验
si_check('未知来源拒绝', si_throws(static fn (): array => $indexer->map('supplier', [])));
si_check(
    '缺少名称拒绝',
    si_throws(static fn (): array => $indexer->enterpriseDocument([
        'id' => 1,
        'code' => 'E1',
        'updated_at' => '2026-11-24 09:00:00',
    ]))
);
si_check(
    '非法更新时间拒绝',
    si_throws(static fn (): array => $indexer->materialDocument([
        'id' => 1,
        'name' => '物料',
        'code' => 'M1',
        'updated_at' => 'not-a-date',
    ]))
);
si_check(
    '相对时间拒绝',
    si_throws(static fn (): array => $indexer->materialDocument([
        'id' => 1,
        'name' => '物料',
        'code' => 'M1',
        'updated_at' => 'tomorrow',
    ]))
);
si_check(
    '非法 id 拒绝',
    si_throws(static fn (): array => $indexer->enterpriseDocument([
        'id' => 0,
        'name' => '企业',
        'code' => 'E1',
        'updated_at' => '2026-11-24 09:00:00',
    ]))
);
si_check(
    '非法企业类型拒绝',
    si_throws(static fn (): array => $indexer->enterpriseDocument([
        'id' => 1,
        'name' => '企业',
        'code' => 'E1',
        'enterprise_type' => 'reseller',
        'updated_at' => '2026-11-24 09:00:00',
    ]))
);
si_check(
    '非法状态格式拒绝',
    si_throws(static fn (): array => $indexer->enterpriseDocument([
        'id' => 1,
        'name' => '企业',
        'code' => 'E1',
        'status' => 'active;drop',
        'updated_at' => '2026-11-24 09:00:00',
    ]))
);
si_check(
    '物料缺少编码拒绝',
    si_throws(static fn (): array => $indexer->materialDocument([
        'id' => 1,
        'name' => '物料',
        'updated_at' => '2026-11-24 09:00:00',
    ]))
);

// ---------------------------------------------------------------- 删除标记
$tombstone = $indexer->map('material', [
    'id' => 9001,
    'deleted_at' => '2026-11-25 08:00:00',
]);
si_check(
    '墓碑文档字段',
    $tombstone['deleted'] === true
        && $tombstone['status'] === 'deleted'
        && $tombstone['id'] === 'material:9001'
        && $tombstone['name'] === ''
        && $tombstone['code'] === ''
        && $tombstone['tags'] === []
        && $tombstone['updated_at'] === '2026-11-25 08:00:00.000000'
);

$flagTombstone = $indexer->map('enterprise', [
    'id' => 5,
    'deleted' => true,
    'updated_at' => '2026-11-25 09:00:00',
]);
si_check(
    'deleted 标记生成墓碑',
    $flagTombstone['deleted'] === true && $flagTombstone['status'] === 'deleted'
);

$closed = $indexer->enterpriseDocument([
    'id' => 6,
    'name' => '已关闭企业',
    'code' => 'E6',
    'status' => 'closed',
    'updated_at' => '2026-11-25 10:00:00',
]);
si_check('closed 不是删除标记', $closed['deleted'] === false && $closed['status'] === 'closed');

// ---------------------------------------------------------------- 排序 / 去重
$sortA = $indexer->materialDocument([
    'id' => 2,
    'name' => 'B',
    'code' => 'B',
    'updated_at' => '2026-11-24 10:00:00',
]);
$sortB = $indexer->enterpriseDocument([
    'id' => 1,
    'name' => 'A',
    'code' => 'A',
    'updated_at' => '2026-11-24 10:00:00',
]);
$sortC = $indexer->materialDocument([
    'id' => 10,
    'name' => 'C',
    'code' => 'C',
    'updated_at' => '2026-11-24 09:00:00',
]);
$sorted = $indexer->sortDocuments([$sortA, $sortB, $sortC]);
si_check(
    '稳定排序顺序',
    array_column($sorted, 'id') === ['material:10', 'enterprise:1', 'material:2'],
    implode(',', array_column($sorted, 'id'))
);

$sameA = $sortB;
$sameA['name'] = 'first';
$sameB = $sortB;
$sameB['name'] = 'second';
$stable = $indexer->sortDocuments([$sameA, $sameB]);
si_check(
    '稳定排序同键保序',
    $stable[0]['name'] === 'first' && $stable[1]['name'] === 'second'
);

$oldDoc = $indexer->materialDocument([
    'id' => 7,
    'name' => '旧',
    'code' => 'D7',
    'updated_at' => '2026-11-24 09:00:00',
]);
$newDoc = $indexer->materialDocument([
    'id' => 7,
    'name' => '新',
    'code' => 'D7',
    'updated_at' => '2026-11-24 10:00:00',
]);
$deduped = $indexer->dedupe([$oldDoc, $newDoc]);
si_check('去重保留最新', count($deduped) === 1 && $deduped[0]['name'] === '新');

$tieA = $indexer->materialDocument([
    'id' => 8,
    'name' => '先',
    'code' => 'D8',
    'updated_at' => '2026-11-24 10:00:00',
]);
$tieB = $indexer->materialDocument([
    'id' => 8,
    'name' => '后',
    'code' => 'D8',
    'updated_at' => '2026-11-24 10:00:00',
]);
si_check('去重同时间后者胜', $indexer->dedupe([$tieA, $tieB])[0]['name'] === '后');

// ---------------------------------------------------------------- 批量 / 游标
$rows = [
    ['source' => 'enterprise', 'record' => [
        'id' => 1,
        'name' => '甲企业',
        'code' => 'E1',
        'status' => 'active',
        'updated_at' => '2026-11-24 09:00:00',
    ]],
    ['source' => 'material', 'record' => [
        'id' => 2,
        'name' => '乙物料',
        'code' => 'M2',
        'status' => 'published',
        'updated_at' => '2026-11-24 10:00:00',
    ]],
    ['source' => 'material', 'record' => [
        'id' => 3,
        'name' => '丙物料',
        'code' => 'M3',
        'status' => 'published',
        'updated_at' => '2026-11-24 11:00:00',
    ]],
];

$batch1 = $indexer->exportBatch($rows, null, 2);
si_check(
    '批量第一页',
    $batch1['count'] === 2
        && array_column($batch1['documents'], 'id') === ['enterprise:1', 'material:2']
        && $batch1['scanned'] === 3
        && $batch1['duplicates_removed'] === 0
        && $batch1['has_more'] === true
        && $batch1['next_cursor'] !== null
);

$batch2 = $indexer->exportBatch($rows, $batch1['next_cursor'], 2);
si_check(
    '游标续传',
    $batch2['count'] === 1
        && $batch2['documents'][0]['id'] === 'material:3'
        && $batch2['skipped_before_cursor'] === 2
        && $batch2['has_more'] === false
        && $batch2['next_cursor'] === null
);

$decoded = $indexer->decodeCursor((string) $batch1['next_cursor']);
si_check(
    '游标解码',
    $decoded['version'] === EnterpriseSearchIndexer::CURSOR_VERSION
        && $decoded['id'] === 'material:2'
        && $decoded['updated_at'] === '2026-11-24 10:00:00.000000'
);

si_check(
    '非法游标拒绝',
    si_throws(static fn (): array => $indexer->decodeCursor('v2.abc'))
        && si_throws(static fn (): array => $indexer->decodeCursor('v1.@@@'))
);

$duplicateRows = [
    ['source' => 'material', 'record' => [
        'id' => 9,
        'name' => '旧物料',
        'code' => 'D9',
        'updated_at' => '2026-11-24 09:00:00',
    ]],
    ['source' => 'material', 'record' => [
        'id' => 9,
        'name' => '新物料',
        'code' => 'D9',
        'updated_at' => '2026-11-24 10:00:00',
    ]],
    ['source' => 'material', 'record' => [
        'id' => 10,
        'name' => '其他物料',
        'code' => 'D10',
        'updated_at' => '2026-11-24 08:00:00',
    ]],
];
$duplicateBatch = $indexer->exportBatch($duplicateRows);
si_check(
    '批量内去重',
    $duplicateBatch['count'] === 2
        && $duplicateBatch['duplicates_removed'] === 1
        && $duplicateBatch['documents'][0]['id'] === 'material:10'
        && $duplicateBatch['documents'][1]['id'] === 'material:9'
        && $duplicateBatch['documents'][1]['name'] === '新物料'
);

$emptyBatch = $indexer->exportBatch([]);
si_check(
    '空批量',
    $emptyBatch['count'] === 0
        && $emptyBatch['scanned'] === 0
        && $emptyBatch['documents'] === []
        && $emptyBatch['has_more'] === false
        && $emptyBatch['next_cursor'] === null
);

// ---------------------------------------------------------------- 全量导出
$allA = $indexer->exportAll($rows);
$allB = $indexer->exportAll(array_reverse($rows));
si_check(
    '全量导出确定性',
    $allA['count'] === 3
        && $allA['duplicates_removed'] === 0
        && $allA['checksum'] === $allB['checksum']
);

$mixedRows = $rows;
$mixedRows[] = ['source' => 'enterprise', 'record' => [
    'id' => 1,
    'deleted_at' => '2026-11-24 12:00:00',
]];
$mixed = $indexer->exportAll($mixedRows);
$enterpriseDoc = null;
foreach ($mixed['documents'] as $mixedDoc) {
    if ($mixedDoc['id'] === 'enterprise:1') {
        $enterpriseDoc = $mixedDoc;
        break;
    }
}
si_check(
    '全量导出墓碑覆盖旧文档',
    $mixed['count'] === 3
        && $mixed['tombstones'] === 1
        && $enterpriseDoc !== null
        && $enterpriseDoc['deleted'] === true
        && $enterpriseDoc['updated_at'] === '2026-11-24 12:00:00.000000'
);

// ---------------------------------------------------------------- 重建 / 适配器
$plan = $indexer->rebuildPlan('enterprise_material_v1', $mixed['documents']);
si_check(
    '重建计划元数据',
    $plan['document_count'] === 3
        && $plan['tombstone_count'] === 1
        && $plan['checksum'] === $mixed['checksum']
        && $plan['executed'] === false
        && $plan['deletes_database_rows'] === false
        && $plan['calls_external_service'] === false
);
si_check(
    '重建计划步骤/别名',
    count($plan['steps']) === 5
        && $plan['staging_index'] === 'enterprise_material_v1-rebuild'
        && $plan['aliases']['search'] === 'enterprise_material_v1-search'
        && $plan['steps'][3]['action'] === 'switch_alias'
);
si_check(
    '非法索引名拒绝',
    si_throws(static fn (): array => $indexer->rebuildPlan('Bad Index', []))
);

$adapters = EnterpriseSearchIndexer::adapters();
si_check(
    '适配器边界声明',
    isset($adapters['opensearch'], $adapters['mysql_fulltext'])
        && $adapters['opensearch']['external_calls'] === false
        && $adapters['mysql_fulltext']['external_calls'] === false
        && $adapters['opensearch']['adapter_implemented'] === false
);
si_check(
    'OpenSearch bulk 能力',
    $adapters['opensearch']['bulk_actions'] === ['index', 'delete']
        && $adapters['opensearch']['mapping']['updated_at'] === 'date（yyyy-MM-dd HH:mm:ss.SSSSSS）'
);
$mysqlAdapter = EnterpriseSearchIndexer::adapter('mysql_fulltext');
si_check(
    'MySQL FULLTEXT 能力',
    $mysqlAdapter['index_type'] === 'FULLTEXT'
        && $mysqlAdapter['parser'] === 'ngram'
        && $mysqlAdapter['target_table'] === 'search_document'
);

$schema = EnterpriseSearchIndexer::schema();
$schemaFields = ['id', 'source_id', 'name', 'code', 'type', 'status', 'tags', 'updated_at', 'deleted'];
si_check(
    'schema 字段齐全',
    array_diff($schemaFields, array_keys($schema['fields'])) === []
        && $schema['version'] === EnterpriseSearchIndexer::SCHEMA_VERSION
);
si_check(
    'schema 唯一键/排序',
    $schema['unique'] === ['id'] && $schema['sort'] === ['updated_at ASC', 'id ASC']
);

$enterpriseColumns = array_column(EnterpriseSearchIndexer::columnMapping('enterprise'), 'column');
$materialColumns = array_column(EnterpriseSearchIndexer::columnMapping('material'), 'column');
si_check(
    '企业列映射',
    in_array('enterprise_type', $enterpriseColumns, true)
        && in_array('industry', $enterpriseColumns, true)
        && in_array('deleted_at', $enterpriseColumns, true)
);
si_check(
    '物料列映射',
    in_array('part_number', $materialColumns, true)
        && in_array('part_no', $materialColumns, true)
        && in_array('lifecycle_status', $materialColumns, true)
);
si_check(
    '未知来源列映射拒绝',
    si_throws(static fn (): array => EnterpriseSearchIndexer::columnMapping('supplier'))
);

// ---------------------------------------------------------------- 参数边界
si_check(
    '构造批量大小校验',
    si_throws(static fn (): EnterpriseSearchIndexer => new EnterpriseSearchIndexer(0))
        && si_throws(static fn (): EnterpriseSearchIndexer => new EnterpriseSearchIndexer(501))
);
si_check(
    '导出批量上限校验',
    si_throws(static fn (): array => $indexer->exportBatch($rows, null, 0))
        && si_throws(static fn (): array => $indexer->exportBatch($rows, null, 501))
);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail > 0 ? 1 : 0);
