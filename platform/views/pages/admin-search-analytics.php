<?php
declare(strict_types=1);
/**
 * M04 F09 搜索埋点看板（/admin/search-analytics，需 admin.view）。
 *
 * 四态（ready/loading/empty/error）+ KPI + 事件表 + 热词/零结果榜。
 * 数据由 SearchAnalyticsService 组织；前端由 app.js 渐进增强
 * （/admin/search-analytics/events.json 异步翻页，无脚本时退化为链接翻页）。
 */
$rawQuery = [
    'event' => (string) ($_GET['event'] ?? ''),
    'surface' => (string) ($_GET['surface'] ?? ''),
    'q' => (string) ($_GET['q'] ?? ''),
    'window' => (string) ($_GET['window'] ?? '24h'),
    'cursor' => (string) ($_GET['cursor'] ?? ''),
    'limit' => SearchAnalyticsPageData::PAGE_SIZE,
];
$dashboard = null;
$context = [];
if (Database::configured()) {
    try {
        $service = new SearchAnalyticsService(new PdoSearchEventRepository(Database::pdo()));
        $result = $service->safeDashboard($rawQuery);
        if ($result['ok']) {
            $dashboard = (array) $result['data'];
            $context['source'] = 'sc_search_event';
        } else {
            $dashboard = SearchAnalyticsPageData::emptyDashboard();
            $context = ['state' => SearchAnalyticsPageData::STATE_ERROR, 'error' => (string) ($result['error']['message'] ?? '搜索埋点数据暂时不可用')];
        }
    } catch (Throwable) {
        $dashboard = SearchAnalyticsPageData::emptyDashboard();
        $context = ['state' => SearchAnalyticsPageData::STATE_ERROR, 'error' => '搜索埋点服务暂时不可用，请稍后重试'];
    }
} else {
    $dashboard = SearchAnalyticsPageData::demoDashboard($rawQuery);
    $context['source'] = 'demo';
}
$query = is_array($dashboard['query'] ?? null) ? $dashboard['query'] : $rawQuery;
$model = SearchAnalyticsPageData::build($dashboard, $query, $context);
$layout = $model['layout'];
$currentHref = '/admin/search-analytics' . (static function () use ($model): string {
    $params = array_filter([
        'q' => $model['filters']['q'],
        'event' => $model['filters']['event'],
        'surface' => $model['filters']['surface'],
        'window' => $model['filters']['window'],
    ], static fn (string $v): bool => $v !== '');
    return $params === [] ? '' : '?' . http_build_query($params);
})();

echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '运营后台', 'href' => '/admin/orders'], ['label' => '搜索埋点']]);
echo CuiPageHeader::render([
    'title' => '搜索埋点看板',
    'subtitle' => '搜索请求 / 结果点击 / 零结果事件；event_id 幂等写入，看板只读不修改埋点数据。',
    'actions' => [
        CuiButton::render(['label' => '降级与兜底', 'icon' => 'shield', 'href' => '/admin/search-degradation']),
        CuiButton::render(['label' => '搜索缓存', 'icon' => 'database', 'href' => '/admin/search-cache']),
    ],
]);

echo '<div class="kpis analytics-kpis" data-analytics-kpis>';
foreach ($model['kpis'] as $kpi) {
    echo '<div class="kpi" data-kpi="' . CuiHtml::e((string) $kpi['key']) . '"><b>' . CuiHtml::e((string) $kpi['value']) . '</b>'
        . '<span>' . CuiHtml::e((string) $kpi['label']) . '</span><em>' . CuiHtml::e((string) $kpi['hint']) . '</em></div>';
}
echo '</div>';

echo '<section class="service-panel analytics-panel" id="search-analytics" data-search-analytics data-analytics-state="' . CuiHtml::e($model['state']) . '"'
    . ' data-analytics-endpoint="' . CuiHtml::e((string) $model['endpoint']) . '" aria-labelledby="analytics-heading" style="min-height:' . (int) $layout['reserved_height_px'] . 'px">';
echo '<div class="section-head"><h2 id="analytics-heading">事件明细</h2><span>数据源：<code>' . CuiHtml::e((string) $model['source']) . '</code> · 窗口：' . CuiHtml::e((string) ($model['options']['windows'][$model['filters']['window']] ?? $model['filters']['window'])) . '</span></div>';

