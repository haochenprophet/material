<?php
declare(strict_types=1);
/** 全站统一搜索：物料 / 需求 / 供应商 / 企业 / 项目 / 文件 / 问题。 */
$q = trim((string) ($_GET['q'] ?? ''));
$scope = (string) ($_GET['scope'] ?? 'all');
$page = max(1, (int) ($_GET['page'] ?? 1));
$statusFilter = mb_substr(trim((string) ($_GET['status'] ?? '')), 0, 40);
// 返回入口：优先显式 return（任务中心搜索框），其次站内 Referer，避免开放重定向。
$returnPath = trim((string) ($_GET['return'] ?? ''));
$returnPath = $returnPath !== '' ? Cui::safeInternalPath($returnPath, '') : '';
if ($returnPath === '' && $scope === 'tasks') { $returnPath = '/task-center'; }
$explicitReturn = $returnPath !== '';
$backHref = $explicitReturn ? $returnPath : '/';
$backLabel = $explicitReturn ? '返回任务中心' : '返回上一页';
$referer = trim((string) ($_SERVER['HTTP_REFERER'] ?? ''));
if ($referer !== '' && !$explicitReturn) {
    $ref = parse_url($referer);
    $selfHost = preg_replace('/:\d+$/', '', strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''))) ?? '';
    if (is_array($ref)
        && in_array(strtolower((string) ($ref['scheme'] ?? '')), ['http', 'https'], true)
        && strtolower((string) ($ref['host'] ?? '')) === $selfHost) {
        $refPath = (string) ($ref['path'] ?? '/');
        $refQuery = isset($ref['query']) ? '?' . $ref['query'] : '';
        $candidate = Cui::safeInternalPath($refPath . $refQuery, '/');
        if ($candidate !== '/') { $backHref = $candidate; }
    }
}
$scopes = UniversalSearchService::scopes();
$universal = null;
$notice = '';
if (Database::configured()) {
    try {
        $started = microtime(true);
        $limit = $scope === 'all' ? 40 : 20;
        $universal = (new UniversalSearchService(Database::pdo()))->search($q, $scope, Auth::user(), $limit, $page, ['status' => $statusFilter]);
        $scope = (string) ($universal['scope'] ?? $scope);
        $page = (int) ($universal['page'] ?? $page);
        (new UniversalSearchEventLogger(Database::pdo()))->log($q, $scope, (int) ($universal['total'] ?? 0), Auth::user(), (microtime(true) - $started) * 1000);
    } catch (Throwable $e) {
        $notice = UserError::message($e, '搜索暂不可用，请稍后重试');
    }
}

$searchLabel = $scope === 'tasks' ? '任务搜索' : '全站搜索';
$searchSubtitle = $scope === 'tasks'
    ? '在任务中心的全部任务、角色、职能、人员、项目、来源和状态中检索；可继续按范围精确筛选。'
    : '一次检索物料、需求、供应商、企业、项目、文件与问题；按范围可继续精确筛选。';
$crumbs = [['label' => '首页', 'href' => '/']];
if ($explicitReturn && $scope === 'tasks') {
    $crumbs[] = ['label' => '任务中心', 'href' => $returnPath];
}
$crumbs[] = ['label' => $searchLabel];
echo CuiBreadcrumb::render($crumbs);
echo CuiPageHeader::render([
    'title' => $q !== '' ? $searchLabel . '：' . $q : $searchLabel,
    'subtitle' => $searchSubtitle,
    'actions' => [
        CuiButton::render(['label' => $backLabel, 'icon' => 'back', 'href' => $backHref]),
        CuiButton::render(['label' => '精准物料搜索', 'icon' => 'search', 'href' => '/search' . ($q !== '' ? '?q=' . rawurlencode($q) : '')]),
    ],
]);
if ($notice !== '') { echo '<div class="alert alert-error">' . CuiHtml::e($notice) . '</div>'; }

echo '<form class="app-search app-search-page" action="' . Cui::url('/search/all') . '" method="get" role="search">';
echo Cui::icon('search');
echo '<input type="search" class="input" name="q" value="' . CuiHtml::e($q) . '" placeholder="' . CuiHtml::e(te('nav.global_search')) . '" aria-label="' . CuiHtml::e(te('nav.global_search')) . '" autofocus>';
echo '<input type="hidden" name="scope" value="' . CuiHtml::e($scope) . '">';
if ($explicitReturn) {
    echo '<input type="hidden" name="return" value="' . CuiHtml::e($returnPath) . '">';
}
if ($scope !== 'all') {
    echo '<input class="input" name="status" value="' . CuiHtml::e($statusFilter) . '" placeholder="状态筛选（可选）" aria-label="状态筛选">';
}
echo CuiButton::render(['label' => '搜索', 'variant' => 'primary', 'type' => 'submit', 'attrs' => ['class' => 'btn-sm']]);
echo '</form>';

echo '<nav class="search-scope-tabs" aria-label="搜索范围">';
$tabs = ['all' => '全部'] + array_map(static fn (array $meta): string => (string) $meta['label'], $scopes);
$returnQuery = $explicitReturn ? ['return' => $returnPath] : [];
foreach ($tabs as $key => $label) {
    $href = '/search/all?' . http_build_query(array_filter(array_merge(['q' => $q, 'scope' => $key, 'status' => $statusFilter], $returnQuery), static fn ($v): bool => $v !== ''));
    echo '<a class="search-scope-tab' . ($scope === $key ? ' is-active' : '') . '" href="' . Cui::url($href) . '">' . CuiHtml::e($label) . '</a>';
}
echo '</nav>';

