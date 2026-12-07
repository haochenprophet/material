<?php
declare(strict_types=1);

/**
 * 研发交付领域引擎测试（纯数组，无 DB）。
 * 用法：php material/platform/tests/rnd-domain.php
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
 * @param list<array<string, mixed>> $rows
 * @return array<string, mixed>|null
 */
function tp_find(array $rows, string $id): ?array
{
    foreach ($rows as $row) {
        if ((string) ($row['id'] ?? '') === $id) {
            return $row;
        }
    }
    return null;
}

/**
 * 复制快照并覆盖某条记录字段。
 *
 * @param array<string, mixed> $snapshot
 * @param array<string, mixed> $patch
 * @return array<string, mixed>
 */
function tp_patch(array $snapshot, string $collection, string $id, array $patch): array
{
    foreach ($snapshot[$collection] ?? [] as $index => $row) {
        if ((string) ($row['id'] ?? '') === $id) {
            $snapshot[$collection][$index] = array_merge($row, $patch);
            return $snapshot;
        }
    }
    throw new RuntimeException("fixture 中找不到 {$collection}/{$id}");
}

/**
 * @param array<string, mixed> $snapshot
 * @param array<string, mixed> $row
 * @return array<string, mixed>
 */
function tp_append(array $snapshot, string $collection, array $row): array
{
    $snapshot[$collection][] = $row;
    return $snapshot;
}

/**
 * 健康度扣分夹具：阻断/严重/一般缺陷 + 逾期需求 + 目标日期已过 + 前置门缺失 + 预算超支。
 *
 * @return array<string, mixed>
 */
function tp_health_risk_fixture(): array
{
    return [
        'projects' => [[
            'id' => '9',
            'project_no' => 'RDP-TEST-0009',
            'name' => '风险项目',
            'project_type' => 'npi',
            'stage' => 'development',
            'status' => 'active',
            'owner' => '测试',
            'start_date' => '2026-01-01',
            'target_date' => '2026-06-01',
            'budget_cents' => 100,
            'spent_cents' => 200,
            'created_at' => '2026-01-01 09:00:00',
            'updated_at' => '2026-01-01 09:00:00',
        ]],
        'requirements' => [
            ['id' => 'HR1', 'req_no' => 'REQ-TEST-0001', 'project_id' => '9', 'title' => '已逾期需求', 'priority' => 'p0', 'status' => 'in_dev', 'estimate_points' => 3.0, 'due_date' => '2026-01-01'],
            ['id' => 'HR2', 'req_no' => 'REQ-TEST-0002', 'project_id' => '9', 'title' => '已验证需求', 'priority' => 'p2', 'status' => 'verified', 'estimate_points' => 2.0, 'due_date' => '2026-01-01'],
        ],
        'defects' => [
            ['id' => 'HD1', 'defect_no' => 'DEF-TEST-0001', 'project_id' => '9', 'title' => '阻断缺陷', 'severity' => 'blocker', 'status' => 'open'],
            ['id' => 'HD2', 'defect_no' => 'DEF-TEST-0002', 'project_id' => '9', 'title' => '严重缺陷', 'severity' => 'critical', 'status' => 'triage'],
            ['id' => 'HD3', 'defect_no' => 'DEF-TEST-0003', 'project_id' => '9', 'title' => '一般缺陷', 'severity' => 'major', 'status' => 'fixing'],
        ],
    ];
}

$now = '2026-12-07 10:00:00';
$snapshot = RndDemoData::snapshot();
$engine = new RndDeliveryEngine($snapshot, $now);

echo '研发交付领域引擎 tests · v' . APP_VERSION . PHP_EOL;
echo '固定时间: ' . $now . PHP_EOL . PHP_EOL;

