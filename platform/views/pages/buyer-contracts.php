<?php
declare(strict_types=1);
/**
 * M05 合同（/buyer/contracts，需 quote.create）。
 * 合同列表 + 状态筛选 + 详情（金额/签署方式/来源/事件） + 新建/签署/生效/终止/取消动作；四态齐备。
 * 数据来自 ContractService；前端由 app.js 渐进增强（Tab 键盘切换、n 新建、s 提交签署、异步动作），
 * 无脚本时全部退化为表单提交。
 */
/** @var array<string,mixed> $model */
$model = $model ?? ContractPageData::build(ContractPageData::demoDashboard());
$layout = $model['layout'];
$detail = $model['detail'];
$notice = Cui::flash('contract_notice');
$errorFlash = Cui::flash('contract_error');

echo CuiBreadcrumb::render([
    ['label' => '首页', 'href' => '/'],
    ['label' => '买家中心', 'href' => '/account'],
    ['label' => '合同'],
]);
echo CuiPageHeader::render([
    'title' => '合同',
    'subtitle' => '合同起草 → 提交签署 → 签署 → 生效 → 完成/终止；金额、签署方式与事件全程留痕。',
    'actions' => [
        CuiButton::render(['label' => '新建合同', 'variant' => 'primary', 'icon' => 'plus', 'href' => '#contract-create']),
        CuiButton::render(['label' => '订单', 'icon' => 'list', 'href' => '/buyer/orders']),
    ],
]);

if ($notice !== null && $notice !== '') {
    echo '<div class="alert" data-contract-notice role="status">' . CuiHtml::e($notice) . '</div>';
}
if ($errorFlash !== null && $errorFlash !== '') {
    echo '<div class="alert alert-warn" data-contract-form-error role="alert">' . CuiHtml::e($errorFlash) . '</div>';
}

echo '<div class="kpis" data-contract-kpis>';
foreach ($model['kpis'] as $kpi) {
    echo '<div class="kpi" data-kpi="' . CuiHtml::e((string) $kpi['key']) . '"><b>' . CuiHtml::e((string) $kpi['value']) . '</b>'
        . '<span>' . CuiHtml::e((string) $kpi['label']) . '</span><em>' . CuiHtml::e((string) $kpi['hint']) . '</em></div>';
}
echo '</div>';

echo '<section class="service-panel ct-panel" id="' . CuiHtml::e($model['aria']['section']) . '" data-contracts'
    . ' data-contract-state="' . CuiHtml::e($model['state']) . '"'
    . ' data-contract-rows-endpoint="' . CuiHtml::e((string) $model['endpoints']['rows']) . '"'
    . ' data-contract-summary-endpoint="' . CuiHtml::e((string) $model['endpoints']['summary']) . '"'
    . ' aria-labelledby="contract-heading">';
echo '<div class="section-head"><h2 id="contract-heading">合同列表</h2><span>数据源：<code>' . CuiHtml::e($model['source']) . '</code>'
    . ' · 更新于 <time data-contract-updated datetime="' . CuiHtml::e($model['generated_at']) . '">' . CuiHtml::e($model['generated_at']) . '</time></span></div>';

echo '<div class="ct-tabs" role="tablist" id="' . CuiHtml::e($model['aria']['tablist']) . '" aria-label="按状态筛选合同" data-contract-tabs>';
foreach ($model['tabs'] as $index => $tab) {
    echo '<a class="ct-tab' . ($tab['active'] ? ' is-active' : '') . '" role="tab" id="contract-tab-' . CuiHtml::e((string) $tab['status']) . '"'
        . ' data-contract-status-tab data-status="' . CuiHtml::e((string) $tab['status']) . '"'
        . ' aria-selected="' . ($tab['active'] ? 'true' : 'false') . '"'
        . ' tabindex="' . ($tab['active'] || ($index === 0 && $model['filters']['status'] === '') ? '0' : '-1') . '"'
        . ' href="' . CuiHtml::e((string) $tab['href']) . '">' . CuiHtml::e((string) $tab['label'])
        . '<span class="ct-tab-count">' . (int) $tab['count'] . '</span></a>';
}
echo '</div>';

