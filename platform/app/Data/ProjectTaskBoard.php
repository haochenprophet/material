<?php
declare(strict_types=1);

/**
 * 轻量项目 / 任务领域模型（纯数组，无 DB、无外部服务）。
 *
 * 覆盖：任务拆解（WBS 父子）、依赖、阻塞/解锁、状态机、里程碑、
 * NPI/IPD Stage-Gate 就绪度、SLA/逾期、健康度、阻塞链、下一步可执行任务。
 *
 * 输入与输出均为纯数组；实例不可变，transition()/block()/unblock()
 * 返回新的 ProjectTaskBoard，原实例保持不变。
 *
 * 用法：
 *   $board = new ProjectTaskBoard([
 *       'project'    => ['id' => 'P-1', 'name' => '智能网关 NPI', 'type' => 'npi'],
 *       'tasks'      => [['id' => 'T1', 'title' => '需求评审', 'status' => 'todo']],
 *       'milestones' => [['id' => 'M1', 'name' => '概念冻结', 'required_tasks' => ['T1']]],
 *       'gates'      => [['id' => 'G1', 'name' => '概念门', 'stage' => 'concept',
 *                         'required_tasks' => ['T1'], 'required_milestones' => ['M1']]],
 *   ]);
 */
final class ProjectTaskBoard
{
    public const ST_TODO = 'todo';
    public const ST_DOING = 'doing';
    public const ST_BLOCKED = 'blocked';
    public const ST_DONE = 'done';

    /** @var list<string> */
    public const STATUSES = [self::ST_TODO, self::ST_DOING, self::ST_BLOCKED, self::ST_DONE];

    /**
     * 任务状态机。done 为终态；blocked 只能回到 todo/doing。
     *
     * @var array<string, list<string>>
     */
    public const TRANSITIONS = [
        self::ST_TODO => [self::ST_DOING, self::ST_BLOCKED],
        self::ST_DOING => [self::ST_DONE, self::ST_BLOCKED, self::ST_TODO],
        self::ST_BLOCKED => [self::ST_TODO, self::ST_DOING],
        self::ST_DONE => [],
    ];

    /** @var array<string, int> */
    public const PRIORITY_WEIGHT = ['p0' => 0, 'p1' => 1, 'p2' => 2, 'p3' => 3];

    /** @var array<string, string> NPI/IPD 五阶段内部编码 → 中文标签 */
    public const STAGE_LABELS = [
        'concept' => '概念',
        'plan' => '计划',
        'development' => '开发',
        'validation' => '验证',
        'launch' => '量产',
    ];

    /** @var list<string> */
    public const PROJECT_TYPES = ['npi', 'ipd', 'trade', 'internal'];

    /** @var array<string, mixed> */
    private array $project;
    /** @var array<string, array<string, mixed>> */
    private array $tasks = [];
    /** @var list<string> */
    private array $taskOrder = [];
    /** @var array<string, array<string, mixed>> */
    private array $milestones = [];
    /** @var list<string> */
    private array $milestoneOrder = [];
    /** @var array<string, array<string, mixed>> */
    private array $gates = [];
    /** @var list<string> */
    private array $gateOrder = [];
    private int $slaRiskHours;

