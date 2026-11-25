<?php
declare(strict_types=1);

/** File metadata, versions, sharing, quota and ACL. */
final class PdoFileRepository
{
    public function __construct(private readonly PDO $pdo, private readonly int $quotaBytes = 1073741824)
    {
    }

    /** @param array{path:string,size:int,sha256:string,name:string,mime:string} $stored */
    public function create(int $ownerUserId, ?int $enterpriseId, array $stored, string $category = 'general', string $visibility = 'private'): array
    {
        if ($ownerUserId < 1) { throw new InvalidArgumentException('用户非法'); }
        if (!in_array($visibility, ['private', 'tenant', 'public'], true)) { throw new InvalidArgumentException('可见性非法'); }
        $stmt = $this->pdo->prepare("SELECT file_key FROM sc_file WHERE owner_user_id=? AND sha256=? AND status='active' LIMIT 1");
        $stmt->execute([$ownerUserId, $stored['sha256']]);
        $existing = $stmt->fetchColumn();
        if ($existing !== false) { return ['file_key' => (string) $existing, 'dedup' => true]; }
        if ($this->usedBytes($ownerUserId) + (int) $stored['size'] > $this->quotaBytes) { throw new RuntimeException('存储配额不足'); }
        $key = bin2hex(random_bytes(16));
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("INSERT INTO sc_file (file_key,owner_user_id,enterprise_id,original_name,stored_path,mime_type,size_bytes,sha256,category,visibility,status,version) VALUES (?,?,?,?,?,?,?,?,?,?,'active',1)");
            $stmt->execute([$key, $ownerUserId, $enterpriseId, $stored['name'], $stored['path'], $stored['mime'], $stored['size'], $stored['sha256'], $category, $visibility]);
            $id = (int) $this->pdo->lastInsertId();
            $stmt = $this->pdo->prepare('INSERT INTO sc_file_version (file_id,version,stored_path,size_bytes,sha256,created_by) VALUES (?,1,?,?,?,?)');
            $stmt->execute([$id, $stored['path'], $stored['size'], $stored['sha256'], $ownerUserId]);
            $this->pdo->commit();
        } catch (Throwable $e) { if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); } throw $e; }
        return ['file_key' => $key, 'id' => $id, 'dedup' => false];
    }

    /** @return array<int,array<string,mixed>> */
    public function listForUser(int $userId, ?int $enterpriseId = null): array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM sc_file WHERE status='active' AND (owner_user_id=? OR visibility='public' OR (visibility='tenant' AND enterprise_id=? AND enterprise_id IS NOT NULL)) ORDER BY id DESC LIMIT 200");
        $stmt->execute([$userId, $enterpriseId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function findForUser(string $fileKey, int $userId, ?int $enterpriseId = null): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM sc_file WHERE file_key=? AND status='active' AND (owner_user_id=? OR visibility='public' OR (visibility='tenant' AND enterprise_id=? AND enterprise_id IS NOT NULL)) LIMIT 1");
        $stmt->execute([$fileKey, $userId, $enterpriseId]);
        $r = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($r) ? $r : null;
    }

    public function trash(string $fileKey, int $userId): void
    {
        $stmt = $this->pdo->prepare("UPDATE sc_file SET status='trashed' WHERE file_key=? AND owner_user_id=?");
        $stmt->execute([$fileKey, $userId]);
        if ($stmt->rowCount() === 0) { throw new RuntimeException('文件不存在或无权限'); }
    }

    public function restore(string $fileKey, int $userId): void
    {
        $stmt = $this->pdo->prepare("UPDATE sc_file SET status='active' WHERE file_key=? AND owner_user_id=?");
        $stmt->execute([$fileKey, $userId]);
    }

    public function share(string $fileKey, int $userId, int $ttlHours = 24): string
    {
        $file = $this->findForUser($fileKey, $userId);
        if ($file === null) { throw new RuntimeException('文件不存在或无权限'); }
        $token = bin2hex(random_bytes(16));
        $expires = date('Y-m-d H:i:s', time() + max(1, $ttlHours) * 3600);
        $stmt = $this->pdo->prepare('INSERT INTO sc_file_share (file_id,token,created_by,expires_at) VALUES (?,?,?,?)');
        $stmt->execute([(int) $file['id'], $token, $userId, $expires]);
        return $token;
    }

    public function resolveShare(string $token): ?array
    {
        $stmt = $this->pdo->prepare("SELECT f.* FROM sc_file_share s JOIN sc_file f ON f.id=s.file_id WHERE s.token=? AND f.status='active' AND (s.expires_at IS NULL OR s.expires_at>CURRENT_TIMESTAMP) LIMIT 1");
        $stmt->execute([$token]);
        $r = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($r) ? $r : null;
    }

    public function logDownload(int $fileId, ?int $userId, string $ip = ''): void
    {
        $stmt = $this->pdo->prepare('INSERT INTO sc_file_download (file_id,user_id,ip) VALUES (?,?,?)');
        $stmt->execute([$fileId, $userId, $ip]);
        $stmt = $this->pdo->prepare('UPDATE sc_file SET download_count=download_count+1 WHERE id=?');
        $stmt->execute([$fileId]);
    }

    public function usedBytes(int $userId): int
    {
        $stmt = $this->pdo->prepare("SELECT COALESCE(SUM(size_bytes),0) FROM sc_file WHERE owner_user_id=? AND status='active'");
        $stmt->execute([$userId]);
        return (int) $stmt->fetchColumn();
    }

    public function quotaBytes(): int
    {
        return $this->quotaBytes;
    }
}
