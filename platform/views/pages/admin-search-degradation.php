<?php
declare(strict_types=1);
/**
 * M04 F10 降级与兜底（/admin/search-degradation，需 admin.view）。
 *
 * 降级模式预览 + 健康矩阵 + 结果快照 + 探针历史；四态齐备。
 * 数据由 SearchFallbackService 组织；前端由 app.js 渐进增强
 * （模式 Tab 键盘切换、r 刷新状态、快照/历史异步翻页，无脚本时退化为链接）。
 */
$preview = (string) ($_GET['preview'] ?? '');
$override = [];
if (in_array($preview, SearchDegradationPageData::PREVIEWS, true)) {
    $override = match ($preview) {
        'normal' => ['search_ok' => true, 'cache_ok' => true, 'db_ok' => true],
        'cache_only' => ['search_ok' => false, 'cache_ok' => true, 'db_ok' => true],
        'db_fallback' => ['search_ok' => false, 'cache_ok' => false, 'db_ok' => true],
        default => ['search_ok' => false, 'cache_ok' => false, 'db_ok' => false],
    };
}
$snapshotQuery = [
    'q' => (string) ($_GET['q'] ?? ''),
    'cursor' => (string) ($_GET['cursor'] ?? ''),
    'limit' => SearchDegradationPageData::PAGE_SIZE,
];
$historyQuery = [
    'cursor' => (string) ($_GET['history_cursor'] ?? ''),
    'limit' => SearchDegradationPageData::PAGE_SIZE,
];
$dashboard = null;
$context = ['preview' => $preview];
if (Database::configured()) {
    try {
        $service = new SearchFallbackService(new PdoSearchFallbackRepository(Database::pdo()));
        $status = $service->safeStatus($override);
        $snapshots = $service->safeSnapshots($snapshotQuery);
        $history = $service->safeHistory($historyQuery);
        if (!$status['ok']) {
            throw new RuntimeException((string) ($status['error']['message'] ?? '降级状态不可用'));
        }
        $dashboard = [
            'status' => (array) $status['data'],
            'snapshots' => $snapshots['ok'] ? (array) $snapshots['data'] : ['items' => [], 'next_cursor' => null, 'has_more' => false],
            'history' => $history['ok'] ? (array) $history['data'] : ['items' => [], 'next_cursor' => null, 'has_more' => false],
        ];
        $context['source'] = 'sc_search_fallback_result';
        if (!$snapshots['ok'] || !$history['ok']) {
            $context['state'] = SearchDegradationPageData::STATE_ERROR;
            $context['error'] = (string) (($snapshots['error']['message'] ?? null) ?: ($history['error']['message'] ?? '快照数据暂时不可用'));
        }
    } catch (Throwable) {
        $dashboard = SearchDegradationPageData::emptyDashboard();
        $context = ['state' => SearchDegradationPageData::STATE_ERROR, 'error' => '降级与兜底服务暂时不可用，请稍后重试', 'preview' => $preview];
    }
} else {
    $dashboard = SearchDegradationPageData::demoDashboard();
    $context['source'] = 'demo';
    if ($override !== []) {
        try {
            $dashboard['status'] = (new SearchFallbackService())->status($override);
        } catch (Throwable) {
            // 预览参数非法时保留默认状态
        }
    }
}
$model = SearchDegradationPageData::build($dashboard, ['q' => $snapshotQuery['q']], $context);
$layout = $model['layout'];

echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '运营后台', 'href' => '/admin/orders'], ['label' => '降级与兜底']]);
echo CuiPageHeader::render([
    'title' => '降级与兜底',
    'subtitle' => '主搜索 → 缓存快照 → 数据库直查 → 仅筛选 的逐级降级；本页只读，预览模式不写库。',
    'actions' => [
        CuiButton::render(['label' => '搜索埋点', 'icon' => 'chart', 'href' => '/admin/search-analytics']),
        CuiButton::render(['label' => '搜索缓存', 'icon' => 'database', 'href' => '/admin/search-cache']),
    ],
]);