// ① 读取与校验 ---------------------------------------------------------------
echo '① 项目 / 需求 / 缺陷 / 迭代 / 发布读取' . PHP_EOL;
tp_check('项目列表返回 3 个研发项目', count($engine->projects()) === 3);
$project1 = $engine->project('1');
tp_check('读取项目 1 的名称与阶段标签', $project1['name'] === '智能网关 NPI' && $project1['stage_label'] === '开发');
tp_check('项目读取结果含健康度摘要', isset($project1['health']['score'], $project1['health']['level'], $project1['health']['reasons']));
tp_check('未知项目读取抛 InvalidArgumentException', tp_throws(static fn (): array => $engine->project('404'), InvalidArgumentException::class, '项目不存在'));
tp_check('需求列表支持项目过滤与全量', count($engine->requirements('1')) === 6 && count($engine->requirements()) === 12);
tp_check('单条需求读取', $engine->requirement('R4')['status'] === 'verified');
$repoLike = [
    'projects' => [[
        'id' => 1,
        'project_no' => 'RDP-20261201-ABCDE',
        'name' => '数字 ID 项目',
        'project_type' => 'npi',
        'stage' => 'plan',
        'status' => 'active',
        'owner' => '数字',
        'start_date' => '2026-12-01',
        'target_date' => '2027-01-31',
        'budget_cents' => '1000',
        'spent_cents' => '200',
    ]],
    'requirements' => [[
        'id' => 10,
        'req_no' => 'REQ-20261201-ABCDE',
        'project_id' => 1,
        'title' => '数字 ID 需求',
        'priority' => 'p1',
        'status' => 'in_dev',
        'estimate_points' => '3.5',
        'iteration_id' => 0,
        'release_id' => null,
    ]],
];
$repoLikeEngine = new RndDeliveryEngine($repoLike, $now);
tp_check('仓储行（数字 id / DECIMAL 字符串）归一化', $repoLikeEngine->project('1')['id'] === '1'
    && $repoLikeEngine->requirement('10')['project_id'] === '1'
    && $repoLikeEngine->requirement('10')['estimate_points'] === 3.5);
tp_check('未知需求读取抛异常', tp_throws(static fn (): array => $engine->requirement('R404'), InvalidArgumentException::class, '需求不存在'));
tp_check('缺陷列表与单条读取', count($engine->defects()) === 10 && count($engine->defects('2')) === 3 && $engine->defect('D1')['severity'] === 'blocker');
tp_check('迭代列表与项目过滤', count($engine->iterations()) === 6 && count($engine->iterations('1')) === 3);
tp_check('发布列表与项目过滤', count($engine->releases()) === 4 && count($engine->releases('1')) === 2);
tp_check('阶段门评审按项目读取', count($engine->reviews('1')) === 5 && count($engine->reviews('3')) === 1);
tp_check('未知项目过滤读取抛异常', tp_throws(static fn (): array => $engine->requirements('404'), InvalidArgumentException::class, '项目不存在'));
tp_check('未知缺陷读取与未知项目时间线抛异常', tp_throws(static fn (): array => $engine->defect('D404'), InvalidArgumentException::class, '缺陷不存在')
    && tp_throws(static fn (): array => $engine->timeline('404'), InvalidArgumentException::class, '项目不存在'));

// ② 需求迁移 ---------------------------------------------------------------
echo '② 需求状态迁移（合法 / 非法 / 不可变）' . PHP_EOL;
$draft = $engine->withRequirementTransition('R5', 'review', '赵工');
tp_check('需求 draft→review 迁移成功', $draft->requirement('R5')['status'] === 'review');
tp_check('迁移返回新实例（原实例状态不变）', $engine->requirement('R5')['status'] === 'draft');
$events = $draft->timeline();
tp_check('合法迁移自动追加一条事件', count($events) === count($engine->timeline()) + 1);
tp_check('事件字段口径正确（EV-1 / requirement / R5 / actor / now）', $events[0]['id'] === 'EV-1'
    && $events[0]['entity_type'] === 'requirement'
    && $events[0]['entity_id'] === 'R5'
    && $events[0]['action'] === 'review'
    && $events[0]['actor'] === '赵工'
    && $events[0]['project_id'] === '1'
    && $events[0]['created_at'] === $now);
