<?php
declare(strict_types=1);
/** @var string $id */
$id = (int) ($id ?? 0);
$project = null;
$demands = [];
$timeline = [];
$summary = [];
$quotes = [];
$matches = [];
$alternatives = [];
$shortages = [];
$forecasts = [];
$allocations = [];
$contracts = [];
$boms = [];
if (Database::configured()) {
    try {
        $repo = new PdoSupplyChainRepository(Database::pdo());
        $project = $repo->findProject($id);
        if ($project !== null) {
            $demands = $repo->demands($id);
            $timeline = $repo->timeline($id);
            $summary = $repo->projectSummary($id);
            $quotes = $repo->quotes($id);
            $matches = $repo->demandMatches($id);
            $alternatives = $repo->alternatives($id);
            $shortages = $repo->shortages($id);
            $forecasts = $repo->forecasts($id);
            $allocations = $repo->allocations($id);
            $contracts = $repo->contracts($id);
            $boms = $repo->boms($id);
        }
    } catch (Throwable) {
        $project = null;
    }
}

if ($project === null) {
    echo CuiEmpty::render('项目不存在', '请从项目中心进入；本地演示项目需先执行 seed-supply-chain.php。', CuiButton::render(['label' => '返回项目中心', 'href' => '/projects']));
    return;
}

$notice = Cui::flash('project_notice');
$error = Cui::flash('project_error');
echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '项目中心', 'href' => '/projects'], ['label' => $project['code']]]);
echo CuiPageHeader::render([
    'title' => $project['name'],
    'subtitle' => $project['code'] . ' · ' . strtoupper((string) $project['project_type']) . ' · ' . $project['owner'],
    'meta' => CuiBadge::render((string) $project['status'], $project['status'] === 'active' ? 'ok' : 'warn'),
    'actions' => [CuiButton::render(['label' => '问题反馈', 'icon' => 'alert', 'href' => '/issues?source_channel=bom&source_ref_type=project&source_ref_id=' . rawurlencode((string) $project['id']) . '&title=' . rawurlencode('项目 ' . $project['name'] . ' 问题')]), CuiButton::render(['label' => '供应链控制台', 'icon' => 'box', 'href' => '/supply-chain'])],
]);
if ($notice !== null) { echo '<div class="alert alert-ok">' . CuiHtml::e($notice) . '</div>'; }
if ($error !== null) { echo '<div class="alert alert-error">' . CuiHtml::e($error) . '</div>'; }

echo '<div class="kpis"><div class="kpi"><b>' . (int) $summary['demand_count'] . '</b><span>需求行</span><em>' . number_format((float) $summary['demand_qty']) . ' 件</em></div><div class="kpi"><b>' . number_format((float) $summary['stock_qty']) . '</b><span>库存</span><em>预留 ' . number_format((float) $summary['reserved_qty']) . '</em></div><div class="kpi"><b>¥' . number_format((float) $summary['stock_value'], 2) . '</b><span>库存金额</span><em>批次成本</em></div><div class="kpi"><b>' . (int) $summary['failed_inspections'] . '</b><span>不良检验</span><em>需隔离</em></div></div>';

echo '<section class="service-panel"><div class="section-head"><h3>新增需求</h3><span>CSRF / 登录保护</span></div>';
if (!Auth::check()) {
    echo '<p class="hint">写入需求需要登录：<a href="' . Cui::url('/login?next=' . rawurlencode('/projects/' . $id)) . '">去登录 →</a></p>';
} else {
    echo '<form method="post" action="' . Cui::url('/projects/' . $id . '/demand') . '" class="cat-filter">' . Cui::csrfField();
    echo '<div class="filter-group"><span>物料号</span><input class="input" name="material_part" required placeholder="TE-170364-1"></div>';
    echo '<div class="filter-group"><span>物料名</span><input class="input" name="material_name" placeholder="4Pin 连接器"></div>';
    echo '<div class="filter-group"><span>数量</span><input class="input" name="quantity" type="number" min="0.0001" step="0.01" required></div>';
    echo '<div class="filter-group"><span>需求日期</span><input class="input" name="need_date" type="date"></div>';
    echo '<div class="filter-actions">' . CuiButton::render(['label' => '添加需求', 'variant' => 'primary', 'type' => 'submit']) . '</div></form>';
}
echo '</section>';

