<?php
declare(strict_types=1);
/**
 * M04 F08 搜索缓存运维页（/admin/search-cache，需 admin.view）。
 *
 * 真实文件缓存读写：条目统计、预热查询、前缀失效（墓碑，不删文件）。
 * 无脚本时表单原样 POST 并重定向；有脚本时由 app.js 异步执行并播报
 * （aria-live、aria-busy、按钮 loading 态），四态齐备且 390px 不横向滚动。
 */
$tab = (string) ($_GET['tab'] ?? 'entries');
if (!in_array($tab, ['entries', 'policy'], true)) {
    $tab = 'entries';
}
$stats = [];
$entries = [];
$context = ['source' => 'file_cache'];
try {
    $cache = FileSearchCache::default();
    $stats = $cache->stats();
    $entries = $cache->entries(SearchCachePageData::ENTRY_LIMIT);
} catch (Throwable) {
    $stats = SearchCachePageData::demoStats();
    $entries = [];
    $context = ['state' => SearchCachePageData::STATE_ERROR, 'error' => '缓存目录不可写或不可用，请检查 platform/storage/cache 权限', 'source' => 'demo'];
}
$notice = Cui::flash('cache_notice');
$errorFlash = Cui::flash('cache_error');
if (is_string($errorFlash) && $errorFlash !== '' && !isset($context['error'])) {
    $context = ['state' => SearchCachePageData::STATE_ERROR, 'error' => $errorFlash, 'source' => $context['source'] ?? 'file_cache'];
}
if (is_string($notice) && $notice !== '') {
    $context['notice'] = $notice;
}
$model = SearchCachePageData::build($stats, $entries, [
    'tab' => $tab,
    'q' => (string) ($_GET['q'] ?? ''),
    'surface' => (string) ($_GET['surface'] ?? 'search'),
    'role' => (string) ($_GET['role'] ?? 'public'),
    'prefix' => (string) ($_GET['prefix'] ?? 's:search:'),
], $context);
$layout = $model['layout'];

echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '运营后台', 'href' => '/admin/orders'], ['label' => '搜索缓存']]);
echo CuiPageHeader::render([
    'title' => '搜索缓存',
    'subtitle' => '真实文件缓存：条目统计、预热与墓碑失效；本页不删除任何文件，过期条目只统计。',
    'actions' => [
        CuiButton::render(['label' => '搜索埋点', 'icon' => 'chart', 'href' => '/admin/search-analytics']),
        CuiButton::render(['label' => '降级与兜底', 'icon' => 'shield', 'href' => '/admin/search-degradation']),
    ],
]);
if ($model['notice'] !== '') {
    echo '<div class="alert alert-info" data-cache-notice role="status">' . CuiHtml::e((string) $model['notice']) . '</div>';
}

echo '<div class="kpis" data-cache-kpis>';
foreach ($model['kpis'] as $kpi) {
    echo '<div class="kpi" data-kpi="' . CuiHtml::e((string) $kpi['key']) . '"><b>' . CuiHtml::e((string) $kpi['value']) . '</b>'
        . '<span>' . CuiHtml::e((string) $kpi['label']) . '</span><em>' . CuiHtml::e((string) $kpi['hint']) . '</em></div>';
}
echo '</div>';

echo '<section class="service-panel cache-panel" id="search-cache" data-search-cache data-cache-state="' . CuiHtml::e($model['state']) . '"'
    . ' data-cache-prewarm-endpoint="' . CuiHtml::e((string) $model['prewarm_endpoint']) . '"'
    . ' data-cache-invalidate-endpoint="' . CuiHtml::e((string) $model['invalidate_endpoint']) . '"'
    . ' data-cache-stats-endpoint="' . CuiHtml::e((string) $model['stats_endpoint']) . '"'
    . ' aria-labelledby="cache-heading">';
echo '<div class="section-head"><h2 id="cache-heading">缓存操作与条目</h2><span>数据源：<code>' . CuiHtml::e((string) $model['source']) . '</code>'
    . ' · 目录：<code>' . CuiHtml::e((string) $model['stats']['dir']) . '</code>'
    . ' · key 示例：<code>' . CuiHtml::e((string) $model['key_example']) . '</code></span></div>';