tp_check('原实例事件数不变', count($engine->timeline()) === count($snapshot['events']));
$approved = $draft->withRequirementTransition('R5', 'approved');
tp_check('连续迁移事件号递增', count($approved->timeline()) === count($engine->timeline()) + 2 && $approved->timeline()[0]['id'] === 'EV-2');
tp_check('非法迁移 draft→approved 被拒绝', tp_throws(static fn (): RndDeliveryEngine => $engine->withRequirementTransition('R5', 'approved'), InvalidArgumentException::class, '状态迁移非法'));
tp_check('终态 released 不可再迁移', tp_throws(static fn (): RndDeliveryEngine => $engine->withRequirementTransition('R9', 'in_dev'), InvalidArgumentException::class, '状态迁移非法'));
tp_check('未知目标状态被拒绝', tp_throws(static fn (): RndDeliveryEngine => $engine->withRequirementTransition('R5', 'doing'), InvalidArgumentException::class, '需求状态'));
tp_check('迁移未知需求抛异常', tp_throws(static fn (): RndDeliveryEngine => $engine->withRequirementTransition('R404', 'review'), InvalidArgumentException::class, '需求不存在'));

// ③ 缺陷迁移与阻断 -----------------------------------------------------------
echo '③ 缺陷状态迁移与发布阻断' . PHP_EOL;
$triage = $engine->withDefectTransition('D5', 'triage');
tp_check('缺陷 open→triage 迁移成功且原实例不变', $triage->defect('D5')['status'] === 'triage' && $engine->defect('D5')['status'] === 'open');
tp_check('缺陷迁移事件已记录（默认 actor=系统）', count($triage->timeline()) === count($engine->timeline()) + 1
    && $triage->timeline()[0]['entity_type'] === 'defect'
    && $triage->timeline()[0]['entity_id'] === 'D5'
    && $triage->timeline()[0]['actor'] === '系统');
tp_check('非法缺陷迁移 open→closed 被拒绝', tp_throws(static fn (): RndDeliveryEngine => $engine->withDefectTransition('D5', 'closed'), InvalidArgumentException::class, '状态迁移非法'));
tp_check('终态 closed 不可迁移', tp_throws(static fn (): RndDeliveryEngine => $engine->withDefectTransition('D10', 'open'), InvalidArgumentException::class, '状态迁移非法'));
$blockSnapshot = tp_patch($snapshot, 'defects', 'D1', ['found_in_release' => 'v1.0.0']);
$blockEngine = new RndDeliveryEngine($blockSnapshot, $now);
$blockedRel1 = $blockEngine->releaseReadiness('REL1');
tp_check('阻断缺陷阻断 REL1 发布', $blockedRel1['ready'] === false && str_contains(implode('|', $blockedRel1['blockers']), 'D1'));
tp_check('阻断缺陷按 20 分扣减发布得分', $blockedRel1['score'] === 80);

// ④ 发布就绪度 ---------------------------------------------------------------
echo '④ 发布就绪度' . PHP_EOL;
$rel1 = $engine->releaseReadiness('REL1');
tp_check('REL1 就绪且满分', $rel1['ready'] === true && $rel1['score'] === 100 && $rel1['blockers'] === []);
$rel2 = $engine->releaseReadiness('REL2');
tp_check('REL2 未就绪（需求 + 阻断缺陷，30 分）', $rel2['ready'] === false && count($rel2['blockers']) === 3 && $rel2['score'] === 30);
tp_check('REL2 阻断项包含需求 R1 与缺陷 D1', str_contains(implode('|', $rel2['blockers']), 'R1') && str_contains(implode('|', $rel2['blockers']), 'D1'));
$rel3 = $engine->releaseReadiness('REL3');
tp_check('REL3 未就绪（含阶段门缺失，0 分）', $rel3['ready'] === false && $rel3['score'] === 0 && count($rel3['blockers']) === 5);
tp_check('REL3 阻断项包含开发阶段门', str_contains(implode('|', $rel3['blockers']), '开发'));
$rel4 = $engine->releaseReadiness('REL4');
tp_check('REL4 无关联需求时给出告警但不阻断', $rel4['ready'] === true && $rel4['warnings'] !== []);
tp_check('未知发布就绪度抛异常', tp_throws(static fn (): array => $engine->releaseReadiness('REL404'), InvalidArgumentException::class, '发布不存在'));

