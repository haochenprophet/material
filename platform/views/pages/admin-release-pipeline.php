<?php
declare(strict_types=1);
/**
 * M10 F07 发布流水线（/admin/release-pipeline，需 admin.view）。
 *
 * 10 个语义区块：概览 / 阶段进度 / 质量门禁 / 批次列表 / 批次筛选 /
 * Canary 灰度 / 事件时间线 / 空错加载态 / 键盘操作 / 规则与契约。
 * 数据由 ReleasePipelineService 组织；前端由 app.js 渐进增强
 * （行内键盘导航、抽屉详情、异步刷新、灰度提交、焦点陷阱、无脚本时表单直提）。
 */
$runQuery = [
    'q' => trim((string) ($_GET['q'] ?? '')),
    'status' => (string) ($_GET['status'] ?? ''),
    'stage' => (string) ($_GET['stage'] ?? ''),
    'environment' => (string) ($_GET['environment'] ?? ''),
    'run' => (string) ($_GET['run'] ?? ''),
    'cursor' => (string) ($_GET['cursor'] ?? ''),
    'limit' => ReleasePipelinePageData::PAGE_SIZE,
];
$dashboard = null;
$context = [];
if (Database::configured()) {
    try {
        $service = new ReleasePipelineService(new PdoReleasePipelineRepository(Database::pdo()));
        $status = $service->safeStatus();
        if (!$status['ok']) {
            throw new RuntimeException((string) ($status['error']['message'] ?? '发布状态不可用'));
        }
        $statusData = (array) $status['data'];
        $runs = $service->safeListRuns($runQuery);
        $events = $service->safeListEvents((string) ($statusData['latest_run']['run_key'] ?? ''), ['limit' => 10]);
        $dashboard = [
            'status' => $statusData,
            'runs' => $runs['ok'] ? (array) $runs['data'] : ['items' => [], 'next_cursor' => null],
            'events' => $events['ok'] ? (array) $events['data'] : ['items' => [], 'next_cursor' => null],
        ];
        $context['source'] = PdoReleasePipelineRepository::RUN_TABLE;
        if (!$runs['ok'] || !$events['ok']) {
            $context['state'] = ReleasePipelinePageData::STATE_ERROR;
            $context['error'] = (string) (($runs['error']['message'] ?? null) ?: ($events['error']['message'] ?? '发布批次暂时不可用'));
        }
    } catch (Throwable) {
        $dashboard = ReleasePipelinePageData::emptyDashboard();
        $context = ['state' => ReleasePipelinePageData::STATE_ERROR, 'error' => '发布流水线服务暂时不可用，请稍后重试'];
    }
} else {
    $dashboard = ReleasePipelinePageData::demoDashboard();
    $context['source'] = 'demo';
}
$model = ReleasePipelinePageData::build($dashboard, $runQuery, $context);
$layout = $model['layout'];

echo CuiBreadcrumb::render([
    ['label' => '首页', 'href' => '/'],
    ['label' => '运营后台', 'href' => '/admin/orders'],
    ['label' => '发布流水线'],
]);
echo CuiPageHeader::render([
    'title' => '发布流水线',
    'subtitle' => '构建 → 测试 → 预发 → 灰度 → 生产的发布通道；门禁未通过自动阻塞，Canary 指标超标自动回退。',
    'actions' => [
        CuiButton::render(['label' => '刷新状态', 'icon' => 'scan', 'href' => '/admin/release-pipeline', 'attrs' => ['data-release-refresh-link' => '1']]),
        CuiButton::render(['label' => '回滚演练', 'icon' => 'back', 'href' => '/admin/rollback-drill']),
    ],
]);
echo '<p class="sr-only" id="' . CuiHtml::e((string) $model['aria']['live']) . '" data-release-live aria-live="polite" aria-atomic="true"></p>';

echo '<section class="service-panel release-panel" id="release-pipeline" data-release-pipeline'
    . ' data-release-state="' . CuiHtml::e((string) $model['state']) . '"'
    . ' data-release-status-endpoint="' . CuiHtml::e((string) $model['endpoints']['status']) . '"'
    . ' data-release-runs-endpoint="' . CuiHtml::e((string) $model['endpoints']['runs']) . '"'
    . ' data-release-action-endpoint="' . CuiHtml::e((string) $model['endpoints']['action']) . '"'
    . ' aria-labelledby="' . CuiHtml::e((string) $model['aria']['overview']) . '">';

