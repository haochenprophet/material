<?php
declare(strict_types=1);
/**
 * M05 结算分账（/finance/settlements，需 settlement.view）。
 * 结算计划列表 + 状态/周期筛选 + 详情（金额公式/周期/事件） + 新建/提交复核/复核通过/放款/取消动作；四态齐备。
 * 数据来自 SettlementPlanService；前端由 trade.js 渐进增强（Tab 键盘、n 新建、s 提交、a 复核、r 放款、c 取消、异步动作），
 * 无脚本时全部退化为表单提交；放款通知为 dry-run。
 */
/** @var array<string,mixed> $model */
$model = $model ?? SettlementPageData::build(SettlementPageData::demoDashboard());
$layout = $model['layout'];
$detail = $model['detail'];
$notice = Cui::flash('settlement_notice');
$errorFlash = Cui::flash('settlement_error');

echo CuiBreadcrumb::render([
    ['label' => '首页', 'href' => '/'],
    ['label' => '运营财务', 'href' => '/finance'],
    ['label' => '结算分账'],
]);
echo CuiPageHeader::render([
    'title' => '结算分账',
    'subtitle' => '结算计划 → 提交复核 → 复核通过 → 放款/取消；金额公式与事件全程留痕，放款通知 dry-run。',
    'actions' => [
        CuiButton::render(['label' => '新建结算计划', 'variant' => 'primary', 'icon' => 'plus', 'href' => '#settlement-create']),
        CuiButton::render(['label' => '问题反馈', 'href' => '/issues/new?source_channel=order&source_ref_type=settlement&title=' . rawurlencode('结算问题')]), CuiButton::render(['label' => '财务报表', 'icon' => 'list', 'href' => '/finance/statements']),
    ],
]);

if ($notice !== null && $notice !== '') {
    echo '<div class="alert" data-settlement-notice role="status">' . CuiHtml::e($notice) . '</div>';
}
if ($errorFlash !== null && $errorFlash !== '') {
    echo '<div class="alert alert-warn" data-settlement-form-error role="alert">' . CuiHtml::e($errorFlash) . '</div>';
}
echo '<p class="hint" data-settlement-dry-run>' . CuiHtml::e((string) $model['dry_run_notice']) . '</p>';

echo '<div class="kpis" data-settlement-kpis>';
foreach ($model['kpis'] as $kpi) {
    echo '<div class="kpi" data-kpi="' . CuiHtml::e((string) $kpi['key']) . '"><b>' . CuiHtml::e((string) $kpi['value']) . '</b>'
        . '<span>' . CuiHtml::e((string) $kpi['label']) . '</span><em>' . CuiHtml::e((string) $kpi['hint']) . '</em></div>';
}
echo '</div>';

if (is_array($model['reconciliation'])) {
    echo '<section class="service-panel st-reconcile" data-settlement-reconcile aria-labelledby="settlement-reconcile-heading">';
    echo '<div class="section-head"><h2 id="settlement-reconcile-heading">按周期对账</h2><span>数据源：<code>' . CuiHtml::e((string) ($model['reconciliation']['source'] ?? 'repository')) . '</code></span></div>';
    echo '<dl class="st-reconcile-grid">';
    $labels = ['T+1' => 'T+1 周期', 'T+7' => 'T+7 周期', 'T+30' => 'T+30 周期'];
    foreach ((array) ($model['reconciliation']['by_cycle'] ?? []) as $cycle => $count) {
        echo '<div><dt>' . CuiHtml::e($labels[(string) $cycle] ?? (string) $cycle) . '</dt><dd>' . (int) $count . ' 单</dd></div>';
    }
    echo '<div><dt>结算总额</dt><dd>¥' . number_format((float) ($model['reconciliation']['gross_total'] ?? 0), 2) . '</dd></div>';
    echo '<div><dt>卖家净额</dt><dd>¥' . number_format((float) ($model['reconciliation']['net_total'] ?? 0), 2) . '</dd></div>';
    echo '<div><dt>已放款</dt><dd>¥' . number_format((float) ($model['reconciliation']['released_total'] ?? 0), 2) . '</dd></div>';
    echo '</dl></section>';
}

