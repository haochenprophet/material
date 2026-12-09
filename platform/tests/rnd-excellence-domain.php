<?php
declare(strict_types=1);

/**
 * 研发卓越 · 五透镜领域引擎测试（纯数组，无 IO）。
 * 用法：php material/platform/tests/rnd-excellence-domain.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo 'CLI only';
    exit(1);
}

require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;

function tp_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo '  PASS  ' . $label . PHP_EOL;
    } else {
        $fail++;
        echo '  FAIL  ' . $label . PHP_EOL;
    }
}

/** @param callable():mixed $fn */
function tp_throws(callable $fn, string $class, string $needle = ''): bool
{
    try {
        $fn();
    } catch (Throwable $e) {
        return $e instanceof $class && ($needle === '' || str_contains($e->getMessage(), $needle));
    }
    return false;
}

/**
 * 深度合并（关联数组递归，list 替换）。
 *
 * @param array<string, mixed> $base
 * @param array<string, mixed> ...$overrides
 * @return array<string, mixed>
 */
function ex_merge(array $base, array ...$overrides): array
{
    foreach ($overrides as $override) {
        foreach ($override as $key => $value) {
            if (is_array($value) && isset($base[$key]) && is_array($base[$key])
                && !array_is_list($value) && !array_is_list($base[$key])) {
                $base[$key] = ex_merge($base[$key], $value);
            } else {
                $base[$key] = $value;
            }
        }
    }
    return $base;
}

/**
 * @param array<string, mixed> $patch
 * @return array<string, mixed>
 */
function ex_program(string $id, array $patch = []): array
{
    return ex_merge([
        'id' => $id,
        'program_no' => 'RDP-XL-' . $id,
        'name' => '卓越测试程序 ' . $id,
        'industry' => 'laptop',
        'status' => 'active',
        'current_phase' => 'dvt',
    ], $patch);
}

/**
 * 一份「卓越」评估基线（100 分）。
 *
 * @param array<string, mixed> $patch
 * @return array<string, mixed>
 */
function ex_assessment(string $programId, array $patch = []): array
{
    $assessment = ex_merge([
        'program_id' => $programId,
        'vision' => [
            'user' => '专业设计师',
            'pain' => '纸质流程低效',
            'north_star' => '一键生成可交付原型',
            'not_doing' => '不做通用 IDE',
            'mission' => '让研发专注创造',
            'success_metric' => 'NPS ≥ 60',
            'dri' => '张三',
        ],
        'team' => ['size' => 8, 'a_players' => 6, 'key_roles' => ['PM', 'EE', 'ME'], 'committee_risk' => false],
        'craft' => ['simplicity' => 4, 'design' => 4, 'integration' => 4, 'quality' => 4, 'experience' => 4],
        'demo' => [
            'evidence_type' => 'prototype',
            'evidence_ref' => 'proto-v1.zip',
            'reviewed_at' => '2026-11-20',
            'executives' => ['CEO', 'CTO'],
        ],
        'ship' => [
            'milestone_committed' => '2026-12-31',
            'milestone_actual' => null,
            'delay_reason' => '',
            'tradeoffs' => [],
        ],
        'review' => [
            'cadence' => 'weekly',
            'last_review' => '2026-11-25',
            'next_review' => '2026-12-10',
            'attendees' => ['CEO', 'CTO'],
        ],
        'secrecy' => 'confidential',
        'redlines' => [],
        'dri_scopes' => [
            'stage' => '张三',
            'checks' => '李四',
            'tasks' => '王五',
            'risks' => '赵六',
            'decisions' => '钱七',
        ],
    ], $patch);
    if (!array_key_exists('claims', $patch)) {
        $assessment['claims'] = [[
            'id' => 'CL-' . $programId,
            'claim' => '续航 20 小时',
            'evidence' => 'test-report.pdf',
            'verified' => true,
        ]];
    }
    return $assessment;
}

/**
 * @param list<array<string, mixed>> $programs
 * @param list<array<string, mixed>> $assessments
 * @param list<array<string, mixed>> $focus
 * @param list<array<string, mixed>> $reviews
 * @param list<array<string, mixed>> $claims
 * @param list<array<string, mixed>> $events
 * @return array<string, mixed>
 */
function ex_input(
    array $programs,
    array $assessments = [],
    array $focus = [],
    array $reviews = [],
    array $claims = [],
    array $events = [],
    int|string|null $wipLimit = null
): array {
    $input = [
        'programs' => $programs,
        'assessments' => $assessments,
        'focus_items' => $focus,
        'reviews' => $reviews,
        'claims' => $claims,
        'events' => $events,
    ];
    if ($wipLimit !== null) {
        $input['wip_limit'] = $wipLimit;
    }
    return $input;
}

$now = '2026-12-07 10:00:00';

function ex_engine(array $programs, array $assessments = [], array $focus = [], array $reviews = [], array $claims = [], array $events = [], int|string|null $wipLimit = null, string $nowValue = '2026-12-07 10:00:00'): RndExcellenceEngine
{
    return new RndExcellenceEngine(ex_input($programs, $assessments, $focus, $reviews, $claims, $events, $wipLimit), $nowValue);
}

$perfectEngine = ex_engine([ex_program('1')], [ex_assessment('1')]);

echo '研发卓越 · 五透镜领域引擎 tests · v' . APP_VERSION . PHP_EOL;
echo '固定时间: ' . $now . PHP_EOL . PHP_EOL;

// ① 理念与五透镜 -------------------------------------------------------------
echo '① 24 理念 / 五透镜映射' . PHP_EOL;
$principles = $perfectEngine->principles();
tp_check('principles() 返回 24 条理念', count($principles) === 24);
$codes = array_column($principles, 'code');
tp_check('PI-01~PI-24 编码完整且唯一', $codes === array_map(
    static fn (int $i): string => 'PI-' . str_pad((string) $i, 2, '0', STR_PAD_LEFT),
    range(1, 24)
));
$principleLensCount = ['focus' => 0, 'craft' => 0, 'ownership' => 0, 'accountability' => 0, 'ship' => 0];
foreach ($principles as $principle) {
    $principleLensCount[$principle['lens']]++;
}
tp_check('五透镜理念分布（5/5/3/6/5）', $principleLensCount === [
    'focus' => 5, 'craft' => 5, 'ownership' => 3, 'accountability' => 6, 'ship' => 5,
]);
tp_check('理念含透镜标签与核心问题', $principles[0]['lens'] === 'focus'
    && $principles[0]['lens_label'] === '专注 Focus'
    && str_contains($principles[0]['question'], '最重要'));
tp_check('LENSES 常量与映射一致', RndExcellenceEngine::LENSES === ['focus', 'craft', 'ownership', 'accountability', 'ship']
    && array_keys(RndExcellenceEngine::LENS_LABELS) === RndExcellenceEngine::LENSES
    && array_keys(RndExcellenceEngine::LENS_PRINCIPLES) === RndExcellenceEngine::LENSES);
$lenses = $perfectEngine->lenses();
tp_check('lenses() 返回五透镜元数据', count($lenses) === 5
    && $lenses[0]['code'] === 'focus'
    && count($lenses[0]['principles']) === 5
    && $lenses[2]['principles'] === ['PI-02', 'PI-16', 'PI-17']);
tp_check('理念修改不影响引擎内部数据', (static function () use ($perfectEngine): bool {
    $rows = $perfectEngine->principles();
    $rows[0]['title'] = '被修改';
    return $perfectEngine->principles()[0]['title'] !== '被修改';
})());

// ①b 24 PI 机制化度量与覆盖 ------------------------------------------------
echo '①b 24 PI 机制化度量 principleCoverage' . PHP_EOL;
tp_check('PRINCIPLE_MEASURES 覆盖 24 PI', count(RndExcellenceEngine::PRINCIPLE_MEASURES) === 24
    && array_keys(RndExcellenceEngine::PRINCIPLE_MEASURES) === array_column(RndExcellenceEngine::PRINCIPLES, 'code'));