// 1. 概览 -------------------------------------------------------------
echo '<section class="release-section" id="pipeline-overview" data-release-section="pipeline-overview" aria-labelledby="' . CuiHtml::e((string) $model['aria']['overview']) . '">';
echo '<div class="section-head"><h2 id="' . CuiHtml::e((string) $model['aria']['overview']) . '">流水线概览</h2><span>数据源：<code>' . CuiHtml::e((string) $model['source']) . '</code>'
    . ' · 更新于 <time data-release-updated datetime="' . CuiHtml::e((string) $model['generated_at']) . '">' . CuiHtml::e((string) $model['generated_at']) . '</time></span></div>';
echo '<div class="release-banner" data-release-banner data-mode="' . CuiHtml::e((string) $model['mode']) . '" role="status" aria-live="polite">';
echo '<div class="release-banner-main"><span class="pill">当前</span><b data-release-mode-label>' . CuiHtml::e((string) $model['mode_label']) . '</b>';
if ($model['notice'] !== '') {
    echo '<p class="release-notice" data-release-notice>' . CuiHtml::e((string) $model['notice']) . '</p>';
}
echo '</div></div>';
echo '<div class="kpis" data-release-kpis>';
foreach ($model['kpis'] as $kpi) {
    echo '<div class="kpi" data-kpi="' . CuiHtml::e((string) $kpi['key']) . '"><b>' . CuiHtml::e((string) $kpi['value']) . '</b>'
        . '<span>' . CuiHtml::e((string) $kpi['label']) . '</span><em>' . CuiHtml::e((string) $kpi['hint']) . '</em></div>';
}
echo '</div></section>';

// 2. 阶段进度 ---------------------------------------------------------
echo '<section class="release-section" id="stage-progress" data-release-section="stage-progress" aria-labelledby="' . CuiHtml::e((string) $model['aria']['stages']) . '">';
echo '<div class="section-head"><h2 id="' . CuiHtml::e((string) $model['aria']['stages']) . '">阶段进度</h2><span>最近批次：<code>' . CuiHtml::e((string) ($model['latest_run']['run_key'] ?? '—')) . '</code></span></div>';
echo '<ol class="release-stages" data-release-stages>';
foreach ($model['stages'] as $stage) {
    echo '<li class="release-stage is-' . CuiHtml::e((string) $stage['state']) . '" data-release-stage="' . CuiHtml::e((string) $stage['key']) . '" data-state="' . CuiHtml::e((string) $stage['state']) . '"'
        . ($stage['state'] === 'active' ? ' aria-current="step"' : '') . '>'
        . '<span class="release-stage-order">' . (int) $stage['order'] . '</span>'
        . '<b>' . CuiHtml::e((string) $stage['label']) . '</b>'
        . '<span class="badge">' . CuiHtml::e($stage['state'] === 'done' ? '已完成' : ($stage['state'] === 'active' ? '进行中' : '待开始')) . '</span>'
        . '<span class="hint">门禁：' . CuiHtml::e(implode(' · ', $stage['gates'])) . '</span></li>';
}
echo '</ol></section>';

// 3. 质量门禁 ---------------------------------------------------------
echo '<section class="release-section" id="gate-matrix" data-release-section="gate-matrix" aria-labelledby="' . CuiHtml::e((string) $model['aria']['gates']) . '">';
echo '<div class="section-head"><h2 id="' . CuiHtml::e((string) $model['aria']['gates']) . '">质量门禁</h2><span>阻塞项：' . (int) $model['blocked_gates'] . ' 个</span></div>';
echo '<table class="table release-gate-table" data-release-gates>';
echo '<caption class="sr-only">质量门禁矩阵：CI、安全、灰度 SLO、发布审批</caption>';
echo '<thead><tr><th scope="col">门禁</th><th scope="col">状态</th><th scope="col">说明</th><th scope="col">检查时间</th></tr></thead><tbody>';
foreach ($model['gates'] as $gate) {
    $badgeClass = match ($gate['status']) {
        'passed' => 'is-ok',
        'failed' => 'is-warn',
        'waived' => '',
        default => '',
    };
    echo '<tr data-release-gate="' . CuiHtml::e((string) $gate['key']) . '" data-status="' . CuiHtml::e((string) $gate['status']) . '">';
    echo '<th scope="row">' . CuiHtml::e((string) $gate['label']) . '</th>';
    echo '<td data-label="状态"><span class="badge ' . $badgeClass . '">' . CuiHtml::e((string) $gate['status_label']) . '</span></td>';
    echo '<td data-label="说明">' . CuiHtml::e((string) $gate['detail']) . '</td>';
    echo '<td data-label="检查时间">' . CuiHtml::e((string) $gate['checked_at']) . '</td></tr>';
}
echo '</tbody></table></section>';

