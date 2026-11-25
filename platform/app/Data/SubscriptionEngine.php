<?php
declare(strict_types=1);

/** Subscription/membership engine: plans, seats, billing cycles, proration. */
final class SubscriptionEngine
{
    /** @param array<string,array<string,mixed>> $plans */
    public function __construct(private readonly array $plans)
    {
        if ($plans === []) { throw new InvalidArgumentException('至少一个订阅计划'); }
    }

    public function subscribe(string $plan, string $cycle = 'monthly', int $seats = 1, bool $trial = false, string $start = ''): array
    {
        $p = $this->plan($plan);
        if (!in_array($cycle, ['monthly', 'yearly'], true)) { throw new InvalidArgumentException('计费周期非法'); }
        if ($seats < 1 || $seats > (int) ($p['max_seats'] ?? 1000)) { throw new InvalidArgumentException('席位数非法'); }
        $start = $start !== '' ? $start : date('Y-m-d');
        $price = (float) ($p['price_' . $cycle] ?? 0) * $seats;
        $trialEnd = $trial ? date('Y-m-d', strtotime($start . ' +' . (int) ($p['trial_days'] ?? 14) . ' days')) : null;
        return ['plan' => $plan, 'cycle' => $cycle, 'seats' => $seats, 'status' => $trial ? 'trialing' : 'active', 'start' => $start, 'trial_end' => $trialEnd, 'price' => round($price, 2), 'features' => $p['features'] ?? []];
    }

    public function changePlan(array $sub, string $newPlan, string $effective = ''): array
    {
        if (($sub['status'] ?? '') === 'cancelled') { throw new InvalidArgumentException('已取消订阅不能变更'); }
        $current = $this->plan((string) $sub['plan']);
        $next = $this->plan($newPlan);
        $effective = $effective !== '' ? $effective : date('Y-m-d');
        $oldPrice = (float) ($current['price_monthly'] ?? 0) * (int) $sub['seats'];
        $newPrice = (float) ($next['price_monthly'] ?? 0) * (int) $sub['seats'];
        $days = max(1, (int) ceil((strtotime(date('Y-m-t', strtotime($effective))) - strtotime($effective)) / 86400));
        $proration = round(($newPrice - $oldPrice) * $days / 30, 2);
        return ['from' => $sub['plan'], 'to' => $newPlan, 'effective' => $effective, 'proration' => $proration, 'status' => 'active', 'features' => $next['features'] ?? []];
    }

    public function cancel(array $sub, string $at = ''): array
    {
        $sub['status'] = 'cancelled';
        $sub['cancelled_at'] = $at !== '' ? $at : date('c');
        $sub['features'] = [];
        return $sub;
    }

    public function quote(array $sub, int $seats): array
    {
        $p = $this->plan((string) $sub['plan']);
        $seats = max(1, min($seats, (int) ($p['max_seats'] ?? 1000)));
        return ['plan' => $sub['plan'], 'seats' => $seats, 'monthly' => round((float) ($p['price_monthly'] ?? 0) * $seats, 2), 'yearly' => round((float) ($p['price_yearly'] ?? 0) * $seats, 2)];
    }

    /** @return array<string,mixed> */
    private function plan(string $plan): array
    {
        if (!isset($this->plans[$plan])) { throw new InvalidArgumentException('未知订阅计划: ' . $plan); }
        return $this->plans[$plan];
    }
}