echo '<section class="service-panel st-panel" id="' . CuiHtml::e($model['aria']['section']) . '" data-settlements'
    . ' data-settlement-state="' . CuiHtml::e($model['state']) . '"'
    . ' data-settlement-rows-endpoint="' . CuiHtml::e((string) $model['endpoints']['rows']) . '"'
    . ' data-settlement-summary-endpoint="' . CuiHtml::e((string) $model['endpoints']['summary']) . '"'
    . ' aria-labelledby="settlement-heading">';
echo '<div class="section-head"><h2 id="settlement-heading">结算计划</h2><span>数据源：<code>' . CuiHtml::e($model['source']) . '</code>'
    . ' · 更新于 <time data-settlement-updated datetime="' . CuiHtml::e($model['generated_at']) . '">' . CuiHtml::e($model['generated_at']) . '</time></span></div>';

echo '<div class="st-tabs" role="tablist" id="' . CuiHtml::e($model['aria']['tablist']) . '" aria-label="按状态筛选结算计划" data-settlement-tabs>';
foreach ($model['tabs'] as $index => $tab) {
    echo '<a class="st-tab' . ($tab['active'] ? ' is-active' : '') . '" role="tab" id="settlement-tab-' . CuiHtml::e((string) $tab['status']) . '"'
        . ' data-settlement-status-tab data-status="' . CuiHtml::e((string) $tab['status']) . '"'
        . ' aria-selected="' . ($tab['active'] ? 'true' : 'false') . '"'
        . ' tabindex="' . ($tab['active'] || ($index === 0 && $model['filters']['status'] === '') ? '0' : '-1') . '"'
        . ' href="' . CuiHtml::e((string) $tab['href']) . '">' . CuiHtml::e((string) $tab['label'])
        . '<span class="st-tab-count">' . (int) $tab['count'] . '</span></a>';
}
echo '</div>';

echo '<div class="st-toolbar">';
echo '<form class="filter-bar" data-settlement-filter role="search" method="get" action="' . Cui::url('/finance/settlements') . '">';
echo '<label class="sr-only" for="st-q">搜索结算编号、订单编号或卖家</label>';
echo '<input class="input" id="st-q" type="search" name="q" value="' . CuiHtml::e($model['filters']['q']) . '" placeholder="搜索结算编号 / 订单 / 卖家" autocomplete="off">';
echo '<label class="sr-only" for="st-order-no">按订单号筛选</label>';
echo '<input class="input" id="st-order-no" type="search" name="order_no" value="' . CuiHtml::e((string) ($model['filters']['order_no'] ?? '')) . '" placeholder="订单号 SO-..." autocomplete="off">';
echo '<label class="sr-only" for="st-cycle">按周期筛选</label>';
echo '<select class="input" id="st-cycle" name="cycle"><option value="">全部周期</option>';
foreach ($model['cycles'] as $cycle) {
    echo '<option value="' . CuiHtml::e((string) $cycle) . '"' . ($model['filters']['cycle'] === (string) $cycle ? ' selected' : '') . '>' . CuiHtml::e((string) $cycle) . '</option>';
}
echo '</select>';
if ($model['filters']['status'] !== '') {
    echo '<input type="hidden" name="status" value="' . CuiHtml::e((string) $model['filters']['status']) . '">';
}
echo CuiButton::render(['label' => '筛选', 'type' => 'submit']);
echo '</form>';
echo '<div class="st-toolbar-actions">'
    . '<button class="btn btn-sm" type="button" data-settlement-refresh>刷新</button>'
    . '<a class="link" href="#settlement-create" data-settlement-create-jump>新建结算计划</a>'
    . '</div>';
echo '<p class="sr-only" id="' . CuiHtml::e($model['aria']['live']) . '" data-settlement-live aria-live="polite" aria-atomic="true"></p>';
echo '</div>';

echo '<section id="' . CuiHtml::e($model['aria']['list']) . '" class="st-results" data-settlement-results aria-busy="' . CuiHtml::e($model['aria']['busy']) . '"'
    . ' style="min-height:' . (int) $layout['reserved_height_px'] . 'px">';
echo '<div class="st-skeleton" data-settlement-skeleton aria-hidden="true"' . ($model['loading'] ? '' : ' hidden') . '>';
for ($i = 0; $i < 3; $i++) {
    echo '<div class="st-skeleton-row"></div>';
}
echo '</div>';