echo '<section class="service-panel"><div class="section-head"><h3>需求清单</h3><span>' . count($demands) . ' 行</span></div>';
if ($demands === []) {
    echo '<p class="hint">暂无需求；通过上方表单添加第一条。</p>';
} else {
    $rows = [];
    foreach ($demands as $d) {
        $rows[] = [CuiHtml::e((string) $d['material_part']), CuiHtml::e((string) $d['material_name']), CuiHtml::e((string) $d['quantity']), CuiHtml::e((string) ($d['need_date'] ?? '—')), CuiBadge::render((string) $d['status'], $d['status'] === 'open' ? 'warn' : 'ok')];
    }
    echo CuiTable::render(['物料号', '名称', '数量', '需求日期', '状态'], $rows);
}
echo '</section>';

echo '<section class="service-panel"><div class="section-head"><h3>供应商报价</h3><span>' . count($quotes) . ' 份</span></div>';
if ($quotes === []) {
    echo '<p class="hint">暂无报价；后端已支持 `createQuote`，可通过服务/API 创建。</p>';
} else {
    $qRows = [];
    foreach ($quotes as $q) {
        $qRows[] = [CuiHtml::e((string) $q['code']), CuiHtml::e((string) $q['supplier_name']), '¥' . number_format((float) $q['total_amount'], 2), CuiHtml::e((string) $q['lead_days']) . ' 天', CuiBadge::render((string) $q['status'], $q['status'] === 'accepted' ? 'ok' : 'warn')];
    }
    echo CuiTable::render(['报价号', '供应商', '合计', '交期', '状态'], $qRows);
}
echo '</section>';

echo '<section class="service-panel"><div class="section-head"><h3>供需匹配</h3><span>需求 vs 可用库存</span></div>';
if ($matches === []) {
    echo '<p class="hint">暂无需求匹配。</p>';
} else {
    $mRows = [];
    foreach ($matches as $m) {
        $kind = $m['status'] === 'covered' ? 'ok' : ($m['status'] === 'partial' ? 'warn' : 'fail');
        $label = $m['status'] === 'covered' ? '已覆盖' : ($m['status'] === 'partial' ? '部分缺口' : '缺料');
        $mRows[] = [CuiHtml::e((string) $m['material_part']), CuiHtml::e((string) $m['material_name']), number_format((float) $m['demand_qty']), number_format((float) $m['available']), number_format((float) $m['gap']), CuiBadge::render($label, $kind)];
    }
    echo CuiTable::render(['物料号', '名称', '需求', '可用', '缺口', '状态'], $mRows);
}
echo '</section>';

echo '<section class="service-panel"><div class="section-head"><h3>BOM 版本</h3><span>' . count($boms) . ' 个</span></div>';
if (Auth::check()) {
    echo '<form method="post" action="' . Cui::url('/projects/' . $id . '/bom') . '" class="cat-filter">' . Cui::csrfField();
    echo '<div class="filter-group"><span>BOM 编码</span><input class="input" name="code" required placeholder="BOM-GW-01"></div>';
    echo '<div class="filter-group"><span>版本</span><input class="input" name="version" value="A" size="4"></div>';
    echo '<div class="filter-group"><span>组件料号</span><input class="input" name="component_part" placeholder="TE-170364-1"></div>';
    echo '<div class="filter-group"><span>单机用量</span><input class="input" name="quantity_per" type="number" min="0.000001" step="0.0001" value="1"></div>';
    echo '<div class="filter-actions">' . CuiButton::render(['label' => '保存 BOM', 'variant' => 'primary', 'type' => 'submit']) . '</div></form>';
}
if ($boms === []) {
    echo '<p class="hint">暂无 BOM 版本。</p>';
} else {
    foreach ($boms as $b) {
        $lines = $repo->bomLines((int) $b['id']);
        echo '<div class="section-head"><h3>' . CuiHtml::e((string) $b['code']) . ' · v' . CuiHtml::e((string) $b['version']) . '</h3>' . CuiBadge::render((string) $b['status'], 'warn') . '</div>';
        $bRows = [];
        foreach ($lines as $l) {
            $bRows[] = [CuiHtml::e((string) $l['component_part']), CuiHtml::e((string) $l['component_name']), CuiHtml::e((string) $l['quantity_per']) . ' / ' . CuiHtml::e((string) $l['unit'])];
        }
        echo $bRows === [] ? '<p class="hint">暂无组件行。</p>' : CuiTable::render(['组件料号', '名称', '用量'], $bRows);
    }
}
echo '</section>';

