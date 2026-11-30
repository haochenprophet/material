<?php
declare(strict_types=1);
/**
 * M05 支付（/buyer/payments，需 quote.create）。
 * 支付单列表 + 状态筛选 + 详情（渠道/金额/退款/事件） + 新建/预授权/扣款/退款/取消/失败动作；四态齐备。
 * 数据来自 PaymentIntentService；前端由 app.js 渐进增强（Tab 键盘、n 新建、p 扣款、r 退款、异步动作），
 * 无脚本时全部退化为表单提交；外部渠道通知为 dry-run。
 */
/** @var array<string,mixed> $model */
$model = $model ?? PaymentPageData::build(PaymentPageData::demoDashboard());
$layout = $model['layout'];
$detail = $model['detail'];
$notice = Cui::flash('payment_notice');
$errorFlash = Cui::flash('payment_error');
$platformPayments = [];
if (Database::configured()) {
    try {
        $pdo = Database::pdo();
        $uid = (int) (Auth::id() ?? 0);
        $buyerOrg = null;
        $stmt = $pdo->prepare("SELECT org_id FROM org_member WHERE user_id=? AND status='active' LIMIT 1");
        $stmt->execute([$uid]);
        $org = $stmt->fetchColumn();
        if ($org !== false) { $buyerOrg = (int) $org; }
        $platformPayments = (new PdoSalesOrderRepository($pdo))->listPaymentsForBuyer($uid, $buyerOrg, 20);
    } catch (Throwable) { $platformPayments = []; }
}

echo CuiBreadcrumb::render([
    ['label' => '首页', 'href' => '/'],
    ['label' => '买家中心', 'href' => '/account'],
    ['label' => '支付'],
]);
echo CuiPageHeader::render([
    'title' => '支付',
    'subtitle' => '支付意图 → 预授权 → 扣款 → 退款/取消；渠道通知为 dry-run，资金动作全部留痕。',
    'actions' => [
        CuiButton::render(['label' => '新建支付', 'variant' => 'primary', 'icon' => 'plus', 'href' => '#payment-create']),
        CuiButton::render(['label' => '订单', 'icon' => 'list', 'href' => '/buyer/orders']),
    ],
]);
echo CuiSectionSearch::render('payments', '', '搜索支付单号 / 订单号 / 渠道');

if ($notice !== null && $notice !== '') {
    echo '<div class="alert" data-payment-notice role="status">' . CuiHtml::e($notice) . '</div>';
}
if ($errorFlash !== null && $errorFlash !== '') {
    echo '<div class="alert alert-warn" data-payment-form-error role="alert">' . CuiHtml::e($errorFlash) . '</div>';
}
echo '<p class="hint" data-payment-dry-run>' . CuiHtml::e((string) $model['dry_run_notice']) . '</p>';
if ($platformPayments !== []) {
    $ppRows = [];
    foreach ($platformPayments as $pp) {
        $ppRows[] = ['<code>' . CuiHtml::e((string) $pp['payment_no']) . '</code>', '<a href="' . Cui::url('/orders/' . rawurlencode((string) $pp['order_no'])) . '"><code>' . CuiHtml::e((string) $pp['order_no']) . '</code></a>', CuiHtml::e((string) ($pp['channel'] ?? '')), '¥' . number_format((float) ($pp['amount'] ?? 0), 2), CuiBadge::render((string) ($pp['status'] ?? ''), (string) ($pp['status'] ?? '') === 'succeeded' ? 'ok' : 'warn')];
    }
    echo '<section class="service-panel"><div class="section-head"><h3>平台支付单</h3><span>payment 表 · 与订单联动</span></div>' . CuiTable::render(['支付单号', '订单', '渠道', '金额', '状态'], $ppRows) . '</section>';
}

