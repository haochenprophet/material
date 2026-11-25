<?php
declare(strict_types=1);

/**
 * 买家/卖家分层与权益领域类。
 *
 * 纯数组输入输出，不访问数据库、不依赖 Composer；用 RFM（最近交易/频次/交易额）
 * 叠加订单数与信用分合成可解释综合分，输出等级、升级/降级、保护期、权益与审计记录。
 *
 * 规则版本：party-tiering/v1
 * 与 sc_enterprise / commission / settlement 的映射边界见 docs/PARTY-TIERING.md。
 */
final class PartyTiering
{
    public const RULE_VERSION = 'party-tiering/v1';

    /** 支持的角色；both 表示企业同时买卖，评分权重取买家与卖家的均值。 */
    public const ROLES = ['buyer', 'seller', 'both'];

    private const LEVEL_DEFAULTS = [
        'S' => [
            'label' => '战略', 'rank' => 5, 'min_score' => 90.0, 'protection_days' => 90,
            'commission_discount' => 0.20, 'traffic_weight' => 1.50,
            'service_fee_waiver' => 1.00, 'credit_term_days' => 60,
        ],
        'A' => [
            'label' => '核心', 'rank' => 4, 'min_score' => 75.0, 'protection_days' => 60,
            'commission_discount' => 0.15, 'traffic_weight' => 1.30,
            'service_fee_waiver' => 0.50, 'credit_term_days' => 45,
        ],
        'B' => [
            'label' => '成长', 'rank' => 3, 'min_score' => 60.0, 'protection_days' => 30,
            'commission_discount' => 0.10, 'traffic_weight' => 1.15,
            'service_fee_waiver' => 0.25, 'credit_term_days' => 30,
        ],
        'C' => [
            'label' => '观察', 'rank' => 2, 'min_score' => 45.0, 'protection_days' => 15,
            'commission_discount' => 0.05, 'traffic_weight' => 1.05,
            'service_fee_waiver' => 0.00, 'credit_term_days' => 15,
        ],
        'D' => [
            'label' => '风险', 'rank' => 1, 'min_score' => 0.0, 'protection_days' => 0,
            'commission_discount' => 0.00, 'traffic_weight' => 1.00,
            'service_fee_waiver' => 0.00, 'credit_term_days' => 0,
        ],
    ];

    private const WEIGHT_DEFAULTS = [
        'buyer' => ['recency' => 0.25, 'frequency' => 0.15, 'monetary' => 0.20, 'orders' => 0.10, 'credit' => 0.30],
        'seller' => ['recency' => 0.15, 'frequency' => 0.20, 'monetary' => 0.25, 'orders' => 0.15, 'credit' => 0.25],
    ];

    /** @var array<string, array<string, mixed>> 按最低分降序的等级表 */
    private array $levels;

    /** @var array<string, array<string, float>> */
    private array $weights;

    private float $upgradeBuffer;
    private float $downgradeBuffer;
    private float $recencyWindowDays;
    private float $frequencyTarget;
    private float $monetaryTarget;
    private float $ordersTarget;
    private float $neutralCredit;

    /** @var array{min_credit: float, max_refund_rate: float, max_disputes: int} */
    private array $risk;

    /** @var array<int, array<string, mixed>> */
    private array $audit = [];