echo '<section class="service-panel"><div class="section-head"><h3>项目合同</h3><span>' . count($contracts) . ' 份</span></div>';
if (Auth::check()) {
    echo '<form method="post" action="' . Cui::url('/projects/' . $id . '/contract') . '" class="cat-filter">' . Cui::csrfField();
    echo '<div class="filter-group"><span>合同号</span><input class="input" name="contract_no" required></div>';
    echo '<div class="filter-group"><span>供应商</span><input class="input" name="supplier_name" required></div>';
    echo '<div class="filter-group"><span>金额</span><input class="input" name="amount" type="number" min="0" step="0.01" value="0"></div>';
    echo '<div class="filter-group"><span>开始</span><input class="input" name="start_date" type="date"></div>';
    echo '<div class="filter-group"><span>结束</span><input class="input" name="end_date" type="date"></div>';
    echo '<div class="filter-actions">' . CuiButton::render(['label' => '保存合同', 'variant' => 'primary', 'type' => 'submit']) . '</div></form>';
}
if ($contracts === []) {
    echo '<p class="hint">暂无合同。</p>';
} else {
    $cRows = [];
    foreach ($contracts as $c) {
        $cRows[] = [CuiHtml::e((string) $c['contract_no']), CuiHtml::e((string) $c['supplier_name']), '¥' . number_format((float) $c['amount'], 2), CuiHtml::e((string) ($c['start_date'] ?? '—')), CuiBadge::render((string) $c['status'], $c['status'] === 'active' ? 'ok' : 'warn')];
    }
    echo CuiTable::render(['合同号', '供应商', '金额', '开始', '状态'], $cRows);
}
echo '</section>';

echo '<section class="service-panel"><div class="section-head"><h3>需求分配</h3><span>' . count($allocations) . ' 条</span></div>';
if (Auth::check()) {
    echo '<form method="post" action="' . Cui::url('/projects/' . $id . '/allocate') . '" style="margin:0 0 8px">' . Cui::csrfField() . CuiButton::render(['label' => '自动分配可用库存', 'icon' => 'box', 'type' => 'submit', 'size' => 'sm']) . '</form>';
}
if ($allocations === []) {
    echo '<p class="hint">暂无分配；点击自动分配，将需求预留到可用批次。</p>';
} else {
    $aRows = [];
    foreach ($allocations as $a) {
        $aRows[] = ['#' . (int) $a['demand_id'], 'LOT#' . (int) $a['lot_id'], number_format((float) $a['quantity']), CuiBadge::render((string) $a['status'], $a['status'] === 'reserved' ? 'ok' : 'warn')];
    }
    echo CuiTable::render(['需求', '批次', '数量', '状态'], $aRows);
}
echo '</section>';

echo '<section class="service-panel"><div class="section-head"><h3>需求预测</h3><span>月度滚动</span></div>';
if (Auth::check()) {
    echo '<form method="post" action="' . Cui::url('/projects/' . $id . '/forecast') . '" class="cat-filter">' . Cui::csrfField();
    echo '<div class="filter-group"><span>物料号</span><input class="input" name="material_part" required placeholder="TE-170364-1"></div>';
    echo '<div class="filter-group"><span>周期</span><input class="input" name="period" type="month" required></div>';
    echo '<div class="filter-group"><span>数量</span><input class="input" name="quantity" type="number" min="0.0001" step="0.01" required></div>';
    echo '<div class="filter-group"><span>置信度</span><input class="input" name="confidence" type="number" min="0" max="100" value="60"></div>';
    echo '<div class="filter-actions">' . CuiButton::render(['label' => '保存预测', 'variant' => 'primary', 'type' => 'submit']) . '</div></form>';
}
if ($forecasts !== []) {
    $fRows = [];
    foreach ($forecasts as $f) {
        $fRows[] = [CuiHtml::e((string) $f['material_part']), CuiHtml::e((string) $f['period']), number_format((float) $f['quantity']), number_format((float) $f['confidence'], 1) . '%', CuiBadge::render((string) $f['status'], 'warn')];
    }
    echo CuiTable::render(['物料号', '周期', '预测数量', '置信度', '状态'], $fRows);
} else {
    echo '<p class="hint">暂无预测。</p>';
}
echo '</section>';

