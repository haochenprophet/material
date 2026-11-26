<?php
declare(strict_types=1);
/**
 * M10 F08 回滚演练（/admin/rollback-drill，需 admin.view）。
 *
 * 10 个语义区块：概览 / 步骤进度 / 校验点 / 演练记录 / 筛选 / 判定 /
 * 演练日志 / 空错加载态 / 键盘操作 / 规则与契约。
 * 数据由 RollbackDrillService 组织；前端由 app.js 渐进增强
 * （行键盘导航、详情抽屉焦点陷阱、异步刷新、校验点提交、帮助对话框；无脚本时表单直提）。
 */
$drillQuery = [
    'q' => trim((string) ($_GET['q'] ?? '')),
    'status' => (string) ($_GET['status'] ?? ''),
    'service' => trim((string) ($_GET['service'] ?? '')),
    'drill' => (string) ($_GET['drill'] ?? ''),
    'cursor' => (string) ($_GET['cursor'] ?? ''),
    'limit' => RollbackDrillPageData::PAGE_SIZE,
];
$dashboard = null;
$context = [];
if (Database::configured()) {
    try {
        $service = new RollbackDrillService(new PdoRollbackDrillRepository(Database::pdo()));
        $board = $service->safeDashboard();
        $drills = $service->safeListDrills($drillQuery);
        if (!$board['ok']) {
            throw new RuntimeException((string) ($board['error']['message'] ?? '演练看板不可用'));
        }
        $dashboard = (array) $board['data'];
        $dashboard['drills'] = $drills['ok'] ? (array) $drills['data'] : ['items' => [], 'next_cursor' => null];
        $context['source'] = PdoRollbackDrillRepository::DRILL_TABLE;
        if (!$drills['ok']) {
            $context['state'] = RollbackDrillPageData::STATE_ERROR;
            $context['error'] = (string) ($drills['error']['message'] ?? '演练记录暂时不可用');
        }
    } catch (Throwable) {
        $dashboard = RollbackDrillPageData::emptyDashboard();
        $context = ['state' => RollbackDrillPageData::STATE_ERROR, 'error' => '回滚演练服务暂时不可用，请稍后重试'];
    }
} else {
    $dashboard = RollbackDrillPageData::demoDashboard();
    $context['source'] = 'demo';
}
$model = RollbackDrillPageData::build($dashboard, $drillQuery, $context);
$layout = $model['layout'];
$latestKey = (string) ($model['latest']['drill_key'] ?? '');

echo CuiBreadcrumb::render([
    ['label' => '首页', 'href' => '/'],
    ['label' => '运营后台', 'href' => '/admin/orders'],
    ['label' => '回滚演练'],
]);
echo CuiPageHeader::render([
    'title' => '回滚演练',
    'subtitle' => '按 5 步回滚剧本执行演练，逐步推进并记录校验点；指标超阈值自动阻塞，最终输出通过/未通过判定。',
    'actions' => [
        CuiButton::render(['label' => '刷新看板', 'icon' => 'scan', 'href' => '/admin/rollback-drill', 'attrs' => ['data-drill-refresh-link' => '1']]),
        CuiButton::render(['label' => '发布流水线', 'icon' => 'back', 'href' => '/admin/release-pipeline']),
    ],
]);
echo '<p class="sr-only" id="' . CuiHtml::e((string) $model['aria']['live']) . '" data-drill-live aria-live="polite" aria-atomic="true"></p>';

echo '<section class="service-panel drill-panel" id="rollback-drill" data-rollback-drill'
    . ' data-drill-state="' . CuiHtml::e((string) $model['state']) . '"'
    . ' data-drill-status-endpoint="' . CuiHtml::e((string) $model['endpoints']['status']) . '"'
    . ' data-drill-list-endpoint="' . CuiHtml::e((string) $model['endpoints']['drills']) . '"'
    . ' data-drill-action-endpoint="' . CuiHtml::e((string) $model['endpoints']['action']) . '"'
    . ' aria-labelledby="' . CuiHtml::e((string) $model['aria']['overview']) . '">';

