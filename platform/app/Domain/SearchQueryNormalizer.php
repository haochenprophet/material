<?php
declare(strict_types=1);

/** 全站搜索查询归一化：全角转半角、压缩空白、去首尾标点空白。不改变语义。 */
final class SearchQueryNormalizer
{
    public static function normalize(string $query): string
    {
        $query = trim($query);
        if ($query === '') { return ''; }
        $query = str_replace(["\xc2\xa0", "\xe3\x80\x80"], ' ', $query);
        $converted = mb_convert_kana($query, 'as', 'UTF-8');
        if (is_string($converted)) { $query = $converted; }
        $query = (string) preg_replace('/\s+/u', ' ', $query);
        $query = preg_replace('/^[\s\p{P}\p{S}]+|[\s\p{P}\p{S}]+$/u', '', $query);
        return trim((string) $query);
    }
}
