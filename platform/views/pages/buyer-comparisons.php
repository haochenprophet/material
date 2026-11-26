<?php
declare(strict_types=1);
/**
 * M05 比价与选择（/buyer/comparisons，需 quote.create）。
 * 比价快照列表 + 状态筛选 + 排名/授标详情 + 重算/授标动作；四态齐备。
 * 数据来自 PriceComparisonService；前端由 app.js 渐进增强（Tab 键盘、加载更多、r 重算、a 授标），
 * 无脚本时全部退化为表单提交。
 */
/** @var array<string,mixed> $model */
$model = $model ?? BuyerComparisonPageData::build(BuyerComparisonPageData::demoDashboard());
$layout = $model['layout'];
$detail = $model['detail'];
$notice = Cui::flash('comparison_notice');
$errorFlash = Cui::flash('comparison_error');

echo CuiBreadcrumb::render([
    ['label' => '首页', 'href' => '/'],
    ['label' => '买家中心', 'href' => '/account'],
    ['label' => '比价与选择'],
]);
echo CuiPageHeader::render([
    'title' => '比价与选择',
    'subtitle' => 'RFQ 报价横向比价 → 排名 → 自动/整单/拆单授标；每次比价落快照，可追溯有效报价与节省金额。',
    'actions' => [
        CuiButton::render(['label' => 'RFQ 与报价', 'icon' => 'list', 'href' => '/buyer/rfqs']),
        CuiButton::render(['label' => '合同', 'icon' => 'list', 'href' => '/buyer/contracts']),
    ],
]);

if ($notice !== null && $notice !== '') {
    echo '<div class="alert" data-comparison-notice role="status">' . CuiHtml::e($notice) . '</div>';
}
if ($errorFlash !== null && $errorFlash !== '') {
    echo '<div class="alert alert-warn" data-comparison-form-error role="alert">' . CuiHtml::e($errorFlash) . '</div>';
}

echo '<div class="kpis" data-comparison-kpis>';
foreach ($model['kpis'] as $kpi) {
    echo '<div class="kpi" data-kpi="' . CuiHtml::e((string) $kpi['key']) . '"><b>' . CuiHtml::e((string) $kpi['value']) . '</b>'
        . '<span>' . CuiHtml::e((string) $kpi['label']) . '</span><em>' . CuiHtml::e((string) $kpi['hint']) . '</em></div>';
}
echo '</div>';

echo '<section class="service-panel cmp-panel" id="' . CuiHtml::e($model['aria']['section']) . '" data-comparisons'
    . ' data-comparison-state="' . CuiHtml::e($model['state']) . '"'
    . ' data-comparison-rows-endpoint="' . CuiHtml::e((string) $model['endpoints']['rows']) . '"'
    . ' data-comparison-summary-endpoint="' . CuiHtml::e((string) $model['endpoints']['summary']) . '"'
    . ' aria-labelledby="comparison-heading">';
echo '<div class="section-head"><h2 id="comparison-heading">比价快照</h2><span>数据源：<code>' . CuiHtml::e($model['source']) . '</code>'
    . ' · 更新于 <time data-comparison-updated datetime="' . CuiHtml::e($model['generated_at']) . '">' . CuiHtml::e($model['generated_at']) . '</time></span></div>';

echo '<div class="cmp-tabs" role="tablist" id="' . CuiHtml::e($model['aria']['tablist']) . '" aria-label="按快照状态筛选" data-comparison-tabs>';
foreach ($model['tabs'] as $index => $tab) {
    echo '<a class="cmp-tab' . ($tab['active'] ? ' is-active' : '') . '" role="tab" id="comparison-tab-' . CuiHtml::e((string) $tab['status']) . '"'
        . ' data-comparison-status-tab data-status="' . CuiHtml::e((string) $tab['status']) . '"'
        . ' aria-selected="' . ($tab['active'] ? 'true' : 'false') . '"'
        . ' tabindex="' . ($tab['active'] || ($index === 0 && $model['filters']['status'] === '') ? '0' : '-1') . '"'
        . ' href="' . CuiHtml::e((string) $tab['href']) . '">' . CuiHtml::e((string) $tab['label'])
        . '<span class="cmp-tab-count">' . (int) $tab['count'] . '</span></a>';
}
echo '</div>';

