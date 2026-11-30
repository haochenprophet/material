<?php
declare(strict_types=1);
/** 发票税务只读总览：展示真实 invoice 表，不伪造开票数据。 */
$data = ['rows' => [], 'summary' => ['count' => 0, 'amount' => 0.0, 'tax' => 0.0, 'issued' => 0, 'pending' => 0]];
$error = null;
$orders = [];
if (Database::configured()) {
    try {
        $pdo = Database::pdo();
        $data = (new FinanceTracePageData($pdo))->invoices(100);
        $orders = $pdo->query("SELECT order_no,total,currency,status FROM sales_order WHERE status IN ('paid','completed') ORDER BY id DESC LIMIT 50")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) { $error = UserError::message($e, '数据读取失败'); }
}
$notice = Cui::flash('invoice_notice');
$invoiceError = Cui::flash('invoice_error');
$summary = $data['summary'];
echo CuiBreadcrumb::render([['label' => '财务中心', 'href' => '/finance'], ['label' => '发票税务']]);
echo CuiPageHeader::render([
    'title' => '发票税务总览',
    'subtitle' => '只读展示 invoice 表；红冲/作废/开票动作需 schema 与权限评审后开放。',
    'actions' => [
        CuiButton::render(['label' => '对账中心', 'href' => '/finance/reconciliation']),
        CuiButton::render(['label' => '财务报表', 'href' => '/finance/statements']),
    ],
]);
echo CuiSectionSearch::render('invoices', '', '搜索发票号 / 抬头 / 税号');
if ($error !== null) { echo '<div class="alert alert-error" role="alert">发票读取失败：' . CuiHtml::e($error) . '</div>'; }
if ($notice !== null) { echo '<div class="alert alert-ok" role="status">' . CuiHtml::e($notice) . '</div>'; }
if ($invoiceError !== null) { echo '<div class="alert alert-error" role="alert">' . CuiHtml::e($invoiceError) . '</div>'; }
echo '<div class="kpis">';
echo '<div class="kpi"><b>' . (int) $summary['count'] . '</b><span>发票记录</span><em>invoice</em></div>';
echo '<div class="kpi"><b>¥' . number_format((float) $summary['amount'], 2) . '</b><span>票面金额</span></div>';
echo '<div class="kpi"><b>¥' . number_format((float) $summary['tax'], 2) . '</b><span>税额</span></div>';
echo '<div class="kpi"><b>' . (int) $summary['issued'] . '</b><span>已开票</span><em>issued</em></div>';
echo '<div class="kpi"><b>' . (int) $summary['pending'] . '</b><span>待开票</span><em>pending/draft</em></div>';
echo '</div>';

