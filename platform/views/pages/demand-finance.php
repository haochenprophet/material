<?php
declare(strict_types=1);
/** @var array<string,mixed> $model */
$model = $model ?? ['summary' => [], 'items' => [], 'viewer' => Auth::user()];
$e = static fn (mixed $value): string => CuiHtml::e((string) $value);
$summary = $model['summary'] ?? [];
$notice = Cui::flash('demand_notice');
echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '需求中心', 'href' => '/demands'], ['label' => '需求财务']]);
echo CuiPageHeader::render([
    'title' => '需求财务视图',
    'subtitle' => '需求预算、合同金额、订单金额、保证金与财务账单/结算系统联动。',
    'actions' => [
        CuiButton::render(['label' => '账单/结算', 'icon' => 'card', 'href' => '/finance/statements']),
        CuiButton::render(['label' => '返回需求', 'icon' => 'back', 'href' => '/demands']),
    ],
]);
echo CuiSectionSearch::render('deposits', '', '搜索 RFQ / 保证金备注');
if ($notice !== null && $notice !== '') { echo '<div class="alert alert-ok" role="status">' . $e($notice) . '</div>'; }
if (($model['error'] ?? '') !== '') { echo '<div class="alert alert-error" role="alert">' . $e($model['error']) . '</div>'; }
echo '<form id="finance-sync-form" method="post" action="' . Cui::url('/demands/finance/sync') . '" class="demand-inline-form">' . Cui::csrfField()
    . CuiButton::render(['label' => '同步需求财务', 'variant' => 'primary', 'type' => 'submit']) . '</form>';
