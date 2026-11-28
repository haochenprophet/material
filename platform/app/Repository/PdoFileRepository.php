<?php
declare(strict_types=1);

/**
 * 文件元数据仓储：sc_file / sc_file_version / sc_file_share / sc_file_download。
 *
 * 安全与一致性约定：
 * - 只做软删除（status=trashed），不执行任何 DELETE；
 * - 分享只能由文件所有者发起，分享不会绕过可见性边界；
 * - 配额按 active + trashed 计算，防止“回收站”成为无限占盘通道；
 * - 写入前校验内容寻址不变量（stored_path 必须由 sha256 推导），
 *   防止元数据被篡改后读取任意路径。
 */
final class PdoFileRepository
{
    private const STATUSES = ['active', 'trashed'];

    public function __construct(
        private readonly PDO $pdo,
        private readonly int $quotaBytes = FilePolicy::DEFAULT_QUOTA_BYTES,
    ) {
    }

    /**
     * 创建文件元数据；同用户同哈希（active）命中秒传。
     *
     * @param array{path:string,size:int,sha256:string,name:string,mime:string} $stored
     * @return array{file_key:string,dedup:bool,id?:int}
     */
    public function create(int $ownerUserId, ?int $enterpriseId, array $stored, string $category = 'general', string $visibility = 'private'): array
    {
        if ($ownerUserId < 1) {
            throw new InvalidArgumentException('用户非法');
        }
        $visibility = FilePolicy::normalizeVisibility($visibility);
        $category = FilePolicy::normalizeCategory($category);
        $this->assertStored($stored);
        $sha = strtolower((string) $stored['sha256']);
        $size = (int) $stored['size'];
        $name = $this->normalizeName((string) $stored['name']);
        $mime = $this->normalizeMime((string) $stored['mime']);

        $existing = $this->findActiveBySha($ownerUserId, $sha);
        if ($existing !== null) {
            return ['file_key' => $existing['file_key'], 'id' => $existing['id'], 'dedup' => true];
        }

        $key = bin2hex(random_bytes(16));
        $this->pdo->beginTransaction();
        try {
            // 事务内复核秒传与配额：MySQL 下加行锁，避免并发上传穿透配额。
            $existing = $this->findActiveBySha($ownerUserId, $sha);
            if ($existing !== null) {
                $this->pdo->commit();
                return ['file_key' => $existing['file_key'], 'id' => $existing['id'], 'dedup' => true];
            }
            if ($this->usedBytesLocked($ownerUserId) + $size > $this->quotaBytes) {
                throw new RuntimeException('存储配额不足');
            }
            $stmt = $this->pdo->prepare("INSERT INTO sc_file (file_key,owner_user_id,enterprise_id,original_name,stored_path,mime_type,size_bytes,sha256,category,visibility,status,version)
                SELECT ?,?,?,?,?,?,?,?,?,?,'active',1 FROM (SELECT 1) x
                WHERE NOT EXISTS (SELECT 1 FROM sc_file WHERE owner_user_id=? AND sha256=? AND status='active')");
            $stmt->execute([$key, $ownerUserId, $enterpriseId, $name, $stored['path'], $mime, $size, $sha, $category, $visibility, $ownerUserId, $sha]);
            if ($stmt->rowCount() < 1) {
                // 并发上传同一内容：另一事务已插入，回读既有文件，避免重复行/重复配额。
                $existing = $this->findActiveBySha($ownerUserId, $sha);
                if ($existing !== null) {
                    $this->pdo->commit();
                    return ['file_key' => $existing['file_key'], 'id' => $existing['id'], 'dedup' => true];
                }
                throw new RuntimeException('文件写入冲突');
            }
            $id = (int) $this->pdo->lastInsertId();
            $stmt = $this->pdo->prepare('INSERT INTO sc_file_version (file_id,version,stored_path,size_bytes,sha256,created_by) VALUES (?,1,?,?,?,?)');
            $stmt->execute([$id, $stored['path'], $size, $sha, $ownerUserId]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
        return ['file_key' => $key, 'id' => $id, 'dedup' => false];
    }

    /**
     * 当前用户可见的全部文件（自己的 + 公开 + 同企业），保留旧接口。
     *
     * @return array<int,array<string,mixed>>
     */
    public function listForUser(int $userId, ?int $enterpriseId = null, int $limit = FilePolicy::PAGE_LIMIT, int $offset = 0): array
    {
        $limit = FilePolicy::clampLimit($limit);
        $offset = FilePolicy::clampOffset($offset);
        $stmt = $this->pdo->prepare("SELECT * FROM sc_file WHERE status='active' AND (owner_user_id=? OR visibility='public' OR (visibility='tenant' AND enterprise_id=? AND enterprise_id IS NOT NULL)) ORDER BY id DESC LIMIT {$limit} OFFSET {$offset}");
        $stmt->execute([$userId, $enterpriseId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * 我的文件：仅本人 active。
     *
     * @return array<int,array<string,mixed>>
     */
    public function listForOwner(int $userId, int $limit = FilePolicy::PAGE_LIMIT, int $offset = 0): array
    {
        $limit = FilePolicy::clampLimit($limit);
        $offset = FilePolicy::clampOffset($offset);
        $stmt = $this->pdo->prepare("SELECT * FROM sc_file WHERE owner_user_id=? AND status='active' ORDER BY id DESC LIMIT {$limit} OFFSET {$offset}");
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * 他人共享给我的文件：public，或同企业且 visibility=tenant。
     * 不含自己的文件，避免页面上出现“删除别人的文件”的无效操作。
     *
     * @return array<int,array<string,mixed>>
     */
    public function listSharedWithUser(int $userId, ?int $enterpriseId, int $limit = FilePolicy::PAGE_LIMIT, int $offset = 0): array
    {
        $limit = FilePolicy::clampLimit($limit);
        $offset = FilePolicy::clampOffset($offset);
        $stmt = $this->pdo->prepare("SELECT * FROM sc_file WHERE status='active' AND owner_user_id<>? AND (visibility='public' OR (visibility='tenant' AND enterprise_id IS NOT NULL AND enterprise_id=?)) ORDER BY id DESC LIMIT {$limit} OFFSET {$offset}");
        $stmt->execute([$userId, $enterpriseId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * 回收站：仅本人 trashed。
     *
     * @return array<int,array<string,mixed>>
     */
    public function listTrashed(int $userId, int $limit = FilePolicy::PAGE_LIMIT, int $offset = 0): array
    {
        $limit = FilePolicy::clampLimit($limit);
        $offset = FilePolicy::clampOffset($offset);
        $stmt = $this->pdo->prepare("SELECT * FROM sc_file WHERE owner_user_id=? AND status='trashed' ORDER BY id DESC LIMIT {$limit} OFFSET {$offset}");
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<string,mixed>|null */
    public function findForUser(string $fileKey, int $userId, ?int $enterpriseId = null): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM sc_file WHERE file_key=? AND status='active' AND (owner_user_id=? OR visibility='public' OR (visibility='tenant' AND enterprise_id=? AND enterprise_id IS NOT NULL)) LIMIT 1");
        $stmt->execute([$fileKey, $userId, $enterpriseId]);
        $r = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($r) ? $r : null;
    }

    /**
     * 匿名可只读预览的公开物料规格书：
     * - 文件本身 public + active；
     * - 关联角色为 datasheet，且所属 material/listing 已上架（status=listed）。
     *
     * 仅用于「物料规格书」的未登录预览；普通文件仍要求登录，避免扩大文件中心权限边界。
     *
     * @return array<string,mixed>|null
     */
    public function findPublicDatasheet(string $fileKey): ?array
    {
        $fileKey = trim($fileKey);
        if ($fileKey === '') {
            return null;
        }
        $sql = "SELECT f.* FROM sc_file f
            WHERE f.file_key=? AND f.status='active' AND f.visibility='public'
              AND EXISTS (
                SELECT 1 FROM sc_file_object_link l
                JOIN listing li ON li.deleted_at IS NULL AND li.status='listed'
                  AND ((l.object_type='listing' AND li.id = l.object_id)
                    OR (l.object_type='material' AND li.material_id = l.object_id))
                WHERE l.file_id=f.id AND l.link_role='datasheet' AND l.unlinked_at IS NULL
              )
            LIMIT 1";
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([$fileKey]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return is_array($row) ? $row : null;
        } catch (Throwable $e) {
            AppLog::warning(__FILE__, $e);
            return null;
        }
    }

    /** @return array<string,mixed>|null */
    public function findOwned(string $fileKey, int $userId, bool $includeTrashed = false): ?array
    {
        $sql = 'SELECT * FROM sc_file WHERE file_key=? AND owner_user_id=?';
        if (!$includeTrashed) {
            $sql .= " AND status='active'";
        }
        $stmt = $this->pdo->prepare($sql . ' LIMIT 1');
        $stmt->execute([$fileKey, $userId]);
        $r = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($r) ? $r : null;
    }

    /** 用户当前所属企业 ID；表缺失/未迁移时返回 null（不阻断文件功能）。 */
    public function enterpriseIdForUser(int $userId): ?int
    {
        if ($userId < 1) {
            return null;
        }
        try {
            $stmt = $this->pdo->prepare("SELECT enterprise_id FROM sc_enterprise_member WHERE user_id=? AND status='active' ORDER BY (member_role='owner') DESC, id ASC LIMIT 1");
            $stmt->execute([$userId]);
            $eid = $stmt->fetchColumn();
            return $eid !== false ? (int) $eid : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** 软删除：移入回收站（幂等；不动磁盘文件、不删数据库行）。 */
    public function trash(string $fileKey, int $userId): void
    {
        $stmt = $this->pdo->prepare("UPDATE sc_file SET status='trashed' WHERE file_key=? AND owner_user_id=? AND status='active'");
        $stmt->execute([$fileKey, $userId]);
        if ($stmt->rowCount() > 0) {
            return;
        }
        $owned = $this->findOwned($fileKey, $userId, true);
        if ($owned !== null && (string) $owned['status'] === 'trashed') {
            return;
        }
        throw new RuntimeException('文件不存在或无权限');
    }

    /** 回收站恢复（幂等）。 */
    public function restore(string $fileKey, int $userId): void
    {
        $stmt = $this->pdo->prepare("UPDATE sc_file SET status='active' WHERE file_key=? AND owner_user_id=? AND status='trashed'");
        $stmt->execute([$fileKey, $userId]);
        if ($stmt->rowCount() > 0) {
            return;
        }
        $owned = $this->findOwned($fileKey, $userId, true);
        if ($owned !== null && (string) $owned['status'] === 'active') {
            return;
        }
        throw new RuntimeException('文件不存在或不在回收站');
    }

    /**
     * 在线编辑保存：追加新版本（旧版本记录与旧内容均保留），乐观并发控制。
     *
     * @param array{path:string,size:int,sha256:string} $stored
     * @return array{version:int,sha256:string}
     */
    public function addVersion(string $fileKey, int $userId, array $stored, string $expectedSha256): array
    {
        $sha = strtolower(trim((string) ($stored['sha256'] ?? '')));
        $size = (int) ($stored['size'] ?? 0);
        $path = (string) ($stored['path'] ?? '');
        $this->assertContentAddressed($path, $size, $sha);
        $expected = strtolower(trim($expectedSha256));
        if (preg_match('/^[a-f0-9]{64}$/', $expected) !== 1) {
            throw new InvalidArgumentException('缺少版本基线，请刷新后重试');
        }
        $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $this->pdo->beginTransaction();
        try {
            $sql = 'SELECT * FROM sc_file WHERE file_key=? LIMIT 1' . ($driver === 'mysql' ? ' FOR UPDATE' : '');
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([$fileKey]);
            $file = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($file) || (int) $file['owner_user_id'] !== $userId) {
                throw new RuntimeException('文件不存在或无权限');
            }
            if ((string) $file['status'] !== 'active') {
                throw new RuntimeException('回收站文件不可编辑');
            }
            if (!hash_equals((string) $file['sha256'], $expected)) {
                throw new RuntimeException('文件已被修改，请刷新后重试');
            }
            if (hash_equals((string) $file['sha256'], $sha)) {
                throw new RuntimeException('内容未变化，无需保存');
            }
            $delta = $size - (int) $file['size_bytes'];
            if ($delta > 0 && $this->usedBytesLocked($userId) + $delta > $this->quotaBytes) {
                throw new RuntimeException('存储配额不足');
            }
            $version = (int) $file['version'] + 1;
            $stmt = $this->pdo->prepare('INSERT INTO sc_file_version (file_id,version,stored_path,size_bytes,sha256,created_by) VALUES (?,?,?,?,?,?)');
            try {
                $stmt->execute([(int) $file['id'], $version, $path, $size, $sha, $userId]);
            } catch (PDOException $e) {
                if ((string) $e->getCode() === '23000') {
                    throw new RuntimeException('文件版本冲突，请刷新后重试', 0, $e);
                }
                throw $e;
            }
            $stmt = $this->pdo->prepare('UPDATE sc_file SET stored_path=?,size_bytes=?,sha256=?,version=?,updated_at=CURRENT_TIMESTAMP WHERE id=?');
            $stmt->execute([$path, $size, $sha, $version, (int) $file['id']]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
        return ['version' => $version, 'sha256' => $sha];
    }

    /**
     * 版本历史（仅所有者可读；含回收站中的文件）。
     * @return array<int,array<string,mixed>>
     */
    public function versionsForFile(string $fileKey, int $userId, int $limit = FilePolicy::VERSION_LIMIT): array
    {
        $limit = max(1, min(50, $limit));
        $stmt = $this->pdo->prepare('SELECT v.version,v.size_bytes,v.sha256,v.created_at,v.created_by FROM sc_file_version v JOIN sc_file f ON f.id=v.file_id WHERE f.file_key=? AND f.owner_user_id=? ORDER BY v.version DESC LIMIT ' . $limit);
        $stmt->execute([$fileKey, $userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** 创建分享链接；只有所有者可以分享自己的 active 文件。 */
    public function share(string $fileKey, int $userId, int $ttlHours = FilePolicy::SHARE_TTL_HOURS): string
    {
        $file = $this->findOwned($fileKey, $userId);
        if ($file === null) {
            throw new RuntimeException('文件不存在或无权限');
        }
        $token = bin2hex(random_bytes(16));
        $expires = date('Y-m-d H:i:s', time() + FilePolicy::clampShareTtl($ttlHours) * 3600);
        $stmt = $this->pdo->prepare('INSERT INTO sc_file_share (file_id,token,created_by,expires_at) VALUES (?,?,?,?)');
        $stmt->execute([(int) $file['id'], $token, $userId, $expires]);
        return $token;
    }

    /**
     * 撤销某文件的全部有效分享（软撤销：只把 expires_at 提前到当前时间）。
     * @return int 受影响分享数
     */
    public function revokeSharesForFile(string $fileKey, int $userId): int
    {
        $file = $this->findOwned($fileKey, $userId);
        if ($file === null) {
            throw new RuntimeException('文件不存在或无权限');
        }
        $stmt = $this->pdo->prepare('UPDATE sc_file_share SET expires_at=CURRENT_TIMESTAMP WHERE file_id=? AND (expires_at IS NULL OR expires_at>CURRENT_TIMESTAMP)');
        $stmt->execute([(int) $file['id']]);
        return $stmt->rowCount();
    }

    /** 有效分享数量（页面提示用）。 */
    public function activeShareCount(string $fileKey, int $userId): int
    {
        $file = $this->findOwned($fileKey, $userId);
        if ($file === null) {
            return 0;
        }
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM sc_file_share WHERE file_id=? AND (expires_at IS NULL OR expires_at>CURRENT_TIMESTAMP)');
        $stmt->execute([(int) $file['id']]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * 解析分享令牌并返回文件 + 分享记录 ID（用于下载审计/分享计数）。
     * @return array{share_id:int,file:array<string,mixed>}|null
     */
    public function findShareAccess(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
            return null;
        }
        $stmt = $this->pdo->prepare("SELECT f.*, s.id AS share_id FROM sc_file_share s JOIN sc_file f ON f.id=s.file_id WHERE s.token=? AND f.status='active' AND (s.expires_at IS NULL OR s.expires_at>CURRENT_TIMESTAMP) LIMIT 1");
        $stmt->execute([$token]);
        $r = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($r)) {
            return null;
        }
        $shareId = (int) $r['share_id'];
        unset($r['share_id']);
        return ['share_id' => $shareId, 'file' => $r];
    }

    /** @return array<string,mixed>|null */
    public function resolveShare(string $token): ?array
    {
        $access = $this->findShareAccess($token);
        return $access !== null ? $access['file'] : null;
    }

    /** 下载审计：写 sc_file_download、累加文件/分享下载数（软计数，不删数据）。 */
    public function logDownload(int $fileId, ?int $userId, string $ip = '', ?int $shareId = null): void
    {
        $ip = substr(preg_replace('/[^0-9a-fA-F:.,]/', '', $ip) ?? '', 0, 64);
        $own = !$this->pdo->inTransaction();
        if ($own) { $this->pdo->beginTransaction(); }
        try {
            $stmt = $this->pdo->prepare('INSERT INTO sc_file_download (file_id,user_id,ip) VALUES (?,?,?)');
            $stmt->execute([$fileId, $userId, $ip]);
            $stmt = $this->pdo->prepare('UPDATE sc_file SET download_count=download_count+1 WHERE id=?');
            $stmt->execute([$fileId]);
            if ($shareId !== null && $shareId > 0) {
                $stmt = $this->pdo->prepare('UPDATE sc_file_share SET download_count=download_count+1 WHERE id=?');
                $stmt->execute([$shareId]);
            }
            if ($own) { $this->pdo->commit(); }
        } catch (Throwable $e) {
            if ($own && $this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
    }

    /**
     * 配额占用（默认包含回收站，防止软删除绕过配额）。
     */
    /** 关联文件到业务对象；同一对象角色重复时恢复旧关联，不物理删除。 */
    public function linkObject(int $fileId, string $objectType, string $objectId, string $role = 'attachment', bool $primary = false, int $sort = 0, ?int $actorId = null, string $label = '', string $url = ''): int
    {
        $objectType = FileLinkPolicy::objectType($objectType);
        $objectId = trim($objectId);
        $role = FileLinkPolicy::role($role);
        $url = trim($url);
        if ($fileId < 1 || $objectId === '' || mb_strlen($objectId) > 80) {
            throw new InvalidArgumentException('文件或关联对象非法');
        }
        if (in_array($objectType, ['material', 'listing'], true) && ctype_digit($objectId) !== true) {
            // material/listing 主键是数字；拒绝非数字 object_id，避免 MySQL 隐式类型转换把 '123abc' 当成 123。
            throw new InvalidArgumentException('物料/商品关联 ID 必须为数字');
        }
        if ($url !== '' && !str_starts_with($url, '/') && preg_match('#^https?://#i', $url) !== 1) {
            // 关联地址只允许站内绝对路径或 http(s)；阻断 javascript:/data: 等危险协议。
            throw new InvalidArgumentException('关联地址协议非法');
        }
        $exists = $this->pdo->prepare('SELECT id FROM sc_file WHERE id=? AND status=? LIMIT 1');
        $exists->execute([$fileId, 'active']);
        if ($exists->fetchColumn() === false) { throw new RuntimeException('文件不存在或已回收'); }
        $this->pdo->beginTransaction();
        try {
            if ($primary) {
                $this->pdo->prepare('UPDATE sc_file_object_link SET is_primary=0, updated_at=CURRENT_TIMESTAMP WHERE object_type=? AND object_id=? AND unlinked_at IS NULL')->execute([$objectType, $objectId]);
            }
            $update = $this->pdo->prepare('UPDATE sc_file_object_link SET object_label=?, object_url=?, is_primary=?, sort=?, unlinked_at=NULL, updated_at=CURRENT_TIMESTAMP WHERE file_id=? AND object_type=? AND object_id=? AND link_role=?');
            $update->execute([mb_substr($label, 0, 255), mb_substr($url, 0, 500), $primary ? 1 : 0, $sort, $fileId, $objectType, $objectId, $role]);
            if ($update->rowCount() === 0) {
                try {
                    $this->pdo->prepare('INSERT INTO sc_file_object_link (file_id,object_type,object_id,object_label,object_url,link_role,is_primary,sort,created_by) VALUES (?,?,?,?,?,?,?,?,?)')
                        ->execute([$fileId, $objectType, $objectId, mb_substr($label, 0, 255), mb_substr($url, 0, 500), $role, $primary ? 1 : 0, $sort, $actorId]);
                } catch (Throwable) {
                    $this->pdo->prepare('UPDATE sc_file_object_link SET object_label=?, object_url=?, is_primary=?, sort=?, unlinked_at=NULL, updated_at=CURRENT_TIMESTAMP WHERE file_id=? AND object_type=? AND object_id=? AND link_role=?')
                        ->execute([mb_substr($label, 0, 255), mb_substr($url, 0, 500), $primary ? 1 : 0, $sort, $fileId, $objectType, $objectId, $role]);
                }
            }
            $find = $this->pdo->prepare('SELECT id FROM sc_file_object_link WHERE file_id=? AND object_type=? AND object_id=? AND link_role=? LIMIT 1');
            $find->execute([$fileId, $objectType, $objectId, $role]);
            $linkId = (int) $find->fetchColumn();
            if ($linkId < 1) {
                throw new RuntimeException('文件关联写入失败');
            }
            $this->pdo->commit();
            return $linkId;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
    }

    /** 软移除文件对象关联；文件与目标对象本身不被删除。 */
    public function unlinkObject(int $fileId, string $objectType, string $objectId, ?int $actorId = null): int
    {
        $stmt = $this->pdo->prepare('UPDATE sc_file_object_link SET unlinked_at=CURRENT_TIMESTAMP, updated_at=CURRENT_TIMESTAMP WHERE file_id=? AND object_type=? AND object_id=? AND unlinked_at IS NULL');
        $stmt->execute([$fileId, FileLinkPolicy::objectType($objectType), trim($objectId)]);
        return $stmt->rowCount();
    }

    /**
     * 目标对象可见的文件（public / 同企业 / 文件所有者）；未登录只返回 public。
     * @return array<int,array<string,mixed>>
     */
    public function filesForObject(string $objectType, string $objectId, ?int $userId = null, ?int $enterpriseId = null, int $limit = FilePolicy::PAGE_LIMIT, bool $isAdmin = false, ?string $role = null): array
    {
        $objectType = FileLinkPolicy::objectType($objectType);
        $objectId = trim($objectId);
        if ($objectId === '') { return []; }
        $limit = FilePolicy::clampLimit($limit);
        $sql = "SELECT f.*, l.id AS link_id, l.link_role, l.is_primary, l.sort AS link_sort, l.object_label, l.object_url
            FROM sc_file_object_link l JOIN sc_file f ON f.id=l.file_id
            WHERE l.object_type=? AND l.object_id=? AND l.unlinked_at IS NULL AND f.status='active'";
        $params = [$objectType, $objectId];
        if ($role !== null && trim($role) !== '') {
            $sql .= ' AND l.link_role=?';
            $params[] = FileLinkPolicy::role($role);
        }
        $sql .= " AND (f.visibility='public'";
        if ($isAdmin) { $sql .= ' OR 1=1'; }
        if ($userId !== null && $userId > 0) { $sql .= ' OR f.owner_user_id=?'; $params[] = $userId; }
        if ($enterpriseId !== null && $enterpriseId > 0) { $sql .= " OR (f.visibility='tenant' AND f.enterprise_id=?)"; $params[] = $enterpriseId; }
        $sql .= ') ORDER BY l.is_primary DESC, l.sort ASC, l.id ASC LIMIT ' . $limit;
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            AppLog::warning(__FILE__, $e);
            return [];
        }
    }

    /** @return array<int,array<string,mixed>> */
    public function objectsForFile(int $fileId): array
    {
        try {
            $stmt = $this->pdo->prepare('SELECT * FROM sc_file_object_link WHERE file_id=? AND unlinked_at IS NULL ORDER BY object_type, is_primary DESC, sort, id');
            $stmt->execute([$fileId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            AppLog::warning(__FILE__, $e);
            return [];
        }
    }

    /** @return array<int,array<string,mixed>> */
    public function usedBytes(int $userId, bool $includeTrashed = true): int
    {
        $sql = $includeTrashed
            ? "SELECT COALESCE(SUM(size_bytes),0) FROM sc_file WHERE owner_user_id=? AND status IN ('active','trashed')"
            : "SELECT COALESCE(SUM(size_bytes),0) FROM sc_file WHERE owner_user_id=? AND status='active'";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$userId]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * 我的文件概览：active/trashed 数量与字节数。
     * @return array{active_files:int,trashed_files:int,active_bytes:int,trashed_bytes:int}
     */
    public function summary(int $userId): array
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) AS total, SUM(CASE WHEN status='active' THEN 1 ELSE 0 END) AS active_files, SUM(CASE WHEN status='trashed' THEN 1 ELSE 0 END) AS trashed_files, COALESCE(SUM(CASE WHEN status='active' THEN size_bytes ELSE 0 END),0) AS active_bytes, COALESCE(SUM(CASE WHEN status='trashed' THEN size_bytes ELSE 0 END),0) AS trashed_bytes FROM sc_file WHERE owner_user_id=?");
        $stmt->execute([$userId]);
        $r = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($r)) {
            return ['active_files' => 0, 'trashed_files' => 0, 'active_bytes' => 0, 'trashed_bytes' => 0];
        }
        return [
            'active_files' => (int) ($r['active_files'] ?? 0),
            'trashed_files' => (int) ($r['trashed_files'] ?? 0),
            'active_bytes' => (int) ($r['active_bytes'] ?? 0),
            'trashed_bytes' => (int) ($r['trashed_bytes'] ?? 0),
        ];
    }

    public function quotaBytes(): int
    {
        return $this->quotaBytes;
    }

    /** @return array{file_key:string,id:int}|null */
    private function findActiveBySha(int $ownerUserId, string $sha256): ?array
    {
        $stmt = $this->pdo->prepare("SELECT id,file_key FROM sc_file WHERE owner_user_id=? AND sha256=? AND status='active' LIMIT 1");
        $stmt->execute([$ownerUserId, $sha256]);
        $r = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($r)) {
            return null;
        }
        return ['file_key' => (string) $r['file_key'], 'id' => (int) $r['id']];
    }

    /** 事务内读取配额占用；MySQL 用 FOR UPDATE 锁定该用户的文件行。 */
    private function usedBytesLocked(int $userId): int
    {
        $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $sql = "SELECT COALESCE(SUM(size_bytes),0) FROM sc_file WHERE owner_user_id=? AND status IN ('active','trashed')";
        if ($driver === 'mysql') {
            $sql .= ' FOR UPDATE';
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$userId]);
        return (int) $stmt->fetchColumn();
    }

    /** @param array{path?:mixed,size?:mixed,sha256?:mixed,name?:mixed,mime?:mixed} $stored */
    private function assertStored(array $stored): void
    {
        $this->assertContentAddressed(
            (string) ($stored['path'] ?? ''),
            (int) ($stored['size'] ?? 0),
            strtolower(trim((string) ($stored['sha256'] ?? '')))
        );
        $mime = strtolower(trim((string) ($stored['mime'] ?? '')));
        if (preg_match('#^[a-z0-9][a-z0-9.+-]*/[a-z0-9][a-z0-9.+-]*$#', $mime) !== 1) {
            throw new InvalidArgumentException('MIME 非法');
        }
        if (trim((string) ($stored['name'] ?? '')) === '') {
            throw new InvalidArgumentException('文件名非法');
        }
    }

    /** 内容寻址不变量：路径必须由 sha256 推导，大小与哈希格式合法。 */
    private function assertContentAddressed(string $path, int $size, string $sha): void
    {
        if (preg_match('/^[a-f0-9]{64}$/', $sha) !== 1) {
            throw new InvalidArgumentException('文件哈希非法');
        }
        if ($size < 1 || $size > FilePolicy::MAX_BYTES) {
            throw new InvalidArgumentException('文件大小非法');
        }
        $expected = substr($sha, 0, 2) . '/' . substr($sha, 2, 2) . '/' . $sha;
        if ($path !== $expected) {
            throw new InvalidArgumentException('存储路径与哈希不一致');
        }
    }

    private function normalizeName(string $name): string
    {
        $name = str_replace(['\\', "\0"], ['/', ''], $name);
        // 文件名可能进入 Content-Disposition / HTML；统一去掉控制字符，防止头注入与显示破版。
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';
        $name = trim($name);
        $name = basename($name);
        if ($name === '') {
            return 'file';
        }
        return mb_strlen($name) > 200 ? mb_substr($name, 0, 200) : $name;
    }

    private function normalizeMime(string $mime): string
    {
        $mime = strtolower(trim($mime));
        return preg_match('#^[a-z0-9][a-z0-9.+-]*/[a-z0-9][a-z0-9.+-]*$#', $mime) === 1 ? substr($mime, 0, 120) : 'application/octet-stream';
    }
}