// 跨项目缺陷不得阻断本发布（仅同项目 found_in_release 或发布内需求关联才阻断）
$crossSnapshot = RndDemoData::snapshot();
$crossSnapshot['defects'][] = [
    'id' => 'DX', 'defect_no' => 'DEF-20261207-X0X0X', 'project_id' => '2', 'requirement_id' => 'R6',
    'title' => '跨项目阻断缺陷', 'description' => '', 'severity' => 'blocker', 'status' => 'open',
    'owner' => '李工', 'found_in_release' => 'v1.0.0', 'root_cause' => '', 'resolved_in_release' => null,
    'created_at' => '2026-12-07 09:00:00', 'updated_at' => '2026-12-07 09:00:00',
];
$crossEngine = new RndDeliveryEngine($crossSnapshot, $now);
$crossRel1 = $crossEngine->releaseReadiness('REL1');
tp_check('跨项目 blocker（同版本号）不阻断 REL1', $crossRel1['ready'] === true && $crossRel1['blockers'] === []);
tp_check('同项目内该缺陷仍阻断 REL3（需求 R6 关联）', $crossEngine->releaseReadiness('REL3')['ready'] === false
    && str_contains(implode('|', $crossEngine->releaseReadiness('REL3')['blockers']), 'DX'));

// 当天到期不算逾期（日期按自然日比较，不按 00:00 时间点）
$dueSnapshot = RndDemoData::snapshot();
$dueSnapshot['requirements'][] = [
    'id' => 'R99', 'req_no' => 'REQ-20261207-DUEDY', 'project_id' => '1', 'title' => '当天到期需求',
    'description' => '', 'priority' => 'p1', 'status' => 'in_dev', 'owner' => '陈工',
    'acceptance_criteria' => '', 'estimate_points' => 1.0, 'iteration_id' => null, 'release_id' => null,
    'due_date' => '2026-12-07', 'created_at' => '2026-12-01 09:00:00', 'updated_at' => '2026-12-01 09:00:00',
];
$dueEngine = new RndDeliveryEngine($dueSnapshot, '2026-12-07 10:00:00');
tp_check('当天到期需求不计入超期', $dueEngine->metrics()['overdue_requirements'] === 0);
tp_check('当天到期需求不被健康度扣分',
    !str_contains(implode('|', $dueEngine->projectHealth('1')['reasons']), '超期'));

// ⑤ 阶段门就绪度 -------------------------------------------------------------
echo '⑤ 阶段门就绪度（approved / pending / missing）' . PHP_EOL;
$gateApproved = $engine->gateReadiness('3', 'concept');
tp_check('approved 阶段门就绪', $gateApproved['status'] === 'approved' && $gateApproved['ready'] === true && $gateApproved['blockers'] === [] && $gateApproved['label'] === '概念');
$gatePending = $engine->gateReadiness('1', 'launch');
tp_check('pending 阶段门未就绪', $gatePending['status'] === 'pending' && $gatePending['ready'] === false);
$gateMissing = $engine->gateReadiness('2', 'development');
tp_check('missing 阶段门未就绪', $gateMissing['status'] === 'missing' && $gateMissing['ready'] === false && $gateMissing['blockers'] !== []);
$gateWithBlocker = $engine->gateReadiness('1', 'concept');
tp_check('approved 但存在未关闭阻断缺陷时仍不就绪', $gateWithBlocker['status'] === 'approved'
    && $gateWithBlocker['ready'] === false
    && str_contains(implode('|', $gateWithBlocker['blockers']), 'D1'));
tp_check('非法阶段门拒绝', tp_throws(static fn (): array => $engine->gateReadiness('1', 'beta'), InvalidArgumentException::class, '非法阶段门'));
tp_check('未知项目阶段门拒绝', tp_throws(static fn (): array => $engine->gateReadiness('404', 'concept'), InvalidArgumentException::class, '项目不存在'));

