<?php
declare(strict_types=1);

/**
 * 模板短函数。只有两个，避免污染全局命名空间：
 *
 *   <?= t('nav.home') ?>                     取文案（不转义）
 *   <?= te('nav.home') ?>                    取文案并 HTML 转义（模板默认用这个）
 *   <?= t('common.items', ['n' => 5]) ?>     带 {n} 占位符
 *
 * 键不存在时返回键名本身，便于开发期发现漏词；
 * bin/i18n-audit.php 会在发布前拦截缺失的键。
 */

if (!function_exists('t')) {
    /**
     * @param array<string,string|int|float> $args
     */
    function t(string $key, array $args = []): string
    {
        return I18n::t($key, $args);
    }
}

if (!function_exists('te')) {
    /**
     * @param array<string,string|int|float> $args
     */
    function te(string $key, array $args = []): string
    {
        return I18n::e($key, $args);
    }
}
