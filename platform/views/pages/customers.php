<?php
declare(strict_types=1);
$customerRows = [];
$opportunities = [];
$summary = ['customers' => 0, 'contacts' => 0, 'open_opportunities' => 0, 'pipeline' => 0.0];
$repo = null;
if (Database::configured()) {
    try {
        $repo = new PdoBuyerCrmRepository(Database::pdo());
        $customerRows = $repo->customers();
        $opportunities = $repo->opportunities();
        $summary = $repo->summary();
    } catch (Throwable) {
        $customerRows = [];
    }
}
$notice = Cui::flash('crm_notice');
$error = Cui::flash('crm_error');

echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '客户与商机']]);
echo CuiPageHeader::render([
    'title' => '客户与商机',
    'subtitle' => '买家档案、联系人、商机与信用，一条线索贯穿到项目和订单。',
    'actions' => [CuiButton::render(['label' => '线索与广告', 'icon' => 'chart', 'href' => '/leads']), CuiButton::render(['label' => '买家中心', 'icon' => 'user', 'href' => '/account'])],
]);
echo CuiSectionSearch::render('customers', '', '搜索客户名称 / 编码 / 邮箱');
if ($notice !== null) { echo '<div class="alert alert-ok">' . CuiHtml::e($notice) . '</div>'; }
if ($error !== null) { echo '<div class="alert alert-error">' . CuiHtml::e($error) . '</div>'; }

echo '<div class="kpis"><div class="kpi"><b>' . (int) $summary['customers'] . '</b><span>客户</span><em>档案</em></div><div class="kpi"><b>' . (int) $summary['contacts'] . '</b><span>联系人</span><em>决策链</em></div><div class="kpi"><b>' . (int) $summary['open_opportunities'] . '</b><span>开放商机</span><em>跟进中</em></div><div class="kpi"><b>¥' . number_format((float) $summary['pipeline'], 0) . '</b><span>商机金额</span><em>演示</em></div></div>';

echo '<div class="dev-columns"><section class="service-panel"><div class="section-head"><h3>新建客户</h3><span>编码唯一</span></div>';
if (!Auth::check()) { echo '<p class="hint">需要登录。</p>'; } else {
    echo '<form method="post" action="' . Cui::url('/customers') . '" class="cat-filter">' . Cui::csrfField();
    echo '<div class="filter-group"><span>编码</span><input class="input" name="code" required placeholder="CUST-001"></div>';
    echo '<div class="filter-group"><span>名称</span><input class="input" name="name" required></div>';
    echo '<div class="filter-group"><span>类型</span><select class="input" name="customer_type"><option value="buyer">买家</option><option value="enterprise">企业</option><option value="distributor">渠道</option></select></div>';
    echo '<div class="filter-group"><span>负责人</span><input class="input" name="owner"></div>';
    echo '<div class="filter-group"><span>邮箱</span><input class="input" name="email" type="email"></div>';
    echo '<div class="filter-group"><span>授信</span><input class="input" name="credit_limit" type="number" min="0" step="0.01" value="0"></div>';
    echo '<div class="filter-actions">' . CuiButton::render(['label' => '保存客户', 'variant' => 'primary', 'type' => 'submit']) . '</div></form>';
}
echo '</section>';

echo '<section class="service-panel"><div class="section-head"><h3>新建商机</h3><span>关联客户</span></div>';
if (!Auth::check()) { echo '<p class="hint">需要登录。</p>'; } else {
    echo '<form method="post" action="' . Cui::url('/customers/opportunity') . '" class="cat-filter">' . Cui::csrfField();
    echo '<div class="filter-group"><span>客户</span><select class="input" name="customer_id" required>';
    foreach ($customerRows as $c) { echo '<option value="' . (int) $c['id'] . '">' . CuiHtml::e((string) $c['name']) . '</option>'; }
    echo '</select></div>';
    echo '<div class="filter-group"><span>标题</span><input class="input" name="title" required></div>';
    echo '<div class="filter-group"><span>阶段</span><input class="input" name="stage" value="lead"></div>';
    echo '<div class="filter-group"><span>金额</span><input class="input" name="amount" type="number" min="0" step="0.01" value="0"></div>';
    echo '<div class="filter-actions">' . CuiButton::render(['label' => '保存商机', 'variant' => 'primary', 'type' => 'submit']) . '</div></form>';
}
echo '</section></div>';

echo '<section class="service-panel"><div class="section-head"><h3>客户档案</h3><span>' . count($customerRows) . ' 个（最近）</span></div>';
if ($customerRows === []) { echo '<p class="hint">暂无客户；通过上方表单创建。</p>'; }
else {
    $rows = [];
    foreach ($customerRows as $c) {
        $rows[] = [CuiHtml::e((string) $c['code']), CuiHtml::e((string) $c['name']), CuiHtml::e((string) $c['customer_type']), CuiHtml::e((string) ($c['owner'] ?? '')), '¥' . number_format((float) $c['credit_limit'], 2), CuiBadge::render((string) $c['status'], 'ok')];
    }
    echo CuiTable::render(['编码', '名称', '类型', '负责人', '授信', '状态'], $rows);
}
echo '</section>';

echo '<section class="service-panel"><div class="section-head"><h3>商机管道</h3><span>' . count($opportunities) . ' 条（最近）</span></div>';
if ($opportunities === []) { echo '<p class="hint">暂无商机。</p>'; }
else {
    $rows = [];
    foreach ($opportunities as $o) {
        $rows[] = [CuiHtml::e((string) $o['title']), CuiHtml::e((string) $o['stage']), '¥' . number_format((float) $o['amount'], 2), CuiBadge::render((string) $o['status'], $o['status'] === 'open' ? 'warn' : 'ok')];
    }
    echo CuiTable::render(['标题', '阶段', '金额', '状态'], $rows);
}
echo '</section>';