// ⑥ 项目健康度 ---------------------------------------------------------------
echo '⑥ 项目健康度' . PHP_EOL;
$health1 = $engine->projectHealth('1');
$health2 = $engine->projectHealth('2');
tp_check('P1 健康等级 healthy', $health1['level'] === 'healthy' && $health1['score'] >= 80);
tp_check('P2 健康分低于 P1', $health2['score'] < $health1['score']);
tp_check('P2 健康等级 watch', $health2['level'] === 'watch');
tp_check('健康度扣分理由为中文列表', $health1['reasons'] !== [] && is_string($health1['reasons'][0]));
$riskHealth = (new RndDeliveryEngine(tp_health_risk_fixture(), $now))->projectHealth('9');
tp_check('多重扣分与 0-100 夹取（34 分 risk）', $riskHealth['score'] === 34 && $riskHealth['level'] === 'risk');
tp_check('未知项目健康度拒绝', tp_throws(static fn (): array => $engine->projectHealth('404'), InvalidArgumentException::class, '项目不存在'));

// ⑦ 研发度量 -----------------------------------------------------------------
echo '⑦ 研发度量' . PHP_EOL;
$metrics = $engine->metrics();
tp_check('项目与活跃项目计数', $metrics['projects'] === 3 && $metrics['active_projects'] === 3);
tp_check('需求 / 发布 / 吞吐计数', $metrics['requirements'] === 12 && $metrics['released_requirements'] === 1 && $metrics['throughput'] === 1);
tp_check('未关闭缺陷与前两级缺陷计数', $metrics['open_defects'] === 5 && $metrics['blocker_defects'] === 2 && $metrics['critical_defects'] === 1);
tp_check('WIP = in_dev 需求 + triage/fixing 缺陷', $metrics['wip'] === 4);
tp_check('velocity 为 closed 迭代均值且大于 0', $metrics['velocity'] === 13.0 && $metrics['velocity'] > 0.0);
tp_check('缺陷密度四舍五入 2 位', $metrics['defect_density'] === 0.42
    && $metrics['defect_density'] === round($metrics['open_defects'] / max(1, $metrics['requirements']), 2));
$readyExpected = 0;
foreach ($engine->releases() as $release) {
    if ($engine->releaseReadiness($release['id'])['ready']) {
        $readyExpected++;
    }
}
tp_check('发布就绪统计与逐发布一致', $metrics['release_ready'] === $readyExpected && $metrics['release_total'] === 4);
tp_check('逾期需求计数', $metrics['overdue_requirements'] === 0);
$metrics2 = $engine->metrics('2');
tp_check('按项目过滤度量', $metrics2['projects'] === 1 && $metrics2['requirements'] === 3 && $metrics2['blocker_defects'] === 1 && $metrics2['release_total'] === 1);
tp_check('未知项目度量拒绝', tp_throws(static fn (): array => $engine->metrics('404'), InvalidArgumentException::class, '项目不存在'));

// ⑧ 迭代报告 -----------------------------------------------------------------
echo '⑧ 迭代报告' . PHP_EOL;
$iteration2 = $engine->iterationReport('IT2');
tp_check('迭代承诺 / 完成 / 剩余点数', $iteration2['committed'] === 21.0 && $iteration2['completed'] === 13.0 && $iteration2['remaining'] === 8.0);
tp_check('迭代未完成需求与未关闭缺陷口径', $iteration2['open_requirements'] === 1 && $iteration2['open_defects'] === 1 && $iteration2['velocity'] === 13.0);
tp_check('有阻断项的迭代不可关闭', $iteration2['can_close'] === false && count($iteration2['blockers']) === 2);
$iteration1 = $engine->iterationReport('IT1');
tp_check('全部完成的迭代可关闭', $iteration1['can_close'] === true && $iteration1['remaining'] === 0.0 && $iteration1['velocity'] === 21.0);
tp_check('未知迭代报告拒绝', tp_throws(static fn (): array => $engine->iterationReport('IT404'), InvalidArgumentException::class, '迭代不存在'));

