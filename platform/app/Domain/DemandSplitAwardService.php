<?php
declare(strict_types=1);

/**
 * 需求拆单授标：按物料行选择供应商/报价，生成多合同、多订单与行级分配审计。
 * 所有动作必须由发布方/平台人工提交，不自动选择。
 */
final class DemandSplitAwardService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param array<int,string> $lineAwards line_no => quote_no
     * @return array<string,mixed>
     */
    public function award(string $rfqNo, array $lineAwards, array $viewer): array
    {
        $demands = new PdoDemandCenterRepository($this->pdo);
        $demand = $demands->findDemand($rfqNo);
        if ($demand === null) { throw new RuntimeException('需求不存在'); }
        $actorId = (int) ($viewer['id'] ?? 0);
        $owner = (int) $demand['profile']['buyer_id'] === $actorId && $actorId > 0;
        if (!$owner && (string) ($viewer['role'] ?? '') !== 'admin') { throw new RuntimeException('只有发布方或平台可以拆单授标'); }
        if ((string) $demand['profile']['review_status'] !== 'approved') { throw new RuntimeException('需求未通过审核'); }
        if ((string) $demand['rfq']['status'] !== 'open') { throw new RuntimeException('需求当前状态不可授标'); }
        $quotes = [];
        foreach ($demand['quotes'] as $quote) { $quotes[(string) $quote['quote_no']] = $quote; }
        $groups = [];
        foreach ($demand['lines'] as $line) {
            $lineNo = (int) ($line['line_no'] ?? 0);
            $quoteNo = (string) ($lineAwards[$lineNo] ?? '');
            if ($quoteNo === '' || !isset($quotes[$quoteNo])) { throw new InvalidArgumentException('第 ' . $lineNo . ' 行未选择有效报价'); }
            $prices = [];
            $rawLines = is_array($quotes[$quoteNo]['effective_lines'] ?? null) && $quotes[$quoteNo]['effective_lines'] !== []
                ? $quotes[$quoteNo]['effective_lines']
                : (is_array($quotes[$quoteNo]['lines'] ?? null) ? $quotes[$quoteNo]['lines'] : json_decode((string) ($quotes[$quoteNo]['lines_json'] ?? '[]'), true));
            foreach (is_array($rawLines) ? $rawLines : [] as $raw) {
                if (is_array($raw)) { $prices[(int) ($raw['line_no'] ?? 0)] = (float) ($raw['unit_price'] ?? 0); }
            }
            $unitPrice = (float) ($prices[$lineNo] ?? 0);
            if ($unitPrice <= 0) { throw new RuntimeException('报价 ' . $quoteNo . ' 未覆盖第 ' . $lineNo . ' 行'); }
            $amount = round((float) ($line['quantity'] ?? 0) * $unitPrice, 2);
            $supplierId = (int) ($quotes[$quoteNo]['supplier_id'] ?? 0);
            $groups[$quoteNo]['quote'] = $quotes[$quoteNo];
            $groups[$quoteNo]['lines'][] = ['line_no' => $lineNo, 'amount' => $amount];
            $groups[$quoteNo]['amount'] = round(($groups[$quoteNo]['amount'] ?? 0) + $amount, 2);
            $groups[$quoteNo]['supplier_id'] = $supplierId;
        }
        if ($groups === []) { throw new InvalidArgumentException('拆单授标没有有效行'); }
        $creditTotal = 0.0;
        foreach ($groups as $group) { $creditTotal += (float) ($group['amount'] ?? 0); }
        (new DemandCreditControlService($this->pdo))->assertCanTransact((int) $demand['profile']['buyer_id'], $creditTotal);

        $contracts = [];
        $orders = [];
        $rfqRepo = new PdoRfqQuoteRepository($this->pdo);
        $orderRepo = new PdoOrderLifecycleRepository($this->pdo);
        $contractService = new ContractService(new PdoContractRepository($this->pdo));
        $this->pdo->beginTransaction();
        try {
            foreach ($groups as $quoteNo => $group) {
                $quote = $group['quote'];
                $amount = (float) $group['amount'];
                $contract = $contractService->create([
                    'buyer_id' => (int) $demand['profile']['buyer_id'],
                    'seller_code' => (string) $quote['supplier_code'], 'seller_name' => (string) $quote['supplier_name'],
                    'title' => (string) $demand['rfq']['title'] . '（拆单）',
                    'category' => (string) $demand['profile']['category_key'], 'amount' => $amount,
                    'currency' => (string) $quote['currency'], 'source_type' => 'rfq', 'source_no' => $rfqNo,
                    'sign_mode' => 'online', 'start_date' => date('Y-m-d'),
                    'note' => '需求拆单授标：' . $rfqNo . ' / ' . $quoteNo,
                    'dedupe_key' => 'demand-split-contract:' . $rfqNo . ':' . $quoteNo, 'actor' => 'user:' . $actorId,
                ]);
                $contractNo = (string) ($contract['contract']['contract_no'] ?? '');
                $orderNo = 'SO-SPL-' . strtoupper(substr(hash('sha256', $rfqNo . ':' . $quoteNo . ':' . (string) ($group['supplier_id'] ?? 0)), 0, 12));
                $order = $orderRepo->createOrder([
                    'order_no' => $orderNo, 'buyer_id' => (int) $demand['profile']['buyer_id'],
                    'seller_code' => (string) $quote['supplier_code'], 'seller_name' => (string) $quote['supplier_name'],
                    'contract_no' => $contractNo, 'title' => (string) $demand['rfq']['title'] . '（拆单）',
                    'qty' => 1, 'unit' => '批', 'unit_price' => $amount, 'amount' => $amount,
                    'currency' => (string) $quote['currency'], 'status' => 'pending_confirm',
                    'source_type' => 'rfq', 'source_no' => $rfqNo,
                    'note' => '拆单授标：' . $rfqNo . ' / ' . $quoteNo,
                    'dedupe_key' => 'demand-split-award:' . $rfqNo . ':' . $quoteNo,
                ]);
                foreach ($group['lines'] as $line) {
                    $this->pdo->prepare('INSERT INTO sc_demand_award_allocation (rfq_no,line_no,quote_no,supplier_id,supplier_name,amount,contract_no,order_no,created_at) VALUES (?,?,?,?,?,?,?,?,?)')
                        ->execute([$rfqNo, (int) $line['line_no'], $quoteNo, (int) $group['supplier_id'], (string) $quote['supplier_name'], (float) $line['amount'], $contractNo, $orderNo, date('Y-m-d H:i:s')]);
                }
                try { $rfqRepo->updateQuoteStatus($quoteNo, 'accepted'); } catch (Throwable) { /* 状态回写失败不阻断 */ }
                $contracts[] = $contractNo;
                $orders[] = $orderNo;
                $demands->traceEvent($rfqNo, 'split_awarded', $actorId, (string) ($viewer['role'] ?? 'buyer'), '拆单授标 ' . (string) $quote['supplier_name'] . '：' . $contractNo . ' / ' . $orderNo, ['quote_no' => $quoteNo, 'amount' => $amount]);
                try { (new PdoDemandRecommendationEventRepository($this->pdo))->record($rfqNo, (int) ($group['supplier_id'] ?? 0), 'award', 0, $amount, $actorId, [], 'rec:award:' . $rfqNo . ':' . (int) ($group['supplier_id'] ?? 0)); } catch (Throwable) { /* 反馈失败不阻断 */ }
            }
            $rfqRepo->updateRfqStatus($rfqNo, ['status' => 'awarded', 'awarded' => true]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
        try { (new DemandFinanceService($this->pdo))->sync($rfqNo); } catch (Throwable) { /* 财务桥失败不阻断 */ }
        foreach ($groups as $quoteNo => $group) {
            try {
                (new PdoDemandNotificationRepository($this->pdo))->push((int) ($group['supplier_id'] ?? 0), '', $rfqNo, 'awarded', '恭喜，已中标', '需求「' . (string) $demand['rfq']['title'] . '」拆单授标给你。', '/demands?tab=square&rfq_no=' . rawurlencode($rfqNo), 'demand:split_awarded:' . $rfqNo . ':' . $quoteNo);
            } catch (Throwable) { /* 通知失败不阻断 */ }
        }
        return ['contracts' => $contracts, 'orders' => $orders, 'groups' => count($groups), 'rfq_no' => $rfqNo];
    }
}
