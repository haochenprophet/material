<?php
declare(strict_types=1);
/**
 * M05 信用与账期（/finance/credit，需 settlement.view）。
 * 信用账户列表 + 状态/风险筛选 + 账龄分桶 + 详情（额度/账期/事件） + 开户/冻结/解冻/还款/调额动作；四态齐备。
 * 数据来自 CreditAccountService；前端由 trade.js 渐进增强（Tab 键盘、n 开户、f 冻结、u 解冻、r 还款、l 调额、异步动作），
 * 无脚本时全部退化为表单提交。
 */
/** @var array<string,mixed> $model */
$model = $model ?? CreditAccountPageData::build(CreditAccountPageData::demoDashboard());
$layout = $model['layout'];
$detail = $model['detail'];
$notice = Cui::flash('credit_notice');
$errorFlash = Cui::flash('credit_error');

echo CuiBreadcrumb::render([
    ['label' => '首页', 'href' => '/'],
    ['label' => '运营财务', 'href' => '/finance'],
    ['label' => '信用与账期'],
]);
echo CuiPageHeader::render([
    'title' => '信用与账期',
    'subtitle' => '开户 → 授信额度 → 账期 → 逾期/冻结 → 还款 → 关闭；额度与账龄全程留痕。',
    'actions' => [
        CuiButton::render(['label' => '开通信用账户', 'variant' => 'primary', 'icon' => 'plus', 'href' => '#credit-create']),
        CuiButton::render(['label' => '结算分账', 'icon' => 'list', 'href' => '/finance/settlements']),
    ],
]);

if ($notice !== null && $notice !== '') {
    echo '<div class="alert" data-credit-notice role="status">' . CuiHtml::e($notice) . '</div>';
}
if ($errorFlash !== null && $errorFlash !== '') {
    echo '<div class="alert alert-warn" data-credit-form-error role="alert">' . CuiHtml::e($errorFlash) . '</div>';
}

echo '<div class="kpis" data-credit-kpis>';
foreach ($model['kpis'] as $kpi) {
    echo '<div class="kpi" data-kpi="' . CuiHtml::e((string) $kpi['key']) . '"><b>' . CuiHtml::e((string) $kpi['value']) . '</b>'
        . '<span>' . CuiHtml::e((string) $kpi['label']) . '</span><em>' . CuiHtml::e((string) $kpi['hint']) . '</em></div>';
}
echo '</div>';

if (is_array($model['aging'])) {
    echo '<section class="service-panel cr-aging" data-credit-aging aria-labelledby="credit-aging-heading">';
    echo '<div class="section-head"><h2 id="credit-aging-heading">账龄分析</h2><span>数据源：<code>' . CuiHtml::e((string) ($model['aging']['source'] ?? 'repository')) . '</code></span></div>';
    echo '<dl class="cr-aging-grid">';
    foreach ((array) ($model['aging']['buckets'] ?? []) as $key => $bucket) {
        echo '<div><dt>' . CuiHtml::e((string) ($bucket['label'] ?? $key)) . '</dt><dd>' . (int) ($bucket['accounts'] ?? 0) . ' 户 · ¥'
            . number_format((float) ($bucket['used'] ?? 0), 2) . '</dd></div>';
    }
    echo '</dl></section>';
}

echo '<section class="service-panel cr-panel" id="' . CuiHtml::e($model['aria']['section']) . '" data-credit'
    . ' data-credit-state="' . CuiHtml::e($model['state']) . '"'
    . ' data-credit-rows-endpoint="' . CuiHtml::e((string) $model['endpoints']['rows']) . '"'
    . ' data-credit-summary-endpoint="' . CuiHtml::e((string) $model['endpoints']['summary']) . '"'
    . ' aria-labelledby="credit-heading">';
echo '<div class="section-head"><h2 id="credit-heading">信用账户</h2><span>数据源：<code>' . CuiHtml::e($model['source']) . '</code>'
    . ' · 更新于 <time data-credit-updated datetime="' . CuiHtml::e($model['generated_at']) . '">' . CuiHtml::e($model['generated_at']) . '</time></span></div>';

