<?php
declare(strict_types=1);
/**
 * 问题中心共享导航（问题中心 / 提报问题 / 问题看板 / 全部问题一览 / 问题追踪 / 问题报告 / 导出 CSV）。
 * 被 issues / issue-new / issue-board / issue-report / issue-detail / issue-track 复用。
 */
$__issuePath = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/issues', PHP_URL_PATH) ?: '/issues');
$__issuePath = '/' . trim(str_replace('\\', '/', $__issuePath), '/');
$__issueIs = static function (string $key) use ($__issuePath): bool {
    return match ($key) {
        'new' => str_ends_with($__issuePath, '/issues/new'),
        'board' => str_ends_with($__issuePath, '/issues/board'),
        'overview' => str_ends_with($__issuePath, '/issues/overview'),
        'trace' => str_ends_with($__issuePath, '/issues/trace') || (bool) preg_match('#/issues/\d+/trace$#', $__issuePath),
        'report' => str_ends_with($__issuePath, '/issues/report'),
        'tasks' => str_ends_with($__issuePath, '/issues/tasks'),
        'detail' => (bool) preg_match('#/issues/\d+$#', $__issuePath),
        'track' => (bool) preg_match('#/issues/\d+/track$#', $__issuePath),
        default => str_ends_with($__issuePath, '/issues') || str_ends_with($__issuePath, '/admin/issues'),
    };
};
$__issueTabs = [
    ['key' => 'list', 'label' => '问题中心', 'href' => '/issues'],
    ['key' => 'new', 'label' => '提报问题', 'href' => '/issues/new'],
    ['key' => 'board', 'label' => '问题看板', 'href' => '/issues/board'],
    ['key' => 'overview', 'label' => '全部问题一览', 'href' => '/issues/overview'],
    ['key' => 'trace', 'label' => '问题追踪', 'href' => '/issues/trace'],
    ['key' => 'report', 'label' => '问题报告', 'href' => '/issues/report'],
    ['key' => 'tasks', 'label' => '任务中心', 'href' => '/issues/tasks'],
];
echo '<nav class="issue-tabs" aria-label="问题中心导航">';
echo '<div class="issue-tabs-main">';
foreach ($__issueTabs as $__tab) {
    $__on = $__issueIs($__tab['key']);
    if ($__tab['key'] === 'list' && ($__issueIs('detail') || $__issueIs('track'))) {
        $__on = true;
    }
    echo '<a class="issue-tab' . ($__on ? ' active' : '') . '" href="' . Cui::url($__tab['href']) . '"' . ($__on ? ' aria-current="page"' : '') . '>' . CuiHtml::e($__tab['label']) . '</a>';
}
if ($__issuePath === '/issues') {
    echo '<button type="button" class="issue-tab issue-filter-trigger" data-issue-filter-open aria-haspopup="dialog" aria-controls="issueFilterDialog">' . Cui::icon('filter') . '<span>问题筛选</span></button>';
}
echo '</div>';
echo '<a class="issue-tabs-export" href="' . Cui::url('/issues/export') . '">导出 CSV</a>';
echo '</nav>';
unset($__issuePath, $__issueIs, $__issueTabs, $__tab, $__on);
