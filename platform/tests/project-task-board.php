<?php
declare(strict_types=1);

/**
 * 项目 / 任务看板领域测试（纯数组，无 DB）。
 * 用法：php material/platform/tests/project-task-board.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo 'CLI only';
    exit(1);
}

require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;

function ptb_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo '  PASS  ' . $label . PHP_EOL;
    } else {
        $fail++;
        echo '  FAIL  ' . $label . ($detail !== '' ? "  ({$detail})" : '') . PHP_EOL;
    }
}

/** @param callable():mixed $fn */
function ptb_throws(callable $fn, string $class, string $needle = ''): bool
{
    try {
        $fn();
    } catch (Throwable $e) {
        return $e instanceof $class && ($needle === '' || str_contains($e->getMessage(), $needle));
    }
    return false;
}

function ptb_fixture(): array
{
    return [
        'project' => [
            'id' => 'P-1',
            'code' => 'NPI-2026-001',
            'name' => '智能网关 NPI',
            'type' => 'npi',
            'owner' => 'pm',
            'current_stage' => 'development',
            'start_date' => '2026-10-01',
            'target_date' => '2026-12-31',
        ],
        'tasks' => [
            ['id' => 'T1', 'title' => '需求评审', 'status' => 'done', 'owner' => 'alice', 'priority' => 'p0', 'stage' => 'concept', 'due_at' => '2026-11-10 18:00:00'],
            ['id' => 'T2', 'title' => 'BOM 设计', 'status' => 'doing', 'owner' => 'bob', 'priority' => 'p1', 'stage' => 'plan', 'depends_on' => ['T1'], 'due_at' => '2026-11-22 18:00:00'],
            ['id' => 'T3', 'title' => '样机验证', 'status' => 'todo', 'owner' => 'carol', 'priority' => 'p0', 'stage' => 'development', 'depends_on' => ['T2'], 'parent_id' => 'T2', 'due_at' => '2026-11-28 18:00:00'],
            ['id' => 'T4', 'title' => '量产放行', 'status' => 'todo', 'owner' => 'dave', 'priority' => 'p2', 'stage' => 'launch', 'depends_on' => ['T3'], 'parent_id' => 'T3', 'due_at' => '2026-12-05 18:00:00'],
            ['id' => 'T5', 'title' => '市场调研', 'status' => 'done', 'owner' => 'erin', 'priority' => 'p3', 'stage' => 'concept', 'due_at' => '2026-11-01 18:00:00'],
            ['id' => 'T6', 'title' => '成本核算', 'status' => 'todo', 'owner' => 'frank', 'priority' => 'p1', 'stage' => 'plan', 'due_at' => '2026-11-27 18:00:00'],
            ['id' => 'T7', 'title' => '供应商询价', 'status' => 'todo', 'owner' => 'grace', 'priority' => 'p0', 'stage' => 'plan', 'due_at' => '2026-11-29 18:00:00'],
            ['id' => 'T8', 'title' => '工艺准备', 'status' => 'todo', 'owner' => 'heidi', 'priority' => 'p3', 'stage' => 'development', 'due_at' => '2026-11-26 06:00:00'],
        ],
        'milestones' => [
            ['id' => 'M1', 'name' => '概念冻结', 'stage' => 'concept', 'required_tasks' => ['T1', 'T5'], 'due_at' => '2026-11-12'],
            ['id' => 'M2', 'name' => '样机通过', 'stage' => 'development', 'required_tasks' => ['T3'], 'due_at' => '2026-11-30'],
        ],
        'gates' => [
            ['id' => 'G1', 'name' => '概念门', 'stage' => 'concept', 'required_tasks' => ['T1', 'T5'], 'required_milestones' => ['M1']],
            ['id' => 'G2', 'name' => '计划门', 'stage' => 'plan', 'required_tasks' => ['T2'], 'required_milestones' => ['M1']],
            ['id' => 'G3', 'name' => '开发门', 'stage' => 'development', 'required_tasks' => ['T3'], 'required_milestones' => ['M2']],
        ],
    ];
}

$now = '2026-11-25 12:00:00';
$board = new ProjectTaskBoard(ptb_fixture());

