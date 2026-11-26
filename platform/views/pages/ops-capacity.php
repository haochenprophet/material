<?php
declare(strict_types=1);
$plan = ['total' => 0, 'done' => 0, 'blocked' => 0];
$csv = STORAGE_PATH . '/scale-plan-10000.csv';
if (is_file($csv)) {
    $fp = fopen($csv, 'rb');
    fgetcsv($fp, 0, ',', '"', '');
    while (($r = fgetcsv($fp, 0, ',', '"', '')) !== false) {
        if ($r === [null] || count($r) < 13) { continue; }
        $plan['total']++;
        if (($r[12] ?? '') === 'DONE') { $plan['done']++; }
        if (($r[12] ?? '') === 'BLOCKED') { $plan['blocked']++; }
    }
    fclose($fp);
}
$shards = (new ScaleShardMap())->describe(['enterprise' => 400_000, 'material' => 10_000_000, 'listing' => 30_000_000, 'order' => 50_000_000]);
$capacity = MaterialCapacityPlanner::targetDataset();
$shardRows = [];
foreach ($shards as $entity => $d) {
    $shardRows[$entity . '0'] = (int) ($d['rows_per_shard_at_scale'] ?? 0);
}
$alerts = CapacityAlertRules::evaluate(['shard_rows' => $shardRows, 'disk_used_pct' => 0, 'plan_blocked' => $plan['blocked'], 'plan_total' => $plan['total']]);
$slo = SloBudgetCalculator::assess(0.999, 30, 0.0005);
$sinkTail = [];
try {
    $sinkTail = (new AlertSink())->tail(5);
} catch (Throwable) {
    $sinkTail = [];
}
echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '运营后台', 'href' => '/admin/orders'], ['label' => '容量水位']]);
echo CuiPageHeader::render([
    'title' => '容量水位与告警',
    'subtitle' => '分片行数/容量/计划进度/SLO 一屏；只读，不触发任何变更。',
    'actions' => [CuiButton::render(['label' => '规划页', 'icon' => 'list', 'href' => '/scale'])],
]);
echo '<div class="kpis"><div class="kpi"><b>' . number_format($plan['done']) . '</b><span>计划完成</span><em>/' . number_format($plan['total']) . '</em></div>'
    . '<div class="kpi"><b>' . count($alerts) . '</b><span>告警</span><em>' . (CapacityAlertRules::isHealthy($alerts) ? 'healthy' : 'attention') . '</em></div>'
    . '<div class="kpi"><b>' . $slo['status'] . '</b><span>SLO</span><em>burn=' . $slo['burn_rate'] . '</em></div>'
    . '<div class="kpi"><b>' . (int) $plan['blocked'] . '</b><span>阻塞</span><em>BLOCKED</em></div></div>';
echo '<section class="service-panel"><div class="section-head"><h3>分片水位</h3><span>规划口径</span></div>';
$rows = [];
foreach ($shards as $entity => $d) {
    $rows[] = [CuiHtml::e($entity), (int) $d['shards'], CuiHtml::e($d['key']), number_format($d['rows_per_shard_at_scale'])];
}
echo CuiTable::render(['实体', '分片数', '分片键', '单片行数'], $rows);
echo '</section>';
echo '<section class="service-panel"><div class="section-head"><h3>容量估算</h3><span>3 副本</span></div>';
$capRows = [];
foreach ($capacity as $name => $c) {
    $capRows[] = [CuiHtml::e($name), number_format($c['rows']), CuiHtml::e($c['mode']), $c['total_gb'] . ' GB', (int) $c['partitions']];
}
echo CuiTable::render(['集合', '行数', '模式', '3 副本', '分区'], $capRows);
echo '</section>';
echo '<section class="service-panel"><div class="section-head"><h3>当前告警</h3><span>' . count($alerts) . ' 条</span></div>';
if ($alerts === [] && $sinkTail === []) {
    echo '<p class="hint">无告警。阈值：单分片 ' . number_format(CapacityAlertRules::SHARD_WARN_ROWS) . ' 行 warn / '
        . number_format(CapacityAlertRules::SHARD_CRITICAL_ROWS) . ' 行 critical。</p>';
} else {
    foreach ($alerts as $a) {
        echo '<p><span class="badge">' . CuiHtml::e($a['level']) . '</span> ' . CuiHtml::e($a['message']) . '</p>';
    }
    foreach ($sinkTail as $t) {
        echo '<p class="hint">' . CuiHtml::e((string) ($t['at'] ?? '')) . ' [' . CuiHtml::e((string) ($t['level'] ?? '')) . '] ' . CuiHtml::e((string) ($t['message'] ?? '')) . '</p>';
    }
}
echo '</section>';