// ⑨ 需求就绪度 ---------------------------------------------------------------
echo '⑨ 需求就绪度' . PHP_EOL;
$readinessR4 = $engine->requirementReadiness('R4');
tp_check('已验证且无未关闭缺陷的需求就绪', $readinessR4['ready'] === true && $readinessR4['blockers'] === []);
$readinessR1 = $engine->requirementReadiness('R1');
tp_check('开发中需求未就绪（状态 + 缺陷双阻断）', $readinessR1['ready'] === false && count($readinessR1['blockers']) === 2);
tp_check('未关闭缺陷计入需求阻断', str_contains(implode('|', $readinessR1['blockers']), 'D1'));
tp_check('未知需求就绪度拒绝', tp_throws(static fn (): array => $engine->requirementReadiness('R404'), InvalidArgumentException::class, '需求不存在'));

// ⑩ 驾驶舱 / 时间线 / 快照 ---------------------------------------------------
echo '⑩ 驾驶舱 / 时间线 / 快照' . PHP_EOL;
$dashboard = $engine->dashboard();
tp_check('驾驶舱结构完整', isset($dashboard['metrics'], $dashboard['projects'], $dashboard['risks'], $dashboard['gates'], $dashboard['recent_events']));
tp_check('驾驶舱项目摘要（project_no/name/stage_label/status/health）', count($dashboard['projects']) === 3
    && isset($dashboard['projects'][0]['project_no'], $dashboard['projects'][0]['name'], $dashboard['projects'][0]['stage_label'], $dashboard['projects'][0]['status'], $dashboard['projects'][0]['health']['level']));
$riskTypes = array_column($dashboard['risks'], 'type');
tp_check('驾驶舱风险含阻断缺陷与发布阻塞', in_array('blocker_defect', $riskTypes, true) && in_array('release_blocked', $riskTypes, true));
$riskValid = true;
foreach ($dashboard['risks'] as $risk) {
    if (!in_array($risk['type'], ['overdue_requirement', 'blocker_defect', 'gate_missing', 'release_blocked'], true)
        || $risk['message'] === ''
        || !isset($risk['level'], $risk['project_id'])) {
        $riskValid = false;
    }
}
tp_check('驾驶舱风险字段合法', $riskValid);
tp_check('驾驶舱阶段门矩阵覆盖每项目每阶段', count($dashboard['gates']) === count($snapshot['projects']) * count(RndDeliveryEngine::STAGES));
tp_check('驾驶舱指标与 metrics() 一致', $dashboard['metrics'] === $metrics);
tp_check('驾驶舱最近事件最多 5 条', count($dashboard['recent_events']) === min(5, count($engine->timeline())));
$timeline = $engine->timeline();
tp_check('时间线最多 50 条', count($timeline) <= 50);
$sorted = true;
for ($i = 1; $i < count($timeline); $i++) {
    if (strtotime($timeline[$i - 1]['created_at']) < strtotime($timeline[$i]['created_at'])) {
        $sorted = false;
    }
}
tp_check('时间线按 created_at 倒序', $sorted && count($timeline) === count($snapshot['events']));
$projectTimeline = $engine->timeline('1');
$onlyProject = true;
foreach ($projectTimeline as $event) {
    if ($event['project_id'] !== '1') {
        $onlyProject = false;
    }
}
tp_check('时间线支持项目过滤', $onlyProject && count($projectTimeline) === 3);
$manyEvents = $snapshot;
$manyEvents['events'] = [];
for ($i = 1; $i <= 60; $i++) {
    $manyEvents['events'][] = [
        'id' => 'E' . $i,
        'project_id' => '1',
        'entity_type' => 'requirement',
        'entity_id' => 'R1',
        'actor' => '测试',
        'action' => 'created',
        'message' => '事件 ' . $i,
        'created_at' => '2026-11-' . str_pad((string) ((($i - 1) % 28) + 1), 2, '0', STR_PAD_LEFT) . ' 10:00:00',
    ];
}
$manyEngine = new RndDeliveryEngine($manyEvents, $now);
tp_check('时间线截断为最多 50 条', count($manyEngine->timeline()) === 50 && count($manyEngine->timeline('1')) === 50);
$quick = $engine->snapshot();
tp_check('引擎快照聚合', $quick['now'] === $now && count($quick['projects']) === 3 && $quick['metrics']['projects'] === 3 && count($quick['timeline']) === count($snapshot['events']));

