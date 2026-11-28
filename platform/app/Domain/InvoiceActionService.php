<?php
declare(strict_types=1);

/** 发票作废/红冲：用 InvoiceTaxEngine 校验，再写回 invoice.status/red_amount。 */
final class InvoiceActionService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    private function load(int $id): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM invoice WHERE id=? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) { throw new RuntimeException('发票不存在'); }
        return $row;
    }

    public function void(int $id, string $reason): array
    {
        $reason = trim($reason);
        if ($reason === '') { throw new InvalidArgumentException('作废原因不能为空'); }
        $row = $this->load($id);
        $engine = new InvoiceTaxEngine();
        $invoice = [
            'invoice_no' => (string) ($row['invoice_no'] ?? ''),
            'status' => (string) ($row['status'] ?? ''),
            'kind' => (string) ($row['kind'] ?? 'blue'),
            'direction' => (string) ($row['direction'] ?? 'output'),
            'amount' => (float) ($row['amount'] ?? 0),
            'red_amount' => (float) ($row['red_amount'] ?? 0),
        ];
        $issuedAt = trim((string) ($row['issued_at'] ?? ''));
        $samePeriod = $issuedAt === '' || substr($issuedAt, 0, 7) === date('Y-m');
        $result = $engine->transition($invoice, InvoiceTaxEngine::ACTION_VOID, ['reason' => $reason, 'voided_at' => date('Y-m-d H:i:s'), 'same_period' => $samePeriod]);
        if (!$result['ok']) { throw new RuntimeException((string) $result['message']); }
        $this->pdo->prepare("UPDATE invoice SET status='void', red_reason=? WHERE id=? AND status='issued'")->execute([$reason, $id]);
        return ['invoice_no' => (string) $row['invoice_no'], 'status' => 'void', 'reason' => $reason];
    }

    public function red(int $id, float $amount, string $reason): array
    {
        $reason = trim($reason);
        if ($reason === '' || $amount <= 0) { throw new InvalidArgumentException('红冲金额/原因非法'); }
        $row = $this->load($id);
        $engine = new InvoiceTaxEngine();
        $invoice = [
            'invoice_no' => (string) ($row['invoice_no'] ?? ''),
            'status' => (string) ($row['status'] ?? ''),
            'kind' => (string) ($row['kind'] ?? 'blue'),
            'direction' => (string) ($row['direction'] ?? 'output'),
            'amount' => (float) ($row['amount'] ?? 0),
            'red_amount' => (float) ($row['red_amount'] ?? 0),
        ];
        $result = $engine->transition($invoice, InvoiceTaxEngine::ACTION_RED, ['red_gross' => $amount, 'reason' => $reason, 'red_at' => date('Y-m-d H:i:s')]);
        if (!$result['ok']) { throw new RuntimeException((string) $result['message']); }
        $updated = (array) ($result['invoice'] ?? $invoice);
        $this->pdo->prepare('UPDATE invoice SET status=?, red_amount=?, red_reason=? WHERE id=?')->execute([(string) ($updated['status'] ?? 'red'), (float) ($updated['red_amount'] ?? $amount), $reason, $id]);
        return ['invoice_no' => (string) $row['invoice_no'], 'status' => (string) ($updated['status'] ?? 'red'), 'red_amount' => (float) ($updated['red_amount'] ?? $amount)];
    }
}