echo '<div class="cr-tabs" role="tablist" id="' . CuiHtml::e($model['aria']['tablist']) . '" aria-label="按状态筛选信用账户" data-credit-tabs>';
foreach ($model['tabs'] as $index => $tab) {
    echo '<a class="cr-tab' . ($tab['active'] ? ' is-active' : '') . '" role="tab" id="credit-tab-' . CuiHtml::e((string) $tab['status']) . '"'
        . ' data-credit-status-tab data-status="' . CuiHtml::e((string) $tab['status']) . '"'
        . ' aria-selected="' . ($tab['active'] ? 'true' : 'false') . '"'
        . ' tabindex="' . ($tab['active'] || ($index === 0 && $model['filters']['status'] === '') ? '0' : '-1') . '"'
        . ' href="' . CuiHtml::e((string) $tab['href']) . '">' . CuiHtml::e((string) $tab['label'])
        . '<span class="cr-tab-count">' . (int) $tab['count'] . '</span></a>';
}
echo '</div>';

echo '<div class="cr-toolbar">';
echo '<form class="filter-bar" data-credit-filter role="search" method="get" action="' . Cui::url('/finance/credit') . '">';
echo '<label class="sr-only" for="cr-q">搜索账户编号、买家或企业</label>';
echo '<input class="input" id="cr-q" type="search" name="q" value="' . CuiHtml::e($model['filters']['q']) . '" placeholder="搜索账户编号 / 买家 / 企业" autocomplete="off">';
echo '<label class="sr-only" for="cr-risk">按风险等级筛选</label>';
echo '<select class="input" id="cr-risk" name="risk_level"><option value="">全部风险</option>';
foreach ($model['risks'] as $code => $label) {
    echo '<option value="' . CuiHtml::e((string) $code) . '"' . ($model['filters']['risk_level'] === (string) $code ? ' selected' : '') . '>' . CuiHtml::e((string) $label) . '</option>';
}
echo '</select>';
if ($model['filters']['status'] !== '') {
    echo '<input type="hidden" name="status" value="' . CuiHtml::e((string) $model['filters']['status']) . '">';
}
echo CuiButton::render(['label' => '筛选', 'type' => 'submit']);
echo '</form>';
echo '<div class="cr-toolbar-actions">'
    . '<button class="btn btn-sm" type="button" data-credit-refresh>刷新</button>'
    . '<a class="link" href="#credit-create" data-credit-create-jump>开通账户</a>'
    . '</div>';
echo '<p class="sr-only" id="' . CuiHtml::e($model['aria']['live']) . '" data-credit-live aria-live="polite" aria-atomic="true"></p>';
echo '</div>';

echo '<section id="' . CuiHtml::e($model['aria']['list']) . '" class="cr-results" data-credit-results aria-busy="' . CuiHtml::e($model['aria']['busy']) . '"'
    . ' style="min-height:' . (int) $layout['reserved_height_px'] . 'px">';
echo '<div class="cr-skeleton" data-credit-skeleton aria-hidden="true"' . ($model['loading'] ? '' : ' hidden') . '>';
for ($i = 0; $i < 3; $i++) {
    echo '<div class="cr-skeleton-row"></div>';
}
echo '</div>';

if ($model['error'] !== null) {
    echo '<div class="alert alert-warn" data-credit-error role="alert">' . CuiHtml::e((string) $model['error'])
        . ' <a class="link" href="' . Cui::url('/finance/credit') . '">重试</a></div>';
}
if ($model['state'] === CreditAccountPageData::STATE_EMPTY) {
    echo CuiEmpty::render('暂无信用账户', (string) $model['notice_text'], CuiButton::render(['label' => '开通账户', 'href' => '#credit-create']));
}

echo '<table class="table cr-table" data-credit-table' . ($model['rows'] === [] ? ' hidden' : '') . '>';
echo '<caption class="sr-only">信用账户列表（按创建时间倒序，游标分页）</caption>';
echo '<thead><tr><th scope="col">账户编号</th><th scope="col">买家/企业</th><th scope="col">授信额度</th><th scope="col">已用额度</th>'
    . '<th scope="col">可用额度</th><th scope="col">账期</th><th scope="col">状态</th><th scope="col">风险</th><th scope="col">信用分</th>'
    . '<th scope="col">创建时间</th><th scope="col">操作</th></tr></thead>';