if ($q === '') {
    echo CuiEmpty::render('输入关键词开始全站搜索', '可搜索料号、需求编号、供应商名称、企业、项目、文件名或问题编号。');
} elseif ($universal !== null && ($universal['error'] ?? '') !== '') {
    echo '<div class="alert alert-warn">' . CuiHtml::e((string) $universal['error']) . '</div>';
}
if ($q !== '' && $universal === null) {
    $backAction = '<a class="btn btn-primary" href="' . CuiHtml::e($backHref) . '">' . CuiHtml::e($backLabel) . '</a>';
    echo CuiEmpty::render('搜索暂不可用，请稍后重试', '当前搜索服务不可用，你可以返回上一页继续浏览。', $backAction);
}
if ($universal !== null && $q !== '') {
    $items = (array) ($universal['items'] ?? []);
    echo '<div class="section-head"><h2>' . CuiHtml::e((string) ($universal['label'] ?? '全站')) . '结果</h2><span>' . count($items) . ' 条</span></div>';
    if ($items === []) {
        $backAction = '<a class="btn btn-primary" href="' . CuiHtml::e($backHref) . '">' . CuiHtml::e($backLabel) . '</a>';
        echo CuiEmpty::render('没有找到匹配结果', '尝试更短的料号/编号，或切换到其它搜索范围。', $backAction);
        $suggestions = array_values((array) ($universal['suggestions'] ?? []));
        if ($suggestions !== []) {
            echo '<div class="search-suggestions"><b>试试：</b>';
            foreach ($suggestions as $suggestion) {
                $suggestHref = '/search/all?' . http_build_query(array_filter(array_merge(['q' => (string) $suggestion, 'scope' => $scope, 'status' => $statusFilter], $returnQuery), static fn ($v): bool => $v !== ''));
                echo '<a class="search-suggestion" href="' . Cui::url($suggestHref) . '">' . CuiHtml::e((string) $suggestion) . '</a>';
            }
            echo '</div>';
        }
    } else {
        $renderItem = static function (array $item) use ($q, $scope): void {
            $badge = trim((string) ($item['badge'] ?? ''));
            $target = (string) ($item['url'] ?? '/search/all');
            $clickHref = '/search/click?' . http_build_query(['q' => $q, 'scope' => (string) ($item['scope'] ?? $scope), 'id' => (string) ($item['id'] ?? ''), 'target' => $target]);
            echo '<a class="universal-result" href="' . Cui::url($clickHref) . '">';
            echo '<span class="universal-result-type">' . CuiHtml::e((string) (UniversalSearchService::scopes()[(string) ($item['scope'] ?? '')]['label'] ?? $item['scope'] ?? '')) . '</span>';
            echo '<span class="universal-result-copy"><b>' . SearchHighlighter::mark((string) ($item['title'] ?? ''), $q) . '</b><small>' . SearchHighlighter::mark((string) ($item['subtitle'] ?? ''), $q) . '</small></span>';
            if ($badge !== '') { echo '<span class="universal-result-badge">' . CuiHtml::e($badge) . '</span>'; }
            echo '</a>';
        };
        if ($scope === 'all') {
            $grouped = [];
            foreach ($items as $item) { $grouped[(string) ($item['scope'] ?? '')][] = $item; }
            foreach ($grouped as $groupScope => $groupItems) {
                $label = (string) (UniversalSearchService::scopes()[$groupScope]['label'] ?? $groupScope);
                echo '<section class="search-result-group"><div class="section-head"><h2>' . CuiHtml::e($label) . '</h2><span>' . count($groupItems) . ' 条</span></div>';
                foreach ($groupItems as $item) { $renderItem($item); }
                echo '</section>';
            }
        } else {
            echo '<div class="universal-results">';
            foreach ($items as $item) { $renderItem($item); }
            echo '</div>';
        }
    }
    $pages = (int) ($universal['pages'] ?? 1);
    if ($pages > 1) {
        echo '<nav class="search-pager" aria-label="搜索结果分页">';
        if ($page > 1) {
            $prevHref = '/search/all?' . http_build_query(array_filter(array_merge(['q' => $q, 'scope' => $scope, 'status' => $statusFilter, 'page' => $page - 1], $returnQuery), static fn ($v): bool => $v !== ''));
            echo '<a class="link" href="' . Cui::url($prevHref) . '">上一页</a>';
        }
        echo '<span>第 ' . $page . ' / ' . $pages . ' 页 · 共 ' . (int) ($universal['total'] ?? 0) . ' 条</span>';
        if (!empty($universal['has_more'])) {
            $nextHref = '/search/all?' . http_build_query(array_filter(array_merge(['q' => $q, 'scope' => $scope, 'status' => $statusFilter, 'page' => $page + 1], $returnQuery), static fn ($v): bool => $v !== ''));
            echo '<a class="link" href="' . Cui::url($nextHref) . '">下一页</a>';
        }
        echo '</nav>';
    }
}