$measureValid = true;
$manualCount = 0;
foreach (RndExcellenceEngine::PRINCIPLE_MEASURES as $measure) {
    if (trim((string) ($measure['question'] ?? '')) === ''
        || trim((string) ($measure['measure'] ?? '')) === ''
        || trim((string) ($measure['rule'] ?? '')) === ''
        || !is_bool($measure['auto'] ?? null)) {
        $measureValid = false;
    }
    if (($measure['auto'] ?? true) === false) {
        $manualCount++;
    }
}
tp_check('24 PI 均有 question/measure/rule/auto', $measureValid);
tp_check('manual 理念恰 5 条（PI-09/15/20/23/24）', $manualCount === 5
    && RndExcellenceEngine::PRINCIPLE_MEASURES['PI-09']['auto'] === false
    && RndExcellenceEngine::PRINCIPLE_MEASURES['PI-15']['auto'] === false
    && RndExcellenceEngine::PRINCIPLE_MEASURES['PI-20']['auto'] === false
    && RndExcellenceEngine::PRINCIPLE_MEASURES['PI-23']['auto'] === false
    && RndExcellenceEngine::PRINCIPLE_MEASURES['PI-24']['auto'] === false);
tp_check('principles() 合并 measure/auto/rule', $principles[0]['measure'] !== ''
    && $principles[0]['auto'] === true
    && $principles[0]['rule'] !== ''
    && $principles[0]['question'] !== $principles[1]['question']);
$coverage = $perfectEngine->principleCoverage('1');
tp_check('principleCoverage 返回 24 行且结构完整', count($coverage) === 24
    && array_keys($coverage[0]) === ['code', 'title', 'lens', 'question', 'measure', 'status', 'evidence']);
$coverageByCode = [];
$coverageStatusCount = ['covered' => 0, 'gap' => 0, 'manual' => 0];
$coverageStatusValid = true;
foreach ($coverage as $row) {
    $coverageByCode[$row['code']] = $row;
    if (!in_array($row['status'], ['covered', 'gap', 'manual'], true)) {
        $coverageStatusValid = false;
    } else {
        $coverageStatusCount[$row['status']]++;
    }
}
tp_check('覆盖三态合法且 manual=5', $coverageStatusValid
    && $coverageStatusCount['manual'] === 5
    && $coverageStatusCount['covered'] >= 4
    && $coverageStatusCount['gap'] >= 1);
tp_check('任务列出的 PI 在满分程序为 covered', $coverageByCode['PI-01']['status'] === 'covered'
    && $coverageByCode['PI-02']['status'] === 'covered'
    && $coverageByCode['PI-05']['status'] === 'covered'
    && $coverageByCode['PI-06']['status'] === 'covered'
    && $coverageByCode['PI-08']['status'] === 'covered'
    && $coverageByCode['PI-10']['status'] === 'covered'
    && $coverageByCode['PI-11']['status'] === 'covered'
    && $coverageByCode['PI-12']['status'] === 'covered'
    && $coverageByCode['PI-13']['status'] === 'covered'
    && $coverageByCode['PI-16']['status'] === 'covered'
    && $coverageByCode['PI-17']['status'] === 'covered');
tp_check('无 kill/defer 时 PI-21 标 gap', $coverageByCode['PI-21']['status'] === 'gap'
    && str_contains($coverageByCode['PI-21']['evidence'], 'kill/defer'));
tp_check('manual PI 明确标注不伪造覆盖', $coverageByCode['PI-09']['status'] === 'manual'
    && str_contains($coverageByCode['PI-09']['evidence'], '人工')
    && $coverageByCode['PI-24']['status'] === 'manual');
$gapEngine = ex_engine([ex_program('1')], [ex_assessment('1', [
    'vision' => ['dri' => '', 'mission' => ''],
    'craft' => ['integration' => 2],
    'demo' => ['evidence_type' => '', 'evidence_ref' => ''],
    'redlines' => ['包装缝隙超标'],
])]);
$gapCoverage = $gapEngine->principleCoverage('1');
$gapByCode = [];
$gapStatusCount = ['covered' => 0, 'gap' => 0, 'manual' => 0];
foreach ($gapCoverage as $row) {
    $gapByCode[$row['code']] = $row;
    $gapStatusCount[$row['status']]++;
}
tp_check('不满足字段自动判 gap', $gapByCode['PI-06']['status'] === 'gap'
    && $gapByCode['PI-08']['status'] === 'gap'
    && $gapByCode['PI-12']['status'] === 'gap'
    && $gapByCode['PI-02']['status'] === 'gap'
    && $gapByCode['PI-05']['status'] === 'gap'
    && $gapByCode['PI-19']['status'] === 'gap');
tp_check('gap 程序仍保留 covered/manual 三态', $gapStatusCount['covered'] >= 4
    && $gapStatusCount['gap'] >= 3
    && $gapStatusCount['manual'] === 5);
$focusCoverageEngine = ex_engine(
    [ex_program('1')],
    [ex_assessment('1')],
    [['id' => 'F1', 'program_id' => '1', 'action' => 'kill', 'reason' => '战略调整']]
);
$focusCoverage = $focusCoverageEngine->principleCoverage('1');
$focusPi21 = null;
foreach ($focusCoverage as $row) {
    if ($row['code'] === 'PI-21') {
        $focusPi21 = $row;
    }
}
tp_check('kill 记录使 PI-21 转 covered', $focusPi21 !== null && $focusPi21['status'] === 'covered');
$wipGapCoverage = ex_engine(
    [ex_program('1'), ex_program('2'), ex_program('3'), ex_program('4')],
    [ex_assessment('1')]
)->principleCoverage('1');
$wipGapRow = null;
foreach ($wipGapCoverage as $row) {
    if ($row['code'] === 'PI-01') {
        $wipGapRow = $row;
    }
}
tp_check('WIP 超限时 PI-01 标 gap', $wipGapRow !== null && $wipGapRow['status'] === 'gap');
$unassessedCoverageEngine = ex_engine([ex_program('1'), ex_program('2')], [ex_assessment('1')]);
$unassessedCoverage = $unassessedCoverageEngine->principleCoverage('2');
$unassessedStatusCount = ['covered' => 0, 'gap' => 0, 'manual' => 0];
foreach ($unassessedCoverage as $row) {
    $unassessedStatusCount[$row['status']]++;
}
tp_check('未评估程序自动 PI 全 gap、manual 保持', $unassessedStatusCount['covered'] === 0
    && $unassessedStatusCount['gap'] === 19
    && $unassessedStatusCount['manual'] === 5);
tp_check('principleCoverage 未知程序拒绝', tp_throws(
    static fn (): array => $perfectEngine->principleCoverage('404'),
    InvalidArgumentException::class,
    '程序不存在'
));

// ② 读取 ---------------------------------------------------------------------
echo '② 程序 / 评估 / 评分读取' . PHP_EOL;
tp_check('程序列表与读取', count($perfectEngine->programs()) === 1
    && $perfectEngine->program('1')['name'] === '卓越测试程序 1'
    && $perfectEngine->program('1')['industry_label'] === '笔记本电脑');
tp_check('未知程序读取拒绝', tp_throws(static fn (): array => $perfectEngine->program('404'), InvalidArgumentException::class, '程序不存在'));
$assessment = $perfectEngine->assessment('1');
tp_check('评估读取结构完整', $assessment['vision']['dri'] === '张三'
    && count($assessment['craft']) === 5
    && $assessment['demo']['evidence_type'] === 'prototype'
    && $assessment['review']['cadence'] === 'weekly'
    && $assessment['secrecy'] === 'confidential');
tp_check('未提交评估读取拒绝', tp_throws(
    static fn (): array => ex_engine([ex_program('9')])->assessment('9'),
    InvalidArgumentException::class,
    '卓越评估不存在'
));
$perfectScore = $perfectEngine->score('1');
tp_check('满分评估 100 分 excellent', $perfectScore['score'] === 100
    && $perfectScore['level'] === 'excellent'
    && $perfectScore['blockers'] === []
    && $perfectScore['warnings'] === []
    && $perfectScore['unassessed'] === false);
tp_check('五透镜分均 100', $perfectScore['lenses'] === [
    'focus' => 100, 'craft' => 100, 'ownership' => 100, 'accountability' => 100, 'ship' => 100,
]);
tp_check('评分包含 craft/DRI 明细', $perfectScore['craft_total'] === 80
    && $perfectScore['craft_dims']['simplicity'] === 4.0
    && $perfectScore['dri'] === '张三');
tp_check('未知程序评分拒绝', tp_throws(static fn (): array => $perfectEngine->score('404'), InvalidArgumentException::class, '程序不存在'));
$unassessedEngine = ex_engine([ex_program('1'), ex_program('2')], [ex_assessment('1')]);
$unassessedScore = $unassessedEngine->score('2');
tp_check('未评估程序可评分且标记 unassessed', $unassessedScore['unassessed'] === true
    && $unassessedScore['score'] === 40
    && $unassessedScore['level'] === 'risk'
    && $unassessedScore['dri_scope_coverage'] === 0
    && str_contains(implode('|', $unassessedScore['blockers']), 'unassessed'));

