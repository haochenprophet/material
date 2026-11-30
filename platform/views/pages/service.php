<?php
declare(strict_types=1);
/** @var array<string,mixed> $o */

echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '服务与支持']]);
echo CuiPageHeader::render([
    'title' => '服务与支持',
    'subtitle' => '买家、卖家、企业、商家共用一套选型、报价、履约与售后基础设施。',
    'actions' => [
        CuiButton::render(['label' => '上传 BOM', 'icon' => 'upload', 'href' => '/bom', 'attrs' => ['class' => 'btn-bom']]),
    ],
]);
echo CuiSectionSearch::render('help', '', '搜索帮助主题 / 功能 / 流程');

echo '<section class="service-hero">';
echo '<div><span class="pill">SERVICE FIRST</span><h2>把复杂留给我们，把确定交给你</h2><p>需求提交 → 物料匹配 → 人工复核 → 履约交付 → 售后追溯；每个环节都有明确责任人与时效。</p></div>';
echo '<div class="service-hero-metrics"><div><b>30<span>min</span></b><small>BOM 首次响应</small></div><div><b>7<span>天</span></b><small>标准交期</small></div><div><b>24<span>h</span></b><small>售后受理</small></div></div>';
echo '</section>';

echo '<div class="service-grid">';
$services = [
    ['买家服务', '选型、比价、BOM 配单与订单跟踪', 'search', '/bom', '从型号到报价'],
    ['卖家服务', '提报、库存、图片、结算与对账', 'upload', '/seller', '从物料到回款'],
    ['企业采购', '批量询价、合同、交付与开票', 'box', '/enterprise', '从需求到履约'],
    ['商家服务', '入驻、KYC、商城与商家经营', 'user', '/merchant', '从认证到经营'],
];
foreach ($services as [$title, $desc, $icon, $href, $note]) {
    echo '<a class="service-card" href="' . Cui::url($href) . '">';
    echo '<span class="service-icon">' . Cui::icon($icon) . '</span>';
    echo '<h3>' . CuiHtml::e($title) . '</h3><p>' . CuiHtml::e($desc) . '</p>';
    echo '<span class="service-note">' . CuiHtml::e($note) . ' →</span></a>';
}
echo '</div>';

echo '<section class="service-panel service-matrix"><div class="section-head"><h3>服务矩阵</h3><span>按角色找到入口</span></div>';
echo CuiTable::render(['角色', '典型问题', '入口', '服务时效'], [
    ['买家', '型号替代、BOM 缺料、订单/售后', '<a class="link" href="/account">买家中心</a>', '30min 首次响应'],
    ['卖家', '提报审核、库存、图片、结算', '<a class="link" href="/seller">卖家工作台</a>', '1 个工作日'],
    ['企业', '批量询价、合同账期、对账开票', '<a class="link" href="/enterprise">企业采购</a>', '专属跟进'],
    ['商家', '入驻 KYC、商城经营、佣金', '<a class="link" href="/merchant">商家入驻</a>', '2 个工作日'],
    ['支付/开票', '支付失败、退款、发票与对账', '<a class="link" href="/demands/finance">需求财务</a>', '1 个工作日'],
    ['售后/质量', '来料异常、批次追溯、退换', '<a class="link" href="/buyer/after-sales">售后工单</a>', '24 小时受理'],
    ['技术接入', 'API、CSV、沙箱与错误码', '<a class="link" href="/developers">技术资源</a>', '5 分钟快速开始'],
]);
echo '</section>';

echo '<section class="service-panel"><div class="section-head"><h3>升级路径</h3><span>复杂问题不丢线</span></div><div class="service-steps">';
$esc = [['01', '一线服务', '需求登记 / 首次响应'], ['02', '品类工程师', '参数 / 替代 / 批次'], ['03', '商务与履约', '合同 / 交期 / 售后']];
foreach ($esc as [$n, $t, $d]) { echo '<div class="service-step"><span>' . $n . '</span><b>' . CuiHtml::e($t) . '</b><small>' . CuiHtml::e($d) . '</small></div>'; }
echo '</div></section>';

echo '<section class="service-panel"><div class="section-head"><h3>服务流程</h3><span>每一步都可追溯</span></div><div class="service-steps">';
$steps = [['01', '提交需求', 'BOM / 型号 / 数量'], ['02', '匹配报价', '库存 / 替代 / 交期'], ['03', '人工复核', '参数 / 批次 / 质检'], ['04', '履约交付', '发货 / 对账 / 售后']];
foreach ($steps as [$no, $title, $desc]) {
    echo '<div class="service-step"><span>' . $no . '</span><b>' . CuiHtml::e($title) . '</b><small>' . CuiHtml::e($desc) . '</small></div>';
}
echo '</div></section>';

echo '<section class="service-panel"><div class="section-head"><h3>常见问题</h3><span>演示版服务说明</span></div>';
$faq = [
    ['报价是真实价格吗？', '当前为演示报价，用于验证流程与界面；正式价格以合同/报价单为准。'],
    ['没有 BOM 可以询价吗？', '可以。输入型号、数量与目标交期，我们会按物料逐项确认。'],
    ['卖家如何入驻？', '先完成商家认证/KYC，再提交物料与资质；审核通过后进入商家商城。'],
    ['售后怎么处理？', '订单内发起售后，24 小时内受理；质量问题按批次与检测记录追溯。'],
];
foreach ($faq as [$q, $a]) {
    echo '<details class="service-faq"><summary>' . CuiHtml::e($q) . '</summary><p>' . CuiHtml::e($a) . '</p></details>';
}
echo '</section>';

echo '<div class="service-assurance"><span>✓ 可追溯</span><span>✓ 人工复核</span><span>✓ 批次质检</span><span>✓ 合同/对账</span><span class="muted">演示数据，不构成正式报价</span></div>';
