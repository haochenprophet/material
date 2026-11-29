<?php
declare(strict_types=1);

/** 需求通知外部通道偏好：邮件/短信/IM webhook。 */
final class PdoDemandNotificationPreferenceRepository
{
    public const TABLE = 'sc_demand_notification_pref';

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string,mixed> */
    public function get(int $userId): array
    {
        $default = ['user_id' => $userId, 'email' => '', 'phone' => '', 'im_webhook' => '', 'email_enabled' => false, 'sms_enabled' => false, 'im_enabled' => false];
        if ($userId < 1) { return $default; }
        $stmt = $this->pdo->prepare('SELECT * FROM ' . self::TABLE . ' WHERE user_id=? LIMIT 1');
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) { return $default; }
        return [
            'user_id' => $userId, 'email' => (string) ($row['email'] ?? ''), 'phone' => (string) ($row['phone'] ?? ''),
            'im_webhook' => (string) ($row['im_webhook'] ?? ''),
            'email_enabled' => (bool) ($row['email_enabled'] ?? false),
            'sms_enabled' => (bool) ($row['sms_enabled'] ?? false),
            'im_enabled' => (bool) ($row['im_enabled'] ?? false),
        ];
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    public function save(int $userId, array $input): array
    {
        if ($userId < 1) { throw new InvalidArgumentException('用户身份非法'); }
        $email = trim((string) ($input['email'] ?? ''));
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) { throw new InvalidArgumentException('邮箱格式非法'); }
        $phone = preg_replace('/\s+/', '', (string) ($input['phone'] ?? '')) ?? '';
        $webhook = trim((string) ($input['im_webhook'] ?? ''));
        if ($webhook !== '' && preg_match('#^https?://#i', $webhook) !== 1) { throw new InvalidArgumentException('IM webhook 必须是 http(s) 地址'); }
        $now = date('Y-m-d H:i:s');
        $existing = $this->pdo->prepare('SELECT id FROM ' . self::TABLE . ' WHERE user_id=? LIMIT 1');
        $existing->execute([$userId]);
        $id = $existing->fetchColumn();
        if ($id !== false) {
            $this->pdo->prepare('UPDATE ' . self::TABLE . ' SET email=?,phone=?,im_webhook=?,email_enabled=?,sms_enabled=?,im_enabled=?,updated_at=? WHERE user_id=?')
                ->execute([mb_substr($email, 0, 191), mb_substr($phone, 0, 32), mb_substr($webhook, 0, 255), !empty($input['email_enabled']) ? 1 : 0, !empty($input['sms_enabled']) ? 1 : 0, !empty($input['im_enabled']) ? 1 : 0, $now, $userId]);
        } else {
            $this->pdo->prepare('INSERT INTO ' . self::TABLE . ' (user_id,email,phone,im_webhook,email_enabled,sms_enabled,im_enabled,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?)')
                ->execute([$userId, mb_substr($email, 0, 191), mb_substr($phone, 0, 32), mb_substr($webhook, 0, 255), !empty($input['email_enabled']) ? 1 : 0, !empty($input['sms_enabled']) ? 1 : 0, !empty($input['im_enabled']) ? 1 : 0, $now, $now]);
        }
        return $this->get($userId);
    }
}