echo '<div class="degradation-banner" data-degradation-banner data-mode="' . CuiHtml::e($model['mode']) . '" role="status" aria-live="polite">';
echo '<div class="degradation-banner-main"><span class="pill">' . ($model['preview'] !== null ? '预览' : '当前') . '</span><b data-degradation-mode-label>' . CuiHtml::e((string) $model['mode_label']) . '</b>';
echo '<p data-degradation-mode-desc>' . CuiHtml::e((string) $model['mode_description']) . '</p></div>';
echo '<ul class="degradation-meta"><li>关键词：<b>' . ($model['allow_keyword'] ? '允许' : '禁用') . '</b></li>'
    . '<li>结果上限：<b>' . (int) $model['max_results'] . '</b></li>'
    . '<li>缓存 TTL：<b>' . (int) $model['ttl'] . 's</b></li></ul>';
if ($model['notice'] !== '') {
    echo '<p class="degradation-notice" data-degradation-notice>' . CuiHtml::e((string) $model['notice']) . '</p>';
}
echo '</div>';

echo '<div class="kpis" data-degradation-kpis>';
foreach ($model['kpis'] as $kpi) {
    echo '<div class="kpi" data-kpi="' . CuiHtml::e((string) $kpi['key']) . '"><b>' . CuiHtml::e((string) $kpi['value']) . '</b>'
        . '<span>' . CuiHtml::e((string) $kpi['label']) . '</span><em>' . CuiHtml::e((string) $kpi['hint']) . '</em></div>';
}
echo '</div>';

echo '<section class="service-panel degradation-panel" id="search-degradation" data-search-degradation data-degradation-state="' . CuiHtml::e($model['state']) . '"'
    . ' data-degradation-status-endpoint="' . CuiHtml::e((string) $model['status_endpoint']) . '"'
    . ' data-degradation-history-endpoint="' . CuiHtml::e((string) $model['history_endpoint']) . '"'
    . ' data-degradation-snapshots-endpoint="' . CuiHtml::e((string) $model['snapshots_endpoint']) . '"'
    . ' aria-labelledby="degradation-heading">';
echo '<div class="section-head"><h2 id="degradation-heading">降级模式预览</h2><span>数据源：<code>' . CuiHtml::e((string) $model['source']) . '</code>'
    . ' · 更新于 <time data-degradation-updated datetime="' . CuiHtml::e((string) $model['generated_at']) . '">' . CuiHtml::e((string) $model['generated_at']) . '</time></span></div>';
echo '<div class="degradation-tabs" role="tablist" id="' . CuiHtml::e($model['aria']['tablist']) . '" aria-label="降级模式预览" data-degradation-tabs>';
foreach ($model['tabs'] as $index => $tab) {
    echo '<a class="degradation-tab' . ($tab['active'] ? ' is-active' : '') . '" role="tab" id="degradation-tab-' . CuiHtml::e((string) $tab['mode']) . '"'
        . ' data-degradation-mode-tab data-mode="' . CuiHtml::e((string) $tab['mode']) . '"'
        . ' data-preview-label="' . CuiHtml::e((string) $tab['label']) . '"'
        . ' data-preview-desc="' . CuiHtml::e((string) $tab['description']) . '"'
        . ' href="' . CuiHtml::e((string) $tab['href']) . '" aria-selected="' . ($tab['active'] ? 'true' : 'false') . '"'
        . ' tabindex="' . ($tab['active'] || ($index === 0 && $model['preview'] === null && $model['mode'] === 'normal') ? '0' : '-1') . '">'
        . CuiHtml::e((string) $tab['label']) . '</a>';
}
echo '</div>';
echo '<div class="degradation-toolbar">'
    . '<button class="btn btn-sm" type="button" data-degradation-refresh>刷新状态</button>'
    . '<a class="link" data-degradation-clear-preview href="' . Cui::url('/admin/search-degradation') . '"' . ($model['preview'] === null ? ' hidden' : '') . '>清除预览</a>'
    . '<p class="sr-only" id="' . CuiHtml::e($model['aria']['live']) . '" data-degradation-live aria-live="polite" aria-atomic="true"></p></div>';

