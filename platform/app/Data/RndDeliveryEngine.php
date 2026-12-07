<?php
declare(strict_types=1);

/**
 * 研发交付领域引擎（纯数组，无 DB、无外部服务）。
 *
 * 覆盖研发项目、需求、缺陷、迭代、发布、阶段门评审与研发度量：
 * - 构造时完成校验与归一化（非法类型/状态/迁移/重复 id/引用不存在均抛 InvalidArgumentException）；
 * - with* 状态迁移返回新实例，原实例保持不变，并自动向 events 追加事件（created_at 使用注入的 $now）；
 * - 就绪度、健康度、度量、驾驶舱全部基于纯数组计算，可注入固定时间获得稳定结果。
 *
 * 用法：
 *   $engine = new RndDeliveryEngine(RndDemoData::snapshot(), '2026-12-07 10:00:00');
 *   $rel = $engine->releaseReadiness('REL1');            // 发布就绪度
 *   $next = $engine->withRequirementTransition('R5', 'review', '赵工'); // 不可变迁移
 */
final class RndDeliveryEngine
{
    /** @var list<string> 研发阶段（Stage-Gate 顺序） */
    public const STAGES = ['concept', 'plan', 'development', 'validation', 'launch'];

    /** @var array<string, string> 阶段中文标签 */
    public const STAGE_LABELS = [
        'concept' => '概念',
        'plan' => '计划',
        'development' => '开发',
        'validation' => '验证',
        'launch' => '量产',
    ];

    /** @var list<string> 项目类型 */
    public const PROJECT_TYPES = ['npi', 'ipd', 'platform', 'prestudy'];

    /** @var list<string> 项目状态 */
    public const PROJECT_STATUSES = ['active', 'paused', 'closed'];

    /** @var list<string> 需求状态 */
    public const REQ_STATUSES = ['draft', 'review', 'approved', 'in_dev', 'verified', 'released', 'rejected'];

    /**
     * 需求状态迁移表。
     *
     * @var array<string, list<string>>
     */
    public const REQ_TRANSITIONS = [
        'draft' => ['review'],
        'review' => ['approved', 'rejected'],
        'approved' => ['in_dev', 'rejected'],
        'in_dev' => ['verified'],
        'verified' => ['released'],
        'released' => [],
        'rejected' => ['review'],
    ];

    /** @var list<string> 缺陷状态 */
    public const DEFECT_STATUSES = ['open', 'triage', 'fixing', 'verifying', 'reopened', 'closed', 'rejected'];

    /**
     * 缺陷状态迁移表。
     *
     * @var array<string, list<string>>
     */
    public const DEFECT_TRANSITIONS = [
        'open' => ['triage', 'rejected'],
        'triage' => ['fixing', 'rejected'],
        'fixing' => ['verifying'],
        'verifying' => ['closed', 'reopened'],
        'reopened' => ['triage', 'fixing'],
        'closed' => [],
        'rejected' => [],
    ];

    /** @var list<string> 迭代状态 */
    public const ITERATION_STATUSES = ['planned', 'active', 'closed', 'cancelled'];

    /**
     * 迭代状态迁移表。
     *
     * @var array<string, list<string>>
     */
    public const ITERATION_TRANSITIONS = [
        'planned' => ['active', 'cancelled'],
        'active' => ['closed'],
        'closed' => [],
        'cancelled' => [],
    ];

    /** @var list<string> 发布状态 */
    public const RELEASE_STATUSES = ['draft', 'testing', 'approved', 'released', 'cancelled'];

    /**
     * 发布状态迁移表。
     *
     * @var array<string, list<string>>
     */
    public const RELEASE_TRANSITIONS = [
        'draft' => ['testing', 'cancelled'],
        'testing' => ['approved', 'cancelled'],
        'approved' => ['released'],
        'released' => [],
        'cancelled' => [],
    ];

    /** @var list<string> 缺陷严重级（从高到低） */
    public const SEVERITIES = ['blocker', 'critical', 'major', 'minor'];

    /** @var list<string> 需求优先级（从高到低） */
    public const PRIORITIES = ['p0', 'p1', 'p2', 'p3'];

    /** @var list<string> 阶段门评审状态 */
    public const GATE_STATUSES = ['pending', 'approved', 'rejected'];

    private string $now;

    private int $nowTs;

    /** @var array<string, array<string, mixed>> */
    private array $projects = [];

    /** @var list<string> */
    private array $projectOrder = [];

    /** @var array<string, array<string, mixed>> */
    private array $requirements = [];

    /** @var list<string> */
    private array $requirementOrder = [];

    /** @var array<string, array<string, mixed>> */
    private array $defects = [];

    /** @var list<string> */
    private array $defectOrder = [];

    /** @var array<string, array<string, mixed>> */
    private array $iterations = [];

    /** @var list<string> */
    private array $iterationOrder = [];

    /** @var array<string, array<string, mixed>> */
    private array $releases = [];

    /** @var list<string> */
    private array $releaseOrder = [];

    /** @var list<array<string, mixed>> 阶段门评审（按载入顺序） */
    private array $reviews = [];

    /** @var array<string, int> "project_id|gate" → reviews 下标 */
    private array $reviewIndex = [];

    /** @var list<array<string, mixed>> */
    private array $events = [];

    /** 自动生成事件的最大序号（基于 EV-N） */
    private int $eventSeq = 0;

    /**
     * @param array{
     *   projects?: list<array<string, mixed>>,
     *   requirements?: list<array<string, mixed>>,
     *   defects?: list<array<string, mixed>>,
     *   iterations?: list<array<string, mixed>>,
     *   releases?: list<array<string, mixed>>,
     *   reviews?: list<array<string, mixed>>,
     *   events?: list<array<string, mixed>>
     * } $input
     * @param string|null $now 固定“当前时间”（缺省取系统时间，测试建议注入固定值）
     */
    public function __construct(array $input, ?string $now = null)
    {
        $this->now = self::normalizeNow($now);
        $this->nowTs = (int) strtotime($this->now);

        $this->loadProjects(self::listInput($input, 'projects'));
        $this->loadIterations(self::listInput($input, 'iterations'));
        $this->loadReleases(self::listInput($input, 'releases'));
        $this->loadRequirements(self::listInput($input, 'requirements'));
        $this->loadDefects(self::listInput($input, 'defects'));
        $this->loadReviews(self::listInput($input, 'reviews'));
        $this->loadEvents(self::listInput($input, 'events'));
    }

    // ------------------------------------------------------------------ 读取

    /**
     * 单个项目（含阶段中文标签与健康度摘要）。
     *
     * @return array<string, mixed>
     */
    public function project(string $id): array
    {
        $project = $this->fetchProject($id);
        $project['stage_label'] = self::STAGE_LABELS[$project['stage']];
        $project['health'] = $this->projectHealth($project['id']);
        return $project;
    }

    /** @return list<array<string, mixed>> */
    public function projects(): array
    {
        $out = [];
        foreach ($this->projectOrder as $id) {
            $out[] = $this->project($id);
        }
        return $out;
    }

    /**
     * 需求列表（可按项目过滤）。
     *
     * @return list<array<string, mixed>>
     */
    public function requirements(?string $projectId = null): array
    {
        if ($projectId === null) {
            return $this->allRequirements();
        }
        $project = $this->fetchProject($projectId);
        return $this->requirementsByProject($project['id']);
    }

    /** @return array<string, mixed> */
    public function requirement(string $id): array
    {
        return $this->fetchRequirement($id);
    }

    /**
     * 缺陷列表（可按项目过滤）。
     *
     * @return list<array<string, mixed>>
     */
    public function defects(?string $projectId = null): array
    {
        if ($projectId === null) {
            return $this->allDefects();
        }
        $project = $this->fetchProject($projectId);
        return $this->defectsByProject($project['id']);
    }

