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
        $body = trim($body);
        if ($body === '' || mb_strlen($body) > 4000) { throw new InvalidArgumentException('消息内容为空或过长'); }
        if (!$this->isMember($conversationId, $senderId)) { throw new RuntimeException('非会话成员'); }
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare('INSERT INTO sc_message (conversation_id,sender_user_id,body,content_type) VALUES (?,?,?,?)');
            $stmt->execute([$conversationId, $senderId, $body, 'text']);
            $id = (int) $this->pdo->lastInsertId();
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
            (SELECT COUNT(*) FROM sc_message m2 WHERE m2.conversation_id=c.id AND m2.id>cm.last_read_message_id AND m2.sender_user_id<>?) AS unread
            FROM sc_conversation c JOIN sc_conversation_member cm ON cm.conversation_id=c.id
            WHERE cm.user_id=? ORDER BY COALESCE(c.last_message_at,c.created_at) DESC LIMIT 100";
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
    }

    public function isMember(int $conversationId, int $userId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM sc_conversation_member WHERE conversation_id=? AND user_id=?');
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
