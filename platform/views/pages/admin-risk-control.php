<?php
declare(strict_types=1);
/**
 * 交易风控（/admin/risk-control，需 admin.view）。
 * 风控事件列表 + 状态/决策筛选 + 规则启停 + 详情（风险分/命中规则/事件） + 评估/复核/放行/拦截/关闭动作；四态齐备。
 * 数据来自 TradeRiskService；前端由 trade.js 渐进增强（Tab 键盘、v 复核、a 放行、b 拦截、异步动作），
 * 无脚本时全部退化为表单提交；拦截黑名单通知为 dry-run。
 */
/** @var array<string,mixed> $model */
$model = $model ?? TradeRiskPageData::build(TradeRiskPageData::demoDashboard());
$layout = $model['layout'];
$detail = $model['detail'];
$notice = Cui::flash('risk_notice');
$errorFlash = Cui::flash('risk_error');

echo CuiBreadcrumb::render([
    ['label' => '首页', 'href' => '/'],
    ['label' => '运营后台', 'href' => '/admin/orders'],
    ['label' => '交易风控'],
]);
echo CuiPageHeader::render([
    'title' => '交易风控',
    'subtitle' => '评估 → 复核 → 放行/拦截 → 关闭；风险分与命中规则全程留痕，黑名单通知 dry-run。',
    'actions' => [
        CuiButton::render(['label' => '发起评估', 'variant' => 'primary', 'icon' => 'plus', 'href' => '#risk-evaluate']),
        CuiButton::render(['label' => '问题反馈', 'href' => '/issues/new?source_channel=api&source_ref_type=risk&title=' . rawurlencode('风控问题')]), CuiButton::render(['label' => '发布流水线', 'icon' => 'list', 'href' => '/admin/release-pipeline']),
    ],
]);

if ($notice !== null && $notice !== '') {
    echo '<div class="alert" data-risk-notice role="status">' . CuiHtml::e($notice) . '</div>';
}
if ($errorFlash !== null && $errorFlash !== '') {
    echo '<div class="alert alert-warn" data-risk-form-error role="alert">' . CuiHtml::e($errorFlash) . '</div>';
}
echo '<p class="hint" data-risk-dry-run>' . CuiHtml::e((string) $model['dry_run_notice']) . '</p>';

echo '<div class="kpis" data-risk-kpis>';
foreach ($model['kpis'] as $kpi) {
    echo '<div class="kpi" data-kpi="' . CuiHtml::e((string) $kpi['key']) . '"><b>' . CuiHtml::e((string) $kpi['value']) . '</b>'
        . '<span>' . CuiHtml::e((string) $kpi['label']) . '</span><em>' . CuiHtml::e((string) $kpi['hint']) . '</em></div>';
}
echo '</div>';

if (is_array($model['rules'])) {
    echo '<section class="service-panel rk-rules" data-risk-rules aria-labelledby="risk-rules-heading">';
    echo '<div class="section-head"><h2 id="risk-rules-heading">风控规则</h2><span>数据源：<code>' . CuiHtml::e((string) ($model['rules']['source'] ?? 'default')) . '</code></span></div>';
    echo '<table class="table rk-rule-table"><caption class="sr-only">风控规则与启停状态</caption>';
    echo '<thead><tr><th scope="col">规则键</th><th scope="col">名称</th><th scope="col">阈值</th><th scope="col">权重</th><th scope="col">状态</th><th scope="col">说明</th><th scope="col">操作</th></tr></thead><tbody>';
    foreach ((array) ($model['rules']['items'] ?? []) as $rule) {
        echo '<tr data-risk-rule="' . CuiHtml::e((string) $rule['rule_key']) . '">';
        echo '<td data-label="规则键"><code>' . CuiHtml::e((string) $rule['rule_key']) . '</code></td>';
        echo '<td data-label="名称">' . CuiHtml::e((string) $rule['name']) . '</td>';
        echo '<td data-label="阈值">' . (float) $rule['threshold'] > 0 ? '¥' . number_format((float) $rule['threshold'], 2) : '—';
        echo '</td>';
        echo '<td data-label="权重">' . (int) $rule['weight'] . '</td>';
        echo '<td data-label="状态"><span class="badge" data-status="' . CuiHtml::e((string) $rule['status']) . '">' . CuiHtml::e((string) $rule['status_label']) . '</span></td>';
        echo '<td data-label="说明">' . CuiHtml::e((string) $rule['description']) . '</td>';
        echo '<td data-label="操作"><form method="post" action="' . Cui::url('/admin/risk-control/rule') . '" data-risk-rule-form>' . Cui::csrfField()
            . '<input type="hidden" name="rule_key" value="' . CuiHtml::e((string) $rule['rule_key']) . '">'
            . '<input type="hidden" name="enabled" value="' . ((string) $rule['status'] === 'active' ? '0' : '1') . '">'
            . CuiButton::render(['label' => (string) $rule['status'] === 'active' ? '停用' : '启用', 'type' => 'submit', 'size' => 'sm']) . '</form></td>';
        echo '</tr>';
    }
    echo '</tbody></table></section>';
}