if ($model['error'] !== null) {
    echo '<div class="alert alert-warn" data-settlement-error role="alert">' . CuiHtml::e((string) $model['error'])
        . ' <a class="link" href="' . Cui::url('/finance/settlements') . '">重试</a></div>';
}
if ($model['state'] === SettlementPageData::STATE_EMPTY) {
    echo CuiEmpty::render('暂无结算计划', (string) $model['notice_text'], CuiButton::render(['label' => '新建结算计划', 'href' => '#settlement-create']));
}

echo '<table class="table st-table" data-settlement-table' . ($model['rows'] === [] ? ' hidden' : '') . '>';
echo '<caption class="sr-only">结算计划列表（按创建时间倒序，游标分页）</caption>';
echo '<thead><tr><th scope="col">结算编号</th><th scope="col">订单</th><th scope="col">卖家</th><th scope="col">结算总额</th>'
    . '<th scope="col">佣金</th><th scope="col">卖家净额</th><th scope="col">状态</th><th scope="col">周期</th><th scope="col">创建时间</th><th scope="col">操作</th></tr></thead>';
echo '<tbody data-settlement-body>';
foreach ($model['rows'] as $row) {
    echo '<tr data-settlement-row tabindex="-1">';
    echo '<td data-label="结算编号"><code>' . CuiHtml::e((string) $row['plan_no']) . '</code></td>';
    echo '<td data-label="订单">' . CuiHtml::e((string) ($row['order_no'] !== '' ? $row['order_no'] : '—')) . '</td>';
    echo '<td data-label="卖家">' . CuiHtml::e((string) $row['seller_name']) . '</td>';
    echo '<td data-label="结算总额">' . CuiHtml::e((string) $row['gross_display']) . '</td>';
    echo '<td data-label="佣金">' . CuiHtml::e((string) $row['commission_display']) . '</td>';
    echo '<td data-label="卖家净额">' . CuiHtml::e((string) $row['net_display']) . '</td>';
    echo '<td data-label="状态"><span class="badge" data-status="' . CuiHtml::e((string) $row['status']) . '">' . CuiHtml::e((string) $row['status_label']) . '</span></td>';
    echo '<td data-label="周期">' . CuiHtml::e((string) $row['cycle']) . '</td>';
    echo '<td data-label="创建时间">' . CuiHtml::e((string) $row['created_at']) . '</td>';
    echo '<td data-label="操作"><a class="link" href="' . CuiHtml::e((string) $row['detail_url']) . '">查看</a></td>';
    echo '</tr>';
}
echo '</tbody></table>';
echo '<div class="st-more">';
if ($model['has_more']) {
    echo '<button class="btn btn-sm" type="button" data-settlement-more data-next-url="' . CuiHtml::e((string) $model['next_url']) . '">加载更多</button>'
        . '<a class="link" data-settlement-more-fallback href="' . CuiHtml::e((string) $model['next_url']) . '" hidden>加载更多（无脚本）</a>';
} else {
    echo '<p class="hint" data-settlement-done>已加载全部 ' . (int) $model['count'] . ' 个结算计划。</p>';
}
echo '</div>';
echo '</section>';