    /**
     * @param array{
     *   project?: array<string, mixed>,
     *   tasks?: list<array<string, mixed>>,
     *   milestones?: list<array<string, mixed>>,
     *   gates?: list<array<string, mixed>>
     * } $input
     * @param int $slaRiskHours 进入 at_risk 的剩余小时阈值（默认 24）
     */
    public function __construct(array $input, int $slaRiskHours = 24)
    {
        if ($slaRiskHours < 1 || $slaRiskHours > 720) {
            throw new InvalidArgumentException('SLA 风险窗口必须在 1-720 小时之间');
        }
        $this->slaRiskHours = $slaRiskHours;

        $project = $input['project'] ?? [];
        if (!is_array($project)) {
            throw new InvalidArgumentException('project 必须是数组');
        }
        $type = strtolower(trim((string) ($project['type'] ?? 'npi')));
        if (!in_array($type, self::PROJECT_TYPES, true)) {
            throw new InvalidArgumentException("非法项目类型: {$type}");
        }
        $stage = $this->normalizeStage(
            $project['current_stage'] ?? $project['stage'] ?? 'concept',
            '项目'
        ) ?? 'concept';
        $this->project = [
            'id' => self::normalizeId($project['id'] ?? 'P-1', '项目 id'),
            'code' => trim((string) ($project['code'] ?? '')),
            'name' => trim((string) ($project['name'] ?? '')),
            'type' => $type,
            'owner' => trim((string) ($project['owner'] ?? '')),
            'current_stage' => $stage,
            'start_date' => self::normalizeDate($project['start_date'] ?? null, '项目开始时间'),
            'target_date' => self::normalizeDate($project['target_date'] ?? null, '项目目标时间'),
        ];

        $tasks = $input['tasks'] ?? [];
        if (!is_array($tasks)) {
            throw new InvalidArgumentException('tasks 必须是数组');
        }
        $seq = 0;
        foreach ($tasks as $raw) {
            if (!is_array($raw)) {
                throw new InvalidArgumentException('任务必须是数组');
            }
            $id = self::normalizeId($raw['id'] ?? null, '任务 id');
            if (isset($this->tasks[$id])) {
                throw new InvalidArgumentException("任务 id 重复: {$id}");
            }
            $status = strtolower(trim((string) ($raw['status'] ?? self::ST_TODO)));
            if (!in_array($status, self::STATUSES, true)) {
                throw new InvalidArgumentException("任务 {$id} 状态非法: {$status}");
            }
            $priority = self::normalizePriority($raw['priority'] ?? 'p2', $id);
            if (!isset(self::PRIORITY_WEIGHT[$priority])) {
                throw new InvalidArgumentException("任务 {$id} 优先级非法: {$priority}");
            }
            $dependsOn = [];
            $rawDepends = $raw['depends_on'] ?? [];
            if (!is_array($rawDepends)) {
                throw new InvalidArgumentException("任务 {$id} depends_on 必须是数组");
            }
            foreach ($rawDepends as $dep) {
                $depId = self::normalizeId($dep, "任务 {$id} 的依赖 id");
                if ($depId === $id) {
                    throw new InvalidArgumentException("任务不能依赖自身: {$id}");
                }
                $dependsOn[$depId] = true;
            }
            $parentId = null;
            if (($raw['parent_id'] ?? null) !== null && $raw['parent_id'] !== '') {
                $parentId = self::normalizeId($raw['parent_id'], "任务 {$id} 的父级 id");
                if ($parentId === $id) {
                    throw new InvalidArgumentException("任务不能以自身为父级: {$id}");
                }
            }
            $this->tasks[$id] = [
                'id' => $id,
                'title' => trim((string) ($raw['title'] ?? $id)),
                'status' => $status,
                'owner' => trim((string) ($raw['owner'] ?? '')),
                'priority' => $priority,
                'depends_on' => array_keys($dependsOn),
                'parent_id' => $parentId,
                'due_at' => self::normalizeDate($raw['due_at'] ?? null, "任务 {$id} 截止时间"),
                'stage' => $this->normalizeStage($raw['stage'] ?? null, "任务 {$id}"),
                'blocked_reason' => trim((string) ($raw['blocked_reason'] ?? '')),
                'created_at' => self::normalizeDate($raw['created_at'] ?? null, "任务 {$id} 创建时间"),
                'started_at' => self::normalizeDate($raw['started_at'] ?? null, "任务 {$id} 开始时间"),
                'closed_at' => self::normalizeDate($raw['closed_at'] ?? null, "任务 {$id} 完成时间"),
                'seq' => $seq++,
            ];
            $this->taskOrder[] = $id;
        }

        $milestones = $input['milestones'] ?? [];
        if (!is_array($milestones)) {
            throw new InvalidArgumentException('milestones 必须是数组');
        }
        $seq = 0;
        foreach ($milestones as $raw) {
            if (!is_array($raw)) {
                throw new InvalidArgumentException('里程碑必须是数组');
            }
            $id = self::normalizeId($raw['id'] ?? null, '里程碑 id');
            if (isset($this->milestones[$id])) {
                throw new InvalidArgumentException("里程碑 id 重复: {$id}");
            }
            $this->milestones[$id] = [
                'id' => $id,
                'name' => trim((string) ($raw['name'] ?? $id)),
                'stage' => $this->normalizeStage($raw['stage'] ?? null, "里程碑 {$id}"),
                'due_at' => self::normalizeDate($raw['due_at'] ?? null, "里程碑 {$id} 截止时间"),
                'required_tasks' => self::normalizeIdList($raw['required_tasks'] ?? [], "里程碑 {$id} required_tasks"),
                'seq' => $seq++,
            ];
            $this->milestoneOrder[] = $id;
        }

        $gates = $input['gates'] ?? [];
        if (!is_array($gates)) {
            throw new InvalidArgumentException('gates 必须是数组');
        }
        $seq = 0;
        foreach ($gates as $raw) {
            if (!is_array($raw)) {
                throw new InvalidArgumentException('gate 必须是数组');
            }
            $id = self::normalizeId($raw['id'] ?? null, 'gate id');
            if (isset($this->gates[$id])) {
                throw new InvalidArgumentException("gate id 重复: {$id}");
            }
            $gateStage = $this->normalizeStage($raw['stage'] ?? null, "gate {$id}");
            if ($gateStage === null) {
                throw new InvalidArgumentException("gate {$id} 缺少阶段");
            }
            $this->gates[$id] = [
                'id' => $id,
                'name' => trim((string) ($raw['name'] ?? $id)),
                'stage' => $gateStage,
                'required_tasks' => self::normalizeIdList($raw['required_tasks'] ?? [], "gate {$id} required_tasks"),
                'required_milestones' => self::normalizeIdList($raw['required_milestones'] ?? [], "gate {$id} required_milestones"),
                'seq' => $seq++,
            ];
            $this->gateOrder[] = $id;
        }

        $this->assertDependencyReferences();
        $this->assertAcyclicDependencies();
        $this->assertParentReferences();
        $this->assertAcyclicParents();
    }