    /**
     * @param array<string, mixed> $config 覆盖默认规则（levels / weights / 缓冲区 / 目标值 / risk）
     */
    public function __construct(array $config = [])
    {
        $levels = self::LEVEL_DEFAULTS;
        foreach ((array) ($config['levels'] ?? []) as $key => $override) {
            $key = strtoupper((string) $key);
            if (!isset($levels[$key])) {
                throw new InvalidArgumentException('未知等级：' . $key);
            }
            if (!is_array($override)) {
                throw new InvalidArgumentException('等级配置必须是数组：' . $key);
            }
            $levels[$key] = array_replace($levels[$key], $override);
        }
        uasort($levels, static fn (array $a, array $b): int => ((float) $b['min_score']) <=> ((float) $a['min_score']));
        $ranks = [];
        foreach ($levels as $key => $level) {
            if (!is_numeric($level['min_score']) || (float) $level['min_score'] < 0 || (float) $level['min_score'] > 100) {
                throw new InvalidArgumentException('等级最低分必须在 0–100：' . $key);
            }
            if (!is_int($level['rank']) || $level['rank'] < 1) {
                throw new InvalidArgumentException('等级 rank 必须为正整数：' . $key);
            }
            if (in_array($level['rank'], $ranks, true)) {
                throw new InvalidArgumentException('等级 rank 不能重复：' . $key);
            }
            $ranks[] = $level['rank'];
            if (!is_int($level['protection_days']) || $level['protection_days'] < 0) {
                throw new InvalidArgumentException('保护期天数不能为负：' . $key);
            }
            foreach (['commission_discount', 'service_fee_waiver'] as $rateKey) {
                if (!is_numeric($level[$rateKey]) || (float) $level[$rateKey] < 0 || (float) $level[$rateKey] > 1) {
                    throw new InvalidArgumentException($key . ' 级 ' . $rateKey . ' 必须在 0–1');
                }
            }
            if (!is_numeric($level['traffic_weight']) || (float) $level['traffic_weight'] < 1) {
                throw new InvalidArgumentException($key . ' 级流量权重不能小于 1');
            }
            if (!is_int($level['credit_term_days']) || $level['credit_term_days'] < 0) {
                throw new InvalidArgumentException($key . ' 级账期天数不能为负');
            }
        }
        $this->levels = $levels;

        $weights = self::WEIGHT_DEFAULTS;
        foreach ((array) ($config['weights'] ?? []) as $role => $table) {
            $role = strtolower((string) $role);
            if (!isset($weights[$role])) {
                throw new InvalidArgumentException('未知权重组：' . $role);
            }
            if (!is_array($table)) {
                throw new InvalidArgumentException('权重配置必须是数组：' . $role);
            }
            $weights[$role] = array_replace($weights[$role], $table);
        }
        foreach ($weights as $role => $table) {
            $sum = 0.0;
            foreach (self::WEIGHT_DEFAULTS['buyer'] as $name => $_) {
                if (!array_key_exists($name, $table)) {
                    throw new InvalidArgumentException($role . ' 权重缺少维度：' . $name);
                }
                if (!is_numeric($table[$name]) || (float) $table[$name] < 0) {
                    throw new InvalidArgumentException($role . ' 权重必须为非负数值：' . $name);
                }
                $sum += (float) $table[$name];
            }
            if (abs($sum - 1.0) > 0.0001) {
                throw new InvalidArgumentException($role . ' 权重之和必须为 1');
            }
        }
        $this->weights = $weights;

        $this->upgradeBuffer = $this->nonNegative($config['upgrade_buffer'] ?? 3.0, 'upgrade_buffer');
        $this->downgradeBuffer = $this->nonNegative($config['downgrade_buffer'] ?? 5.0, 'downgrade_buffer');
        $this->recencyWindowDays = $this->positive($config['recency_window_days'] ?? 180, 'recency_window_days');
        $this->frequencyTarget = $this->positive($config['frequency_target'] ?? 20, 'frequency_target');
        $this->monetaryTarget = $this->positive($config['monetary_target'] ?? 1000000, 'monetary_target');
        $this->ordersTarget = $this->positive($config['orders_target'] ?? 500, 'orders_target');
        $this->neutralCredit = $this->nonNegative($config['neutral_credit'] ?? 50.0, 'neutral_credit');
        if ($this->neutralCredit > 100) {
            throw new InvalidArgumentException('neutral_credit 必须在 0–100');
        }

        $risk = array_replace(
            ['min_credit' => 40.0, 'max_refund_rate' => 0.25, 'max_disputes' => 3],
            (array) ($config['risk'] ?? [])
        );
        if (!is_numeric($risk['min_credit']) || (float) $risk['min_credit'] < 0 || (float) $risk['min_credit'] > 100) {
            throw new InvalidArgumentException('risk.min_credit 必须在 0–100');
        }
        if (!is_numeric($risk['max_refund_rate']) || (float) $risk['max_refund_rate'] < 0 || (float) $risk['max_refund_rate'] > 1) {
            throw new InvalidArgumentException('risk.max_refund_rate 必须在 0–1');
        }
        if (!is_int($risk['max_disputes']) || $risk['max_disputes'] < 0) {
            throw new InvalidArgumentException('risk.max_disputes 不能为负');
        }
        $this->risk = [
            'min_credit' => (float) $risk['min_credit'],
            'max_refund_rate' => (float) $risk['max_refund_rate'],
            'max_disputes' => $risk['max_disputes'],
        ];
    }