echo '<div class="ct-toolbar">';
echo '<form class="filter-bar" data-contract-filter role="search" method="get" action="' . Cui::url('/buyer/contracts') . '">';
echo '<label class="sr-only" for="contract-q">搜索合同编号、标题或供应商</label>';
echo '<input class="input" id="contract-q" type="search" name="q" value="' . CuiHtml::e($model['filters']['q']) . '" placeholder="搜索合同编号 / 标题 / 供应商" autocomplete="off">';
if ($model['filters']['status'] !== '') {
    echo '<input type="hidden" name="status" value="' . CuiHtml::e((string) $model['filters']['status']) . '">';
}
echo CuiButton::render(['label' => '搜索', 'type' => 'submit']);
echo '</form>';
echo '<div class="ct-toolbar-actions">'
    . '<button class="btn btn-sm" type="button" data-contract-refresh>刷新</button>'
    . '<a class="link" href="#contract-create" data-contract-create-jump>新建合同</a>'
    . '</div>';
echo '<p class="sr-only" id="' . CuiHtml::e($model['aria']['live']) . '" data-contract-live aria-live="polite" aria-atomic="true"></p>';
echo '</div>';

echo '<section id="' . CuiHtml::e($model['aria']['list']) . '" class="ct-results" data-contract-results aria-busy="' . CuiHtml::e($model['aria']['busy']) . '"'
    . ' style="min-height:' . (int) $layout['reserved_height_px'] . 'px">';
echo '<div class="ct-skeleton" data-contract-skeleton aria-hidden="true"' . ($model['loading'] ? '' : ' hidden') . '>';
for ($i = 0; $i < 3; $i++) {
    echo '<div class="ct-skeleton-row"></div>';
}
echo '</div>';

if ($model['error'] !== null) {
    echo '<div class="alert alert-warn" data-contract-error role="alert">' . CuiHtml::e((string) $model['error'])
        . ' <a class="link" href="' . Cui::url('/buyer/contracts') . '">重试</a></div>';
}
if ($model['state'] === ContractPageData::STATE_EMPTY) {
    echo CuiEmpty::render('暂无合同', (string) $model['notice_text'], CuiButton::render(['label' => '新建合同', 'href' => '#contract-create']));
}

echo '<table class="table ct-table" data-contract-table' . ($model['rows'] === [] ? ' hidden' : '') . '>';
echo '<caption class="sr-only">合同列表（按创建时间倒序，游标分页）</caption>';
echo '<thead><tr><th scope="col">合同编号</th><th scope="col">标题</th><th scope="col">供应商</th><th scope="col">金额</th>'
    . '<th scope="col">状态</th><th scope="col">签署</th><th scope="col">来源</th><th scope="col">有效期</th><th scope="col">操作</th></tr></thead>';
