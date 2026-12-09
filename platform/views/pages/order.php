<?php
declare(strict_types=1);
/** @var string $id */
$live = (new OrderStore())->get((string) ($id ?? ''));
$trace = null;
if (Database::configured() && ($id ?? '') !== '') {
    try { $trace = (new FinanceTracePageData(Database::pdo()))->orderTrace((string) $id); } catch (Throwable) { $trace = null; }
}
$o = null;
if ($trace !== null) {
    $row = (array) $trace['order'];
    $presentLines = [];
    foreach ((array) $trace['lines'] as $line) {
        $presentLines[] = [
            'mpn' => (string) ($line['part_number'] ?? $line['material_name'] ?? '物料'),
            'qty' => (float) ($line['qty'] ?? 0),
            'unit' => (float) ($line['unit_price'] ?? 0),
        ];
    }
    $o = (new OrderPresenter())->present([
        'id' => (string) ($trace['order_no'] ?? $id),
        'status' => (string) ($row['status'] ?? 'pending_payment'),
        'created_at' => (string) ($row['created_at'] ?? 'now'),
        'pricing' => ['total' => (float) ($row['total'] ?? 0)],
        'lines' => $presentLines,
    ]);
    $o['no'] = (string) $trace['order_no'];
}
$o = $o ?? ($live !== null ? (new OrderPresenter())->present($live) : DemoData::order((string) ($id ?? '')));
if ($o === null) {
    echo CuiEmpty::render('订单不存在', '请从订单列表进入。', CuiButton::render(['label' => '返回订单', 'href' => '/admin/orders']));
    return;
}
$shipmentEvents = [];
if (Database::configured() && ($id ?? '') !== '') {
    try { $shipmentEvents = (new ShipmentTrackingService(Database::pdo()))->events((string) ($o['no'] ?? $id)); } catch (Throwable) { $shipmentEvents = []; }
}

echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '订单', 'href' => '/orders/SO-20261124-0081'], ['label' => $o['no']]]);
echo CuiPageHeader::render([
    'title' => '订单 ' . $o['no'],
    'subtitle' => $o['buyer'] . ' · ' . $o['seller'] . ' · ' . $o['time'],
    'meta' => CuiBadge::render($o['status'], $o['kind']),
    'actions' => [CuiButton::render(['label' => '交易闭环', 'icon' => 'scan', 'href' => '/trade/closed-loop?order_no=' . rawurlencode((string) $o['no'])]), CuiButton::render(['label' => '问题反馈', 'icon' => 'alert', 'href' => '/issues?source_channel=order&source_ref_type=order&source_ref_id=' . rawurlencode((string) $o['no']) . '&title=' . rawurlencode('订单 ' . $o['no'] . ' 问题')]), CuiButton::render(['label' => '申请售后', 'href' => '/buyer/after-sales?order_no=' . rawurlencode((string) $o['no'])])],
]);
if ($trace === null && Database::configured()) {
    echo '<div class="alert alert-warn" role="status">未找到真实订单 ' . CuiHtml::e((string) ($id ?? '')) . '；以下为演示订单，不代表真实交易。</div>';
}
$orderNotice = Cui::flash('order_notice');
$orderError = Cui::flash('order_error');
if ($orderNotice !== null) { echo '<div class="alert alert-ok" role="status">' . CuiHtml::e($orderNotice) . '</div>'; }
if ($orderError !== null) { echo '<div class="alert alert-error" role="alert">' . CuiHtml::e($orderError) . '</div>'; }

$steps = ['已下单', '已支付', '已发货', '已收货'];
$statusText = (string) $o['status'];
$currentStep = str_contains($statusText, '收货') ? 4 : (str_contains($statusText, '发货') ? 3 : (str_contains($statusText, '结算') || str_contains($statusText, '收货') ? 4 : (str_contains($statusText, '支付') ? 2 : 1)));
echo '<div class="order-flow" aria-label="订单进度">';
foreach ($steps as $i => $label) {
    $state = $i + 1 < $currentStep ? 'done' : ($i + 1 === $currentStep ? 'current' : '');
    echo '<div class="order-step ' . $state . '"><span>' . ($i + 1 < $currentStep ? '✓' : ($i + 1)) . '</span><b>' . CuiHtml::e($label) . '</b></div>';
}
echo '</div>';