// 1. 概览 -------------------------------------------------------------
echo '<section class="drill-section" id="drill-overview" data-drill-section="drill-overview" aria-labelledby="' . CuiHtml::e((string) $model['aria']['overview']) . '">';
echo '<div class="section-head"><h2 id="' . CuiHtml::e((string) $model['aria']['overview']) . '">演练概览</h2><span>数据源：<code>' . CuiHtml::e((string) $model['source']) . '</code>'
    . ' · 更新于 <time data-drill-updated datetime="' . CuiHtml::e((string) $model['generated_at']) . '">' . CuiHtml::e((string) $model['generated_at']) . '</time></span></div>';
echo '<div class="drill-banner" data-drill-banner data-mode="' . CuiHtml::e((string) $model['mode']) . '" role="status" aria-live="polite">';
echo '<div class="drill-banner-main"><span class="pill">最近演练</span><b data-drill-latest-key>' . CuiHtml::e($latestKey !== '' ? $latestKey : '暂无') . '</b>'
    . '<span class="badge" data-drill-latest-status>' . CuiHtml::e((string) $model['latest_status_label']) . '</span>';
if ($model['notice'] !== '') {
    echo '<p class="drill-notice" data-drill-notice>' . CuiHtml::e((string) $model['notice']) . '</p>';
}
echo '</div></div>';
echo '<div class="kpis" data-drill-kpis>';
foreach ($model['kpis'] as $kpi) {
    echo '<div class="kpi" data-kpi="' . CuiHtml::e((string) $kpi['key']) . '"><b>' . CuiHtml::e((string) $kpi['value']) . '</b>'
        . '<span>' . CuiHtml::e((string) $kpi['label']) . '</span><em>' . CuiHtml::e((string) $kpi['hint']) . '</em></div>';
}
echo '</div></section>';

// 2. 步骤进度 ---------------------------------------------------------
echo '<section class="drill-section" id="step-progress" data-drill-section="step-progress" aria-labelledby="' . CuiHtml::e((string) $model['aria']['steps']) . '">';
echo '<div class="section-head"><h2 id="' . CuiHtml::e((string) $model['aria']['steps']) . '">步骤进度</h2><span>' . (int) $model['step_count'] . ' 步 · 键盘 s 聚焦推进表单</span></div>';
if ($model['step_count'] === 0) {
    echo '<p class="hint">暂无步骤：创建演练后自动生成 5 步回滚剧本。</p>';
} else {
    echo '<ol class="drill-steps" data-drill-steps>';
    foreach ($model['steps'] as $step) {
        echo '<li class="drill-step is-' . CuiHtml::e((string) $step['status']) . '" data-drill-step="' . (int) $step['step_no'] . '" data-status="' . CuiHtml::e((string) $step['status']) . '"'
            . ($step['current'] ? ' aria-current="step"' : '') . '>'
            . '<span class="drill-step-order">' . (int) $step['step_no'] . '</span>'
            . '<b>' . CuiHtml::e((string) $step['name']) . '</b>'
            . '<span class="badge">' . CuiHtml::e((string) $step['status_label']) . '</span>'
            . ($step['detail'] !== '' ? '<span class="hint">' . CuiHtml::e((string) $step['detail']) . '</span>' : '')
            . '</li>';
    }
    echo '</ol>';
}
echo '<form class="drill-advance" data-drill-advance method="post" action="' . Cui::url((string) $model['endpoints']['action']) . '">' . Cui::csrfField();
echo '<input type="hidden" name="action" value="advance"><input type="hidden" name="run_key" value="' . CuiHtml::e($latestKey) . '">';
echo '<label for="drill-step-no">推进步骤</label><select class="input" id="drill-step-no" name="step_no" data-drill-step-select>';
foreach ($model['steps'] as $step) {
    echo '<option value="' . (int) $step['step_no'] . '">' . (int) $step['step_no'] . ' · ' . CuiHtml::e((string) $step['name']) . '</option>';
}
echo '</select>';
echo '<label class="sr-only" for="drill-step-detail">步骤说明</label><input class="input" id="drill-step-detail" type="text" name="detail" maxlength="240" placeholder="步骤说明（可选）">';
echo CuiButton::render(['label' => '标记完成', 'type' => 'submit']);
echo '</form></section>';