// 4. 批次列表 ---------------------------------------------------------
echo '<section class="release-section" id="run-list" data-release-section="run-list" aria-labelledby="' . CuiHtml::e((string) $model['aria']['runs']) . '">';
echo '<div class="section-head"><h2 id="' . CuiHtml::e((string) $model['aria']['runs']) . '">发布批次</h2><span>' . (int) $model['run_count'] . ' 条 · 键盘 ↑/↓ 选择，Enter 打开详情</span></div>';
if ($model['run_count'] === 0) {
    echo CuiEmpty::render('还没有发布批次', (string) $model['empty_text'], CuiButton::render(['label' => '刷新', 'href' => '/admin/release-pipeline']));
}
echo '<table class="table release-run-table" data-release-runs' . ($model['run_count'] === 0 ? ' hidden' : '') . '>';
echo '<caption class="sr-only">发布批次列表：版本、环境、阶段、状态、灰度比例</caption>';
echo '<thead><tr><th scope="col">批次</th><th scope="col">版本</th><th scope="col">环境</th><th scope="col">阶段</th><th scope="col">状态</th><th scope="col">灰度</th><th scope="col">操作</th></tr></thead><tbody data-release-run-body>';
foreach ($model['runs'] as $index => $row) {
    echo '<tr data-release-run data-run-key="' . CuiHtml::e((string) $row['run_key']) . '"'
        . ' data-version="' . CuiHtml::e((string) $row['version']) . '"'
        . ' data-environment="' . CuiHtml::e((string) $row['environment']) . '"'
        . ' data-stage="' . CuiHtml::e((string) $row['stage']) . '"'
        . ' data-stage-label="' . CuiHtml::e((string) $row['stage_label']) . '"'
        . ' data-status="' . CuiHtml::e((string) $row['status']) . '"'
        . ' data-status-label="' . CuiHtml::e((string) $row['status_label']) . '"'
        . ' data-canary="' . (int) $row['canary_percent'] . '"'
        . ' tabindex="' . ($index === 0 ? '0' : '-1') . '">';
    echo '<th scope="row"><a class="link" href="' . CuiHtml::e((string) $row['detail_url']) . '" data-release-open>' . CuiHtml::e((string) $row['run_key']) . '</a></th>';
    echo '<td data-label="版本">' . CuiHtml::e((string) $row['version']) . '</td>';
    echo '<td data-label="环境">' . CuiHtml::e((string) $row['environment']) . '</td>';
    echo '<td data-label="阶段">' . CuiHtml::e((string) $row['stage_label']) . '</td>';
    echo '<td data-label="状态"><span class="badge">' . CuiHtml::e((string) $row['status_label']) . '</span></td>';
    echo '<td data-label="灰度">' . (int) $row['canary_percent'] . '%</td>';
    echo '<td data-label="操作"><button class="btn btn-sm" type="button" data-release-open-btn>详情</button></td></tr>';
}
echo '</tbody></table>';
echo '<div class="release-more">';
if ($model['has_more_runs']) {
    echo '<a class="btn btn-sm" data-release-more href="' . CuiHtml::e((string) $model['runs_next_url']) . '">加载更多批次</a>';
} else {
    echo '<p class="hint" data-release-runs-done>批次已全部加载（' . (int) $model['run_count'] . ' 条）。</p>';
}
echo '</div></section>';

// 5. 批次筛选 ---------------------------------------------------------
echo '<section class="release-section" id="run-filters" data-release-section="run-filters" aria-label="批次筛选">';
echo '<form class="filter-bar release-filter" data-release-filter role="search" method="get" action="' . Cui::url('/admin/release-pipeline') . '">';
echo '<label class="sr-only" for="release-q">按批次号或版本搜索</label>';
echo '<input class="input" id="release-q" type="search" name="q" value="' . CuiHtml::e((string) $model['filters']['q']) . '" placeholder="批次号 / 版本" autocomplete="off" data-release-q>';
echo '<label class="sr-only" for="release-status">批次状态</label>';
echo '<select class="input" id="release-status" name="status" data-release-status-filter>';
foreach ($model['status_options'] as $value => $label) {
    echo '<option value="' . CuiHtml::e((string) $value) . '"' . ($model['filters']['status'] === (string) $value ? ' selected' : '') . '>' . CuiHtml::e((string) $label) . '</option>';
}
echo '</select>';
echo '<label class="sr-only" for="release-stage-filter">发布阶段</label>';
echo '<select class="input" id="release-stage-filter" name="stage" data-release-stage-filter>';
foreach ($model['stage_options'] as $value => $label) {
    echo '<option value="' . CuiHtml::e((string) $value) . '"' . ($model['filters']['stage'] === (string) $value ? ' selected' : '') . '>' . CuiHtml::e((string) $label) . '</option>';
}
echo '</select>';
echo CuiButton::render(['label' => '筛选', 'type' => 'submit']);
echo '<button class="btn btn-sm" type="reset" data-release-reset>重置</button>';
echo '</form></section>';