echo '<section class="service-panel"><div class="section-head"><h3>缺口清单</h3><span>MRP 快照</span></div>';
if (Auth::check()) {
    echo '<form method="post" action="' . Cui::url('/projects/' . $id . '/shortages/refresh') . '" style="margin:0 0 8px">' . Cui::csrfField() . CuiButton::render(['label' => '刷新缺口', 'icon' => 'scan', 'type' => 'submit', 'size' => 'sm']) . '</form>';
}
if ($shortages === []) {
    echo '<p class="hint">暂无缺口记录；先刷新或添加无库存需求。</p>';
} else {
    $sRows = [];
    foreach ($shortages as $s) {
        $sRows[] = [CuiHtml::e((string) $s['material_part']), number_format((float) $s['gap_qty']), CuiBadge::render((string) $s['status'], $s['status'] === 'covered' || $s['status'] === 'closed' ? 'ok' : 'warn'), CuiHtml::e((string) $s['source'])];
    }
    echo CuiTable::render(['物料号', '缺口', '状态', '来源'], $sRows);
}
echo '</section>';

echo '<section class="service-panel"><div class="section-head"><h3>替代料</h3><span>工程验证</span></div>';
if (!Auth::check()) {
    echo '<p class="hint">写入替代料需要登录：<a href="' . Cui::url('/login?next=' . rawurlencode('/projects/' . $id)) . '">去登录 →</a></p>';
} else {
    echo '<form method="post" action="' . Cui::url('/projects/' . $id . '/alternative') . '" class="cat-filter">' . Cui::csrfField();
    echo '<div class="filter-group"><span>主料</span><input class="input" name="primary_part" required placeholder="TE-170364-1"></div>';
    echo '<div class="filter-group"><span>替代料</span><input class="input" name="alternative_part" required placeholder="TE-170364-2"></div>';
    echo '<div class="filter-group"><span>说明</span><input class="input" name="reason" placeholder="pin-to-pin / 交期替代"></div>';
    echo '<div class="filter-actions">' . CuiButton::render(['label' => '提交替代', 'variant' => 'primary', 'type' => 'submit']) . '</div></form>';
}
if ($alternatives !== []) {
    $aRows = [];
    foreach ($alternatives as $a) {
        $aRows[] = [CuiHtml::e((string) $a['primary_part']), CuiHtml::e((string) $a['alternative_part']), CuiHtml::e((string) ($a['reason'] ?? '')), CuiBadge::render((string) $a['status'], $a['status'] === 'approved' ? 'ok' : 'warn')];
    }
    echo CuiTable::render(['主料', '替代料', '原因', '状态'], $aRows);
} else {
    echo '<p class="hint">暂无替代料。</p>';
}
echo '</section>';

echo '<section class="service-panel"><div class="section-head"><h3>新增供应商报价</h3><span>单行 RFQ 报价</span></div>';
if (!Auth::check()) {
    echo '<p class="hint">写入报价需要登录：<a href="' . Cui::url('/login?next=' . rawurlencode('/projects/' . $id)) . '">去登录 →</a></p>';
} else {
    echo '<form method="post" action="' . Cui::url('/projects/' . $id . '/quote') . '" class="cat-filter">' . Cui::csrfField();
    echo '<div class="filter-group"><span>供应商</span><input class="input" name="supplier_name" required placeholder="华强北供应商"></div>';
    echo '<div class="filter-group"><span>物料号</span><input class="input" name="material_part" required placeholder="TE-170364-1"></div>';
    echo '<div class="filter-group"><span>数量</span><input class="input" name="quantity" type="number" min="0.0001" step="0.01" required></div>';
    echo '<div class="filter-group"><span>单价</span><input class="input" name="unit_price" type="number" min="0" step="0.0001" required></div>';
    echo '<div class="filter-group"><span>交期(天)</span><input class="input" name="lead_days" type="number" min="0" step="1" value="5"></div>';
    echo '<div class="filter-group"><span>有效期</span><input class="input" name="valid_until" type="date"></div>';
    echo '<div class="filter-actions">' . CuiButton::render(['label' => '创建报价', 'variant' => 'primary', 'type' => 'submit']) . '</div></form>';
}
echo '</section>';

echo '<section class="service-panel"><div class="section-head"><h3>项目时间线</h3><span>' . count($timeline) . ' 个事件</span></div>';
if ($timeline === []) {
    echo '<p class="hint">暂无事件。</p>';
} else {
    foreach ($timeline as $ev) {
        echo '<div class="bom-line"><span class="no">' . CuiHtml::e(substr((string) $ev['event_at'], 11, 5)) . '</span><div class="grow"><b>' . CuiHtml::e((string) $ev['title']) . '</b><small>' . CuiHtml::e((string) $ev['event_type']) . ' · ' . CuiHtml::e((string) ($ev['actor'] ?? '')) . '</small></div>' . CuiBadge::render((string) $ev['status'], $ev['status'] === 'done' ? 'ok' : 'warn') . '</div>';
    }
}
echo '</section>';