echo '<div class="deg-auto" data-degradation-autorefresh'
    . ' data-degradation-backoff="' . CuiHtml::e(implode(',', DegradationRefreshPolicy::BACKOFF_SECONDS)) . '"'
    . ' data-degradation-max-attempts="' . DegradationRefreshPolicy::MAX_ATTEMPTS . '"'
    . ' data-degradation-min-delay="' . DegradationRefreshPolicy::MIN_DELAY_SECONDS . '"'
    . ' data-degradation-max-delay="' . DegradationRefreshPolicy::MAX_DELAY_SECONDS . '">'
    . '<button class="btn btn-sm" id="degradation-auto-toggle" type="button" data-degradation-auto-toggle aria-pressed="true">暂停自动刷新</button>'
    . '<button class="btn btn-sm btn-ghost" id="degradation-retry" type="button" data-degradation-retry>立即重试</button>'
    . '<span class="deg-auto-status" data-degradation-auto-status role="status">自动刷新已开启</span>'
    . '<span class="hint" data-degradation-shortcuts>A 自动刷新 · T 立即重试 · r 刷新状态</span>'
    . '</div>';
echo '<div class="alert alert-warn" data-degradation-offline role="alert" hidden>网络已断开：已暂停自动刷新，恢复联网后会自动继续。</div>';

echo '<div class="degradation-health" data-degradation-health>';
foreach ([['search', '主搜索', $model['health']['search_ok']], ['cache', '结果缓存', $model['health']['cache_ok']], ['db', '数据库', $model['health']['db_ok']]] as [$key, $label, $ok]) {
    echo '<div class="degradation-health-card" data-health="' . CuiHtml::e($key) . '" data-ok="' . ($ok ? 'true' : 'false') . '">'
        . '<span class="dot' . ($ok ? ' is-ok' : ' is-down') . '" aria-hidden="true"></span>'
        . '<b>' . CuiHtml::e($label) . '</b><span>' . ($ok ? '可用' : '不可用') . '</span></div>';
}
echo '<div class="degradation-health-card" data-health="lag"><b>索引延迟</b><span>' . (int) $model['health']['index_lag_seconds'] . 's</span>'
    . '<em>warn ' . (int) $model['lag_thresholds']['warn'] . 's / critical ' . (int) $model['lag_thresholds']['critical'] . 's</em></div>';
echo '</div>';

if ($model['error'] !== null) {
    echo '<div class="alert alert-warn" data-degradation-error role="alert">' . CuiHtml::e((string) $model['error']) . ' <a class="link" href="' . Cui::url('/admin/search-degradation') . '">重试</a></div>';
}
echo '<section id="' . CuiHtml::e($model['aria']['results']) . '" class="degradation-results" data-degradation-results aria-busy="' . CuiHtml::e($model['aria']['busy']) . '" style="min-height:' . (int) $layout['reserved_height_px'] . 'px">';
echo '<div class="degradation-skeleton" data-degradation-skeleton aria-hidden="true"' . ($model['loading'] ? '' : ' hidden') . '>';
for ($i = 0; $i < 3; $i++) {
    echo '<div class="degradation-skeleton-row"></div>';
}
echo '</div>';

echo '<form class="filter-bar" data-degradation-filter role="search" method="get" action="' . Cui::url('/admin/search-degradation') . '">';
echo '<label class="sr-only" for="degradation-q">快照查询词</label>';
echo '<input class="input" id="degradation-q" type="search" name="q" value="' . CuiHtml::e($model['filters']['q']) . '" placeholder="按快照查询词过滤" autocomplete="off">';
echo CuiButton::render(['label' => '筛选快照', 'type' => 'submit']);
if ($model['preview'] !== null) {
    echo '<input type="hidden" name="preview" value="' . CuiHtml::e((string) $model['preview']) . '">';
}
echo '</form>';

