<?php
declare(strict_types=1);

/** 大文件分片上传：chunk 落私有目录，完成时拼装并进入需求导入队列。不删数据库。 */
final class DemandChunkUploadService
{
    public const MAX_CHUNK_BYTES = 2 * 1024 * 1024;
    public const MAX_TOTAL_BYTES = 50 * 1024 * 1024;
    public const MAX_CHUNKS = 200;

    public function __construct(private readonly PDO $pdo, private readonly DemandCenterService $center, private readonly string $dir)
    {
    }

    private function dirFor(string $uploadId): string
    {
        if (preg_match('/^[a-f0-9]{32}$/', $uploadId) !== 1) { throw new InvalidArgumentException('上传标识非法'); }
        return rtrim($this->dir, '/\\') . DIRECTORY_SEPARATOR . $uploadId;
    }

    /** @return array{received:int,indices:array<int,int>} */
    public function status(string $uploadId): array
    {
        $dir = $this->dirFor($uploadId);
        $indices = [];
        foreach (glob($dir . DIRECTORY_SEPARATOR . 'chunk-*.part') ?: [] as $file) {
            if (preg_match('/chunk-(\d+)\.part$/', basename($file), $m) === 1) { $indices[] = (int) $m[1]; }
        }
        sort($indices);
        return ['received' => count($indices), 'indices' => $indices];
    }

    /** 清理超过 N 小时的未完成分片目录；只处理 upload_id 命名的私有目录。 */
    public function cleanupStale(int $hours = 24): int
    {
        $hours = max(1, min(168, $hours));
        $base = rtrim($this->dir, '/\\');
        if (!is_dir($base)) { return 0; }
        $cutoff = time() - $hours * 3600;
        $removed = 0;
        foreach (glob($base . DIRECTORY_SEPARATOR . '*', GLOB_ONLYDIR) ?: [] as $dir) {
            if (preg_match('/^[a-f0-9]{32}$/', basename($dir)) !== 1) { continue; }
            if ((int) @filemtime($dir) > $cutoff) { continue; }
            foreach (glob($dir . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
                if (is_file($file) && (basename($file) === 'merged.csv' || str_starts_with(basename($file), 'chunk-'))) { @unlink($file); }
            }
            if (@rmdir($dir)) { $removed++; }
        }
        return $removed;
    }

    /** @return array{received:int,total:int,complete:bool} */
    public function append(string $uploadId, int $index, int $total, string $data): array
    {
        if ($index < 0 || $total < 1 || $total > self::MAX_CHUNKS || $index >= $total) { throw new InvalidArgumentException('分片参数非法'); }
        if (strlen($data) > self::MAX_CHUNK_BYTES) { throw new InvalidArgumentException('单个分片不能超过 2MB'); }
        $dir = $this->dirFor($uploadId);
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) { throw new RuntimeException('无法创建分片目录'); }
        $target = $dir . DIRECTORY_SEPARATOR . 'chunk-' . $index . '.part';
        if (file_put_contents($target, $data, LOCK_EX) === false) { throw new RuntimeException('分片写入失败'); }
        $received = count(glob($dir . DIRECTORY_SEPARATOR . 'chunk-*.part') ?: []);
        return ['received' => $received, 'total' => $total, 'complete' => $received >= $total];
    }

    /** @return array<int,int> job ids */
    public function complete(string $uploadId, string $filename, array $viewer, bool $draft = false): array
    {
        $dir = $this->dirFor($uploadId);
        $chunks = glob($dir . DIRECTORY_SEPARATOR . 'chunk-*.part') ?: [];
        if ($chunks === []) { throw new RuntimeException('没有收到任何分片'); }
        usort($chunks, static fn (string $a, string $b): int => (int) preg_replace('/\D+/', '', basename($a)) <=> (int) preg_replace('/\D+/', '', basename($b)));
        $total = 0;
        foreach ($chunks as $chunk) { $total += (int) filesize($chunk); if ($total > self::MAX_TOTAL_BYTES) { throw new RuntimeException('分片总大小不能超过 50MB'); } }
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if (!in_array($ext, ['csv', 'xlsx', 'docx', 'pdf', 'txt', 'md'], true)) { throw new InvalidArgumentException('不支持的文件格式：' . $ext); }
        $merged = $dir . DIRECTORY_SEPARATOR . 'merged.' . $ext;
        $out = fopen($merged, 'wb');
        if ($out === false) { throw new RuntimeException('无法合并分片'); }
        foreach ($chunks as $chunk) {
            $in = fopen($chunk, 'rb');
            if ($in === false) { fclose($out); throw new RuntimeException('无法读取分片'); }
            stream_copy_to_stream($in, $out);
            fclose($in);
        }
        fclose($out);
        try {
            $csv = (new DemandDocumentReader())->toCsv($merged, $filename);
            $jobs = new DemandImportJobService($this->pdo, $this->center);
            $ids = $jobs->enqueueChunks($csv, $viewer, $filename, [], $draft);
        } finally {
            foreach ($chunks as $chunk) { @unlink($chunk); }
            @unlink($merged);
            @rmdir($dir);
        }
        return $ids;
    }
}
