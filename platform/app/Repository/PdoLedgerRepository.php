<?php
declare(strict_types=1);

/** Ledger posting: balanced vouchers and reversal entries on ledger_entry. */
final class PdoLedgerRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @param array<int,array{account_id:int,debit:float,credit:float}> $lines */
    public function post(string $eventKey, string $bizType, string $bizId, array $lines, string $currency = 'CNY'): array
    {
        $this->assertPeriodOpen();
        if ($eventKey === '' || $bizType === '' || $bizId === '' || $lines === []) { throw new InvalidArgumentException('记账参数非法'); }
        $stmt = $this->pdo->prepare('SELECT entry_no FROM ledger_voucher WHERE event_key=?');
        $stmt->execute([$eventKey]);
        $existing = $stmt->fetchColumn();
        if ($existing !== false) { return ['entry_no' => (string) $existing, 'duplicate' => true]; }
        $debit = 0.0; $credit = 0.0;
        foreach ($lines as $l) {
            $d = (float) ($l['debit'] ?? 0); $c = (float) ($l['credit'] ?? 0);
            if ((int) ($l['account_id'] ?? 0) < 1 || $d < 0 || $c < 0 || ($d > 0 && $c > 0)) { throw new InvalidArgumentException('记账行非法'); }
            $debit += $d; $credit += $c;
        }
        if (abs($debit - $credit) > 0.0001) { throw new RuntimeException('借贷不平衡'); }
        $entryNo = 'LV-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(5)), 0, 10));
        $ownTransaction = !$this->pdo->inTransaction();
        if ($ownTransaction) { $this->pdo->beginTransaction(); }
        try {
            $this->pdo->prepare("INSERT INTO ledger_voucher (entry_no,event_key,biz_type,biz_id,currency,status) VALUES (?,?,?,?,?,'posted')")->execute([$entryNo, $eventKey, $bizType, $bizId, strtoupper(substr($currency, 0, 3))]);
            $ins = $this->pdo->prepare('INSERT INTO ledger_entry (entry_no,line_no,account_id,debit,credit,currency,biz_type,biz_id) VALUES (?,?,?,?,?,?,?,?)');
            foreach (array_values($lines) as $i => $l) { $ins->execute([$entryNo, $i + 1, (int) $l['account_id'], (float) ($l['debit'] ?? 0), (float) ($l['credit'] ?? 0), strtoupper(substr($currency, 0, 3)), $bizType, $bizId]); }
            if ($ownTransaction) { $this->pdo->commit(); }
            return ['entry_no' => $entryNo, 'debit' => round($debit, 4), 'credit' => round($credit, 4), 'duplicate' => false];
        } catch (Throwable $e) {
            if ($ownTransaction && $this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
    }

    private function assertPeriodOpen(): void
    {
        $period = date('Y-m');
        try {
            $stmt = $this->pdo->prepare('SELECT status FROM sc_ledger_period WHERE period=? LIMIT 1');
            $stmt->execute([$period]);
            $status = $stmt->fetchColumn();
            if ($status !== false && (string) $status === 'closed') {
                throw new RuntimeException('会计期间 ' . $period . ' 已结账，禁止记账');
            }
        } catch (RuntimeException $e) {
            throw $e;
        } catch (Throwable) {
            // 期间表未就绪时保持兼容。
        }
    }

    public function reverse(string $entryNo, string $reason = ''): array
    {        $v = $this->pdo->prepare("SELECT * FROM ledger_voucher WHERE entry_no=? AND status='posted'");
        $v->execute([$entryNo]);
        $voucher = $v->fetch(PDO::FETCH_ASSOC);
        if (!is_array($voucher)) { throw new RuntimeException('凭证不存在或已冲正'); }
        $lines = $this->pdo->prepare('SELECT account_id,debit,credit FROM ledger_entry WHERE entry_no=? ORDER BY line_no');
        $lines->execute([$entryNo]);
        $rows = $lines->fetchAll(PDO::FETCH_ASSOC) ?: [];
        if ($rows === []) { throw new RuntimeException('凭证无分录'); }
        $swap = [];
        foreach ($rows as $r) { $swap[] = ['account_id' => (int) $r['account_id'], 'debit' => (float) $r['credit'], 'credit' => (float) $r['debit']]; }
        $result = $this->post('reversal:' . $entryNo . ':' . substr(hash('sha256', $reason), 0, 12), 'reversal', $entryNo, $swap, (string) $voucher['currency']);
        $this->pdo->prepare("UPDATE ledger_voucher SET status='reversed',reversed_by=? WHERE entry_no=?")->execute([$result['entry_no'], $entryNo]);
        return $result;
    }
}
