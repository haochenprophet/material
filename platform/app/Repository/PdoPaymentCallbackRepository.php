<?php
declare(strict_types=1);

/** Persistent payment callback events with provider+event idempotency. */
final class PdoPaymentCallbackRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function record(string $provider, string $eventId, string $eventType, ?string $paymentNo, ?string $externalId, float $amount, string $currency, string $rawBody, array $headers = []): array
    {
        if ($provider === '' || $eventId === '' || $eventType === '') { throw new InvalidArgumentException('回调事件字段非法'); }
        $stmt = $this->pdo->prepare('SELECT * FROM payment_callback WHERE provider=? AND event_id=?');
        $stmt->execute([$provider, $eventId]);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);
        if (is_array($existing)) { return $existing + ['duplicate' => true]; }
        $ins = $this->pdo->prepare("INSERT INTO payment_callback (provider,event_id,event_type,payment_no,external_id,amount,currency,raw_body,headers_json,verify_status,process_status) VALUES (?,?,?,?,?,?,?,?,?,'verified','received')");
        try {
            $ins->execute([$provider, $eventId, $eventType, $paymentNo, $externalId, $amount, strtoupper(substr($currency, 0, 3)), $rawBody, json_encode($headers, JSON_UNESCAPED_UNICODE)]);
        } catch (Throwable) {
            $stmt->execute([$provider, $eventId]);
            $existing = $stmt->fetch(PDO::FETCH_ASSOC);
            if (is_array($existing)) { return $existing + ['duplicate' => true]; }
            throw new RuntimeException('回调事件写入失败');
        }
        return ['id' => (int) $this->pdo->lastInsertId(), 'duplicate' => false];
    }

    public function markProcessed(int $id, string $status): void
    {
        if (!in_array($status, ['processed', 'duplicate', 'ignored', 'failed'], true)) { throw new InvalidArgumentException('回调处理状态非法'); }
        $stmt = $this->pdo->prepare('UPDATE payment_callback SET process_status=?,processed_at=CURRENT_TIMESTAMP WHERE id=?');
        $stmt->execute([$status, $id]);
    }

    public function findByEvent(string $provider, string $eventId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM payment_callback WHERE provider=? AND event_id=?');
        $stmt->execute([$provider, $eventId]);
        $r = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($r) ? $r : null;
    }
}
