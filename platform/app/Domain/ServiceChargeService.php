<?php
declare(strict_types=1);
final class ServiceChargeService
{
    public const TYPES = ['quality', 'fulfillment', 'storage', 'logistics'];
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
}
