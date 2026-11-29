<?php
declare(strict_types=1);

/** 坏账准备自动计提/冲回：按账龄生成总账凭证，支持幂等和反冲。 */
final class DemandBadDebtService
{
    /** @var array<string,int> */
    private array $accountIds = [];

    public function __construct(private readonly PDO $pdo)
    {
    }

    private function canManage(array $viewer): bool
    {
        return in_array((string) ($viewer['role'] ?? ''), ['admin', 'finance'], true);
    }

    /** @return array<string,mixed> */
    public function post(string $period, int $buyerId, array $viewer): array
    {
        if (!$this->canManage($viewer)) { throw new RuntimeException('只有财务/管理员可以计提坏账'); }
        if (preg_match('/^\d{4}-\d{2}$/', $period) !== 1) { throw new InvalidArgumentException('期间格式必须为 YYYY-MM'); }
        $existing = $this->findByPeriodBuyer($period, $buyerId);
        if ($existing !== null) { return $existing + ['duplicate' => true]; }
        $provision = (new DemandCreditControlService($this->pdo))->badDebtProvision($buyerId)['provision'];
        if ($provision <= 0) { throw new RuntimeException('该买家当前无需计提坏账准备'); }
        $entry = (new PdoLedgerRepository($this->pdo))->post('demand-bad-debt:' . $period . ':' . $buyerId, 'demand_bad_debt', $period . ':' . $buyerId, [
            ['account_id' => $this->ensureAccount('6702', '信用减值损失', 'expense'), 'debit' => $provision, 'credit' => 0],
            ['account_id' => $this->ensureAccount('1231', '坏账准备', 'asset'), 'debit' => 0, 'credit' => $provision],
        ]);
        $now = date('Y-m-d H:i:s');
        $this->pdo->prepare('INSERT INTO sc_demand_bad_debt_provision (period,buyer_id,amount,status,entry_no,created_at,updated_at) VALUES (?,?,?,\'posted\',?,?,?)')
            ->execute([$period, $buyerId, $provision, (string) ($entry['entry_no'] ?? ''), $now, $now]);
        return $this->findByPeriodBuyer($period, $buyerId) ?? [];
    }

    /** @return array<string,mixed> */
    public function reverse(int $provisionId, array $viewer): array
    {
        if (!$this->canManage($viewer)) { throw new RuntimeException('只有财务/管理员可以冲回坏账'); }
        $stmt = $this->pdo->prepare('SELECT * FROM sc_demand_bad_debt_provision WHERE id=? LIMIT 1');
        $stmt->execute([$provisionId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) { throw new RuntimeException('坏账计提记录不存在'); }
        if ((string) $row['status'] !== 'posted') { throw new RuntimeException('该计提已冲回'); }
        $reversal = (new PdoLedgerRepository($this->pdo))->reverse((string) $row['entry_no'], 'demand bad debt reversal');
        $this->pdo->prepare("UPDATE sc_demand_bad_debt_provision SET status='reversed',reversal_entry_no=?,updated_at=? WHERE id=?")
            ->execute([(string) ($reversal['entry_no'] ?? ''), date('Y-m-d H:i:s'), $provisionId]);
        return $this->find($provisionId) ?? [];
    }

    /** @return array<int,array<string,mixed>> */
    public function list(int $limit = 100): array
    {
        $limit = max(1, min(500, $limit));
        try {
            $stmt = $this->pdo->query('SELECT * FROM sc_demand_bad_debt_provision ORDER BY id DESC LIMIT ' . $limit);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) { return []; }
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_demand_bad_debt_provision WHERE id=? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<string,mixed>|null */
    private function findByPeriodBuyer(string $period, int $buyerId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_demand_bad_debt_provision WHERE period=? AND buyer_id=? LIMIT 1');
        $stmt->execute([$period, $buyerId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    private function ensureAccount(string $code, string $name, string $type): int
    {
        if (isset($this->accountIds[$code])) { return $this->accountIds[$code]; }
        try {
            $stmt = $this->pdo->prepare('SELECT id FROM ledger_account WHERE code=? LIMIT 1');
            $stmt->execute([$code]);
            $id = $stmt->fetchColumn();
            if ($id !== false && (int) $id > 0) { return $this->accountIds[$code] = (int) $id; }
            $this->pdo->prepare('INSERT INTO ledger_account (code,name,type,created_at,updated_at) VALUES (?,?,?,?,?)')
                ->execute([$code, $name, $type, date('Y-m-d H:i:s'), date('Y-m-d H:i:s')]);
            return $this->accountIds[$code] = (int) $this->pdo->lastInsertId();
        } catch (Throwable) {
            return 1;
        }
    }
}