// 3. 校验点 -----------------------------------------------------------
echo '<section class="drill-section" id="checkpoint-table" data-drill-section="checkpoint-table" aria-labelledby="' . CuiHtml::e((string) $model['aria']['checks']) . '">';
echo '<div class="section-head"><h2 id="' . CuiHtml::e((string) $model['aria']['checks']) . '">校验点</h2><span>通过 ' . (int) $model['checks_passed'] . ' / 失败 ' . (int) $model['checks_failed'] . ' · 键盘 k 聚焦</span></div>';
echo '<table class="table drill-check-table" data-drill-checkpoints' . ($model['checkpoint_count'] === 0 ? ' hidden' : '') . '>';
echo '<caption class="sr-only">最近演练的指标校验点：observed ≤ baseline×(1+tolerance%) 视为通过</caption>';
echo '<thead><tr><th scope="col">指标</th><th scope="col">基线</th><th scope="col">实测</th><th scope="col">容差</th><th scope="col">结果</th><th scope="col">采集时间</th></tr></thead><tbody>';
foreach ($model['checkpoints'] as $check) {
    echo '<tr data-drill-check="' . CuiHtml::e((string) $check['checkpoint_key']) . '" data-ok="' . ($check['ok'] ? 'true' : 'false') . '">';
    echo '<th scope="row">' . CuiHtml::e((string) $check['metric_label']) . '</th>';
    echo '<td data-label="基线">' . CuiHtml::e((string) $check['baseline']) . '</td>';
    echo '<td data-label="实测">' . CuiHtml::e((string) $check['observed']) . '</td>';
    echo '<td data-label="容差">' . CuiHtml::e((string) $check['tolerance']) . '%</td>';
    echo '<td data-label="结果"><span class="badge ' . ($check['ok'] ? 'is-ok' : 'is-warn') . '">' . ($check['ok'] ? '通过' : '失败') . '</span></td>';
    echo '<td data-label="采集时间">' . CuiHtml::e((string) $check['captured_at']) . '</td></tr>';
}
echo '</tbody></table>';
echo '<form class="drill-check-form" data-drill-checkpoint method="post" action="' . Cui::url((string) $model['endpoints']['action']) . '">' . Cui::csrfField();
echo '<input type="hidden" name="action" value="checkpoint"><input type="hidden" name="run_key" value="' . CuiHtml::e($latestKey) . '">';
echo '<label for="drill-metric">指标</label><select class="input" id="drill-metric" name="metric" data-drill-metric>';
foreach ($model['metrics'] as $key => $label) {
    echo '<option value="' . CuiHtml::e((string) $key) . '">' . CuiHtml::e((string) $label) . '</option>';
}
echo '</select>';
echo '<label for="drill-baseline">基线</label><input class="input" id="drill-baseline" type="number" step="0.01" min="0" name="baseline" value="0">';
echo '<label for="drill-observed">实测</label><input class="input" id="drill-observed" type="number" step="0.01" min="0" name="observed" value="0">';
echo '<label for="drill-tolerance">容差 %</label><input class="input" id="drill-tolerance" type="number" step="0.1" min="0" max="100" name="tolerance" value="' . CuiHtml::e((string) $model['default_tolerance']) . '">';
echo CuiButton::render(['label' => '记录校验点', 'type' => 'submit']);
echo '<p class="hint" data-drill-check-status role="status" aria-live="polite">超阈值将自动阻塞演练。</p>';
echo '</form></section>';