// ③ 阻断规则与评分 -----------------------------------------------------------
echo '③ 阻断规则 / 警告 / 评分边界' . PHP_EOL;
$driMissing = ex_engine([ex_program('1')], [ex_assessment('1', ['vision' => ['dri' => '']])])->score('1');
tp_check('DRI 缺失阻断（Accountability）', $driMissing['score'] === 90
    && $driMissing['lenses']['accountability'] === 90
    && str_contains(implode('|', $driMissing['blockers']), 'DRI'));
$visionMissing = ex_engine([ex_program('1')], [ex_assessment('1', ['vision' => ['mission' => '', 'not_doing' => '']])])->score('1');
tp_check('Vision 必填缺失阻断（Focus）', $visionMissing['score'] === 90
    && $visionMissing['lenses']['focus'] === 90
    && str_contains(implode('|', $visionMissing['blockers']), 'Vision Brief'));
$craftBoundary = ex_engine([ex_program('1')], [ex_assessment('1', ['craft' => [
    'simplicity' => 4, 'design' => 4, 'integration' => 4, 'quality' => 4, 'experience' => 4,
]])])->score('1');
tp_check('Craft 总分 80 为边界（不阻断）', $craftBoundary['score'] === 100 && $craftBoundary['blockers'] === []);
$craftLow = ex_engine([ex_program('1')], [ex_assessment('1', ['craft' => [
    'simplicity' => 4, 'design' => 4, 'integration' => 4, 'quality' => 4, 'experience' => 3,
]])])->score('1');
tp_check('Craft 总分 76 阻断（Craft）', $craftLow['score'] === 90
    && $craftLow['blockers'] !== []
    && str_contains(implode('|', $craftLow['blockers']), 'Craft 总分 76')
    && str_contains(implode('|', $craftLow['blockers']), '低于阈值 80'));
$craftDimension = ex_engine([ex_program('1')], [ex_assessment('1', ['craft' => [
    'simplicity' => 4, 'design' => 4, 'integration' => 4, 'quality' => 4, 'experience' => 2,
]])])->score('1');
tp_check('Craft 维度低于 3 阻断（双阻断）', $craftDimension['score'] === 80
    && count($craftDimension['blockers']) === 2
    && str_contains(implode('|', $craftDimension['blockers']), '维度低于 3'));
$redlineScore = ex_engine([ex_program('1')], [ex_assessment('1', ['redlines' => ['跌落测试未通过']])])->score('1');
tp_check('质量红线未关闭阻断', $redlineScore['score'] === 90
    && $redlineScore['lenses']['craft'] === 90
    && str_contains(implode('|', $redlineScore['blockers']), '红线'));
$demoMissing = ex_engine([ex_program('1')], [ex_assessment('1', ['demo' => [
    'evidence_type' => '', 'evidence_ref' => '',
]])])->score('1');
tp_check('Demo 证据缺失阻断（Ship）', $demoMissing['score'] === 90
    && $demoMissing['lenses']['ship'] === 90
    && str_contains(implode('|', $demoMissing['blockers']), 'Demo'));
$demoRefMissing = ex_engine([ex_program('1')], [ex_assessment('1', ['demo' => ['evidence_ref' => '']])])->score('1');
tp_check('Demo evidence_ref 缺失阻断', $demoRefMissing['score'] === 90 && $demoRefMissing['blockers'] !== []);
$claimUnverified = ex_engine([ex_program('1')], [ex_assessment('1', ['claims' => [
    ['id' => 'CL-9', 'claim' => '零故障', 'evidence' => 'log.txt', 'verified' => false],
]])])->score('1');
tp_check('Claim 未验证阻断（Ownership，单阻断）', $claimUnverified['score'] === 90
    && $claimUnverified['lenses']['ownership'] === 90
    && count($claimUnverified['blockers']) === 1
    && str_contains(implode('|', $claimUnverified['blockers']), '未验证'));
$claimNoEvidence = ex_engine([ex_program('1')], [ex_assessment('1', ['claims' => [
    ['id' => 'CL-9', 'claim' => '零故障', 'evidence' => '', 'verified' => true],
]])])->score('1');
tp_check('Claim 缺证据阻断', $claimNoEvidence['score'] === 90
    && str_contains(implode('|', $claimNoEvidence['blockers']), '缺少证据'));
$claimBoth = ex_engine([ex_program('1')], [ex_assessment('1', ['claims' => [
    ['id' => 'CL-9', 'claim' => '零故障', 'evidence' => '', 'verified' => false],
]])])->score('1');
tp_check('Claim 缺证据且未验证双阻断', $claimBoth['score'] === 80 && count($claimBoth['blockers']) === 2);
$committee = ex_engine([ex_program('1')], [ex_assessment('1', ['team' => ['committee_risk' => true]])])->score('1');
tp_check('委员会风险 warning（不阻断）', $committee['score'] === 95
    && $committee['blockers'] === []
    && $committee['lenses']['accountability'] === 95
    && str_contains(implode('|', $committee['warnings']), '委员会'));
$delaySnapshot = ex_assessment('1', ['ship' => [
    'milestone_committed' => '2026-01-01',
    'milestone_actual' => null,
    'delay_reason' => '',
]]);
$delayed = ex_engine([ex_program('1')], [$delaySnapshot])->score('1');
tp_check('延期无理由 warning（Ship）', $delayed['score'] === 95
    && $delayed['lenses']['ship'] === 95
    && str_contains(implode('|', $delayed['warnings']), '延期'));
$delayWithReason = ex_assessment('1', ['ship' => [
    'milestone_committed' => '2026-01-01',
    'milestone_actual' => null,
    'delay_reason' => '供应链缺料',
]]);
tp_check('延期有理由不扣分', ex_engine([ex_program('1')], [$delayWithReason])->score('1')['score'] === 100);
$strongEngine = ex_engine([ex_program('1')], [ex_assessment('1', [
    'vision' => ['dri' => ''],
    'team' => ['committee_risk' => true],
])]);
$strongScore = $strongEngine->score('1');
tp_check('评分等级 strong（85 分，1 阻断）', $strongScore['score'] === 85
    && $strongScore['level'] === 'strong'
    && count($strongScore['blockers']) === 1
    && count($strongScore['warnings']) === 1);
$twoBlockerEngine = ex_engine([ex_program('1')], [ex_assessment('1', [
    'vision' => ['dri' => ''],
    'demo' => ['evidence_type' => '', 'evidence_ref' => ''],
    'team' => ['committee_risk' => true],
])]);
$twoBlockerScore = $twoBlockerEngine->score('1');
tp_check('评分等级 watch（75 分，2 阻断不可 strong）', $twoBlockerScore['score'] === 75
    && $twoBlockerScore['level'] === 'watch'
    && count($twoBlockerScore['blockers']) === 2
    && count($twoBlockerScore['warnings']) === 1);
$watchEngine = ex_engine([ex_program('1')], [ex_assessment('1', [
    'vision' => ['dri' => '', 'mission' => ''],
    'demo' => ['evidence_type' => '', 'evidence_ref' => ''],
    'team' => ['committee_risk' => true],
])]);
$watchScore = $watchEngine->score('1');
tp_check('评分等级 watch（65 分）', $watchScore['score'] === 65 && $watchScore['level'] === 'watch');
$riskEngine = ex_engine([ex_program('1')], [ex_assessment('1', [
    'vision' => ['dri' => '', 'mission' => ''],
    'craft' => ['simplicity' => 0, 'design' => 0, 'integration' => 0, 'quality' => 0, 'experience' => 0],
    'demo' => ['evidence_type' => '', 'evidence_ref' => ''],
])]);
$riskScore = $riskEngine->score('1');
tp_check('评分等级 risk 且 5 阻断（50 分）', $riskScore['score'] === 50
    && $riskScore['level'] === 'risk'
    && count($riskScore['blockers']) === 5);