$demandGateway = []; $demandBills = [];
if (Database::configured() && Auth::check()) {
    try {
        $pdo = Database::pdo();
        $uid = (int) Auth::id();
        $stmt = $pdo->prepare('SELECT g.*,b.rfq_no FROM sc_payment_gateway_order g JOIN sc_demand_billing b ON b.bill_no=g.bill_no WHERE b.buyer_id=? ORDER BY g.id DESC LIMIT 10');
        $stmt->execute([$uid]);
        $demandGateway = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $stmt = $pdo->prepare("SELECT bill_no,rfq_no,amount,paid_amount,status,due_date FROM sc_demand_billing WHERE buyer_id=? AND status IN ('draft','issued') ORDER BY id DESC LIMIT 10");
        $stmt->execute([$uid]);
        $demandBills = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable) { $demandGateway = []; $demandBills = []; }
}
if ($demandBills !== []) {
    echo '<section class="service-panel"><div class="section-head"><h3>需求待支付账单</h3><span>账单 → 收银台 → 应收</span></div>';
    $rows = [];
    foreach ($demandBills as $bill) { $rows[] = [CuiHtml::e((string) $bill['bill_no']), CuiHtml::e((string) ($bill['rfq_no'] ?? '')), Cui::money((float) ($bill['amount'] ?? 0)), Cui::money((float) ($bill['paid_amount'] ?? 0)), CuiBadge::render((string) ($bill['status'] ?? ''), 'warn'), CuiHtml::e((string) ($bill['due_date'] ?? ''))]; }
    echo '<div class="table-wrap">' . CuiTable::render(['账单', '需求', '金额', '已支付', '状态', '到期日'], $rows) . '</div>';
    echo '<p><a class="btn btn-primary btn-sm" href="' . Cui::url('/demands/finance') . '">去需求财务支付 →</a></p></section>';
}
if ($demandGateway !== []) {
    echo '<section class="service-panel"><div class="section-head"><h3>需求支付网关</h3><span>支付宝 / 微信 / 银联（模拟）</span></div>';
    $rows = [];
    foreach ($demandGateway as $order) { $rows[] = [CuiHtml::e((string) ($order['provider'] ?? '')), CuiHtml::e((string) ($order['bill_no'] ?? '')), Cui::money((float) ($order['amount'] ?? 0)), CuiBadge::render((string) ($order['status'] ?? ''), (string) ($order['status'] ?? '') === 'paid' ? 'ok' : 'warn'), CuiHtml::e((string) ($order['out_trade_no'] ?? ''))]; }
    echo '<div class="table-wrap">' . CuiTable::render(['渠道', '账单', '金额', '状态', '商户订单'], $rows) . '</div></section>';
}

echo '<div class="kpis" data-payment-kpis>';
foreach ($model['kpis'] as $kpi) {
    echo '<div class="kpi" data-kpi="' . CuiHtml::e((string) $kpi['key']) . '"><b>' . CuiHtml::e((string) $kpi['value']) . '</b>'
        . '<span>' . CuiHtml::e((string) $kpi['label']) . '</span><em>' . CuiHtml::e((string) $kpi['hint']) . '</em></div>';
}
echo '</div>';

echo '<section class="service-panel pay-panel" id="' . CuiHtml::e($model['aria']['section']) . '" data-payments'
    . ' data-payment-state="' . CuiHtml::e($model['state']) . '"'
    . ' data-payment-rows-endpoint="' . CuiHtml::e((string) $model['endpoints']['rows']) . '"'
    . ' data-payment-summary-endpoint="' . CuiHtml::e((string) $model['endpoints']['summary']) . '"'
    . ' aria-labelledby="payment-heading">';
echo '<div class="section-head"><h2 id="payment-heading">支付单</h2><span>数据源：<code>' . CuiHtml::e($model['source']) . '</code>'
    . ' · 更新于 <time data-payment-updated datetime="' . CuiHtml::e($model['generated_at']) . '">' . CuiHtml::e($model['generated_at']) . '</time></span></div>';