    /** @return array<string, mixed> */
    public function project(): array
    {
        return $this->project;
    }

    /** @return list<array<string, mixed>> */
    public function tasks(): array
    {
        return array_map(fn (string $id): array => $this->tasks[$id], $this->taskOrder);
    }

    /** @return array<string, mixed> */
    public function task(string $id): array
    {
        $id = trim($id);
        if (!isset($this->tasks[$id])) {
            throw new InvalidArgumentException("任务不存在: {$id}");
        }
        return $this->tasks[$id];
    }

    public function hasTask(string $id): bool
    {
        return isset($this->tasks[trim($id)]);
    }

    /** @return list<array<string, mixed>> */
    public function milestones(): array
    {
        return array_map(fn (string $id): array => $this->milestones[$id], $this->milestoneOrder);
    }

    /** @return array<string, mixed> */
    public function milestone(string $id): array
    {
        $id = trim($id);
        if (!isset($this->milestones[$id])) {
            throw new InvalidArgumentException("里程碑不存在: {$id}");
        }
        return $this->milestones[$id];
    }

    /** @return list<array<string, mixed>> */
    public function gates(): array
    {
        return array_map(fn (string $id): array => $this->gates[$id], $this->gateOrder);
    }

    /** @return array<string, mixed> */
    public function gate(string $id): array
    {
        $id = trim($id);
        if (!isset($this->gates[$id])) {
            throw new InvalidArgumentException("gate 不存在: {$id}");
        }
        return $this->gates[$id];
    }

    // ---------------------------------------------------------------- 任务拆解

    /** @return list<string> */
    public function children(string $id): array
    {
        $this->task($id);
        $out = [];
        foreach ($this->taskOrder as $taskId) {
            if ($this->tasks[$taskId]['parent_id'] === $id) {
                $out[] = $taskId;
            }
        }
        return $out;
    }

    /** @return list<string> */
    public function roots(): array
    {
        $out = [];
        foreach ($this->taskOrder as $id) {
            if ($this->tasks[$id]['parent_id'] === null) {
                $out[] = $id;
            }
        }
        return $out;
    }

    /** @return list<array<string, mixed>> 按 parent_id 递归展开的 WBS 树 */
    public function taskTree(): array
    {
        $build = function (string $id) use (&$build): array {
            $node = $this->tasks[$id];
            $node['children'] = array_map($build, $this->children($id));
            return $node;
        };
        return array_map($build, $this->roots());
    }

    // ------------------------------------------------------- 依赖 / 阻塞 / 解锁

    /** @return list<string> 直接依赖中尚未完成的 id */
    public function blockedBy(string $id): array
    {
        $task = $this->task($id);
        $out = [];
        foreach ($task['depends_on'] as $dep) {
            if ($this->tasks[$dep]['status'] !== self::ST_DONE) {
                $out[] = $dep;
            }
        }
        return $out;
    }

    public function dependenciesDone(string $id): bool
    {
        return $this->blockedBy($id) === [];
    }

    /** 显式阻塞，或存在未完成依赖；已完成任务永不视为阻塞。 */
    public function isBlocked(string $id): bool
    {
        $task = $this->task($id);
        if ($task['status'] === self::ST_DONE) {
            return false;
        }
        if ($task['status'] === self::ST_BLOCKED) {
            return true;
        }
        return $this->blockedBy($id) !== [];
    }

    /**
     * 阻塞链：从最底层未完成依赖到目标任务的所有路径。
     *
     * @return list<list<string>>，例如 [['T2', 'T3', 'T4']]
     */
    public function blockingChain(string $id): array
    {
        $task = $this->task($id);
        if ($task['status'] === self::ST_DONE) {
            return [];
        }
        $chains = [];
        $this->collectBlockingChains($id, [$id], [$id], $chains);
        return $chains;
    }

    /** @return list<array<string, mixed>> */
    public function blockingChains(?string $now = null): array
    {
        $now = $this->normalizeNow($now);
        $out = [];
        foreach ($this->taskOrder as $id) {
            $task = $this->tasks[$id];
            if ($task['status'] === self::ST_DONE) {
                continue;
            }
            $chains = $this->blockingChain($id);
            $explicit = $task['status'] === self::ST_BLOCKED;
            if ($chains === [] && !$explicit) {
                continue;
            }
            $out[] = [
                'task_id' => $id,
                'title' => $task['title'],
                'owner' => $task['owner'],
                'priority' => $task['priority'],
                'status' => $task['status'],
                'blocked_reason' => $task['blocked_reason'],
                'explicit' => $explicit,
                'overdue' => $this->isOverdue($id, $now),
                'chains' => $chains,
            ];
        }
        return $out;
    }