$clampEngine = ex_engine([ex_program('1')], [ex_assessment('1', [
    'vision' => ['dri' => '', 'user' => '', 'pain' => '', 'north_star' => '', 'not_doing' => '', 'mission' => '', 'success_metric' => ''],
    'craft' => ['simplicity' => 0, 'design' => 0, 'integration' => 0, 'quality' => 0, 'experience' => 0],
    'demo' => ['evidence_type' => '', 'evidence_ref' => ''],
    'redlines' => ['安全红线'],
    'claims' => [
        ['id' => 'CL-A', 'claim' => '声明 A', 'evidence' => '', 'verified' => false],
        ['id' => 'CL-B', 'claim' => '声明 B', 'evidence' => '', 'verified' => false],
    ],
])]);
tp_check('评分夹取 0..100', $clampEngine->score('1')['score'] === 0);
tp_check('评分边界：存在阻断/警告不得判 excellent', $driMissing['score'] === 90 && $driMissing['level'] === 'strong'
    && $committee['score'] === 95 && $committee['level'] === 'strong'
    && $driMissing['blockers'] !== [] && $committee['warnings'] !== []);

// ③b DRI 深度覆盖（dri_scopes） ----------------------------------------------
echo '③b DRI 深度覆盖规则 dri_scopes' . PHP_EOL;
tp_check('DRI 范围常量五键', RndExcellenceEngine::DRI_SCOPES === ['stage', 'checks', 'tasks', 'risks', 'decisions']
    && array_keys(RndExcellenceEngine::DRI_SCOPE_LABELS) === RndExcellenceEngine::DRI_SCOPES
    && RndExcellenceEngine::DRI_SCOPE_MAX_LENGTH === 120);
$perfectDriScore = $perfectEngine->score('1');
tp_check('DRI 五范围全填通过（无 DRI 阻断/警告）', $perfectDriScore['dri_scope_coverage'] === 5
    && array_keys($perfectDriScore['dri_scopes']) === RndExcellenceEngine::DRI_SCOPES
    && $perfectDriScore['blockers'] === []
    && $perfectDriScore['warnings'] === []
    && !str_contains(implode('|', $perfectDriScore['warnings']), 'DRI'));
$legacyAssessment = ex_assessment('1');
unset($legacyAssessment['dri_scopes']);
$legacyEngine = ex_engine([ex_program('1')], [$legacyAssessment]);
$legacyScore = $legacyEngine->score('1');
tp_check('旧评估无 dri_scopes → 全空 warning 且分数 -5', $legacyScore['score'] === 95
    && $legacyScore['level'] === 'strong'
    && $legacyScore['dri_scope_coverage'] === 0
    && count($legacyScore['warnings']) === 1
    && $legacyScore['warnings'][0] === 'DRI 仅到程序级，未覆盖检查项/任务/风险/决策'
    && $legacyScore['lenses']['accountability'] === 95);
$legacyAssessmentView = $legacyEngine->assessment('1');
tp_check('旧评估归一为五键空结构', $legacyAssessmentView['dri_scopes'] === [
    'stage' => '', 'checks' => '', 'tasks' => '', 'risks' => '', 'decisions' => '',
]);
tp_check('全空 warning 不进入 gateBlockers（兼容旧门禁）', $legacyEngine->gateBlockers('1') === []);
$emptyDriEngine = ex_engine([ex_program('1')], [ex_assessment('1', ['dri_scopes' => [
    'stage' => '', 'checks' => '', 'tasks' => '', 'risks' => '', 'decisions' => '',
]])]);
tp_check('显式全空 dri_scopes 同旧评估', $emptyDriEngine->score('1')['score'] === 95
    && $emptyDriEngine->score('1')['warnings'][0] === 'DRI 仅到程序级，未覆盖检查项/任务/风险/决策');
$partialDriEngine = ex_engine([ex_program('1')], [ex_assessment('1', ['dri_scopes' => [
    'stage' => '张三',
    'checks' => '李四',
    'tasks' => '',
    'risks' => '',
    'decisions' => '',
]])]);
$partialDriScore = $partialDriEngine->score('1');
tp_check('DRI 部分填写阻断（列出缺失范围）', $partialDriScore['score'] === 90
    && $partialDriScore['level'] === 'strong'
    && count($partialDriScore['blockers']) === 1
    && str_contains($partialDriScore['blockers'][0], 'DRI 覆盖不完整')
    && str_contains($partialDriScore['blockers'][0], '缺少')
    && str_contains($partialDriScore['blockers'][0], '任务')
    && str_contains($partialDriScore['blockers'][0], '风险')
    && str_contains($partialDriScore['blockers'][0], '决策')
    && $partialDriScore['lenses']['accountability'] === 90);
tp_check('DRI 部分填写自动进入 gateBlockers', in_array(
    'DRI 覆盖不完整（缺少：任务、风险、决策）',
    $partialDriEngine->gateBlockers('1'),
    true
));
$oneMissingEngine = ex_engine([ex_program('1')], [ex_assessment('1', ['dri_scopes' => [
    'stage' => '张三', 'checks' => '李四', 'tasks' => '王五', 'risks' => '赵六', 'decisions' => '',
]])]);
$oneMissingBlocker = $oneMissingEngine->score('1')['blockers'][0];
tp_check('DRI 单项缺失精确列出', str_contains($oneMissingBlocker, 'DRI 覆盖不完整')
    && str_contains($oneMissingBlocker, '决策')
    && !str_contains($oneMissingBlocker, '检查项'));
$fullDriMatrix = $perfectEngine->driMatrix();
tp_check('DRI 矩阵展示覆盖度', $fullDriMatrix[0]['dri_scope_coverage'] === 5
    && $fullDriMatrix[0]['dri_scopes']['decisions'] === '钱七');
$legacyMatrix = $legacyEngine->driMatrix();
tp_check('旧评估 DRI 矩阵覆盖度 0', $legacyMatrix[0]['dri_scope_coverage'] === 0
    && $legacyMatrix[0]['dri_scopes']['checks'] === '');
tp_check('dri_scopes 非数组拒绝', tp_throws(
    static fn (): RndExcellenceEngine => ex_engine([ex_program('1')], [ex_assessment('1', ['dri_scopes' => 'bad'])]),
    InvalidArgumentException::class,
    'dri_scopes 必须是数组'
));
tp_check('dri_scopes 超长拒绝', tp_throws(
    static fn (): RndExcellenceEngine => ex_engine([ex_program('1')], [ex_assessment('1', ['dri_scopes' => [
        'stage' => str_repeat('长', 121),
    ]])]),
    InvalidArgumentException::class,
    '不能超过 120 字'
));
tp_check('dri_scopes 非字符串拒绝', tp_throws(
    static fn (): RndExcellenceEngine => ex_engine([ex_program('1')], [ex_assessment('1', ['dri_scopes' => [
        'checks' => ['x'],
    ]])]),
    InvalidArgumentException::class,
    '必须为字符串'
));
tp_check('dri_scopes 未知键忽略', (static function () use ($perfectEngine): bool {
    $scopes = $perfectEngine->assessment('1')['dri_scopes'];
    return array_keys($scopes) === RndExcellenceEngine::DRI_SCOPES && !isset($scopes['extra']);
})());

// ④ 组合专注 focusPortfolio ------------------------------------------------
echo '④ 组合专注 focusPortfolio' . PHP_EOL;
$focusPrograms = [ex_program('1'), ex_program('2'), ex_program('3'), ex_program('4')];
$focusInputs = [
    ['id' => 'F1', 'program_id' => '3', 'action' => 'kill', 'reason' => '战略调整', 'recommit_condition' => '新平台就绪'],
    ['id' => 'F2', 'program_id' => '4', 'action' => 'defer', 'reason' => ''],
];
$focusEngine = ex_engine($focusPrograms, [ex_assessment('1')], $focusInputs);
$portfolio = $focusEngine->focusPortfolio();
tp_check('WIP 超限阻断组合', $portfolio['wip'] === 4
    && $portfolio['wip_limit'] === 3
    && $portfolio['over_limit'] === true
    && count($portfolio['blockers']) === 1
    && str_contains($portfolio['blockers'][0], 'WIP 4'));
tp_check('kill/defer 清单与警告', count($portfolio['kill']) === 1
    && count($portfolio['defer']) === 1
    && $portfolio['kill'][0]['reason'] === '战略调整'
    && $portfolio['defer'][0]['display_name'] !== ''
    && count($portfolio['warnings']) === 1
    && str_contains($portfolio['warnings'][0], '未记录理由'));
