<?php
declare(strict_types=1);

/** 文件与业务对象关联的策略、标签与可读 URL。 */
final class FileLinkPolicy
{
    /** @var array<string,string> */
    public const OBJECT_TYPES = [
        'material' => '物料',
        'listing' => '商品/报价',
        'category' => '品类',
        'order' => '订单',
        'issue' => '问题',
        'enterprise' => '企业',
        'project' => '项目',
        'comment' => '评论',
    ];

    /** @var array<string,string> */
    public const ROLES = [
        'image' => '图片',
        'datasheet' => '规格书',
        'drawing' => '图纸',
        'certificate' => '认证',
        'manual' => '手册',
        'attachment' => '附件',
        'other' => '其他',
    ];

    public static function objectType(string $type): string
    {
        $type = strtolower(trim($type));
        return isset(self::OBJECT_TYPES[$type]) ? $type : 'other';
    }

    public static function objectLabel(string $type): string
    {
        return self::OBJECT_TYPES[self::objectType($type)] ?? '其他对象';
    }

    public static function role(string $role): string
    {
        $role = strtolower(trim($role));
        return isset(self::ROLES[$role]) ? $role : 'attachment';
    }

    public static function roleLabel(string $role): string
    {
        return self::ROLES[self::role($role)] ?? '附件';
    }

    public static function objectUrl(string $type, string $id, string $fallback = ''): string
    {
        $type = self::objectType($type);
        $id = rawurlencode($id);
        return match ($type) {
            'listing', 'material' => '/p/' . $id,
            'issue' => '/issues/' . $id,
            'enterprise' => '/enterprises/' . $id,
            'project' => '/projects/' . $id,
            'category' => '/category/' . $id,
            'order' => '/buyer/orders',
            default => $fallback,
        };
    }
}