echo '项目 / 任务看板 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// ---------------------------------------------------------------- 对象与拆解
$project = $board->project();
ptb_check('项目快照', $project['id'] === 'P-1' && $project['type'] === 'npi' && $project['current_stage'] === 'development');
ptb_check('任务载入顺序', count($board->tasks()) === 8 && $board->tasks()[0]['id'] === 'T1');
ptb_check('任务查询', $board->hasTask('T3') && !$board->hasTask('T404') && $board->task('T3')['title'] === '样机验证');
ptb_check('WBS 拆解', $board->children('T2') === ['T3'] && $board->children('T3') === ['T4'] && count($board->roots()) === 6);
$tree = $board->taskTree();
$t2Node = null;
foreach ($tree as $node) {
    if ($node['id'] === 'T2') {
        $t2Node = $node;
    }
}
ptb_check('WBS 树结构', $t2Node !== null && count($t2Node['children']) === 1 && $t2Node['children'][0]['id'] === 'T3');

// ------------------------------------------------------- 依赖 / 阻塞 / 解锁
ptb_check('依赖阻塞判定', $board->isBlocked('T3') && $board->isBlocked('T4') && !$board->isBlocked('T2') && !$board->isBlocked('T1'));
ptb_check('阻塞原因', $board->blockedBy('T3') === ['T2'] && $board->blockedBy('T7') === []);
ptb_check('阻塞链', $board->blockingChain('T4') === [['T2', 'T3', 'T4']] && $board->blockingChain('T2') === []);
ptb_check('阻塞任务不可开始', ptb_throws(fn () => $board->transition('T3', 'doing'), DomainException::class));
ptb_check('下一步可执行任务', array_column($board->nextExecutableTasks($now), 'id') === ['T7', 'T6', 'T8']);
ptb_check('优先级排序', $board->nextExecutableTasks($now)[0]['priority'] === 'p0' && $board->nextExecutableTasks($now)[2]['priority'] === 'p3');

$afterT2 = $board->transition('T2', 'done', '2026-11-25 10:00:00');
ptb_check('依赖完成即解锁', !$afterT2->isBlocked('T3') && $afterT2->nextExecutableTasks($now)[0]['id'] === 'T3');
ptb_check('解锁不污染原快照', $board->task('T2')['status'] === 'doing' && $board->isBlocked('T3'));

$blockedBoard = $board->block('T6', '等待供应商报价');
ptb_check('显式阻塞', $blockedBoard->task('T6')['status'] === 'blocked' && $blockedBoard->task('T6')['blocked_reason'] === '等待供应商报价');
ptb_check('阻塞任务被排除', $blockedBoard->isBlocked('T6') && !in_array('T6', array_column($blockedBoard->nextExecutableTasks($now), 'id'), true));
$unblockedBoard = $blockedBoard->unblock('T6');
ptb_check('显式解锁', $unblockedBoard->task('T6')['status'] === 'todo' && $unblockedBoard->task('T6')['blocked_reason'] === '' && !$unblockedBoard->isBlocked('T6'));

$mini = new ProjectTaskBoard([
    'tasks' => [
        ['id' => 'A', 'title' => '设计', 'status' => 'todo'],
        ['id' => 'B', 'title' => '评审', 'status' => 'blocked', 'depends_on' => ['A'], 'blocked_reason' => '等待设计'],
    ],
]);
ptb_check('依赖未完成不可解锁', ptb_throws(fn () => $mini->unblock('B'), DomainException::class));
$mini2 = $mini->transition('A', 'doing')->transition('A', 'done');
$mini3 = $mini2->unblock('B');
ptb_check('依赖完成后解锁', $mini3->task('B')['status'] === 'todo' && $mini3->task('B')['blocked_reason'] === '');
ptb_check('非法解锁目标', ptb_throws(fn () => $mini3->unblock('A'), DomainException::class));

