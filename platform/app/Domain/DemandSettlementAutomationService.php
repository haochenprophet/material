<?php
declare(strict_types=1);

/** 自动生成供应商结算草稿：只有已支付且无结算单的账单才生成，复核/放款仍人工。 */
final class DemandSettlementAutomationService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string,mixed> */
    public function scan(bool $execute = true): array
    {
        $candidates = []; $created = []; $blocked = [];
        try {
            $rows = $this->pdo->query("SELECT b.bill_no,b.status FROM sc_demand_billing b LEFT JOIN sc_demand_settlement s ON s.bill_no=b.bill_no WHERE s.id IS NULL AND b.status='paid' ORDER BY b.id DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) { $rows = []; }
        $service = new DemandSettlementService($this->pdo);
        foreach ($rows as $row) {
            $billNo = (string) ($row['bill_no'] ?? '');
            if ($billNo === '') { continue; }
            $candidates[] = $billNo;
            if (!$execute) { continue; }
            try {
                $settlement = $service->createFromBill($billNo, ['id' => 0, 'role' => 'finance', 'name' => '自动结算']);
                $created[] = ['bill_no' => $billNo, 'settlement_no' => $settlement['settlement_no'] ?? ''];
            } catch (Throwable $e) {
                $blocked[] = ['bill_no' => $billNo, 'reason' => $e->getMessage()];
            }
        }
        return ['execute' => $execute, 'candidates' => count($candidates), 'created' => $created, 'blocked' => count($blocked), 'blocked_items' => $blocked];
    }
}