    /** @return array<string, array<string, mixed>> 等级定义（按最低分降序） */
    public function levels(): array
    {
        return $this->levels;
    }

    /** @return array<string, mixed> */
    public function level(string $tier): array
    {
        $key = strtoupper($tier);
        if (!isset($this->levels[$key])) {
            throw new InvalidArgumentException('未知等级：' . $tier);
        }
        return $this->tierView($key);
    }

    public function tierForScore(float $score): string
    {
        if ($score < 0 || $score > 100) {
            throw new InvalidArgumentException('综合分必须在 0–100');
        }
        foreach ($this->levels as $key => $level) {
            if ($score >= (float) $level['min_score']) {
                return $key;
            }
        }
        return (string) array_key_last($this->levels);
    }

    /**
     * 计算 RFM/交易额/订单数/信用分综合分。
     *
     * @param array<string, mixed> $metrics
     * @return array<string, mixed>
     */
    public function score(array $metrics, string $role = 'seller'): array
    {
        $role = strtolower($role);
        if (!in_array($role, self::ROLES, true)) {
            throw new InvalidArgumentException('角色必须为 buyer/seller/both');
        }
        $reasons = [];

        $recencyDays = $this->numericOrNull($metrics, 'recency_days') ?? $this->recencyWindowDays;
        $frequency = $this->numericOrNull($metrics, 'frequency_90d') ?? 0.0;
        $monetary = $this->numericOrNull($metrics, 'monetary_180d') ?? 0.0;
        $orders = $this->numericOrNull($metrics, 'order_count') ?? 0.0;
        $creditRaw = $this->numericOrNull($metrics, 'credit_score');
        $creditMissing = $creditRaw === null;
        $credit = $creditRaw ?? $this->neutralCredit;
        if ($credit < 0 || $credit > 100) {
            throw new InvalidArgumentException('credit_score 必须在 0–100');
        }

        if ($creditMissing) {
            $reasons[] = '信用分缺失，按中性 ' . $this->plain($this->neutralCredit) . ' 分计';
        }
        if ($recencyDays < 0) {
            $reasons[] = '最近交易天数为负，按 0 天计';
            $recencyDays = 0.0;
        }
        foreach (['frequency_90d' => $frequency, 'monetary_180d' => $monetary, 'order_count' => $orders] as $name => $value) {
            if ($value < 0) {
                $reasons[] = $name . ' 为负，按 0 计';
            }
        }
        $frequency = max(0.0, $frequency);
        $monetary = max(0.0, $monetary);
        $orders = max(0.0, $orders);

        $components = [
            'recency' => round($this->clamp(100.0 - ($recencyDays / $this->recencyWindowDays) * 100.0, 0.0, 100.0), 2),
            'frequency' => round($this->clamp($frequency / $this->frequencyTarget * 100.0, 0.0, 100.0), 2),
            'monetary' => round($this->clamp($monetary / $this->monetaryTarget * 100.0, 0.0, 100.0), 2),
            'orders' => round($this->clamp($orders / $this->ordersTarget * 100.0, 0.0, 100.0), 2),
            'credit' => round($this->clamp($credit, 0.0, 100.0), 2),
        ];
        $weights = $this->weightsFor($role);
        $total = round(
            $components['recency'] * $weights['recency']
            + $components['frequency'] * $weights['frequency']
            + $components['monetary'] * $weights['monetary']
            + $components['orders'] * $weights['orders']
            + $components['credit'] * $weights['credit'],
            2
        );

        return [
            'score' => $total,
            'components' => $components,
            'weights' => $weights,
            'credit_missing' => $creditMissing,
            'inputs' => [
                'recency_days' => $recencyDays,
                'frequency_90d' => $frequency,
                'monetary_180d' => $monetary,
                'order_count' => $orders,
                'credit_score' => round($credit, 2),
            ],
            'reasons' => $reasons,
        ];
    }