echo '<div class="cmp-toolbar">';
echo '<form class="filter-bar" data-comparison-filter role="search" method="get" action="' . Cui::url('/buyer/comparisons') . '">';
echo '<label class="sr-only" for="cmp-rfq">按 RFQ 编号筛选</label>';
echo '<input class="input" id="cmp-rfq" type="search" name="rfq_no" value="' . CuiHtml::e($model['filters']['rfq_no']) . '" placeholder="输入 RFQ 编号查看最近快照" autocomplete="off">';
if ($model['filters']['status'] !== '') {
    echo '<input type="hidden" name="status" value="' . CuiHtml::e((string) $model['filters']['status']) . '">';
}
echo CuiButton::render(['label' => '查看', 'type' => 'submit']);
echo '</form>';
echo '<div class="cmp-toolbar-actions">'
    . '<button class="btn btn-sm" type="button" data-comparison-refresh>刷新</button>'
    . '<a class="link" href="' . Cui::url('/buyer/rfqs') . '">去比价</a>'
    . '</div>';
echo '<p class="sr-only" id="' . CuiHtml::e($model['aria']['live']) . '" data-comparison-live aria-live="polite" aria-atomic="true"></p>';
echo '</div>';

echo '<section id="' . CuiHtml::e($model['aria']['list']) . '" class="cmp-results" data-comparison-results aria-busy="' . CuiHtml::e($model['aria']['busy']) . '"'
    . ' style="min-height:' . (int) $layout['reserved_height_px'] . 'px">';
echo '<div class="cmp-skeleton" data-comparison-skeleton aria-hidden="true"' . ($model['loading'] ? '' : ' hidden') . '>';
for ($i = 0; $i < 3; $i++) {
    echo '<div class="cmp-skeleton-row"></div>';
}
echo '</div>';

if ($model['error'] !== null) {
    echo '<div class="alert alert-warn" data-comparison-error role="alert">' . CuiHtml::e((string) $model['error'])
        . ' <a class="link" href="' . Cui::url('/buyer/comparisons') . '">重试</a></div>';
}
if ($model['state'] === BuyerComparisonPageData::STATE_EMPTY) {
    echo CuiEmpty::render('暂无比价快照', (string) $model['notice_text'], CuiButton::render(['label' => 'RFQ 与报价', 'href' => '/buyer/rfqs']));
}

echo '<table class="table cmp-table" data-comparison-table' . ($model['rows'] === [] ? ' hidden' : '') . '>';
echo '<caption class="sr-only">比价快照列表（按创建时间倒序，游标分页）</caption>';
echo '<thead><tr><th scope="col">RFQ 编号</th><th scope="col">状态</th><th scope="col">模式</th><th scope="col">有效报价</th>'
    . '<th scope="col">最优供应商</th><th scope="col">最低总价</th><th scope="col">授标金额</th><th scope="col">节省</th><th scope="col">时间</th><th scope="col">操作</th></tr></thead>';
echo '<tbody data-comparison-body>';
foreach ($model['rows'] as $row) {
    echo '<tr data-comparison-row tabindex="-1">';
    echo '<td data-label="RFQ 编号"><code>' . CuiHtml::e((string) $row['rfq_no']) . '</code></td>';
    echo '<td data-label="状态"><span class="badge" data-status="' . CuiHtml::e((string) $row['status']) . '">' . CuiHtml::e((string) $row['status_label']) . '</span></td>';
    echo '<td data-label="模式">' . CuiHtml::e((string) $row['award_mode_label']) . '</td>';
    echo '<td data-label="有效报价">' . (int) $row['eligible_count'] . ' / ' . (int) $row['quote_count'] . '</td>';
    echo '<td data-label="最优供应商">' . CuiHtml::e((string) ($row['best_supplier_code'] !== '' ? $row['best_supplier_code'] : '—')) . '</td>';
    echo '<td data-label="最低总价">' . CuiHtml::e((string) $row['lowest_total_display']) . '</td>';
    echo '<td data-label="授标金额">' . CuiHtml::e((string) $row['awarded_total_display']) . '</td>';
    echo '<td data-label="节省">' . CuiHtml::e((string) $row['savings_display']) . '</td>';
    echo '<td data-label="时间">' . CuiHtml::e((string) $row['created_at']) . '</td>';
    echo '<td data-label="操作"><a class="link" href="' . CuiHtml::e((string) $row['detail_url']) . '">查看</a></td>';
    echo '</tr>';
}
echo '</tbody></table>';
echo '<div class="cmp-more">';
if ($model['has_more']) {
    echo '<button class="btn btn-sm" type="button" data-comparison-more data-next-url="' . CuiHtml::e((string) $model['next_url']) . '">加载更多</button>'
        . '<a class="link" data-comparison-more-fallback href="' . CuiHtml::e((string) $model['next_url']) . '" hidden>加载更多（无脚本）</a>';
} else {
    echo '<p class="hint" data-comparison-done>已加载全部 ' . (int) $model['count'] . ' 条快照。</p>';
}
echo '</div>';
echo '</section>';

