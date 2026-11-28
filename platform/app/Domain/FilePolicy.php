<?php
declare(strict_types=1);

/**
 * 文件管理统一策略（单点事实源）。
 *
 * 上传限制、可见性、分类、分享有效期、分页与存储根目录都集中在这里，
 * 避免 Router / Repository / View / 测试各自硬编码导致漂移。
 * 只做纯策略计算，不访问数据库、不读写文件。
 */
final class FilePolicy
{
    /** 单文件上限 50MB（与 LocalFileStorage / UploadSecurityEngine 保持一致）。 */
    public const MAX_BYTES = 52428800;

    /** 每用户默认配额 1GB。 */
    public const DEFAULT_QUOTA_BYTES = 1073741824;

    /** 分享链接默认 24 小时，最长 7 天。 */
    public const SHARE_TTL_HOURS = 24;
    public const MAX_SHARE_TTL_HOURS = 168;

    /** 列表页默认/最大返回条数。 */
    public const PAGE_LIMIT = 100;
    public const MAX_PAGE_LIMIT = 200;

    /** 允许的分类（与 views/pages/files.php 下拉一致）。 */
    public const CATEGORIES = ['general', 'docs', 'image', 'contract', 'quality', 'material'];

    /** 可见性：private=仅自己；tenant=同企业；public=公开。 */
    public const VISIBILITIES = ['private', 'tenant', 'public'];

    /**
     * 允许的上传扩展名（与 UploadSecurityEngine / LocalFileStorage 白名单一致）。
     * html/htm 仅用于「规格书」类资料：预览走转义源码、下载强制 attachment，绝不在浏览器内联执行。
     */
    public const EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'pdf', 'csv', 'txt', 'zip', 'docx', 'xlsx', 'html', 'htm'];

    /** 允许在浏览器内联渲染的类型；其余类型强制 attachment 下载。 */
    public const INLINE_MIMES = [
        'image/jpeg', 'image/png', 'image/webp', 'image/gif',
        'application/pdf', 'text/plain', 'text/csv',
    ];

    /** 支持在线编辑的扩展名（纯文本类；Office/PDF 不做服务端编辑）。 */
    public const EDITABLE_EXTENSIONS = ['txt', 'csv'];

    /** 文本预览上限 1MB，编辑保存上限 2MB（避免把大文件塞进浏览器表单）。 */
    public const PREVIEW_MAX_BYTES = 1048576;
    public const EDIT_MAX_BYTES = 2097152;

    /** 预览页展示的版本历史条数。 */
    public const VERSION_LIMIT = 10;

    /** @var array<string,string> */
    private const CATEGORY_LABELS = [
        'general' => '通用',
        'docs' => '文档',
        'image' => '图片',
        'contract' => '合同',
        'quality' => '质检',
        'material' => '物料文件',
    ];

    /** @var array<string,string> */
    private const VISIBILITY_LABELS = [
        'private' => '仅自己',
        'tenant' => '同企业',
        'public' => '公开',
    ];

    /** @return list<string> */
    public static function categories(): array
    {
        return self::CATEGORIES;
    }

    public static function categoryLabel(string $category): string
    {
        return self::CATEGORY_LABELS[$category] ?? $category;
    }

    /** 未识别的分类回落到 general，避免写入任意字符串。 */
    public static function normalizeCategory(string $category): string
    {
        $category = strtolower(trim($category));
        return in_array($category, self::CATEGORIES, true) ? $category : 'general';
    }

    /** 非法可见性抛异常（默认 private）。 */
    public static function normalizeVisibility(string $visibility): string
    {
        $visibility = strtolower(trim($visibility));
        if (!in_array($visibility, self::VISIBILITIES, true)) {
            throw new InvalidArgumentException('可见性非法');
        }
        return $visibility;
    }

    public static function visibilityLabel(string $visibility): string
    {
        return self::VISIBILITY_LABELS[$visibility] ?? $visibility;
    }

    /** 分享时长限制在 1 小时到 7 天之间，防止 0/负值/超长分享。 */
    public static function clampShareTtl(int $hours): int
    {
        return max(1, min(self::MAX_SHARE_TTL_HOURS, $hours));
    }

    /** 列表分页上限，防止被要求一次拉全库。 */
    public static function clampLimit(int $limit): int
    {
        return max(1, min(self::MAX_PAGE_LIMIT, $limit));
    }

    public static function clampOffset(int $offset): int
    {
        return max(0, $offset);
    }

    /** upload 表单 accept 属性。 */
    public static function acceptAttribute(): string
    {
        return implode(',', array_map(static fn (string $ext): string => '.' . $ext, self::EXTENSIONS));
    }

    /**
     * 内容存储根目录。默认 storage/files；
     * 允许 FILES_STORAGE_PATH 覆盖，仅用于隔离测试/多实例部署。
     */
    public static function storageRoot(): string
    {
        $override = getenv('FILES_STORAGE_PATH');
        if (is_string($override) && trim($override) !== '') {
            return rtrim(trim($override), "/\\");
        }
        return PLATFORM_PATH . '/storage/files';
    }

    /** 大小格式化（列表展示用）。 */
    public static function formatBytes(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2) . ' MB';
        }
        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 1) . ' KB';
        }
        return max(0, $bytes) . ' B';
    }

    /** 文件扩展名（小写，不含点）。 */
    public static function extensionOf(string $filename): string
    {
        return strtolower((string) pathinfo(str_replace('\\', '/', $filename), PATHINFO_EXTENSION));
    }

    /** 该 MIME 是否允许内联预览（其余一律 attachment 下载，防 XSS/嗅探）。 */
    public static function isInlineMime(string $mime): bool
    {
        return in_array(strtolower(trim($mime)), self::INLINE_MIMES, true);
    }

    /** 是否支持在线编辑：仅所有者 + 文本类扩展名 + 文本 MIME。 */
    public static function isEditable(string $filename, string $mime): bool
    {
        $ext = self::extensionOf($filename);
        $mime = strtolower(trim($mime));
        return in_array($ext, self::EDITABLE_EXTENSIONS, true)
            && ($mime === 'text/plain' || $mime === 'text/csv');
    }

    /** 预览类型：image / pdf / text / csv / markup / other。 */
    public static function previewKind(string $filename, string $mime): string
    {
        $mime = strtolower(trim($mime));
        $ext = self::extensionOf($filename);
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true) && str_starts_with($mime, 'image/')) {
            return 'image';
        }
        if ($ext === 'pdf' && $mime === 'application/pdf') {
            return 'pdf';
        }
        if ($ext === 'csv' && in_array($mime, ['text/csv', 'text/plain'], true)) {
            return 'csv';
        }
        if ($ext === 'txt' && in_array($mime, ['text/plain'], true)) {
            return 'text';
        }
        // HTML 规格书只做「转义源码」预览，永远不内联执行/渲染。
        if (in_array($ext, ['html', 'htm'], true) && $mime === 'text/html') {
            return 'markup';
        }
        return 'other';
    }

    /** 编辑器的语言标签（仅用于 UI 提示）。 */
    public static function editorLanguage(string $filename): string
    {
        return match (self::extensionOf($filename)) {
            'csv' => 'CSV（逗号分隔文本）',
            'txt' => '纯文本',
            default => '文本',
        };
    }
}
