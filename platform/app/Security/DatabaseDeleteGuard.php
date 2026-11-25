<?php
declare(strict_types=1);

/**
 * 数据库删除守卫（只读）。
 * 检测 SQL 中的删除/破坏性操作；不执行 SQL。
 */
final class DatabaseDeleteGuard
{
    /** @return array{blocked:bool,operations:list<string>,requires:string} */
    public static function inspect(string $sql): array
    {
        // 去掉行注释/块注释，避免注释中的关键词造成误报。
        $clean = (string) preg_replace('/--[^\r\n]*|#[^\r\n]*|\/\*.*?\*\//s', ' ', $sql);
        $ops = [];
        if (preg_match('/\bDELETE\b/i', $clean)) { $ops[] = 'DELETE'; }
        if (preg_match('/\bTRUNCATE\b/i', $clean)) { $ops[] = 'TRUNCATE'; }
        if (preg_match('/\bDROP\b/i', $clean)) { $ops[] = 'DROP'; }
        if (preg_match('/\bALTER\s+TABLE\b[\s\S]*\bDROP\b/i', $clean)) { $ops[] = 'ALTER_TABLE_DROP'; }
        if (preg_match('/\bON\s+DELETE\s+CASCADE\b/i', $clean)) { $ops[] = 'ON_DELETE_CASCADE'; }
        if (preg_match('/\bREPLACE\s+INTO\b/i', $clean)) { $ops[] = 'REPLACE_INTO'; }
        $ops = array_values(array_unique($ops));
        return [
            'blocked' => $ops !== [],
            'operations' => $ops,
            'requires' => $ops !== [] ? 'HUMAN_CONFIRMATION' : 'NONE',
        ];
    }
}
