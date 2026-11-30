<?php
declare(strict_types=1);
/**
 * M05 售后（/buyer/after-sales，需 quote.create）。
 * 售后工单列表 + 状态筛选 + 详情（类型/原因/金额/退款/事件） + 新建/受理/通过/拒绝/退款/关闭动作；四态齐备。
 * 数据来自 AfterSalesCaseService；前端由 trade.js 渐进增强（Tab 键盘、n 新建、r 受理、a 通过、f 退款、异步动作），
 * 无脚本时全部退化为表单提交；外部通知为 dry-run。
 */
/** @var array<string,mixed> $model */
$model = $model ?? AfterSalesPageData::build(AfterSalesPageData::demoDashboard());
$layout = $model['layout'];
$detail = $model['detail'];
$notice = Cui::flash('after_sales_notice');
$errorFlash = Cui::flash('after_sales_error');

echo CuiBreadcrumb::render([
    ['label' => '首页', 'href' => '/'],
    ['label' => '买家中心', 'href' => '/account'],
    ['label' => '售后'],
]);
echo CuiPageHeader::render([
    'title' => '售后',
    'subtitle' => '售后申请 → 受理审核 → 通过/拒绝 → 退款 → 关闭；退款金额与事件全程留痕，通知 dry-run。',
    'actions' => [
        CuiButton::render(['label' => '新建售后', 'variant' => 'primary', 'icon' => 'plus', 'href' => '#after-sales-create']),
        CuiButton::render(['label' => '订单', 'icon' => 'list', 'href' => '/buyer/orders']),
        CuiButton::render(['label' => '问题反馈', 'href' => '/issues/new?source_channel=order&source_ref_type=after_sales&title=' . rawurlencode('售后问题')]), CuiButton::render(['label' => '支付', 'icon' => 'list', 'href' => '/buyer/payments']),
    ],
]);
echo CuiSectionSearch::render('aftersales', '', '搜索售后单号 / 主题');

if ($notice !== null && $notice !== '') {
    echo '<div class="alert" data-after-sales-notice role="status">' . CuiHtml::e($notice) . '</div>';
}
if ($errorFlash !== null && $errorFlash !== '') {
    echo '<div class="alert alert-warn" data-after-sales-form-error role="alert">' . CuiHtml::e($errorFlash) . '</div>';
}
echo '<p class="hint" data-after-sales-dry-run>' . CuiHtml::e((string) $model['dry_run_notice']) . '</p>';

echo '<div class="kpis" data-after-sales-kpis>';
foreach ($model['kpis'] as $kpi) {
    echo '<div class="kpi" data-kpi="' . CuiHtml::e((string) $kpi['key']) . '"><b>' . CuiHtml::e((string) $kpi['value']) . '</b>'
        . '<span>' . CuiHtml::e((string) $kpi['label']) . '</span><em>' . CuiHtml::e((string) $kpi['hint']) . '</em></div>';
}
echo '</div>';

echo '<section class="service-panel as-panel" id="' . CuiHtml::e($model['aria']['section']) . '" data-after-sales'
    . ' data-after-sales-state="' . CuiHtml::e($model['state']) . '"'
    . ' data-after-sales-rows-endpoint="' . CuiHtml::e((string) $model['endpoints']['rows']) . '"'
    . ' data-after-sales-summary-endpoint="' . CuiHtml::e((string) $model['endpoints']['summary']) . '"'
    . ' aria-labelledby="after-sales-heading">';
echo '<div class="section-head"><h2 id="after-sales-heading">售后工单</h2><span>数据源：<code>' . CuiHtml::e($model['source']) . '</code>'
    . ' · 更新于 <time data-after-sales-updated datetime="' . CuiHtml::e($model['generated_at']) . '">' . CuiHtml::e($model['generated_at']) . '</time></span></div>';