echo '<section class="service-panel rk-panel" id="' . CuiHtml::e($model['aria']['section']) . '" data-risk'
    . ' data-risk-state="' . CuiHtml::e($model['state']) . '"'
    . ' data-risk-rows-endpoint="' . CuiHtml::e((string) $model['endpoints']['rows']) . '"'
    . ' data-risk-summary-endpoint="' . CuiHtml::e((string) $model['endpoints']['summary']) . '"'
    . ' aria-labelledby="risk-heading">';
echo '<div class="section-head"><h2 id="risk-heading">风控事件</h2><span>数据源：<code>' . CuiHtml::e($model['source']) . '</code>'
    . ' · 更新于 <time data-risk-updated datetime="' . CuiHtml::e($model['generated_at']) . '">' . CuiHtml::e($model['generated_at']) . '</time></span></div>';

echo '<div class="rk-tabs" role="tablist" id="' . CuiHtml::e($model['aria']['tablist']) . '" aria-label="按状态筛选风控事件" data-risk-tabs>';
foreach ($model['tabs'] as $index => $tab) {
    echo '<a class="rk-tab' . ($tab['active'] ? ' is-active' : '') . '" role="tab" id="risk-tab-' . CuiHtml::e((string) $tab['status']) . '"'
        . ' data-risk-status-tab data-status="' . CuiHtml::e((string) $tab['status']) . '"'
        . ' aria-selected="' . ($tab['active'] ? 'true' : 'false') . '"'
        . ' tabindex="' . ($tab['active'] || ($index === 0 && $model['filters']['status'] === '') ? '0' : '-1') . '"'
        . ' href="' . CuiHtml::e((string) $tab['href']) . '">' . CuiHtml::e((string) $tab['label'])
        . '<span class="rk-tab-count">' . (int) $tab['count'] . '</span></a>';
}
echo '</div>';

echo '<div class="rk-toolbar">';
echo '<form class="filter-bar" data-risk-filter role="search" method="get" action="' . Cui::url('/admin/risk-control') . '">';
echo '<label class="sr-only" for="rk-q">搜索事件编号、订单或买家</label>';
echo '<input class="input" id="rk-q" type="search" name="q" value="' . CuiHtml::e($model['filters']['q']) . '" placeholder="搜索事件编号 / 订单 / 买家" autocomplete="off">';
echo '<label class="sr-only" for="rk-decision">按决策筛选</label>';
echo '<select class="input" id="rk-decision" name="decision"><option value="">全部决策</option>';
foreach ($model['decisions'] as $code => $label) {
    echo '<option value="' . CuiHtml::e((string) $code) . '"' . ($model['filters']['decision'] === (string) $code ? ' selected' : '') . '>' . CuiHtml::e((string) $label) . '</option>';
}
echo '</select>';
if ($model['filters']['status'] !== '') {
    echo '<input type="hidden" name="status" value="' . CuiHtml::e((string) $model['filters']['status']) . '">';
}
echo CuiButton::render(['label' => '筛选', 'type' => 'submit']);
echo '</form>';
echo '<div class="rk-toolbar-actions">'
    . '<button class="btn btn-sm" type="button" data-risk-refresh>刷新</button>'
    . '<a class="link" href="#risk-evaluate" data-risk-evaluate-jump>发起评估</a>'
    . '</div>';
echo '<p class="sr-only" id="' . CuiHtml::e($model['aria']['live']) . '" data-risk-live aria-live="polite" aria-atomic="true"></p>';
echo '</div>';

echo '<section id="' . CuiHtml::e($model['aria']['list']) . '" class="rk-results" data-risk-results aria-busy="' . CuiHtml::e($model['aria']['busy']) . '"'
    . ' style="min-height:' . (int) $layout['reserved_height_px'] . 'px">';
echo '<div class="rk-skeleton" data-risk-skeleton aria-hidden="true"' . ($model['loading'] ? '' : ' hidden') . '>';
for ($i = 0; $i < 3; $i++) {
    echo '<div class="rk-skeleton-row"></div>';
}
echo '</div>';

if ($model['error'] !== null) {
    echo '<div class="alert alert-warn" data-risk-error role="alert">' . CuiHtml::e((string) $model['error'])
        . ' <a class="link" href="' . Cui::url('/admin/risk-control') . '">重试</a></div>';
}
if ($model['state'] === TradeRiskPageData::STATE_EMPTY) {
    echo CuiEmpty::render('暂无风控事件', (string) $model['notice_text'], CuiButton::render(['label' => '发起评估', 'href' => '#risk-evaluate']));
}

