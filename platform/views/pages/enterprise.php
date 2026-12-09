<?php
declare(strict_types=1);
$orders = DemoData::orders();
$enterpriseOverview = null;
if (Database::configured() && Auth::check()) {
    try { $enterpriseOverview = (new EnterpriseProcurementOverviewService(Database::pdo()))->overview((int) Auth::id()); } catch (Throwable) { $enterpriseOverview = null; }
}

echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '企业采购']]);
echo CuiPageHeader::render([
    'title' => '企业采购',
    'subtitle' => '批量询价、合同账期、交付计划与对账开票；把零散采购变成可管理的企业供应链。',
    'actions' => [
        CuiButton::render(['label' => '供应链跟单', 'icon' => 'box', 'href' => '/enterprise/followup', 'variant' => 'primary']),
        CuiButton::render(['label' => I18n::t('side.my_shop'), 'icon' => 'box', 'href' => '/seller/store']),
        CuiButton::render(['label' => '企业服务', 'icon' => 'chat', 'href' => '/support']),
        CuiButton::render(['label' => '联系供应商', 'icon' => 'chat', 'href' => '/messages?contact=supplier', 'variant' => 'primary']),
        CuiButton::render(['label' => '消息中心', 'icon' => 'chat', 'href' => '/messages']),
        CuiButton::render(['label' => '上传 BOM', 'icon' => 'upload', 'href' => '/bom', 'attrs' => ['class' => 'btn-bom']]),
        CuiButton::render(['label' => '联系服务', 'icon' => 'file', 'href' => '/service']),
    ],
]);

echo '<div class="kpis">';
if (is_array($enterpriseOverview)) {
    echo CuiKpi::render(Cui::money((float) $enterpriseOverview['year_amount']), $enterpriseOverview['year'] . ' 年采购需求额', $enterpriseOverview['demand_count'] . ' 条需求');
    echo CuiKpi::render((string) $enterpriseOverview['pending_demands'], '待完善/待审核', '需求信息待补齐');
    echo CuiKpi::render((string) $enterpriseOverview['pending_quotes'], '待处理报价', '供应商已响应');
    echo CuiKpi::render((string) $enterpriseOverview['pending_payments'], '待支付', $enterpriseOverview['active_orders'] . ' 个进行中订单');
    echo '</div>';
    echo '<div class="account-next"><div><b>下一步：' . CuiHtml::e((string) $enterpriseOverview['next']['label']) . '</b><span>企业采购需求、报价、合同与账期在同一处跟进。</span></div><a class="btn btn-primary" href="' . Cui::url((string) $enterpriseOverview['next']['href']) . '">立即处理 →</a></div>';
} else {
    echo CuiKpi::render('12', '进行中项目', '+3 本周');
    echo CuiKpi::render('4', '待审批合同', '需采购负责人');
    echo CuiKpi::render('86%', '准时交付率', '演示统计');
    echo CuiKpi::render('¥1.2M', '年度采购额', '演示数据');
    echo '</div>';
}

echo '<div class="account-grid">';
echo '<a class="account-card" href="/bom"><span>' . Cui::icon('upload') . '</span><b>批量询价</b><small>BOM / 型号 / 年用量</small><i>→</i></a>';
echo '<a class="account-card" href="/shops"><span>' . Cui::icon('box') . '</span><b>供应商目录</b><small>商家 / 库存 / 交期</small><i>→</i></a>';
echo '<a class="account-card" href="/service"><span>' . Cui::icon('file') . '</span><b>合同与账期</b><small>条款 / 审批 / 归档</small><i>→</i></a>';
echo '<a class="account-card" href="/account"><span>' . Cui::icon('card') . '</span><b>对账开票</b><small>订单 / 发票 / 差异</small><i>→</i></a>';
echo '</div>';

echo '<section class="service-panel"><div class="section-head"><h3>企业采购流程</h3><span>可审计、可追溯</span></div><div class="service-steps">';
$steps = [['01', '需求归集', 'BOM / 年度框架'], ['02', '询价比价', '多供应商报价'], ['03', '合同审批', '条款 / 账期 / 授信'], ['04', '履约对账', '交付 / 发票 / 差异']];
foreach ($steps as [$n, $t, $d]) { echo '<div class="service-step"><span>' . $n . '</span><b>' . CuiHtml::e($t) . '</b><small>' . CuiHtml::e($d) . '</small></div>'; }
echo '</div></section>';

$rows = [];
if (is_array($enterpriseOverview) && ($enterpriseOverview['recent'] ?? []) !== []) {
    foreach ($enterpriseOverview['recent'] as $d) {
        $rows[] = [
            '<a href="' . Cui::url('/demands?tab=mine&rfq_no=' . rawurlencode((string) ($d['rfq_no'] ?? ''))) . '"><b>' . CuiHtml::e((string) ($d['title'] ?? '')) . '</b></a>',
            CuiHtml::e((string) ($d['category_key'] ?? '未分类')),
            Cui::money((float) ($d['estimated_total'] ?? 0)),
            CuiBadge::render((string) ($d['status'] ?? ''), 'warn'),
            CuiHtml::e((string) ($d['created_at'] ?? '')),
        ];
    }
    echo CuiCard::render(CuiCard::header('最近企业采购需求', '真实数据') . CuiTable::render(['需求', '品类', '目标金额', '状态', '创建时间'], $rows));
} else {
    foreach (array_slice($orders, 0, 4) as $o) {
        $rows[] = ['<b>' . CuiHtml::e($o['no']) . '</b>', CuiHtml::e($o['amount']), CuiBadge::render($o['status'], $o['kind']), CuiHtml::e($o['time'])];
    }
    echo CuiCard::render(CuiCard::header('企业订单概览', '演示数据') . CuiTable::render(['订单号', '金额', '状态', '时间'], $rows));
}
echo '<div class="account-tip">' . Cui::icon('check') . ' 合同、账期、授信与发票以真实业务数据为准；演示数据仅用于空库展示。</div>';