// 4. 演练记录 ---------------------------------------------------------
echo '<section class="drill-section" id="drill-list" data-drill-section="drill-list" aria-labelledby="' . CuiHtml::e((string) $model['aria']['list']) . '">';
echo '<div class="section-head"><h2 id="' . CuiHtml::e((string) $model['aria']['list']) . '">演练记录</h2><span>' . (int) $model['drill_count'] . ' 条 · ↑/↓ 选择，Enter 打开详情</span></div>';
if ($model['drill_count'] === 0) {
    echo CuiEmpty::render('还没有回滚演练', (string) $model['empty_text'], CuiButton::render(['label' => '刷新', 'href' => '/admin/rollback-drill']));
}
echo '<table class="table drill-run-table" data-drill-runs' . ($model['drill_count'] === 0 ? ' hidden' : '') . '>';
echo '<caption class="sr-only">回滚演练记录：服务、版本、状态与进度</caption>';
echo '<thead><tr><th scope="col">演练</th><th scope="col">服务</th><th scope="col">目标版本</th><th scope="col">回滚版本</th><th scope="col">状态</th><th scope="col">进度</th><th scope="col">操作</th></tr></thead><tbody data-drill-run-body>';
foreach ($model['drills'] as $index => $row) {
    echo '<tr data-drill-run data-drill-key="' . CuiHtml::e((string) $row['drill_key']) . '"'
        . ' data-service="' . CuiHtml::e((string) $row['service']) . '"'
        . ' data-target-version="' . CuiHtml::e((string) $row['target_version']) . '"'
        . ' data-rollback-version="' . CuiHtml::e((string) $row['rollback_version']) . '"'
        . ' data-status="' . CuiHtml::e((string) $row['status']) . '"'
        . ' data-status-label="' . CuiHtml::e((string) $row['status_label']) . '"'
        . ' data-progress="' . (int) $row['steps_done'] . '/' . (int) $row['steps_total'] . '"'
        . ' tabindex="' . ($index === 0 ? '0' : '-1') . '">';
    echo '<th scope="row"><a class="link" href="' . CuiHtml::e((string) $row['detail_url']) . '" data-drill-open>' . CuiHtml::e((string) $row['drill_key']) . '</a></th>';
    echo '<td data-label="服务">' . CuiHtml::e((string) $row['service']) . '</td>';
    echo '<td data-label="目标版本">' . CuiHtml::e((string) $row['target_version']) . '</td>';
    echo '<td data-label="回滚版本">' . CuiHtml::e((string) $row['rollback_version']) . '</td>';
    echo '<td data-label="状态"><span class="badge">' . CuiHtml::e((string) $row['status_label']) . '</span></td>';
    echo '<td data-label="进度">' . (int) $row['steps_done'] . '/' . (int) $row['steps_total'] . '</td>';
    echo '<td data-label="操作"><button class="btn btn-sm" type="button" data-drill-open-btn>详情</button></td></tr>';
}
echo '</tbody></table>';
echo '<div class="drill-more">';
if ($model['has_more_drills']) {
    echo '<a class="btn btn-sm" data-drill-more href="' . CuiHtml::e((string) $model['drills_next_url']) . '">加载更多演练</a>';
} else {
    echo '<p class="hint" data-drill-runs-done>演练记录已全部加载（' . (int) $model['drill_count'] . ' 条）。</p>';
}
echo '</div></section>';

// 5. 筛选 -------------------------------------------------------------
echo '<section class="drill-section" id="drill-filters" data-drill-section="drill-filters" aria-label="演练筛选">';
echo '<form class="filter-bar drill-filter" data-drill-filter role="search" method="get" action="' . Cui::url('/admin/rollback-drill') . '">';
echo '<label class="sr-only" for="drill-q">按演练号或服务搜索</label>';
echo '<input class="input" id="drill-q" type="search" name="q" value="' . CuiHtml::e((string) $model['filters']['q']) . '" placeholder="演练号 / 服务" autocomplete="off" data-drill-q>';
echo '<label class="sr-only" for="drill-status-filter">演练状态</label><select class="input" id="drill-status-filter" name="status" data-drill-status-filter>';
foreach ($model['status_options'] as $value => $label) {
    echo '<option value="' . CuiHtml::e((string) $value) . '"' . ($model['filters']['status'] === (string) $value ? ' selected' : '') . '>' . CuiHtml::e((string) $label) . '</option>';
}
echo '</select>';
echo '<label class="sr-only" for="drill-service">服务名</label><input class="input" id="drill-service" type="text" name="service" value="' . CuiHtml::e((string) $model['filters']['service']) . '" placeholder="服务名（如 search-api）" autocomplete="off">';
echo CuiButton::render(['label' => '筛选', 'type' => 'submit']);
echo '<button class="btn btn-sm" type="reset" data-drill-reset>重置</button>';
echo '</form></section>';