    // --------------------------------------------------------------- 状态流转

    /** @return list<string> */
    public static function nextStatuses(string $from): array
    {
        if (!in_array($from, self::STATUSES, true)) {
            throw new InvalidArgumentException("非法任务状态: {$from}");
        }
        return self::TRANSITIONS[$from];
    }

    public static function canTransition(string $from, string $to): bool
    {
        return in_array($from, self::STATUSES, true)
            && in_array($to, self::STATUSES, true)
            && $from !== $to
            && in_array($to, self::TRANSITIONS[$from], true);
    }

    /**
     * 返回流转后的新看板；进入 doing/done 前必须依赖全部完成。
     */
    public function transition(string $id, string $to, ?string $at = null): self
    {
        $task = $this->task($id);
        $from = $task['status'];
        $to = strtolower(trim($to));
        if (!in_array($to, self::STATUSES, true)) {
            throw new InvalidArgumentException("非法任务状态: {$to}");
        }
        if ($from === $to) {
            throw new DomainException("任务状态未变化: {$id} 已是 {$to}");
        }
        if (!in_array($to, self::TRANSITIONS[$from], true)) {
            throw new DomainException("非法状态流转: {$id} {$from} → {$to}");
        }
        if (in_array($to, [self::ST_DOING, self::ST_DONE], true)) {
            $blockers = $this->blockedBy($id);
            if ($blockers !== []) {
                throw new DomainException("依赖未完成，任务被阻塞: {$id} ← " . implode(',', $blockers));
            }
        }
        $at = $this->normalizeNow($at);
        $patch = ['status' => $to];
        if ($to === self::ST_DOING && $task['started_at'] === null) {
            $patch['started_at'] = $at;
        }
        if ($to === self::ST_DONE) {
            $patch['closed_at'] = $at;
        }
        if ($to !== self::ST_BLOCKED) {
            $patch['blocked_reason'] = '';
        }
        return $this->withTask($id, $patch);
    }

    /** 显式阻塞任务（todo/doing → blocked）。 */
    public function block(string $id, string $reason = ''): self
    {
        $task = $this->task($id);
        if ($task['status'] === self::ST_DONE) {
            throw new DomainException("已完成任务不能阻塞: {$id}");
        }
        if ($task['status'] === self::ST_BLOCKED) {
            throw new DomainException("任务已处于阻塞状态: {$id}");
        }
        return $this->transition($id, self::ST_BLOCKED)->withTask($id, ['blocked_reason' => trim($reason)]);
    }

    /** 解锁：blocked → todo；仍有未完成依赖时拒绝。 */
    public function unblock(string $id): self
    {
        $task = $this->task($id);
        if ($task['status'] !== self::ST_BLOCKED) {
            throw new DomainException("仅阻塞任务可解锁: {$id}");
        }
        $blockers = $this->blockedBy($id);
        if ($blockers !== []) {
            throw new DomainException("依赖未完成，无法解锁: {$id} ← " . implode(',', $blockers));
        }
        return $this->transition($id, self::ST_TODO);
    }

    // -------------------------------------------------------------- SLA / 逾期

    /** due_at 视为 SLA 截止时间；已完成任务不判逾期。 */
    public function isOverdue(string $id, ?string $now = null): bool
    {
        $task = $this->task($id);
        if ($task['status'] === self::ST_DONE || $task['due_at'] === null) {
            return false;
        }
        return strtotime($task['due_at']) < strtotime($this->normalizeNow($now));
    }

    /** @return list<array<string, mixed>> 按逾期时长倒序 */
    public function overdueTasks(?string $now = null): array
    {
        $nowTs = strtotime($this->normalizeNow($now));
        $out = [];
        foreach ($this->taskOrder as $id) {
            $task = $this->tasks[$id];
            if ($task['status'] === self::ST_DONE || $task['due_at'] === null) {
                continue;
            }
            $dueTs = strtotime($task['due_at']);
            if ($dueTs >= $nowTs) {
                continue;
            }
            $out[] = [
                'id' => $id,
                'title' => $task['title'],
                'owner' => $task['owner'],
                'priority' => $task['priority'],
                'status' => $task['status'],
                'due_at' => $task['due_at'],
                'overdue_hours' => round(($nowTs - $dueTs) / 3600, 1),
            ];
        }
        usort($out, static fn (array $a, array $b): int => $b['overdue_hours'] <=> $a['overdue_hours']);
        return $out;
    }

