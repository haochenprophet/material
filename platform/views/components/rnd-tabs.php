<?php
declare(strict_types=1);
/**
 * 研发管理共享导航（驾驶舱 / 项目 / 需求 / 缺陷 / 迭代 / 发布 / 度量）。
 * 被 views/pages/rnd*.php 复用；样式沿用 issue-tabs，避免新增前端框架。
 */
$__rndPath = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/rnd', PHP_URL_PATH) ?: '/rnd');
$__rndPath = '/' . trim(str_replace('\\', '/', $__rndPath), '/');
$__rndActive = static function () use ($__rndPath): string {
    if ($__rndPath === '/rnd') { return 'dashboard'; }
    if (preg_match('#^/rnd/projects(?:/\d+)?$#', $__rndPath) === 1) { return 'projects'; }
    if (str_starts_with($__rndPath, '/rnd/requirements')) { return 'requirements'; }
    if (str_starts_with($__rndPath, '/rnd/defects')) { return 'defects'; }
    if (str_starts_with($__rndPath, '/rnd/iterations')) { return 'iterations'; }
    if (str_starts_with($__rndPath, '/rnd/releases')) { return 'releases'; }
    if (str_starts_with($__rndPath, '/rnd/metrics')) { return 'metrics'; }
    return 'dashboard';
};
$__rndTabs = [
    ['key' => 'dashboard', 'label' => '研发驾驶舱', 'href' => '/rnd'],
    ['key' => 'projects', 'label' => '研发项目', 'href' => '/rnd/projects'],
    ['key' => 'requirements', 'label' => '需求池', 'href' => '/rnd/requirements'],
    ['key' => 'defects', 'label' => '缺陷管理', 'href' => '/rnd/defects'],
    ['key' => 'iterations', 'label' => '迭代管理', 'href' => '/rnd/iterations'],
    ['key' => 'releases', 'label' => '发布管理', 'href' => '/rnd/releases'],
    ['key' => 'metrics', 'label' => '研发度量', 'href' => '/rnd/metrics'],
];
$__rndCurrent = $__rndActive();
echo '<nav class="issue-tabs rnd-tabs" aria-label="研发管理导航">';
echo '<div class="issue-tabs-main">';
foreach ($__rndTabs as $__tab) {
    $__on = $__tab['key'] === $__rndCurrent;
    echo '<a class="issue-tab' . ($__on ? ' active' : '') . '" href="' . Cui::url($__tab['href']) . '"' . ($__on ? ' aria-current="page"' : '') . '>' . CuiHtml::e($__tab['label']) . '</a>';
}
echo '</div>';
echo '<a class="issue-tabs-export" href="' . Cui::url('/rnd/metrics') . '">研发度量</a>';
echo '</nav>';
echo CuiSectionSearch::render('rnd', '', '搜索研发程序 / 项目 / 需求 / 缺陷 / 物料 / BOM');
unset($__rndPath, $__rndActive, $__rndTabs, $__tab, $__on, $__rndCurrent);
