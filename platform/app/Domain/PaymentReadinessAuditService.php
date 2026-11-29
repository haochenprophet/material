<?php
declare(strict_types=1);

/** 支付就绪检查留痕：记录 mock/live、渠道就绪数量与快照，便于上线审计。 */
final class PaymentReadinessAuditService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string,mixed> */
    public function record(): array
    {
        $readiness = (new PaymentLiveReadinessService())->readiness();
        $ready = 0; $total = 0;
        foreach ((array) ($readiness['providers'] ?? []) as $provider) { $total++; if (!empty($provider['ready'])) { $ready++; } }
        $this->pdo->prepare('INSERT INTO sc_payment_readiness_check (mode,providers_ready,providers_total,snapshot_json,created_at) VALUES (?,?,?,?,?)')
            ->execute([(string) ($readiness['mode'] ?? 'mock'), $ready, $total, json_encode($readiness, JSON_UNESCAPED_UNICODE), date('Y-m-d H:i:s')]);
        return ['id' => (int) $this->pdo->lastInsertId(), 'mode' => $readiness['mode'] ?? 'mock', 'ready' => $ready, 'total' => $total];
    }

    /** @return array<int,array<string,mixed>> */
    public function recent(int $limit = 10): array
    {
        try {
            return $this->pdo->query('SELECT id,mode,providers_ready,providers_total,created_at FROM sc_payment_readiness_check ORDER BY id DESC LIMIT ' . max(1, min(50, $limit)))->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) { return []; }
    }
}
