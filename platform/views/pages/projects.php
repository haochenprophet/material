<?php
declare(strict_types=1);

$projectOverview = ['projects' => [], 'active' => 0, 'open_demands' => 0, 'shortage_lines' => 0, 'pending_events' => 0, 'source' => 'demo'];
if (Database::configured()) {
    try { $projectOverview = (new ProjectPortfolioOverviewService(Database::pdo()))->overview(); } catch (Throwable) {}
}

echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '项目中心']]);
echo CuiPageHeader::render([
    'title' => '项目中心',
    'subtitle' => 'NPI / IPD 阶段、物料需求、库存与生产进度放在同一条项目时间线上。',
    'actions' => [
        CuiButton::render(['label' => '供应链控制台', 'icon' => 'box', 'href' => '/supply-chain', 'attrs' => ['class' => 'btn-bom']]),
        CuiButton::render(['label' => 'NPI-2026-001', 'icon' => 'file', 'href' => '/projects/1']),
    ],
]);
echo CuiSectionSearch::render('projects', '', '搜索项目名称 / 编码 / 负责人');

echo '<div class="kpis"><div class="kpi"><b>' . (int) $projectOverview['active'] . '</b><span>进行中项目</span><em>数据库实时</em></div><div class="kpi"><b>' . (int) $projectOverview['open_demands'] . '</b><span>未满足需求行</span><em>待寻源/待覆盖</em></div><div class="kpi"><b>' . (int) $projectOverview['shortage_lines'] . '</b><span>缺料行</span><em>库存不足</em></div><div class="kpi"><b>' . (int) $projectOverview['pending_events'] . '</b><span>待处理事件</span><em>Gate/异常</em></div></div>';

if (($projectOverview['projects'] ?? []) !== []) {
    echo '<section class="service-panel"><div class="section-head"><h3>项目组合</h3><span>' . count($projectOverview['projects']) . ' 个项目 · ' . CuiHtml::e((string) $projectOverview['source']) . '</span></div>';
    $rows = [];
    foreach ($projectOverview['projects'] as $project) {
        $rows[] = [
            '<a href="' . Cui::url('/projects/' . (int) $project['id']) . '"><b>' . CuiHtml::e((string) ($project['code'] ?? '')) . '</b></a>',
            CuiHtml::e((string) ($project['name'] ?? '')),
            CuiHtml::e((string) ($project['stage'] ?? '')),
            CuiBadge::render((string) ($project['status'] ?? ''), (string) ($project['status'] ?? '') === 'active' ? 'ok' : 'warn'),
            CuiHtml::e((string) ($project['owner'] ?? '')),
            (int) ($project['open_demands'] ?? 0),
            (int) ($project['shortage_lines'] ?? 0) > 0 ? CuiBadge::render('缺料 ' . (int) $project['shortage_lines'], 'warn') : '—',
            (int) ($project['pending_events'] ?? 0),
        ];
    }
    echo '<div class="table-wrap">' . CuiTable::render(['项目', '名称', '阶段', '状态', '负责人', '未满足需求', '缺料', '待处理事件'], $rows) . '</div></section>';
} else {
    echo '<div class="alert alert-info">暂无真实项目数据；以下为 NPI/IPD 演示流程。</div>';
}

echo '<section class="service-panel"><div class="section-head"><h3>NPI / IPD 阶段</h3><span>示例：智能网关 NPI</span></div><div class="service-steps">';
$gates = [['01', '概念', '需求/市场'], ['02', '计划', 'BOM/成本'], ['03', '开发', '打样/验证'], ['04', '量产', '放行/转产']];
foreach ($gates as $i => [$n, $t, $d]) {
    echo '<div class="service-step' . ($i === 2 ? ' sc-current' : '') . '"><span>' . $n . '</span><b>' . CuiHtml::e($t) . '</b><small>' . CuiHtml::e($d) . '</small></div>';
}
echo '</div></section>';

echo '<div class="account-grid">';
echo '<a class="account-card" href="/supply-chain"><span>' . Cui::icon('box') . '</span><b>需求与库存</b><small>需求 100 / 可用 70</small><i>→</i></a>';
echo '<a class="account-card" href="/supply-chain"><span>' . Cui::icon('check') . '</span><b>IQC / 品质</b><small>1 条待复核</small><i>→</i></a>';
echo '<a class="account-card" href="/supply-chain"><span>' . Cui::icon('upload') . '</span><b>生产领料</b><small>WO-001 · 20 件</small><i>→</i></a>';
echo '<a class="account-card" href="/service"><span>' . Cui::icon('user') . '</span><b>项目服务</b><small>跨部门升级</small><i>→</i></a>';
echo '</div>';

echo '<section class="service-panel"><div class="section-head"><h3>项目时间线</h3><span>演示数据 · 可追溯</span></div>';
$events = [
    ['09:00', '项目创建', 'NPI-2026-001 智能网关 NPI', '项目经理'],
    ['09:20', '需求归集', 'TE-170364-1 × 100；连接器交期 7 天', '买家/计划'],
    ['10:05', '收货 / IQC', 'LOT-001 × 100；IQC 通过', '仓库/品质'],
    ['10:30', '预留 / 领料', '预留 30；生产领料 20', '计划/生产'],
    ['11:00', '异常', 'FQC 不良 1 条（虚焊）', '品质'],
];
foreach ($events as [$time, $title, $desc, $actor]) {
    echo '<div class="bom-line sc-event"><span class="no">' . CuiHtml::e($time) . '</span><div class="grow"><b>' . CuiHtml::e($title) . '</b><small>' . CuiHtml::e($desc) . '</small></div><span class="tiny">' . CuiHtml::e($actor) . '</span></div>';
}
echo '</section>';
echo '<div class="account-tip">' . Cui::icon('alert') . ' 项目/库存/品质为演示数据；首批数据库迁移与 SQLite 测试已通过，生产写入需权限与迁移窗口。</div>';