    /** @return string done|no_sla|overdue|at_risk|on_track */
    public function slaState(string $id, ?string $now = null): string
    {
        $task = $this->task($id);
        if ($task['status'] === self::ST_DONE) {
            return 'done';
        }
        if ($task['due_at'] === null) {
            return 'no_sla';
        }
        $nowTs = strtotime($this->normalizeNow($now));
        $dueTs = strtotime($task['due_at']);
        if ($dueTs < $nowTs) {
            return 'overdue';
        }
        if ($dueTs - $nowTs <= $this->slaRiskHours * 3600) {
            return 'at_risk';
        }
        return 'on_track';
    }

    /** @return array<string, mixed> */
    public function slaSummary(?string $now = null): array
    {
        $now = $this->normalizeNow($now);
        $counts = ['done' => 0, 'overdue' => 0, 'at_risk' => 0, 'on_track' => 0, 'no_sla' => 0];
        $overdue = [];
        $atRisk = [];
        foreach ($this->taskOrder as $id) {
            $state = $this->slaState($id, $now);
            $counts[$state]++;
            if ($state === 'overdue') {
                $overdue[] = $id;
            }
            if ($state === 'at_risk') {
                $atRisk[] = $id;
            }
        }
        return [
            'risk_hours' => $this->slaRiskHours,
            'total' => count($this->taskOrder),
            'done' => $counts['done'],
            'overdue' => $counts['overdue'],
            'at_risk' => $counts['at_risk'],
            'on_track' => $counts['on_track'],
            'no_sla' => $counts['no_sla'],
            'overdue_ids' => $overdue,
            'at_risk_ids' => $atRisk,
        ];
    }

    // ---------------------------------------------------------- 下一步可执行

    /**
     * todo 且直接依赖全部完成的任务，按 p0→p3、due_at 升序（空最后）、载入顺序排序。
     *
     * @return list<array<string, mixed>>
     */
    public function nextExecutableTasks(?string $now = null): array
    {
        $now = $this->normalizeNow($now);
        $out = [];
        foreach ($this->taskOrder as $id) {
            $task = $this->tasks[$id];
            if ($task['status'] !== self::ST_TODO || $this->blockedBy($id) !== []) {
                continue;
            }
            $row = $task;
            $row['overdue'] = $this->isOverdue($id, $now);
            $row['sla_state'] = $this->slaState($id, $now);
            $row['priority_weight'] = self::PRIORITY_WEIGHT[$task['priority']];
            $out[] = $row;
        }
        usort($out, static function (array $a, array $b): int {
            $cmp = self::PRIORITY_WEIGHT[$a['priority']] <=> self::PRIORITY_WEIGHT[$b['priority']];
            if ($cmp !== 0) {
                return $cmp;
            }
            $aDue = $a['due_at'] !== null ? strtotime($a['due_at']) : PHP_INT_MAX;
            $bDue = $b['due_at'] !== null ? strtotime($b['due_at']) : PHP_INT_MAX;
            if ($aDue !== $bDue) {
                return $aDue <=> $bDue;
            }
            return $a['seq'] <=> $b['seq'];
        });
        return $out;
    }

    // -------------------------------------------------------------- 里程碑 / 门禁

    /** @return array<string, mixed> */
    public function milestoneReadiness(string $id, ?string $now = null): array
    {
        $milestone = $this->milestone($id);
        $nowTs = strtotime($this->normalizeNow($now));
        $missing = [];
        $incomplete = [];
        $unmetDependencies = [];
        foreach ($milestone['required_tasks'] as $taskId) {
            if (!isset($this->tasks[$taskId])) {
                $missing[] = $taskId;
                continue;
            }
            if ($this->tasks[$taskId]['status'] !== self::ST_DONE) {
                $incomplete[] = $taskId;
                continue;
            }
            $open = $this->openDependencies($taskId);
            if ($open !== []) {
                $unmetDependencies[$taskId] = $open;
            }
        }
        $complete = $milestone['required_tasks'] !== []
            && $missing === []
            && $incomplete === []
            && $unmetDependencies === [];
        $overdue = !$complete
            && $milestone['due_at'] !== null
            && strtotime($milestone['due_at']) < $nowTs;
        $reasons = [];
        if ($milestone['required_tasks'] === []) {
            $reasons[] = '里程碑未配置验收任务';
        }
        if ($missing !== []) {
            $reasons[] = '缺少任务: ' . implode(',', $missing);
        }
        if ($incomplete !== []) {
            $reasons[] = '未完成任务: ' . implode(',', $incomplete);
        }
        foreach ($unmetDependencies as $taskId => $deps) {
            $reasons[] = "任务 {$taskId} 依赖未完成: " . implode(',', $deps);
        }
        if ($overdue) {
            $reasons[] = '里程碑已逾期';
        }
        return [
            'id' => $id,
            'name' => $milestone['name'],
            'stage' => $milestone['stage'],
            'stage_label' => $milestone['stage'] !== null ? self::STAGE_LABELS[$milestone['stage']] : '',
            'due_at' => $milestone['due_at'],
            'complete' => $complete,
            'overdue' => $overdue,
            'missing_tasks' => $missing,
            'incomplete_tasks' => $incomplete,
            'unmet_dependencies' => $unmetDependencies,
            'reasons' => $reasons,
        ];
    }