echo '<div class="cache-grid">';
echo '<div class="cache-ops">';
echo '<form class="card cache-form" data-cache-prewarm method="post" action="' . Cui::url((string) $model['prewarm_endpoint']) . '">';
echo '<h3>预热查询</h3><p class="hint">按 SearchCachePolicy 生成 key 并写入文件缓存（真实写入）。</p>';
echo Cui::csrfField();
echo '<label for="cache-q">查询词</label>';
echo '<input class="input" id="cache-q" name="q" type="search" value="' . CuiHtml::e($model['form']['q']) . '" placeholder="如：电阻 0603" autocomplete="off" maxlength="120">';
echo '<label for="cache-surface">场景</label><select class="input" id="cache-surface" name="surface">';
foreach ($model['options']['surfaces'] as $surface) {
    echo '<option value="' . CuiHtml::e((string) $surface) . '"' . ($model['form']['surface'] === $surface ? ' selected' : '') . '>' . CuiHtml::e((string) $surface) . '</option>';
}
echo '</select>';
echo '<label for="cache-role">角色</label><select class="input" id="cache-role" name="role">';
foreach ($model['options']['roles'] as $role) {
    echo '<option value="' . CuiHtml::e((string) $role) . '"' . ($model['form']['role'] === $role ? ' selected' : '') . '>' . CuiHtml::e((string) $role) . '</option>';
}
echo '</select>';
echo CuiButton::render(['label' => '预热并写入缓存', 'variant' => 'primary', 'type' => 'submit']);
echo '<p class="hint cache-form-status" data-cache-prewarm-status role="status" aria-live="polite"></p>';
echo '</form>';

echo '<form class="card cache-form" data-cache-invalidate method="post" action="' . Cui::url((string) $model['invalidate_endpoint']) . '">';
echo '<h3>前缀失效</h3><p class="hint">写入墓碑时间戳使前缀内条目立即未命中，不删除文件。</p>';
echo Cui::csrfField();
echo '<label for="cache-prefix">失效前缀</label><select class="input" id="cache-prefix" name="prefix">';
foreach ($model['prefix_options'] as $prefix) {
    echo '<option value="' . CuiHtml::e((string) $prefix) . '"' . ($model['form']['prefix'] === $prefix ? ' selected' : '') . '>'
        . CuiHtml::e((string) ($model['prefix_labels'][$prefix] ?? $prefix)) . '</option>';
}
echo '</select>';
echo CuiButton::render(['label' => '使该前缀失效', 'type' => 'submit']);
echo '<p class="hint cache-form-status" data-cache-invalidate-status role="status" aria-live="polite"></p>';
echo '</form>';
echo '</div>';

echo '<div class="cache-main">';
echo '<div class="cache-toolbar">';
echo '<div class="cache-tabs" role="tablist" id="' . CuiHtml::e($model['aria']['tablist']) . '" aria-label="缓存视图" data-cache-tabs>';
foreach ($model['tabs'] as $index => $item) {
    echo '<a class="cache-tab' . ($item['active'] ? ' is-active' : '') . '" role="tab" id="cache-tab-' . CuiHtml::e((string) $item['tab']) . '" data-cache-tab data-tab="' . CuiHtml::e((string) $item['tab']) . '"'
        . ' href="' . CuiHtml::e((string) $item['href']) . '" aria-selected="' . ($item['active'] ? 'true' : 'false') . '"'
        . ' aria-controls="cache-panel-' . CuiHtml::e((string) $item['tab']) . '"'
        . ' tabindex="' . ($item['active'] ? '0' : '-1') . '">' . CuiHtml::e((string) $item['label']) . '</a>';
}
echo '</div>';
echo '<button class="btn btn-sm" type="button" data-cache-refresh>刷新统计</button>';
echo '<a class="link cache-reset" data-cache-reset href="' . Cui::url('/admin/search-cache') . '">重置</a>';
echo '<p class="sr-only" id="' . CuiHtml::e($model['aria']['live']) . '" data-cache-live aria-live="polite" aria-atomic="true"></p>';
echo '</div>';