tp_check('Vision Brief 完整率', $portfolio['vision_completeness'] === 25);
tp_check('组合专注提供页面兼容别名', $portfolio['active'] === 4 && $portfolio['limit'] === 3);
$focusCustom = ex_engine($focusPrograms, [ex_assessment('1')], $focusInputs, [], [], [], 5)->focusPortfolio();
tp_check('自定义 WIP 上限解除阻断', $focusCustom['wip_limit'] === 5
    && $focusCustom['over_limit'] === false
    && $focusCustom['blockers'] === []);
tp_check('WIP 上限非法拒绝', tp_throws(
    static fn (): RndExcellenceEngine => new RndExcellenceEngine(['programs' => [], 'wip_limit' => 0], $now),
    InvalidArgumentException::class,
    'WIP 上限非法'
));
$focusNoProgram = ex_engine([ex_program('1')], [ex_assessment('1')], [
    ['id' => 'F9', 'action' => 'kill', 'name' => '外部候选项目', 'reason' => '不做'],
])->focusPortfolio();
tp_check('组合动作可引用程序外候选项目', count($focusNoProgram['kill']) === 1
    && $focusNoProgram['kill'][0]['display_name'] === '外部候选项目');

// ⑤ DRI 矩阵 ---------------------------------------------------------------
echo '⑤ DRI 矩阵 driMatrix' . PHP_EOL;
$driEngine = ex_engine(
    [ex_program('1'), ex_program('2')],
    [
        ex_assessment('1'),
        ex_assessment('2', ['vision' => ['dri' => ''], 'team' => ['size' => 5, 'a_players' => 3, 'committee_risk' => true]]),
    ]
);
$driMatrix = $driEngine->driMatrix();
tp_check('DRI 矩阵逐程序输出', count($driMatrix) === 2
    && $driMatrix[0]['dri'] === '张三'
    && $driMatrix[0]['dri_assigned'] === true
    && $driMatrix[0]['team_size'] === 8
    && $driMatrix[0]['key_roles'] === ['PM', 'EE', 'ME']);
tp_check('DRI 矩阵标记未指派与委员会风险', $driMatrix[1]['dri_assigned'] === false
    && $driMatrix[1]['committee_risk'] === true
    && $driMatrix[1]['unassessed'] === false);
$driUnassessed = ex_engine([ex_program('1'), ex_program('2')], [ex_assessment('1')])->driMatrix();
tp_check('DRI 矩阵标记未评估程序', $driUnassessed[1]['unassessed'] === true
    && $driUnassessed[1]['dri'] === ''
    && $driUnassessed[1]['dri_assigned'] === false);

// ⑥ 评审日历 ---------------------------------------------------------------
echo '⑥ 评审日历 reviewCalendar' . PHP_EOL;
$calendarEngine = ex_engine(
    [ex_program('1'), ex_program('2')],
    [
        ex_assessment('1'),
        ex_assessment('2', ['review' => ['cadence' => 'weekly', 'last_review' => '2026-11-01', 'next_review' => '2026-11-01']]),
    ],
    [],
    [
        ['id' => 'RV1', 'program_id' => '1', 'review_type' => 'product_review', 'review_date' => '2026-11-20',
            'attendees' => ['CEO'], 'executives' => ['CEO'], 'notes' => '产品评审'],
        ['id' => 'RV2', 'program_id' => '2', 'review_type' => 'deep_dive', 'review_date' => '2026-12-15',
            'attendees' => ['CTO'], 'executives' => ['CTO'], 'notes' => '深潜'],
    ]
);
$calendar = $calendarEngine->reviewCalendar();
tp_check('评审日历合并历史与计划', count($calendar) === 4
    && $calendar[0]['date'] === '2026-11-01'
    && $calendar[0]['source'] === 'assessment'
    && $calendar[0]['late'] === true
    && $calendar[0]['status'] === 'late');
$calendarDates = array_column($calendar, 'date');
$sorted = $calendarDates;
sort($sorted);
tp_check('评审日历按日期升序', $calendarDates === $sorted);
tp_check('评审日历包含评审类型与参与人', $calendar[1]['type'] === 'product_review'
    && $calendar[1]['attendees'] === ['CEO']
    && $calendar[3]['type'] === 'deep_dive'
    && $calendar[3]['source'] === 'review');
$upcomingRow = null;
foreach ($calendar as $row) {
    if ($row['id'] === 'PLAN-1') {
        $upcomingRow = $row;
    }
}
tp_check('计划评审标记 upcoming', $upcomingRow !== null && $upcomingRow['upcoming'] === true);
$calendarStatusValid = true;
foreach ($calendar as $row) {
    if (!in_array($row['status'], ['planned', 'done', 'late'], true)
        || !isset($row['done'], $row['late'], $row['upcoming'])) {
        $calendarStatusValid = false;
    }
}
tp_check('评审日历 status 三态字段完整', $calendarStatusValid);
tp_check('默认评审状态为 done', $calendar[1]['status'] === 'done'
    && $calendar[1]['done'] === true
    && $calendar[1]['late'] === false);
$reviewStatusEngine = ex_engine(
    [ex_program('1')],
    [ex_assessment('1', ['review' => [
        'cadence' => 'weekly',
        'last_review' => '2026-10-01',
        'next_review' => '2026-12-20',
    ]])],
    [],
    [
        ['id' => 'R-PLAN', 'program_id' => '1', 'review_date' => '2026-12-20', 'status' => 'planned'],
        ['id' => 'R-DONE', 'program_id' => '1', 'review_date' => '2026-11-15', 'status' => 'done'],
        ['id' => 'R-LATE', 'program_id' => '1', 'review_date' => '2026-11-20', 'status' => 'planned'],
        ['id' => 'R-EXP', 'program_id' => '1', 'review_date' => '2026-12-01', 'status' => 'late'],
    ]
);
$reviewById = [];
foreach ($reviewStatusEngine->reviewCalendar() as $row) {
    $reviewById[(string) $row['id']] = $row;
}
tp_check('评审状态常量三态', RndExcellenceEngine::REVIEW_STATUSES === ['planned', 'done', 'late']);
tp_check('planned 未来评审=planned/upcoming', $reviewById['R-PLAN']['status'] === 'planned'
    && $reviewById['R-PLAN']['upcoming'] === true
    && $reviewById['R-PLAN']['late'] === false
    && $reviewById['R-PLAN']['done'] === false);
tp_check('planned 过期评审自动 late', $reviewById['R-LATE']['status'] === 'late'
    && $reviewById['R-LATE']['late'] === true
    && $reviewById['R-LATE']['upcoming'] === false);
tp_check('done 评审已完成', $reviewById['R-DONE']['status'] === 'done'
    && $reviewById['R-DONE']['done'] === true
    && $reviewById['R-DONE']['late'] === false);
tp_check('显式 late 评审保留', $reviewById['R-EXP']['status'] === 'late'
    && $reviewById['R-EXP']['late'] === true
    && $reviewById['R-EXP']['done'] === false);
tp_check('评审非法状态拒绝', tp_throws(
    static fn (): RndExcellenceEngine => ex_engine(
        [ex_program('1')],
        [ex_assessment('1')],
        [],
        [['id' => 'RX', 'program_id' => '1', 'review_date' => '2026-11-20', 'status' => 'meeting']]
    ),
    InvalidArgumentException::class,
    '状态非法'
));

// ⑦ Ship 就绪度 -------------------------------------------------------------
echo '⑦ Ship 就绪度 shipReadiness' . PHP_EOL;
$shipEngine = ex_engine(
    [ex_program('1'), ex_program('2'), ex_program('3'), ex_program('4')],
    [
        ex_assessment('1'),
        ex_assessment('2', ['ship' => ['milestone_committed' => '2026-01-01', 'milestone_actual' => null, 'delay_reason' => '']]),
        ex_assessment('3', ['ship' => ['milestone_committed' => '2026-01-01', 'milestone_actual' => '2026-02-01', 'delay_reason' => '缺料', 'tradeoffs' => ['砍配色']]]),
        ex_assessment('4', ['ship' => ['milestone_committed' => '2026-01-31', 'milestone_actual' => '2026-01-15', 'delay_reason' => '测试延期', 'tradeoffs' => ['减配']]]),
    ]
);
$shipRows = $shipEngine->shipReadiness();
tp_check('Ship 就绪度逐程序输出', count($shipRows) === 4
    && array_key_exists('milestone_committed', $shipRows[0])
    && array_key_exists('on_time', $shipRows[0])
    && array_key_exists('claim_consistent', $shipRows[0])
    && array_key_exists('ready', $shipRows[0])
    && $shipRows[0]['on_time'] === null);