    /**
     * Gate 就绪度：必需任务存在且 done、其依赖闭包全部 done、
     * 必需里程碑达成；gate 未配置任何验收对象同样视为未就绪。
     *
     * @return array<string, mixed>
     */
    public function gateReadiness(string $id, ?string $now = null): array
    {
        $gate = $this->gate($id);
        $now = $this->normalizeNow($now);
        $missingTasks = [];
        $incompleteTasks = [];
        $unmetDependencies = [];
        $unmetMilestones = [];
        $configured = $gate['required_tasks'] !== [] || $gate['required_milestones'] !== [];

        foreach ($gate['required_tasks'] as $taskId) {
            if (!isset($this->tasks[$taskId])) {
                $missingTasks[] = $taskId;
                continue;
            }
            if ($this->tasks[$taskId]['status'] !== self::ST_DONE) {
                $incompleteTasks[] = $taskId;
            }
            $open = $this->openDependencies($taskId);
            if ($open !== []) {
                $unmetDependencies[$taskId] = $open;
            }
        }
        foreach ($gate['required_milestones'] as $milestoneId) {
            if (!isset($this->milestones[$milestoneId])) {
                $unmetMilestones[] = ['id' => $milestoneId, 'reasons' => ['里程碑不存在']];
                continue;
            }
            $readiness = $this->milestoneReadiness($milestoneId, $now);
            if (!$readiness['complete']) {
                $unmetMilestones[] = ['id' => $milestoneId, 'reasons' => $readiness['reasons']];
            }
        }

        $ready = $configured
            && $missingTasks === []
            && $incompleteTasks === []
            && $unmetDependencies === []
            && $unmetMilestones === [];
        $reasons = [];
        if (!$configured) {
            $reasons[] = 'gate 未配置验收任务/里程碑';
        }
        if ($missingTasks !== []) {
            $reasons[] = '缺少必需任务: ' . implode(',', $missingTasks);
        }
        if ($incompleteTasks !== []) {
            $reasons[] = '必需任务未完成: ' . implode(',', $incompleteTasks);
        }
        foreach ($unmetDependencies as $taskId => $deps) {
            $reasons[] = "任务 {$taskId} 依赖未完成: " . implode(',', $deps);
        }
        if ($unmetMilestones !== []) {
            $reasons[] = '里程碑未达成: ' . implode(',', array_column($unmetMilestones, 'id'));
        }
        if ($reasons === []) {
            $reasons[] = 'gate 就绪';
        }

        return [
            'id' => $id,
            'name' => $gate['name'],
            'stage' => $gate['stage'],
            'stage_label' => self::STAGE_LABELS[$gate['stage']],
            'required_tasks' => $gate['required_tasks'],
            'required_milestones' => $gate['required_milestones'],
            'ready' => $ready,
            'passed' => $ready,
            'missing_tasks' => $missingTasks,
            'incomplete_tasks' => $incompleteTasks,
            'unmet_dependencies' => $unmetDependencies,
            'unmet_milestones' => $unmetMilestones,
            'reasons' => $reasons,
        ];
    }

    /** @return list<array<string, mixed>> 按 NPI/IPD 阶段顺序排列 */
    public function stageGates(?string $now = null): array
    {
        return array_map(
            fn (array $gate): array => $this->gateReadiness($gate['id'], $now),
            $this->gatesByStage()
        );
    }

    /** @return array<string, mixed>|null 第一个未就绪 gate */
    public function nextGate(?string $now = null): ?array
    {
        foreach ($this->gatesByStage() as $gate) {
            $readiness = $this->gateReadiness($gate['id'], $now);
            if (!$readiness['ready']) {
                return $readiness;
            }
        }
        return null;
    }

    // ---------------------------------------------------------------- 健康度

