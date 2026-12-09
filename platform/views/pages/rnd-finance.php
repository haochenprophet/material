<?php
declare(strict_types=1);
/** R&D finance read-only page (finance/admin). Only finance fields are rendered. */
$rndFinanceData = RndFunctionMatrixPageData::data(null, [
    'finance' => true,
    'enforce_secrecy' => true,
    'audit' => false,
]);
$rndFinanceRows = (array) ($rndFinanceData['finance_rows'] ?? []);
$rndFinanceSummary = (array) ($rndFinanceData['dashboard']['finance'] ?? []);
$rndFinanceTrends = (array) ($rndFinanceData['finance_trends'] ?? []);
$rndFinanceGaps = (array) ($rndFinanceData['finance_gaps'] ?? []);
$rndMoney = static fn (float $amount): string => number_format($amount, 2);

echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => 'R&D Finance']]);
echo CuiPageHeader::render([
    'title' => 'R&D Finance (read-only)',
    'subtitle' => 'Budget, committed, spent, forecast and unit economics. Writes stay with R&D/finance BP.',
    'actions' => [CuiButton::render(['label' => 'Finance overview', 'href' => '/finance']), CuiButton::render(['label' => 'Back to R&D', 'href' => '/rnd'])],
]);
echo '<form method="get" action="' . Cui::url('/rnd/finance/report.csv') . '" class="cat-filter">';
echo '<div class="filter-group"><label for="rnd-export-purpose">Export purpose</label><input class="input" id="rnd-export-purpose" name="purpose" maxlength="120" required placeholder="e.g. monthly finance review"></div>';
echo '<div class="filter-actions">' . CuiButton::render(['label' => 'Download CSV', 'type' => 'submit']) . '</div></form>';
if (($rndFinanceData['source'] ?? '') !== 'database') {
    echo '<p class="hint">No database configured; showing empty finance data.</p>';
}
echo '<div class="kpis">';
echo CuiKpi::render($rndMoney((float) ($rndFinanceSummary['budget'] ?? 0)), 'Budget', 'latest snapshots');
echo CuiKpi::render($rndMoney((float) ($rndFinanceSummary['spent'] ?? 0)), 'Spent', 'latest snapshots');
echo CuiKpi::render($rndMoney((float) ($rndFinanceSummary['forecast'] ?? 0)), 'Forecast', 'latest snapshots');
echo '</div>';

$rndFinanceTable = [];
foreach ($rndFinanceRows as $rndFinanceRow) {
    $rndFinanceTable[] = [
        CuiHtml::e('#' . (int) ($rndFinanceRow['program_id'] ?? 0)),
        $rndMoney((float) ($rndFinanceRow['budget'] ?? 0)),
        $rndMoney((float) ($rndFinanceRow['committed'] ?? 0)),
        $rndMoney((float) ($rndFinanceRow['spent'] ?? 0)),
        $rndMoney((float) ($rndFinanceRow['forecast'] ?? 0)),
        $rndMoney((float) ($rndFinanceRow['unit_cost'] ?? 0)),
        $rndMoney((float) ($rndFinanceRow['price'] ?? 0)),
        (int) ($rndFinanceRow['volume'] ?? 0),
        CuiHtml::e((string) ($rndFinanceRow['captured_by'] ?? '')),
        CuiHtml::e((string) ($rndFinanceRow['created_at'] ?? '')),
    ];
}
echo '<section class="service-panel"><div class="section-head"><h3>Latest finance snapshots</h3><span>' . count($rndFinanceTable) . ' rows</span></div>';
echo $rndFinanceTable === []
    ? '<p class="hint">No finance snapshots.</p>'
    : CuiTable::render(['Program', 'Budget', 'Committed', 'Spent', 'Forecast', 'Unit cost', 'Price', 'Volume', 'Captured by', 'Captured at'], $rndFinanceTable, ['caption' => 'Latest finance snapshots']);
echo '</section>';

$rndTrendTable = [];
foreach ($rndFinanceTrends as $rndTrend) {
    $rndTrendTable[] = [
        CuiHtml::e('#' . (int) ($rndTrend['program_id'] ?? 0)),
        CuiHtml::e((string) ($rndTrend['direction'] ?? '—')),
        $rndMoney((float) ($rndTrend['forecast_delta'] ?? 0)),
        (int) ($rndTrend['points'] ?? 0),
        (($rndTrend['consistency']['ok'] ?? false) === true) ? 'ok' : 'check',
    ];
}
echo '<section class="service-panel"><div class="section-head"><h3>Forecast trend</h3><span>read-only</span></div>';
echo $rndTrendTable === [] ? '<p class="hint">No trend data.</p>'
    : CuiTable::render(['Program', 'Direction', 'Forecast Δ', 'Points', 'Consistency'], $rndTrendTable, ['caption' => 'Finance snapshot trend']);
echo '</section>';

if ($rndFinanceGaps !== []) {
    echo '<section class="service-panel"><div class="section-head"><h3>Finance data gaps</h3><span>' . count($rndFinanceGaps) . '</span></div><ul class="hint">';
    foreach (array_slice($rndFinanceGaps, 0, 20) as $rndGap) {
        $rndGapText = is_array($rndGap)
            ? ('#' . (int) ($rndGap['program_id'] ?? 0) . ' ' . (string) ($rndGap['code'] ?? ''))
            : (string) $rndGap;
        echo '<li>' . CuiHtml::e($rndGapText) . '</li>';
    }
    echo '</ul></section>';
}
