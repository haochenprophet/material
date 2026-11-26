<?php
declare(strict_types=1);
/**
 * M05 F01 采购需求（/buyer/requirements，需 quote.create）。
 *
 * 状态筛选 + 需求列表 + 详情/事件时间线 + 新建/提交流转；四态齐备。
 * 数据来自 PurchaseRequirementService；前端由 app.js 渐进增强
 * （状态 Tab 键盘切换、n 聚焦新建、异步加载更多、表单异步提交），无脚本时退化为表单/链接。
 */
/** @var array<string,mixed> $model */
$model = $model ?? PurchaseRequirementPageData::build(PurchaseRequirementPageData::demoDashboard());
$layout = $model['layout'];
$detail = $model['detail'];
$notice = Cui::flash('requirement_notice');
$errorFlash = Cui::flash('requirement_error');

echo CuiBreadcrumb::render([
    ['label' => '首页', 'href' => '/'],
    ['label' => '买家中心', 'href' => '/account'],
    ['label' => '采购需求'],
]);
echo CuiPageHeader::render([
    'title' => '采购需求',
    'subtitle' => '从需求录入到审批、寻源、授标的状态机；列表按游标分页，详情带完整事件留痕。',
    'actions' => [
        CuiButton::render(['label' => '创建需求', 'variant' => 'primary', 'icon' => 'plus', 'href' => '#requirement-create']),
        CuiButton::render(['label' => 'RFQ 与报价', 'icon' => 'list', 'href' => '/buyer/rfqs']),
    ],
]);

if ($notice !== null && $notice !== '') {
    echo '<div class="alert" data-requirement-notice role="status">' . CuiHtml::e($notice) . '</div>';
}
if ($errorFlash !== null && $errorFlash !== '') {
    echo '<div class="alert alert-warn" data-requirement-form-error role="alert">' . CuiHtml::e($errorFlash) . '</div>';
}

echo '<div class="kpis" data-requirement-kpis>';
foreach ($model['kpis'] as $kpi) {
    echo '<div class="kpi" data-kpi="' . CuiHtml::e((string) $kpi['key']) . '"><b>' . CuiHtml::e((string) $kpi['value']) . '</b>'
        . '<span>' . CuiHtml::e((string) $kpi['label']) . '</span><em>' . CuiHtml::e((string) $kpi['hint']) . '</em></div>';
}
echo '</div>';

echo '<section class="service-panel pr-panel" id="' . CuiHtml::e($model['aria']['section']) . '" data-purchase-requirements'
    . ' data-requirement-state="' . CuiHtml::e($model['state']) . '"'
    . ' data-requirement-rows-endpoint="' . CuiHtml::e((string) $model['endpoints']['rows']) . '"'
    . ' data-requirement-summary-endpoint="' . CuiHtml::e((string) $model['endpoints']['summary']) . '"'
    . ' aria-labelledby="requirement-heading">';
echo '<div class="section-head"><h2 id="requirement-heading">需求列表</h2><span>数据源：<code>' . CuiHtml::e($model['source']) . '</code>'
    . ' · 更新于 <time data-requirement-updated datetime="' . CuiHtml::e($model['generated_at']) . '">' . CuiHtml::e($model['generated_at']) . '</time></span></div>';

echo '<div class="pr-tabs" role="tablist" id="' . CuiHtml::e($model['aria']['tablist']) . '" aria-label="按状态筛选采购需求" data-requirement-tabs>';
foreach ($model['tabs'] as $index => $tab) {
    echo '<a class="pr-tab' . ($tab['active'] ? ' is-active' : '') . '" role="tab" id="pr-tab-' . CuiHtml::e((string) $tab['status']) . '"'
        . ' data-requirement-status-tab data-status="' . CuiHtml::e((string) $tab['status']) . '"'
        . ' aria-selected="' . ($tab['active'] ? 'true' : 'false') . '"'
        . ' tabindex="' . ($tab['active'] || ($index === 0 && $model['filters']['status'] === '') ? '0' : '-1') . '"'
        . ' href="' . CuiHtml::e((string) $tab['href']) . '">' . CuiHtml::e((string) $tab['label'])
        . '<span class="pr-tab-count">' . (int) $tab['count'] . '</span></a>';
}
echo '</div>';

echo '<div class="pr-toolbar">';
echo '<form class="filter-bar" data-requirement-filter role="search" method="get" action="' . Cui::url('/buyer/requirements') . '">';
echo '<label class="sr-only" for="pr-q">搜索需求编号或标题</label>';
echo '<input class="input" id="pr-q" type="search" name="q" value="' . CuiHtml::e($model['filters']['q']) . '" placeholder="搜索编号 / 标题 / 类目" autocomplete="off">';
if ($model['filters']['status'] !== '') {
    echo '<input type="hidden" name="status" value="' . CuiHtml::e((string) $model['filters']['status']) . '">';
}
echo CuiButton::render(['label' => '搜索', 'type' => 'submit']);
echo '</form>';
echo '<div class="pr-toolbar-actions">'
    . '<button class="btn btn-sm" type="button" data-requirement-refresh>刷新</button>'
    . '<a class="link" href="#requirement-create" data-requirement-create-jump>新建需求</a>'
    . '</div>';
