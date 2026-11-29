<?php
declare(strict_types=1);

/** 需求财务桥服务：需求金额、合同、订单、保证金汇总到 sc_demand_finance。 */
final class DemandFinanceService
{
    private PdoDemandFinanceRepository $finance;
    private PdoDemandCenterRepository $demands;

    public function __construct(private readonly PDO $pdo)
    {
        $this->finance = new PdoDemandFinanceRepository($pdo);
        $this->demands = new PdoDemandCenterRepository($pdo);
    }

    /** @return array<string,mixed>|null */
    public function sync(string $rfqNo): ?array
    {
        $demand = $this->demands->findDemand($rfqNo);
        if ($demand === null) { return null; }
        $profile = $demand['profile'];
        $demandAmount = (float) ($profile['estimated_total'] ?? 0);
        if ($demandAmount <= 0) {
            $demandAmount = array_sum(array_map(static fn (array $line): float => (float) ($line['quantity'] ?? 0) * (float) ($line['target_price'] ?? 0), $demand['lines']));
        }
        $contracts = [];
        $orders = [];
        try {
            $stmt = $this->pdo->prepare("SELECT contract_no,amount,status FROM sc_trade_contract WHERE source_no=? AND status<>'cancelled' ORDER BY id DESC");
            $stmt->execute([$rfqNo]);
            $contracts = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) { $contracts = []; }
        $contractAmount = array_sum(array_map(static fn (array $row): float => (float) ($row['amount'] ?? 0), $contracts));
        $contractNos = array_values(array_filter(array_map(static fn (array $row): string => (string) ($row['contract_no'] ?? ''), $contracts)));
        try {
            if ($contractNos !== []) {
                $in = implode(',', array_fill(0, count($contractNos), '?'));
                $stmt = $this->pdo->prepare("SELECT order_no,amount,status FROM sc_trade_order WHERE status<>'cancelled' AND (source_no=? OR contract_no IN (" . $in . '))');
                $stmt->execute(array_merge([$rfqNo], $contractNos));
            } else {
                $stmt = $this->pdo->prepare("SELECT order_no,amount,status FROM sc_trade_order WHERE status<>'cancelled' AND source_no=?");
                $stmt->execute([$rfqNo]);
            }
            $orders = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) { $orders = []; }
        $orderAmount = array_sum(array_map(static fn (array $row): float => (float) ($row['amount'] ?? 0), $orders));
        $depositAmount = 0.0; $depositConfirmed = 0.0; $depositRefunded = 0.0;
        foreach ($demand['deposits'] as $deposit) {
            $amount = (float) ($deposit['amount'] ?? 0);
            $depositAmount += $amount;
            if ((string) $deposit['status'] === 'confirmed') { $depositConfirmed += $amount; }
            if ((string) $deposit['status'] === 'refunded') { $depositRefunded += $amount; }
        }
        $status = 'draft';
        if ($orders !== []) { $status = (string) $demand['rfq']['status'] === 'closed' ? 'settled' : 'ordered'; }
        elseif ($contracts !== []) { $status = 'contracted'; }
        return $this->finance->upsert([
            'rfq_no' => $rfqNo, 'buyer_id' => (int) $profile['buyer_id'], 'demand_amount' => $demandAmount,
            'package_amount' => (float) $profile['package_price'], 'contract_no' => (string) ($contractNos[0] ?? ''),
            'contract_amount' => $contractAmount, 'order_count' => count($orders), 'order_amount' => $orderAmount,
            'deposit_amount' => $depositAmount, 'deposit_confirmed' => $depositConfirmed, 'deposit_refunded' => $depositRefunded,
            'status' => $status,
        ]);
    }

    public function syncBuyer(int $buyerId): int
    {
        if ($buyerId < 1) { return 0; }
        $count = 0;
        foreach ($this->demands->listMine($buyerId, 100) as $row) {
            try { if ($this->sync((string) $row['rfq']['rfq_no']) !== null) { $count++; } } catch (Throwable) { /* 单条失败不阻断 */ }
        }
        return $count;
    }

    /** @return array<string,mixed> */
    public function dashboard(int $buyerId, bool $isAdmin = false): array
    {
        if (!$isAdmin && $buyerId > 0) { $this->syncBuyer($buyerId); }
        $summary = $this->finance->summaryByBuyer($buyerId);
        $items = $this->finance->listByBuyer($buyerId, 100);
        $matches = (new DemandFinanceMatchService($this->pdo))->matchBuyer($buyerId);
        $billing = new DemandBillingService($this->pdo);
        foreach ($items as $item) {
            try { $billing->syncFromDemand((string) $item['rfq_no']); } catch (Throwable) { /* 单条失败不阻断 */ }
        }
        $arAp = new DemandArApService($this->pdo);
        $arAp->syncBuyer($buyerId);
        $allocations = (new DemandPaymentAllocationService($this->pdo))->syncBuyer($buyerId);
        $gl = new DemandGlService($this->pdo);
        $credit = new DemandCreditControlService($this->pdo);
        $badDebt = new DemandBadDebtService($this->pdo);
        $bank = new DemandBankReconcileService($this->pdo);
        $gateway = new MockPaymentGatewayService($this->pdo);
        $paymentMode = (new PaymentProviderFactory())->mode();
        $channelRecon = (new PaymentChannelReconcileService($this->pdo))->reconcile(200);
        $collection = new DemandCollectionService($this->pdo);
        $invoiceAutomation = new DemandInvoiceAutomationService($this->pdo);
        $settlement = new DemandSettlementService($this->pdo);
        $cashflow = (new DemandCashflowService($this->pdo))->overview();
        return ['summary' => $summary, 'items' => $items, 'matches' => $matches, 'bills' => $billing->listByBuyer($buyerId, 100), 'billing_summary' => $billing->summary($buyerId), 'ar_ap' => $arAp->listByBuyer($buyerId, 100), 'ar_ap_summary' => $arAp->summary($buyerId), 'aging' => $arAp->aging($buyerId), 'invoices' => (new DemandInvoiceService($this->pdo))->listByBuyer($buyerId, 100), 'allocations' => $allocations, 'trial_balance' => $gl->trialBalance(), 'gl_reconcile' => $gl->reconcileArAp($buyerId), 'reopen_requests' => $gl->reopenRequests(20), 'credit_control' => $credit->overview($buyerId), 'bad_debt' => $credit->badDebtProvision($buyerId), 'bad_debt_records' => $badDebt->list(50), 'bank_statements' => $bank->list(100), 'bank_exceptions' => $bank->exceptions(50), 'bank_exception_summary' => $bank->sidebarSummary(), 'automation_runs' => (new DemandAutomationScheduler($this->pdo))->recent(10), 'automation_monitor' => (new DemandAutomationMonitorService($this->pdo))->overview(50), 'payment_providers' => $gateway->providerLabels(), 'gateway_orders' => $gateway->list(30), 'channel_recon' => $channelRecon, 'collection_tasks' => $collection->list(50), 'invoice_pending' => $invoiceAutomation->pending(), 'settlements' => $settlement->list(50), 'payment_mode' => $paymentMode, 'cashflow' => $cashflow, 'source' => 'database'];
    }

    /** @return array<string,mixed>|null */
    public function forDemand(string $rfqNo): ?array
    {
        return $this->finance->find($rfqNo);
    }
}
