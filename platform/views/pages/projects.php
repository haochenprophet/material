<?php
declare(strict_types=1);

echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '项目中心']]);
echo CuiPageHeader::render([
    'title' => '项目中心',
    'subtitle' => 'NPI / IPD 阶段、物料需求、库存与生产进度放在同一条项目时间线上。',
    'actions' => [
        CuiButton::render(['label' => '供应链控制台', 'icon' => 'box', 'href' => '/supply-chain', 'attrs' => ['class' => 'btn-bom']]),
        CuiButton::render(['label' => 'NPI-2026-001', 'icon' => 'file', 'href' => '/projects/1']),
    ],
]);

echo '<div class="kpis"><div class="kpi"><b>4</b><span>进行中项目</span><em>2 个待 Gate</em></div><div class="kpi"><b>18</b><span>需求行</span><em>3 个缺口</em></div><div class="kpi"><b>￥212.5K</b><span>项目库存</span><em>演示数据</em></div><div class="kpi"><b>1</b><span>质量异常</span><em>待复核</em></div></div>';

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