    /** @return array<string, mixed> */
    public function defect(string $id): array
    {
        return $this->fetchDefect($id);
    }

    /**
     * 迭代列表（可按项目过滤）。
     *
     * @return list<array<string, mixed>>
     */
    public function iterations(?string $projectId = null): array
    {
        if ($projectId === null) {
            return $this->allIterations();
        }
        $project = $this->fetchProject($projectId);
        $out = [];
        foreach ($this->iterationOrder as $id) {
            if ($this->iterations[$id]['project_id'] === $project['id']) {
                $out[] = $this->iterations[$id];
            }
        }
        return $out;
    }

    /**
     * 发布列表（可按项目过滤）。
     *
     * @return list<array<string, mixed>>
     */
    public function releases(?string $projectId = null): array
    {
        if ($projectId === null) {
            return $this->allReleases();
        }
        $project = $this->fetchProject($projectId);
        $out = [];
        foreach ($this->releaseOrder as $id) {
            if ($this->releases[$id]['project_id'] === $project['id']) {
                $out[] = $this->releases[$id];
            }
        }
        return $out;
    }

    /**
     * 项目阶段门评审列表。
     *
     * @return list<array<string, mixed>>
     */
    public function reviews(string $projectId): array
    {
        $project = $this->fetchProject($projectId);
        $out = [];
        foreach ($this->reviews as $review) {
            if ($review['project_id'] === $project['id']) {
                $out[] = $review;
            }
        }
        return $out;
    }

    /**
     * 事件时间线：按 created_at 倒序、同一时间按 id 倒序，最多 50 条。
     *
     * @return list<array<string, mixed>>
     */
    public function timeline(?string $projectId = null): array
    {
        $rows = [];
        if ($projectId === null) {
            $rows = $this->events;
        } else {
            $project = $this->fetchProject($projectId);
            foreach ($this->events as $event) {
                if (($event['project_id'] ?? '') === $project['id']) {
                    $rows[] = $event;
                }
            }
        }
        usort($rows, static function (array $a, array $b): int {
            $cmp = strcmp((string) $b['created_at'], (string) $a['created_at']);
            if ($cmp !== 0) {
                return $cmp;
            }
            return strnatcmp((string) $b['id'], (string) $a['id']);
        });
        return array_slice($rows, 0, 50);
    }

    // -------------------------------------------------------------- 状态迁移

    /**
     * 需求状态迁移，返回新实例（原实例不变）。
     */
    public function withRequirementTransition(string $id, string $to, ?string $actor = null): self
    {
        $requirement = $this->fetchRequirement($id);
        $to = $this->assertTransition('需求', $requirement, $to, self::REQ_STATUSES, self::REQ_TRANSITIONS);
        $actor = self::normalizeActor($actor);

        $clone = clone $this;
        $clone->requirements[$requirement['id']]['status'] = $to;
        $clone->requirements[$requirement['id']]['updated_at'] = $this->now;
        $clone->appendEvent(
            $requirement['project_id'],
            'requirement',
            $requirement['id'],
            $actor,
            $to,
            "需求 {$requirement['id']}（{$requirement['title']}）状态由 {$requirement['status']} 迁移至 {$to}"
        );
        return $clone;
    }

    /**
     * 缺陷状态迁移，返回新实例（原实例不变）。
     */
    public function withDefectTransition(string $id, string $to, ?string $actor = null): self
    {
        $defect = $this->fetchDefect($id);
        $to = $this->assertTransition('缺陷', $defect, $to, self::DEFECT_STATUSES, self::DEFECT_TRANSITIONS);
        $actor = self::normalizeActor($actor);

        $clone = clone $this;
        $clone->defects[$defect['id']]['status'] = $to;
        $clone->defects[$defect['id']]['updated_at'] = $this->now;
        $clone->appendEvent(
            $defect['project_id'],
            'defect',
            $defect['id'],
            $actor,
            $to,
            "缺陷 {$defect['id']}（{$defect['title']}）状态由 {$defect['status']} 迁移至 {$to}"
        );
        return $clone;
    }

    /**
     * 迭代状态迁移，返回新实例（原实例不变）。
     */
    public function withIterationTransition(string $id, string $to): self
    {
        $iteration = $this->fetchIteration($id);
        $to = $this->assertTransition('迭代', $iteration, $to, self::ITERATION_STATUSES, self::ITERATION_TRANSITIONS);

        $clone = clone $this;
        $clone->iterations[$iteration['id']]['status'] = $to;
        $clone->iterations[$iteration['id']]['updated_at'] = $this->now;
        $clone->appendEvent(
            $iteration['project_id'],
            'iteration',
            $iteration['id'],
            '系统',
            $to,
            "迭代 {$iteration['id']}（{$iteration['name']}）状态由 {$iteration['status']} 迁移至 {$to}"
        );
        return $clone;
    }

    /**
     * 发布状态迁移，返回新实例（原实例不变）；进入 released 时回填 released_at。
     */
    public function withReleaseTransition(string $id, string $to): self
    {
        $release = $this->fetchRelease($id);
        $to = $this->assertTransition('发布', $release, $to, self::RELEASE_STATUSES, self::RELEASE_TRANSITIONS);

        $clone = clone $this;
        $clone->releases[$release['id']]['status'] = $to;
        $clone->releases[$release['id']]['updated_at'] = $this->now;
        if ($to === 'released') {
            $clone->releases[$release['id']]['released_at'] = $this->now;
        }
        $clone->appendEvent(
            $release['project_id'],
            'release',
            $release['id'],
            '系统',
            $to,
            "发布 {$release['id']}（{$release['version']}）状态由 {$release['status']} 迁移至 {$to}"
        );
        return $clone;
    }

    // ------------------------------------------------------------ 就绪度 / 度量

    /**
     * 需求就绪度：状态 verified/released 且无未关闭关联缺陷。
     *
     * @return array{ready: bool, blockers: list<string>, warnings: list<string>}
     */
    public function requirementReadiness(string $id): array
    {
        $requirement = $this->fetchRequirement($id);
        $blockers = [];
        if (!in_array($requirement['status'], ['verified', 'released'], true)) {
            $blockers[] = "需求状态为 {$requirement['status']}，未达到已验证/已发布";
        }
        foreach ($this->defectsForRequirement($requirement['id']) as $defect) {
            if (in_array($defect['status'], ['closed', 'rejected'], true)) {
                continue;
            }
            $blockers[] = "关联缺陷未关闭: {$defect['id']}（{$defect['severity']}，{$defect['status']}）";
        }
        return ['ready' => $blockers === [], 'blockers' => $blockers, 'warnings' => []];
    }

