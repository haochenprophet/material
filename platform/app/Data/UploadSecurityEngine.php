<?php
declare(strict_types=1);

/** Upload security: size, extension/MIME allowlist, magic bytes, filename and path traversal guards. */
final class UploadSecurityEngine
{
    private const ALLOWED = [
        'jpg' => ['image/jpeg', "FFD8FF"],
        'jpeg' => ['image/jpeg', "FFD8FF"],
        'png' => ['image/png', "89504E47"],
        'webp' => ['image/webp', "52494646"],
        'gif' => ['image/gif', "47494638"],
        'pdf' => ['application/pdf', "25504446"],
        'csv' => ['text/csv', null],
        'txt' => ['text/plain', null],
        'zip' => ['application/zip', "504B0304"],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', "504B0304"],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', "504B0304"],
        // HTML 规格书：仅作为「下载/转义预览」资料，永远不内联渲染（见 FilePolicy::INLINE_MIMES）。
        'html' => ['text/html', null],
        'htm' => ['text/html', null],
    ];

    public function validate(string $filename, int $size, string $mime, string $headBytes, int $maxBytes = 52428800): array
    {
        if ($filename === '' || str_contains($filename, "\0")) { throw new InvalidArgumentException('文件名非法'); }
        if ($size < 1 || $size > $maxBytes) { throw new InvalidArgumentException('文件大小非法'); }
        $base = basename(str_replace('\\', '/', $filename));
        if ($base !== $filename || str_contains($filename, '..') || str_contains($filename, '/') || str_contains($filename, '\\')) { throw new InvalidArgumentException('路径穿越拒绝'); }
        $ext = strtolower(pathinfo($base, PATHINFO_EXTENSION));
        if (!isset(self::ALLOWED[$ext])) { throw new InvalidArgumentException('扩展名不允许'); }
        $expectedMime = self::ALLOWED[$ext][0];
        if (strtolower($mime) !== $expectedMime) { throw new InvalidArgumentException('MIME 与扩展名不匹配'); }
        $magic = self::ALLOWED[$ext][1];
        if ($magic !== null && strtoupper(substr(bin2hex($headBytes), 0, strlen($magic))) !== strtoupper($magic)) { throw new InvalidArgumentException('文件头不匹配'); }
        $safe = preg_replace('/[^\p{L}\p{N}._-]+/u', '_', $base) ?: 'file';
        return ['safe_name' => $safe, 'ext' => $ext, 'mime' => $expectedMime, 'size' => $size];
    }

    public function isImage(string $ext): bool
    {
        return in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true);
    }
}
