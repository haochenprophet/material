<?php
declare(strict_types=1);

/**
 * 通知队列：模板渲染 → 落 outbox（dedupe_key 幂等）→ 待发批量 → 发送结果回写。
 * 只写通知队列，不发送；发送由 worker（邮件/短信网关）消费。
 */
final class NotificationQueue
{
    public function __construct(private readonly PDO $pdo)
    {
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    /**
     * @param array<string,string|int> $vars
     * @param array<string,mixed> $payload
     * @return array{id:int,deduped:bool,ok:bool,reason:string}
     */
    public function enqueue(string $template, string $channel, string $recipient, array $vars, array $payload = [], string $businessKey = ''): array
    {
        $rendered = NotificationTemplate::render($template, $channel, $vars);
        if ($rendered['ok'] !== true) {
            return ['id' => 0, 'deduped' => false, 'ok' => false, 'reason' => 'template_missing_vars:' . implode(',', $rendered['missing'])];
        }
        $recipient = trim($recipient);
        if ($recipient === '') {
            throw new InvalidArgumentException('接收方不能为空');
        }
        $dedupe = hash('sha256', $template . '|' . $channel . '|' . strtolower($recipient) . '|' . $businessKey);
        $st = $this->pdo->prepare('SELECT id, status FROM sc_notification_outbox WHERE dedupe_key = ? LIMIT 1');
        $st->execute([$dedupe]);
        $existing = $st->fetch(PDO::FETCH_ASSOC);
        if (is_array($existing)) {
            return ['id' => (int) $existing['id'], 'deduped' => true, 'ok' => true, 'reason' => (string) $existing['status']];
        }
        $ins = $this->pdo->prepare('INSERT INTO sc_notification_outbox (channel, template, recipient, body, payload_json, dedupe_key, status, next_attempt_at) VALUES (?,?,?,?,?,?,\'pending\',?)');
        $ins->execute([$channel, $template, $recipient, $rendered['text'], json_encode($payload, JSON_UNESCAPED_UNICODE) ?: '{}', $dedupe, date('Y-m-d H:i:s')]);
        return ['id' => (int) $this->pdo->lastInsertId(), 'deduped' => false, 'ok' => true, 'reason' => 'queued'];
    }

    /** @return array<int,array<string,mixed>> 待发批次（按 next_attempt_at） */
    public function pending(int $limit = 50): array
    {
        $limit = max(1, min(200, $limit));
        $st = $this->pdo->prepare('SELECT * FROM sc_notification_outbox WHERE status = \'pending\' AND (next_attempt_at IS NULL OR next_attempt_at <= ?) ORDER BY id LIMIT ' . $limit);
        $st->execute([date('Y-m-d H:i:s')]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function markSent(int $id): bool
    {
        $st = $this->pdo->prepare('UPDATE sc_notification_outbox SET status=\'sent\', sent_at=?, attempts=attempts+1, last_error=NULL, updated_at=? WHERE id=? AND status=\'pending\'');
        $st->execute([date('Y-m-d H:i:s'), date('Y-m-d H:i:s'), $id]);
        return $st->rowCount() > 0;
    }

    /** 失败：3 次内重试（指数退避），超过则 failed（不删除） */
    public function markFailed(int $id, string $error, int $maxAttempts = 3): array
    {
        $st = $this->pdo->prepare('SELECT attempts FROM sc_notification_outbox WHERE id = ? LIMIT 1');
        $st->execute([$id]);
        $attempts = (int) $st->fetchColumn();
        $next = $attempts + 1;
        $status = $next >= $maxAttempts ? 'failed' : 'pending';
        $delay = (int) min(3600, 60 * (2 ** max(0, $next - 1)));
        $up = $this->pdo->prepare('UPDATE sc_notification_outbox SET status=?, attempts=?, last_error=?, next_attempt_at=?, updated_at=? WHERE id=?');
        $up->execute([$status, $next, mb_substr($error, 0, 500), date('Y-m-d H:i:s', time() + $delay), date('Y-m-d H:i:s'), $id]);
        return ['status' => $status, 'attempts' => $next, 'retry_in' => $status === 'pending' ? $delay : 0];
    }

    /** 业务取消/不再需要：置 skipped（不删除） */
    public function skip(int $id, string $reason = ''): bool
    {
        $st = $this->pdo->prepare('UPDATE sc_notification_outbox SET status=\'skipped\', last_error=?, updated_at=? WHERE id=? AND status=\'pending\'');
        $st->execute([mb_substr($reason, 0, 500), date('Y-m-d H:i:s'), $id]);
        return $st->rowCount() > 0;
    }

    /** 人工确认后的重投：failed → pending，attempts 归零（不删除历史错误） */
    public function retryFailed(int $limit = 50): int
    {
        $limit = max(1, min(500, $limit));
        $st = $this->pdo->prepare('SELECT id FROM sc_notification_outbox WHERE status = \'failed\' ORDER BY id LIMIT ' . $limit);
        $st->execute();
        $ids = $st->fetchAll(PDO::FETCH_COLUMN) ?: [];
        if ($ids === []) {
            return 0;
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $up = $this->pdo->prepare('UPDATE sc_notification_outbox SET status=\'pending\', attempts=0, next_attempt_at=?, updated_at=? WHERE id IN (' . $in . ') AND status=\'failed\'');
        $up->execute(array_merge([date('Y-m-d H:i:s'), date('Y-m-d H:i:s')], array_map('intval', $ids)));
        return $up->rowCount();
    }

    /** @return array<string,int> */
    public function stats(): array
    {
        $out = ['pending' => 0, 'sent' => 0, 'failed' => 0, 'skipped' => 0];
        foreach ($this->pdo->query('SELECT status, COUNT(*) AS c FROM sc_notification_outbox GROUP BY status')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            $out[(string) $r['status']] = (int) $r['c'];
        }
        return $out;
    }

    public static function rules(): array
    {
        return [
            'dedupe_key = 模板+渠道+接收方+业务键，重复入队直接复用',
            '发送失败 3 次内指数退避重试，之后 failed（不删除）',
            '接收方邮箱/手机号仅按业务需要存储，日志用脱敏值',
            '状态机 pending→sent|failed|skipped，无删除操作',
        ];
    }
}
