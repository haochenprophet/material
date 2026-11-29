<?php
declare(strict_types=1);

/** 支付智能路由：按渠道费率、成功率、失败率排序，支持指定渠道和自动选路。 */
final class PaymentRoutingService
{
    private const FEES = ['alipay' => 0.0060, 'wechat' => 0.0060, 'unionpay' => 0.0055];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string,mixed> */
    public function choose(float $amount = 0.0, string $preferred = ''): array
    {
        $stats = $this->stats();
        $candidates = [];
        foreach (self::FEES as $provider => $fee) {
            $row = $stats[$provider] ?? ['paid' => 0, 'failed' => 0, 'total' => 0];
            $total = max(1, (int) $row['total']);
            $successRate = (int) $row['paid'] / $total;
            $failureRate = (int) $row['failed'] / $total;
            $score = $fee * 1000 + $failureRate * 100 - $successRate * 10;
            $candidates[] = ['provider' => $provider, 'fee' => $fee, 'success_rate' => round($successRate * 100, 2), 'failure_rate' => round($failureRate * 100, 2), 'score' => round($score, 4)];
        }
        usort($candidates, static fn (array $a, array $b): int => $a['score'] <=> $b['score']);
        $preferred = strtolower(trim($preferred));
        $selected = $candidates[0];
        if ($preferred !== '' && isset(self::FEES[$preferred])) { $selected = array_values(array_filter($candidates, static fn (array $row): bool => $row['provider'] === $preferred))[0] ?? $selected; }
        return ['provider' => $selected['provider'], 'candidates' => $candidates, 'amount' => $amount, 'selected' => $selected, 'auto' => $preferred === ''];
    }

    /** @return array<string,array{paid:int,failed:int,total:int}> */
    private function stats(): array
    {
        $out = [];
        try {
            $stmt = $this->pdo->query("SELECT provider,COUNT(*) total,SUM(CASE WHEN status='paid' THEN 1 ELSE 0 END) paid,SUM(CASE WHEN status='failed' THEN 1 ELSE 0 END) failed FROM sc_payment_gateway_order GROUP BY provider");
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) { $out[(string) $row['provider']] = ['paid' => (int) $row['paid'], 'failed' => (int) $row['failed'], 'total' => (int) $row['total']]; }
        } catch (Throwable) {}
        return $out;
    }
}