    /**
     * 迭代报告：承诺/完成点数、WIP、速度与可关闭判断。
     *
     * @return array{
     *   iteration: array<string, mixed>,
     *   committed: float,
     *   completed: float,
     *   remaining: float,
     *   open_requirements: int,
     *   open_defects: int,
     *   velocity: float,
     *   can_close: bool,
     *   blockers: list<string>,
     *   warnings: list<string>
     * }
     */
    public function iterationReport(string $id): array
    {
        $iteration = $this->fetchIteration($id);
        $committed = 0.0;
        $completed = 0.0;
        $requirementIds = [];
        $openRequirements = 0;
        $blockers = [];
        foreach ($this->requirementOrder as $requirementId) {
            $requirement = $this->requirements[$requirementId];
            if ($requirement['iteration_id'] !== $iteration['id']) {
                continue;
            }
            $requirementIds[$requirementId] = true;
            $committed += $requirement['estimate_points'];
            if (in_array($requirement['status'], ['verified', 'released'], true)) {
                $completed += $requirement['estimate_points'];
                continue;
            }
            if ($requirement['status'] !== 'rejected') {
                $openRequirements++;
                $blockers[] = "未完成需求: {$requirement['id']} {$requirement['title']}（{$requirement['status']}）";
            }
        }
        $openDefects = 0;
        foreach ($this->defectOrder as $defectId) {
            $defect = $this->defects[$defectId];
            $requirementId = $defect['requirement_id'];
            if ($requirementId === null || !isset($requirementIds[$requirementId])) {
                continue;
            }
            if (in_array($defect['status'], ['closed', 'rejected'], true)) {
                continue;
            }
            $openDefects++;
            $blockers[] = "未关闭缺陷: {$defect['id']} {$defect['title']}（{$defect['severity']}，{$defect['status']}）";
        }
        $warnings = [];
        if ($iteration['planned_points'] > $iteration['capacity_points']) {
            $warnings[] = "计划点数 {$iteration['planned_points']} 超出容量 {$iteration['capacity_points']}";
        }
        return [
            'iteration' => $iteration,
            'committed' => (float) $committed,
            'completed' => (float) $completed,
            'remaining' => (float) ($committed - $completed),
            'open_requirements' => $openRequirements,
            'open_defects' => $openDefects,
            'velocity' => (float) $completed,
            'can_close' => $openRequirements === 0 && $openDefects === 0,
            'blockers' => $blockers,
            'warnings' => $warnings,
        ];
    }

    /**
     * 发布就绪度：需求、缺陷、阶段门评审三类阻断项 + 告警 + 0-100 分。
     *
     * @return array{ready: bool, score: int, blockers: list<string>, warnings: list<string>}
     */
    public function releaseReadiness(string $id): array
    {
        $release = $this->fetchRelease($id);
        $blockers = [];
        $warnings = [];

        $releaseRequirements = [];
        foreach ($this->requirementOrder as $requirementId) {
            $requirement = $this->requirements[$requirementId];
            if ($requirement['release_id'] !== null && $requirement['release_id'] === $release['id']) {
                $releaseRequirements[$requirementId] = $requirement;
            }
        }
        $requirementBlockers = [];
        foreach ($releaseRequirements as $requirement) {
            if (in_array($requirement['status'], ['verified', 'released'], true)) {
                continue;
            }
            $requirementBlockers[] = "发布内需求未验证/未发布: {$requirement['id']} {$requirement['title']}（{$requirement['status']}）";
        }
        $blockers = array_merge($blockers, $requirementBlockers);

        $defectBlockers = [];
        foreach ($this->defectOrder as $defectId) {
            $defect = $this->defects[$defectId];
            if (!in_array($defect['severity'], ['blocker', 'critical'], true)) {
                continue;
            }
            if (in_array($defect['status'], ['closed', 'rejected'], true)) {
                continue;
            }
            $inReleaseRequirements = $defect['requirement_id'] !== null
                && isset($releaseRequirements[$defect['requirement_id']]);
            $sameProject = $defect['project_id'] === $release['project_id'];
            $foundInRelease = $defect['found_in_release'] !== ''
                && $defect['found_in_release'] === $release['version'];
            if (!$inReleaseRequirements && !($sameProject && $foundInRelease)) {
                continue;
            }
            $defectBlockers[] = "发布存在未关闭 {$defect['severity']} 缺陷: {$defect['id']} {$defect['title']}（{$defect['status']}）";
        }
        $blockers = array_merge($blockers, $defectBlockers);

        $gateReview = $this->reviewForGate($release['project_id'], $release['gate']);
        $gateStatus = $gateReview['status'] ?? 'missing';
        $gateBlocked = $gateStatus !== 'approved';
        if ($gateBlocked) {
            $gateLabel = self::STAGE_LABELS[$release['gate']];
            $blockers[] = "发布阶段门评审未通过: {$gateLabel}（{$gateStatus}）";
        }

        if ($release['planned_date'] !== null
            && $release['status'] !== 'released'
            && strtotime($release['planned_date'] . ' 23:59:59') < $this->nowTs) {
            $warnings[] = "计划发布日已过: {$release['planned_date']}";
        }
        if ($releaseRequirements === []) {
            $warnings[] = '发布未关联任何需求';
        }

        $score = 100
            - 25 * count($requirementBlockers)
            - 20 * count($defectBlockers)
            - 15 * ($gateBlocked ? 1 : 0)
            - 5 * count($warnings);
        $score = max(0, min(100, $score));

        return ['ready' => $blockers === [], 'score' => $score, 'blockers' => $blockers, 'warnings' => $warnings];
    }

    /**
     * 阶段门就绪度：评审 approved 且项目无未关闭阻断缺陷才算就绪。
     *
     * @return array{
     *   gate: string,
     *   label: string,
     *   status: 'approved'|'rejected'|'pending'|'missing',
     *   ready: bool,
     *   blockers: list<string>,
     *   warnings: list<string>
     * }
     */
    public function gateReadiness(string $projectId, string $gate): array
    {
        $project = $this->fetchProject($projectId);
        $gate = strtolower(trim($gate));
        if (!in_array($gate, self::STAGES, true)) {
            throw new InvalidArgumentException("非法阶段门: {$gate}");
        }
        $label = self::STAGE_LABELS[$gate];
        $review = $this->reviewForGate($project['id'], $gate);
        $status = $review['status'] ?? 'missing';

        $blockers = [];
        if ($status === 'missing') {
            $blockers[] = "阶段门评审缺失: {$label}";
        } elseif ($status === 'rejected') {
            $blockers[] = "阶段门评审已驳回: {$label}";
        } elseif ($status === 'pending') {
            $blockers[] = "阶段门评审待决策: {$label}";
        }
        foreach ($this->openBlockerDefects($project['id']) as $defect) {
            $blockers[] = "项目存在未关闭阻断缺陷: {$defect['id']} {$defect['title']}";
        }

        $warnings = [];
        $currentIndex = array_search($project['stage'], self::STAGES, true);
        $gateIndex = array_search($gate, self::STAGES, true);
        if ($currentIndex !== false && $gateIndex !== false && $gateIndex > $currentIndex) {
            $currentLabel = self::STAGE_LABELS[$project['stage']];
            $warnings[] = "项目当前处于「{$currentLabel}」阶段，尚未到达「{$label}」阶段";
        }

        return [
            'gate' => $gate,
            'label' => $label,
            'status' => $status,
            'ready' => $status === 'approved' && $blockers === [],
            'blockers' => $blockers,
            'warnings' => $warnings,
        ];
    }

