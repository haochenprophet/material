<?php
declare(strict_types=1);

/**
 * 规模架构与容量页（只读，不连接数据库）。
 * 数据来源：ScaleShardMap / MaterialCapacityPlanner / CrossShardJoinPlan / storage/scale-plan-10000.csv
 */
$shardMap = new ScaleShardMap();
$capacity = MaterialCapacityPlanner::targetDataset();
$party = MaterialCapacityPlanner::partyDecision(400000);
$joinRules = (new CrossShardJoinPlan())->rules();

$plan = ['total' => 0, 'done' => 0, 'pending' => 0, 'waves' => 0];
$planFile = STORAGE_PATH . '/scale-plan-10000.csv';
if (is_file($planFile)) {
    $fp = fopen($planFile, 'rb');
    if ($fp !== false) {
        fgetcsv($fp, 0, ',', '"', '');
        while (($r = fgetcsv($fp, 0, ',', '"', '')) !== false) {
            if ($r === [null] || count($r) < 13) { continue; }
            $plan['total']++;
            if (($r[12] ?? '') === 'DONE') { $plan['done']++; } else { $plan['pending']++; }
            $plan['waves'] = max($plan['waves'], (int) $r[1]);
        }
        fclose($fp);
    }
}
$planPct = $plan['total'] > 0 ? round($plan['done'] * 100 / $plan['total'], 2) : 0.0;

echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '规模架构']]);
echo CuiPageHeader::render([
    'title' => '规模架构与容量',
    'subtitle' => '10 万买家 / 10 万卖家 / 10 万商家 / 10 万企业 / 1000 万物料：哪些该独立建表、哪些必须分库、跨库如何关联。',
    'actions' => [
        CuiButton::render(['label' => '规模迭代队列', 'icon' => 'list', 'href' => '/scale#plan']),
        CuiButton::render(['label' => '企业名录', 'icon' => 'box', 'href' => '/enterprises', 'attrs' => ['class' => 'btn-bom']]),
    ],
]);

echo '<div class="kpis">';
foreach ([
    ['100,000', '买家', 'buyer'],
    ['100,000', '卖家', 'seller'],
    ['100,000', '商家', 'merchant'],
    ['100,000', '企业', 'enterprise'],
    ['10,000,000', '物料', 'material'],
] as [$num, $label, $code]) {
    echo '<div class="kpi"><b>' . CuiHtml::e($num) . '</b><span>' . CuiHtml::e($label) . '</span><em>' . CuiHtml::e($code) . '</em></div>';
}
echo '</div>';

echo '<section class="service-panel"><div class="section-head"><h3>表/库边界</h3><span>独立建表 vs 独立建库</span></div>';
echo '<p class="hint">结论：<b>表按数据域独立</b>（买家/卖家/商家/企业各一套 profile 表 + 统一主体表），<b>库按分片键拆</b>（主体 4 分片、物料 8 分片），不按业务名词拆 4 个库。同一主体可同时是买家与卖家，拆库会让唯一性、事务与名录聚合全部跨库。</p>';
echo '<div class="table-wrap"><table class="data-table"><thead><tr><th>数据集合</th><th>独立建表</th><th>独立建库</th><th>分片键</th><th>单片规模</th></tr></thead><tbody>';
$verdicts = [
    ['买家', '是：sc_buyer_profile', '否：与主体同库', 'enterprise_id', '10 万/片'],
    ['卖家', '是：sc_seller_profile', '否：与主体同库', 'enterprise_id', '10 万/片'],
    ['商家', '是：sc_merchant_profile', '否：与主体同库（店铺交易可另建域库）', 'enterprise_id', '10 万/片'],
    ['企业主体', '是：sc_enterprise + 4 张角色表', '逻辑 1 库 / 物理 4 分片', 'enterprise_id', '10 万/片'],
    ['物料', '是：material + 属性索引 + 冷热元数据', '是：独立物料库 8 分片', 'material_id', '125 万/片'],
];
foreach ($verdicts as $v) {
    echo '<tr><td><b>' . CuiHtml::e($v[0]) . '</b></td><td>' . CuiHtml::e($v[1]) . '</td><td>' . CuiHtml::e($v[2]) . '</td><td><code>' . CuiHtml::e($v[3]) . '</code></td><td>' . CuiHtml::e($v[4]) . '</td></tr>';
}
echo '</tbody></table></div></section>';

