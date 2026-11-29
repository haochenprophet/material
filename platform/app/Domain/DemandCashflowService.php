<?php
declare(strict_types=1);

/** 需求现金流/账龄展望：应收逾期、近期到期、应付、待放款结算、待开票。 */
final class DemandCashflowService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string,mixed> */
    public function overview(): array
    {
        $today = new DateTimeImmutable('today');
        $out = [
            'overdue' => 0.0, 'due_7' => 0.0, 'due_30' => 0.0, 'ar_outstanding' => 0.0,
            'ap_outstanding' => 0.0, 'pending_payout' => 0.0, 'pending_invoice' => 0,
            'forecast_7' => 0.0, 'forecast_30' => 0.0,
        ];
        try {
            foreach ($this->pdo->query('SELECT amount,received_amount,due_date FROM sc_demand_receivable WHERE amount>received_amount')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $amount = round((float) $row['amount'] - (float) $row['received_amount'], 2);
                if ($amount <= 0) { continue; }
                $out['ar_outstanding'] += $amount;
                $due = (string) ($row['due_date'] ?? '');
                if ($due === '' || $due < $today->format('Y-m-d')) { $out['overdue'] += $amount; continue; }
                $days = (int) $today->diff(new DateTimeImmutable($due))->format('%a');
                if ($days <= 7) { $out['due_7'] += $amount; } elseif ($days <= 30) { $out['due_30'] += $amount; }
            }
            foreach ($this->pdo->query('SELECT amount,paid_amount FROM sc_demand_payable WHERE amount>paid_amount')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $out['ap_outstanding'] += round((float) $row['amount'] - (float) $row['paid_amount'], 2);
            }
            $out['pending_payout'] = (float) ($this->pdo->query("SELECT COALESCE(SUM(net_amount),0) FROM sc_demand_settlement WHERE status='approved'")->fetchColumn() ?: 0);
            $out['pending_invoice'] = (int) ($this->pdo->query("SELECT COUNT(*) FROM sc_demand_billing WHERE status='paid' AND invoice_no=''")->fetchColumn() ?: 0);
        } catch (Throwable) {}
        $out['forecast_7'] = round($out['due_7'] - $out['pending_payout'], 2);
        $out['forecast_30'] = round($out['due_7'] + $out['due_30'] - $out['pending_payout'] - $out['ap_outstanding'], 2);
        return $out;
    }
}