    /**
     * 项目健康度：100 分起按缺陷/逾期/里程碑/预算扣分，夹在 0-100。
     *
     * @return array{score: int, level: 'healthy'|'watch'|'risk', reasons: list<string>}
     */
    public function projectHealth(string $projectId): array
    {
        $project = $this->fetchProject($projectId);
        $score = 100;
        $reasons = [];

        $openDefects = ['blocker' => [], 'critical' => [], 'major' => [], 'minor' => []];
        foreach ($this->defectOrder as $defectId) {
            $defect = $this->defects[$defectId];
            if ($defect['project_id'] !== $project['id']) {
                continue;
            }
            if (in_array($defect['status'], ['closed', 'rejected'], true)) {
                continue;
            }
            $openDefects[$defect['severity']][] = $defect['id'];
        }
        foreach ([
            'blocker' => [15, '阻断'],
            'critical' => [8, '严重'],
            'major' => [3, '一般'],
        ] as $severity => [$penalty, $severityLabel]) {
            $ids = $openDefects[$severity];
            if ($ids === []) {
                continue;
            }
            $count = count($ids);
            $score -= $penalty * $count;
            $reasons[] = "存在未关闭{$severityLabel}缺陷 {$count} 个: " . implode(',', $ids);
        }

        $overdue = [];
        foreach ($this->requirementOrder as $requirementId) {
            $requirement = $this->requirements[$requirementId];
            if ($requirement['project_id'] !== $project['id'] || $requirement['due_date'] === null) {
                continue;
            }
            if (in_array($requirement['status'], ['verified', 'released', 'rejected'], true)) {
                continue;
            }
            if (strtotime($requirement['due_date'] . ' 23:59:59') < $this->nowTs) {
                $overdue[] = $requirement['id'];
            }
        }
        if ($overdue !== []) {
            $score -= 5 * count($overdue);
            $reasons[] = '逾期未完成需求 ' . count($overdue) . ' 个: ' . implode(',', $overdue);
        }

        if ($project['target_date'] !== null
            && $project['stage'] !== 'launch'
            && strtotime($project['target_date'] . ' 23:59:59') < $this->nowTs) {
            $score -= 15;
            $reasons[] = "项目目标日期 {$project['target_date']} 已过且阶段仍为「" . self::STAGE_LABELS[$project['stage']] . '」';
        }

        $gateProblems = $this->precedingGateProblems($project);
        if ($gateProblems !== []) {
            $score -= 5 * count($gateProblems);
            $labels = array_map(static fn (array $row): string => $row['label'] . '(' . $row['status'] . ')', $gateProblems);
            $reasons[] = '前置阶段门评审缺失或未通过: ' . implode('、', $labels);
        }

        if ($project['spent_cents'] > $project['budget_cents']) {
            $score -= 10;
            $reasons[] = "项目已用 {$project['spent_cents']} 分超过预算 {$project['budget_cents']} 分";
        }

        $score = max(0, min(100, $score));
        $level = $score >= 80 ? 'healthy' : ($score >= 60 ? 'watch' : 'risk');
        if ($reasons === []) {
            $reasons[] = '项目健康，无风险项';
        }
        return ['score' => $score, 'level' => $level, 'reasons' => $reasons];
    }

    /**
     * 研发度量（可按项目过滤）。
     *
     * @return array{
     *   projects: int,
     *   active_projects: int,
     *   requirements: int,
     *   released_requirements: int,
     *   open_defects: int,
     *   blocker_defects: int,
     *   critical_defects: int,
     *   wip: int,
     *   velocity: float,
     *   throughput: int,
     *   defect_density: float,
     *   release_ready: int,
     *   release_total: int,
     *   overdue_requirements: int
     * }
     */
    public function metrics(?string $projectId = null): array
    {
        $projectIds = $this->scopeProjectIds($projectId);
        $projectSet = array_flip($projectIds);
        $projects = [];
        foreach ($this->projectOrder as $id) {
            if (isset($projectSet[$id])) {
                $projects[] = $this->projects[$id];
            }
        }
        $requirements = [];
        foreach ($this->requirementOrder as $id) {
            if (isset($projectSet[$this->requirements[$id]['project_id']])) {
                $requirements[] = $this->requirements[$id];
            }
        }
        $defects = [];
        foreach ($this->defectOrder as $id) {
            if (isset($projectSet[$this->defects[$id]['project_id']])) {
                $defects[] = $this->defects[$id];
            }
        }
        $iterations = [];
        foreach ($this->iterationOrder as $id) {
            if (isset($projectSet[$this->iterations[$id]['project_id']])) {
                $iterations[] = $this->iterations[$id];
            }
        }
        $releases = [];
        foreach ($this->releaseOrder as $id) {
            if (isset($projectSet[$this->releases[$id]['project_id']])) {
                $releases[] = $this->releases[$id];
            }
        }

        $activeProjects = 0;
        foreach ($projects as $project) {
            if ($project['status'] === 'active') {
                $activeProjects++;
            }
        }
        $releasedRequirements = 0;
        $overdueRequirements = 0;
        $wip = 0;
        foreach ($requirements as $requirement) {
            if ($requirement['status'] === 'released') {
                $releasedRequirements++;
            }
            if ($requirement['status'] === 'in_dev') {
                $wip++;
            }
            if ($requirement['due_date'] !== null
                && !in_array($requirement['status'], ['verified', 'released', 'rejected'], true)
                && strtotime($requirement['due_date'] . ' 23:59:59') < $this->nowTs) {
                $overdueRequirements++;
            }
        }
        $openDefects = 0;
        $blockerDefects = 0;
        $criticalDefects = 0;
        foreach ($defects as $defect) {
            if (in_array($defect['status'], ['closed', 'rejected'], true)) {
                continue;
            }
            $openDefects++;
            if ($defect['status'] === 'triage' || $defect['status'] === 'fixing') {
                $wip++;
            }
            if ($defect['severity'] === 'blocker') {
                $blockerDefects++;
            } elseif ($defect['severity'] === 'critical') {
                $criticalDefects++;
            }
        }
        $velocityTotal = 0.0;
        $velocityCount = 0;
        foreach ($iterations as $iteration) {
            if ($iteration['status'] !== 'closed') {
                continue;
            }
            $velocityTotal += $this->completedPoints($iteration['id']);
            $velocityCount++;
        }
        $releaseReady = 0;
        foreach ($releases as $release) {
            if ($this->releaseReadiness($release['id'])['ready']) {
                $releaseReady++;
            }
        }

        return [
            'projects' => count($projects),
            'active_projects' => $activeProjects,
            'requirements' => count($requirements),
            'released_requirements' => $releasedRequirements,
            'open_defects' => $openDefects,
            'blocker_defects' => $blockerDefects,
            'critical_defects' => $criticalDefects,
            'wip' => $wip,
            'velocity' => $velocityCount > 0 ? round($velocityTotal / $velocityCount, 1) : 0.0,
            'throughput' => $releasedRequirements,
            'defect_density' => round($openDefects / max(1, count($requirements)), 2),
            'release_ready' => $releaseReady,
            'release_total' => count($releases),
            'overdue_requirements' => $overdueRequirements,
        ];
    }