if ($detail !== null) {
    echo '<section class="service-panel cmp-detail" id="' . CuiHtml::e($model['aria']['detail']) . '" data-comparison-detail aria-labelledby="comparison-detail-heading">';
    echo '<div class="section-head"><h2 id="comparison-detail-heading">比价详情 · ' . CuiHtml::e((string) $detail['rfq_no']) . '</h2>'
        . '<span><code>' . CuiHtml::e((string) $detail['comparison_key']) . '</code> · ' . CuiHtml::e((string) $detail['status_label'])
        . ' · ' . CuiHtml::e((string) $detail['award_mode_label']) . '</span></div>';
    echo '<dl class="cmp-detail-grid">';
    echo '<div><dt>有效报价</dt><dd>' . (int) $detail['eligible_count'] . ' / ' . (int) $detail['quote_count'] . '</dd></div>';
    echo '<div><dt>最低总价</dt><dd>' . CuiHtml::e((string) $detail['lowest_total_display']) . '</dd></div>';
    echo '<div><dt>授标金额</dt><dd>' . CuiHtml::e((string) $detail['awarded_total_display']) . '</dd></div>';
    echo '<div><dt>节省金额</dt><dd>' . CuiHtml::e((string) $detail['savings_display']) . '</dd></div>';
    echo '<div><dt>生成时间</dt><dd>' . CuiHtml::e((string) $detail['created_at']) . '</dd></div>';
    echo '</dl>';

    echo '<div class="cmp-actions" data-comparison-actions>';
    echo '<form method="post" action="' . Cui::url('/buyer/comparisons/recompare') . '" data-comparison-form="recompare">' . Cui::csrfField()
        . '<input type="hidden" name="rfq_no" value="' . CuiHtml::e((string) $detail['rfq_no']) . '">'
        . '<label class="sr-only" for="cmp-mode">授标模式</label>'
        . '<select class="input" id="cmp-mode" name="award_mode">'
        . '<option value="auto">自动授标</option><option value="single">整单授标</option><option value="split">拆单授标</option><option value="partial">部分授标</option>'
        . '</select>'
        . CuiButton::render(['label' => '重新比价', 'type' => 'submit']) . '</form>';
    echo '<form method="post" action="' . Cui::url('/buyer/comparisons/award') . '" data-comparison-form="award">' . Cui::csrfField()
        . '<input type="hidden" name="rfq_no" value="' . CuiHtml::e((string) $detail['rfq_no']) . '">'
        . '<input type="hidden" name="award_mode" value="auto">'
        . CuiButton::render(['label' => '授标', 'type' => 'submit', 'variant' => 'primary']) . '</form>';
    echo '</div>';

    echo '<h3>报价排名</h3>';
    echo '<table class="table cmp-rank-table"><caption class="sr-only">报价排名</caption>';
    echo '<thead><tr><th scope="col">排名</th><th scope="col">供应商</th><th scope="col">报价单</th><th scope="col">含税合计</th><th scope="col">交期</th><th scope="col">有效</th><th scope="col">授标</th></tr></thead><tbody>';
    if ($detail['ranking'] === []) {
        echo '<tr><td colspan="7" class="hint">暂无排名数据（快照由比价引擎生成）</td></tr>';
    }
    foreach ($detail['ranking'] as $rank) {
        echo '<tr data-comparison-ranking>';
        echo '<td data-label="排名">' . (int) $rank['rank'] . '</td>';
        echo '<td data-label="供应商">' . CuiHtml::e((string) ($rank['supplier_name'] !== '' ? $rank['supplier_name'] : $rank['supplier_code'])) . '</td>';
        echo '<td data-label="报价单"><code>' . CuiHtml::e((string) $rank['quote_no']) . '</code></td>';
        echo '<td data-label="含税合计">' . CuiHtml::e((string) $rank['total_display']) . '</td>';
        echo '<td data-label="交期">' . (int) $rank['lead_days'] . ' 天</td>';
        echo '<td data-label="有效">' . ($rank['eligible'] ? '是' : '否') . '</td>';
        echo '<td data-label="授标">' . ($rank['awarded'] ? '已授标' : '—') . '</td>';
        echo '</tr>';
    }
    echo '</tbody></table>';

    if ($detail['award'] !== []) {
        echo '<h3>授标明细</h3><ul class="cmp-award-list" data-comparison-award>';
        foreach ($detail['award'] as $award) {
            echo '<li><code>' . CuiHtml::e((string) $award['supplier_code']) . '</code> <b>' . CuiHtml::e((string) $award['amount_display']) . '</b></li>';
        }
        echo '</ul>';
    }
    echo '<a class="link" href="' . Cui::url('/buyer/comparisons') . '">返回快照列表</a>';
    echo '</section>';
}