// 6. Canary 灰度 ------------------------------------------------------
echo '<section class="release-section" id="canary-panel" data-release-section="canary-panel" aria-labelledby="' . CuiHtml::e((string) $model['aria']['canary']) . '">';
echo '<div class="section-head"><h2 id="' . CuiHtml::e((string) $model['aria']['canary']) . '">Canary 灰度</h2><span>当前 ' . (int) $model['canary']['percent'] . '% · 错误率阈值 '
    . CuiHtml::e((string) $model['canary']['thresholds']['error_rate_max']) . '% · P95 ' . (int) $model['canary']['thresholds']['p95_latency_ms_max'] . 'ms</span></div>';
echo '<form class="release-canary" data-release-canary method="post" action="' . Cui::url((string) $model['endpoints']['action']) . '">';
echo Cui::csrfField();
echo '<input type="hidden" name="action" value="canary">';
echo '<input type="hidden" name="run_key" value="' . CuiHtml::e((string) ($model['latest_run']['run_key'] ?? '')) . '">';
echo '<label for="release-percent">灰度比例</label><select class="input" id="release-percent" name="percent" data-release-percent>';
foreach ($model['canary']['steps'] as $step) {
    echo '<option value="' . (int) $step . '"' . ((int) $step === (int) $model['canary']['percent'] ? ' selected' : '') . '>' . (int) $step . '%</option>';
}
echo '</select>';
echo '<label for="release-error-rate">错误率 %</label><input class="input" id="release-error-rate" type="number" step="0.01" min="0" max="100" name="error_rate" value="0">';
echo '<label for="release-p95">P95 延迟 ms</label><input class="input" id="release-p95" type="number" step="1" min="0" name="p95_latency_ms" value="0">';
echo '<label for="release-samples">样本量</label><input class="input" id="release-samples" type="number" step="1" min="0" name="samples" value="0">';
echo CuiButton::render(['label' => '应用灰度', 'type' => 'submit']);
echo '<p class="hint" data-release-canary-status role="status" aria-live="polite">指标超阈值将自动阻塞，不改变当前比例。</p>';
echo '</form></section>';

// 7. 事件时间线 -------------------------------------------------------
echo '<section class="release-section" id="event-timeline" data-release-section="event-timeline" aria-labelledby="' . CuiHtml::e((string) $model['aria']['events']) . '">';
echo '<div class="section-head"><h2 id="' . CuiHtml::e((string) $model['aria']['events']) . '">发布事件</h2><span>' . (int) $model['event_count'] . ' 条 · 最近批次</span></div>';
if ($model['event_count'] === 0) {
    echo '<p class="hint">暂无事件；创建批次后会记录每次推进与灰度调整。</p>';
} else {
    echo '<ol class="release-timeline" data-release-events>';
    foreach ($model['events'] as $event) {
        echo '<li data-release-event><time datetime="' . CuiHtml::e((string) $event['occurred_at']) . '">' . CuiHtml::e((string) $event['occurred_at']) . '</time>'
            . '<span class="badge">' . CuiHtml::e((string) $event['event_type']) . '</span>'
            . '<span>' . CuiHtml::e((string) $event['message']) . '</span>'
            . '<span class="hint">' . CuiHtml::e((string) $event['actor']) . '</span></li>';
    }
    echo '</ol>';
}
echo '</section>';