echo '<div class="kpis demand-kpis">';
$kpis = [
    ['需求预算合计', $summary['demand_amount'] ?? 0], ['打包价合计', $summary['package_amount'] ?? 0],
    ['合同金额合计', $summary['contract_amount'] ?? 0], ['订单金额合计', $summary['order_amount'] ?? 0],
    ['保证金已确认', $summary['deposit_confirmed'] ?? 0],
];
foreach ($kpis as $kpi) {
    echo '<div class="kpi"><b>' . Cui::money((float) $kpi[1]) . '</b><span>' . $e($kpi[0]) . '</span><em>需求数 ' . (int) ($summary['count'] ?? 0) . '</em></div>';
}
echo '</div>';
if (($model['cashflow'] ?? []) !== []) {
    $cf = $model['cashflow'];
    echo '<div class="service-panel"><div class="section-head"><h2>现金流 / 账龄展望</h2><span>应收、应付、待放款、待开票</span></div>';
    echo '<div class="kpis demand-kpis">'
        . '<div class="kpi"><b>' . Cui::money((float) ($cf['overdue'] ?? 0)) . '</b><span>逾期应收</span><em>需催收</em></div>'
        . '<div class="kpi"><b>' . Cui::money((float) ($cf['due_7'] ?? 0)) . '</b><span>7 天内到期</span><em>近期回款</em></div>'
        . '<div class="kpi"><b>' . Cui::money((float) ($cf['pending_payout'] ?? 0)) . '</b><span>待放款</span><em>已复核结算</em></div>'
        . '<div class="kpi"><b>' . (int) ($cf['pending_invoice'] ?? 0) . '</b><span>待开票</span><em>资料齐备可自动</em></div>'
        . '<div class="kpi"><b>' . Cui::money((float) ($cf['forecast_30'] ?? 0)) . '</b><span>30 天净现金流</span><em>回款-放款-应付</em></div>'
        . '</div>';
    echo '<p class="hint">应收未收 ' . Cui::money((float) ($cf['ar_outstanding'] ?? 0)) . ' · 应付未付 ' . Cui::money((float) ($cf['ap_outstanding'] ?? 0)) . ' · 7 天净流入 ' . Cui::money((float) ($cf['forecast_7'] ?? 0)) . '</p>';
    echo '</div>';
}
if (($model['mock_payment'] ?? null) !== null) {
    $pay = $model['mock_payment'];
    $providers = $model['payment_providers'] ?? [];
    $paymentMode = (string) ($model['payment_mode'] ?? 'mock');
    echo '<div class="service-panel demand-pay-cashier"><div class="section-head"><h2>' . ($paymentMode === 'live' ? '收银台' : '模拟收银台') . '</h2><span>' . $e((string) ($providers[$pay['provider']] ?? $pay['provider'])) . ' · ' . $e($paymentMode) . '</span></div>';
    echo '<div class="kpis demand-kpis"><div class="kpi"><b>' . Cui::money((float) $pay['amount']) . '</b><span>支付金额</span></div><div class="kpi"><b>' . $e((string) $pay['status']) . '</b><span>状态</span></div><div class="kpi"><b>' . $e((string) $pay['out_trade_no']) . '</b><span>商户订单号</span></div></div>';
    if ($paymentMode === 'live') {
        echo '<p class="hint">真实支付模式：支付宝/微信/银联回调验签后更新账单；当前页面不提供模拟支付。</p>';
        $raw = json_decode((string) ($pay['raw_response'] ?? '{}'), true);
        $raw = is_array($raw) ? $raw : [];
        if ((string) $pay['status'] === 'created') {
            if (($raw['form_action'] ?? '') !== '' && ($raw['form_params'] ?? []) !== []) {
                echo '<form method="post" action="' . $e((string) $raw['form_action']) . '">';
                foreach ((array) $raw['form_params'] as $key => $value) { echo '<input type="hidden" name="' . $e((string) $key) . '" value="' . $e((string) $value) . '">'; }
                echo CuiButton::render(['label' => '前往渠道收银台', 'variant' => 'primary', 'type' => 'submit']) . '</form>';
            } elseif (($raw['qr_code'] ?? '') !== '') {
                echo '<p>请使用微信扫码支付：<code>' . $e((string) $raw['qr_code']) . '</code></p>';
            } else {
                echo '<p class="hint">渠道已创建，请通过渠道客户端完成支付；如长时间未更新，请联系财务。</p>';
            }
        }
    } else {
        echo '<p class="hint">模拟支付渠道：支付宝电脑网站支付 / 微信 Native / 银联全渠道网关。真实上线后替换为对应开放平台接口，回调验签逻辑不变。</p>';
        if ((string) $pay['status'] === 'created') {
            echo '<form method="post" action="' . Cui::url('/demands/pay/simulate') . '" class="demand-inline-form">' . Cui::csrfField()
                . '<input type="hidden" name="out_trade_no" value="' . $e($pay['out_trade_no']) . '"><input type="hidden" name="success" value="1">'
                . CuiButton::render(['label' => '模拟支付成功', 'variant' => 'primary', 'type' => 'submit']) . '</form>';
            echo '<form method="post" action="' . Cui::url('/demands/pay/simulate') . '" class="demand-inline-form">' . Cui::csrfField()
                . '<input type="hidden" name="out_trade_no" value="' . $e($pay['out_trade_no']) . '"><input type="hidden" name="success" value="0">'
                . CuiButton::render(['label' => '模拟支付失败', 'type' => 'submit']) . '</form>';
        }
    }
    if ((string) $pay['status'] === 'paid') {
        echo '<form method="post" action="' . Cui::url('/demands/pay/refund') . '" class="demand-inline-form">' . Cui::csrfField()
            . '<input type="hidden" name="out_trade_no" value="' . $e($pay['out_trade_no']) . '">'
            . '<input class="input" type="number" min="0.01" step="0.01" name="amount" placeholder="退款金额">'
            . '<input class="input" name="reason" placeholder="退款原因">'
            . CuiButton::render(['label' => $paymentMode === 'live' ? '退款' : '模拟退款', 'type' => 'submit']) . '</form>';
    }
    echo '<a class="link" href="/demands/finance">返回财务页</a></div>';
}
if (($model['gateway_orders'] ?? []) !== []) {
    echo '<div class="service-panel"><div class="section-head"><h2>支付网关交易</h2><span>支付宝 / 微信 / 银联（模拟）</span></div>';
    $rows = [];
    foreach ($model['gateway_orders'] as $order) { $rows[] = [$e($order['provider']), $e($order['out_trade_no']), $e($order['bill_no']), Cui::money((float) $order['amount']), CuiBadge::render((string) $order['status'], $order['status'] === 'paid' ? 'ok' : 'warn'), $e($order['trade_no'])]; }
    echo '<div class="table-wrap">' . CuiTable::render(['渠道', '商户订单', '账单', '金额', '状态', '渠道交易号'], $rows) . '</div></div>';
}
echo '<div class="service-panel"><div class="section-head"><h2>需求财务桥</h2><span>共 ' . (int) ($summary['count'] ?? 0) . ' 条</span></div>';
if (($model['items'] ?? []) === []) {
    echo CuiEmpty::render('暂无财务数据', '发布并审核需求后，系统会把预算、合同、订单、保证金同步到这里。');
} else {
    $rows = [];
    foreach ($model['items'] as $row) {
        $rows[] = [
            $e($row['rfq_no']), CuiBadge::render((string) $row['status'], 'warn'),
            Cui::money((float) $row['demand_amount']), Cui::money((float) $row['package_amount']),
            $e($row['contract_no'] ?: '—'), Cui::money((float) $row['contract_amount']),
            (int) $row['order_count'] . ' 单', Cui::money((float) $row['order_amount']),
            Cui::money((float) $row['deposit_confirmed']), $e($row['last_synced_at']),
        ];
    }
    echo '<div class="table-wrap">' . CuiTable::render(['需求编号', '状态', '需求预算', '打包价', '合同', '合同金额', '订单', '订单金额', '已确认保证金', '同步时间'], $rows) . '</div>';
}
echo '</div>';
$bills = $model['bills'] ?? [];
if ($bills !== []) {
    $canManage = in_array((string) ($model['viewer']['role'] ?? ''), ['admin', 'finance'], true);
    echo '<div class="service-panel"><div class="section-head"><h2>账单 / 发票</h2><span>订单 → 账单 → 发票 → 支付</span></div>';
    $billRows = [];
    foreach ($bills as $bill) {
        $billRows[] = [$e($bill['bill_no']), $e($bill['rfq_no']), $e($bill['order_no']), Cui::money((float) $bill['amount']), Cui::money((float) $bill['paid_amount']), CuiBadge::render((string) $bill['status'], $bill['status'] === 'paid' ? 'ok' : 'warn'), $e($bill['invoice_no'] ?: '—')];
    }
    echo '<div class="table-wrap">' . CuiTable::render(['账单', '需求', '订单', '金额', '已支付', '状态', '发票号'], $billRows) . '</div>';
    if ($canManage) {
        $providers = $model['payment_providers'] ?? [];
        foreach ($bills as $bill) {
            if (in_array((string) $bill['status'], ['draft', 'issued'], true)) {
                echo '<form method="post" action="' . Cui::url('/demands/pay/create') . '" class="demand-inline-form">' . Cui::csrfField()
                    . '<input type="hidden" name="bill_no" value="' . $e($bill['bill_no']) . '">'
                    . '<select class="input" name="provider">';
                echo '<option value="auto">智能路由（按费率/成功率）</option>';
                foreach ($providers as $code => $label) { echo '<option value="' . $e((string) $code) . '">' . $e((string) $label) . '</option>'; }
                echo '</select>' . CuiButton::render(['label' => '打开模拟收银台', 'type' => 'submit']) . '</form>';
            }
        }
        foreach ($bills as $bill) {
            echo '<form method="post" action="' . Cui::url('/demands/billing/issue') . '" class="demand-inline-form">' . Cui::csrfField()
                . '<input type="hidden" name="bill_no" value="' . $e($bill['bill_no']) . '">'
                . '<span>' . $e($bill['bill_no']) . '</span>'
                . CuiButton::render(['label' => '开票', 'type' => 'submit']) . '</form>';
            echo '<form method="post" action="' . Cui::url('/demands/billing/invoice') . '" class="demand-inline-form">' . Cui::csrfField()
                . '<input type="hidden" name="bill_no" value="' . $e($bill['bill_no']) . '">'
                . '<input class="input" name="invoice_no" placeholder="发票号">'
                . '<input class="input" name="invoice_title" placeholder="发票抬头">'
                . '<input class="input" name="invoice_tax_no" placeholder="税号">'
                . CuiButton::render(['label' => '登记发票', 'type' => 'submit']) . '</form>';
            echo '<form method="post" action="' . Cui::url('/demands/billing/sync') . '" class="demand-inline-form">' . Cui::csrfField()
                . '<input type="hidden" name="bill_no" value="' . $e($bill['bill_no']) . '">'
                . CuiButton::render(['label' => '同步支付', 'type' => 'submit']) . '</form>';
        }
    }
    echo '</div>';
}
if (($model['ar_ap'] ?? []) !== []) {
    $canManage = in_array((string) ($model['viewer']['role'] ?? ''), ['admin', 'finance'], true);
    echo '<div class="service-panel"><div class="section-head"><h2>应收账龄</h2><span>按到期日分桶</span></div>';
    $aging = $model['aging'] ?? [];
    echo '<div class="kpis demand-kpis">';
    foreach ([['未到期', $aging['current'] ?? 0], ['逾期 1–30 天', $aging['d1_30'] ?? 0], ['逾期 31–60 天', $aging['d31_60'] ?? 0], ['逾期 61–90 天', $aging['d61_90'] ?? 0], ['逾期 90+ 天', $aging['d90_plus'] ?? 0]] as $bucket) {
        echo '<div class="kpi"><b>' . Cui::money((float) $bucket[1]) . '</b><span>' . $e($bucket[0]) . '</span></div>';
    }
    echo '</div>';
    echo '</div>';
    echo '<div class="service-panel"><div class="section-head"><h2>应收 / 应付子账</h2><span>账单 → 收款/退款/红冲 → 应付付款</span></div>';
    $rows = [];
    foreach ($model['ar_ap'] as $ar) {
        $ap = $ar['payable'] ?? [];
        $rows[] = [$e($ar['bill_no']), $e($ar['rfq_no']), Cui::money((float) $ar['amount']), Cui::money((float) $ar['received_amount']), Cui::money((float) $ar['amount'] - (float) $ar['received_amount']), CuiBadge::render((string) $ar['status'], in_array((string) $ar['status'], ['settled'], true) ? 'ok' : 'warn'), Cui::money((float) ($ap['paid_amount'] ?? 0)), $e($ap['status'] ?? 'open'), $e($ar['due_date'] ?: '—')];
    }
    echo '<div class="table-wrap">' . CuiTable::render(['账单', '需求', '应收金额', '已收', '未收', '应收状态', '应付已付', '应付状态', '到期日'], $rows) . '</div>';
    if ($canManage) {
        foreach ($model['ar_ap'] as $ar) {
            $billNo = (string) $ar['bill_no'];
            if ((string) $ar['status'] !== 'settled') {
                echo '<form method="post" action="' . Cui::url('/demands/ar/receipt') . '" class="demand-inline-form">' . Cui::csrfField()
                    . '<input type="hidden" name="bill_no" value="' . $e($billNo) . '">'
                    . '<input class="input" type="number" min="0.01" step="0.01" name="amount" placeholder="收款金额">'
                    . '<input class="input" name="note" placeholder="收款备注">'
                    . CuiButton::render(['label' => '登记收款', 'type' => 'submit']) . '</form>';
                echo '<form method="post" action="' . Cui::url('/demands/ar/refund') . '" class="demand-inline-form">' . Cui::csrfField()
                    . '<input type="hidden" name="bill_no" value="' . $e($billNo) . '">'
                    . '<select class="input" name="type"><option value="refund">退款</option><option value="red">红冲</option></select>'
                    . '<input class="input" type="number" min="0.01" step="0.01" name="amount" placeholder="冲账金额">'
                    . '<input class="input" name="note" placeholder="冲账备注">'
                    . CuiButton::render(['label' => '登记冲账', 'type' => 'submit']) . '</form>';
            }
            $ap = $ar['payable'] ?? [];
            if (($ap['status'] ?? 'open') !== 'settled') {
                echo '<form method="post" action="' . Cui::url('/demands/ap/pay') . '" class="demand-inline-form">' . Cui::csrfField()
                    . '<input type="hidden" name="bill_no" value="' . $e($billNo) . '">'
                    . '<input class="input" type="number" min="0.01" step="0.01" name="amount" placeholder="付款金额">'
                    . '<input class="input" name="note" placeholder="付款备注">'
                    . CuiButton::render(['label' => '登记应付付款', 'type' => 'submit']) . '</form>';
            }
        }
    }
    echo '</div>';
}
if (($model['invoices'] ?? []) !== []) {
    $canManage = in_array((string) ($model['viewer']['role'] ?? ''), ['admin', 'finance'], true);
    echo '<div class="service-panel"><div class="section-head"><h2>发票生命周期</h2><span>蓝票 / 红冲 / 作废 / 部分退款</span></div>';
    $invoiceRows = [];
    foreach ($model['invoices'] as $invoice) {
        $invoiceRows[] = [$e($invoice['invoice_no']), $e($invoice['bill_no']), $e($invoice['invoice_type']), Cui::money((float) $invoice['amount']), CuiBadge::render((string) $invoice['status'], $invoice['status'] === 'issued' ? 'ok' : 'warn'), $e($invoice['original_invoice_no'] ?: '—')];
    }
    echo '<div class="table-wrap">' . CuiTable::render(['发票号', '账单', '类型', '金额', '状态', '原发票'], $invoiceRows) . '</div>';
    if ($canManage) {
        foreach ($model['invoices'] as $invoice) {
            if ((string) $invoice['status'] === 'issued' && (string) $invoice['invoice_type'] === 'blue') {
                echo '<form method="post" action="' . Cui::url('/demands/invoice/red') . '" class="demand-inline-form">' . Cui::csrfField()
                    . '<input type="hidden" name="invoice_no" value="' . $e($invoice['invoice_no']) . '">'
                    . '<input class="input" name="reason" placeholder="红冲原因">'
                    . CuiButton::render(['label' => '红冲', 'type' => 'submit']) . '</form>';
                echo '<form method="post" action="' . Cui::url('/demands/invoice/void') . '" class="demand-inline-form">' . Cui::csrfField()
                    . '<input type="hidden" name="invoice_no" value="' . $e($invoice['invoice_no']) . '">'
                    . '<input class="input" name="reason" placeholder="作废原因">'
                    . CuiButton::render(['label' => '作废', 'type' => 'submit']) . '</form>';
            }
        }
        foreach ($model['bills'] as $bill) {
            echo '<form method="post" action="' . Cui::url('/demands/billing/refund') . '" class="demand-inline-form">' . Cui::csrfField()
                . '<input type="hidden" name="bill_no" value="' . $e($bill['bill_no']) . '">'
                . '<span>' . $e($bill['bill_no']) . '</span>'
                . '<input class="input" type="number" min="0.01" step="0.01" name="amount" placeholder="部分退款金额">'
                . '<input class="input" name="reason" placeholder="退款原因">'
                . CuiButton::render(['label' => '登记部分退款', 'type' => 'submit']) . '</form>';
        }
    }
    echo '</div>';
}
if (($model['allocations'] ?? []) !== []) {
    echo '<div class="service-panel"><div class="section-head"><h2>支付核销</h2><span>支付单 → 账单分摊</span></div>';
    $rows = [];
    foreach ($model['allocations'] as $allocation) { $rows[] = [$e($allocation['payment_no']), $e($allocation['bill_no']), $e($allocation['order_no']), Cui::money((float) $allocation['amount']), $e($allocation['status'])]; }
    echo '<div class="table-wrap">' . CuiTable::render(['支付单', '账单', '订单', '核销金额', '状态'], $rows) . '</div></div>';
}
if (($model['trial_balance'] ?? []) !== []) {
    $trial = $model['trial_balance'];
    echo '<div class="service-panel"><div class="section-head"><h2>总账试算 / 结账</h2><span>借 ' . Cui::money((float) ($trial['debit'] ?? 0)) . ' / 贷 ' . Cui::money((float) ($trial['credit'] ?? 0)) . ' / ' . (!empty($trial['balanced']) ? '平衡' : '不平衡') . '</span></div>';
    $glRows = [];
    foreach (($trial['items'] ?? []) as $item) { $glRows[] = [$e($item['code']), $e($item['name']), $e($item['type']), Cui::money((float) $item['debit']), Cui::money((float) $item['credit']), Cui::money((float) $item['balance'])]; }
    echo '<div class="table-wrap">' . CuiTable::render(['科目', '名称', '类型', '借方', '贷方', '余额'], $glRows) . '</div>';
    $rec = $model['gl_reconcile'] ?? [];
    echo '<p class="hint">AR/AP 对账：应收差异 ' . Cui::money((float) ($rec['receivable_diff'] ?? 0)) . '，应付差异 ' . Cui::money((float) ($rec['payable_diff'] ?? 0)) . '，' . (!empty($rec['clean']) ? '已对平' : '存在差异') . '</p>';
    if (in_array((string) ($model['viewer']['role'] ?? ''), ['admin', 'finance'], true)) {
        echo '<form method="post" action="' . Cui::url('/demands/gl/close') . '" class="demand-inline-form">' . Cui::csrfField()
            . '<input class="input" type="month" name="period" value="' . date('Y-m') . '">'
            . CuiButton::render(['label' => '期间结账', 'type' => 'submit']) . '</form>';
        echo '<form method="post" action="' . Cui::url('/demands/gl/reopen') . '" class="demand-inline-form">' . Cui::csrfField()
            . '<input class="input" type="month" name="period" value="' . date('Y-m') . '">'
            . '<input class="input" name="reason" placeholder="反结账原因">'
            . CuiButton::render(['label' => '申请反结账', 'type' => 'submit']) . '</form>';
    }
    if (($model['reopen_requests'] ?? []) !== []) {
        echo '<div class="section-head"><h3>反结账审批</h3></div>';
        $reqRows = [];
        foreach ($model['reopen_requests'] as $req) { $reqRows[] = [$e($req['period']), $e($req['reason']), $e($req['status']), $e($req['created_at'])]; }
        echo '<div class="table-wrap">' . CuiTable::render(['期间', '原因', '状态', '申请时间'], $reqRows) . '</div>';
        if ((string) ($model['viewer']['role'] ?? '') === 'admin') {
            foreach ($model['reopen_requests'] as $req) {
                if ((string) $req['status'] !== 'pending') { continue; }
                echo '<form method="post" action="' . Cui::url('/demands/gl/reopen/decide') . '" class="demand-inline-form">' . Cui::csrfField()
                    . '<input type="hidden" name="request_id" value="' . (int) $req['id'] . '">'
                    . '<input type="hidden" name="decision" value="approve">'
                    . '<span>' . $e($req['period']) . '</span>'
                    . CuiButton::render(['label' => '通过反结账', 'type' => 'submit']) . '</form>';
            }
        }
    }
    echo '</div>';
}
if (($model['credit_control'] ?? []) !== []) {
    $credit = $model['credit_control'];
    $bad = $model['bad_debt'] ?? [];
    echo '<div class="service-panel"><div class="section-head"><h2>信用控制 / 坏账准备</h2><span>' . (!empty($credit['blocked']) ? '已触发信用冻结' : '信用正常') . '</span></div>';
    $creditRows = [
        ['授信额度', Cui::money((float) ($credit['credit_limit'] ?? 0))],
        ['应收占用', Cui::money((float) ($credit['outstanding'] ?? 0))],
        ['逾期金额', Cui::money((float) ($credit['overdue'] ?? 0))],
        ['可用额度', $credit['available'] === null ? '不限额' : Cui::money((float) $credit['available'])],
        ['坏账准备', Cui::money((float) ($bad['provision'] ?? 0))],
    ];
    echo '<div class="table-wrap">' . CuiTable::render(['指标', '金额'], $creditRows) . '</div>';
    if (in_array((string) ($model['viewer']['role'] ?? ''), ['admin', 'finance'], true)) {
        echo '<form method="post" action="' . Cui::url('/demands/bad-debt/post') . '" class="demand-inline-form">' . Cui::csrfField()
            . '<input type="hidden" name="buyer_id" value="' . (int) ($credit['buyer_id'] ?? 0) . '">'
            . '<input class="input" type="month" name="period" value="' . date('Y-m') . '">'
            . CuiButton::render(['label' => '计提坏账准备', 'type' => 'submit']) . '</form>';
    }
    if (($model['bad_debt_records'] ?? []) !== []) {
        $rows = [];
        foreach ($model['bad_debt_records'] as $record) { $rows[] = [$e($record['period']), (int) $record['buyer_id'], Cui::money((float) $record['amount']), $e($record['status']), $e($record['entry_no'])]; }
        echo '<div class="table-wrap">' . CuiTable::render(['期间', '买家', '计提金额', '状态', '凭证号'], $rows) . '</div>';
        if (in_array((string) ($model['viewer']['role'] ?? ''), ['admin', 'finance'], true)) {
            foreach ($model['bad_debt_records'] as $record) {
                if ((string) $record['status'] !== 'posted') { continue; }
                echo '<form method="post" action="' . Cui::url('/demands/bad-debt/reverse') . '" class="demand-inline-form">' . Cui::csrfField()
                    . '<input type="hidden" name="provision_id" value="' . (int) $record['id'] . '">'
                    . '<span>冲回 ' . $e($record['period']) . '</span>'
                    . CuiButton::render(['label' => '冲回坏账', 'type' => 'submit']) . '</form>';
            }
        }
    }
    echo '</div>';
}
if (($model['invoice_pending'] ?? []) !== []) {
    $canManage = in_array((string) ($model['viewer']['role'] ?? ''), ['admin', 'finance'], true);
    echo '<div class="service-panel"><div class="section-head"><h2>待开票账单</h2><span>抬头/税号齐备后自动开票</span></div>';
    $rows = [];
    foreach ($model['invoice_pending'] as $bill) { $rows[] = [CuiHtml::e((string) ($bill['bill_no'] ?? '')), CuiHtml::e((string) ($bill['rfq_no'] ?? '')), Cui::money((float) ($bill['amount'] ?? 0)), CuiHtml::e((string) ($bill['invoice_title'] ?? '') ?: '缺少抬头'), CuiHtml::e((string) ($bill['invoice_tax_no'] ?? '') ?: '缺少税号')]; }
    echo '<div class="table-wrap">' . CuiTable::render(['账单', '需求', '金额', '抬头', '税号'], $rows) . '</div>';
    if ($canManage) {
        echo '<form method="post" action="' . Cui::url('/demands/invoice/auto') . '" class="demand-inline-form">' . Cui::csrfField() . CuiButton::render(['label' => '自动开票（仅资料齐备）', 'type' => 'submit']) . '</form>';
        foreach (array_slice($model['invoice_pending'], 0, 5) as $bill) {
            echo '<form method="post" action="' . Cui::url('/demands/invoice/profile') . '" class="demand-inline-form">' . Cui::csrfField()
                . '<input type="hidden" name="bill_no" value="' . CuiHtml::e((string) $bill['bill_no']) . '">'
                . '<span>' . CuiHtml::e((string) $bill['bill_no']) . '</span>'
                . '<input class="input" name="invoice_title" value="' . CuiHtml::e((string) ($bill['invoice_title'] ?? '')) . '" placeholder="发票抬头">'
                . '<input class="input" name="invoice_tax_no" value="' . CuiHtml::e((string) ($bill['invoice_tax_no'] ?? '')) . '" placeholder="税号">'
                . CuiButton::render(['label' => '保存资料', 'type' => 'submit']) . '</form>';
        }
    }
    echo '</div>';
}
if (($model['collection_tasks'] ?? []) !== []) {
    $canManage = in_array((string) ($model['viewer']['role'] ?? ''), ['admin', 'finance'], true);
    echo '<div class="service-panel"><div class="section-head"><h2>逾期催收任务</h2><span>分级催收 · 承诺还款 · 关闭</span></div>';
    $rows = [];
    foreach ($model['collection_tasks'] as $task) { $rows[] = [CuiHtml::e((string) ($task['bill_no'] ?? '')), (int) ($task['overdue_days'] ?? 0), Cui::money((float) ($task['outstanding'] ?? 0)), 'L' . (int) ($task['level'] ?? 1), CuiBadge::render((string) ($task['status'] ?? ''), (string) ($task['status'] ?? '') === 'closed' ? 'ok' : 'warn'), (int) ($task['assignee_id'] ?? 0), CuiHtml::e((string) ($task['promise_date'] ?? '—'))]; }
    echo '<div class="table-wrap">' . CuiTable::render(['账单', '逾期天数', '未收金额', '等级', '状态', '处理人', '承诺还款'], $rows) . '</div>';
    if ($canManage) {
        echo '<form method="post" action="' . Cui::url('/demands/collection/run') . '" class="demand-inline-form">' . Cui::csrfField() . CuiButton::render(['label' => '扫描逾期并催收', 'type' => 'submit']) . '</form>';
        foreach (array_slice($model['collection_tasks'], 0, 5) as $task) {
            if ((string) ($task['status'] ?? '') === 'closed') { continue; }
            echo '<form method="post" action="' . Cui::url('/demands/collection/status') . '" class="demand-inline-form">' . Cui::csrfField()
                . '<input type="hidden" name="task_id" value="' . (int) $task['id'] . '">'
                . '<span>' . CuiHtml::e((string) $task['bill_no']) . '</span>'
                . '<select class="input" name="status"><option value="contacted">已联系</option><option value="promised">承诺还款</option><option value="closed">关闭</option></select>'
                . '<input class="input" type="date" name="promise_date">'
                . '<input class="input" name="note" placeholder="备注">'
                . CuiButton::render(['label' => '更新', 'type' => 'submit']) . '</form>';
        }
    }
    echo '</div>';
}
if (($model['bank_statements'] ?? []) !== []) {
    echo '<div class="service-panel"><div class="section-head"><h2>银行流水对账</h2><span>自动匹配 / 差异池</span></div>';
    $rows = [];
    foreach ($model['bank_statements'] as $statement) { $rows[] = [$e($statement['bank_ref']), $e($statement['direction']), Cui::money((float) $statement['amount']), CuiBadge::render((string) $statement['status'], $statement['status'] === 'matched' ? 'ok' : 'warn'), $e($statement['matched_payment_no'] ?: '—'), $e($statement['note'] ?: '—')]; }
    echo '<div class="table-wrap">' . CuiTable::render(['流水号', '方向', '金额', '状态', '匹配支付单', '说明'], $rows) . '</div>';
    if (in_array((string) ($model['viewer']['role'] ?? ''), ['admin', 'finance'], true)) {
        echo '<form method="post" action="' . Cui::url('/demands/automation/run') . '" class="demand-inline-form">' . Cui::csrfField() . CuiButton::render(['label' => '运行自动对账/信用扫描', 'type' => 'submit']) . '</form>';
    }
    if (($model['bank_exceptions'] ?? []) !== []) {
        $bankSummary = $model['bank_exception_summary'] ?? [];
        echo '<div class="section-head"><h3>差异池</h3><span>待处理 ' . (int) ($bankSummary['open'] ?? 0) . ' · 已分派 ' . (int) ($bankSummary['assigned'] ?? 0) . ' · 超时 ' . (int) ($bankSummary['stale'] ?? 0) . '</span></div>';
        $exceptionRows = [];
        foreach ($model['bank_exceptions'] as $exception) { $exceptionRows[] = [$e($exception['bank_ref']), $e($exception['status']), (int) ($exception['age_hours'] ?? 0) . 'h', $e($exception['sla'] ?? 'normal'), (int) ($exception['assigned_to'] ?? 0), $e($exception['note']), $e($exception['resolution'] ?? '')]; }
        echo '<div class="table-wrap">' . CuiTable::render(['流水号', '状态', '账龄', 'SLA', '处理人', '原因', '处理结果'], $exceptionRows) . '</div>';
        if (in_array((string) ($model['viewer']['role'] ?? ''), ['admin', 'finance'], true)) {
            echo '<form method="post" action="' . Cui::url('/demands/bank/assign-all') . '" class="demand-inline-form">' . Cui::csrfField() . CuiButton::render(['label' => '未分派差异全部转给我', 'type' => 'submit']) . '</form>';
            foreach ($model['bank_exceptions'] as $exception) {
                echo '<form method="post" action="' . Cui::url('/demands/bank/assign') . '" class="demand-inline-form">' . Cui::csrfField()
                    . '<input type="hidden" name="exception_id" value="' . (int) $exception['id'] . '">'
                    . '<span>' . $e($exception['bank_ref']) . '</span>'
                    . CuiButton::render(['label' => '分派给我', 'type' => 'submit']) . '</form>';
                echo '<form method="post" action="' . Cui::url('/demands/bank/resolve') . '" class="demand-inline-form">' . Cui::csrfField()
                    . '<input type="hidden" name="exception_id" value="' . (int) $exception['id'] . '">'
                    . '<input class="input" name="resolution" placeholder="处理说明">'
                    . CuiButton::render(['label' => '标记已处理', 'type' => 'submit']) . '</form>';
            }
        }
    }
    echo '</div>';
}
if (($model['automation_runs'] ?? []) !== []) {
    $monitor = $model['automation_monitor'] ?? [];
    echo '<div class="service-panel"><div class="section-head"><h2>自动化运行记录</h2><span>成功/失败、耗时、指标</span></div>';
    echo '<div class="kpis demand-kpis">'
        . '<div class="kpi"><b>' . (int) ($monitor['total'] ?? 0) . '</b><span>最近运行</span><em>最多 50 次</em></div>'
        . '<div class="kpi"><b>' . (int) ($monitor['success'] ?? 0) . '</b><span>成功</span><em>success</em></div>'
        . '<div class="kpi"><b>' . (int) ($monitor['failed'] ?? 0) . '</b><span>失败</span><em>' . (int) ($monitor['failure_streak'] ?? 0) . ' 连败</em></div>'
        . '<div class="kpi"><b>' . (int) ($monitor['avg_duration_ms'] ?? 0) . 'ms</b><span>平均耗时</span><em>' . (int) ($monitor['skipped'] ?? 0) . ' 次跳过</em></div>'
        . '</div>';
    $rows = [];
    foreach ($model['automation_runs'] as $run) {
        $retry = '';
        if ((string) $run['status'] === 'failed' && in_array((string) ($model['viewer']['role'] ?? ''), ['admin', 'finance'], true)) {
            $retry = '<form method="post" action="' . Cui::url('/demands/automation/retry') . '" style="display:inline">' . Cui::csrfField() . '<input type="hidden" name="run_no" value="' . $e((string) $run['run_no']) . '"><button class="btn btn-sm" type="submit">重试</button></form>';
        }
        $rows[] = [$e($run['run_no']), $e($run['trigger_type']), CuiBadge::render((string) $run['status'], $run['status'] === 'success' ? 'ok' : 'warn'), (int) $run['duration_ms'] . ' ms', $e((string) ($run['error_message'] ?? '')), $retry];
    }
    echo '<div class="table-wrap">' . CuiTable::render(['运行号', '触发', '状态', '耗时', '错误', '操作'], $rows) . '</div></div>';
}
if (($model['channel_recon'] ?? []) !== []) {
    $recon = $model['channel_recon'];
    echo '<div class="service-panel"><div class="section-head"><h2>渠道对账</h2><span>网关支付 ↔ 交易支付单</span></div>';
    echo '<div class="kpis"><div class="kpi"><b>' . (int) ($recon['gateway_paid'] ?? 0) . '</b><span>网关已支付</span><em>待核对</em></div><div class="kpi"><b>' . (int) ($recon['trade_captured'] ?? 0) . '</b><span>交易已扣款</span><em>trade payment</em></div><div class="kpi"><b>' . count((array) ($recon['findings'] ?? [])) . '</b><span>差异数</span><em>' . (!empty($recon['clean']) ? '已对平' : '需处理') . '</em></div></div>';
    if (($recon['findings'] ?? []) !== []) {
        $rows = [];
        foreach ($recon['findings'] as $finding) { $rows[] = [CuiHtml::e((string) ($finding['code'] ?? '')), CuiHtml::e((string) ($finding['provider'] ?? '')), CuiHtml::e((string) ($finding['out_trade_no'] ?? '')), Cui::money((float) ($finding['amount'] ?? 0)), CuiHtml::e((string) ($finding['message'] ?? ''))]; }
        echo '<div class="table-wrap">' . CuiTable::render(['差异码', '渠道', '商户订单', '金额', '说明'], $rows) . '</div>';
    } else { echo '<p class="hint">网关已支付订单都能匹配到交易支付单，金额一致。</p>'; }
    echo '</div>';
}
if (($model['settlements'] ?? []) !== []) {
    $canManage = in_array((string) ($model['viewer']['role'] ?? ''), ['admin', 'finance'], true);
    echo '<div class="service-panel"><div class="section-head"><h2>需求结算 / 放款</h2><span>已支付账单 → 结算 → 复核 → 放款</span></div>';
    $rows = [];
    foreach ($model['settlements'] as $st) { $rows[] = [CuiHtml::e((string) ($st['settlement_no'] ?? '')), CuiHtml::e((string) ($st['bill_no'] ?? '')), Cui::money((float) ($st['gross_amount'] ?? 0)), Cui::money((float) ($st['commission'] ?? 0)), Cui::money((float) ($st['net_amount'] ?? 0)), CuiBadge::render((string) ($st['status'] ?? ''), (string) ($st['status'] ?? '') === 'paid' ? 'ok' : 'warn')]; }
    echo '<div class="table-wrap">' . CuiTable::render(['结算单', '账单', '成交额', '平台佣金', '供应商净额', '状态'], $rows) . '</div>';
    if ($canManage) {
        foreach ($model['settlements'] as $st) {
            if ((string) $st['status'] === 'draft') {
                echo '<form method="post" action="' . Cui::url('/demands/settlement/approve') . '" class="demand-inline-form">' . Cui::csrfField() . '<input type="hidden" name="settlement_id" value="' . (int) $st['id'] . '"><span>' . CuiHtml::e((string) $st['settlement_no']) . '</span>' . CuiButton::render(['label' => '复核通过', 'type' => 'submit']) . '</form>';
            } elseif ((string) $st['status'] === 'approved') {
                echo '<form method="post" action="' . Cui::url('/demands/settlement/pay') . '" class="demand-inline-form">' . Cui::csrfField() . '<input type="hidden" name="settlement_id" value="' . (int) $st['id'] . '"><span>' . CuiHtml::e((string) $st['settlement_no']) . '</span>' . CuiButton::render(['label' => '确认放款', 'type' => 'submit']) . '</form>';
            }
        }
        $paidBills = array_values(array_filter($model['bills'], static fn (array $b): bool => (string) ($b['status'] ?? '') === 'paid'));
        if ($paidBills !== []) {
            echo '<form method="post" action="' . Cui::url('/demands/settlement/create') . '" class="demand-inline-form">' . Cui::csrfField() . '<select class="input" name="bill_no">';
            foreach ($paidBills as $bill) { echo '<option value="' . CuiHtml::e((string) $bill['bill_no']) . '">' . CuiHtml::e((string) $bill['bill_no']) . ' · ' . Cui::money((float) $bill['amount']) . '</option>'; }
            echo '</select>' . CuiButton::render(['label' => '生成结算', 'type' => 'submit']) . '</form>';
        }
    }
    echo '</div>';
}
if (($model['matches'] ?? []) !== []) {
    echo '<div class="service-panel"><div class="section-head"><h2>多单匹配</h2><span>需求预算 / 合同 / 订单 / 支付</span></div>';
    $rows = [];
    foreach ($model['matches'] as $match) {
        $rows[] = [$e($match['rfq_no']), $e($match['contract_no'] ?: '—'), Cui::money((float) $match['contract_amount']), (int) $match['order_count'] . ' 单 / ' . Cui::money((float) $match['order_amount']), Cui::money((float) $match['payment_amount']), CuiBadge::render((string) $match['status'], $match['status'] === 'matched' ? 'ok' : 'warn'), $e(implode('；', $match['findings']))];
    }
    echo '<div class="table-wrap">' . CuiTable::render(['需求', '合同', '合同金额', '订单', '已支付', '匹配状态', '差异说明'], $rows) . '</div></div>';
}
echo '<div class="service-panel"><div class="section-head"><h2>财务系统入口</h2><span>需求财务桥与既有账单/结算/对账页面共享金额口径</span></div>';
echo '<div class="demand-form-grid">';
echo '<a class="service-card" href="' . Cui::url('/finance/statements') . '"><b>财务报表</b><span>资产负债/利润/现金流</span></a>';
echo '<a class="service-card" href="' . Cui::url('/finance/settlements') . '"><b>结算分账</b><span>供应商结算与放款</span></a>';
echo '<a class="service-card" href="' . Cui::url('/finance/reconciliation') . '"><b>支付对账</b><span>支付/退款/渠道对账单</span></a>';
echo '<a class="service-card" href="' . Cui::url('/finance/invoices') . '"><b>发票管理</b><span>开票与红冲</span></a>';
echo '</div></div>';
