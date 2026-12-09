<?php
declare(strict_types=1);
/**
 * 研发驾驶舱四联卡：职能覆盖 / 硬件门禁 / 概念就绪 / 财务健康。
 * 英文标签，避免多语言 UI 残留；全部动态输出经 CuiHtml::e() 转义。
 */
$rkVids = null;
if (Auth::check() && Auth::role() === 'rd' && Database::configured()) {
    try {
        $rkVids = (new PdoRndProgramRepository(Database::pdo()))->memberProgramIdsForUser((int) (Auth::id() ?? 0));
    } catch (Throwable) {
        $rkVids = [];
    }
}
$rkVisibility = [
    'finance' => RndVisibilityPolicy::canViewFinance(Auth::role(), is_array($rkVids) && $rkVids !== []),
    'enforce_secrecy' => Auth::check(),
    'audit' => false,
    'program_ids' => $rkVids,
];
$rk = RndFunctionMatrixPageData::data(null, $rkVisibility);
$rkDash = (array) ($rk['dashboard'] ?? []);
$rkMatrix = (array) ($rkDash['matrix'] ?? []);
$rkSummary = (array) ($rkMatrix['summary'] ?? []);
$rkConcept = (array) ($rkDash['concept'] ?? []);
$rkFinance = (array) ($rkDash['finance'] ?? []);
$rkHardware = (array) ($rk['hardware_rows'] ?? []);
$rkHardwareReady = 0;
foreach ($rkHardware as $rkHardwareRow) {
    if (($rkHardwareRow['ready'] ?? false) === true) {
        $rkHardwareReady++;
    }
}
$rkCards = [
    [
        'href' => '/rnd/disciplines',
        'label' => 'Function coverage',
        'value' => (string) (int) ($rkSummary['coverage'] ?? 0) . '%',
        'hint' => (string) (int) ($rkSummary['items'] ?? 0) . ' items',
    ],
    [
        'href' => '/rnd/disciplines',
        'label' => 'Hardware gates',
        'value' => $rkHardwareReady . '/' . count($rkHardware),
        'hint' => '6 gates per payload',
    ],
    [
        'href' => '/rnd/disciplines',
        'label' => 'Concept ready',
        'value' => (($rkConcept['ready'] ?? false) === true) ? 'yes' : 'no',
        'hint' => 'score ' . (string) (int) ($rkConcept['score'] ?? 0),
    ],
    [
        'href' => '/rnd/disciplines/report',
        'label' => 'Finance',
        'value' => (string) ($rkFinance['status'] ?? 'healthy'),
        'hint' => count((array) ($rkFinance['alerts'] ?? [])) . ' alerts',
    ],
];
echo '<section class="service-panel">';
echo '<div class="section-head"><h2>R&amp;D portfolio pulse</h2>'
    . '<span>Matrix, hardware, concept and finance in one place · <a href="' . Cui::url('/rnd/disciplines/report.json') . '">JSON</a></span></div>';
echo '<div class="kpis">';
foreach ($rkCards as $rkCard) {
    echo '<a class="kpi" href="' . Cui::url((string) $rkCard['href']) . '">'
        . '<div class="kpi-label">' . CuiHtml::e((string) $rkCard['label']) . '</div>'
        . '<div class="kpi-value">' . CuiHtml::e((string) $rkCard['value']) . '</div>'
        . '<div class="kpi-hint">' . CuiHtml::e((string) $rkCard['hint']) . '</div>'
        . '</a>';
}
echo '</div>';
if (($rk['source'] ?? '') !== 'database') {
    echo '<p class="hint">Portfolio pulse source: ' . CuiHtml::e((string) ($rk['source'] ?? 'unknown')) . '.</p>';
}
$rkActions = RndFunctionMatrixPageData::nextActions($rkVisibility);
if ($rkActions !== []) {
    echo '<h3>Next actions (read-only)</h3><ul>';
    foreach ($rkActions as $rkAction) {
        echo '<li><span class="badge">' . CuiHtml::e((string) $rkAction['priority']) . '</span> '
            . '<a href="' . Cui::url((string) $rkAction['href']) . '">' . CuiHtml::e((string) $rkAction['label']) . '</a></li>';
    }
    echo '</ul><p class="hint">Suggestions only; no automatic changes or deletions.</p>';
}
echo '</section>';
unset($rk, $rkDash, $rkMatrix, $rkSummary, $rkConcept, $rkFinance, $rkHardware, $rkHardwareRow, $rkHardwareReady, $rkCards, $rkCard, $rkActions, $rkAction);
