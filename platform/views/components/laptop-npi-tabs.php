<?php
declare(strict_types=1);
/**
 * 全球笔记本 NPI 平台（v3.0）子导航。
 *
 * 六个页签：驾驶舱 / 项目 / 就绪总览 / 模板中心 / 知识库 / 系统集成。
 * 由 views/pages/laptop-npi*.php 复用；样式沿用 issue-tabs，不新增前端框架。
 * 当前页通过 aria-current="page" 标记，且每个页面最多命中一个当前项。
 */
$__laptopNpiPath = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/laptop-npi', PHP_URL_PATH) ?: '/laptop-npi');
$__laptopNpiPath = '/' . trim(str_replace('\\', '/', $__laptopNpiPath), '/');
$__laptopNpiActive = static function () use ($__laptopNpiPath): string {
    if ($__laptopNpiPath === '/laptop-npi') {
        return 'dashboard';
    }
    if (preg_match('#^/laptop-npi/programs(?:/\d+)?$#', $__laptopNpiPath) === 1) {
        return 'programs';
    }
    if (str_starts_with($__laptopNpiPath, '/laptop-npi/readiness')) {
        return 'readiness';
    }
    if (str_starts_with($__laptopNpiPath, '/laptop-npi/templates')) {
        return 'templates';
    }
    if (str_starts_with($__laptopNpiPath, '/laptop-npi/knowledge')) {
        return 'knowledge';
    }
    if (str_starts_with($__laptopNpiPath, '/laptop-npi/integration')) {
        return 'integration';
    }
    return '';
};
$__laptopNpiTabs = [
    ['key' => 'dashboard', 'label' => '驾驶舱', 'href' => '/laptop-npi'],
    ['key' => 'programs', 'label' => '项目', 'href' => '/laptop-npi/programs'],
    ['key' => 'readiness', 'label' => '就绪总览', 'href' => '/laptop-npi/readiness'],
    ['key' => 'templates', 'label' => '模板中心', 'href' => '/laptop-npi/templates'],
    ['key' => 'knowledge', 'label' => '知识库', 'href' => '/laptop-npi/knowledge'],
    ['key' => 'integration', 'label' => '系统集成', 'href' => '/laptop-npi/integration'],
];
$__laptopNpiCurrent = $__laptopNpiActive();
echo '<nav class="issue-tabs laptop-npi-tabs" aria-label="NPI 平台导航">';
echo '<div class="issue-tabs-main">';
foreach ($__laptopNpiTabs as $__laptopNpiTab) {
    $__laptopNpiOn = $__laptopNpiTab['key'] === $__laptopNpiCurrent;
    echo '<a class="issue-tab' . ($__laptopNpiOn ? ' active' : '') . '" href="' . Cui::url($__laptopNpiTab['href']) . '"'
        . ($__laptopNpiOn ? ' aria-current="page"' : '') . '>'
        . CuiHtml::e($__laptopNpiTab['label']) . '</a>';
}
echo '</div>';
echo '<a class="issue-tabs-export" href="' . Cui::url('/laptop-npi/knowledge') . '">调研依据</a>';
echo '</nav>';
unset(
    $__laptopNpiPath,
    $__laptopNpiActive,
    $__laptopNpiTabs,
    $__laptopNpiTab,
    $__laptopNpiOn,
    $__laptopNpiCurrent
);