tp_check('未到期里程碑不延期且就绪', $shipRows[0]['delayed'] === false
    && $shipRows[0]['on_time'] === null
    && $shipRows[0]['ready'] === true
    && $shipRows[0]['claim_consistent'] === true);
tp_check('延期无理由产生警告', $shipRows[1]['delayed'] === true
    && count($shipRows[1]['warnings']) === 2
    && str_contains(implode('|', $shipRows[1]['warnings']), '延期'));
tp_check('延期有理由与取舍则无警告', $shipRows[2]['warnings'] === [] && $shipRows[2]['on_time'] === false);
tp_check('按期交付 on_time 为 true', $shipRows[3]['on_time'] === true && $shipRows[3]['delayed'] === false);
$shipMissingCommit = ex_engine([ex_program('1')], [ex_assessment('1', ['ship' => [
    'milestone_committed' => null,
]])])->shipReadiness();
tp_check('未承诺里程碑阻断 Ship', $shipMissingCommit[0]['ready'] === false
    && str_contains(implode('|', $shipMissingCommit[0]['blockers']), '里程碑'));
$shipBadClaim = ex_engine([ex_program('1')], [ex_assessment('1', ['claims' => [
    ['id' => 'CL-9', 'claim' => '零故障', 'evidence' => '', 'verified' => false],
]])])->shipReadiness();
tp_check('Claim 不一致阻断 Ship', $shipBadClaim[0]['claim_consistent'] === false
    && $shipBadClaim[0]['ready'] === false
    && count($shipBadClaim[0]['blockers']) === 2);
tp_check('Ship 统计 claim 数量', $shipRows[0]['claims_total'] === 1 && $shipRows[0]['claims_verified'] === 1);

// ⑧ Claims ------------------------------------------------------------------
echo '⑧ Claims 清单' . PHP_EOL;
$claimsEngine = ex_engine(
    [ex_program('1'), ex_program('2')],
    [ex_assessment('1'), ex_assessment('2', ['claims' => [
        ['id' => 'ACL-2-1', 'claim' => '整机重量 1.1kg', 'evidence' => '', 'verified' => false],
    ]])],
    [],
    [],
    [['id' => 'CL-EXT', 'program_id' => '1', 'claim' => '快充 30 分钟 50%', 'evidence' => 'pwr.pdf', 'verified' => true]]
);
$allClaims = $claimsEngine->claims();
tp_check('Claims 合并评估与独立输入', count($allClaims) === 3
    && $allClaims[0]['source'] === 'assessment'
    && $allClaims[2]['source'] === 'input'
    && $allClaims[2]['id'] === 'CL-EXT');
tp_check('Claims 可按程序过滤', count($claimsEngine->claims('1')) === 2
    && count($claimsEngine->claims('2')) === 1);
tp_check('Claims 未知程序过滤拒绝', tp_throws(static fn (): array => $claimsEngine->claims('404'), InvalidArgumentException::class, '程序不存在'));

// ⑨ guidance ---------------------------------------------------------------
echo '⑨ guidance 指导面板' . PHP_EOL;
$perfectGuidance = $perfectEngine->guidance('1');
tp_check('满分程序指导建议 go', $perfectGuidance['recommended_decision'] === 'go'
    && $perfectGuidance['owner'] === '张三'
    && $perfectGuidance['top_gaps'] === []
    && $perfectGuidance['blockers'] === []);
$blockedGuidance = $driEngine->guidance('2');
tp_check('阻断程序指导建议 hold', $blockedGuidance['recommended_decision'] === 'hold'
    && $blockedGuidance['owner'] === '未指派'
    && $blockedGuidance['top_gaps'] !== []
    && str_contains(implode('|', $blockedGuidance['next_actions']), '修复阻断'));
$craftGuidance = ex_engine([ex_program('1')], [ex_assessment('1', [
    'craft' => ['simplicity' => 0, 'design' => 0, 'integration' => 0, 'quality' => 0, 'experience' => 0],
])])->guidance('1');
tp_check('Craft 阻断建议 redesign', $craftGuidance['recommended_decision'] === 'redesign'
    && str_contains(implode('|', $craftGuidance['top_gaps']), 'Craft'));
$unassessedGuidance = $unassessedEngine->guidance('2');
tp_check('未评估程序建议 assess', $unassessedGuidance['recommended_decision'] === 'assess'
    && $unassessedGuidance['owner'] === '未指派'
    && str_contains(implode('|', $unassessedGuidance['next_actions']), '提交产品卓越评估'));
$wipGuidance = $focusEngine->guidance('1');
tp_check('组合超限进入指导动作', str_contains(implode('|', $wipGuidance['next_actions']), '组合层面'));
tp_check('guidance 未知程序拒绝', tp_throws(static fn (): array => $perfectEngine->guidance('404'), InvalidArgumentException::class, '程序不存在'));

// ⑩ KPI ---------------------------------------------------------------------
echo '⑩ 卓越 KPI kpis' . PHP_EOL;
$perfectKpis = $perfectEngine->kpis();
tp_check('KPI 基础计数', $perfectKpis['programs'] === 1
    && $perfectKpis['active_programs'] === 1
    && $perfectKpis['assessments'] === 1
    && $perfectKpis['unassessed'] === 0);
tp_check('KPI focus_index 与 WIP', $perfectKpis['wip'] === 1
    && $perfectKpis['wip_limit'] === 3
    && $perfectKpis['focus_index'] === 0.33
    && $perfectKpis['wip_over_limit'] === false);
tp_check('KPI 覆盖率指标', $perfectKpis['dri_coverage'] === 100
    && $perfectKpis['demo_coverage'] === 100
    && $perfectKpis['craft_avg'] === 80.0
    && $perfectKpis['review_compliance'] === 0
    && $perfectKpis['reviews_total'] === 1
    && $perfectKpis['reviews_done'] === 0
    && $perfectKpis['reviews_planned'] === 1
    && $perfectKpis['reviews_late'] === 0);
tp_check('KPI claim 与 ship 指标', $perfectKpis['claim_consistency'] === 100
    && $perfectKpis['claim_total'] === 1
    && $perfectKpis['claim_verified'] === 1
    && $perfectKpis['ship_adherence'] === 100
    && $perfectKpis['blockers'] === 0
    && $perfectKpis['warnings'] === 0);
$reviewKpiEngine = ex_engine(
    [ex_program('1')],
    [ex_assessment('1', ['review' => [
        'cadence' => 'weekly',
        'last_review' => '2026-10-01',
        'next_review' => '2026-12-20',
    ]])],
    [],
    [
        ['id' => 'RKD1', 'program_id' => '1', 'review_date' => '2026-11-01', 'status' => 'done'],
        ['id' => 'RKD2', 'program_id' => '1', 'review_date' => '2026-11-15', 'status' => 'done'],
        ['id' => 'RKL1', 'program_id' => '1', 'review_date' => '2026-11-20', 'status' => 'late'],
        ['id' => 'RKP1', 'program_id' => '1', 'review_date' => '2026-12-30', 'status' => 'planned'],
    ]
);
$reviewKpis = $reviewKpiEngine->kpis();
tp_check('评审 KPI 三态计数', $reviewKpis['reviews_total'] === 5
    && $reviewKpis['reviews_done'] === 2
    && $reviewKpis['reviews_planned'] === 2
    && $reviewKpis['reviews_late'] === 1);
tp_check('review_compliance 基于 reviewCalendar（done/总）', $reviewKpis['review_compliance'] === 40);
$noReviewEngine = ex_engine([ex_program('1')], [ex_assessment('1', ['review' => [
    'cadence' => '',
    'last_review' => null,
    'next_review' => null,
]])]);
tp_check('无评审时 review_compliance=100', $noReviewEngine->kpis()['reviews_total'] === 0
    && $noReviewEngine->kpis()['review_compliance'] === 100);
tp_check('旧 review_compliance 键保留兼容', array_key_exists('review_compliance', $perfectKpis)
    && is_int($perfectKpis['review_compliance']));
