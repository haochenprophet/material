<?php
declare(strict_types=1);
/**
 * 研发程序（v2）子导航：驾驶舱 / 研发程序 / Final Items / 职能矩阵 / 系统集成。
 *
 * 被 /rnd、/rnd/programs、/rnd/programs/{id}、/rnd/final-items、/rnd/disciplines、
 * /rnd/integration 复用；样式沿用 issue-tabs，不新增前端框架。
 * 当前页通过 aria-current="page" 标记，且每个页面最多命中一个当前项。
 */
$__rndProgramPath = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/rnd', PHP_URL_PATH) ?: '/rnd');
$__rndProgramPath = '/' . trim(str_replace('\\', '/', $__rndProgramPath), '/');
$__rndProgramActive = static function () use ($__rndProgramPath): string {
    if ($__rndProgramPath === '/rnd') {
        return 'dashboard';
    }
    if (preg_match('#^/rnd/programs(?:/\d+)?$#', $__rndProgramPath) === 1) {
        return 'programs';
    }
    if (str_starts_with($__rndProgramPath, '/rnd/final-items')) {
        return 'final-items';
    }
    if (str_starts_with($__rndProgramPath, '/rnd/excellence')) {
        return 'excellence';
    }
    if (str_starts_with($__rndProgramPath, '/rnd/disciplines')) {
        return 'disciplines';
    }
    if (str_starts_with($__rndProgramPath, '/rnd/integration')) {
        return 'integration';
    }
    // v1 交付管理页面（需求/缺陷/迭代/发布/度量）不命中程序导航，避免出现两个“当前页”。
    return '';
};
$__rndProgramTabs = [
    ['key' => 'dashboard', 'label' => '驾驶舱', 'href' => '/rnd'],
    ['key' => 'programs', 'label' => '研发程序', 'href' => '/rnd/programs'],
    ['key' => 'final-items', 'label' => 'Final Items', 'href' => '/rnd/final-items'],
    ['key' => 'excellence', 'label' => '产品卓越', 'href' => '/rnd/excellence'],
    ['key' => 'disciplines', 'label' => '职能矩阵', 'href' => '/rnd/disciplines'],
    ['key' => 'integration', 'label' => '系统集成', 'href' => '/rnd/integration'],
];
$__rndProgramCurrent = $__rndProgramActive();
echo '<nav class="issue-tabs rnd-program-tabs" aria-label="研发程序导航">';
echo '<div class="issue-tabs-main">';
foreach ($__rndProgramTabs as $__rndProgramTab) {
    $__rndProgramOn = $__rndProgramTab['key'] === $__rndProgramCurrent;
    echo '<a class="issue-tab' . ($__rndProgramOn ? ' active' : '') . '" href="' . Cui::url($__rndProgramTab['href']) . '"'
        . ($__rndProgramOn ? ' aria-current="page"' : '') . '>'
        . CuiHtml::e($__rndProgramTab['label']) . '</a>';
}
echo '</div>';
echo '<a class="issue-tabs-export" href="' . Cui::url('/rnd/metrics') . '">研发度量</a>';
echo '</nav>';
unset(
    $__rndProgramPath,
    $__rndProgramActive,
    $__rndProgramTabs,
    $__rndProgramTab,
    $__rndProgramOn,
    $__rndProgramCurrent
);