    /**
     * 研发驾驶舱聚合数据。
     *
     * @return array{
     *   metrics: array<string, mixed>,
     *   projects: list<array<string, mixed>>,
     *   risks: list<array{type: string, project_id: string, message: string, level: string}>,
     *   gates: list<array{project_id: string, gate: string, status: string, ready: bool, label: string}>,
     *   recent_events: list<array<string, mixed>>
     * }
     */
    public function dashboard(): array
    {
        $projectSummaries = [];
        $risks = [];
        foreach ($this->projectOrder as $projectId) {
            $project = $this->projects[$projectId];
            $health = $this->projectHealth($projectId);
            $projectSummaries[] = [
                'id' => $project['id'],
                'project_no' => $project['project_no'],
                'name' => $project['name'],
                'project_type' => $project['project_type'],
                'stage' => $project['stage'],
                'stage_label' => self::STAGE_LABELS[$project['stage']],
                'status' => $project['status'],
                'owner' => $project['owner'],
                'target_date' => $project['target_date'],
                'health' => $health,
                'health_score' => $health['score'],
                'health_level' => $health['level'],
            ];
            foreach ($this->overdueRequirements($project['id']) as $requirement) {
                $risks[] = [
                    'type' => 'overdue_requirement',
                    'project_id' => $project['id'],
                    'message' => "需求 {$requirement['id']} {$requirement['title']} 已逾期（截止 {$requirement['due_date']}）",
                    'level' => in_array($requirement['priority'], ['p0', 'p1'], true) ? 'high' : 'medium',
                ];
            }
            foreach ($this->openBlockerDefects($project['id']) as $defect) {
                $risks[] = [
                    'type' => 'blocker_defect',
                    'project_id' => $project['id'],
                    'message' => "阻断缺陷 {$defect['id']} {$defect['title']} 未关闭（{$defect['status']}）",
                    'level' => 'high',
                ];
            }
            foreach ($this->precedingGateProblems($project) as $problem) {
                $risks[] = [
                    'type' => 'gate_missing',
                    'project_id' => $project['id'],
                    'message' => "阶段门「{$problem['label']}」评审缺失或未通过（{$problem['status']}）",
                    'level' => 'medium',
                ];
            }
        }
        foreach ($this->releaseOrder as $releaseId) {
            $release = $this->releases[$releaseId];
            $readiness = $this->releaseReadiness($release['id']);
            if ($readiness['ready']) {
                continue;
            }
            $risks[] = [
                'type' => 'release_blocked',
                'project_id' => $release['project_id'],
                'message' => "发布 {$release['id']}（{$release['version']} {$release['name']}）未就绪，阻断项 " . count($readiness['blockers']) . ' 个',
                'level' => 'high',
            ];
        }

        $gates = [];
        foreach ($this->projectOrder as $projectId) {
            foreach (self::STAGES as $gate) {
                $readiness = $this->gateReadiness($projectId, $gate);
                $gates[] = [
                    'project_id' => $projectId,
                    'gate' => $readiness['gate'],
                    'label' => $readiness['label'],
                    'status' => $readiness['status'],
                    'ready' => $readiness['ready'],
                ];
            }
        }

        return [
            'metrics' => $this->metrics(),
            'projects' => $projectSummaries,
            'risks' => $risks,
            'gates' => $gates,
            'recent_events' => array_slice($this->timeline(), 0, 5),
        ];
    }

    /**
     * 引擎快照（页面/灰度直接输出用）。
     *
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        return [
            'now' => $this->now,
            'metrics' => $this->metrics(),
            'projects' => $this->projects(),
            'requirements' => $this->requirements(),
            'defects' => $this->defects(),
            'iterations' => $this->iterations(),
            'releases' => $this->releases(),
            'reviews' => $this->allReviews(),
            'timeline' => $this->timeline(),
            'dashboard' => $this->dashboard(),
        ];
    }

    // ---------------------------------------------------------------- 内部实现

    /**
     * @param array<string, mixed> $entity
     * @param list<string> $statuses
     * @param array<string, list<string>> $transitions
     */
    private function assertTransition(string $label, array $entity, string $to, array $statuses, array $transitions): string
    {
        $to = strtolower(trim($to));
        if (!in_array($to, $statuses, true)) {
            throw new InvalidArgumentException("非法{$label}状态: {$to}");
        }
        $from = (string) $entity['status'];
        if (!in_array($to, $transitions[$from] ?? [], true)) {
            throw new InvalidArgumentException("状态迁移非法: {$label} {$entity['id']} {$from} → {$to}");
        }
        return $to;
    }

