<?php
declare(strict_types=1);

/** 需求信用控制：额度检查、逾期冻结、坏账准备，减少人工审批。 */
final class DemandCreditControlService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string,mixed> */
    public function overview(int $buyerId): array
    {
        $account = null;
        try {
            $stmt = $this->pdo->prepare('SELECT * FROM sc_trade_credit_account WHERE buyer_id=? ORDER BY id DESC LIMIT 1');
            $stmt->execute([$buyerId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $account = is_array($row) ? $row : null;
        } catch (Throwable) {}
        $outstanding = 0.0; $overdue = 0.0;
        try {
            $stmt = $this->pdo->prepare('SELECT amount,received_amount,due_date FROM sc_demand_receivable WHERE buyer_id=?');
            $stmt->execute([$buyerId]);
            $today = date('Y-m-d');
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $left = max(0, (float) $row['amount'] - (float) $row['received_amount']);
                $outstanding += $left;
                if (($row['due_date'] ?? '') !== '' && (string) $row['due_date'] < $today) { $overdue += $left; }
            }
        } catch (Throwable) {}
        $limit = (float) ($account['credit_limit'] ?? 0);
        $status = (string) ($account['status'] ?? 'active');
        $blocked = in_array($status, ['overdue', 'frozen', 'closed'], true) || $overdue > 0.01;
        return [
            'buyer_id' => $buyerId, 'account' => $account, 'credit_limit' => $limit,
            'used_amount' => (float) ($account['used_amount'] ?? 0), 'outstanding' => round($outstanding, 2),
            'overdue' => round($overdue, 2), 'status' => $status, 'blocked' => $blocked,
            'available' => $limit > 0 ? round(max(0, $limit - $outstanding), 2) : null,
        ];
    }

    /** @return array{allowed:bool,reason:string,overview:array<string,mixed>} */
    public function check(int $buyerId, float $amount): array
    {
        $overview = $this->overview($buyerId);
        if ($overview['blocked']) {
            return ['allowed' => false, 'reason' => $overview['overdue'] > 0 ? '存在逾期应收，信用已冻结' : '信用账户状态为 ' . $overview['status'], 'overview' => $overview];
        }
        if ($overview['credit_limit'] > 0 && $overview['outstanding'] + max(0, $amount) > $overview['credit_limit'] + 0.01) {
            return ['allowed' => false, 'reason' => '信用额度不足：可用 ' . $overview['available'] . '，本次 ' . $amount, 'overview' => $overview];
        }
        return ['allowed' => true, 'reason' => 'ok', 'overview' => $overview];
    }

    public function assertCanTransact(int $buyerId, float $amount): void
    {
        $check = $this->check($buyerId, $amount);
        if (!$check['allowed']) { throw new RuntimeException($check['reason']); }
    }

    /** 自动冻结逾期买家；execute=false 仅预览。 @return array<string,mixed> */
    public function scanFreeze(bool $execute = false): array
    {
        $candidates = [];
        try {
            $stmt = $this->pdo->query("SELECT buyer_id,SUM(amount-received_amount) AS overdue FROM sc_demand_receivable WHERE due_date<CURDATE() AND amount>received_amount GROUP BY buyer_id");
            $candidates = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            try {
                $stmt = $this->pdo->query("SELECT buyer_id,SUM(amount-received_amount) AS overdue FROM sc_demand_receivable WHERE due_date<date('now') AND amount>received_amount GROUP BY buyer_id");
                $candidates = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            } catch (Throwable) {}
        }
        $frozen = 0;
        if ($execute) {
            foreach ($candidates as $candidate) {
                $buyerId = (int) $candidate['buyer_id'];
                if ($buyerId < 1) { continue; }
                try {
                    $this->pdo->prepare("UPDATE sc_trade_credit_account SET status='frozen',frozen_at=?,updated_at=?,version=version+1 WHERE buyer_id=? AND status IN ('active','overdue')")
                        ->execute([date('Y-m-d H:i:s'), date('Y-m-d H:i:s'), $buyerId]);
                    $this->pdo->prepare('INSERT INTO sc_demand_credit_event (buyer_id,event_type,amount,message,created_at) VALUES (?,?,?,?,?)')
                        ->execute([$buyerId, 'auto_freeze', (float) $candidate['overdue'], '逾期应收自动冻结', date('Y-m-d H:i:s')]);
                    $frozen++;
                } catch (Throwable) { /* 单个买家失败不阻断 */ }
            }
        }
        return ['candidates' => $candidates, 'frozen' => $frozen, 'execute' => $execute];
    }

    /** @return array<string,mixed> */
    public function badDebtProvision(int $buyerId): array
    {
        $aging = (new DemandArApService($this->pdo))->aging($buyerId);
        $rates = ['current' => 0.01, 'd1_30' => 0.05, 'd31_60' => 0.10, 'd61_90' => 0.30, 'd90_plus' => 0.50];
        $provision = 0.0; $rows = [];
        foreach ($rates as $bucket => $rate) {
            $amount = (float) ($aging[$bucket] ?? 0);
            $value = round($amount * $rate, 2);
            $provision += $value;
            $rows[$bucket] = ['amount' => $amount, 'rate' => $rate, 'provision' => $value];
        }
        return ['buckets' => $rows, 'provision' => round($provision, 2)];
    }
}
