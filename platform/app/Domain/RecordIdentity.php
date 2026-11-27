<?php
declare(strict_types=1);

/**
 * 记录身份约定：uuid(BINARY(16)) + created_at/updated_at(DATETIME(3))。
 *
 * MySQL 8.0.13+ 允许表达式默认值（括号包裹），因此可由数据库自动生成：
 *   uuid       BINARY(16) NOT NULL DEFAULT (UUID_TO_BIN(UUID(),1))
 *   created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3)
 *   updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3)
 * 参考：MySQL 8.0 Data Type Default Values / Automatic Initialization / UUID_TO_BIN。
 *
 * 本类只提供 SQL 片段、校验与应用侧 UUID（v4）生成，不直接写库。
 */
final class RecordIdentity
{
    public const UUID_COLUMN = 'uuid';
    public const CREATED_COLUMN = 'created_at';
    public const UPDATED_COLUMN = 'updated_at';
    public const JOURNAL_COLUMN = 'recorded_at';

    /** 数据库自动生成 UUID 的列定义（BINARY(16)，时间有序交换位） */
    public static function uuidColumnSql(string $column = self::UUID_COLUMN): string
    {
        self::assertColumn($column);
        return '`' . $column . '` BINARY(16) NOT NULL DEFAULT (UUID_TO_BIN(UUID(),1))';
    }

    public static function createdAtSql(string $column = self::CREATED_COLUMN): string
    {
        self::assertColumn($column);
        return '`' . $column . '` DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3)';
    }

    public static function updatedAtSql(string $column = self::UPDATED_COLUMN): string
    {
        self::assertColumn($column);
        return '`' . $column . '` DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3)';
    }

    /** 应用侧 UUID v4（需要先取号再插入时才用；常规插入交给数据库默认值） */
    public static function v4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return self::format($bytes);
    }

    /** 32 位十六进制（BINARY(16) 的 HEX）→ 标准 UUID 字符串 */
    public static function fromBinHex(string $hex): string
    {
        $hex = strtolower(trim($hex));
        if (!preg_match('/^[0-9a-f]{32}$/', $hex)) {
            throw new InvalidArgumentException('不是 32 位 hex：' . $hex);
        }
        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
    }

    /** 标准 UUID 字符串 → 32 位 hex */
    public static function toBinHex(string $uuid): string
    {
        if (!self::isValid($uuid)) {
            throw new InvalidArgumentException('UUID 格式非法：' . $uuid);
        }
        return strtolower(str_replace('-', '', $uuid));
    }

    public static function isValid(string $uuid): bool
    {
        return (bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $uuid);
    }

    /** 插入时显式取值：uuid 由数据库默认值生成，读取可用 LAST_INSERT_ID 之外的 SELECT uuid */
    public static function selectUuidSql(string $table, string $pkColumn = 'id'): string
    {
        self::assertColumn($pkColumn);
        return 'SELECT HEX(`' . self::UUID_COLUMN . '`) AS uuid_hex FROM ' . $table . ' WHERE `' . $pkColumn . '` = ?';
    }

    public static function rules(): array
    {
        return [
            'uuid 用 BINARY(16) + 默认 (UUID_TO_BIN(UUID(),1))，由数据库自动生成',
            'created_at/updated_at 用 DATETIME(3)，默认 CURRENT_TIMESTAMP(3)，updated_at 自动刷新',
            '已有 varchar uuid 的表保留原列，另加 uuid_bin 回填并唯一索引',
            '只做 additive DDL；已存在的列/索引跳过（幂等）',
            '外部 dump 只生成评审补丁，不执行到任何库',
        ];
    }

    private static function assertColumn(string $column): void
    {
        if (!preg_match('/^[a-z][a-z0-9_]{1,63}$/', $column)) {
            throw new InvalidArgumentException('非法列名：' . $column);
        }
    }

    private static function format(string $bytes): string
    {
        $hex = bin2hex($bytes);
        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
    }
}