echo '<div class="pay-tabs" role="tablist" id="' . CuiHtml::e($model['aria']['tablist']) . '" aria-label="按状态筛选支付单" data-payment-tabs>';
foreach ($model['tabs'] as $index => $tab) {
    echo '<a class="pay-tab' . ($tab['active'] ? ' is-active' : '') . '" role="tab" id="payment-tab-' . CuiHtml::e((string) $tab['status']) . '"'
        . ' data-payment-status-tab data-status="' . CuiHtml::e((string) $tab['status']) . '"'
        . ' aria-selected="' . ($tab['active'] ? 'true' : 'false') . '"'
        . ' tabindex="' . ($tab['active'] || ($index === 0 && $model['filters']['status'] === '') ? '0' : '-1') . '"'
        . ' href="' . CuiHtml::e((string) $tab['href']) . '">' . CuiHtml::e((string) $tab['label'])
        . '<span class="pay-tab-count">' . (int) $tab['count'] . '</span></a>';
}
echo '</div>';

echo '<div class="pay-toolbar">';
echo '<form class="filter-bar" data-payment-filter role="search" method="get" action="' . Cui::url('/buyer/payments') . '">';
echo '<label class="sr-only" for="pay-channel">按渠道筛选</label>';
echo '<select class="input" id="pay-channel" name="channel"><option value="">全部渠道</option>';
foreach ($model['channels'] as $code => $label) {
    echo '<option value="' . CuiHtml::e((string) $code) . '"' . ($model['filters']['channel'] === (string) $code ? ' selected' : '') . '>' . CuiHtml::e((string) $label) . '</option>';
}
echo '</select>';
if ($model['filters']['status'] !== '') {
    echo '<input type="hidden" name="status" value="' . CuiHtml::e((string) $model['filters']['status']) . '">';
}
echo '<label class="sr-only" for="pay-order-no">按订单号筛选</label>';
echo '<input class="input" id="pay-order-no" type="search" name="order_no" value="' . CuiHtml::e((string) ($model['filters']['order_no'] ?? '')) . '" placeholder="订单号 SO-..." autocomplete="off">';
echo CuiButton::render(['label' => '筛选', 'type' => 'submit']);
echo '</form>';
echo '<div class="pay-toolbar-actions">'
    . '<button class="btn btn-sm" type="button" data-payment-refresh>刷新</button>'
    . '<a class="link" href="#payment-create" data-payment-create-jump>新建支付</a>'
    . '</div>';
echo '<p class="sr-only" id="' . CuiHtml::e($model['aria']['live']) . '" data-payment-live aria-live="polite" aria-atomic="true"></p>';
echo '</div>';

echo '<section id="' . CuiHtml::e($model['aria']['list']) . '" class="pay-results" data-payment-results aria-busy="' . CuiHtml::e($model['aria']['busy']) . '"'
    . ' style="min-height:' . (int) $layout['reserved_height_px'] . 'px">';
echo '<div class="pay-skeleton" data-payment-skeleton aria-hidden="true"' . ($model['loading'] ? '' : ' hidden') . '>';
for ($i = 0; $i < 3; $i++) {
    echo '<div class="pay-skeleton-row"></div>';
}
echo '</div>';

if ($model['error'] !== null) {
    echo '<div class="alert alert-warn" data-payment-error role="alert">' . CuiHtml::e((string) $model['error'])
        . ' <a class="link" href="' . Cui::url('/buyer/payments') . '">重试</a></div>';
}
if ($model['state'] === PaymentPageData::STATE_EMPTY) {
    echo CuiEmpty::render('暂无支付单', (string) $model['notice_text'], CuiButton::render(['label' => '新建支付', 'href' => '#payment-create']));
}