echo '<section class="service-panel"><div class="section-head"><h3>容量估算</h3><span>规划口径，非压测</span></div>';
echo '<div class="table-wrap"><table class="data-table"><thead><tr><th>集合</th><th>行数</th><th>模式</th><th>数据</th><th>索引</th><th>3 副本</th><th>分区</th><th>规划分片</th></tr></thead><tbody>';
$planShards = ['material' => 8, 'listing' => 8, 'order' => 16, 'material_attr_index' => 8];
foreach ($capacity as $key => $c) {
    echo '<tr><td><b>' . CuiHtml::e($key) . '</b></td><td>' . number_format($c['rows']) . '</td><td><code>'
        . CuiHtml::e($c['mode']) . '</code></td><td>' . $c['data_gb'] . ' GB</td><td>' . $c['index_gb']
        . ' GB</td><td>' . $c['total_gb'] . ' GB</td><td>' . $c['partitions'] . '</td><td>'
        . (int) ($planShards[$key] ?? $c['shards']) . '</td></tr>';
}
echo '</tbody></table></div>';
echo '<p class="hint">1000 万物料约 21.2 GB/副本（3 副本 63.7 GB），按 <code>material_id</code> 5 个 RANGE 分区即可；3000 万 listing 与 5000 万订单才进入分片区间。<b>当前 2.5 万行数据完全不需要分库</b>，分片是 1000 万级后的演进能力。</p></section>';

echo '<section class="service-panel"><div class="section-head"><h3>跨库关联规则</h3><span>只存 ID，不建跨库外键</span></div>';
echo '<div class="shard-grid">';
$descs = $shardMap->describe(['enterprise' => 400000, 'material' => 10000000, 'listing' => 30000000, 'order' => 50000000]);
foreach ($descs as $entity => $d) {
    echo '<div class="shard-card"><b>' . CuiHtml::e($entity) . '</b><code>' . CuiHtml::e($d['key']) . '</code><span>'
        . (int) $d['shards'] . ' 分片 · 单片 ' . number_format($d['rows_per_shard_at_scale']) . ' 行</span></div>';
}
echo '</div><ol class="rule-list">';
foreach ($joinRules as $rule) {
    echo '<li>' . CuiHtml::e($rule) . '</li>';
}
echo '</ol></section>';

echo '<section class="service-panel" id="plan"><div class="section-head"><h3>10,000 条迭代计划</h3><span>10 模块 × 10 功能 × 10 动作 × 10 批次</span></div>';
echo '<div class="kpis"><div class="kpi"><b>' . number_format($plan['total']) . '</b><span>任务</span><em>total</em></div>'
    . '<div class="kpi"><b>' . number_format($plan['done']) . '</b><span>已完成</span><em>DONE</em></div>'
    . '<div class="kpi"><b>' . number_format($plan['pending']) . '</b><span>待办</span><em>PENDING</em></div>'
    . '<div class="kpi"><b>' . (int) $plan['waves'] . '</b><span>波次</span><em>250/波</em></div></div>';
echo '<p class="hint">进度以 <code>storage/scale-plan-10000.csv</code> 为准，用 <code>php platform/bin/scale-plan-status.php</code> 查看，'
    . '<code>php platform/bin/scale-plan-mark.php --ids=... --status=DONE</code> ' . I18n::t('scale.plan.marked') . ' ' . $planPct . '%。</p>';
echo '<p class="hint">主体拆分结论：' . CuiHtml::e((string) $party['decision']) . '（' . (int) $party['shards']
    . ' 分片，3 副本 ' . $party['estimate']['total_gb'] . ' GB）。</p></section>';