// ⑪ 迭代 / 发布迁移 -----------------------------------------------------------
echo '⑪ 迭代 / 发布状态迁移（不可变）' . PHP_EOL;
$activeIteration = $engine->withIterationTransition('IT3', 'active');
$it3After = tp_find($activeIteration->iterations('1'), 'IT3');
$it3Before = tp_find($engine->iterations('1'), 'IT3');
tp_check('迭代 planned→active 且原实例不变', $it3After !== null && $it3Before !== null && $it3After['status'] === 'active' && $it3Before['status'] === 'planned');
tp_check('迭代迁移事件已记录', $activeIteration->timeline()[0]['entity_type'] === 'iteration'
    && $activeIteration->timeline()[0]['entity_id'] === 'IT3'
    && $activeIteration->timeline()[0]['action'] === 'active');
tp_check('已关闭迭代不可再迁移', tp_throws(static fn (): RndDeliveryEngine => $engine->withIterationTransition('IT1', 'active'), InvalidArgumentException::class, '状态迁移非法'));
$releasedRel1 = $engine->withReleaseTransition('REL1', 'released');
$rel1After = tp_find($releasedRel1->releases('1'), 'REL1');
$rel1Before = tp_find($engine->releases('1'), 'REL1');
tp_check('发布 approved→released 且回填发布时间', $rel1After !== null && $rel1Before !== null
    && $rel1After['status'] === 'released' && $rel1After['released_at'] === $now && $rel1Before['status'] === 'approved');
tp_check('发布迁移事件已记录', $releasedRel1->timeline()[0]['entity_type'] === 'release'
    && $releasedRel1->timeline()[0]['action'] === 'released');
tp_check('终态发布不可再迁移', tp_throws(static fn (): RndDeliveryEngine => $releasedRel1->withReleaseTransition('REL1', 'testing'), InvalidArgumentException::class, '状态迁移非法'));