echo '<table class="table pay-table" data-payment-table' . ($model['rows'] === [] ? ' hidden' : '') . '>';
echo '<caption class="sr-only">支付单列表（按创建时间倒序，游标分页）</caption>';
echo '<thead><tr><th scope="col">支付单号</th><th scope="col">订单</th><th scope="col">渠道</th><th scope="col">金额</th>'
    . '<th scope="col">已退款</th><th scope="col">状态</th><th scope="col">渠道流水</th><th scope="col">创建时间</th><th scope="col">操作</th></tr></thead>';
echo '<tbody data-payment-body>';
foreach ($model['rows'] as $row) {
    echo '<tr data-payment-row tabindex="-1">';
    echo '<td data-label="支付单号"><code>' . CuiHtml::e((string) $row['payment_no']) . '</code></td>';
    echo '<td data-label="订单">' . CuiHtml::e((string) ($row['order_no'] !== '' ? $row['order_no'] : '—')) . '</td>';
    echo '<td data-label="渠道">' . CuiHtml::e((string) $row['channel_label']) . '</td>';
    echo '<td data-label="金额">' . CuiHtml::e((string) $row['amount_display']) . '</td>';
    echo '<td data-label="已退款">' . CuiHtml::e((string) $row['refunded_display']) . '</td>';
    echo '<td data-label="状态"><span class="badge" data-status="' . CuiHtml::e((string) $row['status']) . '">' . CuiHtml::e((string) $row['status_label']) . '</span></td>';
    echo '<td data-label="渠道流水">' . CuiHtml::e((string) ($row['external_ref'] !== '' ? $row['external_ref'] : '—')) . '</td>';
    echo '<td data-label="创建时间">' . CuiHtml::e((string) $row['created_at']) . '</td>';
    echo '<td data-label="操作"><a class="link" href="' . CuiHtml::e((string) $row['detail_url']) . '">查看</a></td>';
    echo '</tr>';
}
echo '</tbody></table>';
echo '<div class="pay-more">';
if ($model['has_more']) {
    echo '<button class="btn btn-sm" type="button" data-payment-more data-next-url="' . CuiHtml::e((string) $model['next_url']) . '">加载更多</button>'
        . '<a class="link" data-payment-more-fallback href="' . CuiHtml::e((string) $model['next_url']) . '" hidden>加载更多（无脚本）</a>';
} else {
    echo '<p class="hint" data-payment-done>已加载全部 ' . (int) $model['count'] . ' 笔支付单。</p>';
}
echo '</div>';
echo '</section>';