// 6. 判定 -------------------------------------------------------------
echo '<section class="drill-section" id="verdict-panel" data-drill-section="verdict-panel" aria-labelledby="' . CuiHtml::e((string) $model['aria']['verdict']) . '">';
echo '<div class="section-head"><h2 id="' . CuiHtml::e((string) $model['aria']['verdict']) . '">演练判定</h2><span>基于校验点</span></div>';
echo '<div class="drill-verdict is-' . CuiHtml::e((string) $model['verdict']) . '" data-drill-verdict data-verdict="' . CuiHtml::e((string) $model['verdict']) . '" role="status" aria-live="polite">';
echo '<b>' . CuiHtml::e((string) $model['verdict_label']) . '</b>';
echo '<span>通过 ' . (int) $model['checks_passed'] . ' · 失败 ' . (int) $model['checks_failed'] . '</span>';
echo '<p class="hint">校验点为空时显示「待校验」；任一校验点失败则判定未通过并阻塞演练。</p>';
echo '</div></section>';

// 7. 演练日志 ---------------------------------------------------------
echo '<section class="drill-section" id="drill-timeline" data-drill-section="drill-timeline" aria-labelledby="' . CuiHtml::e((string) $model['aria']['log']) . '">';
echo '<div class="section-head"><h2 id="' . CuiHtml::e((string) $model['aria']['log']) . '">演练日志</h2><span>步骤与校验点时间线</span></div>';
$logRows = 0;
echo '<ol class="drill-timeline" data-drill-events>';
foreach ($model['steps'] as $step) {
    if ($step['finished_at'] === '') {
        continue;
    }
    $logRows++;
    echo '<li data-drill-log><time datetime="' . CuiHtml::e((string) $step['finished_at']) . '">' . CuiHtml::e((string) $step['finished_at']) . '</time>'
        . '<span class="badge">step ' . (int) $step['step_no'] . '</span><span>' . CuiHtml::e((string) $step['name']) . ' · ' . CuiHtml::e((string) $step['status_label']) . '</span></li>';
}
foreach ($model['checkpoints'] as $check) {
    $logRows++;
    echo '<li data-drill-log><time datetime="' . CuiHtml::e((string) $check['captured_at']) . '">' . CuiHtml::e((string) $check['captured_at']) . '</time>'
        . '<span class="badge ' . ($check['ok'] ? 'is-ok' : 'is-warn') . '">checkpoint</span><span>' . CuiHtml::e((string) $check['metric_label']) . ' 实测 ' . CuiHtml::e((string) $check['observed']) . ' / 基线 ' . CuiHtml::e((string) $check['baseline']) . '</span></li>';
}
echo '</ol>';
if ($logRows === 0) {
    echo '<p class="hint">暂无日志：开始演练并推进步骤后会在此显示。</p>';
}
echo '</section>';

// 8. 空/错/加载态 -----------------------------------------------------
echo '<section class="drill-section" id="state-region" data-drill-section="state-region" aria-label="状态区域">';
echo '<div class="drill-state" data-drill-state-region aria-busy="' . CuiHtml::e((string) $model['aria']['busy']) . '" style="min-height:' . (int) $layout['reserved_height_px'] . 'px">';
echo '<div class="drill-skeleton" data-drill-skeleton aria-hidden="true"' . ($model['loading'] ? '' : ' hidden') . '>';
for ($i = 0; $i < 3; $i++) {
    echo '<div class="drill-skeleton-row"></div>';
}
echo '</div>';
if ($model['error'] !== null) {
    echo '<div class="alert alert-warn" data-drill-error role="alert">' . CuiHtml::e((string) $model['error'])
        . ' <a class="link" href="' . CuiHtml::e((string) $model['retry_url']) . '">重试</a></div>';
}
if ($model['state'] === RollbackDrillPageData::STATE_LOADING) {
    echo '<p class="hint" data-drill-loading-hint>正在加载演练数据…</p>';
}
echo '</div></section>';

