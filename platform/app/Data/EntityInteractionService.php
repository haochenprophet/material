<?php
declare(strict_types=1);

/**
 * Universal entity interactions: favorite / like / share / comments.
 * DB rows are soft toggled; no delete is issued by this service.
 */
final class EntityInteractionService
{
    public const TYPES = [
        'store' => '店铺',
        'buyer' => '买家',
        'seller' => '卖家',
        'enterprise' => '企业',
        'material' => '物料',
        'bom' => 'BOM',
        'ui' => 'UI 物件',
    ];

    public function __construct(private readonly PDO $pdo)
    {
    }

    public static function typeLabel(string $type): string
    {
        return self::TYPES[$type] ?? '对象';
    }

    public function normalize(string $type, string $id): array
    {
        $type = strtolower(trim($type));
        $id = trim($id);
        if (!isset(self::TYPES[$type])) { throw new InvalidArgumentException('不支持的互动对象类型'); }
        if (!preg_match('/^[A-Za-z0-9:_-]{1,64}$/', $id)) { throw new InvalidArgumentException('互动对象 ID 非法'); }
        return [$type, $id];
    }

    public function exists(string $type, string $id): bool
    {
        [$type, $id] = $this->normalize($type, $id);
        if ($type === 'ui') { return true; }
        if ($type === 'bom') {
            // 演示 BOM 没有数据库行；仅显式 demo-bom 允许互动，其余非数字按 code 校验。
            if ($id === 'demo-bom') { return true; }
            try {
                if (ctype_digit($id)) { $s = $this->pdo->prepare('SELECT 1 FROM sc_bom WHERE id=? LIMIT 1'); $s->execute([(int) $id]); }
                else { $s = $this->pdo->prepare('SELECT 1 FROM sc_bom WHERE code=? LIMIT 1'); $s->execute([$id]); }
                return $s->fetchColumn() !== false;
            } catch (Throwable) { return false; }
        }
        try {
            if ($type === 'store') {
                $s = $this->pdo->prepare("SELECT 1 FROM store WHERE id=? AND status='active' LIMIT 1"); $s->execute([(int) $id]); return $s->fetchColumn() !== false;
            }
            if ($type === 'material') {
                $s = $this->pdo->prepare('SELECT 1 FROM material WHERE id=? AND deleted_at IS NULL LIMIT 1'); $s->execute([(int) $id]); return $s->fetchColumn() !== false;
            }
            if ($type === 'enterprise') {
                $s = $this->pdo->prepare("SELECT 1 FROM sc_enterprise WHERE id=? AND status='active' LIMIT 1"); $s->execute([(int) $id]); return $s->fetchColumn() !== false;
            }
            if ($type === 'buyer') {
                $s = $this->pdo->prepare('SELECT 1 FROM user WHERE id=? LIMIT 1'); $s->execute([(int) $id]); return $s->fetchColumn() !== false;
            }
            if ($type === 'seller') {
                $s = $this->pdo->prepare('SELECT 1 FROM sc_enterprise WHERE id=? LIMIT 1'); $s->execute([(int) $id]);
                if ($s->fetchColumn() !== false) { return true; }
                $s = $this->pdo->prepare('SELECT 1 FROM user WHERE id=? LIMIT 1'); $s->execute([(int) $id]); return $s->fetchColumn() !== false;
            }
        } catch (Throwable) { return false; }
        return false;
    }

    public function entityLabel(string $type, string $id): string
    {
        try {
            [$type, $id] = $this->normalize($type, $id);
            if ($type === 'store') { $s = $this->pdo->prepare('SELECT name FROM store WHERE id=?'); $s->execute([(int) $id]); $v = $s->fetchColumn(); return $v !== false ? (string) $v : '店铺'; }
            if ($type === 'material') { $s = $this->pdo->prepare('SELECT name FROM material WHERE id=?'); $s->execute([(int) $id]); $v = $s->fetchColumn(); return $v !== false ? (string) $v : '物料'; }
            if ($type === 'enterprise') { $s = $this->pdo->prepare('SELECT name FROM sc_enterprise WHERE id=?'); $s->execute([(int) $id]); $v = $s->fetchColumn(); return $v !== false ? (string) $v : '企业'; }
            if ($type === 'buyer') { $s = $this->pdo->prepare('SELECT display_name FROM user WHERE id=?'); $s->execute([(int) $id]); $v = $s->fetchColumn(); return $v !== false ? (string) $v : '买家'; }
            if ($type === 'seller') {
                $s = $this->pdo->prepare('SELECT name FROM sc_enterprise WHERE id=?'); $s->execute([(int) $id]); $v = $s->fetchColumn();
                if ($v !== false) { return (string) $v; }
                $s = $this->pdo->prepare('SELECT display_name FROM user WHERE id=?'); $s->execute([(int) $id]); $v = $s->fetchColumn(); return $v !== false ? (string) $v : '卖家';
            }
            if ($type === 'bom') { return 'BOM ' . $id; }
        } catch (Throwable $e) { AppLog::warning(__FILE__, $e); }
        return self::typeLabel($type);
    }

