<?php
declare(strict_types=1);
$kpis = DemoData::kpis();
$orders = DemoData::orders();
$adminOverview = null;
if (Database::configured()) {
    try { $adminOverview = (new AdminExceptionOverviewService(Database::pdo()))->overview(); } catch (Throwable) { $adminOverview = null; }
}

echo CuiPageHeader::render([
    'title' => '运营工作台',
    'subtitle' => '今天需要处理的审核、异常、结算；移动端只保留查看/审批。',
    'actions' => [CuiButton::render(['label' => '导出', 'icon' => 'file']), CuiButton::render(['label' => '批量审核', 'variant' => 'primary', 'data' => ['action' => 'toast', 'toast' => '演示：批量审核']])],
]);
echo CuiSectionSearch::render('admin', '', '搜索后台订单 / 问题 / 认证 / 通知');

echo '<nav class="admin-tabs" aria-label="后台模块">';
$adminTabs = [
    ['订单服务', '/admin/orders', true],
    ['问题中心', '/admin/issues', false],
    ['提报审核', '/admin/listings', false],
    ['信用 / 商家', '/admin/credits', false],
    ['KYC', '/admin/kyc', false],
    ['沙箱支付', '/admin/payments', false],
    ['佣金', '/admin/commission', false],
    ['品类质量', '/admin/category-quality', false],
    ['运维 / 版本', '/trace', false],
];
foreach ($adminTabs as [$label, $href, $active]) {
    echo '<a class="admin-tab' . ($active ? ' active' : '') . '" href="' . Cui::url($href) . '"' . ($active ? ' aria-current="page"' : '') . '>' . CuiHtml::e($label) . '</a>';
}
echo '</nav>';

echo '<div class="kpis">';
if (is_array($adminOverview)) {
    echo CuiKpi::render((string) $adminOverview['pending_demands'], '待审需求', '进入审核');
    echo CuiKpi::render((string) $adminOverview['pending_listings'], '待审提报', '商品/资质');
    echo CuiKpi::render((string) $adminOverview['failed_automation'], '自动化失败', '需排查');
    echo CuiKpi::render((string) $adminOverview['bank_exceptions'], '银行差异', '待处理');
    echo CuiKpi::render(Cui::money((float) $adminOverview['overdue_amount']), '逾期应收', $adminOverview['overdue_ar'] . ' 张账单');
    echo CuiKpi::render((string) $adminOverview['match_mismatch'], '对账金额不一致', '多单匹配');
    echo CuiKpi::render((string) ($adminOverview['qualification_expired'] ?? 0), '资质已过期', '供应商证书');
    echo CuiKpi::render((string) ($adminOverview['quality_failures'] ?? 0), '质检异常', '24 小时');
    echo '</div>';
    echo '<p class="hint"><a class="link" href="' . Cui::url('/demands?tab=review') . '">审核需求</a> · <a class="link" href="' . Cui::url('/demands/finance') . '">财务差异</a> · <a class="link" href="' . Cui::url('/quality/analytics') . '">质量分析</a> · <a class="link" href="' . Cui::url('/suppliers?risk=expired') . '">资质过期</a></p>';
    echo '<div class="admin-exceptions"><b>今日必须处理</b><a href="/demands?tab=review">待审需求 ' . (int) $adminOverview['pending_demands'] . '</a><a href="/admin/listings">待审提报 ' . (int) $adminOverview['pending_listings'] . '</a><a href="/demands/finance">银行差异 ' . (int) $adminOverview['bank_exceptions'] . '</a><a href="/demands/finance">自动化失败 ' . (int) $adminOverview['failed_automation'] . '</a><a href="/admin/notifications">通知失败 ' . (int) $adminOverview['notification_failed'] . '</a><a href="/admin/kyc">KYC 待审 ' . (int) $adminOverview['kyc_pending'] . '</a></div>';
} else {
    foreach ($kpis as $k) {
        echo CuiKpi::render($k['value'], $k['label'], $k['trend'] ?? '');
    }
    echo '</div>';
}

echo '<div class="filterbar">';
echo '<select class="input" aria-label="状态"><option>全部状态</option><option>待发货</option><option>待结算</option><option>争议</option></select>';
echo '<select class="input" aria-label="卖家"><option>全部卖家</option><option>华强北-01</option><option>苏州-02</option></select>';
echo CuiButton::render(['label' => '筛选', 'icon' => 'filter']);
echo '</div>';

$rows = [];
if (is_array($adminOverview) && ($adminOverview['orders'] ?? []) !== []) {
    foreach ($adminOverview['orders'] as $o) {
        $rows[] = ['<a href="' . Cui::url('/orders/' . rawurlencode((string) ($o['order_no'] ?? ''))) . '"><b>' . CuiHtml::e((string) ($o['order_no'] ?? '')) . '</b></a>', '—', Cui::money((float) ($o['total'] ?? 0)), CuiBadge::render((string) ($o['status'] ?? ''), 'warn'), '—', CuiHtml::e((string) ($o['created_at'] ?? '')), '<span class="link">处理</span>'];
    }
} else {
    $rows = array_map(static fn (array $o): array => [
        '<a href="' . Cui::url('/orders/' . $o['no']) . '"><b>' . CuiHtml::e($o['no']) . '</b></a>',
        CuiHtml::e($o['buyer']), CuiHtml::e($o['amount']), CuiBadge::render($o['status'], $o['kind']),
        CuiHtml::e($o['seller']), CuiHtml::e($o['time']), '<span class="link">处理</span>',
    ], $orders);
}

echo CuiCard::render(CuiCard::header('最近订单', '按时间倒序') . CuiTable::render(['订单号', '买家', '金额', '状态', '卖家', '时间', '操作'], $rows, ['class' => 'orders-table']));
echo CuiCard::render('<div class="notice">' . Cui::icon('alert') . ' 8 个异常订单需要介入；2 个结算差异待复核。</div>');
