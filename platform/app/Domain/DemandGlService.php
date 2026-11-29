<?php
declare(strict_types=1);

/** 需求相关总账：试算平衡、期间结账、AR/AP 与总账核对。 */
final class DemandGlService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string,mixed> */
    public function trialBalance(?string $period = null): array
    {
        $where = "v.status='posted'"; $args = [];
        if ($period !== null && preg_match('/^\d{4}-\d{2}$/', $period) === 1) {
            $where .= ' AND SUBSTR(v.posted_at,1,7)=?';
            $args[] = $period;
        }
        $stmt = $this->pdo->prepare('SELECT a.code,a.name,a.type,COALESCE(SUM(e.debit),0) AS debit,COALESCE(SUM(e.credit),0) AS credit FROM ledger_entry e JOIN ledger_account a ON a.id=e.account_id JOIN ledger_voucher v ON v.entry_no=e.entry_no WHERE ' . $where . ' GROUP BY a.code,a.name,a.type ORDER BY a.code');
        $stmt->execute($args);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $debit = 0.0; $credit = 0.0;
        foreach ($rows as &$row) {
            $row['debit'] = round((float) $row['debit'], 2);
            $row['credit'] = round((float) $row['credit'], 2);
            $row['balance'] = round($row['debit'] - $row['credit'], 2);
            $debit += $row['debit']; $credit += $row['credit'];
        }
        unset($row);
        return ['period' => $period, 'items' => $rows, 'debit' => round($debit, 2), 'credit' => round($credit, 2), 'balanced' => abs($debit - $credit) < 0.01];
    }

    /** @return array<string,mixed> */
    public function periodStatus(string $period): array
    {
        if (preg_match('/^\d{4}-\d{2}$/', $period) !== 1) { throw new InvalidArgumentException('期间格式必须为 YYYY-MM'); }
        $stmt = $this->pdo->prepare('SELECT * FROM sc_ledger_period WHERE period=? LIMIT 1');
        $stmt->execute([$period]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : ['period' => $period, 'status' => 'open', 'closed_at' => null];
    }

    /** @return array<string,mixed> */
    public function closePeriod(string $period, array $viewer): array
    {
        if (!in_array((string) ($viewer['role'] ?? ''), ['admin', 'finance'], true)) { throw new RuntimeException('只有财务/管理员可以结账'); }
        if (preg_match('/^\d{4}-\d{2}$/', $period) !== 1) { throw new InvalidArgumentException('期间格式必须为 YYYY-MM'); }
        $current = $this->periodStatus($period);
        if ((string) ($current['status'] ?? '') === 'closed') { return ['closed' => false, 'duplicate' => true, 'period' => $current]; }
        $trial = $this->trialBalance($period);
        if (!$trial['balanced']) { throw new RuntimeException('试算不平衡，不能结账：借 ' . $trial['debit'] . ' / 贷 ' . $trial['credit']); }
        $now = date('Y-m-d H:i:s');
        $exists = $this->pdo->prepare('SELECT period FROM sc_ledger_period WHERE period=?');
        $exists->execute([$period]);
        if ($exists->fetchColumn() !== false) {
            $this->pdo->prepare("UPDATE sc_ledger_period SET status='closed',closed_at=?,closed_by=?,updated_at=? WHERE period=?")
                ->execute([$now, (int) ($viewer['id'] ?? 0), $now, $period]);
        } else {
            $this->pdo->prepare("INSERT INTO sc_ledger_period (period,status,closed_at,closed_by,created_at,updated_at) VALUES (?,'closed',?,?,?,?)")
                ->execute([$period, $now, (int) ($viewer['id'] ?? 0), $now, $now]);
        }
        return ['closed' => true, 'period' => $this->periodStatus($period), 'trial' => $trial];
    }

    /** @return array<string,mixed> */
    public function requestReopen(string $period, string $reason, array $viewer): array
    {
        if (!in_array((string) ($viewer['role'] ?? ''), ['admin', 'finance'], true)) { throw new RuntimeException('只有财务/管理员可以申请反结账'); }
        if (preg_match('/^\d{4}-\d{2}$/', $period) !== 1) { throw new InvalidArgumentException('期间格式必须为 YYYY-MM'); }
        if ((string) ($this->periodStatus($period)['status'] ?? '') !== 'closed') { throw new RuntimeException('该期间未结账，无需反结账'); }
        $now = date('Y-m-d H:i:s');
        $this->pdo->prepare("INSERT INTO sc_ledger_reopen_request (period,reason,requested_by,status,created_at) VALUES (?,?,?,'pending',?)")
            ->execute([$period, mb_substr($reason, 0, 500), (int) ($viewer['id'] ?? 0), $now]);
        return ['id' => (int) $this->pdo->lastInsertId(), 'period' => $period, 'status' => 'pending'];
    }

    /** @return array<string,mixed> */
    public function decideReopen(int $requestId, bool $approve, array $viewer): array
    {
        if ((string) ($viewer['role'] ?? '') !== 'admin') { throw new RuntimeException('只有平台管理员可以审批反结账'); }
        $stmt = $this->pdo->prepare('SELECT * FROM sc_ledger_reopen_request WHERE id=? LIMIT 1');
        $stmt->execute([$requestId]);
        $request = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($request)) { throw new RuntimeException('反结账申请不存在'); }
        if ((string) $request['status'] !== 'pending') { throw new RuntimeException('该申请已处理'); }
        $now = date('Y-m-d H:i:s');
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('UPDATE sc_ledger_reopen_request SET status=?,approved_by=?,approved_at=? WHERE id=?')->execute([$approve ? 'approved' : 'rejected', (int) ($viewer['id'] ?? 0), $now, $requestId]);
            if ($approve) { $this->pdo->prepare("UPDATE sc_ledger_period SET status='open',closed_at=NULL,closed_by=0,updated_at=? WHERE period=?")->execute([$now, (string) $request['period']]); }
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
        return ['request_id' => $requestId, 'period' => (string) $request['period'], 'status' => $approve ? 'approved' : 'rejected'];
    }

    /** @return array<int,array<string,mixed>> */
    public function reopenRequests(int $limit = 30): array
    {
        $limit = max(1, min(100, $limit));
        try {
            $stmt = $this->pdo->query('SELECT * FROM sc_ledger_reopen_request ORDER BY id DESC LIMIT ' . $limit);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) { return []; }
    }

    /** @return array<string,mixed> */
    public function reconcileArAp(int $buyerId): array
    {
        $arSub = 0.0; $apSub = 0.0;
        if ($buyerId > 0) {
            $stmt = $this->pdo->prepare('SELECT COALESCE(SUM(received_amount),0) FROM sc_demand_receivable WHERE buyer_id=?');
            $stmt->execute([$buyerId]);
            $arSub = round((float) $stmt->fetchColumn(), 2);
            $stmt = $this->pdo->prepare('SELECT COALESCE(SUM(paid_amount),0) FROM sc_demand_payable WHERE bill_no IN (SELECT bill_no FROM sc_demand_receivable WHERE buyer_id=?)');
            $stmt->execute([$buyerId]);
            $apSub = round((float) $stmt->fetchColumn(), 2);
        }
        $arLedger = 0.0; $apLedger = 0.0;
        try {
            $stmt = $this->pdo->prepare("SELECT COALESCE(SUM(e.credit-e.debit),0) FROM ledger_entry e JOIN ledger_account a ON a.id=e.account_id JOIN ledger_voucher v ON v.entry_no=e.entry_no WHERE a.code='1122' AND v.biz_type IN ('demand_ar_receipt','demand_ar_adjust') AND v.biz_id IN (SELECT bill_no FROM sc_demand_receivable WHERE buyer_id=?)");
            $stmt->execute([$buyerId]);
            $arLedger = round((float) $stmt->fetchColumn(), 2);
            $stmt = $this->pdo->prepare("SELECT COALESCE(SUM(e.debit-e.credit),0) FROM ledger_entry e JOIN ledger_account a ON a.id=e.account_id JOIN ledger_voucher v ON v.entry_no=e.entry_no WHERE a.code='2202' AND v.biz_type='demand_ap_payment' AND v.biz_id IN (SELECT bill_no FROM sc_demand_receivable WHERE buyer_id=?)");
            $stmt->execute([$buyerId]);
            $apLedger = round((float) $stmt->fetchColumn(), 2);
        } catch (Throwable) {}
        return [
            'receivable_subledger' => $arSub, 'receivable_ledger' => $arLedger, 'receivable_diff' => round($arLedger - $arSub, 2),
            'payable_subledger' => $apSub, 'payable_ledger' => $apLedger, 'payable_diff' => round($apLedger - $apSub, 2),
            'clean' => abs($arLedger - $arSub) < 0.01 && abs($apLedger - $apSub) < 0.01,
        ];
    }
}
