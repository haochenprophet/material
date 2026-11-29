<?php
declare(strict_types=1);

/**
 * 需求中心站内通知：用户通知 + admin 角色广播，dedupe_key 幂等。
 */
final class PdoDemandNotificationRepository
{
    public const TABLE = 'sc_demand_notification';

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @param array<string,mixed> $options */
    public function push(
        int $userId,
        string $audienceRole,
        string $rfqNo,
        string $noticeType,
        string $title,
        string $message,
        string $link,
        string $dedupeKey,
        array $options = []
    ): array {
        $dedupeKey = trim($dedupeKey);
        if ($dedupeKey === '' || preg_match('/^[A-Za-z0-9._:-]{4,120}$/', $dedupeKey) !== 1) {
            throw new InvalidArgumentException('通知 dedupe_key 非法');
        }
        $existing = $this->findByDedupe($dedupeKey);
        if ($existing !== null) { return $existing; }
        $now = date('Y-m-d H:i:s');
        try {
            $this->pdo->prepare('INSERT INTO ' . self::TABLE . ' (user_id,audience_role,rfq_no,notice_type,title,message,link,status,dedupe_key,created_at) VALUES (?,?,?,?,?,?,?,\'unread\',?,?)')
                ->execute([max(0, $userId), mb_substr(trim($audienceRole), 0, 20), mb_substr(trim($rfqNo), 0, 40), mb_substr(trim($noticeType), 0, 32), mb_substr(trim($title), 0, 160), mb_substr(trim($message), 0, 500), mb_substr(trim($link), 0, 255), $dedupeKey, $now]);
        } catch (PDOException $e) {
            if ((string) $e->getCode() !== '23000') { throw $e; }
        }
        try {
            (new OutboxRepository($this->pdo))->enqueue($dedupeKey, 'demand_notification', $rfqNo, 'demand.notification', [
                'user_id' => $userId, 'role' => $audienceRole, 'rfq_no' => $rfqNo,
                'notice_type' => $noticeType, 'title' => $title, 'link' => $link,
            ]);
        } catch (Throwable) {
            // 通知本身已落库，outbox 不可用时不影响主链。
        }
        if ($userId > 0) {
            try {
                $prefs = (new PdoDemandNotificationPreferenceRepository($this->pdo))->get($userId);
                $vars = ['title' => $title, 'message' => $message, 'link' => $link];
                $queue = new NotificationQueue($this->pdo);
                if (!empty($prefs['email_enabled']) && (string) $prefs['email'] !== '') {
                    $queue->enqueue('demand_notice', 'email', (string) $prefs['email'], $vars, [], $dedupeKey . ':email');
                }
                if (!empty($prefs['sms_enabled']) && (string) $prefs['phone'] !== '') {
                    $queue->enqueue('demand_notice', 'sms', (string) $prefs['phone'], $vars, [], $dedupeKey . ':sms');
                }
                if (!empty($prefs['im_enabled']) && (string) $prefs['im_webhook'] !== '') {
                    $queue->enqueue('demand_notice', 'im', (string) $prefs['im_webhook'], $vars, [], $dedupeKey . ':im');
                }
            } catch (Throwable) {
                // 外部通道不可用时保留站内通知。
            }
        }
        $row = $this->findByDedupe($dedupeKey);
        return $row ?? [
            'id' => 0, 'user_id' => $userId, 'audience_role' => $audienceRole, 'rfq_no' => $rfqNo,
            'notice_type' => $noticeType, 'title' => $title, 'message' => $message,
            'link' => $link, 'status' => 'unread', 'created_at' => $now,
        ];
    }

    /** @return array<string,mixed>|null */
    public function findByDedupe(string $dedupeKey): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM ' . self::TABLE . ' WHERE dedupe_key=? LIMIT 1');
        $stmt->execute([$dedupeKey]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->cast($row) : null;
    }

    /** @return array<int,array<string,mixed>> */
    public function listFor(int $userId, string $role, int $limit = 30, bool $unreadOnly = false): array
    {
        $limit = max(1, min(100, $limit));
        $sql = 'SELECT * FROM ' . self::TABLE . ' WHERE (user_id=? OR (user_id=0 AND audience_role=?))';
        if ($unreadOnly) { $sql .= " AND status='unread'"; }
        $sql .= ' ORDER BY id DESC LIMIT ' . $limit;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([max(0, $userId), $role]);
        return array_map([$this, 'cast'], $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    public function unreadCount(int $userId, string $role): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM ' . self::TABLE . ' WHERE status=\'unread\' AND (user_id=? OR (user_id=0 AND audience_role=?))');
        $stmt->execute([max(0, $userId), $role]);
        return (int) $stmt->fetchColumn();
    }

    public function markRead(int $id, int $userId, string $role): bool
    {
        $stmt = $this->pdo->prepare('UPDATE ' . self::TABLE . ' SET status=\'read\',read_at=? WHERE id=? AND status=\'unread\' AND (user_id=? OR (user_id=0 AND audience_role=?))');
        $stmt->execute([date('Y-m-d H:i:s'), $id, max(0, $userId), $role]);
        return $stmt->rowCount() > 0;
    }

    public function markAllRead(int $userId, string $role): int
    {
        $stmt = $this->pdo->prepare('UPDATE ' . self::TABLE . ' SET status=\'read\',read_at=? WHERE status=\'unread\' AND (user_id=? OR (user_id=0 AND audience_role=?))');
        $stmt->execute([date('Y-m-d H:i:s'), max(0, $userId), $role]);
        return $stmt->rowCount();
    }

    /** @return array<string,mixed> */
    public function preferences(int $userId): array
    {
        try { return (new PdoDemandNotificationPreferenceRepository($this->pdo))->get($userId); }
        catch (Throwable) { return ['user_id' => $userId, 'email' => '', 'phone' => '', 'im_webhook' => '', 'email_enabled' => false, 'sms_enabled' => false, 'im_enabled' => false]; }
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    public function savePreferences(int $userId, array $input): array
    {
        return (new PdoDemandNotificationPreferenceRepository($this->pdo))->save($userId, $input);
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function cast(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0), 'user_id' => (int) ($row['user_id'] ?? 0),
            'audience_role' => (string) ($row['audience_role'] ?? ''), 'rfq_no' => (string) ($row['rfq_no'] ?? ''),
            'notice_type' => (string) ($row['notice_type'] ?? ''), 'title' => (string) ($row['title'] ?? ''),
            'message' => (string) ($row['message'] ?? ''), 'link' => (string) ($row['link'] ?? ''),
            'status' => (string) ($row['status'] ?? 'unread'), 'created_at' => (string) ($row['created_at'] ?? ''),
            'read_at' => $row['read_at'] ?? null,
        ];
    }
}
