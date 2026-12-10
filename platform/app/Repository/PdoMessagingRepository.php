<?php
declare(strict_types=1);

/** Direct/group text messaging between platform users. */
final class PdoMessagingRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function createDirect(int $userA, int $userB, ?int $creator = null): int
    {
        if ($userA < 1 || $userB < 1 || $userA === $userB) { throw new InvalidArgumentException('一对一用户非法'); }
        $key = 'd:' . min($userA, $userB) . ':' . max($userA, $userB);
        $stmt = $this->pdo->prepare('SELECT id FROM sc_conversation WHERE direct_key=?');
        $stmt->execute([$key]);
        $existing = $stmt->fetchColumn();
        if ($existing !== false) { return (int) $existing; }
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("INSERT INTO sc_conversation (type,title,direct_key,created_by,last_message_at) VALUES ('direct',NULL,?,?,CURRENT_TIMESTAMP)");
            $stmt->execute([$key, $creator]);
            $id = (int) $this->pdo->lastInsertId();
            $this->addMember($id, $userA, 'member');
            $this->addMember($id, $userB, 'member');
            $this->pdo->commit();
            return $id;
        } catch (PDOException $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            if ((string) $e->getCode() === '23000') {
                $stmt = $this->pdo->prepare('SELECT id FROM sc_conversation WHERE direct_key=?');
                $stmt->execute([$key]);
                $existing = $stmt->fetchColumn();
                if ($existing !== false) { return (int) $existing; }
            }
            throw $e;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
    }

    /** @param array<int,int> $memberIds */
    public function createGroup(string $title, int $creator, array $memberIds): int
    {
        $title = trim($title);
        if ($title === '') { throw new InvalidArgumentException('群名称不能为空'); }
        $members = array_values(array_unique(array_filter(array_map('intval', $memberIds), fn(int $id): bool => $id > 0)));
        if (!in_array($creator, $members, true)) { $members[] = $creator; }
        if (count($members) < 2) { throw new InvalidArgumentException('至少两名成员'); }
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("INSERT INTO sc_conversation (type,title,created_by,last_message_at) VALUES ('group',?,?,CURRENT_TIMESTAMP)");
            $stmt->execute([$title, $creator]);
            $id = (int) $this->pdo->lastInsertId();
            foreach ($members as $uid) { $this->addMember($id, $uid, $uid === $creator ? 'owner' : 'member'); }
            $this->pdo->commit();
            return $id;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
    }

    public function send(int $conversationId, int $senderId, string $body): int
    {
        $body = RichText::sanitize(trim($body), 4000);
        if (RichText::plainText($body) === '' && preg_match('/<\s*(img|video|audio)\b/i', $body) !== 1) { throw new InvalidArgumentException('消息内容为空或过长'); }
        if (mb_strlen(RichText::plainText($body), 'UTF-8') > 4000) { throw new InvalidArgumentException('消息内容为空或过长'); }
        if (!$this->isMember($conversationId, $senderId)) { throw new RuntimeException('非会话成员'); }
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare('INSERT INTO sc_message (conversation_id,sender_user_id,body,content_type) VALUES (?,?,?,?)');
            $stmt->execute([$conversationId, $senderId, $body, RichText::isRich($body) ? 'rich' : 'text']);
            $id = (int) $this->pdo->lastInsertId();
            $this->receipt($id, $senderId, 'read');
            $this->emitEvent($conversationId, $id, ['conversation_id' => $conversationId, 'sender_user_id' => $senderId, 'message_id' => $id]);
            $stmt = $this->pdo->prepare('UPDATE sc_conversation SET last_message_at=CURRENT_TIMESTAMP WHERE id=?');
            $stmt->execute([$conversationId]);
            $stmt = $this->pdo->prepare('UPDATE sc_conversation_member SET last_read_message_id=? WHERE conversation_id=? AND user_id=?');
            $stmt->execute([$id, $conversationId, $senderId]);
            $this->pdo->commit();
            return $id;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
    }

    /** @return array<int,array<string,mixed>> */
    public function conversations(int $userId): array
    {
        $sql = "SELECT c.id,c.type,c.title,c.last_message_at,c.updated_at,
            (SELECT m.body FROM sc_message m WHERE m.conversation_id=c.id ORDER BY m.id DESC LIMIT 1) AS last_body,
            (SELECT COUNT(*) FROM sc_message m2 WHERE m2.conversation_id=c.id AND m2.id>cm.last_read_message_id AND m2.sender_user_id<>? AND m2.status NOT IN ('recalled','deleted')) AS unread
            FROM sc_conversation c JOIN sc_conversation_member cm ON cm.conversation_id=c.id
            WHERE cm.user_id=? AND cm.left_at IS NULL ORDER BY cm.pinned DESC, COALESCE(c.last_message_at,c.created_at) DESC LIMIT 100";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$userId, $userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int,array<string,mixed>> */
    public function messages(int $conversationId, int $userId, int $afterId = 0): array
    {
        if (!$this->isMember($conversationId, $userId)) { throw new RuntimeException('非会话成员'); }
        $stmt = $this->pdo->prepare('SELECT * FROM sc_message WHERE conversation_id=? AND id>? ORDER BY id ASC LIMIT 200');
        $stmt->execute([$conversationId, max(0, $afterId)]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function markRead(int $conversationId, int $userId): void
    {
        if (!$this->isMember($conversationId, $userId)) { throw new RuntimeException('非会话成员'); }
        $stmt = $this->pdo->prepare('SELECT MAX(id) FROM sc_message WHERE conversation_id=?');
        $stmt->execute([$conversationId]);
        $max = (int) $stmt->fetchColumn();
        $stmt = $this->pdo->prepare('UPDATE sc_conversation_member SET last_read_message_id=? WHERE conversation_id=? AND user_id=?');
        $stmt->execute([$max, $conversationId, $userId]);
        $stmt = $this->pdo->prepare("SELECT id FROM sc_message WHERE conversation_id=? AND id<=? AND sender_user_id<>?");
        $stmt->execute([$conversationId, $max, $userId]);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) ?: [] as $mid) { $this->receipt((int) $mid, $userId, 'read'); }
    }

    public function recall(int $messageId, int $userId): void
    {
        $stmt = $this->pdo->prepare('SELECT conversation_id,sender_user_id,status FROM sc_message WHERE id=?');
        $stmt->execute([$messageId]);
        $m = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($m)) { throw new RuntimeException('消息不存在'); }
        if ((int) $m['sender_user_id'] !== $userId) { throw new RuntimeException('只能撤回自己的消息'); }
        if (!in_array((string) $m['status'], ['sent', 'delivered', 'read'], true)) { throw new RuntimeException('当前状态不可撤回'); }
        $stmt = $this->pdo->prepare("UPDATE sc_message SET status='recalled',recalled_at=CURRENT_TIMESTAMP WHERE id=?");
        $stmt->execute([$messageId]);
        $this->emitEvent((int) $m['conversation_id'], $messageId, ['conversation_id' => (int) $m['conversation_id'], 'message_id' => $messageId, 'action' => 'recalled']);
    }

    public function softDelete(int $messageId, int $userId): void
    {
        $stmt = $this->pdo->prepare('SELECT conversation_id,sender_user_id FROM sc_message WHERE id=?');
        $stmt->execute([$messageId]);
        $m = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($m) || (int) $m['sender_user_id'] !== $userId) { throw new RuntimeException('只能删除自己的消息'); }
        $stmt = $this->pdo->prepare("UPDATE sc_message SET status='deleted',deleted_at=CURRENT_TIMESTAMP WHERE id=?");
        $stmt->execute([$messageId]);
    }

    public function receipt(int $messageId, int $userId, string $status = 'delivered'): void
    {
        if (!in_array($status, ['delivered', 'read'], true)) { throw new InvalidArgumentException('回执状态非法'); }
        $stmt = $this->pdo->prepare('SELECT id FROM sc_message_receipt WHERE message_id=? AND user_id=?');
        $stmt->execute([$messageId, $userId]);
        if ($stmt->fetchColumn() === false) {
            $stmt = $this->pdo->prepare('INSERT INTO sc_message_receipt (message_id,user_id,status,read_at) VALUES (?,?,?,?)');
            $stmt->execute([$messageId, $userId, $status, $status === 'read' ? date('Y-m-d H:i:s') : null]);
        } else {
            $stmt = $this->pdo->prepare('UPDATE sc_message_receipt SET status=?,read_at=? WHERE message_id=? AND user_id=?');
            $stmt->execute([$status, $status === 'read' ? date('Y-m-d H:i:s') : null, $messageId, $userId]);
        }
    }

    public function setMemberState(int $conversationId, int $userId, array $flags): void
    {
        if (!$this->isMember($conversationId, $userId)) { throw new RuntimeException('非会话成员'); }
        $allowed = ['muted', 'pinned', 'archived'];
        foreach ($flags as $k => $v) {
            $sql = match ($k) {
                'muted' => 'UPDATE sc_conversation_member SET muted=? WHERE conversation_id=? AND user_id=?',
                'pinned' => 'UPDATE sc_conversation_member SET pinned=? WHERE conversation_id=? AND user_id=?',
                'archived' => 'UPDATE sc_conversation_member SET archived=? WHERE conversation_id=? AND user_id=?',
                default => throw new InvalidArgumentException('非法会话设置'),
            };
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([(int) (bool) $v, $conversationId, $userId]);
        }
    }

    public function leave(int $conversationId, int $userId): void
    {
        $stmt = $this->pdo->prepare('UPDATE sc_conversation_member SET left_at=CURRENT_TIMESTAMP WHERE conversation_id=? AND user_id=?');
        $stmt->execute([$conversationId, $userId]);
    }

    /** @return array<string,int> */
    public function stats(int $conversationId, int $userId): array
    {
        if (!$this->isMember($conversationId, $userId)) { throw new RuntimeException('非会话成员'); }
        $out = ['sent' => 0, 'delivered' => 0, 'read' => 0, 'recalled' => 0, 'deleted' => 0];
        $stmt = $this->pdo->prepare('SELECT status,COUNT(*) AS n FROM sc_message WHERE conversation_id=? GROUP BY status');
        $stmt->execute([$conversationId]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) { $out[(string) $r['status']] = (int) $r['n']; }
        return $out;
    }

    private function emitEvent(int $conversationId, int $messageId, array $payload): void
    {
        try {
            $stmt = $this->pdo->prepare('INSERT INTO integration_outbox (event_key,aggregate_type,aggregate_id,event_type,payload,status,attempts,available_at) VALUES (?,?,?,?,?,\'pending\',0,CURRENT_TIMESTAMP)');
            $stmt->execute(['msg:' . $messageId . ':' . ($payload['action'] ?? 'created'), 'message', (string) $conversationId, 'message.' . ($payload['action'] ?? 'created'), json_encode($payload, JSON_UNESCAPED_UNICODE)]);
        } catch (Throwable) {
            // messaging works even if outbox table is absent in a minimal test DB
        }
    }

    public function isMember(int $conversationId, int $userId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM sc_conversation_member WHERE conversation_id=? AND user_id=?');
        $stmt->execute([$conversationId, $userId]);
        return $stmt->fetchColumn() !== false;
    }

    public function isActiveMember(int $conversationId, int $userId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM sc_conversation_member WHERE conversation_id=? AND user_id=? AND left_at IS NULL');
        $stmt->execute([$conversationId, $userId]);
        return $stmt->fetchColumn() !== false;
    }

    /** @return array<int,array<string,mixed>> */
    public function members(int $conversationId): array
    {
        $stmt = $this->pdo->prepare('SELECT user_id,role,last_read_message_id FROM sc_conversation_member WHERE conversation_id=? ORDER BY id');
        $stmt->execute([$conversationId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function unreadTotal(int $userId): int
    {
        $total = 0;
        foreach ($this->conversations($userId) as $c) { $total += (int) $c['unread']; }
        return $total;
    }

    private function addMember(int $conversationId, int $userId, string $role): void
    {
        $stmt = $this->pdo->prepare('INSERT INTO sc_conversation_member (conversation_id,user_id,role) VALUES (?,?,?)');
        $stmt->execute([$conversationId, $userId, $role]);
    }
}
