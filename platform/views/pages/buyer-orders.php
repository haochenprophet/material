<?php
declare(strict_types=1);
/**
 * M05 订单（/buyer/orders，需 quote.create）。
 * 订单列表 + 状态筛选 + 详情（金额/合同来源/5 步进度/事件） + 新建/确认/支付/发货/完成/取消动作；四态齐备。
 * 数据来自 TradeOrderLifecycleService；前端由 app.js 渐进增强（Tab 键盘、n 新建、c 确认、p 支付、异步动作），
 * 无脚本时全部退化为表单提交。
 */
/** @var array<string,mixed> $model */
$model = $model ?? BuyerOrderPageData::build(BuyerOrderPageData::demoDashboard());
$layout = $model['layout'];
$detail = $model['detail'];
$notice = Cui::flash('order_notice');
$errorFlash = Cui::flash('order_error');
$platformOrders = [];
if (Database::configured()) {
    try {
        $pdo = Database::pdo();
        $uid = (int) (Auth::id() ?? 0);
        $buyerOrg = null;
        $stmt = $pdo->prepare("SELECT org_id FROM org_member WHERE user_id=? AND status='active' LIMIT 1");
        $stmt->execute([$uid]);
        $org = $stmt->fetchColumn();
        if ($org !== false) { $buyerOrg = (int) $org; }
        $platformOrders = (new PdoSalesOrderRepository($pdo))->listForBuyer($uid, $buyerOrg, 20);
    } catch (Throwable) { $platformOrders = []; }
}

echo CuiBreadcrumb::render([
    ['label' => '首页', 'href' => '/'],
    ['label' => '买家中心', 'href' => '/account'],
    ['label' => '订单'],
]);
echo CuiPageHeader::render([
    'title' => '订单',
    'subtitle' => '下单 → 确认 → 支付 → 发货 → 完成；订单金额、合同来源与每次流转全程留痕。',
    'actions' => [
        CuiButton::render(['label' => '新建订单', 'variant' => 'primary', 'icon' => 'plus', 'href' => '#order-create']),
        CuiButton::render(['label' => '我要卖', 'icon' => 'upload', 'href' => '/seller']),
        CuiButton::render(['label' => '合同', 'icon' => 'list', 'href' => '/buyer/contracts']),
        CuiButton::render(['label' => '支付', 'icon' => 'list', 'href' => '/buyer/payments']),
    ],
]);
echo CuiSectionSearch::render('orders', '', '搜索订单号 / 备注');

if ($notice !== null && $notice !== '') {
    echo '<div class="alert" data-order-notice role="status">' . CuiHtml::e($notice) . '</div>';
}
if ($errorFlash !== null && $errorFlash !== '') {
    echo '<div class="alert alert-warn" data-order-form-error role="alert">' . CuiHtml::e($errorFlash) . '</div>';
}
if ($platformOrders !== []) {
    $platformRows = [];
    foreach ($platformOrders as $po) {
        $platformRows[] = [
            '<a href="' . Cui::url('/orders/' . rawurlencode((string) $po['order_no'])) . '"><code>' . CuiHtml::e((string) $po['order_no']) . '</code></a>',
            CuiHtml::e((string) ($po['status'] ?? '')),
            '¥' . number_format((float) ($po['total'] ?? 0), 2),
            '¥' . number_format((float) ($po['paid_amount'] ?? 0), 2),
            CuiHtml::e((string) ($po['created_at'] ?? '')),
        ];
    }
    echo '<section class="service-panel"><div class="section-head"><h2>平台订单</h2><span>sales_order 真实数据</span></div>' . CuiTable::render(['订单号', '状态', '订单额', '已付', '创建时间'], $platformRows) . '</section>';
}

echo '<div class="kpis" data-order-kpis>';
foreach ($model['kpis'] as $kpi) {
    echo '<div class="kpi" data-kpi="' . CuiHtml::e((string) $kpi['key']) . '"><b>' . CuiHtml::e((string) $kpi['value']) . '</b>'
        . '<span>' . CuiHtml::e((string) $kpi['label']) . '</span><em>' . CuiHtml::e((string) $kpi['hint']) . '</em></div>';
}
echo '</div>';