// 8. 空/错/加载态 -----------------------------------------------------
echo '<section class="release-section" id="state-region" data-release-section="state-region" aria-label="状态区域">';
echo '<div class="release-state" data-release-state-region aria-busy="' . CuiHtml::e((string) $model['aria']['busy']) . '" style="min-height:' . (int) $layout['reserved_height_px'] . 'px">';
echo '<div class="release-skeleton" data-release-skeleton aria-hidden="true"' . ($model['loading'] ? '' : ' hidden') . '>';
for ($i = 0; $i < 3; $i++) {
    echo '<div class="release-skeleton-row"></div>';
}
echo '</div>';
if ($model['error'] !== null) {
    echo '<div class="alert alert-warn" data-release-error role="alert">' . CuiHtml::e((string) $model['error'])
        . ' <a class="link" href="' . CuiHtml::e((string) $model['retry_url']) . '">重试</a></div>';
}
if ($model['state'] === ReleasePipelinePageData::STATE_LOADING) {
    echo '<p class="hint" data-release-loading-hint>正在加载发布数据…</p>';
}
echo '</div></section>';

// 9. 键盘操作 ---------------------------------------------------------
echo '<section class="release-section" id="keyboard-help" data-release-section="keyboard-help" aria-labelledby="' . CuiHtml::e((string) $model['aria']['help']) . '">';
echo '<div class="section-head"><h2 id="' . CuiHtml::e((string) $model['aria']['help']) . '">键盘操作</h2><span>全部关键路径可键盘完成</span></div>';
echo '<details class="release-help" data-release-help><summary>查看快捷键（? 打开）</summary>';
echo '<table class="table"><caption class="sr-only">发布流水线键盘快捷键</caption><thead><tr><th scope="col">按键</th><th scope="col">行为</th></tr></thead><tbody>';
foreach ($model['interactions'] as $interaction) {
    echo '<tr data-release-interaction="' . CuiHtml::e((string) $interaction['id']) . '"><th scope="row"><kbd>' . CuiHtml::e((string) $interaction['key']) . '</kbd></th>'
        . '<td>' . CuiHtml::e((string) $interaction['description']) . '</td></tr>';
}
echo '</tbody></table></details></section>';

// 10. 规则与契约 ------------------------------------------------------
echo '<section class="release-section" id="rules-contract" data-release-section="rules-contract" aria-label="规则与契约">';
echo '<div class="section-head"><h2>规则与契约</h2><span>API：<code>' . CuiHtml::e((string) $model['contract']['api_prefix']) . '</code></span></div>';
echo '<ul class="bullet-list" data-release-rules>';
foreach ($model['rules'] as $rule) {
    echo '<li>' . CuiHtml::e($rule) . '</li>';
}
echo '</ul>';
echo '<p class="hint">错误码：' . CuiHtml::e(implode(' / ', $model['contract']['error_codes'])) . ' · 鉴权：' . CuiHtml::e((string) $model['contract']['auth']) . '</p>';
echo '</section>';

// 详情抽屉（原生 dialog，JS 增强；无脚本时表格链接直达带 ?run= 的页面）
echo '<dialog class="release-drawer" id="' . CuiHtml::e((string) $model['aria']['drawer']) . '" data-release-drawer aria-labelledby="release-drawer-title">';
echo '<div class="release-drawer-head"><h2 id="release-drawer-title">批次详情</h2>';
echo '<button class="btn btn-sm" type="button" data-release-drawer-close aria-label="关闭详情">关闭</button></div>';
echo '<dl class="release-drawer-body" data-release-drawer-body>';
echo '<dt>批次</dt><dd data-drawer-run-key>—</dd><dt>版本</dt><dd data-drawer-version>—</dd>';
echo '<dt>环境</dt><dd data-drawer-environment>—</dd><dt>阶段</dt><dd data-drawer-stage>—</dd>';
echo '<dt>状态</dt><dd data-drawer-status>—</dd><dt>灰度</dt><dd data-drawer-canary>—</dd></dl>';
echo '<div class="release-drawer-actions">';
echo '<form method="post" action="' . Cui::url((string) $model['endpoints']['action']) . '" data-release-drawer-advance>' . Cui::csrfField()
    . '<input type="hidden" name="action" value="advance"><input type="hidden" name="run_key" value="">'
    . CuiButton::render(['label' => '推进阶段', 'type' => 'submit']) . '</form>';
echo '<form method="post" action="' . Cui::url((string) $model['endpoints']['action']) . '" data-release-drawer-rollback>' . Cui::csrfField()
    . '<input type="hidden" name="action" value="rollback"><input type="hidden" name="run_key" value="">'
    . '<label class="sr-only" for="release-rollback-reason">回滚原因</label>'
    . '<input class="input" id="release-rollback-reason" type="text" name="reason" placeholder="回滚原因（必填）" maxlength="200">'
    . CuiButton::render(['label' => '回滚', 'type' => 'submit', 'variant' => 'ghost']) . '</form>';
echo '</div></dialog>';
echo '</section>';