    public function state(string $type, string $id, int $userId = 0): array
    {
        [$type, $id] = $this->normalize($type, $id);
        if (!$this->exists($type, $id)) { throw new RuntimeException('互动对象不存在'); }
        $out = ['entity_type' => $type, 'entity_id' => $id, 'counts' => ['like' => 0, 'favorite' => 0, 'comment' => 0, 'share' => 0], 'viewer' => ['like' => false, 'favorite' => false]];
        foreach (['like' => 'sc_entity_like', 'favorite' => 'sc_entity_favorite'] as $key => $table) {
            $s = $this->pdo->prepare("SELECT COUNT(*) FROM {$table} WHERE entity_type=? AND entity_id=? AND status='active'");
            $s->execute([$type, $id]); $out['counts'][$key] = (int) $s->fetchColumn();
            if ($userId > 0) {
                $s = $this->pdo->prepare("SELECT 1 FROM {$table} WHERE user_id=? AND entity_type=? AND entity_id=? AND status='active' LIMIT 1");
                $s->execute([$userId, $type, $id]); $out['viewer'][$key] = $s->fetchColumn() !== false;
            }
        }
        $s = $this->pdo->prepare("SELECT COUNT(*) FROM sc_comment WHERE entity_type=? AND entity_id=? AND status='visible'"); $s->execute([$type, $id]); $out['counts']['comment'] = (int) $s->fetchColumn();
        $s = $this->pdo->prepare('SELECT COUNT(*) FROM sc_share_event WHERE entity_type=? AND entity_id=?'); $s->execute([$type, $id]); $out['counts']['share'] = (int) $s->fetchColumn();
        return $out;
    }