if ($model['state'] === SearchDegradationPageData::STATE_EMPTY) {
    echo CuiEmpty::render('暂无快照与探针', (string) $model['notice_text'], CuiButton::render(['label' => '返回运营后台', 'href' => '/admin/orders']));
}
echo '<table class="table degradation-table" id="degradation-snapshots" data-degradation-snapshots' . ($model['snapshot_rows'] === [] ? ' hidden' : '') . '>';
echo '<caption class="sr-only">最近可用结果快照（cache_key 幂等，过期只标记不删除）</caption>';
echo '<thead><tr><th scope="col">快照键</th><th scope="col">查询词</th><th scope="col">模式</th><th scope="col">结果数</th><th scope="col">过期时间</th></tr></thead><tbody data-degradation-snapshot-body>';
foreach ($model['snapshot_rows'] as $row) {
    echo '<tr data-degradation-row tabindex="-1">';
    echo '<td data-label="快照键"><code title="' . CuiHtml::e((string) $row['cache_key']) . '">' . CuiHtml::e((string) $row['cache_key_short']) . '</code></td>';
    echo '<td data-label="查询词">' . CuiHtml::e((string) ($row['query'] !== '' ? $row['query'] : '（空查询）')) . '</td>';
    echo '<td data-label="模式"><span class="badge">' . CuiHtml::e((string) $row['mode']) . '</span></td>';
    echo '<td data-label="结果数">' . (int) $row['result_count'] . '</td>';
    echo '<td data-label="过期时间">' . CuiHtml::e((string) $row['expires_at']) . ' <span class="badge' . ($row['expired'] ? ' is-warn' : '') . '">' . ($row['expired'] ? '已过期' : '可用') . '</span></td>';
    echo '</tr>';
}
echo '</tbody></table>';
echo '<div class="degradation-more">';
if ($model['has_more_snapshots']) {
    echo '<button class="btn btn-sm" type="button" data-degradation-more data-next-url="' . CuiHtml::e((string) $model['snapshot_next_url']) . '">加载更多快照</button>'
        . '<a class="link" data-degradation-more-fallback href="' . CuiHtml::e((string) $model['snapshot_next_url']) . '" hidden>加载更多（无脚本）</a>';
} else {
    echo '<p class="hint" data-degradation-snapshots-done>快照已全部加载（' . (int) $model['snapshot_count'] . ' 条）。</p>';
}
echo '</div>';
echo '</section>';

echo '<section class="service-panel degradation-history"><div class="section-head"><h3>健康探针历史</h3><span>' . (int) $model['history_count'] . ' 条 · 失败探针自动写入</span></div>';
if ($model['history_rows'] === []) {
    echo '<p class="hint">暂无探针记录；主搜索失败时自动记录 search_ok=false。</p>';
} else {
    echo '<ol class="degradation-timeline" data-degradation-history>';
    foreach ($model['history_rows'] as $row) {
        echo '<li data-degradation-history-row><time datetime="' . CuiHtml::e((string) $row['captured_at']) . '">' . CuiHtml::e((string) $row['captured_at']) . '</time>'
            . '<span class="badge">' . CuiHtml::e((string) ($row['mode'] !== '' ? $row['mode'] : 'probe')) . '</span>'
            . '<span>搜索 ' . ($row['search_ok'] ? '✓' : '✗') . ' · 缓存 ' . ($row['cache_ok'] ? '✓' : '✗') . ' · DB ' . ($row['db_ok'] ? '✓' : '✗') . '</span>'
            . '<span>延迟 ' . (int) $row['index_lag_seconds'] . 's</span></li>';
    }
    echo '</ol>';
}
if ($model['has_more_history']) {
    echo '<p class="degradation-more"><a class="btn btn-sm" data-degradation-history-more href="' . CuiHtml::e((string) $model['history_next_url']) . '">加载更早探针</a></p>';
}
echo '</section>';

echo '<section class="service-panel"><div class="section-head"><h3>降级规则</h3><span>键盘：←/→ 切换预览 · r 刷新 · Esc 清除预览</span></div><ul class="bullet-list">';
foreach (SearchDegradationPageData::rules() as $rule) {
    echo '<li>' . CuiHtml::e($rule) . '</li>';
}
echo '</ul></section>';