echo '<form class="filter-bar analytics-filters" data-analytics-filters role="search" method="get" action="' . Cui::url('/admin/search-analytics') . '">';
echo '<label class="sr-only" for="analytics-q">查询词</label>';
echo '<input class="input" id="analytics-q" data-analytics-search type="search" name="q" value="' . CuiHtml::e($model['filters']['q']) . '" placeholder="搜索查询词（支持部分匹配）" autocomplete="off">';
echo '<label class="sr-only" for="analytics-event">事件类型</label>';
echo '<select class="input" id="analytics-event" name="event">';
echo '<option value="">全部事件</option>';
foreach ($model['options']['events'] as $value => $label) {
    echo '<option value="' . CuiHtml::e((string) $value) . '"' . ($model['filters']['event'] === $value ? ' selected' : '') . '>' . CuiHtml::e((string) $label) . '</option>';
}
echo '</select>';
echo '<label class="sr-only" for="analytics-surface">场景</label>';
echo '<select class="input" id="analytics-surface" name="surface">';
echo '<option value="">全部场景</option>';
foreach ($model['options']['surfaces'] as $surface) {
    echo '<option value="' . CuiHtml::e((string) $surface) . '"' . ($model['filters']['surface'] === $surface ? ' selected' : '') . '>' . CuiHtml::e((string) $surface) . '</option>';
}
echo '</select>';
echo '<label class="sr-only" for="analytics-window">时间窗口</label>';
echo '<select class="input" id="analytics-window" name="window">';
foreach ($model['options']['windows'] as $value => $label) {
    echo '<option value="' . CuiHtml::e((string) $value) . '"' . ($model['filters']['window'] === $value ? ' selected' : '') . '>' . CuiHtml::e((string) $label) . '</option>';
}
echo '</select>';
echo CuiButton::render(['label' => '筛选', 'variant' => 'primary', 'type' => 'submit']);
echo '<a class="link analytics-reset" data-analytics-reset href="' . Cui::url('/admin/search-analytics') . '">重置</a>';
echo '</form>';

echo '<div class="analytics-tabs" role="tablist" id="' . CuiHtml::e($model['aria']['tablist']) . '" aria-label="事件类型筛选" data-analytics-tabs>';
foreach ($model['tabs'] as $index => $tab) {
    echo '<a class="analytics-tab' . ($tab['active'] ? ' is-active' : '') . '" role="tab" id="analytics-tab-' . CuiHtml::e((string) $tab['event']) . '"'
        . ' data-analytics-tab data-event="' . CuiHtml::e((string) $tab['event']) . '"'
        . ' href="' . CuiHtml::e((string) $tab['href']) . '"'
        . ' aria-selected="' . ($tab['active'] ? 'true' : 'false') . '"'
        . ' tabindex="' . ($tab['active'] || ($model['filters']['event'] === '' && $index === 0) ? '0' : '-1') . '">'
        . CuiHtml::e((string) $tab['label']) . ' <span class="count">' . (int) $tab['count'] . '</span></a>';
}
echo '</div>';

if ($model['error'] !== null) {
    echo '<div class="alert alert-warn analytics-state" data-analytics-error role="alert">' . CuiHtml::e((string) $model['error'])
        . ' <a class="link" href="' . CuiHtml::e($currentHref) . '">重试</a></div>';
}