echo '<section class="service-panel bo-panel" id="' . CuiHtml::e($model['aria']['section']) . '" data-orders'
    . ' data-order-state="' . CuiHtml::e($model['state']) . '"'
    . ' data-order-rows-endpoint="' . CuiHtml::e((string) $model['endpoints']['rows']) . '"'
    . ' data-order-summary-endpoint="' . CuiHtml::e((string) $model['endpoints']['summary']) . '"'
    . ' aria-labelledby="order-heading">';
echo '<div class="section-head"><h2 id="order-heading">订单列表</h2><span>数据源：<code>' . CuiHtml::e($model['source']) . '</code>'
    . ' · 更新于 <time data-order-updated datetime="' . CuiHtml::e($model['generated_at']) . '">' . CuiHtml::e($model['generated_at']) . '</time></span></div>';

echo '<div class="bo-tabs" role="tablist" id="' . CuiHtml::e($model['aria']['tablist']) . '" aria-label="按状态筛选订单" data-order-tabs>';
foreach ($model['tabs'] as $index => $tab) {
    echo '<a class="bo-tab' . ($tab['active'] ? ' is-active' : '') . '" role="tab" id="order-tab-' . CuiHtml::e((string) $tab['status']) . '"'
        . ' data-order-status-tab data-status="' . CuiHtml::e((string) $tab['status']) . '"'
        . ' aria-selected="' . ($tab['active'] ? 'true' : 'false') . '"'
        . ' tabindex="' . ($tab['active'] || ($index === 0 && $model['filters']['status'] === '') ? '0' : '-1') . '"'
        . ' href="' . CuiHtml::e((string) $tab['href']) . '">' . CuiHtml::e((string) $tab['label'])
        . '<span class="bo-tab-count">' . (int) $tab['count'] . '</span></a>';
}
echo '</div>';

echo '<div class="bo-toolbar">';
echo '<form class="filter-bar" data-order-filter role="search" method="get" action="' . Cui::url('/buyer/orders') . '">';
echo '<label class="sr-only" for="order-q">搜索订单编号、标题或供应商</label>';
echo '<input class="input" id="order-q" type="search" name="q" value="' . CuiHtml::e($model['filters']['q']) . '" placeholder="搜索订单编号 / 标题 / 供应商" autocomplete="off">';
if ($model['filters']['status'] !== '') {
    echo '<input type="hidden" name="status" value="' . CuiHtml::e((string) $model['filters']['status']) . '">';
}
echo CuiButton::render(['label' => '搜索', 'type' => 'submit']);
echo '</form>';
echo '<div class="bo-toolbar-actions">'
    . '<button class="btn btn-sm" type="button" data-order-refresh>刷新</button>'
    . '<a class="link" href="#order-create" data-order-create-jump>新建订单</a>'
    . '</div>';
echo '<p class="sr-only" id="' . CuiHtml::e($model['aria']['live']) . '" data-order-live aria-live="polite" aria-atomic="true"></p>';
echo '</div>';

echo '<section id="' . CuiHtml::e($model['aria']['list']) . '" class="bo-results" data-order-results aria-busy="' . CuiHtml::e($model['aria']['busy']) . '"'
    . ' style="min-height:' . (int) $layout['reserved_height_px'] . 'px">';
echo '<div class="bo-skeleton" data-order-skeleton aria-hidden="true"' . ($model['loading'] ? '' : ' hidden') . '>';
for ($i = 0; $i < 3; $i++) {
    echo '<div class="bo-skeleton-row"></div>';
}
echo '</div>';

if ($model['error'] !== null) {
    echo '<div class="alert alert-warn" data-order-error role="alert">' . CuiHtml::e((string) $model['error'])
        . ' <a class="link" href="' . Cui::url('/buyer/orders') . '">重试</a></div>';
}
if ($model['state'] === BuyerOrderPageData::STATE_EMPTY) {
    echo CuiEmpty::render('暂无订单', (string) $model['notice_text'], CuiButton::render(['label' => '新建订单', 'href' => '#order-create']));
}