echo '<div class="as-tabs" role="tablist" id="' . CuiHtml::e($model['aria']['tablist']) . '" aria-label="按状态筛选售后工单" data-after-sales-tabs>';
foreach ($model['tabs'] as $index => $tab) {
    echo '<a class="as-tab' . ($tab['active'] ? ' is-active' : '') . '" role="tab" id="after-sales-tab-' . CuiHtml::e((string) $tab['status']) . '"'
        . ' data-after-sales-status-tab data-status="' . CuiHtml::e((string) $tab['status']) . '"'
        . ' aria-selected="' . ($tab['active'] ? 'true' : 'false') . '"'
        . ' tabindex="' . ($tab['active'] || ($index === 0 && $model['filters']['status'] === '') ? '0' : '-1') . '"'
        . ' href="' . CuiHtml::e((string) $tab['href']) . '">' . CuiHtml::e((string) $tab['label'])
        . '<span class="as-tab-count">' . (int) $tab['count'] . '</span></a>';
}
echo '</div>';

echo '<div class="as-toolbar">';
echo '<form class="filter-bar" data-after-sales-filter role="search" method="get" action="' . Cui::url('/buyer/after-sales') . '">';
echo '<label class="sr-only" for="as-q">搜索售后编号、订单编号或供应商</label>';
echo '<input class="input" id="as-q" type="search" name="q" value="' . CuiHtml::e($model['filters']['q']) . '" placeholder="搜索售后编号 / 订单 / 供应商" autocomplete="off">';
echo '<label class="sr-only" for="as-type">按类型筛选</label>';
echo '<select class="input" id="as-type" name="type"><option value="">全部类型</option>';
foreach ($model['types'] as $code => $label) {
    echo '<option value="' . CuiHtml::e((string) $code) . '"' . ($model['filters']['type'] === (string) $code ? ' selected' : '') . '>' . CuiHtml::e((string) $label) . '</option>';
}
echo '</select>';
if ($model['filters']['status'] !== '') {
    echo '<input type="hidden" name="status" value="' . CuiHtml::e((string) $model['filters']['status']) . '">';
}
echo CuiButton::render(['label' => '筛选', 'type' => 'submit']);
echo '</form>';
echo '<div class="as-toolbar-actions">'
    . '<button class="btn btn-sm" type="button" data-after-sales-refresh>刷新</button>'
    . '<a class="link" href="#after-sales-create" data-after-sales-create-jump>新建售后</a>'
    . '</div>';
echo '<p class="sr-only" id="' . CuiHtml::e($model['aria']['live']) . '" data-after-sales-live aria-live="polite" aria-atomic="true"></p>';
echo '</div>';

echo '<section id="' . CuiHtml::e($model['aria']['list']) . '" class="as-results" data-after-sales-results aria-busy="' . CuiHtml::e($model['aria']['busy']) . '"'
    . ' style="min-height:' . (int) $layout['reserved_height_px'] . 'px">';
echo '<div class="as-skeleton" data-after-sales-skeleton aria-hidden="true"' . ($model['loading'] ? '' : ' hidden') . '>';
for ($i = 0; $i < 3; $i++) {
    echo '<div class="as-skeleton-row"></div>';
}
echo '</div>';

if ($model['error'] !== null) {
    echo '<div class="alert alert-warn" data-after-sales-error role="alert">' . CuiHtml::e((string) $model['error'])
        . ' <a class="link" href="' . Cui::url('/buyer/after-sales') . '">重试</a></div>';
}
if ($model['state'] === AfterSalesPageData::STATE_EMPTY) {
    echo CuiEmpty::render('暂无售后工单', (string) $model['notice_text'], CuiButton::render(['label' => '新建售后', 'href' => '#after-sales-create']));
}

echo '<table class="table as-table" data-after-sales-table' . ($model['rows'] === [] ? ' hidden' : '') . '>';
echo '<caption class="sr-only">售后工单列表（按创建时间倒序，游标分页）</caption>';
echo '<thead><tr><th scope="col">售后编号</th><th scope="col">订单</th><th scope="col">供应商</th><th scope="col">类型</th>'
    . '<th scope="col">原因</th><th scope="col">金额</th><th scope="col">已退款</th><th scope="col">状态</th><th scope="col">优先级</th>'
    . '<th scope="col">创建时间</th><th scope="col">操作</th></tr></thead>';
