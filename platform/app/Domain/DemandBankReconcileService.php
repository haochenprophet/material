<?php
declare(strict_types=1);

/** 银行流水自动对账：金额/方向匹配支付单，无法唯一匹配进入差异池。 */
final class DemandBankReconcileService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @param array<int,array<string,mixed>> $rows @return array<string,mixed> */
    public function import(array $rows): array
    {
        $imported = 0; $errors = [];
        foreach ($rows as $index => $row) {
            $bankRef = trim((string) ($row['bank_ref'] ?? ''));
            $amount = (float) ($row['amount'] ?? 0);
            if ($bankRef === '') { $errors[] = '第 ' . ($index + 1) . ' 行缺少流水号'; continue; }
            if ($amount <= 0) { $errors[] = $bankRef . ' 金额非法'; continue; }
            $direction = (string) ($row['direction'] ?? 'in') === 'out' ? 'out' : 'in';
            try {
                $this->pdo->prepare('INSERT INTO sc_demand_bank_statement (bank_ref,bank_name,direction,amount,currency,occurred_at,status,note,created_at,updated_at) VALUES (?,?,?,?,?,?,\'unmatched\',?,?,?)')
                    ->execute([$bankRef, mb_substr((string) ($row['bank_name'] ?? ''), 0, 80), $direction, $amount, strtoupper(substr((string) ($row['currency'] ?? 'CNY'), 0, 3)), (string) ($row['occurred_at'] ?? date('Y-m-d')), mb_substr((string) ($row['note'] ?? ''), 0, 500), date('Y-m-d H:i:s'), date('Y-m-d H:i:s')]);
                $imported++;
            } catch (PDOException $e) {
                if ((string) $e->getCode() !== '23000') { $errors[] = $bankRef . '：' . $e->getMessage(); }
            }
        }
        return ['imported' => $imported, 'errors' => $errors];
    }

    /** @return array<string,mixed> */
    public function reconcile(bool $execute = true): array
    {
        $matched = 0; $exceptions = 0; $details = [];
        $stmt = $this->pdo->query("SELECT * FROM sc_demand_bank_statement WHERE status='unmatched' ORDER BY id ASC LIMIT 200");
        $statements = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($statements as $statement) {
            if ((string) $statement['direction'] !== 'in') {
                $candidates = [];
                try {
                    $stmt = $this->pdo->prepare("SELECT settlement_no,bill_no,net_amount FROM sc_demand_settlement WHERE status='paid' AND ABS(net_amount-?)<0.01 LIMIT 5");
                    $stmt->execute([(float) $statement['amount']]);
                    $candidates = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
                } catch (Throwable) {}
                if (count($candidates) === 1) {
                    if ($execute) {
                        $this->pdo->prepare("UPDATE sc_demand_bank_statement SET status='matched',matched_bill_no=?,note=?,updated_at=? WHERE id=?")
                            ->execute([(string) ($candidates[0]['bill_no'] ?? ''), 'auto:settlement', date('Y-m-d H:i:s'), (int) $statement['id']]);
                    }
                    $matched++;
                    $details[] = ['bank_ref' => $statement['bank_ref'], 'status' => 'matched', 'strategy' => 'settlement', 'bill_no' => $candidates[0]['bill_no'] ?? ''];
                } else {
                    if ($execute) {
                        $this->pdo->prepare("UPDATE sc_demand_bank_statement SET status='exception',note=?,updated_at=? WHERE id=?")->execute([count($candidates) === 0 ? '未找到匹配结算单' : '匹配到多张结算单，需人工处理', date('Y-m-d H:i:s'), (int) $statement['id']]);
                        $this->createException((int) $statement['id'], (string) $statement['bank_ref'], '未找到匹配结算单', $execute);
                    }
                    $exceptions++;
                    $details[] = ['bank_ref' => $statement['bank_ref'], 'status' => 'exception', 'reason' => 'settlement'];
                }
                continue;
            }
            $strategy = 'exact';
            $stmt = $this->pdo->query("SELECT payment_no,order_no,amount,refunded_amount,created_at FROM sc_trade_payment WHERE status='captured' ORDER BY id ASC LIMIT 500");
            $captured = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $candidates = [];
            foreach ($captured as $candidate) {
                if (abs((float) $candidate['amount'] - (float) ($candidate['refunded_amount'] ?? 0) - (float) $statement['amount']) < 0.01) { $candidates[] = $candidate; }
            }
            if (count($candidates) !== 1) {
                $tolerance = max(0.01, (float) $statement['amount'] * 0.01);
                $fuzzy = [];
                foreach ($captured as $candidate) {
                    $net = (float) $candidate['amount'] - (float) ($candidate['refunded_amount'] ?? 0);
                    if (abs($net - (float) $statement['amount']) > $tolerance) { continue; }
                    $paymentDate = substr((string) ($candidate['created_at'] ?? ''), 0, 10);
                    $statementDate = (string) ($statement['occurred_at'] ?? '');
                    if ($paymentDate !== '' && $statementDate !== '' && abs((strtotime($paymentDate) - strtotime($statementDate)) / 86400) > 3) { continue; }
                    $fuzzy[] = $candidate;
                }
                if (count($fuzzy) === 1) { $candidates = $fuzzy; $strategy = 'fuzzy'; }
            }
            if (count($candidates) === 1) {
                try {
                    $dup = $this->pdo->prepare("SELECT COUNT(*) FROM sc_demand_bank_statement WHERE status='matched' AND matched_payment_no=?");
                    $dup->execute([(string) $candidates[0]['payment_no']]);
                    if ((int) $dup->fetchColumn() > 0) { $candidates = []; }
                } catch (Throwable) {}
            }
            if (count($candidates) !== 1) {
                if ($execute) {
                    $this->pdo->prepare("UPDATE sc_demand_bank_statement SET status='exception',note=?,updated_at=? WHERE id=?")
                        ->execute([count($candidates) === 0 ? '未找到匹配支付单' : '匹配到多张支付单，需人工处理', date('Y-m-d H:i:s'), (int) $statement['id']]);
                    $this->createException((int) $statement['id'], (string) $statement['bank_ref'], count($candidates) === 0 ? '未找到匹配支付单' : '匹配到多张支付单，需人工处理', $execute);
                }
                $exceptions++;
                $details[] = ['bank_ref' => $statement['bank_ref'], 'status' => 'exception', 'reason' => count($candidates) === 0 ? 'no_match' : 'ambiguous'];
                continue;
            }
            $payment = $candidates[0];
            $bill = null;
            try {
                $stmt = $this->pdo->prepare('SELECT bill_no,rfq_no FROM sc_demand_billing WHERE order_no=? LIMIT 1');
                $stmt->execute([(string) $payment['order_no']]);
                $bill = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
            } catch (Throwable) {}
            if ($execute) {
                $this->pdo->prepare("UPDATE sc_demand_bank_statement SET status='matched',matched_payment_no=?,matched_bill_no=?,note=?,updated_at=? WHERE id=?")
                    ->execute([(string) $payment['payment_no'], (string) ($bill['bill_no'] ?? ''), 'auto:' . $strategy, date('Y-m-d H:i:s'), (int) $statement['id']]);
            }
            $matched++;
            $details[] = ['bank_ref' => $statement['bank_ref'], 'status' => 'matched', 'strategy' => $strategy, 'payment_no' => $payment['payment_no'], 'bill_no' => $bill['bill_no'] ?? ''];
        }
        return ['matched' => $matched, 'exceptions' => $exceptions, 'details' => $details, 'execute' => $execute];
    }

    private function createException(int $statementId, string $bankRef, string $note, bool $execute): void
    {
        if (!$execute) { return; }
        try {
            $stmt = $this->pdo->prepare('SELECT id FROM sc_demand_bank_exception WHERE statement_id=? LIMIT 1');
            $stmt->execute([$statementId]);
            if ($stmt->fetchColumn() !== false) { return; }
            $this->pdo->prepare("INSERT INTO sc_demand_bank_exception (statement_id,bank_ref,status,note,created_at,updated_at) VALUES (?,?,'open',?,?,?)")
                ->execute([$statementId, $bankRef, $note, date('Y-m-d H:i:s'), date('Y-m-d H:i:s')]);
        } catch (Throwable) {}
    }

    /** @return array<int,array<string,mixed>> */
    public function exceptions(int $limit = 100): array
    {
        $limit = max(1, min(500, $limit));
        $out = [];
        try {
            $stmt = $this->pdo->query("SELECT * FROM sc_demand_bank_exception WHERE status<>'resolved' ORDER BY id DESC LIMIT " . $limit);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            foreach ($rows as $row) {
                $created = strtotime((string) ($row['created_at'] ?? 'now')) ?: time();
                $age = max(0, (int) floor((time() - $created) / 3600));
                $row['age_hours'] = $age;
                $row['sla'] = $age >= 24 ? 'overdue' : ($age >= 8 ? 'near' : 'normal');
                $out[] = $row;
            }
        } catch (Throwable) {}
        return $out;
    }

    /** @return array<string,mixed> */
    public function sidebarSummary(): array
    {
        $rows = $this->exceptions(500);
        $counts = ['open' => 0, 'assigned' => 0, 'stale' => 0];
        foreach ($rows as $row) {
            $status = (string) ($row['status'] ?? 'open');
            if ($status === 'assigned') { $counts['assigned']++; } else { $counts['open']++; }
            if (($row['sla'] ?? '') === 'overdue') { $counts['stale']++; }
        }
        return $counts + ['total' => count($rows)];
    }

    /** 将超 24 小时未处理差异升级给运营。 @return array<string,mixed> */
    public function escalateStale(bool $execute = true): array
    {
        $stale = array_values(array_filter($this->exceptions(500), static fn (array $row): bool => ($row['sla'] ?? '') === 'overdue'));
        $notified = 0;
        if ($execute) {
            foreach ($stale as $row) {
                try {
                    (new PdoDemandNotificationRepository($this->pdo))->push(0, 'admin', (string) ($row['bank_ref'] ?? ''), 'bank_exception_sla', '银行差异已超 24 小时', '差异 ' . (string) ($row['bank_ref'] ?? '') . ' 超时未处理：' . (string) ($row['note'] ?? ''), '/demands/finance', 'demand:bank_exception:sla:' . (int) ($row['id'] ?? 0) . ':' . date('Ymd'));
                    $notified++;
                } catch (Throwable) {}
            }
        }
        return ['stale' => count($stale), 'notified' => $notified, 'execute' => $execute, 'items' => $stale];
    }

    public function assignException(int $id, int $userId): void
    {
        $this->pdo->prepare("UPDATE sc_demand_bank_exception SET status='assigned',assigned_to=?,updated_at=? WHERE id=? AND status='open'")
            ->execute([$userId, date('Y-m-d H:i:s'), $id]);
    }

    /** 把全部待分派差异转给当前处理人。 */
    public function assignAllOpen(int $userId): int
    {
        try {
            $stmt = $this->pdo->prepare("UPDATE sc_demand_bank_exception SET status='assigned',assigned_to=?,updated_at=? WHERE status='open'");
            $stmt->execute([$userId, date('Y-m-d H:i:s')]);
            return $stmt->rowCount();
        } catch (Throwable) {
            return 0;
        }
    }

    public function resolveException(int $id, string $resolution, array $viewer): void
    {
        if (!in_array((string) ($viewer['role'] ?? ''), ['admin', 'finance'], true)) { throw new RuntimeException('只有财务/管理员可以处理差异'); }
        $this->pdo->prepare("UPDATE sc_demand_bank_exception SET status='resolved',resolution=?,updated_at=? WHERE id=?")
            ->execute([mb_substr($resolution, 0, 500), date('Y-m-d H:i:s'), $id]);
    }

    /** @return array<int,array<string,mixed>> */
    public function list(int $limit = 100): array
    {
        $limit = max(1, min(500, $limit));
        try {
            $stmt = $this->pdo->query('SELECT * FROM sc_demand_bank_statement ORDER BY id DESC LIMIT ' . $limit);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) { return []; }
    }
}