    /**
     * 健康分 = clamp(完成率 - 逾期数×10 - 有效阻塞数×5, 0, 100)。
     * >=80 green，>=50 amber，否则 red；空项目 0 分 red。
     *
     * @return array<string, mixed>
     */
    public function health(?string $now = null): array
    {
        $now = $this->normalizeNow($now);
        $total = count($this->taskOrder);
        $counts = ['todo' => 0, 'doing' => 0, 'blocked' => 0, 'done' => 0];
        $effectiveBlocked = [];
        $overdue = [];
        foreach ($this->taskOrder as $id) {
            $task = $this->tasks[$id];
            $counts[$task['status']]++;
            if ($task['status'] !== self::ST_DONE && $this->isBlocked($id)) {
                $effectiveBlocked[] = $id;
            }
            if ($this->isOverdue($id, $now)) {
                $overdue[] = $id;
            }
        }
        $done = $counts['done'];
        $progress = $total > 0 ? round($done / $total * 100, 1) : 0.0;
        $score = (int) round(max(0.0, min(100.0, $progress - count($overdue) * 10 - count($effectiveBlocked) * 5)));
        $status = $score >= 80 ? 'green' : ($score >= 50 ? 'amber' : 'red');

        $gates = [];
        $nextGate = null;
        foreach ($this->gatesByStage() as $gate) {
            $readiness = $this->gateReadiness($gate['id'], $now);
            $gates[] = [
                'id' => $gate['id'],
                'name' => $gate['name'],
                'stage' => $gate['stage'],
                'stage_label' => self::STAGE_LABELS[$gate['stage']],
                'ready' => $readiness['ready'],
            ];
            if (!$readiness['ready'] && $nextGate === null) {
                $nextGate = $gate['id'];
            }
        }

        $reasons = [];
        if ($total === 0) {
            $reasons[] = '项目暂无任务';
        }
        if ($overdue !== []) {
            $reasons[] = '任务逾期: ' . count($overdue) . ' 个（' . implode(',', $overdue) . '）';
        }
        if ($effectiveBlocked !== []) {
            $reasons[] = '任务阻塞: ' . count($effectiveBlocked) . ' 个（' . implode(',', $effectiveBlocked) . '）';
        }
        if ($nextGate !== null) {
            $reasons[] = "下一门禁未就绪: {$nextGate}";
        }
        if ($reasons === []) {
            $reasons[] = '项目按计划推进';
        }

        return [
            'project_id' => $this->project['id'],
            'project_name' => $this->project['name'],
            'current_stage' => $this->project['current_stage'],
            'current_stage_label' => self::STAGE_LABELS[$this->project['current_stage']],
            'score' => $score,
            'status' => $status,
            'progress' => $progress,
            'total' => $total,
            'todo' => $counts['todo'],
            'doing' => $counts['doing'],
            'blocked' => $counts['blocked'],
            'blocked_effective' => count($effectiveBlocked),
            'done' => $done,
            'ready_tasks' => count($this->nextExecutableTasks($now)),
            'overdue' => count($overdue),
            'blocked_tasks' => $effectiveBlocked,
            'overdue_tasks' => $overdue,
            'gates' => $gates,
            'next_gate' => $nextGate,
            'reasons' => $reasons,
        ];
    }

    /**
     * 聚合快照，便于页面/JSON 直接输出。
     *
     * @return array<string, mixed>
     */
    public function snapshot(?string $now = null): array
    {
        $now = $this->normalizeNow($now);
        return [
            'project' => $this->project,
            'health' => $this->health($now),
            'gates' => $this->stageGates($now),
            'milestones' => array_map(
                fn (array $milestone): array => $this->milestoneReadiness($milestone['id'], $now),
                $this->milestones()
            ),
            'blocking_chains' => $this->blockingChains($now),
            'next_executable_tasks' => $this->nextExecutableTasks($now),
            'overdue_tasks' => $this->overdueTasks($now),
            'sla' => $this->slaSummary($now),
        ];
    }

    // ---------------------------------------------------------------- 内部实现

    /** @param list<string> $path @param list<string> $stack @param list<list<string>> $chains */
    private function collectBlockingChains(string $id, array $path, array $stack, array &$chains): void
    {
        $blockers = $this->blockedBy($id);
        if ($blockers === []) {
            if (count($path) > 1) {
                $chains[] = array_reverse($path);
            }
            return;
        }
        foreach ($blockers as $blocker) {
            if (in_array($blocker, $stack, true)) {
                continue;
            }
            $nextPath = $path;
            $nextPath[] = $blocker;
            $nextStack = $stack;
            $nextStack[] = $blocker;
            $this->collectBlockingChains($blocker, $nextPath, $nextStack, $chains);
        }
    }

    /** @return list<string> 依赖闭包中所有未完成的任务 id */
    private function openDependencies(string $id, array $visited = []): array
    {
        $visited[$id] = true;
        $open = [];
        foreach ($this->tasks[$id]['depends_on'] as $dep) {
            if (isset($visited[$dep])) {
                continue;
            }
            if ($this->tasks[$dep]['status'] !== self::ST_DONE) {
                $open[$dep] = true;
            }
            foreach ($this->openDependencies($dep, $visited) as $deep) {
                $open[$deep] = true;
            }
        }
        return array_keys($open);
    }

    /** @return list<array<string, mixed>> */
    private function gatesByStage(): array
    {
        $order = array_flip(array_keys(self::STAGE_LABELS));
        $gates = array_map(fn (string $id): array => $this->gates[$id], $this->gateOrder);
        usort($gates, static function (array $a, array $b) use ($order): int {
            $cmp = ($order[$a['stage']] ?? 99) <=> ($order[$b['stage']] ?? 99);
            return $cmp !== 0 ? $cmp : ($a['seq'] <=> $b['seq']);
        });
        return $gates;
    }