echo '<table class="table bo-table" data-order-table' . ($model['rows'] === [] ? ' hidden' : '') . '>';
echo '<caption class="sr-only">订单列表（按创建时间倒序，游标分页）</caption>';
echo '<thead><tr><th scope="col">订单编号</th><th scope="col">标题</th><th scope="col">供应商</th><th scope="col">金额</th>'
    . '<th scope="col">状态</th><th scope="col">合同</th><th scope="col">创建时间</th><th scope="col">操作</th></tr></thead>';
echo '<tbody data-order-body>';
foreach ($model['rows'] as $row) {
    echo '<tr data-order-row tabindex="-1">';
    echo '<td data-label="订单编号"><code>' . CuiHtml::e((string) $row['order_no']) . '</code></td>';
    echo '<td data-label="标题"><a class="link" href="' . CuiHtml::e((string) $row['detail_url']) . '">' . CuiHtml::e((string) $row['title']) . '</a></td>';
    echo '<td data-label="供应商">' . CuiHtml::e((string) $row['seller_name']) . '</td>';
    echo '<td data-label="金额">' . CuiHtml::e((string) $row['amount_display']) . '</td>';
    echo '<td data-label="状态"><span class="badge" data-status="' . CuiHtml::e((string) $row['status']) . '">' . CuiHtml::e((string) $row['status_label']) . '</span></td>';
    echo '<td data-label="合同">' . CuiHtml::e((string) ($row['contract_no'] !== '' ? $row['contract_no'] : '—')) . '</td>';
    echo '<td data-label="创建时间">' . CuiHtml::e((string) $row['created_at']) . '</td>';
    echo '<td data-label="操作"><a class="link" href="' . CuiHtml::e((string) $row['detail_url']) . '">查看</a></td>';
    echo '</tr>';
}
echo '</tbody></table>';
echo '<div class="bo-more">';
if ($model['has_more']) {
    echo '<button class="btn btn-sm" type="button" data-order-more data-next-url="' . CuiHtml::e((string) $model['next_url']) . '">加载更多</button>'
        . '<a class="link" data-order-more-fallback href="' . CuiHtml::e((string) $model['next_url']) . '" hidden>加载更多（无脚本）</a>';
} else {
    echo '<p class="hint" data-order-done>已加载全部 ' . (int) $model['count'] . ' 笔订单。</p>';
}
echo '</div>';
echo '</section>';

