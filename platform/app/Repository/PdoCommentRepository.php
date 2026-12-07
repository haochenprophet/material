<?php
declare(strict_types=1);

/** Universal comments: text/image/video/emoji, nested replies, likes, soft delete. */
final class PdoCommentRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function add(string $entityType, string $entityId, int $userId, string $body, string $contentType = 'text', array $media = [], int $parentId = 0, ?string $clientToken = null): int
    {
        $entityType = trim($entityType);
        $entityId = trim($entityId);
        if ($entityType === '' || $entityId === '' || $userId < 1) { throw new InvalidArgumentException('评论对象/用户非法'); }
        $clientToken = $clientToken !== null ? trim($clientToken) : null;
        if ($clientToken !== null && !preg_match('/^[A-Za-z0-9:_-]{8,64}$/', $clientToken)) { throw new InvalidArgumentException('评论幂等键非法'); }
        if ($clientToken !== null) {
            $stmt = $this->pdo->prepare('SELECT id FROM sc_comment WHERE entity_type=? AND entity_id=? AND user_id=? AND client_token=? LIMIT 1');
            $stmt->execute([$entityType, $entityId, $userId, $clientToken]);
            $existing = $stmt->fetchColumn();
            if ($existing !== false) { return (int) $existing; }
        }
        if (!in_array($contentType, ['text', 'image', 'video', 'emoji', 'mixed'], true)) { throw new InvalidArgumentException('内容类型非法'); }
        $body = trim($body);
        if ($body === '' && $media === []) { throw new InvalidArgumentException('评论内容不能为空'); }
        if (mb_strlen($body) > 5000) { throw new InvalidArgumentException('评论过长'); }
        if (count($media) > 9) { throw new InvalidArgumentException('媒体最多 9 个'); }
        $clean = [];
        foreach ($media as $m) {
            if (!is_array($m)) { throw new InvalidArgumentException('媒体格式非法'); }
            $type = (string) ($m['type'] ?? '');
            if (!in_array($type, ['image', 'video', 'file', 'link'], true)) { throw new InvalidArgumentException('媒体类型非法'); }
            $url = trim((string) ($m['url'] ?? ''));
            $local = preg_match('#^/uploads/comments/\d{4}/\d{2}/[a-f0-9]{20}\.(?:jpg|jpeg|png|gif|webp|mp4|webm|pdf|zip|docx|xlsx|txt|csv)$#i', $url) === 1;
            $remote = filter_var($url, FILTER_VALIDATE_URL) !== false && preg_match('#^https?://#i', $url) === 1;
            if (($type === 'link' && !$remote) || ($type !== 'link' && !$local && !$remote)) { throw new InvalidArgumentException('媒体 URL 非法'); }
            $item = ['type' => $type, 'url' => $url];
            if ($type === 'file') {
                $name = trim((string) ($m['name'] ?? '附件'));
                $name = preg_replace('/[^\p{L}\p{N}._ ()-]+/u', '_', $name) ?: '附件';
                $item['name'] = mb_substr($name, 0, 120);
                $item['size'] = max(0, (int) ($m['size'] ?? 0));
                $item['mime'] = substr((string) ($m['mime'] ?? 'application/octet-stream'), 0, 120);
            } elseif ($type === 'link') {
                $item['name'] = mb_substr(trim((string) ($m['name'] ?? parse_url($url, PHP_URL_HOST) ?? '链接')), 0, 120);
            } else {
                if (($m['name'] ?? '') !== '') { $item['name'] = mb_substr((string) $m['name'], 0, 120); }
                if (($m['size'] ?? 0) > 0) { $item['size'] = (int) $m['size']; }
                if (($m['mime'] ?? '') !== '') { $item['mime'] = substr((string) $m['mime'], 0, 120); }
            }
            $clean[] = $item;
        }
        if ($clean !== []) {
            $kinds = array_values(array_unique(array_column($clean, 'type')));
            if (count($kinds) === 1 && in_array($kinds[0], ['image', 'video'], true)) {
                $contentType = $kinds[0];
            } elseif (count($kinds) === 1 && $kinds[0] === 'link') {
                $contentType = 'mixed';
            } else {
                $contentType = 'mixed';
            }
        }
        if ($parentId > 0) {
            $stmt = $this->pdo->prepare('SELECT entity_type,entity_id,status FROM sc_comment WHERE id=?');
            $stmt->execute([$parentId]);
            $p = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($p) || $p['entity_type'] !== $entityType || $p['entity_id'] !== $entityId || $p['status'] !== 'visible') { throw new RuntimeException('父评论非法'); }
        }
        $own = !$this->pdo->inTransaction();
        if ($own) { $this->pdo->beginTransaction(); }
        try {
            $stmt = $this->pdo->prepare('INSERT INTO sc_comment (entity_type,entity_id,parent_id,user_id,body,content_type,media_json,client_token,status) VALUES (?,?,?,?,?,?,?,?,\'visible\')');
            try { $stmt->execute([$entityType, $entityId, $parentId, $userId, $body, $contentType, $clean === [] ? null : json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $clientToken]); }
            catch (PDOException $e) {
                if ($clientToken !== null && (string) $e->getCode() === '23000') {
                    $dup = $this->pdo->prepare('SELECT id FROM sc_comment WHERE entity_type=? AND entity_id=? AND user_id=? AND client_token=? LIMIT 1');
                    $dup->execute([$entityType, $entityId, $userId, $clientToken]);
                    $existing = $dup->fetchColumn();
                    if ($existing !== false) { if ($own) { $this->pdo->commit(); } return (int) $existing; }
                }
                throw $e;
            }
            $id = (int) $this->pdo->lastInsertId();
            if ($parentId > 0) {
                $stmt = $this->pdo->prepare('UPDATE sc_comment SET reply_count=reply_count+1 WHERE id=?');
                $stmt->execute([$parentId]);
            }
            if ($own) { $this->pdo->commit(); }
            return $id;
        } catch (Throwable $e) { if ($own && $this->pdo->inTransaction()) { $this->pdo->rollBack(); } throw $e; }
    }

    /** @return array{items:array<int,array<string,mixed>>,next:int,count:int} */
    public function list(string $entityType, string $entityId, int $afterId = 0, int $limit = 20, int $userId = 0, int $parentId = 0): array
    {
        $limit = max(1, min(50, $limit));
        $sql = "SELECT c.*, (lk.id IS NOT NULL) AS liked FROM sc_comment c LEFT JOIN sc_comment_like lk ON lk.comment_id=c.id AND lk.user_id=? WHERE c.entity_type=? AND c.entity_id=? AND c.status='visible' AND c.parent_id=? AND c.id>? ORDER BY c.id ASC LIMIT " . ($limit + 1);
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$userId, $entityType, $entityId, $parentId, max(0, $afterId)]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $more = count($rows) > $limit;
        if ($more) { array_pop($rows); }
        $next = $rows === [] ? 0 : (int) end($rows)['id'];
        foreach ($rows as &$r) {
            $r['media'] = $r['media_json'] !== null ? (json_decode((string) $r['media_json'], true) ?: []) : [];
            unset($r['media_json']);
            $r['liked'] = (int) $r['liked'] > 0;
        }
        return ['items' => $rows, 'next' => $next, 'count' => count($rows)];
    }

    /** @return array<int,array<string,mixed>> */
    public function replies(int $commentId, int $userId = 0, int $limit = 50): array
    {
        $stmt = $this->pdo->prepare("SELECT c.*, (lk.id IS NOT NULL) AS liked FROM sc_comment c LEFT JOIN sc_comment_like lk ON lk.comment_id=c.id AND lk.user_id=? WHERE c.parent_id=? AND c.status='visible' ORDER BY c.id ASC LIMIT " . max(1, min(100, $limit)));
        $stmt->execute([$userId, $commentId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as &$r) { $r['media'] = $r['media_json'] !== null ? (json_decode((string) $r['media_json'], true) ?: []) : []; unset($r['media_json']); $r['liked'] = (int) $r['liked'] > 0; }
        return $rows;
    }

    /**
     * 任意深度的后代（BFS、扁平结果，带 depth）。
     * 不依赖数据库递归语法，MySQL 5.7+ 与 SQLite 均可运行。
     *
     * @return array<int,array<string,mixed>>
     */
    public function descendants(int $commentId, int $userId = 0, int $max = 500): array
    {
        if ($commentId < 1) { return []; }
        $max = max(1, min(2000, $max));
        $out = [];
        $seen = [];
        $frontier = [$commentId];
        $depth = 0;
        while ($frontier !== [] && count($out) < $max) {
            $depth++;
            $placeholders = implode(',', array_fill(0, count($frontier), '?'));
            $remaining = $max - count($out);
            $sql = "SELECT c.*, (lk.id IS NOT NULL) AS liked
                    FROM sc_comment c
                    LEFT JOIN sc_comment_like lk ON lk.comment_id=c.id AND lk.user_id=?
                    WHERE c.parent_id IN ({$placeholders}) AND c.status='visible'
                    ORDER BY c.id ASC LIMIT {$remaining}";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(array_merge([$userId], $frontier));
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $frontier = [];
            foreach ($rows as $row) {
                $id = (int) $row['id'];
                if (isset($seen[$id])) { continue; }
                $seen[$id] = true;
                $row['depth'] = $depth;
                $row['media'] = $row['media_json'] !== null ? (json_decode((string) $row['media_json'], true) ?: []) : [];
                unset($row['media_json']);
                $row['liked'] = (int) $row['liked'] > 0;
                $out[] = $row;
                $frontier[] = $id;
            }
        }
        return $out;
    }

    public function like(int $commentId, int $userId): void
    {
        if ($commentId < 1 || $userId < 1) { throw new InvalidArgumentException('参数非法'); }
        $stmt = $this->pdo->prepare('SELECT id FROM sc_comment_like WHERE comment_id=? AND user_id=?');
        $stmt->execute([$commentId, $userId]);
        if ($stmt->fetchColumn() !== false) { return; }
        $own = !$this->pdo->inTransaction();
        if ($own) { $this->pdo->beginTransaction(); }
        try {
            $stmt = $this->pdo->prepare('INSERT INTO sc_comment_like (comment_id,user_id) VALUES (?,?)');
            try {
                $stmt->execute([$commentId, $userId]);
            } catch (PDOException $e) {
                if ((string) $e->getCode() === '23000') {
                    if ($own) { $this->pdo->commit(); }
                    return;
                }
                throw $e;
            }
            $stmt = $this->pdo->prepare('UPDATE sc_comment SET like_count=like_count+1 WHERE id=?');
            $stmt->execute([$commentId]);
            if ($own) { $this->pdo->commit(); }
        } catch (Throwable $e) {
            if ($own && $this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
    }

    public function softDelete(int $commentId, int $userId): void
    {
        $stmt = $this->pdo->prepare('SELECT user_id,status,parent_id,reply_count FROM sc_comment WHERE id=?');
        $stmt->execute([$commentId]);
        $r = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($r) || (int) $r['user_id'] !== $userId) { throw new RuntimeException('只能删除自己的评论'); }
        if ((string) $r['status'] === 'deleted') { return; }
        if ((int) ($r['parent_id'] ?? 0) === 0 && (int) ($r['reply_count'] ?? 0) > 0) {
            throw new RuntimeException('该评论仍有回复，请先处理回复');
        }
        $own = !$this->pdo->inTransaction();
        if ($own) { $this->pdo->beginTransaction(); }
        try {
            $stmt = $this->pdo->prepare("UPDATE sc_comment SET status='deleted',body='[评论已删除]',media_json=NULL WHERE id=?");
            $stmt->execute([$commentId]);
            $parentId = (int) ($r['parent_id'] ?? 0);
            if ($parentId > 0) {
                $upd = $this->pdo->prepare('UPDATE sc_comment SET reply_count=CASE WHEN reply_count>0 THEN reply_count-1 ELSE 0 END WHERE id=?');
                $upd->execute([$parentId]);
            }
            if ($own) { $this->pdo->commit(); }
        } catch (Throwable $e) {
            if ($own && $this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
    }

    /** Latest-first page, with an older cursor for prepend-free append pagination. */
    public function listThread(string $entityType, string $entityId, int $beforeId = 0, int $limit = 20, int $userId = 0, int $parentId = 0): array
    {
        $limit = max(1, min(50, $limit));
        $where = "c.entity_type=? AND c.entity_id=? AND c.status='visible' AND c.parent_id=?";
        $args = [$userId, $entityType, $entityId, $parentId];
        if ($beforeId > 0) { $where .= ' AND c.id<?'; $args[] = $beforeId; }
        $sql = "SELECT c.*, (lk.id IS NOT NULL) AS liked FROM sc_comment c LEFT JOIN sc_comment_like lk ON lk.comment_id=c.id AND lk.user_id=? WHERE {$where} ORDER BY c.id DESC LIMIT " . ($limit + 1);
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($args);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $hasMore = count($rows) > $limit;
        if ($hasMore) { array_pop($rows); }
        $rows = array_reverse($rows);
        foreach ($rows as &$r) { $r['media'] = $r['media_json'] !== null ? (json_decode((string) $r['media_json'], true) ?: []) : []; unset($r['media_json']); $r['liked'] = (int) $r['liked'] > 0; }
        unset($r);
        $next = $hasMore && $rows !== [] ? (int) $rows[0]['id'] : 0;
        $count = $this->pdo->prepare("SELECT COUNT(*) FROM sc_comment WHERE entity_type=? AND entity_id=? AND status='visible' AND parent_id=?");
        $count->execute([$entityType, $entityId, $parentId]);
        return ['items' => $rows, 'next' => $next, 'count' => count($rows), 'total' => (int) $count->fetchColumn(), 'has_more' => $hasMore];
    }

    public function count(string $entityType, string $entityId): int
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM sc_comment WHERE entity_type=? AND entity_id=? AND status='visible'");
        $stmt->execute([$entityType, $entityId]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * 评论统计：总数 / 主评论 / 回复 / 参与用户 / 点赞 / 最新时间。
     *
     * @return array{total:int,roots:int,replies:int,users:int,likes:int,latest:string}
     */
    public function stats(string $entityType, string $entityId): array
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) AS total, COALESCE(SUM(parent_id=0),0) AS roots, COALESCE(SUM(parent_id>0),0) AS replies, COUNT(DISTINCT user_id) AS users, COALESCE(SUM(like_count),0) AS likes, MAX(created_at) AS latest FROM sc_comment WHERE entity_type=? AND entity_id=? AND status='visible'");
        $stmt->execute([$entityType, $entityId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        return [
            'total' => (int) ($row['total'] ?? 0),
            'roots' => (int) ($row['roots'] ?? 0),
            'replies' => (int) ($row['replies'] ?? 0),
            'users' => (int) ($row['users'] ?? 0),
            'likes' => (int) ($row['likes'] ?? 0),
            'latest' => (string) ($row['latest'] ?? ''),
        ];
    }

    /**
     * 评论搜索：正文 LIKE + 数字关键词按用户 ID 精确匹配；回复带父评论摘要，便于定位上下文。
     *
     * @return array{items:array<int,array<string,mixed>>,count:int}
     */
    public function search(string $entityType, string $entityId, string $q, int $limit = 50, int $userId = 0): array
    {
        $q = trim($q);
        if ($q === '') { return ['items' => [], 'count' => 0]; }
        $limit = max(1, min(100, $limit));
        $keyword = trim(str_replace(['%', '_', '\\'], '', $q));
        if ($keyword === '') { return ['items' => [], 'count' => 0]; }
        $where = "(c.entity_type=? AND c.entity_id=? AND c.status='visible') AND (c.body LIKE ?";
        $whereArgs = [$entityType, $entityId, '%' . $keyword . '%'];
        if (preg_match('/^\d{1,18}$/', $q) === 1) {
            $where .= ' OR c.user_id=?';
            $whereArgs[] = (int) $q;
        }
        $where .= ')';

        $countStmt = $this->pdo->prepare('SELECT COUNT(*) FROM sc_comment c WHERE ' . $where);
        $countStmt->execute($whereArgs);
        $total = (int) $countStmt->fetchColumn();

        $sql = "SELECT c.*, (lk.id IS NOT NULL) AS liked, p.body AS parent_body, p.user_id AS parent_user_id
                FROM sc_comment c
                LEFT JOIN sc_comment_like lk ON lk.comment_id=c.id AND lk.user_id=?
                LEFT JOIN sc_comment p ON p.id=c.parent_id AND p.status='visible'
                WHERE {$where}
                ORDER BY c.id DESC LIMIT {$limit}";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(array_merge([$userId], $whereArgs));
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as &$r) {
            $r['media'] = $r['media_json'] !== null ? (json_decode((string) $r['media_json'], true) ?: []) : [];
            unset($r['media_json']);
            $r['liked'] = (int) $r['liked'] > 0;
        }
        unset($r);
        return ['items' => $rows, 'count' => $total];
    }
}
