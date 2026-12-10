<?php
declare(strict_types=1);

/** 任务/消息等通用富文本资源的鉴权记录。 */
final class PdoRichResourceRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function add(string $ownerType, string $ownerId, ?int $uploaderId, array $stored): int
    {
        $ownerType = in_array($ownerType, ['task', 'conversation'], true) ? $ownerType : '';
        $ownerId = trim($ownerId);
        if ($ownerType === '' || $ownerId === '' || mb_strlen($ownerId) > 80) {
            throw new InvalidArgumentException('资源归属非法');
        }
        $type = (string) ($stored['media_type'] ?? $stored['type'] ?? 'file');
        if (!in_array($type, ['image', 'video', 'audio', 'file'], true)) { $type = 'file'; }
        $key = (string) ($stored['storage_key'] ?? '');
        if (preg_match('#^\d{4}/\d{2}/[a-f0-9]{16,64}\.[a-z0-9]{2,8}$#', $key) !== 1) {
            throw new InvalidArgumentException('资源存储键非法');
        }
        $title = trim((string) ($stored['title'] ?? $stored['name'] ?? '资源'));
        $mime = trim((string) ($stored['mime'] ?? 'application/octet-stream'));
        $size = max(0, (int) ($stored['size'] ?? 0));
        $sha = (string) ($stored['sha256'] ?? '');
        if (preg_match('/^[a-f0-9]{64}$/', $sha) !== 1) { throw new InvalidArgumentException('资源摘要非法'); }
        $stmt = $this->pdo->prepare('INSERT INTO sc_rich_resource (owner_type,owner_id,uploader_user_id,media_type,storage_key,title,mime,size_bytes,sha256) VALUES (?,?,?,?,?,?,?,?,?)');
        $stmt->execute([$ownerType, $ownerId, $uploaderId, $type, $key, mb_substr($title, 0, 200), mb_substr($mime, 0, 120), $size, $sha]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_rich_resource WHERE id=? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }
}