    /** @param array<string, mixed> $patch */
    private function withTask(string $id, array $patch): self
    {
        $clone = clone $this;
        $clone->tasks[$id] = array_merge($this->tasks[$id], $patch);
        return $clone;
    }

    private function assertDependencyReferences(): void
    {
        foreach ($this->taskOrder as $id) {
            foreach ($this->tasks[$id]['depends_on'] as $dep) {
                if (!isset($this->tasks[$dep])) {
                    throw new InvalidArgumentException("任务 {$id} 依赖不存在的任务: {$dep}");
                }
            }
        }
    }

    private function assertAcyclicDependencies(): void
    {
        /** @var array<string, int> $state 0=未访问 1=访问中 2=已完成 */
        $state = [];
        $visit = function (string $id) use (&$visit, &$state): void {
            $state[$id] = 1;
            foreach ($this->tasks[$id]['depends_on'] as $dep) {
                if (($state[$dep] ?? 0) === 1) {
                    throw new InvalidArgumentException("检测到循环依赖: {$id} → {$dep}");
                }
                if (($state[$dep] ?? 0) === 0) {
                    $visit($dep);
                }
            }
            $state[$id] = 2;
        };
        foreach (array_keys($this->tasks) as $id) {
            if (($state[$id] ?? 0) === 0) {
                $visit($id);
            }
        }
    }

    private function assertParentReferences(): void
    {
        foreach ($this->taskOrder as $id) {
            $parent = $this->tasks[$id]['parent_id'];
            if ($parent !== null && !isset($this->tasks[$parent])) {
                throw new InvalidArgumentException("任务 {$id} 的父级不存在: {$parent}");
            }
        }
    }

    private function assertAcyclicParents(): void
    {
        foreach ($this->taskOrder as $id) {
            $seen = [$id => true];
            $cursor = $id;
            while (true) {
                $parent = $this->tasks[$cursor]['parent_id'];
                if ($parent === null) {
                    break;
                }
                if (isset($seen[$parent])) {
                    throw new InvalidArgumentException("任务父子关系存在循环: {$id} → {$parent}");
                }
                $seen[$parent] = true;
                $cursor = $parent;
            }
        }
    }

    private static function normalizeId(mixed $value, string $label): string
    {
        if (!is_string($value) && !is_int($value)) {
            throw new InvalidArgumentException("{$label} 必须是非空字符串");
        }
        $id = trim((string) $value);
        if ($id === '') {
            throw new InvalidArgumentException("{$label} 不能为空");
        }
        return $id;
    }

    /**
     * @param mixed $value
     * @return list<string>
     */
    private static function normalizeIdList(mixed $value, string $label): array
    {
        if ($value === null) {
            return [];
        }
        if (!is_array($value)) {
            throw new InvalidArgumentException("{$label} 必须是数组");
        }
        $ids = [];
        foreach ($value as $item) {
            $ids[self::normalizeId($item, $label . ' 元素')] = true;
        }
        return array_keys($ids);
    }

    private static function normalizePriority(mixed $value, string $taskId): string
    {
        if (is_int($value)) {
            return 'p' . $value;
        }
        if (!is_string($value)) {
            throw new InvalidArgumentException("任务 {$taskId} 优先级非法");
        }
        $value = strtolower(trim($value));
        if ($value !== '' && ctype_digit($value)) {
            return 'p' . $value;
        }
        return $value;
    }

    private function normalizeStage(mixed $value, string $label): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!is_string($value)) {
            throw new InvalidArgumentException("{$label} 阶段非法");
        }
        $stage = strtolower(trim($value));
        if ($stage === '') {
            return null;
        }
        if (!isset(self::STAGE_LABELS[$stage])) {
            throw new InvalidArgumentException("{$label} 阶段非法: {$stage}");
        }
        return $stage;
    }

    private static function normalizeDate(mixed $value, string $label): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!is_string($value) && !is_int($value)) {
            throw new InvalidArgumentException("{$label} 必须是时间字符串");
        }
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        $ts = strtotime($value);
        if ($ts === false) {
            throw new InvalidArgumentException("{$label} 格式非法: {$value}");
        }
        return date('Y-m-d H:i:s', $ts);
    }

    private function normalizeNow(?string $now): string
    {
        if ($now === null) {
            return date('Y-m-d H:i:s');
        }
        $now = trim($now);
        if ($now === '') {
            throw new InvalidArgumentException('时间不能为空');
        }
        $ts = strtotime($now);
        if ($ts === false) {
            throw new InvalidArgumentException("时间格式非法: {$now}");
        }
        return date('Y-m-d H:i:s', $ts);
    }
}