$demandBilling = null;
if (Database::configured()) {
    try { $demandBilling = (new InvoiceBillingOverviewService(Database::pdo()))->overview(); } catch (Throwable) { $demandBilling = null; }
}
if (is_array($demandBilling)) {
    $ds = $demandBilling['summary'];
    echo '<div class="service-panel"><div class="section-head"><h2>需求账单 / 发票联动</h2><span>蓝票 · 红票 · 作废 · 待开票账单</span></div>';
    echo '<div class="kpis">';
    echo '<div class="kpi"><b>' . (int) $ds['count'] . '</b><span>需求发票</span><em>蓝 ' . (int) $ds['blue'] . ' / 红 ' . (int) $ds['red'] . ' / 作废 ' . (int) $ds['void'] . '</em></div>';
    echo '<div class="kpi"><b>' . Cui::money((float) $ds['amount']) . '</b><span>票面金额</span><em>税额 ' . Cui::money((float) $ds['tax']) . '</em></div>';
    echo '<div class="kpi"><b>' . (int) $ds['pending_count'] . '</b><span>待开票账单</span><em>' . Cui::money((float) $ds['pending_amount']) . '</em></div>';
    echo '<div class="kpi"><b>' . (int) $ds['gateway_paid'] . '</b><span>网关已支付</span><em>可关联开票</em></div>';
    echo '</div>';
    if (($demandBilling['pending_bills'] ?? []) !== []) {
        $rows = [];
        foreach ($demandBilling['pending_bills'] as $bill) {
            $rows[] = ['<a href="' . Cui::url('/demands/finance') . '">' . CuiHtml::e((string) $bill['bill_no']) . '</a>', CuiHtml::e((string) ($bill['rfq_no'] ?? '')), Cui::money((float) ($bill['amount'] ?? 0)), Cui::money((float) ($bill['paid_amount'] ?? 0)), CuiBadge::render((string) ($bill['status'] ?? ''), 'warn'), CuiHtml::e((string) ($bill['invoice_no'] ?? '—'))];
        }
        echo '<div class="table-wrap">' . CuiTable::render(['账单', '需求', '金额', '已支付', '状态', '发票号'], $rows) . '</div>';
    }
    if (($demandBilling['invoices'] ?? []) !== []) {
        $rows = [];
        foreach (array_slice($demandBilling['invoices'], 0, 10) as $invoice) {
            $rows[] = [CuiHtml::e((string) ($invoice['invoice_no'] ?? '')), CuiHtml::e((string) ($invoice['invoice_type'] ?? '')), Cui::money((float) ($invoice['amount'] ?? 0)), CuiBadge::render((string) ($invoice['status'] ?? ''), (string) ($invoice['status'] ?? '') === 'issued' ? 'ok' : 'warn'), CuiHtml::e((string) ($invoice['bill_no'] ?? '')), CuiHtml::e((string) ($invoice['original_invoice_no'] ?? '—'))];
        }
        echo '<div class="table-wrap">' . CuiTable::render(['发票号', '类型', '金额', '状态', '账单', '原发票'], $rows) . '</div>';
    }
    echo '<p><a class="btn btn-sm" href="' . Cui::url('/demands/finance') . '">打开需求财务开票/红冲 →</a></p></div>';
}
echo '<div class="service-panel"><div class="section-head"><h2>发票列表</h2><span>' . count($data['rows']) . ' 条</span></div>';
if ($data['rows'] === []) {
    echo '<p class="hint">当前没有发票记录。此页面不会用演示金额填充；开票能力仍待支付/结算/税务字段评审后接入。</p>';
} else {
    $rows = [];
    foreach ($data['rows'] as $r) {
        $rows[] = [
            CuiHtml::e((string) ($r['invoice_no'] ?? '')),
            CuiHtml::e((string) ($r['type'] ?? '')),
            CuiHtml::e((string) ($r['title'] ?? '')),
            '¥' . number_format((float) ($r['amount'] ?? 0), 2),
            '¥' . number_format((float) ($r['tax_amount'] ?? 0), 2),
            CuiBadge::render((string) ($r['status'] ?? ''), (string) ($r['status'] ?? '') === 'issued' ? 'ok' : 'warn'),
            CuiHtml::e((string) ($r['issued_at'] ?? '')),
        ];
    }
    echo CuiTable::render(['发票号', '类型', '抬头', '金额', '税额', '状态', '开票时间'], $rows);
}
echo '</div>';
echo '<div class="service-panel"><div class="section-head"><h2>开具发票</h2><span>仅已支付/已完成订单 · blue output</span></div>';
if ($orders === []) {
    echo '<p class="hint">暂无已支付/已完成订单；完成支付后才能开票。</p>';
} else {
    echo '<form method="post" action="' . Cui::url('/finance/invoices/create') . '" class="cat-filter">' . Cui::csrfField();
    echo '<div class="filter-group"><label for="inv-order">订单</label><select class="input" id="inv-order" name="order_no">';
    foreach ($orders as $o) {
        echo '<option value="' . CuiHtml::e((string) $o['order_no']) . '">' . CuiHtml::e((string) $o['order_no'] . ' · ¥' . number_format((float) $o['total'], 2) . ' · ' . (string) $o['currency']) . '</option>';
    }
    echo '</select></div>';
    echo '<div class="filter-group"><label for="inv-title">抬头</label><input class="input" id="inv-title" name="title" required></div>';
    echo '<div class="filter-group"><label for="inv-tax">税号</label><input class="input" id="inv-tax" name="tax_no" required></div>';
    echo '<div class="filter-group"><label for="inv-rate">税率（%）</label><input class="input" id="inv-rate" type="number" name="tax_rate" min="0" max="100" step="0.01" value="13"></div>';
    echo '<div class="filter-actions">' . CuiButton::render(['label' => '开具发票', 'variant' => 'primary', 'type' => 'submit']) . '</div></form>';
}
echo '</div>';
echo '<div class="service-panel"><div class="section-head"><h2>作废 / 红冲</h2><span>仅 issued 发票；需结算审批权限</span></div>';
$issuedRows = array_values(array_filter($data['rows'], static fn (array $r): bool => (string) ($r['status'] ?? '') === 'issued'));
if ($issuedRows === []) {
    echo '<p class="hint">没有可操作的已开票发票。</p>';
} else {
    echo '<div class="dev-columns">';
    echo '<form method="post" action="' . Cui::url('/finance/invoices/void') . '" class="cat-filter">' . Cui::csrfField();
    echo '<div class="filter-group"><label for="void-id">作废发票</label><select class="input" id="void-id" name="invoice_id">';
    foreach ($issuedRows as $r) { echo '<option value="' . (int) $r['id'] . '">' . CuiHtml::e((string) $r['invoice_no']) . '</option>'; }
    echo '</select></div><div class="filter-group"><label for="void-reason">原因</label><input class="input" id="void-reason" name="reason" required></div>';
    echo '<div class="filter-actions">' . CuiButton::render(['label' => '作废', 'type' => 'submit']) . '</div></form>';
    echo '<form method="post" action="' . Cui::url('/finance/invoices/red') . '" class="cat-filter">' . Cui::csrfField();
    echo '<div class="filter-group"><label for="red-id">发票</label><select class="input" id="red-id" name="invoice_id">';
    foreach ($issuedRows as $r) { echo '<option value="' . (int) $r['id'] . '">' . CuiHtml::e((string) $r['invoice_no']) . '</option>'; }
    echo '</select></div>';
    echo '<div class="filter-group"><label>红冲金额</label><input class="input" name="red_amount" type="number" min="0.01" step="0.01" required></div>';
    echo '<div class="filter-group"><label>原因</label><input class="input" name="reason" required></div>';
    echo '<div class="filter-actions">' . CuiButton::render(['label' => '红冲', 'type' => 'submit']) . '</div></form>';
    echo '</div>';
}
echo '</div>';