echo '<tbody data-contract-body>';
foreach ($model['rows'] as $row) {
    echo '<tr data-contract-row tabindex="-1">';
    echo '<td data-label="合同编号"><code>' . CuiHtml::e((string) $row['contract_no']) . '</code></td>';
    echo '<td data-label="标题"><a class="link" href="' . CuiHtml::e((string) $row['detail_url']) . '">' . CuiHtml::e((string) $row['title']) . '</a></td>';
    echo '<td data-label="供应商">' . CuiHtml::e((string) $row['seller_name']) . '</td>';
    echo '<td data-label="金额">' . CuiHtml::e((string) $row['amount_display']) . '</td>';
    echo '<td data-label="状态"><span class="badge" data-status="' . CuiHtml::e((string) $row['status']) . '">' . CuiHtml::e((string) $row['status_label']) . '</span></td>';
    echo '<td data-label="签署">' . CuiHtml::e((string) $row['sign_mode_label']) . '</td>';
    echo '<td data-label="来源">' . CuiHtml::e((string) ($row['source_no'] !== '' ? $row['source_no'] : $row['source_label'])) . '</td>';
    echo '<td data-label="有效期">' . CuiHtml::e((string) $row['start_date']) . ' ~ ' . CuiHtml::e((string) $row['end_date']) . '</td>';
    echo '<td data-label="操作"><a class="link" href="' . CuiHtml::e((string) $row['detail_url']) . '">查看</a></td>';
    echo '</tr>';
}
echo '</tbody></table>';
echo '<div class="ct-more">';
if ($model['has_more']) {
    echo '<button class="btn btn-sm" type="button" data-contract-more data-next-url="' . CuiHtml::e((string) $model['next_url']) . '">加载更多</button>'
        . '<a class="link" data-contract-more-fallback href="' . CuiHtml::e((string) $model['next_url']) . '" hidden>加载更多（无脚本）</a>';
} else {
    echo '<p class="hint" data-contract-done>已加载全部 ' . (int) $model['count'] . ' 份合同。</p>';
}
echo '</div>';
echo '</section>';

if ($detail !== null) {
    echo '<section class="service-panel ct-detail" id="' . CuiHtml::e($model['aria']['detail']) . '" data-contract-detail aria-labelledby="contract-detail-heading">';
    echo '<div class="section-head"><h2 id="contract-detail-heading">' . CuiHtml::e((string) $detail['title']) . '</h2>'
        . '<span><code>' . CuiHtml::e((string) $detail['contract_no']) . '</code> · ' . CuiHtml::e((string) $detail['status_label'])
        . ' · ' . CuiHtml::e((string) $detail['amount_display']) . '</span></div>';
    echo '<dl class="ct-detail-grid">';
    echo '<div><dt>供应商</dt><dd>' . CuiHtml::e((string) $detail['seller_name']) . '</dd></div>';
    echo '<div><dt>签署方式</dt><dd>' . CuiHtml::e((string) $detail['sign_mode_label']) . '</dd></div>';
    echo '<div><dt>来源</dt><dd>' . CuiHtml::e((string) ($detail['source_no'] !== '' ? $detail['source_no'] : $detail['source_label'])) . '</dd></div>';
    echo '<div><dt>有效期</dt><dd>' . CuiHtml::e((string) $detail['start_date']) . ' ~ ' . CuiHtml::e((string) $detail['end_date']) . '</dd></div>';
    echo '<div><dt>负责人</dt><dd>' . CuiHtml::e((string) ($detail['owner'] !== '' ? $detail['owner'] : '—')) . '</dd></div>';
    echo '<div><dt>签署时间</dt><dd>' . CuiHtml::e((string) ($detail['signed_at'] !== '' ? $detail['signed_at'] : '—')) . '</dd></div>';
    echo '</dl>';
    if ($detail['available_actions'] !== []) {
        echo '<div class="ct-actions" data-contract-actions>';
        if (isset($detail['available_actions']['submit_sign'])) {
            echo '<form method="post" action="' . Cui::url('/buyer/contracts/action') . '" data-contract-form="submit_sign">' . Cui::csrfField()
                . '<input type="hidden" name="contract_no" value="' . CuiHtml::e((string) $detail['contract_no']) . '">'
                . '<input type="hidden" name="action" value="submit_sign">'
                . CuiButton::render(['label' => '提交签署', 'type' => 'submit', 'variant' => 'primary']) . '</form>';
        }
        if (isset($detail['available_actions']['sign'])) {
            echo '<form method="post" action="' . Cui::url('/buyer/contracts/action') . '" data-contract-form="sign">' . Cui::csrfField()
                . '<input type="hidden" name="contract_no" value="' . CuiHtml::e((string) $detail['contract_no']) . '">'
                . '<input type="hidden" name="action" value="sign">'
                . CuiButton::render(['label' => '签署', 'type' => 'submit', 'variant' => 'primary']) . '</form>';
        }
        foreach (['activate' => '合同生效', 'complete' => '完成合同', 'terminate' => '终止合同', 'cancel' => '取消合同'] as $action => $label) {
            if (!isset($detail['available_actions'][$action])) {
                continue;
            }
            echo '<form method="post" action="' . Cui::url('/buyer/contracts/action') . '" data-contract-form="' . $action . '">' . Cui::csrfField()
                . '<input type="hidden" name="contract_no" value="' . CuiHtml::e((string) $detail['contract_no']) . '">'
                . '<input type="hidden" name="action" value="' . $action . '">'
                . CuiButton::render(['label' => $label, 'type' => 'submit']) . '</form>';
        }
        echo '</div>';
    }
    echo '<h3>事件时间线</h3>';
    echo '<ol class="ct-timeline" data-contract-events>';
    if ($detail['events'] === []) {
        echo '<li class="hint">暂无事件</li>';
    }
    foreach ($detail['events'] as $event) {
        echo '<li data-contract-event="' . CuiHtml::e((string) $event['event_type']) . '">'
            . '<time datetime="' . CuiHtml::e((string) $event['occurred_at']) . '">' . CuiHtml::e((string) $event['occurred_at']) . '</time>'
            . '<span>' . CuiHtml::e((string) $event['message']) . '</span>'
            . '<em>' . CuiHtml::e((string) ($event['actor'] !== '' ? $event['actor'] : 'system')) . '</em></li>';
    }
    echo '</ol>';
    echo '<a class="link" href="' . Cui::url('/buyer/contracts') . '">返回合同列表</a>';
    echo '</section>';
}

