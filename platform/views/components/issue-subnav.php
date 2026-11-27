<?php
declare(strict_types=1);
/**
 * 问题工作台二级导航：概览 / 5W2H 追踪 / 问题 Trace / 时间线。
 * 依赖当前页面的 $issue（数组，含 id）。
 */
$__issueSubId = (int) ($issue['id'] ?? 0);
$__issueSubPath = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '');
$__issueSubPath = '/' . trim(str_replace('\\', '/', $__issueSubPath), '/');
$__isTrack = str_ends_with($__issueSubPath, '/track');
$__isTrace = str_ends_with($__issueSubPath, '/trace');
$__isOverview = !$__isTrack && !$__isTrace;
$__subTabs = [
    ['key' => 'overview', 'label' => '概览', 'href' => '/issues/' . $__issueSubId, 'on' => $__isOverview],
    ['key' => 'track', 'label' => '5W2H 追踪', 'href' => '/issues/' . $__issueSubId . '/track', 'on' => $__isTrack],
    ['key' => 'trace', 'label' => '问题 Trace', 'href' => '/issues/' . $__issueSubId . '/trace', 'on' => $__isTrace],
];
echo '<nav class="issue-subnav" aria-label="问题工作台导航">';
foreach ($__subTabs as $__subTab) {
    echo '<a class="issue-subnav-item' . ($__subTab['on'] ? ' active' : '') . '" href="' . Cui::url($__subTab['href']) . '"' . ($__subTab['on'] ? ' aria-current="page"' : '') . '>' . CuiHtml::e($__subTab['label']) . '</a>';
}
echo '<a class="issue-subnav-item" href="' . Cui::url('/issues/' . $__issueSubId . '#issue-timeline') . '">时间线</a>';
echo '</nav>';
unset($__issueSubId, $__issueSubPath, $__isTrack, $__isTrace, $__isOverview, $__subTabs, $__subTab);
