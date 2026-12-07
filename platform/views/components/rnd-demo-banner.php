<?php
declare(strict_types=1);
/**
 * 研发管理演示数据提示条。
 *
 * 由页面在 `RndPageData::engine()` 之后 include；组件从 `$loaded` / `$rndLoaded`
 * 读取 source，明确区分「未配置 / 空库 / 查询失败 / 真实数据」，避免统一误报
 * 「数据库未配置」导致排障与写入预期混乱。
 */
$__rndPageLoaded = $loaded ?? $rndLoaded ?? [];
$__rndSource = (string) ($__rndPageLoaded['source'] ?? (($__rndPageLoaded['demo'] ?? false) ? 'demo_not_configured' : 'database'));
$__rndBanner = [
    'demo_not_configured' => '演示数据 · 数据库未配置',
    'demo_empty' => '演示数据 · 数据库暂无数据',
    'demo_error' => '演示数据 · 数据库查询失败，已回退',
][$__rndSource] ?? '';
if ($__rndBanner !== '') {
    echo '<div class="alert alert-info" role="status">' . CuiHtml::e($__rndBanner) . '</div>';
}
unset($__rndPageLoaded, $__rndSource, $__rndBanner);
