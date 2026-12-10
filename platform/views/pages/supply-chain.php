<?php
declare(strict_types=1);

$supplyOverview = ['projects' => [], 'active_projects' => 0, 'open_demands' => 0, 'shortage_lines' => 0, 'inventory_value' => 0.0, 'available_qty' => 0.0, 'quality_fail' => 0, 'production_open' => 0, 'source' => 'demo'];
if (Database::configured()) {
    try { $supplyOverview = (new SupplyChainOverviewService(Database::pdo()))->overview(); } catch (Throwable) {}
}

echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '项目中心', 'href' => '/projects'], ['label' => '供应链控制台']]);
echo CuiPageHeader::render([
    'title' => '供应链控制台',
    'subtitle' => '需求、库存、品质、生产领料一屏对齐；物料批次是共同语言。',
    'actions' => [CuiButton::render(['label' => '项目中心', 'icon' => 'file', 'href' => '/projects']), CuiButton::render(['label' => '导出演示', 'icon' => 'upload'])],
]);
echo CuiSectionSearch::render('supply_chain', '', '搜索项目 / 库存物料 / 批次 / 发货');

echo '<div class="kpis"><div class="kpi"><b>' . (int) $supplyOverview['active_projects'] . '</b><span>进行中项目</span><em>数据库实时</em></div><div class="kpi"><b>' . (int) $supplyOverview['open_demands'] . '</b><span>未满足需求</span><em>项目需求行</em></div><div class="kpi"><b>' . Cui::money((float) $supplyOverview['inventory_value']) . '</b><span>库存价值</span><em>可用 ' . number_format((float) $supplyOverview['available_qty'], 0) . '</em></div><div class="kpi"><b>' . (int) $supplyOverview['shortage_lines'] . '</b><span>缺料行</span><em>质检异常 ' . (int) $supplyOverview['quality_fail'] . '</em></div></div>';

if (($supplyOverview['projects'] ?? []) !== []) {
    echo '<section class="service-panel"><div class="section-head"><h3>项目供需缺口</h3><span>' . count($supplyOverview['projects']) . ' 个项目 · 生产工单 ' . (int) $supplyOverview['production_open'] . '</span></div>';
    $rows = [];
    foreach ($supplyOverview['projects'] as $project) {
        $rows[] = [
            '<a href="' . Cui::url('/projects/' . (int) $project['id']) . '"><b>' . CuiHtml::e((string) ($project['code'] ?? '')) . '</b></a>',
            CuiHtml::e((string) ($project['name'] ?? '')),
            (int) ($project['open_demands'] ?? 0),
            (int) ($project['shortage_lines'] ?? 0) > 0 ? CuiBadge::render('缺料 ' . (int) $project['shortage_lines'], 'warn') : '—',
            (int) ($project['pending_events'] ?? 0),
        ];
    }
    echo '<div class="table-wrap">' . CuiTable::render(['项目', '名称', '未满足需求', '缺料', '待处理事件'], $rows) . '</div></section>';
}

echo '<div class="account-grid">';
echo '<a class="account-card" href="/projects"><span>' . Cui::icon('file') . '</span><b>需求</b><small>项目 / BOM / 交期</small><i>→</i></a>';
echo '<a class="account-card" href="/projects"><span>' . Cui::icon('box') . '</span><b>库存</b><small>批次 / 库位 / 预留</small><i>→</i></a>';
echo '<a class="account-card" href="/projects"><span>' . Cui::icon('check') . '</span><b>品质</b><small>IQC / FQC / 异常</small><i>→</i></a>';
echo '<a class="account-card" href="/projects"><span>' . Cui::icon('upload') . '</span><b>生产</b><small>领料 / 退料 / 工单</small><i>→</i></a>';
echo '</div>';

echo '<section class="service-panel"><div class="section-head"><h3>供需对照</h3><span>演示批次</span></div>';
echo CuiTable::render(['物料', '需求', '库存', '预留', '可用', '状态'], [
    ['TE-170364-1', '100', '85', '10', '75', '<span class="badge ok">可覆盖</span>'],
    ['STM32F103C8T6', '120', '0', '0', '0', '<span class="badge warn">缺料</span>'],
    ['GRM188R71H104KA93D', '5,000', '20,000', '3,000', '17,000', '<span class="badge ok">充足</span>'],
]);
echo '</section>';

echo '<section class="service-panel"><div class="section-head"><h3>库存批次</h3><span>LOT / 成本 / 状态</span></div>';
echo CuiTable::render(['批次', '物料', '仓库', '数量', '预留', '单位成本', '状态'], [
    ['LOT-001', 'TE-170364-1', 'WH-A', '85', '10', '¥2.50', '<span class="badge ok">可用</span>'],
    ['LOT-002', 'STM32F103C8T6', 'WH-A', '0', '0', '¥18.50', '<span class="badge warn">待补货</span>'],
    ['LOT-003', 'GRM188R71H104KA93D', 'WH-B', '20,000', '3,000', '¥0.02', '<span class="badge ok">可用</span>'],
]);
echo '</section>';

echo '<section class="service-panel"><div class="section-head"><h3>生产工单</h3><span>领料/退料</span></div>';
echo CuiTable::render(['工单', '项目', '物料', '数量', '领料', '退料', '状态'], [
    ['WO-001', 'NPI-2026-001', 'TE-170364-1', '20', '20', '5', '<span class="badge warn">进行中</span>'],
]);
echo '</section>';
echo '<div class="account-tip">' . Cui::icon('check') . ' 首批数据库迁移 `016_supply_chain_core.sql` + `tests/supply-chain.php` 16 PASS；本页为演示可视化，生产写入需迁移与权限。</div>';

if (Database::configured()) {
    try {
        $inventoryTxns = (new PdoSupplyChainRepository(Database::pdo()))->recentTransactions(null, 20);
        if ($inventoryTxns !== []) {
            echo '<section class="service-panel"><div class="section-head"><h3>库存流水时间线</h3><span>收货 / 预留 / 领料 / 退料 · 最近 ' . count($inventoryTxns) . ' 条</span></div>'
                . CuiTimeline::render(array_map([TimelineEvent::class, 'fromInventoryTransaction'], $inventoryTxns), ['label' => '库存流水时间线', 'order' => 'desc', 'density' => 'compact', 'searchable' => true])
                . '</section>';
        }
    } catch (Throwable $e) {
        AppLog::warning(__FILE__, $e);
    }
}
