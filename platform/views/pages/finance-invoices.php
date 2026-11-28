<?php
declare(strict_types=1);
/** 发票税务只读总览：展示真实 invoice 表，不伪造开票数据。 */
$data = ['rows' => [], 'summary' => ['count' => 0, 'amount' => 0.0, 'tax' => 0.0, 'issued' => 0, 'pending' => 0]];
$error = null;
if (Database::configured()) {
    try { $data = (new FinanceTracePageData(Database::pdo()))->invoices(100); } catch (Throwable $e) { $error = $e->getMessage(); }
}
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
if ($error !== null) { echo '<div class="alert alert-error" role="alert">发票读取失败：' . CuiHtml::e($error) . '</div>'; }
echo '<div class="kpis">';
echo '<div class="kpi"><b>' . (int) $summary['count'] . '</b><span>发票记录</span><em>invoice</em></div>';
echo '<div class="kpi"><b>¥' . number_format((float) $summary['amount'], 2) . '</b><span>票面金额</span></div>';
echo '<div class="kpi"><b>¥' . number_format((float) $summary['tax'], 2) . '</b><span>税额</span></div>';
echo '<div class="kpi"><b>' . (int) $summary['issued'] . '</b><span>已开票</span><em>issued</em></div>';
echo '<div class="kpi"><b>' . (int) $summary['pending'] . '</b><span>待开票</span><em>pending/draft</em></div>';
echo '</div>';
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
echo '<div class="service-panel"><div class="section-head"><h2>边界</h2><span>只读</span></div><ul class="hint"><li>不生成税控发票号，不替代税务系统。</li><li>红冲、作废、跨期处理需先补 schema 与审批链。</li><li>发票金额/税率口径以财务确认后的 invoice 字段为准。</li></ul></div>';