echo '<table class="table rk-table" data-risk-table' . ($model['rows'] === [] ? ' hidden' : '') . '>';
echo '<caption class="sr-only">风控事件列表（按创建时间倒序，游标分页）</caption>';
echo '<thead><tr><th scope="col">事件编号</th><th scope="col">订单</th><th scope="col">买家</th><th scope="col">渠道</th>'
    . '<th scope="col">金额</th><th scope="col">风险分</th><th scope="col">风险</th><th scope="col">决策</th><th scope="col">状态</th>'
    . '<th scope="col">命中规则</th><th scope="col">创建时间</th><th scope="col">操作</th></tr></thead>';
echo '<tbody data-risk-body>';
foreach ($model['rows'] as $row) {
    echo '<tr data-risk-row tabindex="-1">';
    echo '<td data-label="事件编号"><code>' . CuiHtml::e((string) $row['event_no']) . '</code></td>';
    echo '<td data-label="订单">' . CuiHtml::e((string) ($row['order_no'] !== '' ? $row['order_no'] : '—')) . '</td>';
    echo '<td data-label="买家">' . CuiHtml::e((string) $row['buyer_name']) . '</td>';
    echo '<td data-label="渠道">' . CuiHtml::e((string) $row['channel_label']) . '</td>';
    echo '<td data-label="金额">' . CuiHtml::e((string) $row['amount_display']) . '</td>';
    echo '<td data-label="风险分">' . (int) $row['score'] . '</td>';
    echo '<td data-label="风险">' . CuiHtml::e((string) $row['risk_label']) . '</td>';
    echo '<td data-label="决策">' . CuiHtml::e((string) $row['decision_label']) . '</td>';
    echo '<td data-label="状态"><span class="badge" data-status="' . CuiHtml::e((string) $row['status']) . '">' . CuiHtml::e((string) $row['status_label']) . '</span></td>';
    echo '<td data-label="命中规则">' . CuiHtml::e((string) ($row['rule_hits'] !== '' ? $row['rule_hits'] : '—')) . '</td>';
    echo '<td data-label="创建时间">' . CuiHtml::e((string) $row['created_at']) . '</td>';
    echo '<td data-label="操作"><a class="link" href="' . CuiHtml::e((string) $row['detail_url']) . '">查看</a></td>';
    echo '</tr>';
}
echo '</tbody></table>';
echo '<div class="rk-more">';
if ($model['has_more']) {
    echo '<button class="btn btn-sm" type="button" data-risk-more data-next-url="' . CuiHtml::e((string) $model['next_url']) . '">加载更多</button>'
        . '<a class="link" data-risk-more-fallback href="' . CuiHtml::e((string) $model['next_url']) . '" hidden>加载更多（无脚本）</a>';
} else {
    echo '<p class="hint" data-risk-done>已加载全部 ' . (int) $model['count'] . ' 条风控事件。</p>';
}
echo '</div>';
echo '</section>';

