<?php
declare(strict_types=1);

/** 需求自动化流水线：信用冻结、银行流水对账、支付核销。 */
final class DemandAutomationRunner
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string,mixed> */
    public function run(bool $execute = false, ?int $buyerId = null, int $actorId = 0): array
    {
        $credit = (new DemandCreditControlService($this->pdo))->scanFreeze($execute);
        $bank = (new DemandBankReconcileService($this->pdo))->reconcile($execute);
        $collection = (new DemandCollectionService($this->pdo))->scan($execute);
        $invoice = (new DemandInvoiceAutomationService($this->pdo))->scan($execute);
        $settlement = (new DemandSettlementAutomationService($this->pdo))->scan($execute);
        $channel = (new PaymentChannelReconcileService($this->pdo))->reconcile(200);
        $difference = (new DemandBankReconcileService($this->pdo))->escalateStale($execute);
        $assignedExceptions = $execute && $actorId > 0 ? (new DemandBankReconcileService($this->pdo))->assignAllOpen($actorId) : 0;
        $supplierAlerts = (new SupplierQualificationAlertService($this->pdo))->scan($execute);
        $qualityAlerts = (new QualityFailureAlertService($this->pdo))->scan($execute);
        $allocation = [];
        if ($buyerId !== null && $buyerId > 0) {
            $allocation = (new DemandPaymentAllocationService($this->pdo))->syncBuyer($buyerId);
        }
        return [
            'execute' => $execute,
            'credit_freeze' => $credit,
            'bank_reconcile' => $bank,
            'collection' => $collection,
            'invoice_automation' => $invoice,
            'settlement_automation' => $settlement,
            'channel_reconcile' => $channel,
            'difference_escalation' => $difference,
            'assigned_exceptions' => $assignedExceptions,
            'supplier_qualification_alerts' => $supplierAlerts,
            'quality_failure_alerts' => $qualityAlerts,
            'payment_allocations' => count($allocation),
            'ran_at' => date('Y-m-d H:i:s'),
        ];
    }
}