if ($detail !== null) {
    echo '<section class="service-panel st-detail" id="' . CuiHtml::e($model['aria']['detail']) . '" data-settlement-detail aria-labelledby="settlement-detail-heading">';
    echo '<div class="section-head"><h2 id="settlement-detail-heading">结算详情 · ' . CuiHtml::e((string) $detail['plan_no']) . '</h2>'
        . '<span><code>' . CuiHtml::e((string) $detail['order_no']) . '</code> · ' . CuiHtml::e((string) $detail['status_label'])
        . ' · ' . CuiHtml::e((string) $detail['net_display']) . '</span></div>';
    echo '<dl class="st-detail-grid">';
    echo '<div><dt>卖家</dt><dd>' . CuiHtml::e((string) $detail['seller_name']) . '</dd></div>';
    echo '<div><dt>周期</dt><dd>' . CuiHtml::e((string) $detail['cycle']) . '</dd></div>';
    echo '<div><dt>结算总额</dt><dd>' . CuiHtml::e((string) $detail['gross_display']) . '</dd></div>';
    echo '<div><dt>佣金</dt><dd>' . CuiHtml::e((string) $detail['commission_display']) . '</dd></div>';
    echo '<div><dt>卖家净额</dt><dd>' . CuiHtml::e((string) $detail['net_display']) . '</dd></div>';
    echo '<div><dt>创建时间</dt><dd>' . CuiHtml::e((string) $detail['created_at']) . '</dd></div>';
    echo '<div><dt>复核时间</dt><dd>' . CuiHtml::e((string) ($detail['approved_at'] !== '' ? $detail['approved_at'] : '—')) . '</dd></div>';
    echo '<div><dt>放款时间</dt><dd>' . CuiHtml::e((string) ($detail['released_at'] !== '' ? $detail['released_at'] : '—')) . '</dd></div>';
    echo '</dl>';
    if ($detail['available_actions'] !== []) {
        echo '<div class="st-actions" data-settlement-actions>';
        foreach ($detail['available_actions'] as $action => $label) {
            $variant = in_array($action, ['approve', 'release'], true) ? 'primary' : 'default';
            echo '<form method="post" action="' . Cui::url('/finance/settlements/action') . '" data-settlement-form="' . CuiHtml::e((string) $action) . '">' . Cui::csrfField()
                . '<input type="hidden" name="plan_no" value="' . CuiHtml::e((string) $detail['plan_no']) . '">'
                . '<input type="hidden" name="action" value="' . CuiHtml::e((string) $action) . '">'
                . CuiButton::render(['label' => (string) $label, 'type' => 'submit', 'variant' => $variant]) . '</form>';
        }
        echo '</div>';
    }
    echo '<h3>事件时间线</h3>';
    echo '<ol class="st-timeline" data-settlement-events>';
    if ($detail['events'] === []) {
        echo '<li class="hint">暂无事件</li>';
    }
    foreach ($detail['events'] as $event) {
        echo '<li data-settlement-event="' . CuiHtml::e((string) $event['event_type']) . '">'
            . '<time datetime="' . CuiHtml::e((string) $event['occurred_at']) . '">' . CuiHtml::e((string) $event['occurred_at']) . '</time>'
            . '<span>' . CuiHtml::e((string) $event['message']) . '</span>'
            . '<em>' . CuiHtml::e((string) ($event['actor'] !== '' ? $event['actor'] : 'system')) . '</em></li>';
    }
    echo '</ol>';
    echo '<a class="link" href="' . Cui::url('/finance/settlements') . '">返回结算列表</a>';
    echo '</section>';
}

echo '<section class="service-panel st-create" id="settlement-create" aria-labelledby="settlement-create-heading">';
echo '<h2 id="settlement-create-heading">新建结算计划</h2>';
echo '<form class="st-form" method="post" action="' . Cui::url('/finance/settlements/create') . '" data-settlement-create-form>';
echo Cui::csrfField();
echo '<div class="field"><label for="st-order">订单编号（可选）</label><input class="input" id="st-order" name="order_no" type="text" placeholder="SO-20261126-0001" value="' . CuiHtml::e((string) $model['create']['order_no']) . '"></div>';
echo '<div class="field"><label for="st-seller">卖家名称</label><input class="input" id="st-seller" name="seller_name" type="text" value="' . CuiHtml::e((string) $model['create']['seller_name']) . '"></div>';
echo '<div class="field"><label for="st-gross">结算总额（元）</label><input class="input" id="st-gross" name="gross_amount" type="number" min="0.01" step="0.01" required value="' . CuiHtml::e((string) $model['create']['gross_amount']) . '"></div>';
echo '<div class="field"><label for="st-commission">佣金（元，可选）</label><input class="input" id="st-commission" name="commission_amount" type="number" min="0" step="0.01"></div>';
echo '<div class="field"><label for="st-create-cycle">结算周期</label><select class="input" id="st-create-cycle" name="cycle">';
foreach ($model['cycles'] as $cycle) {
    echo '<option value="' . CuiHtml::e((string) $cycle) . '">' . CuiHtml::e((string) $cycle) . '</option>';
}
echo '</select></div>';
echo '<div class="field"><label for="st-dedupe">幂等键（可选）</label><input class="input" id="st-dedupe" name="dedupe_key" type="text" placeholder="so-20261126-0001-settle"></div>';
echo '<div class="st-form-actions">' . CuiButton::render(['label' => '创建结算计划', 'type' => 'submit', 'variant' => 'primary']) . '</div>';
echo '</form>';
echo '</section>';