// ------------------------------------------------------------------ 状态机
$doing = $board->transition('T6', 'doing', '2026-11-25 09:00:00');
$done = $doing->transition('T6', 'done', '2026-11-25 11:00:00');
ptb_check('合法流转 doing→done', $doing->task('T6')['status'] === 'doing' && $doing->task('T6')['started_at'] === '2026-11-25 09:00:00');
ptb_check('完成时间写入', $done->task('T6')['status'] === 'done' && $done->task('T6')['closed_at'] === '2026-11-25 11:00:00');
ptb_check('终态不可回退', ptb_throws(fn () => $board->transition('T1', 'doing'), DomainException::class));
ptb_check('非法状态值', ptb_throws(fn () => new ProjectTaskBoard(['tasks' => [['id' => 'X', 'status' => 'open']]]), InvalidArgumentException::class));

// ------------------------------------------------------------------ 校验
ptb_check('循环依赖拒绝', ptb_throws(
    fn () => new ProjectTaskBoard(['tasks' => [
        ['id' => 'A', 'depends_on' => ['B']],
        ['id' => 'B', 'depends_on' => ['A']],
    ]]),
    InvalidArgumentException::class,
    '循环依赖'
));
ptb_check('自依赖拒绝', ptb_throws(
    fn () => new ProjectTaskBoard(['tasks' => [['id' => 'A', 'depends_on' => ['A']]]]),
    InvalidArgumentException::class,
    '自身'
));
ptb_check('缺失依赖拒绝', ptb_throws(
    fn () => new ProjectTaskBoard(['tasks' => [['id' => 'A', 'depends_on' => ['Z']]]]),
    InvalidArgumentException::class,
    '不存在'
));
ptb_check('父子循环拒绝', ptb_throws(
    fn () => new ProjectTaskBoard(['tasks' => [
        ['id' => 'A', 'parent_id' => 'B'],
        ['id' => 'B', 'parent_id' => 'A'],
    ]]),
    InvalidArgumentException::class,
    '父子关系'
));
ptb_check('任务 id 重复拒绝', ptb_throws(
    fn () => new ProjectTaskBoard(['tasks' => [['id' => 'A'], ['id' => 'A']]]),
    InvalidArgumentException::class,
    '重复'
));
ptb_check('非法优先级拒绝', ptb_throws(
    fn () => new ProjectTaskBoard(['tasks' => [['id' => 'A', 'priority' => 'urgent']]]),
    InvalidArgumentException::class,
    '优先级'
));

// --------------------------------------------------------------- SLA / 逾期
ptb_check('逾期判定', $board->isOverdue('T2', $now) && !$board->isOverdue('T3', $now) && !$board->isOverdue('T5', $now));
$overdue = $board->overdueTasks($now);
ptb_check('逾期任务列表', count($overdue) === 1 && $overdue[0]['id'] === 'T2' && abs($overdue[0]['overdue_hours'] - 66.0) < 0.01);
ptb_check('SLA 状态', $board->slaState('T2', $now) === 'overdue' && $board->slaState('T8', $now) === 'at_risk' && $board->slaState('T3', $now) === 'on_track' && $board->slaState('T5', $now) === 'done');
$sla = $board->slaSummary($now);
ptb_check('SLA 汇总', $sla['total'] === 8 && $sla['overdue'] === 1 && $sla['at_risk'] === 1 && $sla['done'] === 2);

