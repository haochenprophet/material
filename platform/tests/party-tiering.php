<?php
declare(strict_types=1);

/**
 * 买家/卖家分层与权益测试（纯内存，无数据库）。
 * 用法：php material/platform/tests/party-tiering.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo 'CLI only';
    exit(1);
}

require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function check(string $name, bool $cond, string $detail = ''): void
{
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "  PASS  {$name}" . PHP_EOL;
    } else {
        $fail++;
        echo "  FAIL  {$name}" . ($detail !== '' ? "  ({$detail})" : '') . PHP_EOL;
    }
}
function near(float $a, float $b, float $eps = 0.001): bool
{
    return abs($a - $b) <= $eps;
}
function throws(callable $fn): bool
{
    try {
        $fn();
        return false;
    } catch (Throwable) {
        return true;
    }
}

echo '格物致知 party-tiering tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

$tiering = new PartyTiering();
$now = '2026-11-25 10:00:00';

// ---- 等级定义与分数线边界 ----
$levels = $tiering->levels();
check('等级定义 5 级且按分数线降序', count($levels) === 5 && array_keys($levels) === ['S', 'A', 'B', 'C', 'D']);
check(
    '升级线边界（90/75/60/45/0）',
    $tiering->tierForScore(90.0) === 'S'
    && $tiering->tierForScore(89.99) === 'A'
    && $tiering->tierForScore(75.0) === 'A'
    && $tiering->tierForScore(74.99) === 'B'
    && $tiering->tierForScore(60.0) === 'B'
    && $tiering->tierForScore(45.0) === 'C'
    && $tiering->tierForScore(44.99) === 'D'
    && $tiering->tierForScore(0.0) === 'D'
);

// ---- RFM/交易额/订单数/信用分评分 ----
$base = [
    'recency_days' => 10,
    'frequency_90d' => 10,
    'monetary_180d' => 500000,
    'order_count' => 100,
    'credit_score' => 80,
];
$buyerScore = $tiering->score($base, 'buyer');
$sellerScore = $tiering->score($base, 'seller');
check(
    '买家评分 67.11 分',
    near($buyerScore['score'], 67.11) && near($buyerScore['components']['credit'], 80.0),
    'score=' . $buyerScore['score']
);
check(
    '买卖家权重组不同（59.67 vs 67.11）',
    near($sellerScore['score'], 59.67) && $buyerScore['score'] !== $sellerScore['score'],
    'seller=' . $sellerScore['score']
);

$initial = $tiering->assess(['party_id' => 'P1', 'role' => 'buyer', 'metrics' => $base], ['now' => $now]);
check(
    '首次分层：初始 B 级',
    $initial['direction'] === 'initial' && $initial['tier']['key'] === 'B' && $initial['previous_tier'] === null
);
check(
    '结构化输出含等级/权益/原因',
    isset($initial['tier']['key'], $initial['tier']['label'], $initial['tier']['rank'])
    && isset($initial['benefits']['commission']['effective_rate'], $initial['benefits']['credit_term']['days'])
    && is_array($initial['reasons']) && $initial['reasons'] !== []
);

// ---- 升级缓冲（边界） ----
$m75 = ['recency_days' => 45, 'frequency_90d' => 15, 'monetary_180d' => 750000, 'order_count' => 375, 'credit_score' => 75];
$r = $tiering->assess(['role' => 'seller', 'metrics' => $m75], ['now' => $now, 'current_tier' => 'C']);
check('得分正好 75 未过升级缓冲，维持 C', $r['direction'] === 'hold' && $r['tier']['key'] === 'C' && near($r['score'], 75.0));

$m78 = ['recency_days' => 39.6, 'frequency_90d' => 15.6, 'monetary_180d' => 780000, 'order_count' => 390, 'credit_score' => 78];
$r = $tiering->assess(['role' => 'seller', 'metrics' => $m78], ['now' => $now, 'current_tier' => 'C']);
check(
    '得分 78 达到升级线，升至 A',
    $r['direction'] === 'upgrade' && $r['tier']['key'] === 'A'
    && $r['next_context']['last_upgrade_at'] === $now
    && $r['next_context']['protection_until'] === '2027-01-24 10:00:00'
);

// ---- 降级缓冲（边界） ----
$m56 = ['recency_days' => 79.2, 'frequency_90d' => 11.2, 'monetary_180d' => 560000, 'order_count' => 280, 'credit_score' => 56];
$r = $tiering->assess(['role' => 'seller', 'metrics' => $m56], ['now' => $now, 'current_tier' => 'B']);
check('得分 56 未跌破降级缓冲，维持 B', $r['direction'] === 'hold' && $r['tier']['key'] === 'B');

$m55 = ['recency_days' => 81, 'frequency_90d' => 11, 'monetary_180d' => 550000, 'order_count' => 275, 'credit_score' => 55];
$r = $tiering->assess(['role' => 'seller', 'metrics' => $m55], ['now' => $now, 'current_tier' => 'B']);
check('得分 55 恰在缓冲边界，维持 B', $r['direction'] === 'hold' && $r['tier']['key'] === 'B');

$m54 = ['recency_days' => 82.8, 'frequency_90d' => 10.8, 'monetary_180d' => 540000, 'order_count' => 270, 'credit_score' => 54];
$r = $tiering->assess(['role' => 'seller', 'metrics' => $m54], ['now' => $now, 'current_tier' => 'B']);
check('得分 54 跌破降级缓冲，降至 C', $r['direction'] === 'downgrade' && $r['tier']['key'] === 'C');

// ---- 保护期 ----
$m44 = ['recency_days' => 100.8, 'frequency_90d' => 8.8, 'monetary_180d' => 440000, 'order_count' => 220, 'credit_score' => 44];
$r = $tiering->assess(
    ['role' => 'seller', 'metrics' => $m44],
    ['now' => '2026-11-25 12:00:00', 'current_tier' => 'B', 'last_upgrade_at' => '2026-11-01']
);
check(
    '保护期内阻断降级，维持 B',
    $r['direction'] === 'hold' && $r['tier']['key'] === 'B'
    && $r['protected'] === true && $r['protection']['active'] === true
    && $r['protection']['until'] === '2026-12-01 00:00:00' && $r['protection']['days_left'] === 6
);

$r = $tiering->assess(
    ['role' => 'seller', 'metrics' => $m44],
    ['now' => '2026-11-25 12:00:00', 'current_tier' => 'B', 'last_upgrade_at' => '2026-10-01']
);
check(
    '保护期结束后正常降级至 D',
    $r['direction'] === 'downgrade' && $r['tier']['key'] === 'D' && $r['protection']['active'] === false
);

// ---- 风险强制降级（跳过保护期） ----
$mHigh = ['recency_days' => 0, 'frequency_90d' => 40, 'monetary_180d' => 2000000, 'order_count' => 1500, 'credit_score' => 96];
$r = $tiering->assess(
    ['role' => 'seller', 'metrics' => array_merge($mHigh, ['dispute_count' => 5])],
    ['now' => '2026-11-25 12:00:00', 'current_tier' => 'A', 'last_upgrade_at' => '2026-11-20']
);
check(
    '风险指标触发强制降 D 并跳过保护期',
    $r['direction'] === 'downgrade' && $r['tier']['key'] === 'D'
    && $r['forced'] === true && $r['protection']['active'] === true
    && in_array(true, array_map(static fn ($s) => str_contains($s, '强制降级'), $r['reasons']), true)
);

// ---- 权益计算 ----
$s = $tiering->benefits('S', ['gross' => 1000, 'base_commission_rate' => 0.10, 'base_service_fee_rate' => 0.02]);
check(
    'S 级佣金 8 折（0.10→0.08）',
    near($s['commission']['effective_rate'], 0.08) && near($s['commission']['saving'], 20.0)
);
check(
    'S 级服务费全免 + 流量 1.5 倍 + 账期 60 天',
    near($s['service_fee']['effective_rate'], 0.0) && near($s['service_fee']['saving'], 20.0)
    && near($s['traffic']['weight'], 1.5) && $s['credit_term']['days'] === 60
    && near($s['fee_saving_total'], 40.0)
);

$a = $tiering->benefits('A', ['gross' => 1000, 'base_commission_rate' => 0.10, 'base_service_fee_rate' => 0.02, 'base_credit_term_days' => 30]);
check(
    'A 级佣金/服务费各减半，账期 30→45 天',
    near($a['commission']['effective_rate'], 0.085) && near($a['service_fee']['effective_rate'], 0.01)
    && near($a['fee_saving_total'], 25.0) && $a['credit_term']['days'] === 45 && $a['credit_term']['extension_days'] === 15
);

$d = $tiering->benefits('D', ['gross' => 1000]);
check(
    'D 级无权益',
    near($d['fee_saving_total'], 0.0) && near($d['traffic']['weight'], 1.0)
    && $d['credit_term']['days'] === 0 && near($d['commission']['saving'], 0.0)
);

// ---- 信用分缺失兜底 ----
$noCredit = ['recency_days' => 0, 'frequency_90d' => 40, 'monetary_180d' => 2000000, 'order_count' => 1500];
$sc = $tiering->score($noCredit, 'seller');
check(
    '信用分缺失按中性 50 计',
    near($sc['score'], 87.5) && near($sc['components']['credit'], 50.0) && $sc['credit_missing'] === true
    && in_array(true, array_map(static fn ($s) => str_contains($s, '信用分缺失'), $sc['reasons']), true)
);

// ---- 审计记录 ----
$ledger = new PartyTiering();
$first = $ledger->apply(['party_id' => 'P2', 'role' => 'seller', 'metrics' => $mHigh], ['now' => '2026-11-01 09:00:00']);
check(
    '首次分层写审计：initial / null→S',
    $first['audit'] !== null && $first['audit']['direction'] === 'initial'
    && $first['audit']['from_tier'] === null && $first['audit']['to_tier'] === 'S'
    && $first['audit']['rule_version'] === PartyTiering::RULE_VERSION
    && count($ledger->auditLog()) === 1
);

$second = $ledger->apply(['party_id' => 'P2', 'role' => 'seller', 'metrics' => $m78], ['now' => '2026-12-01 09:00:00', 'current_tier' => 'B']);
check(
    '升级写审计：B→A',
    $second['direction'] === 'upgrade' && $second['audit'] !== null
    && $second['audit']['from_tier'] === 'B' && $second['audit']['to_tier'] === 'A'
    && $second['audit']['id'] === 2 && count($ledger->auditLog()) === 2
);

$third = $ledger->apply(['party_id' => 'P2', 'role' => 'seller', 'metrics' => $m78], ['now' => '2026-12-02 09:00:00', 'current_tier' => 'A']);
check(
    'hold 不写审计',
    $third['direction'] === 'hold' && $third['audit'] === null
    && count($ledger->auditLog()) === 2 && $ledger->lastAudit()['id'] === 2
);

// ---- 非法输入 ----
check('非法角色拒绝', throws(static fn () => $tiering->score($base, 'admin')));
check('未知当前等级拒绝', throws(static fn () => $tiering->assess(['role' => 'seller', 'metrics' => $base], ['current_tier' => 'Z'])));
check('信用分越界拒绝', throws(static fn () => $tiering->score(array_merge($base, ['credit_score' => 101]), 'seller')));
check('非法日期拒绝', throws(static fn () => $tiering->assess(['role' => 'seller', 'metrics' => $base], ['now' => 'not-a-date'])));
check('非法费率拒绝', throws(static fn () => $tiering->benefits('A', ['base_commission_rate' => 1.5])));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail > 0 ? 1 : 0);
