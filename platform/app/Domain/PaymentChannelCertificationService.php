<?php
declare(strict_types=1);

/** 支付渠道沙箱联调认证记录：支付宝/微信/银联在 sandbox 的通过/失败状态。 */
final class PaymentChannelCertificationService
{
    private const PROVIDERS = ['alipay', 'wechat', 'unionpay'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<int,array<string,mixed>> */
    public function list(string $environment = 'sandbox'): array
    {
        try {
            $stmt = $this->pdo->prepare('SELECT * FROM sc_payment_channel_certification WHERE environment=? ORDER BY provider');
            $stmt->execute([$environment]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) { return []; }
    }

    /** @return array<string,mixed> */
    public function record(string $provider, string $status, string $note, array $viewer): array
    {
        if (!in_array((string) ($viewer['role'] ?? ''), ['admin'], true)) { throw new RuntimeException('只有管理员可以登记渠道联调结果'); }
        if (!in_array($provider, self::PROVIDERS, true)) { throw new InvalidArgumentException('不支持的支付渠道'); }
        if (!in_array($status, ['pending', 'passed', 'failed'], true)) { throw new InvalidArgumentException('联调状态非法'); }
        $now = date('Y-m-d H:i:s');
        $existing = $this->find($provider);
        if ($existing === null) {
            $this->pdo->prepare('INSERT INTO sc_payment_channel_certification (provider,environment,status,note,tester_id,tested_at,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?)')
                ->execute([$provider, 'sandbox', $status, mb_substr($note, 0, 500), (int) ($viewer['id'] ?? 0), $status === 'pending' ? null : $now, $now, $now]);
        } else {
            $this->pdo->prepare('UPDATE sc_payment_channel_certification SET status=?,note=?,tester_id=?,tested_at=?,updated_at=? WHERE id=?')
                ->execute([$status, mb_substr($note, 0, 500), (int) ($viewer['id'] ?? 0), $status === 'pending' ? null : $now, $now, (int) $existing['id']]);
        }
        return $this->find($provider) ?? [];
    }

    /** @return array<string,mixed>|null */
    public function find(string $provider): ?array
    {
        try { $stmt = $this->pdo->prepare('SELECT * FROM sc_payment_channel_certification WHERE provider=? AND environment=? LIMIT 1'); $stmt->execute([$provider, 'sandbox']); $row = $stmt->fetch(PDO::FETCH_ASSOC); return is_array($row) ? $row : null; } catch (Throwable) { return null; }
    }
}