echo '<div class="cache-panel-body" id="cache-panel-entries" role="tabpanel" aria-labelledby="cache-tab-entries"' . ($model['tab'] === 'entries' ? '' : ' hidden') . '>';
if ($model['error'] !== null) {
    echo '<div class="alert alert-warn" data-cache-error role="alert">' . CuiHtml::e((string) $model['error']) . ' <a class="link" href="' . Cui::url('/admin/search-cache') . '">重试</a></div>';
}
echo '<div id="' . CuiHtml::e($model['aria']['results']) . '" data-cache-results aria-busy="' . CuiHtml::e($model['aria']['busy']) . '" style="min-height:' . (int) $layout['reserved_height_px'] . 'px">';
echo '<div class="cache-skeleton" data-cache-skeleton aria-hidden="true"' . ($model['loading'] ? '' : ' hidden') . '><div class="cache-skeleton-row"></div><div class="cache-skeleton-row"></div><div class="cache-skeleton-row"></div></div>';
if ($model['state'] === SearchCachePageData::STATE_EMPTY) {
    echo CuiEmpty::render('缓存为空', (string) $model['notice_text'], CuiButton::render(['label' => '去搜索页', 'href' => '/search']));
}
echo '<table class="table cache-table" data-cache-entries' . ($model['rows'] === [] ? ' hidden' : '') . '>';
echo '<caption class="sr-only">文件缓存条目（最多 ' . SearchCachePageData::ENTRY_LIMIT . ' 条，按写入时间倒序）</caption>';
echo '<thead><tr><th scope="col">缓存键</th><th scope="col">TTL</th><th scope="col">已存活</th><th scope="col">剩余</th><th scope="col">大小</th><th scope="col">状态</th></tr></thead><tbody data-cache-body>';
foreach ($model['rows'] as $row) {
    echo '<tr data-cache-row data-cache-state="' . CuiHtml::e((string) $row['state']) . '" tabindex="-1">';
    echo '<td data-label="缓存键"><code title="' . CuiHtml::e((string) $row['key']) . '">' . CuiHtml::e((string) $row['key_short']) . '</code></td>';
    echo '<td data-label="TTL">' . (int) $row['ttl'] . 's</td>';
    echo '<td data-label="已存活">' . (int) $row['age'] . 's</td>';
    echo '<td data-label="剩余">' . (int) $row['expires_in'] . 's</td>';
    echo '<td data-label="大小">' . CuiHtml::e(SearchCachePageData::bytes((int) $row['bytes'])) . '</td>';
    echo '<td data-label="状态"><span class="badge' . ($row['state'] === 'active' ? '' : ' is-warn') . '">' . CuiHtml::e((string) $row['state_label']) . '</span></td>';
    echo '</tr>';
}
echo '</tbody></table>';
echo '<p class="hint" data-cache-entries-count>共 ' . (int) $model['count'] . ' 个条目；过期与失效条目只统计，不自动清理。</p>';
echo '</div></div>';

echo '<div class="cache-panel-body" id="cache-panel-policy" role="tabpanel" aria-labelledby="cache-tab-policy"' . ($model['tab'] === 'policy' ? '' : ' hidden') . '>';
echo '<table class="table cache-policy-table"><caption class="sr-only">搜索缓存 TTL 分级策略</caption>';
echo '<thead><tr><th scope="col">类型</th><th scope="col">TTL</th><th scope="col">说明</th></tr></thead><tbody>';
foreach ($model['policy'] as $row) {
    echo '<tr><td data-label="类型">' . CuiHtml::e((string) $row['name']) . '</td><td data-label="TTL">' . ((int) $row['ttl'] === 0 ? '不缓存' : (int) $row['ttl'] . 's') . '</td><td data-label="说明">' . CuiHtml::e((string) $row['scene']) . '</td></tr>';
}
echo '</tbody></table>';
echo '<ul class="bullet-list">';
foreach (SearchCachePageData::rules() as $rule) {
    echo '<li>' . CuiHtml::e($rule) . '</li>';
}
echo '</ul>';
echo '<p class="hint">失效前缀：' . implode(' / ', array_map(static fn (string $p): string => '<code>' . CuiHtml::e($p) . '</code>', $model['invalidation_prefixes'])) . '</p>';
echo '</div></div>';
echo '</div></section>';