// 9. 键盘操作 ---------------------------------------------------------
echo '<section class="drill-section" id="keyboard-help" data-drill-section="keyboard-help" aria-labelledby="' . CuiHtml::e((string) $model['aria']['help']) . '">';
echo '<div class="section-head"><h2 id="' . CuiHtml::e((string) $model['aria']['help']) . '">键盘操作</h2><span>全部关键路径可键盘完成</span></div>';
echo '<details class="drill-help" data-drill-help><summary>查看快捷键（? 打开）</summary>';
echo '<table class="table"><caption class="sr-only">回滚演练键盘快捷键</caption><thead><tr><th scope="col">按键</th><th scope="col">行为</th></tr></thead><tbody>';
foreach ($model['interactions'] as $interaction) {
    echo '<tr data-drill-interaction="' . CuiHtml::e((string) $interaction['id']) . '"><th scope="row"><kbd>' . CuiHtml::e((string) $interaction['key']) . '</kbd></th>'
        . '<td>' . CuiHtml::e((string) $interaction['description']) . '</td></tr>';
}
echo '</tbody></table></details></section>';

// 10. 规则与契约 ------------------------------------------------------
echo '<section class="drill-section" id="rules-contract" data-drill-section="rules-contract" aria-label="规则与契约">';
echo '<div class="section-head"><h2>规则与契约</h2><span>API：<code>' . CuiHtml::e((string) $model['contract']['api_prefix']) . '</code></span></div>';
echo '<ul class="bullet-list" data-drill-rules>';
foreach ($model['rules'] as $rule) {
    echo '<li>' . CuiHtml::e($rule) . '</li>';
}
echo '</ul>';
echo '<p class="hint">错误码：' . CuiHtml::e(implode(' / ', $model['contract']['error_codes'])) . ' · 鉴权：' . CuiHtml::e((string) $model['contract']['auth']) . '</p>';
echo '</section>';

// 详情抽屉
echo '<dialog class="drill-drawer" id="' . CuiHtml::e((string) $model['aria']['drawer']) . '" data-drill-drawer aria-labelledby="drill-drawer-title">';
echo '<div class="drill-drawer-head"><h2 id="drill-drawer-title">演练详情</h2>';
echo '<button class="btn btn-sm" type="button" data-drill-drawer-close aria-label="关闭详情">关闭</button></div>';
echo '<dl class="drill-drawer-body">';
echo '<dt>演练</dt><dd data-drawer-key>—</dd><dt>服务</dt><dd data-drawer-service>—</dd>';
echo '<dt>目标版本</dt><dd data-drawer-target>—</dd><dt>回滚版本</dt><dd data-drawer-rollback>—</dd>';
echo '<dt>状态</dt><dd data-drawer-status>—</dd><dt>进度</dt><dd data-drawer-progress>—</dd></dl>';
echo '<div class="drill-drawer-actions">';
echo '<form method="post" action="' . Cui::url((string) $model['endpoints']['action']) . '" data-drill-drawer-start>' . Cui::csrfField()
    . '<input type="hidden" name="action" value="start"><input type="hidden" name="run_key" value="">'
    . CuiButton::render(['label' => '开始演练', 'type' => 'submit']) . '</form>';
echo '<form method="post" action="' . Cui::url((string) $model['endpoints']['action']) . '" data-drill-drawer-abort>' . Cui::csrfField()
    . '<input type="hidden" name="action" value="abort"><input type="hidden" name="run_key" value="">'
    . '<label class="sr-only" for="drill-abort-reason">中止原因</label>'
    . '<input class="input" id="drill-abort-reason" type="text" name="reason" placeholder="中止原因（必填）" maxlength="200" required>'
    . CuiButton::render(['label' => '中止演练', 'type' => 'submit', 'variant' => 'ghost']) . '</form>';
echo '</div></dialog>';
echo '</section>';