    /**
     * 评估分层结果（不写审计）：等级、方向、保护期、权益、原因。
     *
     * $profile 支持两种形态：
     * - ['party_id' => 'E1', 'role' => 'seller', 'metrics' => [...]]
     * - 直接把 metrics 作为 profile（role 取 $context['role']，默认 seller）
     *
     * @param array<string, mixed> $profile
     * @param array<string, mixed> $context now/current_tier/last_upgrade_at/quote/role
     * @return array<string, mixed>
     */
    public function assess(array $profile, array $context = []): array
    {
        if ($profile === []) {
            throw new InvalidArgumentException('分层档案不能为空数组');
        }
        $metrics = isset($profile['metrics']) && is_array($profile['metrics']) ? $profile['metrics'] : $profile;
        $role = strtolower((string) ($profile['role'] ?? $context['role'] ?? 'seller'));

        $computed = $this->score($metrics, $role);
        $score = (float) $computed['score'];
        $candidateKey = $this->tierForScore($score);
        $candidate = $this->tierView($candidateKey);

        $now = (string) ($context['now'] ?? date('Y-m-d H:i:s'));
        $this->assertDate($now, 'now');
        $nowTs = (int) strtotime($now);

        $currentKey = $context['current_tier'] ?? null;
        $currentKey = ($currentKey === null || $currentKey === '') ? null : strtoupper((string) $currentKey);
        if ($currentKey !== null && !isset($this->levels[$currentKey])) {
            throw new InvalidArgumentException('未知当前等级：' . $currentKey);
        }

        $lastUpgradeAt = $context['last_upgrade_at'] ?? null;
        $lastUpgradeAt = ($lastUpgradeAt === null || $lastUpgradeAt === '') ? null : (string) $lastUpgradeAt;
        if ($lastUpgradeAt !== null) {
            $this->assertDate($lastUpgradeAt, 'last_upgrade_at');
        }

        $protection = ['active' => false, 'until' => null, 'days_left' => 0, 'days' => 0, 'blocked_downgrade' => false];
        if ($currentKey !== null && $lastUpgradeAt !== null) {
            $protectionDays = (int) $this->levels[$currentKey]['protection_days'];
            if ($protectionDays > 0) {
                $untilTs = (int) strtotime($lastUpgradeAt . ' +' . $protectionDays . ' days');
                $protection['until'] = date('Y-m-d H:i:s', $untilTs);
                $protection['days'] = $protectionDays;
                if ($nowTs < $untilTs) {
                    $protection['active'] = true;
                    $protection['days_left'] = (int) ceil(($untilTs - $nowTs) / 86400);
                }
            }
        }

        $riskReasons = $this->riskReasons($metrics);
        $forced = $riskReasons !== [];

        $reasons = $computed['reasons'];
        $reasons[] = sprintf(
            '综合分 %s（R %s / F %s / M %s / O %s / C %s），候选 %s 级',
            $this->plain($score),
            $this->plain($computed['components']['recency']),
            $this->plain($computed['components']['frequency']),
            $this->plain($computed['components']['monetary']),
            $this->plain($computed['components']['orders']),
            $this->plain($computed['components']['credit']),
            $candidateKey
        );

        $direction = 'hold';
        $finalKey = $currentKey ?? $candidateKey;

        if ($currentKey === null) {
            $direction = 'initial';
            if ($forced) {
                $finalKey = 'D';
                $reasons = array_merge($reasons, $riskReasons, ['存在风险指标，首次分层直接定为 D 级']);
            } else {
                $reasons[] = '首次分层，初始等级为 ' . $candidateKey . ' 级';
            }
        } elseif ($forced && $currentKey !== 'D') {
            $finalKey = 'D';
            $direction = 'downgrade';
            $reasons = array_merge(
                $reasons,
                $riskReasons,
                ['风险指标触发强制降级：' . $currentKey . ' → D 级（跳过保护期）']
            );
        } elseif ($forced) {
            $reasons = array_merge($reasons, $riskReasons, ['风险指标存在且已在 D 级，维持 D 级']);
        } else {
            $currentRank = (int) $this->levels[$currentKey]['rank'];
            $candidateRank = (int) $candidate['rank'];
            if ($candidateRank > $currentRank) {
                $required = round((float) $candidate['min_score'] + $this->upgradeBuffer, 2);
                if ($score >= $required) {
                    $finalKey = $candidateKey;
                    $direction = 'upgrade';
                    $reasons[] = '得分 ' . $this->plain($score) . ' 达到 ' . $candidateKey . ' 级升级线 ' . $this->plain($required) . '，升级';
                } else {
                    $reasons[] = '升级缓冲未满：得分 ' . $this->plain($score) . ' 未达 ' . $candidateKey
                        . ' 级升级线 ' . $this->plain($required) . '，维持 ' . $currentKey . ' 级';
                }
            } elseif ($candidateRank < $currentRank) {
                $downgradeFloor = round((float) $this->levels[$currentKey]['min_score'] - $this->downgradeBuffer, 2);
                if ($protection['active']) {
                    $protection['blocked_downgrade'] = true;
                    $reasons[] = '升级保护期内（' . (string) $protection['until'] . ' 前，剩余 '
                        . (int) $protection['days_left'] . ' 天），暂缓降级至 ' . $candidateKey . ' 级';
                } elseif ($score >= $downgradeFloor) {
                    $reasons[] = '降级缓冲：得分 ' . $this->plain($score) . ' 未跌破 ' . $currentKey . ' 级下限 '
                        . $this->plain((float) $this->levels[$currentKey]['min_score']) . ' 以下 '
                        . $this->plain($this->downgradeBuffer) . ' 分（' . $this->plain($downgradeFloor) . '），维持 ' . $currentKey . ' 级';
                } else {
                    $finalKey = $candidateKey;
                    $direction = 'downgrade';
                    $reasons[] = '得分 ' . $this->plain($score) . ' 低于降级线 ' . $this->plain($downgradeFloor)
                        . '，降级至 ' . $candidateKey . ' 级';
                }
            } else {
                $reasons[] = '得分仍在 ' . $currentKey . ' 级区间，维持 ' . $currentKey . ' 级';
            }
        }

        $final = $this->tierView($finalKey);
        $previous = $currentKey !== null ? $this->tierView($currentKey) : null;
        $nextLastUpgradeAt = $lastUpgradeAt;
        $nextProtectionUntil = null;
        if ($direction === 'upgrade') {
            $nextLastUpgradeAt = date('Y-m-d H:i:s', $nowTs);
            $nextDays = (int) $this->levels[$finalKey]['protection_days'];
            if ($nextDays > 0) {
                $nextProtectionUntil = date('Y-m-d H:i:s', (int) strtotime($now . ' +' . $nextDays . ' days'));
            }
        }

        return [
            'party_id' => (string) ($profile['party_id'] ?? $profile['id'] ?? ''),
            'role' => $role,
            'score' => $score,
            'components' => $computed['components'],
            'weights' => $computed['weights'],
            'candidate_tier' => $candidate,
            'previous_tier' => $previous,
            'tier' => $final,
            'direction' => $direction,
            'forced' => $forced,
            'protected' => $protection['blocked_downgrade'],
            'protection' => $protection,
            'benefits' => $this->benefits($finalKey, (array) ($context['quote'] ?? []), $role),
            'reasons' => array_values(array_unique($reasons)),
            'next_context' => [
                'current_tier' => $finalKey,
                'last_upgrade_at' => $nextLastUpgradeAt,
                'protection_until' => $nextProtectionUntil,
            ],
            'evaluated_at' => $now,
            'rule_version' => self::RULE_VERSION,
        ];
    }

