<?php
declare(strict_types=1);

/** Local content-addressed file storage (upload/download staging). */
final class LocalFileStorage
{
    private const MAX_BYTES = 52428800; // 50MB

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
        $allowed = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'application/pdf', 'text/plain', 'text/csv', 'application/zip', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/octet-stream'];
        if (!in_array(strtolower($mime), $allowed, true)) { throw new RuntimeException('文件类型不允许'); }
        $sha = hash_file('sha256', $tmp);
        $name = basename((string) ($file['name'] ?? 'file'));
        $name = preg_replace('/[^\p{L}\p{N}._-]+/u', '_', $name) ?: 'file';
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
}