$tradeLoop = TradeClosedLoopService::stages($statusText, $shipmentEvents, $trace !== null, false);
$tradeNext = TradeClosedLoopService::nextAction($statusText);
echo '<style>
.trade-loop-panel{margin:14px 0;padding:14px 16px;border:1px solid #dbeafe;border-radius:14px;background:linear-gradient(110deg,#f8fbff,#f0fdfa)}
.trade-loop-head{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:10px}
.trade-loop-head h2{margin:0;font-size:16px;color:#1e3a8a}
.trade-loop-head p{margin:3px 0 0;color:#64748b;font-size:11px;line-height:1.6}
.trade-loop-next{display:inline-flex;align-items:center;gap:6px;padding:5px 9px;border-radius:999px;background:#1e3a8a;color:#fff!important;font-size:10.5px;font-weight:700;text-decoration:none;white-space:nowrap}
.trade-loop-grid{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:7px}
.trade-loop-step{display:flex;flex-direction:column;gap:4px;padding:9px 10px;border:1px solid #e2e8f0;border-radius:10px;background:#fff;text-decoration:none;color:#334155;min-width:0;transition:border-color .15s,box-shadow .15s}
.trade-loop-step:hover{border-color:#93c5fd;box-shadow:0 4px 12px rgba(15,23,42,.06);text-decoration:none}
.trade-loop-step-head{display:flex;align-items:center;justify-content:space-between;gap:5px}
.trade-loop-step b{font-size:11.5px;color:#1e293b;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.trade-loop-step i{width:7px;height:7px;border-radius:50%;background:#cbd5e1;flex:0 0 auto}
.trade-loop-step small{font-size:9.5px;color:#94a3b8;line-height:1.45;min-height:27px}
.trade-loop-step.done{border-color:#a7f3d0;background:#f0fdf4}
.trade-loop-step.done i{background:#059669}
.trade-loop-step.current{border-color:#93c5fd;background:#eff6ff;box-shadow:0 0 0 1px #bfdbfe inset}
.trade-loop-step.current i{background:#2563eb}
.trade-loop-step.closed{opacity:.68}
@media(max-width:1000px){.trade-loop-grid{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(max-width:600px){.trade-loop-panel{padding:12px}.trade-loop-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.trade-loop-step small{min-height:0}}
</style>';
$loopLinks = [
    'deal' => '/orders/' . rawurlencode((string) $o['no']),
    'material_trace' => '/trace?order_no=' . rawurlencode((string) $o['no']),
    'logistics' => '#shipment',
    'quality' => '/quality/analytics?order_no=' . rawurlencode((string) $o['no']),
    'close' => '/orders/' . rawurlencode((string) $o['no']),
    'aftersales' => '/buyer/after-sales?order_no=' . rawurlencode((string) $o['no']),
];
echo '<section class="trade-loop-panel" aria-labelledby="trade-loop-title"><div class="trade-loop-head"><div><h2 id="trade-loop-title">交易闭环</h2><p>交易达成 → 物料追溯 → 物流追踪 → 品质检验 → 交易关闭 → 售后服务；点击阶段进入对应工作区。</p></div><a class="trade-loop-next" href="#order-actions">下一动作：' . CuiHtml::e($tradeNext['label']) . ' →</a></div><div class="trade-loop-grid">';
foreach ($tradeLoop as $stage) {
    $href = $loopLinks[$stage['key']] ?? '/orders/' . rawurlencode((string) $o['no']);
    $href = str_starts_with((string) $href, '#') ? (string) $href : Cui::url((string) $href);
    echo '<a class="trade-loop-step ' . CuiHtml::e((string) $stage['state']) . '" href="' . CuiHtml::e($href) . '"><span class="trade-loop-step-head"><b>' . CuiHtml::e((string) $stage['label']) . '</b><i aria-hidden="true"></i></span><small>' . CuiHtml::e((string) $stage['desc']) . '</small></a>';
}
echo '</div></section>';

echo '<div class="order-grid">';
echo CuiCard::render(CuiCard::header('订单商品', '共 2 行') . CuiTable::render(['物料', '数量', '单价', '小计'], array_map(static fn ($l) => [CuiHtml::e($l[0]), CuiHtml::e($l[1]), CuiHtml::e($l[2]), CuiHtml::e($l[3])], $o['lines'])));
echo CuiCard::render(CuiCard::header('履约时间线', '') . '<ol class="timeline">' . implode('', array_map(static function (array $t): string {
    return '<li class="' . $t[2] . '"><b>' . CuiHtml::e($t[0]) . '</b><span>' . CuiHtml::e($t[1]) . '</span></li>';
}, $o['timeline'])) . '</ol>');
echo '</div>';

$orderActions = CuiButton::render(['label' => '查看发票', 'icon' => 'file', 'href' => '/finance/invoices?order_no=' . rawurlencode((string) $o['no'])]);
if ($trace !== null) {
    $orderStatus = (string) ($trace['order']['status'] ?? '');
    $hasCreatedPayment = false;
    foreach ((array) $trace['payments'] as $p) {
        if (in_array((string) ($p['status'] ?? ''), ['created', 'processing'], true)) { $hasCreatedPayment = true; break; }
    }
    if ($hasCreatedPayment && in_array($orderStatus, ['pending_payment'], true)) {
        $orderActions .= '<form method="post" action="' . Cui::url('/orders/' . rawurlencode((string) $o['no']) . '/pay') . '" style="display:inline">' . Cui::csrfField() . '<button class="btn btn-primary" type="submit">沙箱支付</button></form>';
    }
    if (in_array($orderStatus, ['paid', 'shipped', 'received'], true)) {
        $orderActions .= '<form method="post" action="' . Cui::url('/orders/' . rawurlencode((string) $o['no']) . '/settle') . '" style="display:inline">' . Cui::csrfField() . '<button class="btn btn-sm" type="submit">生成结算</button></form>';
    }
    if ($orderStatus === 'paid') {
        $orderActions .= '<form method="post" action="' . Cui::url('/orders/' . rawurlencode((string) $o['no']) . '/ship') . '" class="cat-filter" style="display:inline-flex;gap:4px">' . Cui::csrfField() . '<input class="input" name="carrier" placeholder="承运商" required style="width:90px"><input class="input" name="tracking_no" placeholder="运单号" required style="width:110px"><button class="btn btn-sm" type="submit">发货</button></form>';
    }
    if ($orderStatus === 'shipped') {
        $orderActions .= '<form method="post" action="' . Cui::url('/orders/' . rawurlencode((string) $o['no']) . '/receive') . '" style="display:inline">' . Cui::csrfField() . '<button class="btn btn-primary" type="submit">确认收货</button></form>';
        $orderActions .= '<form method="post" action="' . Cui::url('/orders/' . rawurlencode((string) $o['no']) . '/track') . '" class="cat-filter" style="display:inline-flex;gap:4px">' . Cui::csrfField() . '<input class="input" name="note" placeholder="轨迹备注" style="width:110px"><select class="input" name="status"><option value="in_transit">运输中</option><option value="out_for_delivery">派送中</option><option value="delivered">已签收</option><option value="exception">异常</option></select><button class="btn btn-sm" type="submit">追加轨迹</button></form>';
    }
    if ($orderStatus === 'pending_payment') {
        $orderActions .= '<form method="post" action="' . Cui::url('/orders/' . rawurlencode((string) $o['no']) . '/cancel') . '" style="display:inline" onsubmit="return confirm(\'确认取消该订单？\')">' . Cui::csrfField() . '<button class="btn btn-sm" type="submit">取消订单</button></form>';
    }
}
echo '<span id="order-actions"></span>';
echo CuiCard::render('<div class="pay-summary"><div class="total"><span>应付</span><b>' . CuiHtml::e($o['amount']) . '</b></div><div class="actions">' . $orderActions . ($trace === null ? CuiButton::render(['label' => '确认收货', 'variant' => 'primary', 'data' => ['action' => 'toast', 'toast' => '演示：确认收货']]) : '') . '</div></div>');

if ($shipmentEvents !== []) {
    $eventRows = [];
    foreach ($shipmentEvents as $ev) {
        $eventRows[] = [CuiHtml::e((string) ($ev['occurred_at'] ?? '')), CuiBadge::render((string) ($ev['status'] ?? ''), (string) ($ev['status'] ?? '') === 'delivered' ? 'ok' : 'warn'), CuiHtml::e((string) ($ev['source'] ?? '')), CuiHtml::e((string) ($ev['note'] ?? ''))];
    }
    echo '<section class="service-panel" id="shipment"><div class="section-head"><h3>物流轨迹</h3><span>append-only shipment_event</span></div>' . CuiTable::render(['时间', '状态', '来源', '备注'], $eventRows) . '</section>';
}

if ($trace !== null) {
    $orderRow = (array) $trace['order'];
    echo '<section class="service-panel"><div class="section-head"><h2>资金与业务链路</h2><span>真实订单 · ' . CuiHtml::e((string) $trace['order_no']) . '</span></div>';
    echo '<div class="kpis">'
        . '<div class="kpi"><b>¥' . number_format((float) $trace['totals']['paid'], 2) . '</b><span>成功支付</span><em>' . count((array) $trace['payments']) . ' 笔</em></div>'
        . '<div class="kpi"><b>¥' . number_format((float) $trace['totals']['refunded'], 2) . '</b><span>成功退款</span><em>' . count((array) $trace['refunds']) . ' 笔</em></div>'
        . '<div class="kpi"><b>¥' . number_format((float) $trace['totals']['settled'], 2) . '</b><span>结算净额</span><em>' . count((array) $trace['settlements']) . ' 行</em></div>'
        . '</div>';
    echo '<div class="dev-notes"><div><b>支付</b><p><a href="' . CuiHtml::e(Cui::url((string) $trace['links']['payment'])) . '">查看支付记录 →</a></p></div>'
        . '<div><b>结算</b><p><a href="' . CuiHtml::e(Cui::url((string) $trace['links']['settlement'])) . '">查看结算计划 →</a></p></div>'
        . '<div><b>合同</b><p><a href="' . CuiHtml::e(Cui::url((string) $trace['links']['contract'])) . '">查看合同 →</a></p></div>'
        . '<div><b>问题</b><p><a href="' . CuiHtml::e(Cui::url((string) $trace['links']['issue'])) . '">提交问题 →</a></p></div></div>';
    echo '</section>';
}
