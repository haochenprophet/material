<?php
declare(strict_types=1);

/** 问题描述多媒体：文件落盘 + 超链接规范化 + 关联问题。 */
final class IssueMediaService
{
    public const MAX_FILES = 9;
    public const MAX_LINKS = 5;
    public const MAX_TOTAL_BYTES = 104857600; // 100MB

    public function __construct(private readonly IssueMediaStorage $storage)
    {
    }

    /** PHP 多文件数组转换为逐文件数组。 @return list<array<string,mixed>> */
    public static function normalizeUploadFiles(array $field): array
    {
        if ($field === []) { return []; }
        if (!isset($field['name']) || !is_array($field['name'])) { return [$field]; }
        $out = [];
        foreach ($field['name'] as $i => $name) {
            $out[] = [
                'name' => (string) $name,
                'type' => (string) ($field['type'][$i] ?? ''),
                'tmp_name' => (string) ($field['tmp_name'][$i] ?? ''),
                'error' => (int) ($field['error'][$i] ?? UPLOAD_ERR_NO_FILE),
                'size' => (int) ($field['size'][$i] ?? 0),
            ];
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    public function storeFiles(array $files, int $max = self::MAX_FILES): array
    {
        $files = array_values(array_filter($files, static fn ($f): bool => is_array($f) && (int) ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE));
        if (count($files) > $max) { throw new InvalidArgumentException('最多上传 ' . $max . ' 个媒体文件'); }
        $total = 0;
        $out = [];
        foreach ($files as $file) {
            $total += max(0, (int) ($file['size'] ?? 0));
            if ($total > self::MAX_TOTAL_BYTES) { throw new InvalidArgumentException('多媒体总大小不得超过 100MB'); }
            $stored = $this->storage->store($file);
            $stored['sort_order'] = count($out);
            $out[] = $stored;
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    public function links(array $urls, array $titles = [], int $max = self::MAX_LINKS): array
    {
        $out = [];
        foreach (array_values($urls) as $i => $url) {
            $url = trim((string) $url);
            if ($url === '') { continue; }
            if (mb_strlen($url) > 1000 || preg_match('/[\x00-\x1F\x7F\s]/', $url) === 1) { throw new InvalidArgumentException('链接格式非法'); }
            if (preg_match('#^https?://#i', $url) !== 1 || filter_var($url, FILTER_VALIDATE_URL) === false) {
                throw new InvalidArgumentException('链接必须是 http(s) URL');
            }
            if (count($out) >= $max) { throw new InvalidArgumentException('最多添加 ' . $max . ' 个链接'); }
            $title = trim((string) ($titles[$i] ?? ''));
            if ($title === '') { $title = (string) (parse_url($url, PHP_URL_HOST) ?: '链接'); }
            $out[] = ['media_type' => 'link', 'external_url' => $url, 'title' => $title, 'sort_order' => count($out)];
        }
        return $out;
    }

    /** @param array<int,array<string,mixed>> $media */
    public function attach(PdoIssueMediaRepository $repo, int $issueId, int $uploaderId, array $media, string $visibility = 'public'): int
    {
        $count = 0;
        foreach ($media as $item) {
            $repo->add($issueId, $uploaderId, $item, $visibility, (int) ($item['sort_order'] ?? $count));
            $count++;
        }
        return $count;
    }
}