echo '<p class="sr-only" id="' . CuiHtml::e($model['aria']['live']) . '" data-requirement-live aria-live="polite" aria-atomic="true"></p>';
echo '</div>';

echo '<section id="' . CuiHtml::e($model['aria']['list']) . '" class="pr-results" data-requirement-results aria-busy="' . CuiHtml::e($model['aria']['busy']) . '"'
    . ' style="min-height:' . (int) $layout['reserved_height_px'] . 'px">';
echo '<div class="pr-skeleton" data-requirement-skeleton aria-hidden="true"' . ($model['loading'] ? '' : ' hidden') . '>';
for ($i = 0; $i < 3; $i++) {
    echo '<div class="pr-skeleton-row"></div>';
}
echo '</div>';

if ($model['error'] !== null) {
    echo '<div class="alert alert-warn" data-requirement-error role="alert">' . CuiHtml::e((string) $model['error'])
        . ' <a class="link" href="' . Cui::url('/buyer/requirements') . '">重试</a></div>';
}
if ($model['state'] === PurchaseRequirementPageData::STATE_EMPTY) {
    echo CuiEmpty::render('暂无采购需求', (string) $model['notice_text'], CuiButton::render(['label' => '新建需求', 'href' => '#requirement-create']));
}

echo '<table class="table pr-table" data-requirement-table' . ($model['rows'] === [] ? ' hidden' : '') . '>';
echo '<caption class="sr-only">采购需求列表（按需求编号倒序，游标分页）</caption>';
echo '<thead><tr><th scope="col">需求编号</th><th scope="col">标题</th><th scope="col">类目</th><th scope="col">数量</th>'
    . '<th scope="col">预算</th><th scope="col">优先级</th><th scope="col">状态</th><th scope="col">截止</th><th scope="col">操作</th></tr></thead>';
echo '<tbody data-requirement-body>';
foreach ($model['rows'] as $row) {
    echo '<tr data-requirement-row tabindex="-1">';
    echo '<td data-label="需求编号"><code>' . CuiHtml::e((string) $row['req_no']) . '</code></td>';
    echo '<td data-label="标题"><a class="link" href="' . CuiHtml::e((string) $row['detail_url']) . '">' . CuiHtml::e((string) $row['title']) . '</a></td>';
    echo '<td data-label="类目">' . CuiHtml::e((string) $row['category_display']) . '</td>';
    echo '<td data-label="数量">' . CuiHtml::e((string) $row['qty_display']) . ' ' . CuiHtml::e((string) $row['unit']) . '</td>';
    echo '<td data-label="预算">' . CuiHtml::e((string) $row['budget_display']) . '</td>';
    echo '<td data-label="优先级"><span class="badge' . ($row['priority'] === 'urgent' ? ' is-warn' : '') . '">' . CuiHtml::e((string) $row['priority_label']) . '</span></td>';
    echo '<td data-label="状态"><span class="badge" data-status="' . CuiHtml::e((string) $row['status']) . '">' . CuiHtml::e((string) $row['status_label']) . '</span></td>';
    echo '<td data-label="截止">' . CuiHtml::e((string) $row['deadline_display']) . ($row['overdue'] ? ' <span class="badge is-warn">逾期</span>' : '') . '</td>';
    echo '<td data-label="操作"><a class="link" href="' . CuiHtml::e((string) $row['detail_url']) . '">查看</a></td>';
    echo '</tr>';
}
echo '</tbody></table>';
echo '<div class="pr-more">';
if ($model['has_more']) {
    echo '<button class="btn btn-sm" type="button" data-requirement-more data-next-url="' . CuiHtml::e((string) $model['next_url']) . '">加载更多</button>'
        . '<a class="link" data-requirement-more-fallback href="' . CuiHtml::e((string) $model['next_url']) . '" hidden>加载更多（无脚本）</a>';
} else {
    echo '<p class="hint" data-requirement-done>已加载全部 ' . (int) $model['count'] . ' 条需求。</p>';
}
echo '</div>';
echo '</section>';