echo '<tbody data-credit-body>';
foreach ($model['rows'] as $row) {
    echo '<tr data-credit-row tabindex="-1">';
    echo '<td data-label="账户编号"><code>' . CuiHtml::e((string) $row['account_no']) . '</code></td>';
    echo '<td data-label="买家/企业">' . CuiHtml::e((string) $row['buyer_name']) . '<br><small>' . CuiHtml::e((string) $row['org_name']) . '</small></td>';
    echo '<td data-label="授信额度">' . CuiHtml::e((string) $row['limit_display']) . '</td>';
    echo '<td data-label="已用额度">' . CuiHtml::e((string) $row['used_display']) . '</td>';
    echo '<td data-label="可用额度">' . CuiHtml::e((string) $row['available_display']) . '</td>';
    echo '<td data-label="账期">' . (int) $row['due_days'] . ' 天</td>';
    echo '<td data-label="状态"><span class="badge" data-status="' . CuiHtml::e((string) $row['status']) . '">' . CuiHtml::e((string) $row['status_label']) . '</span></td>';
    echo '<td data-label="风险">' . CuiHtml::e((string) $row['risk_label']) . '</td>';
    echo '<td data-label="信用分">' . (int) $row['score'] . '</td>';
    echo '<td data-label="创建时间">' . CuiHtml::e((string) $row['created_at']) . '</td>';
    echo '<td data-label="操作"><a class="link" href="' . CuiHtml::e((string) $row['detail_url']) . '">查看</a></td>';
    echo '</tr>';
}
echo '</tbody></table>';
echo '<div class="cr-more">';
if ($model['has_more']) {
    echo '<button class="btn btn-sm" type="button" data-credit-more data-next-url="' . CuiHtml::e((string) $model['next_url']) . '">加载更多</button>'
        . '<a class="link" data-credit-more-fallback href="' . CuiHtml::e((string) $model['next_url']) . '" hidden>加载更多（无脚本）</a>';
} else {
    echo '<p class="hint" data-credit-done>已加载全部 ' . (int) $model['count'] . ' 个信用账户。</p>';
}
echo '</div>';
echo '</section>';