echo '<section id="' . CuiHtml::e($model['aria']['results']) . '" class="analytics-results" data-analytics-results aria-busy="' . CuiHtml::e($model['aria']['busy']) . '" style="min-height:' . (int) $layout['reserved_height_px'] . 'px">';
echo '<div class="analytics-skeleton" data-analytics-skeleton aria-hidden="true"' . ($model['loading'] ? '' : ' hidden') . '>';
for ($i = 0; $i < 4; $i++) {
    echo '<div class="analytics-skeleton-row"></div>';
}
echo '</div>';
if ($model['state'] === SearchAnalyticsPageData::STATE_EMPTY) {
    echo CuiEmpty::render('暂无埋点事件', (string) $model['notice'], CuiButton::render(['label' => '重置筛选', 'href' => '/admin/search-analytics']));
}
echo '<table class="table analytics-table" id="' . CuiHtml::e($model['aria']['table']) . '" data-analytics-table' . ($model['rows'] === [] ? ' hidden' : '') . '>';
echo '<caption class="sr-only">搜索埋点事件明细（最多 ' . (int) $model['page_size'] . ' 条/页，按键 id 倒序）</caption>';
echo '<thead><tr><th scope="col">时间</th><th scope="col">事件</th><th scope="col">查询词</th><th scope="col">场景</th><th scope="col">点击位置</th></tr></thead>';
echo '<tbody data-analytics-tbody>';
foreach ($model['rows'] as $row) {
    echo '<tr data-analytics-row data-event="' . CuiHtml::e((string) $row['event']) . '" tabindex="-1">';
    echo '<td data-label="时间"><time datetime="' . CuiHtml::e((string) $row['occurred_at']) . '">' . CuiHtml::e((string) $row['occurred_at']) . '</time></td>';
    echo '<td data-label="事件"><span class="badge">' . CuiHtml::e((string) $row['event_label']) . '</span></td>';
    echo '<td data-label="查询词"><a data-analytics-open class="link" href="' . CuiHtml::e((string) $row['detail_url']) . '">' . CuiHtml::e((string) ($row['query'] !== '' ? $row['query'] : '（空查询）')) . '</a></td>';
    echo '<td data-label="场景"><code>' . CuiHtml::e((string) $row['surface']) . '</code></td>';
    echo '<td data-label="点击位置">' . CuiHtml::e((string) $row['click']) . '</td>';
    echo '</tr>';
}
echo '</tbody></table>';
echo '<div class="analytics-more">';
if ($model['has_more']) {
    echo '<button class="btn btn-sm" type="button" data-analytics-more data-endpoint="' . CuiHtml::e((string) $model['endpoint']) . '">加载更多</button>';
    echo '<a class="link analytics-more-fallback" data-analytics-more-fallback href="' . CuiHtml::e((string) $model['next_url']) . '" hidden>加载更多（无脚本）</a>';
} else {
    echo '<p class="hint" data-analytics-done>已加载全部 ' . (int) $model['count'] . ' 条事件。</p>';
}
echo '</div>';
echo '<p class="sr-only" id="' . CuiHtml::e($model['aria']['live']) . '" data-analytics-live aria-live="polite" aria-atomic="true"></p>';
echo '</section>';
echo '</section>';

echo '<div class="analytics-grid">';
echo '<section class="service-panel"><div class="section-head"><h3>高频查询词</h3><span>Top ' . count($model['top_queries']) . '</span></div>';
if ($model['top_queries'] === []) {
    echo '<p class="hint">窗口内暂无查询词。</p>';
} else {
    echo '<ol class="analytics-rank">';
    foreach ($model['top_queries'] as $item) {
        echo '<li><code>' . CuiHtml::e((string) ($item['query'] ?? '')) . '</code><span>' . (int) ($item['count'] ?? 0) . ' 次</span></li>';
    }
    echo '</ol>';
}
echo '</section>';
echo '<section class="service-panel"><div class="section-head"><h3>零结果查询</h3><span>' . count($model['zero_results']) . ' 个词</span></div>';
if ($model['zero_results'] === []) {
    echo '<p class="hint">窗口内没有零结果，搜索召回健康。</p>';
} else {
    echo '<ul class="analytics-zero">';
    foreach ($model['zero_results'] as $item) {
        echo '<li><code>' . CuiHtml::e((string) ($item['query'] ?? '')) . '</code><span>' . (int) ($item['count'] ?? 0) . ' 次</span></li>';
    }
    echo '</ul>';
}
echo '</section>';
echo '</div>';

echo '<section class="service-panel"><div class="section-head"><h3>口径与交互</h3><span>键盘：/ 聚焦 · Esc 重置 · ↑/↓ 行导航 · ←/→ 切 Tab · Enter 打开</span></div><ul class="bullet-list">';
foreach (SearchAnalyticsPageData::rules() as $rule) {
    echo '<li>' . CuiHtml::e($rule) . '</li>';
}
echo '</ul></section>';
