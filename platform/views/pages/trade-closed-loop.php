<?php
declare(strict_types=1);

/**
 * 交易闭环 · 全流程工作台。
 * 统一 sc_trade_order / sales_order，展示交易达成、物料追溯、物流追踪、品质检验、交易关闭、售后服务。
 */
$orderNo = strtoupper(trim((string) ($_GET['order_no'] ?? '')));
$service = null;
$overview = ['trade_orders' => 0, 'commerce_orders' => 0, 'pending' => 0, 'shipped' => 0, 'completed' => 0, 'cancelled' => 0, 'shipments' => 0, 'delivered' => 0, 'inspections' => 0, 'provenance' => 0, 'after_sales' => 0, 'source' => 'empty'];
$journey = null;
try {
    if (Database::configured()) {
        $service = new TradeJourneyService(Database::pdo());
        $overview = $service->overview();
        if ($orderNo !== '') { $journey = $service->find($orderNo); }
    }
} catch (Throwable $e) {
    AppLog::warning(__FILE__, $e);
}

echo '<style>
.trade-journey{display:flex;flex-direction:column;gap:12px}
.trade-journey-search{display:flex;align-items:flex-end;gap:8px;flex-wrap:wrap;padding:12px 14px;background:#fff;border:1px solid #e5e5ea;border-radius:12px}
.trade-journey-search label{display:flex;flex-direction:column;gap:4px;color:#64748b;font-size:10.5px;font-weight:700;flex:1;min-width:220px}
.trade-journey-search .input{width:100%;box-sizing:border-box}
.trade-journey-kpis{grid-template-columns:repeat(6,minmax(0,1fr))}
.trade-journey-kpis .kpi b{font-size:19px}
.trade-journey-order{padding:14px 16px;background:#fff;border:1px solid #e5e5ea;border-radius:14px}
.trade-journey-order-head{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:10px}
.trade-journey-order-head h2{margin:0;font-size:16px}
.trade-journey-order-head p{margin:3px 0 0;color:#94a3b8;font-size:11px}
.trade-journey-flow{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:8px}
.trade-stage{display:flex;flex-direction:column;gap:5px;padding:10px;border:1px solid #e2e8f0;border-radius:10px;background:#fff;text-decoration:none;color:#334155;min-width:0}
.trade-stage:hover{border-color:#93c5fd;box-shadow:0 4px 12px rgba(15,23,42,.06);text-decoration:none}
.trade-stage-top{display:flex;align-items:center;justify-content:space-between;gap:5px}
.trade-stage b{font-size:11.5px;color:#1e293b}
.trade-stage i{width:7px;height:7px;border-radius:50%;background:#cbd5e1}
.trade-stage small{font-size:9.5px;color:#94a3b8;line-height:1.45;min-height:27px}
.trade-stage.done{border-color:#a7f3d0;background:#f0fdf4}.trade-stage.done i{background:#059669}
.trade-stage.current{border-color:#93c5fd;background:#eff6ff;box-shadow:0 0 0 1px #bfdbfe inset}.trade-stage.current i{background:#2563eb}
.trade-stage.closed{opacity:.68}
.trade-journey-next{display:inline-flex;align-items:center;gap:7px;padding:7px 11px;border-radius:999px;background:#1e3a8a;color:#fff!important;font-size:11px;font-weight:700;text-decoration:none}
.trade-journey-note{padding:10px 12px;border-radius:10px;background:#f8fafc;border:1px dashed #cbd5e1;color:#64748b;font-size:11.5px}
@media(max-width:1100px){.trade-journey-kpis{grid-template-columns:repeat(3,minmax(0,1fr))}.trade-journey-flow{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(max-width:700px){.trade-journey-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}.trade-journey-flow{grid-template-columns:repeat(2,minmax(0,1fr))}.trade-journey-order{padding:12px}.trade-stage small{min-height:0}}
</style>';

echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '交易闭环']]);
echo CuiPageHeader::render([
    'title' => '交易闭环',
    'subtitle' => '交易达成 → 物料追溯 → 物流追踪 → 品质检验 → 交易关闭 → 售后服务',
    'actions' => [CuiButton::render(['label' => '买家订单', 'icon' => 'list', 'href' => '/buyer/orders']), CuiButton::render(['label' => '问题中心', 'icon' => 'alert', 'href' => '/issues'])],
]);
echo '<div class="trade-journey">';
echo '<form class="trade-journey-search" method="get" action="' . Cui::url('/trade/closed-loop') . '"><label>按订单号查交易闭环<input class="input" name="order_no" value="' . CuiHtml::e($orderNo) . '" placeholder="例如 SO-20261124-0081"></label>' . CuiButton::render(['label' => '查看闭环', 'variant' => 'primary', 'type' => 'submit']) . CuiButton::render(['label' => '查看全部', 'href' => '/trade/closed-loop']) . '</form>';
echo '<div class="kpis trade-journey-kpis">';
echo CuiKpi::render((string) (($overview['trade_orders'] ?? 0) + ($overview['commerce_orders'] ?? 0)), '交易订单', '统一订单入口');
echo CuiKpi::render((string) ($overview['pending'] ?? 0), '待推进', '确认 / 发货');
echo CuiKpi::render((string) ($overview['shipments'] ?? 0), '物流单', (string) ($overview['delivered'] ?? 0) . ' 已签收');
echo CuiKpi::render((string) ($overview['provenance'] ?? 0), '物料追溯', '来源记录');
echo CuiKpi::render((string) ($overview['inspections'] ?? 0), '品质检验', 'AQL / 抽检');
echo CuiKpi::render((string) ($overview['after_sales'] ?? 0), '开放售后', '客服 / 退换');
echo '</div>';

if ($orderNo !== '') {
    if ($journey === null) {
        echo '<div class="trade-journey-note">未找到订单 ' . CuiHtml::e($orderNo) . '。可尝试另一订单号，或从买家订单 / 卖家订单进入。</div>';
    } else {
        $order = (array) $journey['order'];
        $stages = (array) $journey['stages'];
        $next = (array) $journey['next'];
        $links = [
            'deal' => '/orders/' . rawurlencode((string) ($order['order_no'] ?? $orderNo)),
            'material_trace' => '/trace?order_no=' . rawurlencode((string) ($order['order_no'] ?? $orderNo)),
            'logistics' => '/orders/' . rawurlencode((string) ($order['order_no'] ?? $orderNo)) . '#shipment',
            'quality' => '/quality/analytics?order_no=' . rawurlencode((string) ($order['order_no'] ?? $orderNo)),
            'close' => '/orders/' . rawurlencode((string) ($order['order_no'] ?? $orderNo)),
            'aftersales' => '/buyer/after-sales?order_no=' . rawurlencode((string) ($order['order_no'] ?? $orderNo)),
        ];
        $nextLinks = [
            'pay' => '/buyer/payments',
            'ship' => '/seller/orders',
            'receive' => $links['deal'],
            'settle' => $links['deal'],
            'aftersales' => $links['aftersales'],
        ];
        $nextHref = (string) ($nextLinks[$next['key']] ?? '/buyer/orders');
        echo '<section class="trade-journey-order"><div class="trade-journey-order-head"><div><h2>' . CuiHtml::e((string) ($order['order_no'] ?? $orderNo)) . ' · ' . CuiHtml::e((string) ($order['title'] ?? '交易订单')) . '</h2><p>来源 ' . CuiHtml::e((string) $journey['source']) . ' · 金额 ' . CuiHtml::e((string) ($order['amount_display'] ?? '0.00')) . ' ' . CuiHtml::e((string) ($order['currency'] ?? 'CNY')) . ' · ' . CuiHtml::e((string) ($order['status'] ?? '')) . '</p></div><a class="trade-journey-next" href="' . Cui::url($nextHref) . '">下一动作：' . CuiHtml::e((string) ($next['label'] ?? '')) . ' →</a></div>';
        echo '<div class="trade-journey-flow">';
        foreach ($stages as $stage) {
            $href = (string) ($links[$stage['key']] ?? '/trade/closed-loop');
            echo '<a class="trade-stage ' . CuiHtml::e((string) ($stage['state'] ?? 'pending')) . '" href="' . CuiHtml::e(Cui::url($href)) . '"><span class="trade-stage-top"><b>' . CuiHtml::e((string) ($stage['label'] ?? '')) . '</b><i aria-hidden="true"></i></span><small>' . CuiHtml::e((string) ($stage['desc'] ?? '')) . '</small></a>';
        }
        echo '</div></section>';
    }
} else {
    echo '<div class="trade-journey-note">输入订单号查看单个交易的六阶段闭环；管理员可从订单、物流、质检、售后模块协作推进。</div>';
}
echo '</div>';