if ($detail !== null) {
    echo '<section class="service-panel rk-detail" id="' . CuiHtml::e($model['aria']['detail']) . '" data-risk-detail aria-labelledby="risk-detail-heading">';
    echo '<div class="section-head"><h2 id="risk-detail-heading">风控详情 · ' . CuiHtml::e((string) $detail['event_no']) . '</h2>'
        . '<span><code>' . CuiHtml::e((string) $detail['event_no']) . '</code> · ' . CuiHtml::e((string) $detail['status_label'])
        . ' · 风险分 ' . (int) $detail['score'] . '</span></div>';
    echo '<dl class="rk-detail-grid">';
    echo '<div><dt>订单</dt><dd>' . CuiHtml::e((string) ($detail['order_no'] !== '' ? $detail['order_no'] : '—')) . '</dd></div>';
    echo '<div><dt>买家</dt><dd>' . CuiHtml::e((string) $detail['buyer_name']) . '</dd></div>';
    echo '<div><dt>渠道</dt><dd>' . CuiHtml::e((string) $detail['channel_label']) . '</dd></div>';
    echo '<div><dt>金额</dt><dd>' . CuiHtml::e((string) $detail['amount_display']) . '</dd></div>';
    echo '<div><dt>风险等级</dt><dd>' . CuiHtml::e((string) $detail['risk_label']) . '</dd></div>';
    echo '<div><dt>决策</dt><dd>' . CuiHtml::e((string) $detail['decision_label']) . '</dd></div>';
    echo '<div><dt>创建时间</dt><dd>' . CuiHtml::e((string) $detail['created_at']) . '</dd></div>';
    echo '<div><dt>拦截时间</dt><dd>' . CuiHtml::e((string) ($detail['blocked_at'] !== '' ? $detail['blocked_at'] : '—')) . '</dd></div>';
    echo '</dl>';
    $riskTimeline = [];
    if ($detail['created_at'] !== '') {
        $riskTimeline[] = ['at' => $detail['created_at'], 'title' => '风险事件创建 · ' . $detail['decision_label'], 'type' => '风控', 'tone' => 'info', 'description' => $detail['reason'], 'meta' => ['风险分 ' . $detail['score'], '命中 ' . count($detail['rule_hits']) . ' 条规则']];
    }
    if ($detail['reviewed_at'] !== '') {
        $riskTimeline[] = ['at' => $detail['reviewed_at'], 'title' => '人工复核', 'type' => '风控', 'tone' => 'warn', 'meta' => [$detail['status_label']]];
    }
    if ($detail['blocked_at'] !== '') {
        $riskTimeline[] = ['at' => $detail['blocked_at'], 'title' => '拦截', 'type' => '风控', 'tone' => 'danger', 'description' => '订单/交易进入拦截状态'];
    }
    if ($detail['released_at'] !== '') {
        $riskTimeline[] = ['at' => $detail['released_at'], 'title' => '放行', 'type' => '风控', 'tone' => 'ok', 'description' => '复核通过，恢复交易'];
    }
    if ($riskTimeline !== []) {
        usort($riskTimeline, static fn (array $a, array $b): int => strtotime($a['at']) <=> strtotime($b['at']));
        echo CuiTimeline::render($riskTimeline, ['label' => '风控事件时间线', 'order' => 'asc', 'density' => 'compact', 'searchable' => true]);
    }
    if ($detail['reason'] !== '') {
        echo '<div class="alert" data-risk-reason>原因摘要：' . CuiHtml::e((string) $detail['reason']) . '</div>';
    }
    echo '<h3>命中规则</h3>';
    echo '<ul class="rk-hits" data-risk-hits>';
    if ($detail['rule_hits'] === []) {
        echo '<li class="hint">未命中风险规则</li>';
    }
    foreach ($detail['rule_hits'] as $hit) {
        echo '<li><code>' . CuiHtml::e((string) $hit) . '</code></li>';
    }
    echo '</ul>';
    if ($detail['available_actions'] !== []) {
        echo '<div class="rk-actions" data-risk-actions>';
        foreach ($detail['available_actions'] as $action => $label) {
            $variant = in_array($action, ['release', 'block'], true) ? 'primary' : 'default';
            echo '<form method="post" action="' . Cui::url('/admin/risk-control/action') . '" data-risk-form="' . CuiHtml::e((string) $action) . '">' . Cui::csrfField()
                . '<input type="hidden" name="event_no" value="' . CuiHtml::e((string) $detail['event_no']) . '">'
                . '<input type="hidden" name="action" value="' . CuiHtml::e((string) $action) . '">'
                . CuiButton::render(['label' => (string) $label, 'type' => 'submit', 'variant' => $variant]) . '</form>';
        }
        echo '</div>';
    }
    echo '<a class="link" href="' . Cui::url('/admin/risk-control') . '">返回风控列表</a>';
    echo '</section>';
}

echo '<section class="service-panel rk-evaluate" id="risk-evaluate" aria-labelledby="risk-evaluate-heading">';
echo '<h2 id="risk-evaluate-heading">发起风控评估</h2>';
echo '<form class="rk-form" method="post" action="' . Cui::url('/admin/risk-control/evaluate') . '" data-risk-evaluate-form>';
echo Cui::csrfField();
echo '<div class="field"><label for="rk-amount">交易金额（元）</label><input class="input" id="rk-amount" name="amount" type="number" min="0.01" step="0.01" required></div>';
echo '<div class="field"><label for="rk-order">订单编号（可选）</label><input class="input" id="rk-order" name="order_no" type="text" placeholder="SO-20261126-0001"></div>';
echo '<div class="field"><label for="rk-buyer">买家名称</label><input class="input" id="rk-buyer" name="buyer_name" type="text"></div>';
echo '<div class="field"><label for="rk-channel">交易渠道</label><select class="input" id="rk-channel" name="channel">';
foreach ($model['channels'] as $code => $label) {
    echo '<option value="' . CuiHtml::e((string) $code) . '">' . CuiHtml::e((string) $label) . '</option>';
}
echo '</select></div>';
echo '<div class="field"><label for="rk-dedupe">幂等键（可选）</label><input class="input" id="rk-dedupe" name="dedupe_key" type="text" placeholder="order-20261126-0001-risk"></div>';
echo '<div class="rk-form-actions">' . CuiButton::render(['label' => '评估风险', 'type' => 'submit', 'variant' => 'primary']) . '</div>';
echo '</form>';
echo '</section>';