echo '<tbody data-after-sales-body>';
foreach ($model['rows'] as $row) {
    echo '<tr data-after-sales-row tabindex="-1">';
    echo '<td data-label="售后编号"><code>' . CuiHtml::e((string) $row['case_no']) . '</code></td>';
    echo '<td data-label="订单">' . CuiHtml::e((string) ($row['order_no'] !== '' ? $row['order_no'] : '—')) . '</td>';
    echo '<td data-label="供应商">' . CuiHtml::e((string) $row['seller_name']) . '</td>';
    echo '<td data-label="类型">' . CuiHtml::e((string) $row['type_label']) . '</td>';
    echo '<td data-label="原因">' . CuiHtml::e((string) $row['reason_label']) . '</td>';
    echo '<td data-label="金额">' . CuiHtml::e((string) $row['amount_display']) . '</td>';
    echo '<td data-label="已退款">' . CuiHtml::e((string) $row['refunded_display']) . '</td>';
    echo '<td data-label="状态"><span class="badge" data-status="' . CuiHtml::e((string) $row['status']) . '">' . CuiHtml::e((string) $row['status_label']) . '</span></td>';
    echo '<td data-label="优先级">' . CuiHtml::e((string) $row['priority_label']) . '</td>';
    echo '<td data-label="创建时间">' . CuiHtml::e((string) $row['created_at']) . '</td>';
    echo '<td data-label="操作"><a class="link" href="' . CuiHtml::e((string) $row['detail_url']) . '">查看</a></td>';
    echo '</tr>';
}
echo '</tbody></table>';
echo '<div class="as-more">';
if ($model['has_more']) {
    echo '<button class="btn btn-sm" type="button" data-after-sales-more data-next-url="' . CuiHtml::e((string) $model['next_url']) . '">加载更多</button>'
        . '<a class="link" data-after-sales-more-fallback href="' . CuiHtml::e((string) $model['next_url']) . '" hidden>加载更多（无脚本）</a>';
} else {
    echo '<p class="hint" data-after-sales-done>已加载全部 ' . (int) $model['count'] . ' 条售后工单。</p>';
}
echo '</div>';
echo '</section>';

if ($detail !== null) {
    echo '<section class="service-panel as-detail" id="' . CuiHtml::e($model['aria']['detail']) . '" data-after-sales-detail aria-labelledby="after-sales-detail-heading">';
    echo '<div class="section-head"><h2 id="after-sales-detail-heading">售后详情 · ' . CuiHtml::e((string) $detail['case_no']) . '</h2>'
        . '<span><code>' . CuiHtml::e((string) $detail['order_no']) . '</code> · ' . CuiHtml::e((string) $detail['status_label'])
        . ' · ' . CuiHtml::e((string) $detail['amount_display']) . '</span></div>';
    echo '<dl class="as-detail-grid">';
    echo '<div><dt>供应商</dt><dd>' . CuiHtml::e((string) $detail['seller_name']) . '</dd></div>';
    echo '<div><dt>类型</dt><dd>' . CuiHtml::e((string) $detail['type_label']) . '</dd></div>';
    echo '<div><dt>原因</dt><dd>' . CuiHtml::e((string) $detail['reason_label']) . '</dd></div>';
    echo '<div><dt>优先级</dt><dd>' . CuiHtml::e((string) $detail['priority_label']) . '</dd></div>';
    echo '<div><dt>申请金额</dt><dd>' . CuiHtml::e((string) $detail['amount_display']) . '</dd></div>';
    echo '<div><dt>已退款</dt><dd>' . CuiHtml::e((string) $detail['refunded_display']) . '</dd></div>';
    echo '<div><dt>创建时间</dt><dd>' . CuiHtml::e((string) $detail['created_at']) . '</dd></div>';
    echo '<div><dt>退款时间</dt><dd>' . CuiHtml::e((string) ($detail['refunded_at'] !== '' ? $detail['refunded_at'] : '—')) . '</dd></div>';
    echo '</dl>';
    if ((string) $detail['reason'] !== '') {
        echo '<div class="alert" data-after-sales-reason>问题描述：' . CuiHtml::e((string) $detail['reason']) . '</div>';
    }
    if ($detail['available_actions'] !== []) {
        echo '<div class="as-actions" data-after-sales-actions>';
        foreach ($detail['available_actions'] as $action => $label) {
            $variant = in_array($action, ['approve', 'refund'], true) ? 'primary' : 'default';
            echo '<form method="post" action="' . Cui::url('/buyer/after-sales/action') . '" data-after-sales-form="' . CuiHtml::e((string) $action) . '">' . Cui::csrfField()
                . '<input type="hidden" name="case_no" value="' . CuiHtml::e((string) $detail['case_no']) . '">'
                . '<input type="hidden" name="action" value="' . CuiHtml::e((string) $action) . '">';
            if ($action === 'refund') {
                echo '<label class="sr-only" for="as-refund">退款金额</label>'
                    . '<input class="input" id="as-refund" name="refund_amount" type="number" min="0.01" step="0.01" placeholder="退款金额">';
            }
            echo CuiButton::render(['label' => (string) $label, 'type' => 'submit', 'variant' => $variant]) . '</form>';
        }
        echo '</div>';
    }
    echo '<h3>事件时间线</h3>';
    echo '<ol class="as-timeline" data-after-sales-events>';
    if ($detail['events'] === []) {
        echo '<li class="hint">暂无事件</li>';
    }
    foreach ($detail['events'] as $event) {
        echo '<li data-after-sales-event="' . CuiHtml::e((string) $event['event_type']) . '">'
            . '<time datetime="' . CuiHtml::e((string) $event['occurred_at']) . '">' . CuiHtml::e((string) $event['occurred_at']) . '</time>'
            . '<span>' . CuiHtml::e((string) $event['message']) . '</span>'
            . '<em>' . CuiHtml::e((string) ($event['actor'] !== '' ? $event['actor'] : 'system')) . '</em></li>';
    }
    echo '</ol>';
    echo '<a class="link" href="' . Cui::url('/buyer/after-sales') . '">返回售后列表</a>';
    echo '</section>';
}

