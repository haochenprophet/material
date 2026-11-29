<?php
declare(strict_types=1);

/**
 * 需求授标执行：人工选择报价 → 合同草稿 → 订单草稿 → RFQ 授标状态。
 * 不自动选择供应商；必须由发布方/平台显式确认。
 */
final class DemandAwardService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string,mixed> */
    public function award(string $rfqNo, string $quoteNo, array $viewer): array
    {
        $demands = new PdoDemandCenterRepository($this->pdo);
        $demand = $demands->findDemand($rfqNo);
        if ($demand === null) { throw new RuntimeException('需求不存在'); }
        $actorId = (int) ($viewer['id'] ?? 0);
        $owner = (int) $demand['profile']['buyer_id'] === $actorId && $actorId > 0;
        if (!$owner && (string) ($viewer['role'] ?? '') !== 'admin') { throw new RuntimeException('只有发布方或平台可以授标'); }
        if ((string) $demand['profile']['review_status'] !== 'approved') { throw new RuntimeException('需求未通过审核，不能授标'); }
        if ((string) $demand['rfq']['status'] !== 'open') { throw new RuntimeException('需求当前状态不可授标'); }
        $quote = null;
        foreach ($demand['quotes'] as $row) { if ((string) $row['quote_no'] === $quoteNo) { $quote = $row; break; } }
        if ($quote === null) { throw new RuntimeException('报价不存在'); }
        $amount = (float) ($quote['effective_total'] ?? $quote['total_amount'] ?? 0);
        if ($amount <= 0) { throw new RuntimeException('报价金额非法'); }
        (new DemandCreditControlService($this->pdo))->assertCanTransact((int) $demand['profile']['buyer_id'], $amount);
        $contractService = new DemandCenterService($demands);
        $contract = $contractService->createContract($rfqNo, $quoteNo, $viewer);
        $contractNo = (string) ($contract['contract']['contract_no'] ?? '');
        if ($contractNo === '') { throw new RuntimeException('合同生成失败'); }
        $orderNo = 'SO-AWD-' . strtoupper(substr(hash('sha256', $rfqNo . ':' . $quoteNo), 0, 12));
        $orderRepo = new PdoOrderLifecycleRepository($this->pdo);
        $order = $orderRepo->createOrder([
            'order_no' => $orderNo, 'buyer_id' => (int) $demand['profile']['buyer_id'],
            'seller_code' => (string) $quote['supplier_code'], 'seller_name' => (string) $quote['supplier_name'],
            'contract_no' => $contractNo, 'title' => (string) $demand['rfq']['title'],
            'qty' => 1, 'unit' => '批', 'unit_price' => $amount, 'amount' => $amount,
            'currency' => (string) $quote['currency'], 'status' => 'pending_confirm',
            'source_type' => 'rfq', 'source_no' => $rfqNo,
            'note' => '需求授标：' . $rfqNo . ' / 报价 ' . $quoteNo,
            'dedupe_key' => 'demand-award:' . $rfqNo . ':' . $quoteNo,
        ]);
        $rfqRepo = new PdoRfqQuoteRepository($this->pdo);
        $rfqRepo->updateRfqStatus($rfqNo, ['status' => 'awarded', 'awarded' => true]);
        try { $rfqRepo->updateQuoteStatus($quoteNo, 'accepted'); } catch (Throwable) { /* 状态回写失败不阻断订单 */ }
        $demands->traceEvent($rfqNo, 'awarded', $actorId, (string) ($viewer['role'] ?? 'buyer'), '已人工授标：' . (string) $quote['supplier_name'], ['quote_no' => $quoteNo, 'contract_no' => $contractNo, 'order_no' => (string) ($order['order_no'] ?? '')]);
        $demands->traceEvent($rfqNo, 'ordered', $actorId, (string) ($viewer['role'] ?? 'buyer'), '已生成授标订单 ' . (string) ($order['order_no'] ?? ''), ['amount' => $amount]);
        try { (new PdoDemandRecommendationEventRepository($this->pdo))->record($rfqNo, (int) ($quote['supplier_id'] ?? 0), 'award', 0, $amount, $actorId, [], 'rec:award:' . $rfqNo . ':' . (int) ($quote['supplier_id'] ?? 0)); } catch (Throwable) { /* 反馈失败不阻断 */ }
        try { (new DemandFinanceService($this->pdo))->sync($rfqNo); } catch (Throwable) { /* 财务桥失败不阻断 */ }
        try {
            $notify = new PdoDemandNotificationRepository($this->pdo);
            $notify->push((int) ($quote['supplier_id'] ?? 0), '', $rfqNo, 'awarded', '恭喜，已中标', '需求「' . (string) $demand['rfq']['title'] . '」已授标给你，订单 ' . (string) ($order['order_no'] ?? ''), '/demands?tab=square&rfq_no=' . rawurlencode($rfqNo), 'demand:awarded:' . $rfqNo);
        } catch (Throwable) { /* 通知失败不阻断 */ }
        return ['contract' => $contract['contract'] ?? [], 'order' => $order['row'] ?? [], 'amount' => $amount, 'rfq_no' => $rfqNo, 'quote_no' => $quoteNo];
    }
}
