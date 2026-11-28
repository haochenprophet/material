<?php
declare(strict_types=1);

/** Cross-domain data consistency checks (read-only). */
final class DataConsistencyChecker
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array{ok:bool,critical:int,warning:int,checks:array<int,array{name:string,severity:string,count:int,detail:string}>} */
    public function run(): array
    {
        $checks = [];
        $this->add($checks, '库存超预留/负数', 'critical',
            'SELECT COUNT(*) FROM sc_inventory_lot WHERE reserved > quantity OR quantity < 0 OR reserved < 0');
        $this->add($checks, '库存流水孤儿', 'critical',
            'SELECT COUNT(*) FROM sc_inventory_txn t LEFT JOIN sc_inventory_lot l ON l.id=t.lot_id WHERE l.id IS NULL');
        $this->add($checks, '订单金额不守恒', 'critical',
            'SELECT COUNT(*) FROM sales_order WHERE ABS(total - (subtotal + tax + shipping - discount)) > 0.01');
        $this->add($checks, '订单超付/超退', 'critical',
            'SELECT COUNT(*) FROM sales_order WHERE paid_amount > total + 0.01 OR refund_amount > paid_amount + 0.01');
        $this->add($checks, '订单已付与支付流水不一致', 'warning',
            "SELECT COUNT(*) FROM sales_order o WHERE EXISTS (SELECT 1 FROM payment p WHERE p.order_id=o.id AND p.status='succeeded') AND ABS(o.paid_amount - (SELECT COALESCE(SUM(p.amount),0) FROM payment p WHERE p.order_id=o.id AND p.status='succeeded')) > 0.01");
        $this->add($checks, '结算净额不守恒', 'critical',
            'SELECT COUNT(*) FROM settlement WHERE ABS(net_amount - (gross_amount - commission - service_fee - refund_amount)) > 0.01');
        $stuckBefore = date('Y-m-d H:i:s', time() - 600);
        $this->add($checks, 'Outbox 失败事件', 'warning',
            "SELECT COUNT(*) FROM integration_outbox WHERE status='failed'");
        $this->add($checks, 'Outbox 长时间 processing', 'warning',
            "SELECT COUNT(*) FROM integration_outbox WHERE status='processing' AND created_at < ?", [$stuckBefore]);
        $this->add($checks, 'Inbox 长时间 processing', 'warning',
            "SELECT COUNT(*) FROM integration_inbox WHERE status='processing' AND created_at < ?", [$stuckBefore]);
        $critical = 0; $warning = 0;
        foreach ($checks as $c) {
            if ($c['severity'] === 'critical') {
                // 关键检查无法执行（缺表/权限）不能当成“通过”；按 1 个未验证项计入 critical。
                $critical += str_starts_with((string) $c['detail'], 'skipped:') ? 1 : (int) $c['count'];
            } else {
                $warning += (int) $c['count'];
            }
        }
        return ['ok' => $critical === 0, 'critical' => $critical, 'warning' => $warning, 'checks' => $checks];
    }

    /** @param array<int,array{name:string,severity:string,count:int,detail:string}> $checks */
    private function add(array &$checks, string $name, string $severity, string $sql, array $args = []): void
    {
        try {
            if ($args === []) {
                $count = (int) $this->pdo->query($sql)->fetchColumn();
            } else {
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute($args);
                $count = (int) $stmt->fetchColumn();
            }
            $checks[] = ['name' => $name, 'severity' => $severity, 'count' => $count, 'detail' => $count === 0 ? 'ok' : 'found ' . $count];
        } catch (Throwable $e) {
            $checks[] = ['name' => $name, 'severity' => $severity, 'count' => 0, 'detail' => 'skipped: ' . $e->getMessage()];
        }
    }
}
