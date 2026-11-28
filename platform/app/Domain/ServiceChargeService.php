<?php
declare(strict_types=1);
final class ServiceChargeService
{
    public const TYPES = ['quality', 'fulfillment', 'storage', 'logistics'];
    public const QUALITY_FEE = 80.0;
    public const QUALITY_COST = 50.0;
    public const FULFILLMENT_FEE = 10.0;
    public const FULFILLMENT_COST = 6.0;
    public function __construct(private readonly PdoServiceChargeRepository $repo)
    {
    }
    public function create(string $orderNo, string $type, float $amount, float $cost, string $note = '', ?int $actorId = null): int
    {
        if (!in_array($type, self::TYPES, true)) { throw new InvalidArgumentException('服务类型非法'); }
        if ($amount < 0 || $cost < 0) { throw new InvalidArgumentException('金额不能为负'); }
        if ($amount <= 0) { throw new InvalidArgumentException('服务金额必须大于 0'); }
        return $this->repo->create(trim($orderNo), $type, round($amount, 4), round($cost, 4), trim($note), $actorId);
    }

    /** IQC 自动记账：同一检验记录只记一次，金额为内控标准质检服务费。 */
    public function qualityForInspection(int $inspectionId, ?int $actorId = null): ?int
    {
        if ($inspectionId < 1) { throw new InvalidArgumentException('检验记录非法'); }
        $sourceRef = 'inspection:' . $inspectionId;
        if ($this->repo->findBySourceRef($sourceRef) !== null) { return null; }
        return $this->repo->create('', 'quality', self::QUALITY_FEE, self::QUALITY_COST, 'IQC 检验 #' . $inspectionId . '（内控标准服务费）', $actorId, $sourceRef);
    }

    /** 订单支付后的履约服务收入；同一订单只记一次。 */
    public function fulfillmentForOrder(string $orderNo, ?int $actorId = null): ?int
    {
        $orderNo = trim($orderNo);
        if ($orderNo === '') { throw new InvalidArgumentException('订单号非法'); }
        $sourceRef = 'order:' . $orderNo . ':fulfillment';
        if ($this->repo->findBySourceRef($sourceRef) !== null) { return null; }
        return $this->repo->create($orderNo, 'fulfillment', self::FULFILLMENT_FEE, self::FULFILLMENT_COST, '订单 ' . $orderNo . ' 履约服务（内控标准）', $actorId, $sourceRef);
    }
}