// ⑫ 构造校验 -----------------------------------------------------------------
echo '⑫ 构造校验（重复 id / 非法枚举 / 非法引用 / 非法日期金额）' . PHP_EOL;
tp_check('重复项目 id 拒绝', tp_throws(static fn (): RndDeliveryEngine => new RndDeliveryEngine(tp_append($snapshot, 'projects', $snapshot['projects'][0]), $now), InvalidArgumentException::class, '重复'));
tp_check('重复需求 id 拒绝', tp_throws(static fn (): RndDeliveryEngine => new RndDeliveryEngine(tp_append($snapshot, 'requirements', $snapshot['requirements'][0]), $now), InvalidArgumentException::class, '重复'));
tp_check('重复事件 id 拒绝', tp_throws(static fn (): RndDeliveryEngine => new RndDeliveryEngine(tp_append($snapshot, 'events', $snapshot['events'][0]), $now), InvalidArgumentException::class, '重复'));
tp_check('非法项目类型拒绝', tp_throws(static fn (): RndDeliveryEngine => new RndDeliveryEngine(tp_patch($snapshot, 'projects', '1', ['project_type' => 'x']), $now), InvalidArgumentException::class, '类型非法'));
tp_check('非法项目阶段拒绝', tp_throws(static fn (): RndDeliveryEngine => new RndDeliveryEngine(tp_patch($snapshot, 'projects', '1', ['stage' => 'beta']), $now), InvalidArgumentException::class, '阶段非法'));
tp_check('非法项目状态拒绝', tp_throws(static fn (): RndDeliveryEngine => new RndDeliveryEngine(tp_patch($snapshot, 'projects', '1', ['status' => 'done']), $now), InvalidArgumentException::class, '状态非法'));
tp_check('非法需求优先级拒绝', tp_throws(static fn (): RndDeliveryEngine => new RndDeliveryEngine(tp_patch($snapshot, 'requirements', 'R1', ['priority' => 'urgent']), $now), InvalidArgumentException::class, '优先级非法'));
tp_check('非法需求状态拒绝', tp_throws(static fn (): RndDeliveryEngine => new RndDeliveryEngine(tp_patch($snapshot, 'requirements', 'R1', ['status' => 'doing']), $now), InvalidArgumentException::class, '状态非法'));
tp_check('非法缺陷严重级拒绝', tp_throws(static fn (): RndDeliveryEngine => new RndDeliveryEngine(tp_patch($snapshot, 'defects', 'D1', ['severity' => 'fatal']), $now), InvalidArgumentException::class, '严重级非法'));
tp_check('非法缺陷状态拒绝', tp_throws(static fn (): RndDeliveryEngine => new RndDeliveryEngine(tp_patch($snapshot, 'defects', 'D1', ['status' => 'done']), $now), InvalidArgumentException::class, '状态非法'));
tp_check('非法迭代状态拒绝', tp_throws(static fn (): RndDeliveryEngine => new RndDeliveryEngine(tp_patch($snapshot, 'iterations', 'IT1', ['status' => 'done']), $now), InvalidArgumentException::class, '状态非法'));
tp_check('非法发布状态拒绝', tp_throws(static fn (): RndDeliveryEngine => new RndDeliveryEngine(tp_patch($snapshot, 'releases', 'REL1', ['status' => 'done']), $now), InvalidArgumentException::class, '状态非法'));
tp_check('项目日期格式非法拒绝', tp_throws(static fn (): RndDeliveryEngine => new RndDeliveryEngine(tp_patch($snapshot, 'projects', '1', ['start_date' => '2026/10/01']), $now), InvalidArgumentException::class, '日期格式非法'));
tp_check('目标日期早于开始日期拒绝', tp_throws(static fn (): RndDeliveryEngine => new RndDeliveryEngine(tp_patch($snapshot, 'projects', '1', ['target_date' => '2026-09-01']), $now), InvalidArgumentException::class, '不得早于'));
tp_check('负预算拒绝', tp_throws(static fn (): RndDeliveryEngine => new RndDeliveryEngine(tp_patch($snapshot, 'projects', '1', ['budget_cents' => -1]), $now), InvalidArgumentException::class, '非负'));
tp_check('负需求点数拒绝', tp_throws(static fn (): RndDeliveryEngine => new RndDeliveryEngine(tp_patch($snapshot, 'requirements', 'R1', ['estimate_points' => -1]), $now), InvalidArgumentException::class, '非负'));
tp_check('需求引用不存在迭代拒绝', tp_throws(static fn (): RndDeliveryEngine => new RndDeliveryEngine(tp_patch($snapshot, 'requirements', 'R1', ['iteration_id' => 'IT404']), $now), InvalidArgumentException::class, '迭代不存在'));
tp_check('缺陷引用不存在需求拒绝', tp_throws(static fn (): RndDeliveryEngine => new RndDeliveryEngine(tp_patch($snapshot, 'defects', 'D1', ['requirement_id' => 'R404']), $now), InvalidArgumentException::class, '需求不存在'));
tp_check('评审引用不存在项目拒绝', tp_throws(static fn (): RndDeliveryEngine => new RndDeliveryEngine(tp_append($snapshot, 'reviews', ['id' => 'GRX', 'project_id' => '404', 'gate' => 'concept', 'status' => 'approved']), $now), InvalidArgumentException::class, '项目不存在'));
tp_check('重复阶段门评审拒绝', tp_throws(static fn (): RndDeliveryEngine => new RndDeliveryEngine(tp_append($snapshot, 'reviews', ['id' => 'GRX', 'project_id' => '1', 'gate' => 'concept', 'status' => 'approved']), $now), InvalidArgumentException::class, '重复'));
tp_check('发布版本为空拒绝', tp_throws(static fn (): RndDeliveryEngine => new RndDeliveryEngine(tp_patch($snapshot, 'releases', 'REL1', ['version' => '']), $now), InvalidArgumentException::class, '版本不能为空'));
tp_check('非法当前时间拒绝', tp_throws(static fn (): RndDeliveryEngine => new RndDeliveryEngine($snapshot, 'not-a-time'), InvalidArgumentException::class, '时间格式非法'));
tp_check('非数组输入拒绝', tp_throws(static fn (): RndDeliveryEngine => new RndDeliveryEngine(['projects' => 'bad'], $now), InvalidArgumentException::class, '必须是数组'));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
