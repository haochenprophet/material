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
                if ($execute) {
                    $this->pdo->prepare("UPDATE sc_demand_bank_statement SET status='exception',note=?,updated_at=? WHERE id=?")->execute(['仅支持收款方向自动匹配', date('Y-m-d H:i:s'), (int) $statement['id']]);
                }
                $exceptions++;
                $details[] = ['bank_ref' => $statement['bank_ref'], 'status' => 'exception', 'reason' => 'direction'];
                continue;
            }
            $stmt = $this->pdo->prepare("SELECT payment_no,order_no,amount FROM sc_trade_payment WHERE status='captured' AND ABS(amount-refunded_amount-?)<0.01 LIMIT 5");
            $stmt->execute([(float) $statement['amount']]);
            $candidates = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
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
                $this->pdo->prepare("UPDATE sc_demand_bank_statement SET status='matched',matched_payment_no=?,matched_bill_no=?,updated_at=? WHERE id=?")
                    ->execute([(string) $payment['payment_no'], (string) ($bill['bill_no'] ?? ''), date('Y-m-d H:i:s'), (int) $statement['id']]);
            }
            $matched++;
            $details[] = ['bank_ref' => $statement['bank_ref'], 'status' => 'matched', 'payment_no' => $payment['payment_no'], 'bill_no' => $bill['bill_no'] ?? ''];
        }
        return ['matched' => $matched, 'exceptions' => $exceptions, 'details' => $details, 'execute' => $execute];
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