if ($detail !== null) {
    echo '<section class="service-panel bo-detail" id="' . CuiHtml::e($model['aria']['detail']) . '" data-order-detail aria-labelledby="order-detail-heading">';
    echo '<div class="section-head"><h2 id="order-detail-heading">' . CuiHtml::e((string) $detail['title']) . '</h2>'
        . '<span><code>' . CuiHtml::e((string) $detail['order_no']) . '</code> · ' . CuiHtml::e((string) $detail['status_label'])
        . ' · ' . CuiHtml::e((string) $detail['amount_display']) . '</span></div>';
    echo '<ol class="bo-stepper" data-order-progress aria-label="订单进度">';
    foreach ($model['progress_labels'] as $i => $label) {
        $step = $i + 1;
        echo '<li class="' . ($step <= (int) $detail['progress_step'] ? 'is-done' : '') . '" data-order-step="' . $step . '">'
            . '<span class="bo-step-index">' . $step . '</span><span>' . CuiHtml::e((string) $label) . '</span></li>';
    }
    echo '</ol>';
    echo '<dl class="bo-detail-grid">';
    echo '<div><dt>供应商</dt><dd>' . CuiHtml::e((string) $detail['seller_name']) . '</dd></div>';
    echo '<div><dt>合同来源</dt><dd>' . CuiHtml::e((string) ($detail['contract_no'] !== '' ? $detail['contract_no'] : '—')) . '</dd></div>';
    echo '<div><dt>数量</dt><dd>' . CuiHtml::e(rtrim(rtrim(number_format((float) $detail['qty'], 4, '.', ''), '0'), '.')) . ' ' . CuiHtml::e((string) $detail['unit']) . '</dd></div>';
    echo '<div><dt>创建时间</dt><dd>' . CuiHtml::e((string) $detail['created_at']) . '</dd></div>';
    echo '<div><dt>支付时间</dt><dd>' . CuiHtml::e((string) ($detail['paid_at'] !== '' ? $detail['paid_at'] : '—')) . '</dd></div>';
    echo '<div><dt>完成时间</dt><dd>' . CuiHtml::e((string) ($detail['completed_at'] !== '' ? $detail['completed_at'] : '—')) . '</dd></div>';
    echo '</dl>';
    if ($detail['available_actions'] !== []) {
        echo '<div class="bo-actions" data-order-actions>';
        foreach ($detail['available_actions'] as $action => $label) {
            $variant = in_array($action, ['confirm', 'pay'], true) ? 'primary' : 'default';
            echo '<form method="post" action="' . Cui::url('/buyer/orders/action') . '" data-order-form="' . CuiHtml::e((string) $action) . '">' . Cui::csrfField()
                . '<input type="hidden" name="order_no" value="' . CuiHtml::e((string) $detail['order_no']) . '">'
                . '<input type="hidden" name="action" value="' . CuiHtml::e((string) $action) . '">'
                . CuiButton::render(['label' => (string) $label, 'type' => 'submit', 'variant' => $variant]) . '</form>';
        }
        echo '</div>';
    }
    echo '<h3>事件时间线</h3>';
    echo '<ol class="bo-timeline" data-order-events>';
    if ($detail['events'] === []) {
        echo '<li class="hint">暂无事件</li>';
    }
    foreach ($detail['events'] as $event) {
        echo '<li data-order-event="' . CuiHtml::e((string) $event['event_type']) . '">'
            . '<time datetime="' . CuiHtml::e((string) $event['occurred_at']) . '">' . CuiHtml::e((string) $event['occurred_at']) . '</time>'
            . '<span>' . CuiHtml::e((string) $event['message']) . '</span>'
            . '<em>' . CuiHtml::e((string) ($event['actor'] !== '' ? $event['actor'] : 'system')) . '</em></li>';
    }
    echo '</ol>';
    echo '<a class="link" href="' . Cui::url('/buyer/orders') . '">返回订单列表</a>';
    echo '</section>';
}

echo '<section class="service-panel bo-create" id="order-create" aria-labelledby="order-create-heading">';
echo '<h2 id="order-create-heading">新建订单</h2>';
echo '<form class="bo-form" method="post" action="' . Cui::url('/buyer/orders/create') . '" data-order-create-form>';
echo Cui::csrfField();
$fields = [
    'title' => ['订单标题', 'text', true],
    'seller_name' => ['供应商名称', 'text', true],
    'contract_no' => ['合同编号（可选）', 'text', false],
    'qty' => ['数量', 'number', false],
    'unit_price' => ['单价（元）', 'number', false],
    'amount' => ['订单金额（元，可选）', 'number', false],
];
foreach ($fields as $name => [$label, $type, $required]) {
    echo '<div class="field"><label for="bo-' . $name . '">' . CuiHtml::e($label) . '</label>'
        . '<input class="input" id="bo-' . $name . '" name="' . $name . '" type="' . $type . '"'
        . ($type === 'number' ? ' min="0" step="0.01"' : '')
        . ' value="' . CuiHtml::e((string) ($model['create'][$name] ?? '')) . '"'
        . ($required ? ' required' : '') . '></div>';
}
echo '<div class="field"><label for="bo-note">备注</label><textarea class="input" id="bo-note" name="note" rows="2"></textarea></div>';
echo '<div class="bo-form-actions">' . CuiButton::render(['label' => '创建订单', 'type' => 'submit', 'variant' => 'primary']) . '</div>';
echo '</form>';
echo '</section>';