// ----------------------------------------------------------------- 门禁
$g1 = $board->gateReadiness('G1', $now);
ptb_check('gate 通过', $g1['ready'] === true && $g1['passed'] === true && $g1['reasons'] === ['gate 就绪']);
$g2 = $board->gateReadiness('G2', $now);
ptb_check('gate 未通过', $g2['ready'] === false && $g2['incomplete_tasks'] === ['T2'] && $g2['missing_tasks'] === []);
$g3 = $board->gateReadiness('G3', $now);
ptb_check('未完成依赖阻止 gate', $g3['ready'] === false && $g3['unmet_dependencies']['T3'] === ['T2'] && $g3['unmet_milestones'][0]['id'] === 'M2');
$dataDirty = ptb_fixture();
foreach ($dataDirty['tasks'] as $index => $task) {
    if ($task['id'] === 'T3') {
        $dataDirty['tasks'][$index]['status'] = 'done';
    }
}
$dirtyBoard = new ProjectTaskBoard($dataDirty);
$g3Dirty = $dirtyBoard->gateReadiness('G3', $now);
ptb_check('已完成仍受依赖约束', $g3Dirty['ready'] === false && $g3Dirty['incomplete_tasks'] === [] && $g3Dirty['unmet_dependencies']['T3'] === ['T2']);
$dataMissing = ptb_fixture();
$dataMissing['gates'][] = ['id' => 'G4', 'name' => '量产门', 'stage' => 'launch', 'required_tasks' => ['T404'], 'required_milestones' => ['M404']];
$missingGate = new ProjectTaskBoard($dataMissing);
$g4 = $missingGate->gateReadiness('G4', $now);
ptb_check('缺失任务阻止 gate', $g4['ready'] === false && $g4['missing_tasks'] === ['T404'] && array_column($g4['unmet_milestones'], 'id') === ['M404']);
$emptyGate = new ProjectTaskBoard([
    'tasks' => [['id' => 'A', 'title' => 'A', 'status' => 'todo']],
    'gates' => [['id' => 'GX', 'name' => '空门', 'stage' => 'concept']],
]);
$gx = $emptyGate->gateReadiness('GX');
ptb_check('未配置 gate 拒绝', $gx['ready'] === false && str_contains(implode('|', $gx['reasons']), '未配置'));
ptb_check('gate 阶段排序', array_column($board->stageGates($now), 'id') === ['G1', 'G2', 'G3'] && $board->nextGate($now)['id'] === 'G2');
$afterT2Gate = $afterT2->gateReadiness('G2', $now);
ptb_check('任务完成后 gate 放行', $afterT2Gate['ready'] === true && $afterT2Gate['incomplete_tasks'] === []);

// ----------------------------------------------------------------- 健康度
$health = $board->health($now);
ptb_check('健康度计数', $health['total'] === 8 && $health['done'] === 2 && $health['doing'] === 1 && $health['todo'] === 5 && $health['blocked'] === 0);
ptb_check('健康度阻塞与逾期', $health['blocked_effective'] === 2 && $health['overdue'] === 1 && $health['ready_tasks'] === 3);
ptb_check('健康度红灯', $health['status'] === 'red' && $health['score'] === 5 && $health['progress'] === 25.0 && $health['next_gate'] === 'G2');
ptb_check('健康度原因', str_contains(implode('|', $health['reasons']), '任务逾期') && str_contains(implode('|', $health['reasons']), '任务阻塞'));
$healthy = new ProjectTaskBoard([
    'tasks' => [
        ['id' => 'A', 'title' => 'A', 'status' => 'done', 'due_at' => '2026-11-01'],
        ['id' => 'B', 'title' => 'B', 'status' => 'done'],
    ],
    'gates' => [['id' => 'G', 'name' => '概念门', 'stage' => 'concept', 'required_tasks' => ['A', 'B']]],
]);
$healthyHealth = $healthy->health($now);
ptb_check('健康度绿灯', $healthyHealth['score'] === 100 && $healthyHealth['status'] === 'green' && $healthyHealth['next_gate'] === null && $healthyHealth['gates'][0]['ready'] === true);
$emptyHealth = (new ProjectTaskBoard([]))->health($now);
ptb_check('空项目健康度', $emptyHealth['total'] === 0 && $emptyHealth['score'] === 0 && $emptyHealth['status'] === 'red');

// ----------------------------------------------------------------- 汇总输出
$chains = $board->blockingChains($now);
ptb_check('阻塞链输出', count($chains) === 2 && $chains[1]['task_id'] === 'T4' && $chains[1]['chains'] === [['T2', 'T3', 'T4']]);
$snapshot = $board->snapshot($now);
ptb_check('快照结构', array_keys($snapshot) === ['project', 'health', 'gates', 'milestones', 'blocking_chains', 'next_executable_tasks', 'overdue_tasks', 'sla']);
ptb_check('快照内容', count($snapshot['gates']) === 3 && $snapshot['health']['status'] === 'red' && count($snapshot['blocking_chains']) === 2);
ptb_check('状态机查询', ProjectTaskBoard::nextStatuses('blocked') === ['todo', 'doing'] && ProjectTaskBoard::canTransition('todo', 'doing') && !ProjectTaskBoard::canTransition('done', 'doing'));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