$mixedEngine = ex_engine(
    [ex_program('1'), ex_program('2'), ex_program('3')],
    [
        ex_assessment('1'),
        ex_assessment('2', ['vision' => ['dri' => ''], 'demo' => ['evidence_type' => '', 'evidence_ref' => ''], 'claims' => []]),
    ],
    [],
    [],
    [
        ['id' => 'CL-EXT', 'program_id' => '2', 'claim' => '静音 20dB', 'evidence' => '', 'verified' => false],
    ]
);
$mixedKpis = $mixedEngine->kpis();
$expectedBlockers = 0;
$expectedWarnings = 0;
foreach (['1', '2', '3'] as $programId) {
    $row = $mixedEngine->score($programId);
    $expectedBlockers += count($row['blockers']);
    $expectedWarnings += count($row['warnings']);
}
tp_check('KPI 阻断/警告与逐程序一致', $mixedKpis['blockers'] === $expectedBlockers
    && $mixedKpis['warnings'] === $expectedWarnings
    && $mixedKpis['blockers'] >= 2);
tp_check('KPI 未评估计数与覆盖率', $mixedKpis['assessments'] === 2
    && $mixedKpis['unassessed'] === 1
    && $mixedKpis['dri_coverage'] === 33
    && $mixedKpis['demo_coverage'] === 33
    && $mixedKpis['craft_avg'] === 80.0);
tp_check('KPI claim_consistency 50%', $mixedKpis['claim_total'] === 2
    && $mixedKpis['claim_verified'] === 1
    && $mixedKpis['claim_consistency'] === 50);
$mixedKpisCustom = ex_engine(
    [ex_program('1'), ex_program('2'), ex_program('3'), ex_program('4')],
    [ex_assessment('1')],
    [],
    [],
    [],
    [],
    4
)->kpis();
tp_check('KPI focus_index 自定义 WIP 上限', $mixedKpisCustom['wip'] === 4
    && $mixedKpisCustom['wip_limit'] === 4
    && $mixedKpisCustom['focus_index'] === 1.0
    && $mixedKpisCustom['wip_over_limit'] === false);

// ⑪ snapshot ---------------------------------------------------------------
// ⑪ 卓越门禁聚合 gateBlockers ------------------------------------------------
echo '⑪ 卓越门禁聚合 gateBlockers' . PHP_EOL;
tp_check('完美程序无卓越门禁阻断', $perfectEngine->gateBlockers('1') === []);
$unassessedGate = $unassessedEngine->gateBlockers('2');
tp_check('未评估程序门禁阻断（unassessed 去重）', in_array('产品卓越评估未提交（unassessed）', $unassessedGate, true)
    && count(array_keys($unassessedGate, '产品卓越评估未提交（unassessed）', true)) === 1
    && in_array('缺少唯一 DRI（vision.dri）', $unassessedGate, true));
tp_check('未知程序门禁聚合返回空数组', $perfectEngine->gateBlockers('404') === []);
$driGateEngine = ex_engine([ex_program('1')], [ex_assessment('1', ['vision' => ['dri' => '']])]);
$driGate = $driGateEngine->gateBlockers('1');
tp_check('评分 blockers 原样进入门禁聚合', $driGate === $driGateEngine->score('1')['blockers']
    && in_array('缺少唯一 DRI（vision.dri）', $driGate, true));
$gateWipEngine = ex_engine(
    [ex_program('1'), ex_program('2'), ex_program('3'), ex_program('4')],
    [ex_assessment('1')]
);
tp_check('WIP 超限进入门禁聚合', $gateWipEngine->gateBlockers('1') === ['在研项目 WIP 超限（4/上限 3）']);
$shipMissingGate = ex_engine([ex_program('1')], [ex_assessment('1', ['ship' => ['milestone_committed' => null]])])
    ->gateBlockers('1');
tp_check('未承诺 Ship 里程碑进入门禁', $shipMissingGate === ['未承诺 Ship 里程碑']);
$shipOverdueGate = ex_engine([ex_program('1')], [ex_assessment('1', ['ship' => [
    'milestone_committed' => '2026-01-01',
    'milestone_actual' => null,
    'delay_reason' => '',
]])])->gateBlockers('1');
tp_check('Ship 延期无理由进入门禁', $shipOverdueGate === ['Ship 里程碑延期且无理由']);
$shipReasonGate = ex_engine([ex_program('1')], [ex_assessment('1', ['ship' => [
    'milestone_committed' => '2026-01-01',
    'milestone_actual' => null,
    'delay_reason' => '供应链缺料',
]])])->gateBlockers('1');
tp_check('Ship 延期有理由不进门禁阻断', $shipReasonGate === []);
$lateReviewGate = ex_engine([ex_program('1')], [ex_assessment('1', ['review' => [
    'cadence' => 'weekly',
    'last_review' => '2026-10-01',
    'next_review' => '2026-11-01',
]])])->gateBlockers('1');
tp_check('评审逾期进入门禁聚合', $lateReviewGate === ['存在逾期评审']);
$warningOnlyGate = ex_engine([ex_program('1')], [ex_assessment('1', ['team' => ['committee_risk' => true]])])
    ->gateBlockers('1');
tp_check('仅 warning 不进入门禁阻断', $warningOnlyGate === []);
$aggregateGateEngine = ex_engine(
    [ex_program('1'), ex_program('2'), ex_program('3'), ex_program('4')],
    [ex_assessment('1', [
        'vision' => ['dri' => ''],
        'ship' => ['milestone_committed' => null],
        'review' => ['cadence' => 'weekly', 'last_review' => '2026-10-01', 'next_review' => '2026-11-01'],
    ])]
);
$aggregateGate = $aggregateGateEngine->gateBlockers('1');
tp_check('门禁阻断聚合顺序稳定且去重', $aggregateGate === array_values(array_unique($aggregateGate))
    && count($aggregateGate) === 4
    && $aggregateGate[0] === '缺少唯一 DRI（vision.dri）'
    && $aggregateGate[1] === '在研项目 WIP 超限（4/上限 3）'
    && $aggregateGate[2] === '未承诺 Ship 里程碑'
    && $aggregateGate[3] === '存在逾期评审');

// ⑫ 引擎快照 snapshot -------------------------------------------------------
echo '⑫ 引擎快照 snapshot' . PHP_EOL;
$snapshot = $mixedEngine->snapshot();
tp_check('快照结构完整', isset($snapshot['now'], $snapshot['principles'], $snapshot['lenses'], $snapshot['programs'],
    $snapshot['scores'], $snapshot['focus'], $snapshot['dri'], $snapshot['reviews'], $snapshot['ship'],
    $snapshot['claims'], $snapshot['kpis'], $snapshot['events'])
    && $snapshot['now'] === $now
    && count($snapshot['principles']) === 24
    && count($snapshot['programs']) === 3
    && count($snapshot['scores']) === 3
    && $snapshot['kpis'] === $mixedEngine->kpis());

