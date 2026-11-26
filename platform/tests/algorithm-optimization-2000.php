<?php
declare(strict_types=1);

/**
 * 算法优化 2000 条测试（纯内存，无数据库）。
 * 用法：php material/platform/tests/algorithm-optimization-2000.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo 'CLI only';
    exit(1);
}

require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function algo_check(string $name, bool $cond, string $detail = ''): void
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

$engine = new AlgorithmOptimization2000();
$all = $engine->all();
$summary = $engine->summary();

algo_check('总数为 2000', count($all) === 2000, (string) count($all));
algo_check('summary.total=2000', (int) $summary['total'] === 2000);
algo_check('10 个域', count($summary['by_domain']) === 10);
algo_check('每域 200 条', count(array_filter($summary['by_domain'], static fn(int $n): bool => $n === 200)) === 10);
algo_check('100 个场景', (int) $summary['scenarios'] === 100);
algo_check('20 个杠杆', (int) $summary['levers'] === 20);
algo_check('优先级合计 2000', array_sum($summary['by_priority']) === 2000);

$ids = array_column($all, 'id');
algo_check('ID 唯一', count(array_unique($ids)) === 2000, (string) count(array_unique($ids)));
$idPattern = '/^(REC|SRCH|STORE|SELLER|BUYER|ENT|CAT|INT|TRADE|ECO)-\d{4}$/';
$badIds = array_filter($ids, static fn(string $id): bool => preg_match($idPattern, $id) !== 1);
algo_check('ID 格式正确', $badIds === [], implode(',', array_slice($badIds, 0, 3)));

$entities = array_values(array_unique(array_column($all, 'entity')));
sort($entities);
$expectedEntities = ['bom', 'buyer', 'category', 'enterprise', 'material', 'platform', 'seller', 'store'];
algo_check('覆盖 8 类对象', $entities === $expectedEntities, implode(',', $entities));

$levers = array_values(array_unique(array_column($all, 'lever')));
algo_check('20 个杠杆全覆盖', count($levers) === 20, (string) count($levers));
$ops = array_values(array_unique(array_column($all, 'op')));
algo_check('20 个算子全覆盖', count($ops) === 20, (string) count($ops));
$leverCounts = array_count_values(array_column($all, 'lever'));
algo_check('每个杠杆 100 条', count(array_filter($leverCounts, static fn(int $n): bool => $n === 100)) === 20);
$domainLabels = [];
foreach ($all as $rule) {
    $domainLabels[$rule['domain']][$rule['lever_label']] = true;
}
$focusOk = count($domainLabels) === 10;
foreach ($domainLabels as $labels) {
    if (count($labels) !== 20) {
        $focusOk = false;
    }
}
algo_check('每域 20 个专用动作', $focusOk, (string) count($domainLabels));

$required = ['id', 'domain', 'entity', 'segment', 'scenario', 'action', 'formula', 'metric', 'guardrail', 'op', 'priority', 'hook', 'condition'];
$missing = 0;
foreach ($all as $rule) {
    foreach ($required as $key) {
        if (!isset($rule[$key]) || trim((string) $rule[$key]) === '') {
            $missing++;
            break;
        }
    }
}
algo_check('必填字段完整', $missing === 0, (string) $missing);

$badPriority = array_filter($all, static fn(array $r): bool => !in_array($r['priority'], ['P0', 'P1', 'P2'], true));
algo_check('优先级合法', $badPriority === []);
algo_check('P0/P1/P2 均非空', ($summary['by_priority']['P0'] ?? 0) > 0 && ($summary['by_priority']['P1'] ?? 0) > 0 && ($summary['by_priority']['P2'] ?? 0) > 0);

$scenarios = $engine->scenarios();
algo_check('场景 100 个且信号 4+2', count($scenarios) === 100 && count(array_filter($scenarios, static fn(array $s): bool => count($s['signals']) === 4 && count($s['penalties']) === 2)) === 100);

$first = $all[0]['id'];
$last = $all[1999]['id'];
algo_check('确定性输出', $engine->all()[0]['id'] === $first && $engine->all()[1999]['id'] === $last);
algo_check('首条 REC-0001', $first === 'REC-0001', $first);
algo_check('末条 ECO-0200', $last === 'ECO-0200', $last);

$context = [
    'entity_type' => 'material',
    'segment' => '新买家',
    'signals' => ['类目热度' => 0.9, '价格带匹配' => 0.8, '交期匹配' => 0.7, '认证等级' => 0.6],
    'limit' => 5,
];
$top = $engine->evaluate($context);
algo_check('评估返回 limit 条', count($top) === 5, (string) count($top));
algo_check('评估结果匹配对象', count(array_filter($top, static fn(array $r): bool => $r['entity'] === 'material')) === 5);
$sorted = true;
for ($i = 1; $i < count($top); $i++) {
    if ($top[$i - 1]['score'] < $top[$i]['score']) {
        $sorted = false;
    }
}
algo_check('评估结果按分排序', $sorted);
algo_check('评估分数在 0–1', count(array_filter($top, static fn(array $r): bool => $r['score'] >= 0 && $r['score'] <= 1)) === 5);

$highValue = $engine->evaluate(['entity_type' => 'material', 'segment' => '高价值买家', 'signals' => ['GMV 贡献' => 0.9, '毛利贡献' => 0.8], 'limit' => 3]);
algo_check('不同分层结果不同', ($top[0]['id'] ?? '') !== ($highValue[0]['id'] ?? ''), ($top[0]['id'] ?? '') . ' vs ' . ($highValue[0]['id'] ?? ''));

$executeFailures = [];
foreach ($all as $rule) {
    try {
        $result = $engine->execute($rule, $context + ['history_count' => 1, 'inactive_days' => 45, 'tier' => 'A', 'risk' => 0.2, 'price' => 95, 'p50' => 100, 'stock_ok' => 0.9, 'lead_score' => 0.8, 'moq_match' => 0.9, 'cert' => 0.9, 'credit' => 0.8, 'qc' => 0.7, 'refund' => 0.1, 'params_completeness' => 0.8, 'images_completeness' => 0.7, 'docs_completeness' => 0.6, 'reviews_completeness' => 0.7, 'user_id' => 'u-1', 'user_vector' => ['a' => 1.0, 'b' => 0.5], 'item_vector' => ['a' => 0.8, 'b' => 0.4]]);
        if (($result['executable'] ?? false) !== true || $result['value'] < 0 || $result['value'] > 1 || $result['effect'] === []) {
            $executeFailures[] = $rule['id'];
        }
    } catch (Throwable $e) {
        $executeFailures[] = $rule['id'] . ':' . $e->getMessage();
    }
}
algo_check('2000 条全部可执行', $executeFailures === [], implode(',', array_slice($executeFailures, 0, 3)));

$opEffect = [];
foreach ($ops as $op) {
    $sample = null;
    foreach ($all as $rule) {
        if ($rule['op'] === $op) {
            $sample = $rule;
            break;
        }
    }
    if ($sample === null) {
        continue;
    }
    $result = $engine->execute($sample, $context + ['price' => 90, 'p50' => 100, 'tier' => 'S', 'user_id' => 'u-1']);
    $opEffect[$op] = $result['effect'] !== [];
}
algo_check('每个算子有结构化效果', count(array_filter($opEffect)) === 20, (string) count(array_filter($opEffect)));

$guard = $engine->find('REC-0001');
$guardRule = $guard;
$guardRule['op'] = 'guardrail';
$blocked = $engine->execute($guardRule, ['p1' => 0.95, 'p2' => 0.9, 'signals' => []]);
algo_check('护栏可拦截', ($blocked['effect']['blocked'] ?? false) === true);

$segment = $engine->find('REC-0001');
$segment['op'] = 'segment';
$s = $engine->execute($segment, ['tier' => 'S']);
$d = $engine->execute($segment, ['tier' => 'D']);
algo_check('分层权益 S>D', $s['effect']['tier_weight'] > $d['effect']['tier_weight']);

$experiment = $engine->find('REC-0001');
$experiment['op'] = 'experiment';
$e1 = $engine->execute($experiment, ['user_id' => 'u-42']);
$e2 = $engine->execute($experiment, ['user_id' => 'u-42']);
algo_check('实验分流确定', $e1['effect']['variant'] === $e2['effect']['variant']);

$unknown = $engine->find('REC-0001');
$unknown['op'] = 'not-exists';
$throws = false;
try {
    $engine->execute($unknown, []);
} catch (Throwable) {
    $throws = true;
}
algo_check('未知算子拒绝', $throws);

$storeRules = $engine->filter(['domain' => '店铺管理']);
algo_check('域过滤可用', count($storeRules) === 200, (string) count($storeRules));
algo_check('find 已知 ID', $engine->find('STORE-0001') !== null);
algo_check('find 未知 ID 返回 null', $engine->find('NOPE-9999') === null);

$segNew = $engine->segmentUser(['recency_days' => 2, 'frequency_90d' => 0, 'monetary_180d' => 0, 'order_count' => 0, 'credit_score' => 50]);
algo_check('新用户分层=新注册', $segNew['segment'] === '新注册', $segNew['segment']);
algo_check('分层返回规则', count($segNew['recommended_rules']) > 0);
$segHigh = $engine->segmentUser(['recency_days' => 3, 'frequency_90d' => 20, 'monetary_180d' => 500000, 'order_count' => 100, 'credit_score' => 90]);
algo_check('高价值用户分层=高价值', $segHigh['segment'] === '高价值', $segHigh['segment']);
algo_check('高价值 RFM 更高', $segHigh['rfm'] > $segNew['rfm']);

$storeHi = $engine->storeScore(['quality' => 0.95, 'logistics' => 0.9, 'service' => 0.9, 'price' => 0.8, 'compliance' => 0.95]);
$storeLo = $engine->storeScore(['quality' => 0.3, 'logistics' => 0.4, 'service' => 0.3, 'price' => 0.5, 'compliance' => 0.2, 'refund_rate' => 0.3]);
algo_check('高分店分数更高', $storeHi['score'] > $storeLo['score'], $storeHi['score'] . ' vs ' . $storeLo['score']);
algo_check('低分店有风险标记', in_array('合规风险', $storeLo['flags'], true) && in_array('高退款', $storeLo['flags'], true));

$ranked = $engine->rankCandidates([
    ['id' => 'm1', 'score' => 0.6, 'signals' => ['类目热度' => 0.95, '价格带匹配' => 0.9, '交期匹配' => 0.9, '认证等级' => 0.9]],
    ['id' => 'm2', 'score' => 0.6, 'signals' => ['类目热度' => 0.1, '价格带匹配' => 0.2, '交期匹配' => 0.1, '认证等级' => 0.2]],
], ['entity_type' => 'material', 'segment' => '新买家']);
algo_check('候选排序返回 2 条', count($ranked) === 2, (string) count($ranked));
algo_check('候选按最终分排序', ($ranked[0]['final_score'] ?? 0) >= ($ranked[1]['final_score'] ?? 0));
algo_check('候选附带执行规则', count($ranked[0]['applied_rules'] ?? []) > 0);

$markdown = $engine->renderMarkdown();
algo_check('Markdown 非空', strlen($markdown) > 100000, (string) strlen($markdown));
preg_match_all('/^\| (?:REC|SRCH|STORE|SELLER|BUYER|ENT|CAT|INT|TRADE|ECO)-\d{4} \|/m', $markdown, $rows);
algo_check('Markdown 含 2000 行', count($rows[0]) === 2000, (string) count($rows[0]));
algo_check('Markdown 含所有域', count(array_filter(['推荐算法', '搜索排序', '店铺管理', '卖家/商家运营', '买家/用户分层', '企业采购', '类目管理', '互动/内容', '价格/库存/交易', '生态/风控/指标'], static fn(string $label): bool => mb_stripos($markdown, $label) !== false)) === 10);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