if ($detail !== null) {
    echo '<section class="service-panel pay-detail" id="' . CuiHtml::e($model['aria']['detail']) . '" data-payment-detail aria-labelledby="payment-detail-heading">';
    echo '<div class="section-head"><h2 id="payment-detail-heading">支付详情 · ' . CuiHtml::e((string) $detail['payment_no']) . '</h2>'
        . '<span><code>' . CuiHtml::e((string) $detail['order_no']) . '</code> · ' . CuiHtml::e((string) $detail['status_label'])
        . ' · ' . CuiHtml::e((string) $detail['amount_display']) . '</span></div>';
    echo '<dl class="pay-detail-grid">';
    echo '<div><dt>渠道</dt><dd>' . CuiHtml::e((string) $detail['channel_label']) . '</dd></div>';
    echo '<div><dt>已退款</dt><dd>' . CuiHtml::e((string) $detail['refunded_display']) . '</dd></div>';
    echo '<div><dt>渠道流水</dt><dd>' . CuiHtml::e((string) ($detail['external_ref'] !== '' ? $detail['external_ref'] : '—')) . '</dd></div>';
    echo '<div><dt>创建时间</dt><dd>' . CuiHtml::e((string) $detail['created_at']) . '</dd></div>';
    echo '<div><dt>扣款时间</dt><dd>' . CuiHtml::e((string) ($detail['captured_at'] !== '' ? $detail['captured_at'] : '—')) . '</dd></div>';
    echo '<div><dt>退款时间</dt><dd>' . CuiHtml::e((string) ($detail['refunded_at'] !== '' ? $detail['refunded_at'] : '—')) . '</dd></div>';
    echo '</dl>';
    if ($detail['failure_reason'] !== '') {
        echo '<div class="alert alert-warn" data-payment-failure role="alert">失败原因：' . CuiHtml::e((string) $detail['failure_reason']) . '</div>';
    }
    if ($detail['available_actions'] !== []) {
        echo '<div class="pay-actions" data-payment-actions>';
        foreach ($detail['available_actions'] as $action => $label) {
            $variant = in_array($action, ['capture', 'refund'], true) ? 'primary' : 'default';
            echo '<form method="post" action="' . Cui::url('/buyer/payments/action') . '" data-payment-form="' . CuiHtml::e((string) $action) . '">' . Cui::csrfField()
                . '<input type="hidden" name="payment_no" value="' . CuiHtml::e((string) $detail['payment_no']) . '">'
                . '<input type="hidden" name="action" value="' . CuiHtml::e((string) $action) . '">';
            if ($action === 'refund') {
                echo '<label class="sr-only" for="pay-refund">退款金额</label>'
                    . '<input class="input" id="pay-refund" name="refund_amount" type="number" min="0.01" step="0.01" placeholder="退款金额" value="' . CuiHtml::e((string) $detail['amount_display'] !== '' ? '' : '') . '">';
            }
            echo CuiButton::render(['label' => (string) $label, 'type' => 'submit', 'variant' => $variant]) . '</form>';
        }
        echo '</div>';
    }
    echo '<h3>事件时间线</h3>';
    echo '<ol class="pay-timeline" data-payment-events>';
    if ($detail['events'] === []) {
        echo '<li class="hint">暂无事件</li>';
    }
    foreach ($detail['events'] as $event) {
        echo '<li data-payment-event="' . CuiHtml::e((string) $event['event_type']) . '">'
            . '<time datetime="' . CuiHtml::e((string) $event['occurred_at']) . '">' . CuiHtml::e((string) $event['occurred_at']) . '</time>'
            . '<span>' . CuiHtml::e((string) $event['message']) . '</span>'
            . '<em>' . CuiHtml::e((string) ($event['actor'] !== '' ? $event['actor'] : 'system')) . '</em></li>';
    }
    echo '</ol>';
    echo '<a class="link" href="' . Cui::url('/buyer/payments') . '">返回支付列表</a>';
    echo '</section>';
}

echo '<section class="service-panel pay-create" id="payment-create" aria-labelledby="payment-create-heading">';
echo '<h2 id="payment-create-heading">新建支付</h2>';
echo '<form class="pay-form" method="post" action="' . Cui::url('/buyer/payments/create') . '" data-payment-create-form>';
echo Cui::csrfField();
echo '<div class="field"><label for="pay-order">订单编号</label><input class="input" id="pay-order" name="order_no" type="text" placeholder="SO-20261126-0001" value="' . CuiHtml::e((string) $model['create']['order_no']) . '"></div>';
echo '<div class="field"><label for="pay-amount">支付金额（元）</label><input class="input" id="pay-amount" name="amount" type="number" min="0.01" step="0.01" required value="' . CuiHtml::e((string) $model['create']['amount']) . '"></div>';
echo '<div class="field"><label for="pay-method">渠道</label><select class="input" id="pay-method" name="channel">';
foreach ($model['channels'] as $code => $label) {
    echo '<option value="' . CuiHtml::e((string) $code) . '">' . CuiHtml::e((string) $label) . '</option>';
}
echo '</select></div>';
echo '<div class="field"><label for="pay-note">备注</label><textarea class="input" id="pay-note" name="note" rows="2"></textarea></div>';
echo '<div class="pay-form-actions">' . CuiButton::render(['label' => '创建支付', 'type' => 'submit', 'variant' => 'primary']) . '</div>';
echo '</form>';
echo '</section>';