// ⑫ 构造校验 ---------------------------------------------------------------
echo '⑬ 构造校验（引用 / 枚举 / 重复 / 范围 / 日期）' . PHP_EOL;
tp_check('重复程序 id 拒绝', tp_throws(static fn (): RndExcellenceEngine => ex_engine([ex_program('1'), ex_program('1')]), InvalidArgumentException::class, '程序 id 重复'));
tp_check('重复程序编号拒绝', tp_throws(static fn (): RndExcellenceEngine => ex_engine([
    ex_program('1'), ex_program('2', ['program_no' => 'RDP-XL-1']),
]), InvalidArgumentException::class, '程序编号重复'));
tp_check('非法行业拒绝', tp_throws(static fn (): RndExcellenceEngine => ex_engine([ex_program('1', ['industry' => 'tv'])]), InvalidArgumentException::class, '行业非法'));
tp_check('非法程序状态拒绝', tp_throws(static fn (): RndExcellenceEngine => ex_engine([ex_program('1', ['status' => 'running'])]), InvalidArgumentException::class, '状态非法'));
tp_check('非法当前阶段拒绝', tp_throws(static fn (): RndExcellenceEngine => ex_engine([ex_program('1', ['current_phase' => 'xxx'])]), InvalidArgumentException::class, '当前阶段非法'));
tp_check('评估引用不存在程序拒绝', tp_throws(static fn (): RndExcellenceEngine => ex_engine([ex_program('1')], [ex_assessment('404')]), InvalidArgumentException::class, '程序不存在'));
tp_check('重复评估拒绝', tp_throws(static fn (): RndExcellenceEngine => ex_engine([ex_program('1')], [ex_assessment('1'), ex_assessment('1')]), InvalidArgumentException::class, '评估重复'));
tp_check('Craft 评分超范围拒绝', tp_throws(static fn (): RndExcellenceEngine => ex_engine([ex_program('1')], [ex_assessment('1', ['craft' => ['simplicity' => 6]])]), InvalidArgumentException::class, '0-5'));
tp_check('Craft 负分拒绝', tp_throws(static fn (): RndExcellenceEngine => ex_engine([ex_program('1')], [ex_assessment('1', ['craft' => ['design' => -1]])]), InvalidArgumentException::class, '非负'));
tp_check('非法保密等级拒绝', tp_throws(static fn (): RndExcellenceEngine => ex_engine([ex_program('1')], [ex_assessment('1', ['secrecy' => 'top'])]), InvalidArgumentException::class, '保密等级非法'));
tp_check('非法 Demo 证据类型拒绝', tp_throws(static fn (): RndExcellenceEngine => ex_engine([ex_program('1')], [ex_assessment('1', ['demo' => ['evidence_type' => 'ppt']])]), InvalidArgumentException::class, 'evidence_type 非法'));
tp_check('非法评审节奏拒绝', tp_throws(static fn (): RndExcellenceEngine => ex_engine([ex_program('1')], [ex_assessment('1', ['review' => ['cadence' => 'daily']])]), InvalidArgumentException::class, 'cadence 非法'));
tp_check('非法日期拒绝', tp_throws(static fn (): RndExcellenceEngine => ex_engine([ex_program('1')], [ex_assessment('1', ['demo' => ['reviewed_at' => 'not-a-date']])]), InvalidArgumentException::class, '日期格式非法'));
tp_check('非法组合动作拒绝', tp_throws(static fn (): RndExcellenceEngine => ex_engine([ex_program('1')], [ex_assessment('1')], [['id' => 'F1', 'program_id' => '1', 'action' => 'hold']]), InvalidArgumentException::class, '动作非法'));
tp_check('组合动作引用不存在程序拒绝', tp_throws(static fn (): RndExcellenceEngine => ex_engine([ex_program('1')], [ex_assessment('1')], [['id' => 'F1', 'program_id' => '404', 'action' => 'kill', 'reason' => 'x']]), InvalidArgumentException::class, '程序不存在'));
tp_check('组合动作缺程序与名称拒绝', tp_throws(static fn (): RndExcellenceEngine => ex_engine([ex_program('1')], [ex_assessment('1')], [['id' => 'F1', 'action' => 'kill']]), InvalidArgumentException::class, '必须引用程序'));
tp_check('重复组合动作 id 拒绝', tp_throws(static fn (): RndExcellenceEngine => ex_engine([ex_program('1')], [ex_assessment('1')], [
    ['id' => 'F1', 'program_id' => '1', 'action' => 'kill', 'reason' => 'x'],
    ['id' => 'F1', 'program_id' => '1', 'action' => 'defer', 'reason' => 'y'],
]), InvalidArgumentException::class, '组合动作 id 重复'));
tp_check('评审引用不存在程序拒绝', tp_throws(static fn (): RndExcellenceEngine => ex_engine([ex_program('1')], [ex_assessment('1')], [], [
    ['id' => 'RV1', 'program_id' => '404', 'review_date' => '2026-11-20'],
]), InvalidArgumentException::class, '程序不存在'));
tp_check('非法评审类型拒绝', tp_throws(static fn (): RndExcellenceEngine => ex_engine([ex_program('1')], [ex_assessment('1')], [], [
    ['id' => 'RV1', 'program_id' => '1', 'review_type' => 'weekly_sync', 'review_date' => '2026-11-20'],
]), InvalidArgumentException::class, '类型非法'));
tp_check('评审日期缺失拒绝', tp_throws(static fn (): RndExcellenceEngine => ex_engine([ex_program('1')], [ex_assessment('1')], [], [
    ['id' => 'RV1', 'program_id' => '1'],
]), InvalidArgumentException::class, '日期不能为空'));
tp_check('Claim 引用不存在程序拒绝', tp_throws(static fn (): RndExcellenceEngine => ex_engine([ex_program('1')], [ex_assessment('1')], [], [], [
    ['id' => 'CL-X', 'program_id' => '404', 'claim' => 'x', 'verified' => true],
]), InvalidArgumentException::class, '程序不存在'));
tp_check('Claim 内容为空拒绝', tp_throws(static fn (): RndExcellenceEngine => ex_engine([ex_program('1')], [ex_assessment('1')], [], [], [
    ['id' => 'CL-X', 'program_id' => '1', 'claim' => ''],
]), InvalidArgumentException::class, '内容不能为空'));
tp_check('评估内 Claim 内容为空拒绝', tp_throws(static fn (): RndExcellenceEngine => ex_engine([ex_program('1')], [ex_assessment('1', ['claims' => [
    ['id' => 'CL-X', 'claim' => ''],
]])]), InvalidArgumentException::class, '内容不能为空'));
tp_check('Claim id 重复拒绝', tp_throws(static fn (): RndExcellenceEngine => ex_engine([ex_program('1')], [ex_assessment('1')], [], [], [
    ['id' => 'CL-1', 'program_id' => '1', 'claim' => '扩展声明', 'evidence' => 'x', 'verified' => true],
]), InvalidArgumentException::class, 'Claim id 重复'));
tp_check('事件引用不存在程序拒绝', tp_throws(static fn (): RndExcellenceEngine => ex_engine([ex_program('1')], [ex_assessment('1')], [], [], [], [
    ['id' => 'EV1', 'program_id' => '404', 'entity_type' => 'program', 'action' => 'created', 'message' => 'x'],
]), InvalidArgumentException::class, '程序不存在'));
tp_check('非法事件实体类型拒绝', tp_throws(static fn (): RndExcellenceEngine => ex_engine([ex_program('1')], [ex_assessment('1')], [], [], [], [
    ['id' => 'EV1', 'program_id' => '1', 'entity_type' => 'unknown', 'action' => 'created', 'message' => 'x'],
]), InvalidArgumentException::class, '实体类型非法'));
tp_check('重复事件 id 拒绝', tp_throws(static fn (): RndExcellenceEngine => ex_engine([ex_program('1')], [ex_assessment('1')], [], [], [], [
    ['id' => 'EV1', 'program_id' => '1', 'entity_type' => 'program', 'action' => 'created', 'message' => 'a'],
    ['id' => 'EV1', 'program_id' => '1', 'entity_type' => 'program', 'action' => 'created', 'message' => 'b'],
]), InvalidArgumentException::class, '事件 id 重复'));
tp_check('非数组输入拒绝', tp_throws(static fn (): RndExcellenceEngine => new RndExcellenceEngine(['programs' => 'bad'], $now), InvalidArgumentException::class, '必须是数组'));
tp_check('非法当前时间拒绝', tp_throws(static fn (): RndExcellenceEngine => new RndExcellenceEngine([], 'not-a-time'), InvalidArgumentException::class, '时间格式非法'));

// ⑬ 不可变 / 无副作用 -------------------------------------------------------
echo '⑭ 不可变 / 无副作用' . PHP_EOL;
$inputBase = ex_input(
    [ex_program('1')],
    [ex_assessment('1')],
    [['id' => 'F1', 'program_id' => '1', 'action' => 'kill', 'reason' => 'x']],
    [['id' => 'RV1', 'program_id' => '1', 'review_date' => '2026-11-20']],
    [['id' => 'CL-EXT', 'program_id' => '1', 'claim' => '声明', 'evidence' => 'e', 'verified' => true]],
    [['id' => 'EV1', 'program_id' => '1', 'entity_type' => 'program', 'action' => 'created', 'message' => 'x']]
);
$inputCopy = $inputBase;
$immutableEngine = new RndExcellenceEngine($inputBase, $now);
$immutableEngine->score('1');
$immutableEngine->guidance('1');
$immutableEngine->kpis();
$immutableEngine->snapshot();
tp_check('调用只读方法不修改输入数组', $inputBase === $inputCopy);
$programsCopy = $immutableEngine->programs();
$programsCopy[0]['name'] = '被篡改';
tp_check('返回数组为副本（修改不回写）', $immutableEngine->program('1')['name'] === '卓越测试程序 1');
tp_check('相同调用结果稳定', $immutableEngine->score('1') === $immutableEngine->score('1')
    && $immutableEngine->kpis() === $immutableEngine->kpis());
tp_check('24 理念重复调用一致', $immutableEngine->principles() === $immutableEngine->principles());

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