    public function toggle(string $type, string $id, int $userId, string $action): array
    {
        [$type, $id] = $this->normalize($type, $id);
        if ($userId < 1) { throw new RuntimeException('请先登录'); }
        if (!in_array($action, ['like', 'favorite'], true)) { throw new InvalidArgumentException('互动动作非法'); }
        if (!$this->exists($type, $id)) { throw new RuntimeException('互动对象不存在'); }
        $table = $action === 'like' ? 'sc_entity_like' : 'sc_entity_favorite';
        $lock = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $this->pdo->beginTransaction();
        try {
            $s = $this->pdo->prepare("SELECT id,status FROM {$table} WHERE user_id=? AND entity_type=? AND entity_id=?{$lock}");
            $s->execute([$userId, $type, $id]);
            $row = $s->fetch(PDO::FETCH_ASSOC);
            if (is_array($row)) {
                $next = (string) $row['status'] === 'active' ? 'removed' : 'active';
                $this->pdo->prepare("UPDATE {$table} SET status=?,updated_at=CURRENT_TIMESTAMP WHERE id=?")->execute([$next, (int) $row['id']]);
            } else {
                $this->pdo->prepare("INSERT INTO {$table} (user_id,entity_type,entity_id,status) VALUES (?,?,?,'active')")->execute([$userId, $type, $id]);
                $next = 'active';
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
        $state = $this->state($type, $id, $userId);
        return ['action' => $action, 'active' => $next === 'active', 'counts' => $state['counts'], 'viewer' => $state['viewer']];
    }

    public function set(string $type, string $id, int $userId, string $action, bool $active): array
    {
        [$type, $id] = $this->normalize($type, $id);
        if ($userId < 1) { throw new RuntimeException('请先登录'); }
        if (!in_array($action, ['like', 'favorite'], true)) { throw new InvalidArgumentException('互动动作非法'); }
        if (!$this->exists($type, $id)) { throw new RuntimeException('互动对象不存在'); }
        $table = $action === 'like' ? 'sc_entity_like' : 'sc_entity_favorite';
        $lock = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $this->pdo->beginTransaction();
        try {
            $s = $this->pdo->prepare("SELECT id,status FROM {$table} WHERE user_id=? AND entity_type=? AND entity_id=?{$lock}");
            $s->execute([$userId, $type, $id]);
            $row = $s->fetch(PDO::FETCH_ASSOC);
            $next = $active ? 'active' : 'removed';
            if (is_array($row)) {
                if ((string) $row['status'] !== $next) { $this->pdo->prepare("UPDATE {$table} SET status=?,updated_at=CURRENT_TIMESTAMP WHERE id=?")->execute([$next, (int) $row['id']]); }
            } elseif ($active) {
                $this->pdo->prepare("INSERT INTO {$table} (user_id,entity_type,entity_id,status) VALUES (?,?,?,'active')")->execute([$userId, $type, $id]);
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
        $state = $this->state($type, $id, $userId);
        return ['action' => $action, 'active' => $active, 'counts' => $state['counts'], 'viewer' => $state['viewer']];
    }

    public function share(string $type, string $id, int $userId, string $channel = 'link'): array
    {
        [$type, $id] = $this->normalize($type, $id);
        if ($userId < 1) { throw new RuntimeException('请先登录'); }
        if (!$this->exists($type, $id)) { throw new RuntimeException('互动对象不存在'); }
        $channel = strtolower(trim($channel));
        if (!in_array($channel, ['link', 'copy', 'wechat', 'weibo', 'qzone', 'native'], true)) { $channel = 'link'; }
        $driver = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $cutoffSql = $driver === 'mysql' ? 'DATE_SUB(NOW(), INTERVAL 60 SECOND)' : "datetime('now','-60 seconds')";
        $s = $this->pdo->prepare("SELECT COUNT(*) FROM sc_share_event WHERE user_id=? AND entity_type=? AND entity_id=? AND created_at>= {$cutoffSql}");
        $s->execute([$userId, $type, $id]);
        if ((int) $s->fetchColumn() >= 10) { throw new RuntimeException('分享过于频繁，请稍后再试'); }
        $token = bin2hex(random_bytes(16));
        $this->pdo->prepare('INSERT INTO sc_share_event (user_id,entity_type,entity_id,channel,share_token) VALUES (?,?,?,?,?)')->execute([$userId, $type, $id, $channel, $token]);
        return ['token' => $token, 'channel' => $channel, 'count' => $this->state($type, $id, $userId)['counts']['share']];
    }

    public function comments(string $type, string $id, int $afterId = 0, int $limit = 20, int $userId = 0): array
    {
        [$type, $id] = $this->normalize($type, $id);
        if (!$this->exists($type, $id)) { throw new RuntimeException('互动对象不存在'); }
        return (new PdoCommentRepository($this->pdo))->list($type, $id, $afterId, $limit, $userId);
    }

    public function commentsThread(string $type, string $id, int $beforeId = 0, int $limit = 20, int $userId = 0): array
    {
        [$type, $id] = $this->normalize($type, $id);
        if (!$this->exists($type, $id)) { throw new RuntimeException('互动对象不存在'); }
        return (new PdoCommentRepository($this->pdo))->listThread($type, $id, $beforeId, $limit, $userId);
    }

    /** @return array{total:int,roots:int,replies:int,users:int,likes:int,latest:string} */
    public function commentStats(string $type, string $id): array
    {
        [$type, $id] = $this->normalize($type, $id);
        if (!$this->exists($type, $id)) { throw new RuntimeException('互动对象不存在'); }
        return (new PdoCommentRepository($this->pdo))->stats($type, $id);
    }

    /** @return array{items:array<int,array<string,mixed>>,count:int} */
    public function searchComments(string $type, string $id, string $q, int $limit = 50, int $userId = 0): array
    {
        [$type, $id] = $this->normalize($type, $id);
        if (!$this->exists($type, $id)) { throw new RuntimeException('互动对象不存在'); }
        return (new PdoCommentRepository($this->pdo))->search($type, $id, $q, $limit, $userId);
    }

    public function addComment(string $type, string $id, int $userId, string $body, string $contentType = 'text', array $media = [], int $parentId = 0, ?string $clientToken = null): int
    {
        [$type, $id] = $this->normalize($type, $id);
        if ($userId < 1) { throw new RuntimeException('请先登录'); }
        if (!$this->exists($type, $id)) { throw new RuntimeException('互动对象不存在'); }
        $body = trim($body);
        if (mb_strlen($body) > 2000) { throw new InvalidArgumentException('评论最多 2000 字'); }
        if ($body === '' && $media === []) { throw new InvalidArgumentException('评论内容不能为空'); }
        return (new PdoCommentRepository($this->pdo))->add($type, $id, $userId, $body, $contentType, $media, $parentId, $clientToken);
    }
}
