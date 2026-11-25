<?php
declare(strict_types=1);

/** Channel revenue sharing: partner share, platform share, tiers and settlement. */
final class ChannelRevenueEngine
{
    /** @param array<int,array{min:float,rate:float,fixed?:float}> $tiers */
    public function __construct(private readonly array $tiers)
    {
        if ($tiers === []) { throw new InvalidArgumentException('分润阶梯为空'); }
        foreach ($tiers as $tier) {
            if (!isset($tier['min'], $tier['rate']) || $tier['min'] < 0 || $tier['rate'] < 0 || $tier['rate'] > 1 || (isset($tier['fixed']) && $tier['fixed'] < 0)) {
                throw new InvalidArgumentException('分润阶梯非法');
            }
        }
    }

    public function settle(float $revenue, float $refund = 0.0): array
    {
        if ($revenue < 0 || $refund < 0 || $refund > $revenue) { throw new InvalidArgumentException('分润金额非法'); }
        $net = $revenue - $refund;
        $tier = $this->tierFor($net);
        $partner = round($net * $tier['rate'] + (float) ($tier['fixed'] ?? 0), 2);
        $platform = round($net - $partner, 2);
        return ['revenue' => round($revenue, 2), 'refund' => round($refund, 2), 'net' => round($net, 2), 'rate' => $tier['rate'], 'partner_share' => $partner, 'platform_share' => $platform];
    }

    public function partnerShare(float $revenue, float $refund = 0.0): float
    {
        return $this->settle($revenue, $refund)['partner_share'];
    }

    /** @param array<int,array{min:float,rate:float,fixed?:float}> $tiers */
    private function tierFor(float $net): array
    {
        $tiers = $this->tiers;
        usort($tiers, static fn(array $a, array $b): int => $a['min'] <=> $b['min']);
        $chosen = $tiers[0];
        foreach ($tiers as $tier) {
            if ($tier['rate'] < 0 || $tier['rate'] > 1 || $tier['min'] < 0) { throw new InvalidArgumentException('分润阶梯非法'); }
            if ($net >= $tier['min']) { $chosen = $tier; }
        }
        return $chosen;
    }
}
