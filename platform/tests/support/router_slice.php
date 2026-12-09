<?php
declare(strict_types=1);

/**
 * 从 Router 源码提取一个边界清晰的代码块，避免固定 substr 长度随代码增长而截断。
 *
 * @param string $router 源码
 * @param string $startNeedle 起始锚点
 * @param list<string> $endNeedles 结束锚点（取起始锚点后最早出现者；都不出现则到文件末尾）
 */
function router_slice(string $router, string $startNeedle, array $endNeedles = []): string
{    $start = strpos($router, $startNeedle);
    if ($start === false) {
        return '';
    }
    $end = null;
    foreach ($endNeedles as $needle) {
        if ($needle === '') {
            continue;
        }
        $pos = strpos($router, $needle, $start + strlen($startNeedle));
        if ($pos !== false && ($end === null || $pos < $end)) {
            $end = $pos;
        }
    }
    return substr($router, $start, $end === null ? strlen($router) - $start : $end - $start);
}

/**
 * 检查多个锚点按顺序出现（全部存在；任一缺失返回 false）。
 *
 * @param list<string> $needles
 */
function router_has_ordered(string $haystack, array $needles): bool
{
    $offset = 0;
    foreach ($needles as $needle) {
        if ($needle === '') {
            return false;
        }
        $pos = strpos($haystack, $needle, $offset);
        if ($pos === false) {
            return false;
        }
        $offset = $pos + strlen($needle);
    }
    return true;
}