    private function appendEvent(
        string $projectId,
        string $entityType,
        string $entityId,
        string $actor,
        string $action,
        string $message
    ): void {
        $this->eventSeq++;
        $this->events[] = [
            'id' => 'EV-' . $this->eventSeq,
            'project_id' => $projectId,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'actor' => $actor,
            'action' => $action,
            'message' => $message,
            'created_at' => $this->now,
        ];
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function loadProjects(array $rows): void
    {
        $projectNos = [];
        foreach ($rows as $raw) {
            if (!is_array($raw)) {
                throw new InvalidArgumentException('项目必须是数组');
            }
            $id = self::normalizeId($raw['id'] ?? null, '项目 id');
            if (isset($this->projects[$id])) {
                throw new InvalidArgumentException("项目 id 重复: {$id}");
            }
            $projectNo = self::normalizeText($raw['project_no'] ?? '', "项目 {$id} 编号");
            if ($projectNo !== '') {
                if (isset($projectNos[$projectNo])) {
                    throw new InvalidArgumentException("项目编号重复: {$projectNo}");
                }
                $projectNos[$projectNo] = true;
            }
            $projectType = strtolower(self::normalizeText($raw['project_type'] ?? 'npi', "项目 {$id} 类型"));
            if (!in_array($projectType, self::PROJECT_TYPES, true)) {
                throw new InvalidArgumentException("项目 {$id} 类型非法: {$projectType}");
            }
            $stage = strtolower(self::normalizeText($raw['stage'] ?? 'concept', "项目 {$id} 阶段"));
            if (!in_array($stage, self::STAGES, true)) {
                throw new InvalidArgumentException("项目 {$id} 阶段非法: {$stage}");
            }
            $status = strtolower(self::normalizeText($raw['status'] ?? 'active', "项目 {$id} 状态"));
            if (!in_array($status, self::PROJECT_STATUSES, true)) {
                throw new InvalidArgumentException("项目 {$id} 状态非法: {$status}");
            }
            $startDate = self::normalizeDate($raw['start_date'] ?? null, "项目 {$id} 开始日期");
            $targetDate = self::normalizeDate($raw['target_date'] ?? null, "项目 {$id} 目标日期");
            if ($startDate !== null && $targetDate !== null && strtotime($targetDate) < strtotime($startDate)) {
                throw new InvalidArgumentException("项目 {$id} 目标日期不得早于开始日期");
            }
            $this->projects[$id] = [
                'id' => $id,
                'project_no' => $projectNo,
                'name' => self::normalizeText($raw['name'] ?? $id, "项目 {$id} 名称"),
                'project_type' => $projectType,
                'stage' => $stage,
                'status' => $status,
                'owner' => self::normalizeText($raw['owner'] ?? '', "项目 {$id} 负责人"),
                'start_date' => $startDate,
                'target_date' => $targetDate,
                'budget_cents' => self::normalizeCents($raw['budget_cents'] ?? 0, "项目 {$id} 预算"),
                'spent_cents' => self::normalizeCents($raw['spent_cents'] ?? 0, "项目 {$id} 已用"),
                'created_at' => self::normalizeDateTime($raw['created_at'] ?? null, "项目 {$id} 创建时间", $this->now),
                'updated_at' => self::normalizeDateTime($raw['updated_at'] ?? null, "项目 {$id} 更新时间", $this->now),
            ];
            $this->projectOrder[] = $id;
        }
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function loadIterations(array $rows): void
    {
        $iterationNos = [];
        foreach ($rows as $raw) {
            if (!is_array($raw)) {
                throw new InvalidArgumentException('迭代必须是数组');
            }
            $id = self::normalizeId($raw['id'] ?? null, '迭代 id');
            if (isset($this->iterations[$id])) {
                throw new InvalidArgumentException("迭代 id 重复: {$id}");
            }
            $projectId = self::normalizeId($raw['project_id'] ?? null, "迭代 {$id} 所属项目");
            if (!isset($this->projects[$projectId])) {
                throw new InvalidArgumentException("迭代 {$id} 引用的项目不存在: {$projectId}");
            }
            $iterationNo = self::normalizeText($raw['iteration_no'] ?? '', "迭代 {$id} 编号");
            if ($iterationNo !== '') {
                if (isset($iterationNos[$iterationNo])) {
                    throw new InvalidArgumentException("迭代编号重复: {$iterationNo}");
                }
                $iterationNos[$iterationNo] = true;
            }
            $status = strtolower(self::normalizeText($raw['status'] ?? 'planned', "迭代 {$id} 状态"));
            if (!in_array($status, self::ITERATION_STATUSES, true)) {
                throw new InvalidArgumentException("迭代 {$id} 状态非法: {$status}");
            }
            $startDate = self::normalizeDate($raw['start_date'] ?? null, "迭代 {$id} 开始日期");
            $endDate = self::normalizeDate($raw['end_date'] ?? null, "迭代 {$id} 结束日期");
            if ($startDate !== null && $endDate !== null && strtotime($endDate) < strtotime($startDate)) {
                throw new InvalidArgumentException("迭代 {$id} 结束日期不得早于开始日期");
            }
            $this->iterations[$id] = [
                'id' => $id,
                'iteration_no' => $iterationNo,
                'project_id' => $projectId,
                'name' => self::normalizeText($raw['name'] ?? $id, "迭代 {$id} 名称"),
                'goal' => self::normalizeText($raw['goal'] ?? '', "迭代 {$id} 目标"),
                'status' => $status,
                'capacity_points' => self::normalizeNumber($raw['capacity_points'] ?? 0, "迭代 {$id} 容量点数"),
                'planned_points' => self::normalizeNumber($raw['planned_points'] ?? 0, "迭代 {$id} 计划点数"),
                'start_date' => $startDate,
                'end_date' => $endDate,
                'created_at' => self::normalizeDateTime($raw['created_at'] ?? null, "迭代 {$id} 创建时间", $this->now),
                'updated_at' => self::normalizeDateTime($raw['updated_at'] ?? null, "迭代 {$id} 更新时间", $this->now),
            ];
            $this->iterationOrder[] = $id;
        }
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function loadReleases(array $rows): void
    {
        $releaseNos = [];
        foreach ($rows as $raw) {
            if (!is_array($raw)) {
                throw new InvalidArgumentException('发布必须是数组');
            }
            $id = self::normalizeId($raw['id'] ?? null, '发布 id');
            if (isset($this->releases[$id])) {
                throw new InvalidArgumentException("发布 id 重复: {$id}");
            }
            $projectId = self::normalizeId($raw['project_id'] ?? null, "发布 {$id} 所属项目");
            if (!isset($this->projects[$projectId])) {
                throw new InvalidArgumentException("发布 {$id} 引用的项目不存在: {$projectId}");
            }
            $releaseNo = self::normalizeText($raw['release_no'] ?? '', "发布 {$id} 编号");
            if ($releaseNo !== '') {
                if (isset($releaseNos[$releaseNo])) {
                    throw new InvalidArgumentException("发布编号重复: {$releaseNo}");
                }
                $releaseNos[$releaseNo] = true;
            }
            $version = self::normalizeText($raw['version'] ?? '', "发布 {$id} 版本");
            if ($version === '') {
                throw new InvalidArgumentException("发布 {$id} 版本不能为空");
            }
            $status = strtolower(self::normalizeText($raw['status'] ?? 'draft', "发布 {$id} 状态"));
            if (!in_array($status, self::RELEASE_STATUSES, true)) {
                throw new InvalidArgumentException("发布 {$id} 状态非法: {$status}");
            }
            $gate = strtolower(self::normalizeText($raw['gate'] ?? 'concept', "发布 {$id} 阶段门"));
            if (!in_array($gate, self::STAGES, true)) {
                throw new InvalidArgumentException("发布 {$id} 阶段门非法: {$gate}");
            }
            $this->releases[$id] = [
                'id' => $id,
                'release_no' => $releaseNo,
                'project_id' => $projectId,
                'version' => $version,
                'name' => self::normalizeText($raw['name'] ?? $id, "发布 {$id} 名称"),
                'status' => $status,
                'gate' => $gate,
                'planned_date' => self::normalizeDate($raw['planned_date'] ?? null, "发布 {$id} 计划日期"),
                'released_at' => self::normalizeDateTime($raw['released_at'] ?? null, "发布 {$id} 发布时间"),
                'notes' => self::normalizeText($raw['notes'] ?? '', "发布 {$id} 备注"),
                'created_at' => self::normalizeDateTime($raw['created_at'] ?? null, "发布 {$id} 创建时间", $this->now),
                'updated_at' => self::normalizeDateTime($raw['updated_at'] ?? null, "发布 {$id} 更新时间", $this->now),
            ];
            $this->releaseOrder[] = $id;
        }
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function loadRequirements(array $rows): void
    {
        $requirementNos = [];
        foreach ($rows as $raw) {
            if (!is_array($raw)) {
                throw new InvalidArgumentException('需求必须是数组');
            }
            $id = self::normalizeId($raw['id'] ?? null, '需求 id');
            if (isset($this->requirements[$id])) {
                throw new InvalidArgumentException("需求 id 重复: {$id}");
            }
            $projectId = self::normalizeId($raw['project_id'] ?? null, "需求 {$id} 所属项目");
            if (!isset($this->projects[$projectId])) {
                throw new InvalidArgumentException("需求 {$id} 引用的项目不存在: {$projectId}");
            }
            $requirementNo = self::normalizeText($raw['req_no'] ?? '', "需求 {$id} 编号");
            if ($requirementNo !== '') {
                if (isset($requirementNos[$requirementNo])) {
                    throw new InvalidArgumentException("需求编号重复: {$requirementNo}");
                }
                $requirementNos[$requirementNo] = true;
            }
            $iterationId = self::normalizeOptionalId($raw['iteration_id'] ?? null, "需求 {$id} 迭代");
            if ($iterationId !== null && !isset($this->iterations[$iterationId])) {
                throw new InvalidArgumentException("需求 {$id} 引用的迭代不存在: {$iterationId}");
            }
            $releaseId = self::normalizeOptionalId($raw['release_id'] ?? null, "需求 {$id} 发布");
            if ($releaseId !== null && !isset($this->releases[$releaseId])) {
                throw new InvalidArgumentException("需求 {$id} 引用的发布不存在: {$releaseId}");
            }
            $priority = strtolower(self::normalizeText($raw['priority'] ?? 'p2', "需求 {$id} 优先级"));
            if (!in_array($priority, self::PRIORITIES, true)) {
                throw new InvalidArgumentException("需求 {$id} 优先级非法: {$priority}");
            }
            $status = strtolower(self::normalizeText($raw['status'] ?? 'draft', "需求 {$id} 状态"));
            if (!in_array($status, self::REQ_STATUSES, true)) {
                throw new InvalidArgumentException("需求 {$id} 状态非法: {$status}");
            }
            $this->requirements[$id] = [
                'id' => $id,
                'req_no' => $requirementNo,
                'project_id' => $projectId,
                'title' => self::normalizeText($raw['title'] ?? $id, "需求 {$id} 标题"),
                'description' => self::normalizeText($raw['description'] ?? '', "需求 {$id} 描述"),
                'priority' => $priority,
                'status' => $status,
                'owner' => self::normalizeText($raw['owner'] ?? '', "需求 {$id} 负责人"),
                'acceptance_criteria' => self::normalizeText($raw['acceptance_criteria'] ?? '', "需求 {$id} 验收标准"),
                'estimate_points' => self::normalizeNumber($raw['estimate_points'] ?? 0, "需求 {$id} 估算点数"),
                'iteration_id' => $iterationId,
                'release_id' => $releaseId,
                'due_date' => self::normalizeDate($raw['due_date'] ?? null, "需求 {$id} 截止日期"),
                'created_at' => self::normalizeDateTime($raw['created_at'] ?? null, "需求 {$id} 创建时间", $this->now),
                'updated_at' => self::normalizeDateTime($raw['updated_at'] ?? null, "需求 {$id} 更新时间", $this->now),
            ];
            $this->requirementOrder[] = $id;
        }
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function loadDefects(array $rows): void
    {
        $defectNos = [];
        foreach ($rows as $raw) {
            if (!is_array($raw)) {
                throw new InvalidArgumentException('缺陷必须是数组');
            }
            $id = self::normalizeId($raw['id'] ?? null, '缺陷 id');
            if (isset($this->defects[$id])) {
                throw new InvalidArgumentException("缺陷 id 重复: {$id}");
            }
            $projectId = self::normalizeId($raw['project_id'] ?? null, "缺陷 {$id} 所属项目");
            if (!isset($this->projects[$projectId])) {
                throw new InvalidArgumentException("缺陷 {$id} 引用的项目不存在: {$projectId}");
            }
            $requirementId = self::normalizeOptionalId($raw['requirement_id'] ?? null, "缺陷 {$id} 关联需求");
            if ($requirementId !== null && !isset($this->requirements[$requirementId])) {
                throw new InvalidArgumentException("缺陷 {$id} 引用的需求不存在: {$requirementId}");
            }
            $defectNo = self::normalizeText($raw['defect_no'] ?? '', "缺陷 {$id} 编号");
            if ($defectNo !== '') {
                if (isset($defectNos[$defectNo])) {
                    throw new InvalidArgumentException("缺陷编号重复: {$defectNo}");
                }
                $defectNos[$defectNo] = true;
            }
            $severity = strtolower(self::normalizeText($raw['severity'] ?? 'major', "缺陷 {$id} 严重级"));
            if (!in_array($severity, self::SEVERITIES, true)) {
                throw new InvalidArgumentException("缺陷 {$id} 严重级非法: {$severity}");
            }
            $status = strtolower(self::normalizeText($raw['status'] ?? 'open', "缺陷 {$id} 状态"));
            if (!in_array($status, self::DEFECT_STATUSES, true)) {
                throw new InvalidArgumentException("缺陷 {$id} 状态非法: {$status}");
            }
            $this->defects[$id] = [
                'id' => $id,
                'defect_no' => $defectNo,
                'project_id' => $projectId,
                'requirement_id' => $requirementId,
                'title' => self::normalizeText($raw['title'] ?? $id, "缺陷 {$id} 标题"),
                'description' => self::normalizeText($raw['description'] ?? '', "缺陷 {$id} 描述"),
                'severity' => $severity,
                'status' => $status,
                'owner' => self::normalizeText($raw['owner'] ?? '', "缺陷 {$id} 负责人"),
                'found_in_release' => self::normalizeText($raw['found_in_release'] ?? '', "缺陷 {$id} 发现版本"),
                'root_cause' => self::normalizeText($raw['root_cause'] ?? '', "缺陷 {$id} 根因"),
                'resolved_in_release' => self::normalizeText($raw['resolved_in_release'] ?? '', "缺陷 {$id} 修复版本"),
                'created_at' => self::normalizeDateTime($raw['created_at'] ?? null, "缺陷 {$id} 创建时间", $this->now),
                'updated_at' => self::normalizeDateTime($raw['updated_at'] ?? null, "缺陷 {$id} 更新时间", $this->now),
            ];
            $this->defectOrder[] = $id;
        }
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function loadReviews(array $rows): void
    {
        foreach ($rows as $raw) {
            if (!is_array($raw)) {
                throw new InvalidArgumentException('阶段门评审必须是数组');
            }
            $id = self::normalizeId($raw['id'] ?? null, '阶段门评审 id');
            $projectId = self::normalizeId($raw['project_id'] ?? null, "阶段门评审 {$id} 所属项目");
            if (!isset($this->projects[$projectId])) {
                throw new InvalidArgumentException("阶段门评审 {$id} 引用的项目不存在: {$projectId}");
            }
            $gate = strtolower(self::normalizeText($raw['gate'] ?? '', "阶段门评审 {$id} 阶段门"));
            if (!in_array($gate, self::STAGES, true)) {
                throw new InvalidArgumentException("阶段门评审 {$id} 阶段门非法: {$gate}");
            }
            $status = strtolower(self::normalizeText($raw['status'] ?? 'pending', "阶段门评审 {$id} 状态"));
            if (!in_array($status, self::GATE_STATUSES, true)) {
                throw new InvalidArgumentException("阶段门评审 {$id} 状态非法: {$status}");
            }
            $key = $projectId . '|' . $gate;
            if (isset($this->reviewIndex[$key])) {
                throw new InvalidArgumentException("阶段门评审重复: 项目 {$projectId} 阶段门 {$gate}");
            }
            $review = [
                'id' => $id,
                'project_id' => $projectId,
                'gate' => $gate,
                'status' => $status,
                'reviewer' => self::normalizeText($raw['reviewer'] ?? '', "阶段门评审 {$id} 评审人"),
                'decision_note' => self::normalizeText($raw['decision_note'] ?? '', "阶段门评审 {$id} 结论"),
                'decided_at' => self::normalizeDateTime($raw['decided_at'] ?? null, "阶段门评审 {$id} 决策时间"),
                'created_at' => self::normalizeDateTime($raw['created_at'] ?? null, "阶段门评审 {$id} 创建时间", $this->now),
            ];
            $this->reviewIndex[$key] = count($this->reviews);
            $this->reviews[] = $review;
        }
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function loadEvents(array $rows): void
    {
        $seen = [];
        foreach ($rows as $raw) {
            if (!is_array($raw)) {
                throw new InvalidArgumentException('事件必须是数组');
            }
            $id = self::normalizeId($raw['id'] ?? null, '事件 id');
            if (isset($seen[$id])) {
                throw new InvalidArgumentException("事件 id 重复: {$id}");
            }
            $seen[$id] = true;
            $actor = self::normalizeActor($raw['actor'] ?? null);
            $this->events[] = [
                'id' => $id,
                'project_id' => self::normalizeText($raw['project_id'] ?? '', "事件 {$id} 项目"),
                'entity_type' => strtolower(self::normalizeText($raw['entity_type'] ?? 'project', "事件 {$id} 实体类型")),
                'entity_id' => self::normalizeText($raw['entity_id'] ?? '', "事件 {$id} 实体 id"),
                'actor' => $actor,
                'action' => self::normalizeText($raw['action'] ?? '', "事件 {$id} 动作"),
                'message' => self::normalizeText($raw['message'] ?? '', "事件 {$id} 消息"),
                'created_at' => self::normalizeDateTime($raw['created_at'] ?? null, "事件 {$id} 时间", $this->now),
            ];
            if (preg_match('/^EV-(\d+)$/', $id, $matches) === 1) {
                $this->eventSeq = max($this->eventSeq, (int) $matches[1]);
            }
        }
    }

    /** @return array<string, mixed> */
    private function fetchProject(string $id): array
    {
        $id = trim($id);
        if ($id === '') {
            throw new InvalidArgumentException('项目 id 不能为空');
        }
        if (!isset($this->projects[$id])) {
            throw new InvalidArgumentException("项目不存在: {$id}");
        }
        return $this->projects[$id];
    }

    /** @return array<string, mixed> */
    private function fetchRequirement(string $id): array
    {
        $id = trim($id);
        if (!isset($this->requirements[$id])) {
            throw new InvalidArgumentException("需求不存在: {$id}");
        }
        return $this->requirements[$id];
    }

    /** @return array<string, mixed> */
    private function fetchDefect(string $id): array
    {
        $id = trim($id);
        if (!isset($this->defects[$id])) {
            throw new InvalidArgumentException("缺陷不存在: {$id}");
        }
        return $this->defects[$id];
    }

    /** @return array<string, mixed> */
    private function fetchIteration(string $id): array
    {
        $id = trim($id);
        if (!isset($this->iterations[$id])) {
            throw new InvalidArgumentException("迭代不存在: {$id}");
        }
        return $this->iterations[$id];
    }

    /** @return array<string, mixed> */
    private function fetchRelease(string $id): array
    {
        $id = trim($id);
        if (!isset($this->releases[$id])) {
            throw new InvalidArgumentException("发布不存在: {$id}");
        }
        return $this->releases[$id];
    }

    /** @return list<array<string, mixed>> */
    private function allRequirements(): array
    {
        $out = [];
        foreach ($this->requirementOrder as $id) {
            $out[] = $this->requirements[$id];
        }
        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function allDefects(): array
    {
        $out = [];
        foreach ($this->defectOrder as $id) {
            $out[] = $this->defects[$id];
        }
        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function allIterations(): array
    {
        $out = [];
        foreach ($this->iterationOrder as $id) {
            $out[] = $this->iterations[$id];
        }
        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function allReleases(): array
    {
        $out = [];
        foreach ($this->releaseOrder as $id) {
            $out[] = $this->releases[$id];
        }
        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function allReviews(): array
    {
        return $this->reviews;
    }

    /** @return list<array<string, mixed>> */
    private function requirementsByProject(string $projectId): array
    {
        $out = [];
        foreach ($this->requirementOrder as $id) {
            if ($this->requirements[$id]['project_id'] === $projectId) {
                $out[] = $this->requirements[$id];
            }
        }
        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function defectsByProject(string $projectId): array
    {
        $out = [];
        foreach ($this->defectOrder as $id) {
            if ($this->defects[$id]['project_id'] === $projectId) {
                $out[] = $this->defects[$id];
            }
        }
        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function defectsForRequirement(string $requirementId): array
    {
        $out = [];
        foreach ($this->defectOrder as $id) {
            $defect = $this->defects[$id];
            if ($defect['requirement_id'] !== null && $defect['requirement_id'] === $requirementId) {
                $out[] = $defect;
            }
        }
        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function openBlockerDefects(string $projectId): array
    {
        $out = [];
        foreach ($this->defectOrder as $id) {
            $defect = $this->defects[$id];
            if ($defect['project_id'] !== $projectId || $defect['severity'] !== 'blocker') {
                continue;
            }
            if (in_array($defect['status'], ['closed', 'rejected'], true)) {
                continue;
            }
            $out[] = $defect;
        }
        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function overdueRequirements(string $projectId): array
    {
        $out = [];
        foreach ($this->requirementOrder as $id) {
            $requirement = $this->requirements[$id];
            if ($requirement['project_id'] !== $projectId || $requirement['due_date'] === null) {
                continue;
            }
            if (in_array($requirement['status'], ['verified', 'released', 'rejected'], true)) {
                continue;
            }
            if (strtotime($requirement['due_date'] . ' 23:59:59') < $this->nowTs) {
                $out[] = $requirement;
            }
        }
        return $out;
    }

    /**
     * 当前阶段之前应有、但缺失或未 approved 的阶段门。
     *
     * @param array<string, mixed> $project
     * @return list<array{gate: string, label: string, status: string}>
     */
    private function precedingGateProblems(array $project): array
    {
        $index = array_search($project['stage'], self::STAGES, true);
        if ($index === false || $index < 1) {
            return [];
        }
        $out = [];
        for ($i = 0; $i < $index; $i++) {
            $gate = self::STAGES[$i];
            $review = $this->reviewForGate($project['id'], $gate);
            $status = $review['status'] ?? 'missing';
            if ($status === 'approved') {
                continue;
            }
            $out[] = ['gate' => $gate, 'label' => self::STAGE_LABELS[$gate], 'status' => $status];
        }
        return $out;
    }

    /** @return array<string, mixed>|null */
    private function reviewForGate(string $projectId, string $gate): ?array
    {
        $key = $projectId . '|' . $gate;
        if (!isset($this->reviewIndex[$key])) {
            return null;
        }
        return $this->reviews[$this->reviewIndex[$key]];
    }

    /** 迭代内 status 为 verified/released 的需求点数合计。 */
    private function completedPoints(string $iterationId): float
    {
        $sum = 0.0;
        foreach ($this->requirementOrder as $id) {
            $requirement = $this->requirements[$id];
            if ($requirement['iteration_id'] !== $iterationId) {
                continue;
            }
            if (in_array($requirement['status'], ['verified', 'released'], true)) {
                $sum += $requirement['estimate_points'];
            }
        }
        return (float) $sum;
    }

    /**
     * @return list<string>
     */
    private function scopeProjectIds(?string $projectId): array
    {
        if ($projectId === null) {
            return $this->projectOrder;
        }
        $project = $this->fetchProject($projectId);
        return [$project['id']];
    }

    /**
     * @param array<string, mixed> $input
     * @return list<array<string, mixed>>
     */
    private static function listInput(array $input, string $key): array
    {
        $value = $input[$key] ?? [];
        if (!is_array($value)) {
            throw new InvalidArgumentException("{$key} 必须是数组");
        }
        $out = [];
        foreach ($value as $row) {
            if (!is_array($row)) {
                throw new InvalidArgumentException("{$key} 元素必须是数组");
            }
            $out[] = $row;
        }
        return $out;
    }

    private static function normalizeNow(?string $now): string
    {
        if ($now === null) {
            return date('Y-m-d H:i:s');
        }
        $now = trim($now);
        if ($now === '') {
            throw new InvalidArgumentException('当前时间不能为空');
        }
        $ts = strtotime($now);
        if ($ts === false) {
            throw new InvalidArgumentException("当前时间格式非法: {$now}");
        }
        return date('Y-m-d H:i:s', $ts);
    }

    private static function normalizeActor(?string $actor): string
    {
        if ($actor === null) {
            return '系统';
        }
        $actor = trim($actor);
        return $actor === '' ? '系统' : $actor;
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

    private static function normalizeOptionalId(mixed $value, string $label): ?string
    {
        if ($value === null || $value === '' || $value === 0) {
            return null;
        }
        return self::normalizeId($value, $label);
    }

    private static function normalizeText(mixed $value, string $label): string
    {
        if ($value === null) {
            return '';
        }
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            throw new InvalidArgumentException("{$label} 必须是字符串");
        }
        return trim((string) $value);
    }

    private static function normalizeNumber(mixed $value, string $label): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }
        if (!is_int($value) && !is_float($value) && !(is_string($value) && is_numeric(trim($value)))) {
            throw new InvalidArgumentException("{$label} 必须是非负数字");
        }
        $number = (float) $value;
        if (!is_finite($number) || $number < 0) {
            throw new InvalidArgumentException("{$label} 必须是非负数字");
        }
        return $number;
    }

    private static function normalizeCents(mixed $value, string $label): int
    {
        return (int) round(self::normalizeNumber($value, $label));
    }

    private static function normalizeDate(mixed $value, string $label): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!is_string($value) && !is_int($value)) {
            throw new InvalidArgumentException("{$label} 必须是日期字符串");
        }
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            throw new InvalidArgumentException("{$label} 日期格式非法（应为 Y-m-d）: {$value}");
        }
        [$year, $month, $day] = array_map('intval', explode('-', $value));
        if (!checkdate($month, $day, $year)) {
            throw new InvalidArgumentException("{$label} 日期非法: {$value}");
        }
        return $value;
    }

    private static function normalizeDateTime(mixed $value, string $label, ?string $default = null): ?string
    {
        if ($value === null) {
            return $default;
        }
        if (!is_string($value) && !is_int($value)) {
            throw new InvalidArgumentException("{$label} 必须是时间字符串");
        }
        $value = trim((string) $value);
        if ($value === '') {
            return $default;
        }
        $value = (string) preg_replace('/\.\d+$/', '', $value);
        $ts = strtotime($value);
        if ($ts === false) {
            throw new InvalidArgumentException("{$label} 时间格式非法: {$value}");
        }
        return date('Y-m-d H:i:s', $ts);
    }
}
