<?php
declare(strict_types=1);

/**
 * 用户自定义头像存储。
 *
 * 不写数据库：按「用户 ID / 账号」生成稳定 key，图片存 public/uploads/avatars，
 * 元数据存 storage/avatars。这样演示账号与 DB 账号都能自定义头像，且不会影响
 * 现有 users 表结构。删除/重置只切换元数据，不物理删除旧文件。
 */
final class AvatarService
{
    public const MAX_BYTES = 2097152;
    private const MIME_EXT = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];

    private string $publicRoot;
    private string $metaRoot;
    private string $urlBase;

    public function __construct(?string $publicRoot = null, ?string $metaRoot = null, string $urlBase = '/uploads/avatars')
    {
        $this->publicRoot = rtrim($publicRoot ?? (defined('PUBLIC_PATH') ? PUBLIC_PATH . '/uploads/avatars' : sys_get_temp_dir() . '/avatars'), '/\\');
        $this->metaRoot = rtrim($metaRoot ?? (defined('STORAGE_PATH') ? STORAGE_PATH . '/avatars' : sys_get_temp_dir() . '/avatar-meta'), '/\\');
        $this->urlBase = '/' . trim($urlBase, '/');
    }

    /** @param array{id?:int|string|null,account?:string,role?:string} $user */
    public function keyForUser(array $user): string
    {
        $identity = (string) ($user['id'] ?? '') . '|' . (string) ($user['account'] ?? '');
        return substr(hash('sha256', $identity . '|' . APP_RELEASE_ID), 0, 32);
    }

    /** @param array{id?:int|string|null,account?:string,role?:string} $user
     *  @return array{custom:bool,url:string,key:string,mime:string,updated_at:string}|null */
    public function current(array $user): ?array
    {
        $key = $this->keyForUser($user);
        $meta = $this->readMeta($key);
        if (!is_array($meta) || empty($meta['custom'])) {
            return null;
        }
        $path = $this->publicRoot . '/' . $key . '/' . (string) ($meta['filename'] ?? '');
        if (!is_file($path) || !is_readable($path)) {
            return null;
        }
        return [
            'custom' => true,
            'url' => $this->urlBase . '/' . rawurlencode($key) . '/' . rawurlencode((string) $meta['filename']) . '?v=' . (int) (@filemtime($path) ?: time()),
            'key' => $key,
            'mime' => (string) ($meta['mime'] ?? 'image/png'),
            'updated_at' => (string) ($meta['updated_at'] ?? ''),
        ];
    }

    /**
     * @param array{name?:string,type?:string,tmp_name?:string,error?:int,size?:int} $file
     * @param array{id?:int|string|null,account?:string,role?:string} $user
     * @return array{custom:bool,url:string,key:string,mime:string,updated_at:string}
     */
    public function saveUpload(array $file, array $user): array
    {
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException('头像上传失败（错误码 ' . $error . '）');
        }
        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0 || $size > self::MAX_BYTES) {
            throw new InvalidArgumentException('头像大小必须在 1 字节到 2MB 之间');
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_file($tmp) || !is_readable($tmp)) {
            throw new InvalidArgumentException('头像临时文件不可读');
        }
        $mime = $this->detectMime($tmp);
        if (!isset(self::MIME_EXT[$mime])) {
            throw new InvalidArgumentException('仅支持 JPG / PNG / WebP / GIF 头像');
        }
        $info = @getimagesize($tmp);
        if (!is_array($info) || (int) ($info[0] ?? 0) < 1 || (int) ($info[1] ?? 0) < 1) {
            throw new InvalidArgumentException('文件不是有效图片');
        }
        $key = $this->keyForUser($user);
        $dir = $this->publicRoot . '/' . $key;
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('头像目录不可写');
        }
        $filename = 'avatar-' . date('YmdHis') . '-' . bin2hex(random_bytes(4)) . '.' . self::MIME_EXT[$mime];
        $target = $dir . '/' . $filename;
        if (!move_uploaded_file($tmp, $target)) {
            // CLI/测试环境没有 HTTP 上传上下文时允许直接复制；生产环境仍走 move_uploaded_file。
            if (!@copy($tmp, $target)) {
                throw new RuntimeException('头像保存失败');
            }
        }
        @chmod($target, 0644);
        $this->writeMeta($key, [
            'custom' => true,
            'filename' => $filename,
            'mime' => $mime,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        return $this->current($user) ?? throw new RuntimeException('头像保存后读取失败');
    }

    /** 恢复为平台身份头像；不删除旧文件，只关闭 custom 标记。 */
    public function useRoleAvatar(array $user): void
    {
        $key = $this->keyForUser($user);
        $meta = $this->readMeta($key) ?? [];
        $meta['custom'] = false;
        $meta['updated_at'] = date('Y-m-d H:i:s');
        $this->writeMeta($key, $meta);
    }

    private function detectMime(string $path): string
    {
        $mime = '';
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $mime = (string) finfo_file($finfo, $path);
                finfo_close($finfo);
            }
        }
        if ($mime === '') {
            $mime = (string) (@mime_content_type($path) ?: '');
        }
        return strtolower(trim(explode(';', $mime)[0]));
    }

    /** @return array<string,mixed>|null */
    private function readMeta(string $key): ?array
    {
        $file = $this->metaRoot . '/' . $key . '.json';
        if (!is_file($file)) {
            return null;
        }
        $data = json_decode((string) file_get_contents($file), true);
        return is_array($data) ? $data : null;
    }

    /** @param array<string,mixed> $meta */
    private function writeMeta(string $key, array $meta): void
    {
        if (!is_dir($this->metaRoot) && !mkdir($this->metaRoot, 0775, true) && !is_dir($this->metaRoot)) {
            throw new RuntimeException('头像元数据目录不可写');
        }
        $file = $this->metaRoot . '/' . $key . '.json';
        if (file_put_contents($file, json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX) === false) {
            throw new RuntimeException('头像元数据保存失败');
        }
    }
}