    /**
     * 评估并写入内存审计记录（仅 initial/upgrade/downgrade 落审计，hold 不落）。
     *
     * @param array<string, mixed> $profile
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    public function apply(array $profile, array $context = []): array
    {
        $result = $this->assess($profile, $context);
        if ($result['direction'] !== 'hold') {
            $record = [
                'id' => count($this->audit) + 1,
                'at' => $result['evaluated_at'],
                'party_id' => $result['party_id'],
                'role' => $result['role'],
                'from_tier' => $result['previous_tier']['key'] ?? null,
                'to_tier' => $result['tier']['key'],
                'direction' => $result['direction'],
                'score' => $result['score'],
                'candidate_tier' => $result['candidate_tier']['key'],
                'forced' => $result['forced'],
                'protected' => $result['protected'],
                'reasons' => $result['reasons'],
                'rule_version' => self::RULE_VERSION,
            ];
            $this->audit[] = $record;
            $result['audit'] = $record;
        } else {
            $result['audit'] = null;
        }
        $result['audit_log_count'] = count($this->audit);
        return $result;
    }

    /**
     * 计算某一等级的权益（佣金折扣、流量、服务费、账期）。
     *
     * @param array<string, mixed> $quote gross/base_commission_rate/base_service_fee_rate/base_credit_term_days
     * @return array<string, mixed>
     */
    public function benefits(string $tier, array $quote = [], string $role = 'seller'): array
    {
        $role = strtolower($role);
        if (!in_array($role, self::ROLES, true)) {
            throw new InvalidArgumentException('角色必须为 buyer/seller/both');
        }
        $key = strtoupper($tier);
        if (!isset($this->levels[$key])) {
            throw new InvalidArgumentException('未知等级：' . $tier);
        }
        $level = $this->levels[$key];

        $gross = $this->numericValue($quote['gross'] ?? 1000.0, 'gross');
        if ($gross < 0) {
            throw new InvalidArgumentException('gross 不能为负');
        }
        $baseCommissionRate = $this->numericValue($quote['base_commission_rate'] ?? 0.10, 'base_commission_rate');
        $baseServiceFeeRate = $this->numericValue($quote['base_service_fee_rate'] ?? 0.02, 'base_service_fee_rate');
        $baseTermDays = (int) $this->numericValue($quote['base_credit_term_days'] ?? 0, 'base_credit_term_days');
        if ($baseCommissionRate < 0 || $baseCommissionRate > 1) {
            throw new InvalidArgumentException('base_commission_rate 必须在 0–1');
        }
        if ($baseServiceFeeRate < 0 || $baseServiceFeeRate > 1) {
            throw new InvalidArgumentException('base_service_fee_rate 必须在 0–1');
        }
        if ($baseTermDays < 0) {
            throw new InvalidArgumentException('base_credit_term_days 不能为负');
        }

        $commissionDiscount = (float) $level['commission_discount'];
        $effectiveCommissionRate = round($baseCommissionRate * (1.0 - $commissionDiscount), 6);
        $commissionBefore = round($gross * $baseCommissionRate, 2);
        $commissionAfter = round($gross * $effectiveCommissionRate, 2);
        $commissionSaving = round($commissionBefore - $commissionAfter, 2);

        $serviceFeeWaiver = (float) $level['service_fee_waiver'];
        $effectiveServiceFeeRate = round($baseServiceFeeRate * (1.0 - $serviceFeeWaiver), 6);
        $serviceFeeBefore = round($gross * $baseServiceFeeRate, 2);
        $serviceFeeAfter = round($gross * $effectiveServiceFeeRate, 2);
        $serviceFeeSaving = round($serviceFeeBefore - $serviceFeeAfter, 2);

        $termDays = max($baseTermDays, (int) $level['credit_term_days']);

        return [
            'tier' => $key,
            'role' => $role,
            'commission' => [
                'base_rate' => $baseCommissionRate,
                'discount' => $commissionDiscount,
                'effective_rate' => $effectiveCommissionRate,
                'amount_before' => $commissionBefore,
                'amount_after' => $commissionAfter,
                'saving' => $commissionSaving,
            ],
            'traffic' => [
                'weight' => round((float) $level['traffic_weight'], 2),
                'exposure_boost_pct' => round(((float) $level['traffic_weight'] - 1.0) * 100.0, 2),
            ],
            'service_fee' => [
                'base_rate' => $baseServiceFeeRate,
                'waiver' => $serviceFeeWaiver,
                'effective_rate' => $effectiveServiceFeeRate,
                'amount_before' => $serviceFeeBefore,
                'amount_after' => $serviceFeeAfter,
                'saving' => $serviceFeeSaving,
            ],
            'credit_term' => [
                'base_days' => $baseTermDays,
                'days' => $termDays,
                'extension_days' => $termDays - $baseTermDays,
            ],
            'fee_saving_total' => round($commissionSaving + $serviceFeeSaving, 2),
            'rule_version' => self::RULE_VERSION,
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function auditLog(): array
    {
        return $this->audit;
    }

    /** @return array<string, mixed>|null */
    public function lastAudit(): ?array
    {
        return $this->audit === [] ? null : $this->audit[array_key_last($this->audit)];
    }

    public function resetAudit(): void
    {
        $this->audit = [];
    }

    /** @return array<string, float> */
    private function weightsFor(string $role): array
    {
        if ($role === 'both') {
            $out = [];
            foreach (self::WEIGHT_DEFAULTS['buyer'] as $name => $_) {
                $out[$name] = round(
                    ((float) $this->weights['buyer'][$name] + (float) $this->weights['seller'][$name]) / 2.0,
                    4
                );
            }
            return $out;
        }
        return array_map(static fn ($v): float => (float) $v, $this->weights[$role]);
    }

    /** @return array<string, mixed> */
    private function tierView(string $key): array
    {
        $level = $this->levels[$key];
        return [
            'key' => $key,
            'label' => (string) $level['label'],
            'rank' => (int) $level['rank'],
            'min_score' => (float) $level['min_score'],
            'protection_days' => (int) $level['protection_days'],
        ];
    }

    /** @return array<int, string> */
    private function riskReasons(array $metrics): array
    {
        $reasons = [];
        $credit = $this->numericOrNull($metrics, 'credit_score');
        if ($credit !== null) {
            if ($credit < 0 || $credit > 100) {
                throw new InvalidArgumentException('credit_score 必须在 0–100');
            }
            if ($credit < $this->risk['min_credit']) {
                $reasons[] = '信用分 ' . $this->plain($credit) . ' 低于风险阈值 ' . $this->plain($this->risk['min_credit']);
            }
        }
        $refundRate = $this->numericOrNull($metrics, 'refund_rate');
        if ($refundRate !== null) {
            if ($refundRate < 0 || $refundRate > 1) {
                throw new InvalidArgumentException('refund_rate 必须在 0–1');
            }
            if ($refundRate >= $this->risk['max_refund_rate']) {
                $reasons[] = '退款率 ' . $this->plain($refundRate) . ' 达到风险阈值 ' . $this->plain($this->risk['max_refund_rate']);
            }
        }
        $disputes = $this->numericOrNull($metrics, 'dispute_count');
        if ($disputes !== null) {
            if ($disputes < 0) {
                throw new InvalidArgumentException('dispute_count 不能为负');
            }
            if ($disputes >= $this->risk['max_disputes']) {
                $reasons[] = '争议数 ' . $this->plain($disputes) . ' 达到风险阈值 ' . $this->risk['max_disputes'];
            }
        }
        return $reasons;
    }

    private function numericOrNull(array $metrics, string $key): ?float
    {
        if (!array_key_exists($key, $metrics) || $metrics[$key] === null || $metrics[$key] === '') {
            return null;
        }
        $value = $metrics[$key];
        if (is_bool($value) || !is_numeric($value)) {
            throw new InvalidArgumentException('指标 ' . $key . ' 必须为数值');
        }
        return (float) $value;
    }

    private function numericValue(mixed $value, string $name): float
    {
        if (is_bool($value) || !is_numeric($value)) {
            throw new InvalidArgumentException($name . ' 必须为数值');
        }
        return (float) $value;
    }

    private function nonNegative(mixed $value, string $name): float
    {
        $number = $this->numericValue($value, $name);
        if ($number < 0) {
            throw new InvalidArgumentException($name . ' 不能为负');
        }
        return $number;
    }

    private function positive(mixed $value, string $name): float
    {
        $number = $this->numericValue($value, $name);
        if ($number <= 0) {
            throw new InvalidArgumentException($name . ' 必须大于 0');
        }
        return $number;
    }

    private function assertDate(string $value, string $name): void
    {
        if ($value === '' || strtotime($value) === false) {
            throw new InvalidArgumentException($name . ' 不是合法日期：' . $value);
        }
    }

    private function clamp(float $value, float $min, float $max): float
    {
        return max($min, min($max, $value));
    }

    private function plain(float $value): string
    {
        return number_format($value, 2, '.', '');
    }
}