echo '<section class="service-panel ct-create" id="contract-create" aria-labelledby="contract-create-heading">';
echo '<h2 id="contract-create-heading">新建合同</h2>';
echo '<form class="ct-form" method="post" action="' . Cui::url('/buyer/contracts/create') . '" data-contract-create-form>';
echo Cui::csrfField();
$fields = [
    'title' => ['合同标题', 'text', true],
    'seller_name' => ['供应商名称', 'text', true],
    'seller_code' => ['供应商编码', 'text', false],
    'category' => ['类目', 'text', false],
    'amount' => ['合同金额（元）', 'number', true],
    'source_no' => ['来源单号（可选）', 'text', false],
    'owner' => ['负责人', 'text', false],
];
foreach ($fields as $name => [$label, $type, $required]) {
    echo '<div class="field"><label for="ct-' . $name . '">' . CuiHtml::e($label) . '</label>'
        . '<input class="input" id="ct-' . $name . '" name="' . $name . '" type="' . $type . '"'
        . ($name === 'amount' ? ' min="0.01" step="0.01"' : '')
        . ' value="' . CuiHtml::e((string) ($model['create'][$name] ?? '')) . '"'
        . ($required ? ' required' : '') . '></div>';
}
echo '<div class="field"><label for="ct-sign_mode">签署方式</label><select class="input" id="ct-sign_mode" name="sign_mode">'
    . '<option value="online">在线签署</option><option value="seal">电子印章</option></select></div>';
echo '<div class="field"><label for="ct-start_date">开始日期</label><input class="input" id="ct-start_date" name="start_date" type="date" value="' . CuiHtml::e((string) $model['create']['start_date']) . '"></div>';
echo '<div class="field"><label for="ct-end_date">结束日期</label><input class="input" id="ct-end_date" name="end_date" type="date" value="' . CuiHtml::e((string) $model['create']['end_date']) . '"></div>';
echo '<div class="field"><label for="ct-note">备注</label><textarea class="input" id="ct-note" name="note" rows="2"></textarea></div>';
echo '<div class="ct-form-actions">' . CuiButton::render(['label' => '创建合同', 'type' => 'submit', 'variant' => 'primary']) . '</div>';
echo '</form>';
echo '</section>';