if ($detail !== null) {
    echo '<section class="service-panel pr-detail" id="' . CuiHtml::e($model['aria']['detail']) . '" data-requirement-detail aria-labelledby="pr-detail-heading">';
    echo '<div class="section-head"><h2 id="pr-detail-heading">' . CuiHtml::e((string) $detail['title']) . '</h2>'
        . '<span><code>' . CuiHtml::e((string) $detail['req_no']) . '</code> · ' . CuiHtml::e((string) $detail['status_label']) . '</span></div>';
    echo '<dl class="pr-detail-grid">';
    $pairs = [
        '类目' => (string) $detail['category'] !== '' ? (string) $detail['category'] : '未分类',
        '数量' => (string) $detail['qty_display'] . ' ' . (string) $detail['unit'],
        '预算' => (string) $detail['budget_display'] . ' ' . (string) $detail['currency'],
        '优先级' => (string) $detail['priority_label'],
        '截止日期' => (string) $detail['deadline_display'],
        '负责人' => (string) $detail['owner'] !== '' ? (string) $detail['owner'] : '—',
        '版本' => (string) $detail['version'],
        '更新于' => (string) $detail['updated_at'],
    ];
    foreach ($pairs as $label => $value) {
        echo '<div><dt>' . CuiHtml::e($label) . '</dt><dd>' . CuiHtml::e($value) . '</dd></div>';
    }
    echo '</dl>';
    if ((string) $detail['note'] !== '') {
        echo '<p class="hint">' . CuiHtml::e((string) $detail['note']) . '</p>';
    }
    if ($detail['available_actions'] !== []) {
        echo '<div class="pr-actions" data-requirement-actions>';
        foreach ($detail['available_actions'] as $action => $label) {
            echo '<form method="post" action="' . Cui::url('/buyer/requirements/transition') . '" data-requirement-form="' . CuiHtml::e((string) $action) . '">';
            echo Cui::csrfField();
            echo '<input type="hidden" name="req_no" value="' . CuiHtml::e((string) $detail['req_no']) . '">';
            echo '<input type="hidden" name="action" value="' . CuiHtml::e((string) $action) . '">';
            echo '<button class="btn btn-sm' . ($action === 'cancel' ? ' btn-ghost' : '') . '" type="submit">' . CuiHtml::e((string) $label) . '</button>';
            echo '</form>';
        }
        echo '</div>';
    }
    echo '<h3>事件时间线</h3>';
    if ($detail['events'] === []) {
        echo '<p class="hint">暂无事件记录。</p>';
    } else {
        echo '<ol class="pr-timeline" data-requirement-events>';
        foreach ($detail['events'] as $event) {
            echo '<li><time datetime="' . CuiHtml::e((string) $event['occurred_at']) . '">' . CuiHtml::e((string) $event['occurred_at']) . '</time>'
                . '<span class="badge">' . CuiHtml::e((string) $event['event_type']) . '</span>'
                . '<span>' . CuiHtml::e((string) $event['message']) . '</span>'
                . '<span class="hint">' . CuiHtml::e((string) $event['actor']) . '</span></li>';
        }
        echo '</ol>';
    }
    echo '<p><a class="link" href="' . Cui::url('/buyer/requirements') . '">返回列表</a></p>';
    echo '</section>';
}

echo '<section class="service-panel pr-create" id="requirement-create" aria-labelledby="pr-create-heading">';
echo '<div class="section-head"><h2 id="pr-create-heading">新建采购需求</h2><span>提交后状态为草稿，可继续提交审批</span></div>';
echo '<form class="pr-form" method="post" action="' . Cui::url('/buyer/requirements/create') . '" data-requirement-create-form>';
echo Cui::csrfField();
echo CuiField::render(['label' => '需求标题', 'name' => 'title', 'required' => true, 'value' => (string) $model['create']['title'], 'placeholder' => '例如 0603 电阻 100kΩ ±1%']);
echo CuiField::render(['label' => '类目', 'name' => 'category', 'value' => (string) $model['create']['category'], 'placeholder' => '例如 被动元件']);
echo CuiField::render(['label' => '数量', 'name' => 'qty', 'type' => 'number', 'required' => true, 'value' => (string) $model['create']['qty']]);
echo CuiField::render(['label' => '单位', 'name' => 'unit', 'value' => (string) $model['create']['unit']]);
echo CuiField::render(['label' => '目标单价', 'name' => 'target_price', 'type' => 'number', 'value' => (string) $model['create']['target_price']]);
echo CuiField::render(['label' => '优先级', 'name' => 'priority', 'type' => 'select', 'value' => (string) $model['create']['priority'], 'options' => [
    'low' => '低', 'normal' => '普通', 'high' => '高', 'urgent' => '紧急',
]]);
echo CuiField::render(['label' => '截止日期', 'name' => 'deadline', 'type' => 'date', 'value' => (string) $model['create']['deadline']]);
echo CuiField::render(['label' => '期望到货日期', 'name' => 'need_date', 'type' => 'date', 'value' => (string) $model['create']['need_date']]);
echo CuiField::render(['label' => '负责人', 'name' => 'owner', 'value' => (string) $model['create']['owner']]);
echo CuiField::render(['label' => '备注', 'name' => 'note', 'type' => 'textarea', 'rows' => 3, 'value' => (string) $model['create']['note']]);
echo '<div class="pr-form-actions">' . CuiButton::render(['label' => '创建需求', 'type' => 'submit', 'variant' => 'primary']) . '</div>';
echo '</form>';
echo '</section>';

echo '<section class="service-panel"><div class="section-head"><h3>验收规则</h3><span>键盘：←/→ 切换状态 · Home/End 首尾 · n 新建 · Esc 关闭详情</span></div><ul class="bullet-list">';
foreach (PurchaseRequirementPageData::rules() as $rule) {
    echo '<li>' . CuiHtml::e($rule) . '</li>';
}
echo '</ul></section>';