echo '<section class="service-panel as-create" id="after-sales-create" aria-labelledby="after-sales-create-heading">';
echo '<h2 id="after-sales-create-heading">新建售后</h2>';
echo '<form class="as-form" method="post" action="' . Cui::url('/buyer/after-sales/create') . '" data-after-sales-create-form>';
echo Cui::csrfField();
echo '<div class="field"><label for="as-order">订单编号</label><input class="input" id="as-order" name="order_no" type="text" placeholder="SO-20261126-0001" value="' . CuiHtml::e((string) $model['create']['order_no']) . '"></div>';
echo '<div class="field"><label for="as-create-type">售后类型</label><select class="input" id="as-create-type" name="type">';
foreach ($model['types'] as $code => $label) {
    echo '<option value="' . CuiHtml::e((string) $code) . '"' . ((string) $model['create']['type'] === (string) $code ? ' selected' : '') . '>' . CuiHtml::e((string) $label) . '</option>';
}
echo '</select></div>';
echo '<div class="field"><label for="as-reason-code">原因</label><select class="input" id="as-reason-code" name="reason_code">';
foreach ($model['reasons'] as $code => $label) {
    echo '<option value="' . CuiHtml::e((string) $code) . '"' . ((string) $model['create']['reason_code'] === (string) $code ? ' selected' : '') . '>' . CuiHtml::e((string) $label) . '</option>';
}
echo '</select></div>';
echo '<div class="field"><label for="as-priority">优先级</label><select class="input" id="as-priority" name="priority">';
foreach ($model['priorities'] as $code => $label) {
    echo '<option value="' . CuiHtml::e((string) $code) . '">' . CuiHtml::e((string) $label) . '</option>';
}
echo '</select></div>';
echo '<div class="field"><label for="as-qty">数量</label><input class="input" id="as-qty" name="qty" type="number" min="0.0001" step="0.0001" value="1" required></div>';
echo '<div class="field"><label for="as-amount">申请金额（元）</label><input class="input" id="as-amount" name="amount" type="number" min="0.01" step="0.01" required></div>';
echo '<div class="field"><label for="as-reason">问题描述</label><textarea class="input" id="as-reason" name="reason" rows="2"></textarea></div>';
echo '<div class="as-form-actions">' . CuiButton::render(['label' => '提交售后', 'type' => 'submit', 'variant' => 'primary']) . '</div>';
echo '</form>';
echo '</section>';
