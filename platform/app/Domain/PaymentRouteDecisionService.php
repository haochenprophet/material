<?php
declare(strict_types=1);

/** 支付智能路由决策留痕：账单、选中渠道、金额、候选原因。 */
final class PaymentRouteDecisionService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @param array<string,mixed> $reason */
    public function record(string $billNo, string $provider, float $amount, array $reason): int
    {
        try {
            $this->pdo->prepare('INSERT INTO sc_payment_route_decision (bill_no,provider,amount,reason_json,created_at) VALUES (?,?,?,?,?)')
                ->execute([$billNo, $provider, $amount, json_encode($reason, JSON_UNESCAPED_UNICODE), date('Y-m-d H:i:s')]);
            return (int) $this->pdo->lastInsertId();
        } catch (Throwable) {
            return 0;
        }
    }

    /** @return array<int,array<string,mixed>> */
    public function recent(int $limit = 20): array
    {
        try { return $this->pdo->query('SELECT * FROM sc_payment_route_decision ORDER BY id DESC LIMIT ' . max(1, min(100, $limit)))->fetchAll(PDO::FETCH_ASSOC) ?: []; } catch (Throwable) { return []; }
    }
}
