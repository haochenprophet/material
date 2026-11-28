<?php
declare(strict_types=1);

/** Local content-addressed file storage (upload/download staging). */
final class LocalFileStorage
{
    /** 上限与 FilePolicy / UploadSecurityEngine 共享同一事实源。 */
    private const MAX_BYTES = FilePolicy::MAX_BYTES;

    public function __construct(private readonly string $root)
    {
        if (!is_dir($this->root) && !mkdir($this->root, 0775, true) && !is_dir($this->root)) { throw new RuntimeException('文件存储目录不可创建'); }
    }

    /** @param array{tmp_name:string,size:int,error:int,name:string,type?:string} $file @return array{path:string,size:int,sha256:string,name:string,mime:string} */
    public function store(array $file, string $mime = ''): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) { throw new RuntimeException('上传失败 code=' . (int) ($file['error'] ?? -1)); }
        $size = (int) ($file['size'] ?? 0);
        if ($size < 1 || $size > self::MAX_BYTES) { throw new RuntimeException('文件大小超限'); }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_file($tmp) || !is_uploaded_file($tmp)) { throw new RuntimeException('临时文件非法'); }
        $mime = $mime !== '' ? $mime : (string) ($file['type'] ?? 'application/octet-stream');
        $head = (string) file_get_contents($tmp, false, null, 0, 8);
        $validated = (new UploadSecurityEngine())->validate((string) ($file['name'] ?? 'file'), $size, $mime, $head, self::MAX_BYTES);
        $name = $validated['safe_name'];
        $mime = $validated['mime'];
        $sha = hash_file('sha256', $tmp);
        $dir = $this->root . DIRECTORY_SEPARATOR . substr($sha, 0, 2) . DIRECTORY_SEPARATOR . substr($sha, 2, 2);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) { throw new RuntimeException('分片目录不可创建'); }
        $target = $dir . DIRECTORY_SEPARATOR . $sha;
        if (!is_file($target)) {
            if (!move_uploaded_file($tmp, $target)) { throw new RuntimeException('文件落盘失败'); }
        }
        return ['path' => substr($sha, 0, 2) . '/' . substr($sha, 2, 2) . '/' . $sha, 'size' => $size, 'sha256' => $sha, 'name' => $name, 'mime' => strtolower($mime)];
    }

    public function absolute(string $relative): string
    {
        if (!preg_match('#^[a-f0-9]{2}/[a-f0-9]{2}/[a-f0-9]{64}$#', $relative)) { throw new RuntimeException('存储路径非法'); }
        return $this->root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
    }

    public function read(string $relative): string
    {
        $path = $this->absolute($relative);
        if (!is_file($path)) { throw new RuntimeException('文件不存在'); }
        return $path;
    }

    /** 读取文本内容；超过 $maxBytes 直接拒绝（避免把超大文件读进内存/编辑器）。 */
    public function readContents(string $relative, int $maxBytes = FilePolicy::PREVIEW_MAX_BYTES): string
    {
        $path = $this->read($relative);
        $size = @filesize($path);
        if (!is_int($size) || $size < 0) { throw new RuntimeException('文件大小读取失败'); }
        if ($size > $maxBytes) { throw new RuntimeException('文件过大，不支持在线读取'); }
        $contents = @file_get_contents($path);
        if (!is_string($contents)) { throw new RuntimeException('文件读取失败'); }
        return $contents;
    }

    /**
     * 写入“服务端生成”的内容（在线编辑保存），仍按 SHA-256 内容寻址、不覆盖已有文件。
     * 仅允许可编辑的文本扩展名，含 NUL 的内容直接拒绝。
     *
     * @return array{path:string,size:int,sha256:string}
     */
    public function storeContents(string $contents, string $extension): array
    {
        $extension = strtolower(trim($extension));
        if (!in_array($extension, FilePolicy::EDITABLE_EXTENSIONS, true)) { throw new InvalidArgumentException('该类型不支持在线保存'); }
        $size = strlen($contents);
        if ($size < 1 || $size > FilePolicy::MAX_BYTES) { throw new RuntimeException('文件大小超限'); }
        if (str_contains($contents, "\0")) { throw new InvalidArgumentException('文本内容包含非法字符'); }
        $sha = hash('sha256', $contents);
        $dir = $this->root . DIRECTORY_SEPARATOR . substr($sha, 0, 2) . DIRECTORY_SEPARATOR . substr($sha, 2, 2);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) { throw new RuntimeException('分片目录不可创建'); }
        $target = $dir . DIRECTORY_SEPARATOR . $sha;
        if (!is_file($target)) {
            // 先写临时文件再原子改名，避免并发保存产生半截文件。
            $tmp = $target . '.tmp.' . bin2hex(random_bytes(6));
            if (@file_put_contents($tmp, $contents, LOCK_EX) === false) { @unlink($tmp); throw new RuntimeException('文件落盘失败'); }
            @chmod($tmp, 0644);
            if (!@rename($tmp, $target)) {
                @unlink($tmp);
                if (!is_file($target)) { throw new RuntimeException('文件落盘失败'); }
            }
        }
        return ['path' => substr($sha, 0, 2) . '/' . substr($sha, 2, 2) . '/' . $sha, 'size' => $size, 'sha256' => $sha];
    }
}