if ($detail !== null) {
    echo '<section class="service-panel cr-detail" id="' . CuiHtml::e($model['aria']['detail']) . '" data-credit-detail aria-labelledby="credit-detail-heading">';
    echo '<div class="section-head"><h2 id="credit-detail-heading">信用详情 · ' . CuiHtml::e((string) $detail['account_no']) . '</h2>'
        . '<span><code>' . CuiHtml::e((string) $detail['account_no']) . '</code> · ' . CuiHtml::e((string) $detail['status_label'])
        . ' · ' . CuiHtml::e((string) $detail['available_display']) . '</span></div>';
    echo '<dl class="cr-detail-grid">';
    echo '<div><dt>买家</dt><dd>' . CuiHtml::e((string) $detail['buyer_name']) . '</dd></div>';
    echo '<div><dt>企业</dt><dd>' . CuiHtml::e((string) $detail['org_name']) . '</dd></div>';
    echo '<div><dt>授信额度</dt><dd>' . CuiHtml::e((string) $detail['limit_display']) . '</dd></div>';
    echo '<div><dt>已用额度</dt><dd>' . CuiHtml::e((string) $detail['used_display']) . '</dd></div>';
    echo '<div><dt>可用额度</dt><dd>' . CuiHtml::e((string) $detail['available_display']) . '</dd></div>';
    echo '<div><dt>账期</dt><dd>' . (int) $detail['due_days'] . ' 天</dd></div>';
    echo '<div><dt>风险</dt><dd>' . CuiHtml::e((string) $detail['risk_label']) . '</dd></div>';
    echo '<div><dt>信用分</dt><dd>' . (int) $detail['score'] . '</dd></div>';
    echo '<div><dt>创建时间</dt><dd>' . CuiHtml::e((string) $detail['created_at']) . '</dd></div>';
    echo '<div><dt>最近还款</dt><dd>' . CuiHtml::e((string) ($detail['last_repay_at'] !== '' ? $detail['last_repay_at'] : '—')) . '</dd></div>';
    echo '</dl>';
    if ($detail['available_actions'] !== []) {
        echo '<div class="cr-actions" data-credit-actions>';
        foreach ($detail['available_actions'] as $action => $label) {
            $variant = in_array($action, ['repay'], true) ? 'primary' : 'default';
            echo '<form method="post" action="' . Cui::url('/finance/credit/action') . '" data-credit-form="' . CuiHtml::e((string) $action) . '">' . Cui::csrfField()
                . '<input type="hidden" name="account_no" value="' . CuiHtml::e((string) $detail['account_no']) . '">'
                . '<input type="hidden" name="action" value="' . CuiHtml::e((string) $action) . '">';
            if ($action === 'repay') {
                echo '<label class="sr-only" for="cr-repay">还款金额</label>'
                    . '<input class="input" id="cr-repay" name="amount" type="number" min="0.01" step="0.01" placeholder="还款金额">';
            }
            echo CuiButton::render(['label' => (string) $label, 'type' => 'submit', 'variant' => $variant]) . '</form>';
        }
        echo '</div>';
        echo '<form class="cr-inline-form" method="post" action="' . Cui::url('/finance/credit/adjust-limit') . '" data-credit-adjust-form>' . Cui::csrfField()
            . '<input type="hidden" name="account_no" value="' . CuiHtml::e((string) $detail['account_no']) . '">'
            . '<label for="cr-limit">调整授信额度（元）</label>'
            . '<input class="input" id="cr-limit" name="credit_limit" type="number" min="0.01" step="0.01" required>'
            . CuiButton::render(['label' => '提交调额', 'type' => 'submit']) . '</form>';
    }
    echo '<h3>事件时间线</h3>';
    echo '<ol class="cr-timeline" data-credit-events>';
    if ($detail['events'] === []) {
        echo '<li class="hint">暂无事件</li>';
    }
    foreach ($detail['events'] as $event) {
        echo '<li data-credit-event="' . CuiHtml::e((string) $event['event_type']) . '">'
            . '<time datetime="' . CuiHtml::e((string) $event['occurred_at']) . '">' . CuiHtml::e((string) $event['occurred_at']) . '</time>'
            . '<span>' . CuiHtml::e((string) $event['message']) . '</span>'
            . '<em>' . CuiHtml::e((string) $event['amount_display']) . ' · ' . CuiHtml::e((string) ($event['actor'] !== '' ? $event['actor'] : 'system')) . '</em></li>';
    }
    echo '</ol>';
    echo '<a class="link" href="' . Cui::url('/finance/credit') . '">返回信用列表</a>';
    echo '</section>';
}

echo '<section class="service-panel cr-create" id="credit-create" aria-labelledby="credit-create-heading">';
echo '<h2 id="credit-create-heading">开通信用账户</h2>';
echo '<form class="cr-form" method="post" action="' . Cui::url('/finance/credit/create') . '" data-credit-create-form>';
echo Cui::csrfField();
echo '<div class="field"><label for="cr-buyer">买家名称</label><input class="input" id="cr-buyer" name="buyer_name" type="text" required value="' . CuiHtml::e((string) $model['create']['buyer_name']) . '"></div>';
echo '<div class="field"><label for="cr-org">企业名称</label><input class="input" id="cr-org" name="org_name" type="text" value="' . CuiHtml::e((string) $model['create']['org_name']) . '"></div>';
echo '<div class="field"><label for="cr-limit-create">授信额度（元）</label><input class="input" id="cr-limit-create" name="credit_limit" type="number" min="0.01" step="0.01" required></div>';
echo '<div class="field"><label for="cr-used">已用额度（元，可选）</label><input class="input" id="cr-used" name="used_amount" type="number" min="0" step="0.01"></div>';
echo '<div class="field"><label for="cr-days">账期天数</label><input class="input" id="cr-days" name="due_days" type="number" min="0" max="365" value="30"></div>';
echo '<div class="field"><label for="cr-create-risk">风险等级</label><select class="input" id="cr-create-risk" name="risk_level">';
foreach ($model['risks'] as $code => $label) {
    echo '<option value="' . CuiHtml::e((string) $code) . '">' . CuiHtml::e((string) $label) . '</option>';
}
echo '</select></div>';
echo '<div class="field"><label for="cr-score">信用分</label><input class="input" id="cr-score" name="score" type="number" min="300" max="950" value="700"></div>';
echo '<div class="cr-form-actions">' . CuiButton::render(['label' => '开通账户', 'type' => 'submit', 'variant' => 'primary']) . '</div>';
echo '</form>';
echo '</section>';
