<?php
declare(strict_types=1);

/** 全站搜索高亮：先 HTML 转义，再只高亮第一个关键词，避免 XSS。 */
final class SearchHighlighter
{
    public static function mark(string $text, string $query): string
    {
        $safe = CuiHtml::e($text);
        $query = trim($query);
        if ($query === '') { return $safe; }
        $needle = CuiHtml::e($query);
        if ($needle === '') { return $safe; }
        $result = preg_replace('/(' . preg_quote($needle, '/') . ')/iu', '<mark>$1</mark>', $safe, 1);
        return is_string($result) ? $result : $safe;
    }
}
