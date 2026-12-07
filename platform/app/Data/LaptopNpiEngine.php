<?php
declare(strict_types=1);

/**
 * 全球笔记本电脑 NPI 平台 · 领域引擎（纯数组，无 IO、不可变）。
 *
 * 覆盖 10 个公司画像 × 5 种生命周期模型 × 12+ 阶段 × 7 工作流 × 67 检查项：
 * - 画像/生命周期/阶段/工作流/检查项/任务模板/合规矩阵一律引用 LaptopNpiTemplates，不在本类复制第二份数据；
 * - 构造时完成引用/枚举/重复 id/日期校验（非法抛中文 InvalidArgumentException）；
 * - 门禁就绪度（前序阶段 + 必需检查项 + 严重风险 + 工作流阈值）、七工作流就绪、指导与 KPI 全部基于纯数组；
 * - with* 更新返回新实例并追加事件（created_at 使用注入的 $now），原实例保持不变。
 *
 * 用法：
 *   $engine = new LaptopNpiEngine($snapshot, '2026-12-07 10:00:00');
 *   $gate = $engine->gateReadiness('1', 'strategy');
 *   $next = $engine->withStageSubmit('1', 'strategy', 'PM')
 *                  ->withGateDecision('1', 'strategy', 'go', '评审组', '通过');
 */
final class LaptopNpiEngine
{
    /** @var array<string, array<string, mixed>> 公司画像（引用模板） */
    public const PROFILES = LaptopNpiTemplates::PROFILES;

    /** @var array<string, array<string, mixed>> 生命周期模型（引用模板） */
    public const LIFECYCLE_MODELS = LaptopNpiTemplates::LIFECYCLE_MODELS;

    /** @var array<string, array<string, mixed>> 阶段定义（引用模板） */
    public const STAGES = LaptopNpiTemplates::STAGES;

    /** @var array<string, array<string, mixed>> 七工作流（引用模板） */
    public const WORKSTREAMS = LaptopNpiTemplates::WORKSTREAMS;

    /** @var array<string, string> 角色（引用模板） */
    public const ROLES = LaptopNpiTemplates::ROLES;

    /** @var array<string, list<array<string, mixed>>> 合规矩阵（引用模板） */
    public const COMPLIANCE = LaptopNpiTemplates::COMPLIANCE;

    /** @var list<string> 程序状态 */
    public const PROGRAM_STATUSES = ['active', 'paused', 'closed', 'cancelled'];

    /** @var list<string> 阶段状态 */
    public const STAGE_STATUSES = ['not_started', 'in_progress', 'gate_review', 'approved', 'rejected'];

    /** @var list<string> 检查项状态 */
    public const CHECK_STATUSES = ['not_started', 'in_progress', 'verified', 'waived', 'failed'];

    /** @var list<string> 任务状态 */
    public const TASK_STATUSES = ['todo', 'doing', 'blocked', 'done', 'cancelled'];

    /** @var list<string> 任务优先级 */
    public const TASK_PRIORITIES = ['low', 'normal', 'high', 'critical'];

    /** @var list<string> 风险状态（closed/accepted 视为已关闭） */
    public const RISK_STATUSES = ['open', 'mitigating', 'closed', 'accepted'];

    /** @var list<string> 风险等级 */
    public const RISK_SEVERITIES = ['low', 'medium', 'high', 'critical'];

    /** @var list<string> 风险/问题/变更类型 */
    public const RISK_KINDS = ['risk', 'issue', 'change'];

    /** @var list<string> 门禁决策值（approved/rejected 为兼容别名） */
    public const DECISION_VALUES = ['go', 'hold', 'kill', 'recycle', 'approved', 'rejected'];

    /** @var array<string, string> 决策别名 → 统一存储值 */
    public const DECISION_ALIASES = ['approved' => 'go', 'rejected' => 'hold'];

    /** @var array<int, int> gate_strictness（1 宽松/2 标准/3 严格）→ 工作流阈值 */
    public const STRICTNESS_THRESHOLDS = [1 => 70, 2 => 80, 3 => 90];

    /** @var list<string> 事件实体类型 */
    public const ENTITY_TYPES = ['program', 'stage', 'check', 'task', 'risk', 'decision'];

    /** @var list<string> 标准化阶段（KPI 阶段漏斗） */
    public const CANONICAL_STAGES = ['strategy', 'rfi', 'rfq', 'concept', 'plan', 'design', 'evt', 'dvt', 'pvt', 'mp', 'sustaining', 'eol'];

    private string $now;

    private int $nowTs;

    /** @var array<string, array<string, mixed>> */
    private array $programs = [];

    /** @var list<string> */
    private array $programOrder = [];

    /** @var array<string, array<string, mixed>> key = "{programId}|{stageCode}" */
    private array $stages = [];

    /** @var array<string, list<string>> programId => 按 seq 的阶段 code */
    private array $stageOrder = [];

    /** @var array<string, array<string, mixed>> key = "{programId}|{checkId}" */
    private array $checks = [];

    /** @var list<string> */
    private array $checkOrder = [];

    /** @var array<string, array<string, mixed>> key = "{programId}|{taskId}" */
    private array $tasks = [];

    /** @var list<string> */
    private array $taskOrder = [];

    /** @var array<string, array<string, mixed>> key = "{programId}|{riskId}" */
    private array $risks = [];

    /** @var list<string> */
    private array $riskOrder = [];

    /** @var array<string, array<string, mixed>> key = "{programId}|{decisionId}" */
    private array $decisions = [];

    /** @var list<string> */
    private array $decisionOrder = [];

    private int $decisionSeq = 0;

    /** @var list<array<string, mixed>> */
    private array $events = [];

    /** @var array<string, array{open_blockers:int, open_issues:int}> 外部系统信号（按程序 id） */
    private array $signals = [];

    private int $eventSeq = 0;

    /**
     * @param array{
     *   programs?: list<array<string, mixed>>,
     *   stages?: list<array<string, mixed>>,
     *   checks?: list<array<string, mixed>>,
     *   tasks?: list<array<string, mixed>>,
     *   risks?: list<array<string, mixed>>,
     *   decisions?: list<array<string, mixed>>,
     *   events?: list<array<string, mixed>>
     * } $input
     * @param string|null $now 固定“当前时间”（缺省取系统时间；测试建议注入固定值）
     */
    public function __construct(array $input, ?string $now = null)
    {
        $this->now = self::normalizeNow($now);
        $this->nowTs = (int) strtotime($this->now);

        $this->loadPrograms(self::listInput($input, 'programs', '程序'));
        $this->loadStages(self::listInput($input, 'stages', '阶段'));
        $this->loadChecks(self::listInput($input, 'checks', '检查项'));
        $this->loadTasks(self::listInput($input, 'tasks', '任务'));
        $this->loadRisks(self::listInput($input, 'risks', '风险'));
        $this->loadDecisions(self::listInput($input, 'decisions', '决策'));
        $this->loadEvents(self::listInput($input, 'events', '事件'));
        $this->loadSignals(is_array($input['signals'] ?? null) ? $input['signals'] : []);
    }

    // ------------------------------------------------------------------ 读取

    /**
     * 单个程序（含画像/生命周期/阶段中文标签与门禁严格度）。
     *
     * @return array<string, mixed>
     */
    public function program(string $id): array
    {
        $program = $this->fetchProgram($id);
        $profile = LaptopNpiTemplates::PROFILES[$program['base_profile']] ?? [];
        $lifecycle = LaptopNpiTemplates::LIFECYCLE_MODELS[$program['lifecycle_model']] ?? [];
        $program['profile_label'] = (string) ($profile['label'] ?? $program['base_profile']);
        $program['base_profile_label'] = $program['profile_label'];
        $program['lifecycle_label'] = (string) ($lifecycle['label'] ?? $program['lifecycle_model']);
        $program['lifecycle_model_label'] = $program['lifecycle_label'];
        $program['current_stage_label'] = LaptopNpiTemplates::stageLabel($program['current_stage']);
        $program['stage_label'] = $program['current_stage_label'];
        $program['threshold'] = $this->thresholdFor($program);
        return $program;
    }

    /**
     * 程序列表（可按公司画像过滤）。
     *
     * @return list<array<string, mixed>>
     */
    public function programs(?string $profile = null): array
    {
        $out = [];
        if ($profile !== null) {
            $profile = strtolower(trim($profile));
            if (!isset(LaptopNpiTemplates::PROFILES[$profile])) {
                throw new InvalidArgumentException("公司画像不存在: {$profile}");
            }
        }
        foreach ($this->programOrder as $id) {
            if ($profile !== null && $this->programs[$id]['base_profile'] !== $profile) {
                continue;
            }
            $out[] = $this->program($id);
        }
        return $out;
    }

    /**
     * 程序阶段列表（按 seq 升序）。
     *
     * @return list<array<string, mixed>>
     */
    public function stages(string $programId): array
    {
        $this->fetchProgram($programId);
        $rows = [];
        foreach ($this->stageOrder[$programId] ?? [] as $stageCode) {
            $rows[] = $this->stages[$programId . '|' . $stageCode];
        }
        return $rows;
    }

    /**
     * 单阶段记录。
     *
     * @return array<string, mixed>
     */
    public function stage(string $programId, string $code): array
    {
        $this->fetchProgram($programId);
        $code = self::assertStageCode($code);
        $key = $programId . '|' . $code;
        if (!isset($this->stages[$key])) {
            throw new InvalidArgumentException("阶段记录不存在: {$programId}/{$code}");
        }
        return $this->stages[$key];
    }

    /**
     * 检查项列表（可按阶段/工作流过滤）。
     *
     * @return list<array<string, mixed>>
     */
    public function checks(string $programId, ?string $stage = null, ?string $workstream = null): array
    {
        $this->fetchProgram($programId);
        if ($stage !== null) {
            $stage = self::assertStageCode($stage);
        }
        if ($workstream !== null) {
            $workstream = self::assertWorkstream($workstream);
        }
        $out = [];
        foreach ($this->checkOrder as $key) {
            $row = $this->checks[$key];
            if ($row['program_id'] !== $programId) {
                continue;
            }
            if ($stage !== null && $row['stage_code'] !== $stage) {
                continue;
            }
            if ($workstream !== null && $row['workstream'] !== $workstream) {
                continue;
            }
            $out[] = $row;
        }
        return $out;
    }

    /**
     * 任务列表（可按阶段/工作流/状态过滤）。
     *
     * @return list<array<string, mixed>>
     */
    public function tasks(
        string $programId,
        ?string $stage = null,
        ?string $workstream = null,
        ?string $status = null
    ): array {
        $this->fetchProgram($programId);
        if ($stage !== null) {
            $stage = self::assertStageCode($stage);
        }
        if ($workstream !== null) {
            $workstream = self::assertWorkstream($workstream);
        }
        if ($status !== null) {
            $status = self::assertTaskStatus($status);
        }
        $out = [];
        foreach ($this->taskOrder as $key) {
            $row = $this->tasks[$key];
            if ($row['program_id'] !== $programId) {
                continue;
            }
            if ($stage !== null && $row['stage_code'] !== $stage) {
                continue;
            }
            if ($workstream !== null && $row['workstream'] !== $workstream) {
                continue;
            }
            if ($status !== null && $row['status'] !== $status) {
                continue;
            }
            $out[] = $row;
        }
        return $out;
    }

    /**
     * 风险列表（可按阶段/状态/等级过滤）。
     *
     * @return list<array<string, mixed>>
     */
    public function risks(
        string $programId,
        ?string $stage = null,
        ?string $status = null,
        ?string $severity = null
    ): array {
        $this->fetchProgram($programId);
        if ($stage !== null) {
            $stage = self::assertStageCode($stage);
        }
        if ($status !== null) {
            $status = self::assertRiskStatus($status);
        }
        if ($severity !== null) {
            $severity = self::assertSeverity($severity);
        }
        $out = [];
        foreach ($this->riskOrder as $key) {
            $row = $this->risks[$key];
            if ($row['program_id'] !== $programId) {
                continue;
            }
            if ($stage !== null && $row['stage_code'] !== '' && $row['stage_code'] !== $stage) {
                continue;
            }
            if ($status !== null && $row['status'] !== $status) {
                continue;
            }
            if ($severity !== null && $row['severity'] !== $severity) {
                continue;
            }
            $out[] = $row;
        }
        return $out;
    }

    /**
     * 决策日志（可按阶段过滤）。
     *
     * @return list<array<string, mixed>>
     */
    public function decisions(string $programId, ?string $stage = null): array
    {
        $this->fetchProgram($programId);
        if ($stage !== null) {
            $stage = self::assertStageCode($stage);
        }
        $out = [];
        foreach ($this->decisionOrder as $key) {
            $row = $this->decisions[$key];
            if ($row['program_id'] !== $programId) {
                continue;
            }
            if ($stage !== null && $row['stage_code'] !== $stage) {
                continue;
            }
            $out[] = $row;
        }
        return $out;
    }

    /**
     * 事件时间线：created_at DESC、id DESC，最多 50 条；$programId 为空时返回全局时间线。
     *
     * @return list<array<string, mixed>>
     */
    public function timeline(?string $programId = null): array
    {
        if ($programId !== null) {
            $this->fetchProgram($programId);
        }
        $rows = [];
        foreach ($this->events as $event) {
            if ($programId === null || $event['program_id'] === $programId) {
                $rows[] = $event;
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

    // ------------------------------------------------------------------ 判定

    /**
     * 阶段门就绪度。
     *
     * ready：前序阶段 approved（首阶段除外）+ 必需检查项 verified/waived
     *        + 无 open 的 critical 风险 + 各工作流就绪度不低于画像阈值。
     * score = 100 - 10*blockers - 5*warnings，夹取 0..100。
     *
     * @return array{
     *   stage: string,
     *   label: string,
     *   ready: bool,
     *   score: int,
     *   required: int,
     *   verified: int,
     *   waived: int,
     *   blockers: list<string>,
     *   warnings: list<string>,
     *   by_workstream: list<array<string, mixed>>,
     *   decision_hint: string
     * }
     */
    public function gateReadiness(string $programId, string $stageCode): array
    {
        $program = $this->fetchProgram($programId);
        $stageCode = self::assertStageCode($stageCode);
        $stageRow = $this->stages[$programId . '|' . $stageCode] ?? null;
        if ($stageRow === null) {
            throw new InvalidArgumentException("阶段记录不存在: {$programId}/{$stageCode}");
        }
        $label = LaptopNpiTemplates::stageLabel($stageCode);
        $threshold = $this->thresholdFor($program);
        $blockers = [];
        $warnings = [];

        // 1. 前序阶段必须 approved（首阶段除外）
        $stageCodes = $this->stageOrder[$programId] ?? [];
        $index = array_search($stageCode, $stageCodes, true);
        if ($index === false) {
            $index = 0;
        }
        if ($index > 0) {
            $previousCode = $stageCodes[$index - 1];
            $previousRow = $this->stages[$programId . '|' . $previousCode] ?? null;
            $previousStatus = $previousRow['status'] ?? 'not_started';
            if ($previousStatus !== 'approved') {
                $blockers[] = '前序阶段「' . LaptopNpiTemplates::stageLabel($previousCode) . "」未通过（当前 {$previousStatus}）";
            }
        }

        // 2. 必需检查项必须 verified/waived
        $stageChecks = $this->checksOfStage($programId, $stageCode);
        $required = 0;
        $verified = 0;
        $waived = 0;
        foreach ($stageChecks as $check) {
            if (!$check['is_required']) {
                continue;
            }
            $required++;
            if ($check['status'] === 'verified') {
                $verified++;
                continue;
            }
            if ($check['status'] === 'waived') {
                $waived++;
                $warnings[] = '必需检查项「' . $check['name'] . '」已豁免';
                continue;
            }
            $blockers[] = '必需检查项「' . $check['name'] . '」状态为 ' . $check['status']
                . '（工作流：' . LaptopNpiTemplates::workstreamLabel($check['workstream']) . '）';
        }

        // 3. 无 open 且 severity=critical 的风险
        foreach ($this->risksOfStage($programId, $stageCode) as $risk) {
            if ($risk['severity'] !== 'critical' || self::riskClosed($risk['status'])) {
                continue;
            }
            $blockers[] = '严重风险「' . $risk['title'] . '」未关闭（' . $risk['status'] . '）';
        }

        // 3b. 外部系统信号：项目关联的未关闭阻断问题（sc_issue）
        $openBlockers = (int) ($this->signals[$programId]['open_blockers'] ?? 0);
        if ($openBlockers > 0) {
            $blockers[] = "存在 {$openBlockers} 个未关闭阻断问题（外部问题系统 signals）";
        }

        // 4. 工作流阈值
        $byWorkstream = [];
        foreach ($this->workstreamsOfStage($programId, $stageCode) as $workstream) {
            $rows = [];
            foreach ($stageChecks as $check) {
                if ($check['workstream'] === $workstream) {
                    $rows[] = $check;
                }
            }
            $wsRequired = 0;
            $wsVerified = 0;
            $wsWaived = 0;
            $wsTotal = count($rows);
            $wsDone = 0;
            $wsCritical = 0;
            foreach ($rows as $row) {
                if ($row['is_required']) {
                    $wsRequired++;
                }
                if ($row['status'] === 'verified') {
                    $wsVerified++;
                    $wsDone++;
                } elseif ($row['status'] === 'waived') {
                    $wsWaived++;
                    $wsDone++;
                }
            }
            foreach ($this->risksOfStage($programId, $stageCode) as $risk) {
                if ($risk['workstream'] === $workstream && $risk['severity'] === 'critical'
                    && !self::riskClosed($risk['status'])) {
                    $wsCritical++;
                }
            }
            $wsScore = $wsRequired > 0
                ? (int) round(100 * ($wsVerified + $wsWaived) / $wsRequired)
                : 100;
            $wsSatisfied = $wsRequired > 0 ? ($wsVerified + $wsWaived) === $wsRequired : true;
            $wsReady = $wsScore >= $threshold && $wsCritical === 0 && $wsSatisfied;
            if ($wsScore < $threshold) {
                $blockers[] = '工作流「' . LaptopNpiTemplates::workstreamLabel($workstream)
                    . "」就绪度 {$wsScore} 低于阈值 {$threshold}";
            }
            $byWorkstream[] = [
                'workstream' => $workstream,
                'label' => LaptopNpiTemplates::workstreamLabel($workstream),
                'required' => $wsRequired,
                'verified' => $wsVerified,
                'waived' => $wsWaived,
                'total' => $wsTotal,
                'score' => $wsScore,
                'threshold' => $threshold,
                'ready' => $wsReady,
            ];
        }

        $score = max(0, min(100, 100 - 10 * count($blockers) - 5 * count($warnings)));
        $ready = $blockers === [];
        $strictness = $this->strictnessFor($program);
        if ($ready) {
            $decisionHint = ($warnings !== [] && $strictness >= 3) ? 'hold' : 'go';
        } else {
            $decisionHint = $score >= 60 ? 'hold' : 'recycle';
        }
        return [
            'stage' => $stageCode,
            'label' => $label,
            'ready' => $ready,
            'score' => $score,
            'required' => $required,
            'verified' => $verified,
            'waived' => $waived,
            'blockers' => $blockers,
            'warnings' => $warnings,
            'by_workstream' => $byWorkstream,
            'decision_hint' => $decisionHint,
        ];
    }

    /**
     * 七工作流就绪度。
     *
     * @return list<array<string, mixed>>
     */
    public function workstreamReadiness(string $programId, ?string $stage = null): array
    {
        $program = $this->fetchProgram($programId);
        if ($stage !== null) {
            $stage = self::assertStageCode($stage);
            if (!isset($this->stages[$programId . '|' . $stage])) {
                throw new InvalidArgumentException("阶段记录不存在: {$programId}/{$stage}");
            }
        }
        $threshold = $this->thresholdFor($program);
        $checks = $this->checks($programId, $stage);
        $tasks = $this->tasks($programId, $stage);
        $risks = $this->risks($programId, $stage);
        $out = [];
        foreach (LaptopNpiTemplates::WORKSTREAMS as $workstream => $definition) {
            $wsChecks = array_values(array_filter(
                $checks,
                static fn (array $row): bool => $row['workstream'] === $workstream
            ));
            $wsTasks = array_values(array_filter(
                $tasks,
                static fn (array $row): bool => $row['workstream'] === $workstream
            ));
            $wsRisks = array_values(array_filter(
                $risks,
                static fn (array $row): bool => $row['workstream'] === $workstream
            ));
            $required = 0;
            $requiredSatisfied = 0;
            $wsVerified = 0;
            $wsWaived = 0;
            foreach ($wsChecks as $check) {
                if ($check['is_required']) {
                    $required++;
                    if (in_array($check['status'], ['verified', 'waived'], true)) {
                        $requiredSatisfied++;
                    }
                }
                if ($check['status'] === 'verified') {
                    $wsVerified++;
                } elseif ($check['status'] === 'waived') {
                    $wsWaived++;
                }
            }
            $tasksDone = 0;
            $tasksOpen = 0;
            $tasksOverdue = 0;
            foreach ($wsTasks as $task) {
                if ($task['status'] === 'done') {
                    $tasksDone++;
                } elseif ($task['status'] !== 'cancelled') {
                    $tasksOpen++;
                    if ($task['due_date'] !== null
                        && strtotime($task['due_date'] . ' 23:59:59') < $this->nowTs) {
                        $tasksOverdue++;
                    }
                }
            }
            $criticalRisks = 0;
            $openRisks = 0;
            foreach ($wsRisks as $risk) {
                if (self::riskClosed($risk['status'])) {
                    continue;
                }
                $openRisks++;
                if ($risk['severity'] === 'critical') {
                    $criticalRisks++;
                }
            }
            $score = $required > 0
                ? (int) round(100 * $requiredSatisfied / $required)
                : (count($wsChecks) > 0 ? (int) round(100 * ($wsVerified + $wsWaived) / count($wsChecks)) : 100);
            $out[] = [
                'workstream' => $workstream,
                'label' => (string) ($definition['label'] ?? $workstream),
                'owner' => (string) ($definition['owner_role'] ?? ''),
                'owner_label' => LaptopNpiTemplates::roleLabel((string) ($definition['owner_role'] ?? '')),
                'checks' => [
                    'total' => count($wsChecks),
                    'verified' => $wsVerified,
                    'waived' => $wsWaived,
                    'open' => count($wsChecks) - $wsVerified - $wsWaived,
                    'required' => $required,
                    'required_open' => $required - $requiredSatisfied,
                ],
                'tasks' => [
                    'total' => count($wsTasks),
                    'open' => $tasksOpen,
                    'done' => $tasksDone,
                    'overdue' => $tasksOverdue,
                ],
                'risks' => [
                    'total' => count($wsRisks),
                    'open' => $openRisks,
                    'critical' => $criticalRisks,
                ],
                'score' => $score,
                'threshold' => $threshold,
                'ready' => $score >= $threshold && $criticalRisks === 0,
            ];
        }
        return $out;
    }

    /**
     * 阶段门指导面板。
     *
     * @return array{
     *   next_actions: list<string>,
     *   blockers: list<string>,
     *   risks: list<array<string, mixed>>,
     *   overdue_tasks: list<array<string, mixed>>,
     *   compliance_gaps: list<array<string, mixed>>,
     *   recommended_decision: string,
     *   owner_focus: list<array<string, mixed>>
     * }
     */
    public function guidance(string $programId): array
    {
        $program = $this->fetchProgram($programId);
        $currentStage = $program['current_stage'];
        $gate = null;
        $blockers = [];
        if (isset($this->stages[$programId . '|' . $currentStage])) {
            $gate = $this->gateReadiness($programId, $currentStage);
            $blockers = $gate['blockers'];
        }
        $nextActions = [];
        if ($gate !== null) {
            foreach ($gate['blockers'] as $blocker) {
                $nextActions[] = '处理阻断：' . $blocker;
            }
        }
        $overdueTasks = [];
        foreach ($this->taskOrder as $key) {
            $task = $this->tasks[$key];
            if ($task['program_id'] !== $programId) {
                continue;
            }
            if (in_array($task['status'], ['done', 'cancelled'], true)) {
                continue;
            }
            if ($task['due_date'] !== null
                && strtotime($task['due_date'] . ' 23:59:59') < $this->nowTs) {
                $overdueTasks[] = $task;
            }
        }
        usort($overdueTasks, static fn (array $a, array $b): int => strcmp((string) $a['due_date'], (string) $b['due_date']));
        foreach (array_slice($overdueTasks, 0, 3) as $task) {
            $nextActions[] = '处理逾期任务「' . $task['title'] . '」（' . LaptopNpiTemplates::roleLabel($task['owner_role']) . '）';
        }
        $openRisks = [];
        foreach ($this->riskOrder as $key) {
            $risk = $this->risks[$key];
            if ($risk['program_id'] === $programId && !self::riskClosed($risk['status'])) {
                $openRisks[] = $risk;
            }
        }
        usort($openRisks, static function (array $a, array $b): int {
            $rank = ['critical' => 4, 'high' => 3, 'medium' => 2, 'low' => 1];
            $cmp = ($rank[$b['severity']] ?? 0) <=> ($rank[$a['severity']] ?? 0);
            return $cmp !== 0 ? $cmp : strnatcmp((string) $a['id'], (string) $b['id']);
        });
        foreach (array_slice($openRisks, 0, 3) as $risk) {
            $nextActions[] = '关闭' . ($risk['severity'] === 'critical' ? '严重' : '') . '风险「' . $risk['title'] . '」';
        }
        $stateRow = $this->stages[$programId . '|' . $currentStage] ?? null;
        $state = $stateRow['status'] ?? 'not_started';
        if ($state === 'gate_review') {
            $nextActions[] = '完成门禁决策（推荐：' . (string) ($gate['decision_hint'] ?? 'hold') . '）';
        } elseif ($state === 'in_progress' || $state === 'not_started') {
            $nextActions[] = '满足门禁后提交阶段评审';
        }
        $gaps = $this->complianceGaps($programId);
        foreach (array_slice($gaps, 0, 2) as $gap) {
            $nextActions[] = '补齐认证：' . $gap['market'] . ' - ' . $gap['name'];
        }
        $nextActions = array_values(array_unique($nextActions));

        $ownerFocus = [];
        foreach ($this->workstreamReadiness($programId, $currentStage) as $row) {
            if ($row['score'] >= $row['threshold'] && $row['risks']['critical'] === 0) {
                continue;
            }
            $ownerFocus[] = [
                'workstream' => $row['workstream'],
                'label' => $row['label'],
                'owner' => $row['owner'],
                'owner_label' => $row['owner_label'],
                'score' => $row['score'],
                'threshold' => $row['threshold'],
            ];
        }
        usort($ownerFocus, static fn (array $a, array $b): int => $a['score'] <=> $b['score']);

        return [
            'next_actions' => array_slice($nextActions, 0, 10),
            'blockers' => $blockers,
            'risks' => array_slice($openRisks, 0, 10),
            'overdue_tasks' => array_slice($overdueTasks, 0, 10),
            'compliance_gaps' => $gaps,
            'recommended_decision' => (string) ($gate['decision_hint'] ?? 'hold'),
            'owner_focus' => $ownerFocus,
        ];
    }

    /**
     * 组合 KPI（可按公司画像过滤）。
     *
     * @return array<string, mixed>
     */
    public function kpis(?string $profile = null): array
    {
        $programIds = $this->scopeProgramIds($profile);
        $programSet = array_flip($programIds);

        $byProfile = array_fill_keys(array_keys(LaptopNpiTemplates::PROFILES), 0);
        $byStage = array_fill_keys(self::CANONICAL_STAGES, 0);
        $byWorkstream = [];
        foreach (LaptopNpiTemplates::WORKSTREAMS as $workstream => $definition) {
            $byWorkstream[$workstream] = [
                'label' => (string) ($definition['label'] ?? $workstream),
                'total' => 0,
                'verified' => 0,
                'open' => 0,
            ];
        }
        $checksTotal = 0;
        $checksVerified = 0;
        $checksWaived = 0;
        foreach ($this->checkOrder as $key) {
            $check = $this->checks[$key];
            if (!isset($programSet[$check['program_id']])) {
                continue;
            }
            $checksTotal++;
            $byWorkstream[$check['workstream']]['total']++;
            if ($check['status'] === 'verified') {
                $checksVerified++;
                $byWorkstream[$check['workstream']]['verified']++;
            } elseif ($check['status'] === 'waived') {
                $checksWaived++;
            } else {
                $byWorkstream[$check['workstream']]['open']++;
            }
        }
        $tasksOpen = 0;
        $tasksTotal = 0;
        $overdue = 0;
        foreach ($this->taskOrder as $key) {
            $task = $this->tasks[$key];
            if (!isset($programSet[$task['program_id']])) {
                continue;
            }
            $tasksTotal++;
            if (in_array($task['status'], ['done', 'cancelled'], true)) {
                continue;
            }
            $tasksOpen++;
            if ($task['due_date'] !== null
                && strtotime($task['due_date'] . ' 23:59:59') < $this->nowTs) {
                $overdue++;
            }
        }
        $risksOpen = 0;
        $risksCritical = 0;
        $risksTotal = 0;
        foreach ($this->riskOrder as $key) {
            $risk = $this->risks[$key];
            if (!isset($programSet[$risk['program_id']])) {
                continue;
            }
            $risksTotal++;
            if (self::riskClosed($risk['status'])) {
                continue;
            }
            $risksOpen++;
            if ($risk['severity'] === 'critical') {
                $risksCritical++;
            }
        }
        $gatesReady = 0;
        $gatesBlocked = 0;
        $gapsTotal = 0;
        foreach ($programIds as $programId) {
            $program = $this->programs[$programId];
            $byProfile[$program['base_profile']]++;
            $canonical = LaptopNpiTemplates::STAGES[$program['current_stage']]['canonical'] ?? $program['current_stage'];
            if (isset($byStage[$canonical])) {
                $byStage[$canonical]++;
            }
            if (isset($this->stages[$programId . '|' . $program['current_stage']])) {
                $gate = $this->gateReadiness($programId, $program['current_stage']);
                if ($gate['ready']) {
                    $gatesReady++;
                } else {
                    $gatesBlocked++;
                }
            } else {
                $gatesBlocked++;
            }
            $gapsTotal += count($this->complianceGaps($programId));
        }
        return [
            'programs' => count($programIds),
            'gates_ready' => $gatesReady,
            'gates_blocked' => $gatesBlocked,
            'checks_total' => $checksTotal,
            'verified' => $checksVerified,
            'checks_waived' => $checksWaived,
            'tasks_total' => $tasksTotal,
            'tasks_open' => $tasksOpen,
            'overdue' => $overdue,
            'risks' => $risksOpen,
            'risks_total' => $risksTotal,
            'risks_critical' => $risksCritical,
            'compliance_gaps' => $gapsTotal,
            'by_workstream' => $byWorkstream,
            'by_stage' => $byStage,
            'by_profile' => $byProfile,
        ];
    }

    /**
     * 引擎快照（页面/JSON 输出用）。
     *
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        $programs = $this->programs();
        $gates = [];
        $overdueTasks = [];
        foreach ($programs as $program) {
            $programId = (string) $program['id'];
            $gate = null;
            if (isset($this->stages[$programId . '|' . $program['current_stage']])) {
                $gate = $this->gateReadiness($programId, $program['current_stage']);
            }
            $gates[] = [
                'program_id' => $programId,
                'program_no' => $program['program_no'],
                'name' => $program['name'],
                'base_profile' => $program['base_profile'],
                'current_stage' => $program['current_stage'],
                'current_stage_label' => $program['current_stage_label'],
                'ready' => $gate['ready'] ?? false,
                'score' => $gate['score'] ?? 0,
                'decision_hint' => $gate['decision_hint'] ?? 'hold',
                'blockers' => count($gate['blockers'] ?? []),
            ];
        }
        foreach ($this->taskOrder as $key) {
            $task = $this->tasks[$key];
            if (in_array($task['status'], ['done', 'cancelled'], true)) {
                continue;
            }
            if ($task['due_date'] !== null
                && strtotime($task['due_date'] . ' 23:59:59') < $this->nowTs) {
                $overdueTasks[] = $task;
            }
        }
        return [
            'now' => $this->now,
            'kpis' => $this->kpis(),
            'programs' => $programs,
            'gates' => $gates,
            'overdue_tasks' => $overdueTasks,
            'open_risks' => array_values(array_filter(
                $this->allRisks(),
                static fn (array $risk): bool => !self::riskClosed($risk['status'])
            )),
        ];
    }

    // -------------------------------------------------------------- 不可变更新

    /**
     * 提交当前阶段门评审（in_progress/not_started/rejected → gate_review）。
     */
    public function withStageSubmit(string $programId, string $stageCode, string $actor = '系统'): self
    {
        $program = $this->fetchProgram($programId);
        $stageCode = self::assertStageCode($stageCode);
        $key = $programId . '|' . $stageCode;
        if (!isset($this->stages[$key])) {
            throw new InvalidArgumentException("阶段记录不存在: {$programId}/{$stageCode}");
        }
        if ($program['status'] === 'closed') {
            throw new InvalidArgumentException("程序已关闭: {$programId}");
        }
        $stage = $this->stages[$key];
        if ($stage['status'] === 'gate_review') {
            throw new InvalidArgumentException("状态迁移非法: 阶段 {$stageCode} 已处于门禁评审中");
        }
        if ($stage['status'] === 'approved') {
            throw new InvalidArgumentException("状态迁移非法: 阶段 {$stageCode} 已通过门禁");
        }
        if ($program['current_stage'] !== $stageCode) {
            throw new InvalidArgumentException("只允许提交当前阶段: {$program['current_stage']}");
        }
        $actor = self::normalizeActor($actor);
        $label = LaptopNpiTemplates::stageLabel($stageCode);

        $clone = clone $this;
        $clone->stages[$key]['status'] = 'gate_review';
        if ($clone->stages[$key]['actual_start'] === null) {
            $clone->stages[$key]['actual_start'] = $this->now;
        }
        $clone->stages[$key]['updated_at'] = $this->now;
        $clone->appendEvent($programId, 'stage', $stageCode, $actor, 'submitted', "阶段「{$label}」提交门禁评审");
        return $clone;
    }

    /**
     * 阶段门决策：go/approved 批准，hold/kill/recycle/rejected 驳回；仅 gate_review 可决策。
     */
    public function withGateDecision(
        string $programId,
        string $stageCode,
        string $decision,
        string $reviewer,
        string $note = '',
        string $evidence = ''
    ): self {
        $program = $this->fetchProgram($programId);
        $stageCode = self::assertStageCode($stageCode);
        $key = $programId . '|' . $stageCode;
        if (!isset($this->stages[$key])) {
            throw new InvalidArgumentException("阶段记录不存在: {$programId}/{$stageCode}");
        }
        if ($program['status'] === 'closed') {
            throw new InvalidArgumentException("程序已关闭: {$programId}");
        }
        if ($this->stages[$key]['status'] !== 'gate_review') {
            throw new InvalidArgumentException("状态迁移非法: 阶段 {$stageCode} 当前状态 "
                . $this->stages[$key]['status'] . ' 不可决策');
        }
        $canonical = self::normalizeDecision($decision);
        $reviewer = trim($reviewer);
        if ($reviewer === '') {
            $reviewer = '系统';
        }
        $note = trim($note);
        $evidence = trim($evidence);
        if ($canonical === 'go') {
            $readiness = $this->gateReadiness($programId, $stageCode);
            if ($readiness['ready'] !== true) {
                throw new InvalidArgumentException(
                    '门禁未就绪，禁止批准：' . implode('；', array_slice($readiness['blockers'], 0, 5))
                );
            }
            // 严格度 3：除必需检查外，所有可选检查也必须 verified/waived（严格画像、零容忍）。
            if ($this->strictnessFor($program) >= 3) {
                $openOptional = [];
                foreach ($this->checksOfStage($programId, $stageCode) as $check) {
                    if ($check['is_required']) {
                        continue;
                    }
                    if (!in_array($check['status'], ['verified', 'waived'], true)) {
                        $openOptional[] = $check['name'] . '(' . $check['status'] . ')';
                    }
                }
                if ($openOptional !== []) {
                    throw new InvalidArgumentException(
                        '严格度 3 画像要求全部可选检查完成，仍有：' . implode('；', array_slice($openOptional, 0, 5))
                    );
                }
            }
        } elseif ($note === '') {
            throw new InvalidArgumentException('驳回/HOLD/KILL/RECYCLE 必须填写决策原因（note）');
        }
        $stageStatus = $canonical === 'go' ? 'approved' : 'rejected';
        $label = LaptopNpiTemplates::stageLabel($stageCode);

        $clone = clone $this;
        $clone->decisionSeq++;
        $decisionId = 'DEC-' . $clone->decisionSeq;
        $clone->decisions[$programId . '|' . $decisionId] = [
            'id' => $decisionId,
            'program_id' => $programId,
            'stage_code' => $stageCode,
            'decision' => $canonical,
            'rationale' => $note,
            'reviewer' => $reviewer,
            'evidence' => $evidence,
            'decided_at' => $this->now,
            'created_at' => $this->now,
        ];
        $clone->decisionOrder[] = $programId . '|' . $decisionId;

        $clone->stages[$key]['status'] = $stageStatus;
        $clone->stages[$key]['gate_decision'] = $canonical;
        $clone->stages[$key]['gate_reviewer'] = $reviewer;
        $clone->stages[$key]['gate_note'] = $note;
        $clone->stages[$key]['decided_at'] = $this->now;
        $clone->stages[$key]['updated_at'] = $this->now;
        if ($canonical === 'go') {
            $clone->stages[$key]['actual_end'] = $this->now;
            $stageCodes = $clone->stageOrder[$programId] ?? [];
            $index = array_search($stageCode, $stageCodes, true);
            $nextCode = null;
            if ($index !== false) {
                for ($i = $index + 1; $i < count($stageCodes); $i++) {
                    $candidate = $stageCodes[$i];
                    $candidateStatus = $clone->stages[$programId . '|' . $candidate]['status'] ?? 'not_started';
                    if ($candidateStatus !== 'approved') {
                        $nextCode = $candidate;
                        break;
                    }
                }
            }
            if ($nextCode !== null) {
                $clone->programs[$programId]['current_stage'] = $nextCode;
                $nextKey = $programId . '|' . $nextCode;
                if (in_array($clone->stages[$nextKey]['status'], ['not_started', 'rejected'], true)) {
                    $clone->stages[$nextKey]['status'] = 'in_progress';
                    if ($clone->stages[$nextKey]['actual_start'] === null) {
                        $clone->stages[$nextKey]['actual_start'] = $this->now;
                    }
                    $clone->stages[$nextKey]['updated_at'] = $this->now;
                }
            } elseif ($stageCode === 'eol') {
                $clone->programs[$programId]['status'] = 'closed';
            }
        }
        $clone->programs[$programId]['updated_at'] = $this->now;
        $clone->appendEvent(
            $programId,
            'decision',
            $decisionId,
            $reviewer,
            $canonical,
            "阶段「{$label}」门禁决策 {$canonical}" . ($note !== '' ? "：{$note}" : '')
        );
        return $clone;
    }

    /**
     * 更新检查项状态（verified 必须提供证据；waived 必须填写豁免说明）。
     */
    public function withCheckStatus(
        string $programId,
        string $checkId,
        string $status,
        string $owner = '',
        string $evidence = '',
        string $note = ''
    ): self {
        $this->fetchProgram($programId);
        $key = $programId . '|' . trim($checkId);
        if (!isset($this->checks[$key])) {
            throw new InvalidArgumentException("检查项不存在: {$checkId}");
        }
        $check = $this->checks[$key];
        $status = strtolower(trim($status));
        if (!in_array($status, self::CHECK_STATUSES, true)) {
            throw new InvalidArgumentException("非法检查项状态: {$status}");
        }
        $evidence = trim($evidence);
        $note = trim($note);
        if ($status === 'verified' && $evidence === '') {
            throw new InvalidArgumentException('检查项验证必须填写证据（evidence）');
        }
        if ($status === 'waived' && $note === '') {
            throw new InvalidArgumentException('检查项豁免必须填写豁免说明（note）');
        }
        $owner = trim($owner);
        $actor = $owner !== '' ? $owner : '系统';
        $previous = $check['status'];

        $clone = clone $this;
        $clone->checks[$key]['status'] = $status;
        if ($owner !== '') {
            $clone->checks[$key]['owner'] = $owner;
        }
        if ($evidence !== '') {
            $clone->checks[$key]['evidence'] = $evidence;
        }
        if ($note !== '') {
            $clone->checks[$key]['note'] = $note;
        }
        $clone->checks[$key]['verified_at'] = $status === 'verified' ? $this->now : null;
        $clone->checks[$key]['updated_at'] = $this->now;
        $clone->appendEvent(
            $programId,
            'check',
            $check['id'],
            $actor,
            $status,
            "检查项「{$check['name']}」状态由 {$previous} 变更为 {$status}"
        );
        return $clone;
    }

    /**
     * 更新任务状态。
     */
    public function withTaskStatus(
        string $programId,
        string $taskId,
        string $status,
        string $owner = '',
        string $note = ''
    ): self {
        $this->fetchProgram($programId);
        $key = $programId . '|' . trim($taskId);
        if (!isset($this->tasks[$key])) {
            throw new InvalidArgumentException("任务不存在: {$taskId}");
        }
        $task = $this->tasks[$key];
        $status = strtolower(trim($status));
        if (!in_array($status, self::TASK_STATUSES, true)) {
            throw new InvalidArgumentException("非法任务状态: {$status}");
        }
        $owner = trim($owner);
        $note = trim($note);
        $actor = $owner !== '' ? $owner : '系统';
        $previous = $task['status'];

        $clone = clone $this;
        $clone->tasks[$key]['status'] = $status;
        if ($owner !== '') {
            $clone->tasks[$key]['owner'] = $owner;
        }
        if ($note !== '') {
            $clone->tasks[$key]['note'] = $note;
        }
        $clone->tasks[$key]['updated_at'] = $this->now;
        $clone->appendEvent(
            $programId,
            'task',
            $task['id'],
            $actor,
            $status,
            "任务「{$task['title']}」状态由 {$previous} 变更为 {$status}"
        );
        return $clone;
    }

    /**
     * 更新风险状态。
     */
    public function withRiskStatus(
        string $programId,
        string $riskId,
        string $status,
        string $mitigation = '',
        string $owner = ''
    ): self {
        $this->fetchProgram($programId);
        $key = $programId . '|' . trim($riskId);
        if (!isset($this->risks[$key])) {
            throw new InvalidArgumentException("风险不存在: {$riskId}");
        }
        $risk = $this->risks[$key];
        $status = strtolower(trim($status));
        if (!in_array($status, self::RISK_STATUSES, true)) {
            throw new InvalidArgumentException("非法风险状态: {$status}");
        }
        $mitigation = trim($mitigation);
        $owner = trim($owner);
        $actor = $owner !== '' ? $owner : '系统';
        $previous = $risk['status'];

        $clone = clone $this;
        $clone->risks[$key]['status'] = $status;
        if ($mitigation !== '') {
            $clone->risks[$key]['mitigation'] = $mitigation;
        }
        if ($owner !== '') {
            $clone->risks[$key]['owner'] = $owner;
        }
        $clone->risks[$key]['updated_at'] = $this->now;
        $clone->appendEvent(
            $programId,
            'risk',
            $risk['id'],
            $actor,
            $status,
            "风险「{$risk['title']}」状态由 {$previous} 变更为 {$status}"
        );
        return $clone;
    }

    // ---------------------------------------------------------------- 内部实现

    private function appendEvent(
        string $programId,
        string $entityType,
        string $entityId,
        string $actor,
        string $action,
        string $message
    ): void {
        $this->eventSeq++;
        $this->events[] = [
            'id' => 'EV-' . $this->eventSeq,
            'program_id' => $programId,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'action' => $action,
            'actor' => $actor,
            'message' => $message,
            'created_at' => $this->now,
        ];
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function loadPrograms(array $rows): void
    {
        $numbers = [];
        foreach ($rows as $raw) {
            $id = self::normalizeId($raw['id'] ?? null, '程序 id');
            if (isset($this->programs[$id])) {
                throw new InvalidArgumentException("程序 id 重复: {$id}");
            }
            $programNo = self::normalizeText($raw['program_no'] ?? '', "程序 {$id} 编号");
            if ($programNo !== '') {
                if (isset($numbers[$programNo])) {
                    throw new InvalidArgumentException("程序编号重复: {$programNo}");
                }
                $numbers[$programNo] = true;
            }
            $baseProfile = strtolower(self::normalizeText($raw['base_profile'] ?? '', "程序 {$id} 画像"));
            if (!isset(LaptopNpiTemplates::PROFILES[$baseProfile])) {
                throw new InvalidArgumentException("程序 {$id} 公司画像非法: {$baseProfile}");
            }
            $profile = LaptopNpiTemplates::PROFILES[$baseProfile];
            $lifecycleModel = strtolower(self::normalizeText(
                $raw['lifecycle_model'] ?? $profile['lifecycle_model'],
                "程序 {$id} 生命周期"
            ));
            if (!isset(LaptopNpiTemplates::LIFECYCLE_MODELS[$lifecycleModel])) {
                throw new InvalidArgumentException("程序 {$id} 生命周期模型非法: {$lifecycleModel}");
            }
            $lifecycleStages = LaptopNpiTemplates::LIFECYCLE_MODELS[$lifecycleModel]['stages'];
            $currentStage = strtolower(self::normalizeText(
                $raw['current_stage'] ?? $lifecycleStages[0],
                "程序 {$id} 当前阶段"
            ));
            if (!in_array($currentStage, $lifecycleStages, true)) {
                throw new InvalidArgumentException("程序 {$id} 当前阶段非法: {$currentStage}");
            }
            $status = strtolower(self::normalizeText($raw['status'] ?? 'active', "程序 {$id} 状态"));
            if (!in_array($status, self::PROGRAM_STATUSES, true)) {
                throw new InvalidArgumentException("程序 {$id} 状态非法: {$status}");
            }
            $startDate = self::normalizeDate($raw['start_date'] ?? null, "程序 {$id} 开始日期");
            $targetLaunch = self::normalizeDate($raw['target_launch'] ?? null, "程序 {$id} 上市日期");
            if ($startDate !== null && $targetLaunch !== null && strtotime($targetLaunch) < strtotime($startDate)) {
                throw new InvalidArgumentException("程序 {$id} 上市日期不得早于开始日期");
            }
            $strictness = self::normalizeInt(
                $raw['gate_strictness'] ?? ($profile['gate_strictness'] ?? 2),
                "程序 {$id} 门禁严格度"
            );
            if (!isset(self::STRICTNESS_THRESHOLDS[$strictness])) {
                throw new InvalidArgumentException("程序 {$id} 门禁严格度非法: {$strictness}");
            }
            $configJson = $raw['config_json'] ?? '';
            if (is_array($configJson)) {
                $configJson = (string) json_encode($configJson, JSON_UNESCAPED_UNICODE);
            }
            $this->programs[$id] = [
                'id' => $id,
                'program_no' => $programNo !== '' ? $programNo : ('NPI-' . $id),
                'name' => self::normalizeText($raw['name'] ?? $id, "程序 {$id} 名称"),
                'template_code' => self::normalizeText($raw['template_code'] ?? ('tpl-' . $baseProfile), "程序 {$id} 模板"),
                'base_profile' => $baseProfile,
                'company_type' => self::normalizeText(
                    $raw['company_type'] ?? ($profile['company_type'] ?? ''),
                    "程序 {$id} 公司类型"
                ),
                'product_line' => self::normalizeText($raw['product_line'] ?? '', "程序 {$id} 产品线"),
                'product_type' => self::normalizeText($raw['product_type'] ?? '', "程序 {$id} 产品类型"),
                'customer' => self::normalizeText($raw['customer'] ?? '', "程序 {$id} 客户"),
                'markets' => self::normalizeMarkets($raw['markets'] ?? ($profile['markets'] ?? []), "程序 {$id} 目标市场"),
                'lifecycle_model' => $lifecycleModel,
                'current_stage' => $currentStage,
                'status' => $status,
                'pm_owner' => self::normalizeText($raw['pm_owner'] ?? '', "程序 {$id} PM"),
                'start_date' => $startDate,
                'target_launch' => $targetLaunch,
                'budget_cents' => self::normalizeCents($raw['budget_cents'] ?? 0, "程序 {$id} 预算"),
                'currency' => self::normalizeText($raw['currency'] ?? 'USD', "程序 {$id} 币种"),
                'demand_qty' => self::normalizeIntSuffix($raw['demand_qty'] ?? 0, "程序 {$id} 需求量"),
                'project_id' => self::normalizeOptionalId($raw['project_id'] ?? null, "程序 {$id} 关联项目"),
                'config_json' => (string) $configJson,
                'gate_strictness' => $strictness,
                'created_at' => self::normalizeDateTime($raw['created_at'] ?? null, "程序 {$id} 创建时间", $this->now),
                'updated_at' => self::normalizeDateTime($raw['updated_at'] ?? null, "程序 {$id} 更新时间", $this->now),
            ];
            $this->programOrder[] = $id;
        }
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function loadStages(array $rows): void
    {
        foreach ($rows as $raw) {
            $programId = self::normalizeId($raw['program_id'] ?? null, '阶段所属程序');
            if (!isset($this->programs[$programId])) {
                throw new InvalidArgumentException("阶段引用的程序不存在: {$programId}");
            }
            $code = self::assertStageCode($raw['stage_code'] ?? $raw['stage'] ?? '');
            $lifecycleStages = LaptopNpiTemplates::LIFECYCLE_MODELS[$this->programs[$programId]['lifecycle_model']]['stages'];
            if (!in_array($code, $lifecycleStages, true)) {
                throw new InvalidArgumentException("阶段不属于该程序生命周期: {$programId}/{$code}");
            }
            $key = $programId . '|' . $code;
            if (isset($this->stages[$key])) {
                throw new InvalidArgumentException("阶段记录重复: {$programId}/{$code}");
            }
            $status = strtolower(self::normalizeText($raw['status'] ?? 'not_started', "阶段 {$programId}/{$code} 状态"));
            if (!in_array($status, self::STAGE_STATUSES, true)) {
                throw new InvalidArgumentException("阶段 {$programId}/{$code} 状态非法: {$status}");
            }
            $seq = self::normalizeIntSuffix(
                $raw['seq'] ?? (array_search($code, $lifecycleStages, true) + 1),
                "阶段 {$programId}/{$code} seq"
            );
            $this->stages[$key] = [
                'id' => self::normalizeText($raw['id'] ?? ('STG-' . $programId . '-' . $code), "阶段 {$programId}/{$code} id"),
                'program_id' => $programId,
                'stage_code' => $code,
                'seq' => $seq,
                'name' => self::normalizeText($raw['name'] ?? LaptopNpiTemplates::stageLabel($code), "阶段 {$programId}/{$code} 名称"),
                'status' => $status,
                'planned_start' => self::normalizeDate($raw['planned_start'] ?? null, "阶段 {$programId}/{$code} 计划开始"),
                'planned_end' => self::normalizeDate($raw['planned_end'] ?? null, "阶段 {$programId}/{$code} 计划结束"),
                'actual_start' => self::normalizeDate($raw['actual_start'] ?? null, "阶段 {$programId}/{$code} 实际开始"),
                'actual_end' => self::normalizeDate($raw['actual_end'] ?? null, "阶段 {$programId}/{$code} 实际结束"),
                'gate_decision' => self::normalizeText($raw['gate_decision'] ?? '', "阶段 {$programId}/{$code} 门禁决策"),
                'gate_reviewer' => self::normalizeText($raw['gate_reviewer'] ?? '', "阶段 {$programId}/{$code} 评审人"),
                'gate_note' => self::normalizeText($raw['gate_note'] ?? '', "阶段 {$programId}/{$code} 评审意见"),
                'decided_at' => self::normalizeDateTime($raw['decided_at'] ?? null, "阶段 {$programId}/{$code} 决策时间"),
                'created_at' => self::normalizeDateTime($raw['created_at'] ?? null, "阶段 {$programId}/{$code} 创建时间", $this->now),
                'updated_at' => self::normalizeDateTime($raw['updated_at'] ?? null, "阶段 {$programId}/{$code} 更新时间", $this->now),
            ];
            $this->stageOrder[$programId][] = $code;
        }
        foreach ($this->stageOrder as $programId => $codes) {
            usort($codes, function (string $a, string $b) use ($programId): int {
                $seqA = $this->stages[$programId . '|' . $a]['seq'];
                $seqB = $this->stages[$programId . '|' . $b]['seq'];
                return $seqA <=> $seqB;
            });
            $this->stageOrder[$programId] = array_values($codes);
        }
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function loadChecks(array $rows): void
    {
        $seen = [];
        foreach ($rows as $raw) {
            $programId = self::normalizeId($raw['program_id'] ?? null, '检查项所属程序');
            if (!isset($this->programs[$programId])) {
                throw new InvalidArgumentException("检查项引用的程序不存在: {$programId}");
            }
            $stageCode = self::assertStageCode($raw['stage_code'] ?? $raw['stage'] ?? '');
            $this->assertStageInProgram($programId, $stageCode, '检查项');
            $workstream = self::assertWorkstream($raw['workstream'] ?? '');
            $id = self::normalizeId($raw['id'] ?? null, '检查项 id');
            $key = $programId . '|' . $id;
            if (isset($this->checks[$key])) {
                throw new InvalidArgumentException("检查项 id 重复: {$programId}/{$id}");
            }
            $code = self::normalizeText($raw['check_code'] ?? $raw['code'] ?? '', "检查项 {$id} 编码");
            if ($code === '') {
                throw new InvalidArgumentException("检查项 {$id} 编码不能为空");
            }
            $unique = $programId . '|' . $stageCode . '|' . $code;
            if (isset($seen[$unique])) {
                throw new InvalidArgumentException("检查项重复: {$programId}/{$stageCode}/{$code}");
            }
            $seen[$unique] = true;
            $status = strtolower(self::normalizeText($raw['status'] ?? 'not_started', "检查项 {$id} 状态"));
            if (!in_array($status, self::CHECK_STATUSES, true)) {
                throw new InvalidArgumentException("检查项 {$id} 状态非法: {$status}");
            }
            $ownerRole = self::normalizeText($raw['owner_role'] ?? $raw['role'] ?? '', "检查项 {$id} 责任角色");
            if ($ownerRole !== '' && !isset(LaptopNpiTemplates::ROLES[$ownerRole])) {
                throw new InvalidArgumentException("检查项 {$id} 责任角色非法: {$ownerRole}");
            }
            $this->checks[$key] = [
                'id' => $id,
                'program_id' => $programId,
                'stage_code' => $stageCode,
                'workstream' => $workstream,
                'check_code' => $code,
                'code' => $code,
                'name' => self::normalizeText($raw['name'] ?? $code, "检查项 {$id} 名称"),
                'description' => self::normalizeText($raw['description'] ?? '', "检查项 {$id} 描述"),
                'is_required' => self::normalizeBool($raw['is_required'] ?? $raw['required'] ?? false),
                'status' => $status,
                'owner_role' => $ownerRole,
                'role' => $ownerRole,
                'owner' => self::normalizeText($raw['owner'] ?? '', "检查项 {$id} 负责人"),
                'evidence' => self::normalizeText($raw['evidence'] ?? '', "检查项 {$id} 证据"),
                'due_date' => self::normalizeDate($raw['due_date'] ?? null, "检查项 {$id} 截止日期"),
                'verified_at' => self::normalizeDateTime($raw['verified_at'] ?? null, "检查项 {$id} 验证时间"),
                'note' => self::normalizeText($raw['note'] ?? '', "检查项 {$id} 备注"),
                'created_at' => self::normalizeDateTime($raw['created_at'] ?? null, "检查项 {$id} 创建时间", $this->now),
                'updated_at' => self::normalizeDateTime($raw['updated_at'] ?? null, "检查项 {$id} 更新时间", $this->now),
            ];
            $this->checkOrder[] = $key;
        }
        usort($this->checkOrder, function (string $a, string $b): int {
            $rowA = $this->checks[$a];
            $rowB = $this->checks[$b];
            $cmp = strcmp($rowA['program_id'], $rowB['program_id']);
            if ($cmp !== 0) {
                return $cmp;
            }
            $seqA = $this->stages[$rowA['program_id'] . '|' . $rowA['stage_code']]['seq'] ?? 0;
            $seqB = $this->stages[$rowB['program_id'] . '|' . $rowB['stage_code']]['seq'] ?? 0;
            $cmp = $seqA <=> $seqB;
            if ($cmp !== 0) {
                return $cmp;
            }
            $order = array_keys(LaptopNpiTemplates::WORKSTREAMS);
            $cmp = (array_search($rowA['workstream'], $order, true) ?: 0) <=> (array_search($rowB['workstream'], $order, true) ?: 0);
            if ($cmp !== 0) {
                return $cmp;
            }
            return strcmp($rowA['check_code'], $rowB['check_code']);
        });
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function loadTasks(array $rows): void
    {
        foreach ($rows as $raw) {
            $programId = self::normalizeId($raw['program_id'] ?? null, '任务所属程序');
            if (!isset($this->programs[$programId])) {
                throw new InvalidArgumentException("任务引用的程序不存在: {$programId}");
            }
            $stageCode = self::assertStageCode($raw['stage_code'] ?? $raw['stage'] ?? '');
            $this->assertStageInProgram($programId, $stageCode, '任务');
            $workstream = self::assertWorkstream($raw['workstream'] ?? '');
            $id = self::normalizeId($raw['id'] ?? null, '任务 id');
            $key = $programId . '|' . $id;
            if (isset($this->tasks[$key])) {
                throw new InvalidArgumentException("任务 id 重复: {$programId}/{$id}");
            }
            $status = strtolower(self::normalizeText($raw['status'] ?? 'todo', "任务 {$id} 状态"));
            if (!in_array($status, self::TASK_STATUSES, true)) {
                throw new InvalidArgumentException("任务 {$id} 状态非法: {$status}");
            }
            $priority = strtolower(self::normalizeText($raw['priority'] ?? 'normal', "任务 {$id} 优先级"));
            if (!in_array($priority, self::TASK_PRIORITIES, true)) {
                throw new InvalidArgumentException("任务 {$id} 优先级非法: {$priority}");
            }
            $ownerRole = self::normalizeText($raw['owner_role'] ?? $raw['role'] ?? '', "任务 {$id} 责任角色");
            if ($ownerRole !== '' && !isset(LaptopNpiTemplates::ROLES[$ownerRole])) {
                throw new InvalidArgumentException("任务 {$id} 责任角色非法: {$ownerRole}");
            }
            $code = self::normalizeText($raw['task_code'] ?? $raw['code'] ?? '', "任务 {$id} 编码");
            $this->tasks[$key] = [
                'id' => $id,
                'program_id' => $programId,
                'stage_code' => $stageCode,
                'workstream' => $workstream,
                'task_code' => $code !== '' ? $code : $id,
                'code' => $code !== '' ? $code : $id,
                'title' => self::normalizeText($raw['title'] ?? $id, "任务 {$id} 标题"),
                'description' => self::normalizeText($raw['description'] ?? '', "任务 {$id} 描述"),
                'owner_role' => $ownerRole,
                'role' => $ownerRole,
                'owner' => self::normalizeText($raw['owner'] ?? '', "任务 {$id} 负责人"),
                'priority' => $priority,
                'status' => $status,
                'due_date' => self::normalizeDate($raw['due_date'] ?? null, "任务 {$id} 截止日期"),
                'evidence' => self::normalizeText($raw['evidence'] ?? '', "任务 {$id} 证据"),
                'note' => self::normalizeText($raw['note'] ?? '', "任务 {$id} 备注"),
                'created_at' => self::normalizeDateTime($raw['created_at'] ?? null, "任务 {$id} 创建时间", $this->now),
                'updated_at' => self::normalizeDateTime($raw['updated_at'] ?? null, "任务 {$id} 更新时间", $this->now),
            ];
            $this->taskOrder[] = $key;
        }
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function loadRisks(array $rows): void
    {
        foreach ($rows as $raw) {
            $programId = self::normalizeId($raw['program_id'] ?? null, '风险所属程序');
            if (!isset($this->programs[$programId])) {
                throw new InvalidArgumentException("风险引用的程序不存在: {$programId}");
            }
            $stageRaw = strtolower(self::normalizeText($raw['stage_code'] ?? $raw['stage'] ?? '', "风险 stage"));
            if ($stageRaw !== '') {
                $stageRaw = self::assertStageCode($stageRaw);
                $this->assertStageInProgram($programId, $stageRaw, '风险');
            }
            $workstream = self::assertWorkstream($raw['workstream'] ?? '');
            $id = self::normalizeId($raw['id'] ?? null, '风险 id');
            $key = $programId . '|' . $id;
            if (isset($this->risks[$key])) {
                throw new InvalidArgumentException("风险 id 重复: {$programId}/{$id}");
            }
            $severity = strtolower(self::normalizeText($raw['severity'] ?? 'medium', "风险 {$id} 等级"));
            if (!in_array($severity, self::RISK_SEVERITIES, true)) {
                throw new InvalidArgumentException("风险 {$id} 等级非法: {$severity}");
            }
            $status = strtolower(self::normalizeText($raw['status'] ?? 'open', "风险 {$id} 状态"));
            if (!in_array($status, self::RISK_STATUSES, true)) {
                throw new InvalidArgumentException("风险 {$id} 状态非法: {$status}");
            }
            $kind = strtolower(self::normalizeText($raw['kind'] ?? 'risk', "风险 {$id} 类型"));
            if (!in_array($kind, self::RISK_KINDS, true)) {
                throw new InvalidArgumentException("风险 {$id} 类型非法: {$kind}");
            }
            $this->risks[$key] = [
                'id' => $id,
                'program_id' => $programId,
                'stage_code' => $stageRaw,
                'workstream' => $workstream,
                'kind' => $kind,
                'title' => self::normalizeText($raw['title'] ?? $id, "风险 {$id} 标题"),
                'description' => self::normalizeText($raw['description'] ?? '', "风险 {$id} 描述"),
                'probability' => self::normalizeNumber($raw['probability'] ?? 0, "风险 {$id} 概率"),
                'impact' => self::normalizeNumber($raw['impact'] ?? 0, "风险 {$id} 影响"),
                'severity' => $severity,
                'status' => $status,
                'owner' => self::normalizeText($raw['owner'] ?? '', "风险 {$id} 负责人"),
                'mitigation' => self::normalizeText($raw['mitigation'] ?? '', "风险 {$id} 缓解措施"),
                'due_date' => self::normalizeDate($raw['due_date'] ?? null, "风险 {$id} 截止日期"),
                'linked_issue_id' => self::normalizeOptionalId($raw['linked_issue_id'] ?? null, "风险 {$id} 关联问题"),
                'created_at' => self::normalizeDateTime($raw['created_at'] ?? null, "风险 {$id} 创建时间", $this->now),
                'updated_at' => self::normalizeDateTime($raw['updated_at'] ?? null, "风险 {$id} 更新时间", $this->now),
            ];
            $this->riskOrder[] = $key;
        }
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function loadDecisions(array $rows): void
    {
        foreach ($rows as $raw) {
            $programId = self::normalizeId($raw['program_id'] ?? null, '决策所属程序');
            if (!isset($this->programs[$programId])) {
                throw new InvalidArgumentException("决策引用的程序不存在: {$programId}");
            }
            $stageCode = self::assertStageCode($raw['stage_code'] ?? $raw['stage'] ?? '');
            $this->assertStageInProgram($programId, $stageCode, '决策');
            $id = self::normalizeId($raw['id'] ?? null, '决策 id');
            $key = $programId . '|' . $id;
            if (isset($this->decisions[$key])) {
                throw new InvalidArgumentException("决策 id 重复: {$programId}/{$id}");
            }
            $decision = self::normalizeDecision((string) ($raw['decision'] ?? ''));
            $this->decisions[$key] = [
                'id' => $id,
                'program_id' => $programId,
                'stage_code' => $stageCode,
                'decision' => $decision,
                'rationale' => self::normalizeText($raw['rationale'] ?? '', "决策 {$id} 依据"),
                'reviewer' => self::normalizeText($raw['reviewer'] ?? '', "决策 {$id} 评审人"),
                'evidence' => self::normalizeText($raw['evidence'] ?? '', "决策 {$id} 证据"),
                'decided_at' => self::normalizeDateTime($raw['decided_at'] ?? null, "决策 {$id} 决策时间", $this->now),
                'created_at' => self::normalizeDateTime($raw['created_at'] ?? null, "决策 {$id} 创建时间", $this->now),
            ];
            $this->decisionOrder[] = $key;
            if (preg_match('/^DEC-(\d+)$/', $id, $matches) === 1) {
                $this->decisionSeq = max($this->decisionSeq, (int) $matches[1]);
            }
        }
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function loadEvents(array $rows): void
    {
        $seen = [];
        foreach ($rows as $raw) {
            $id = self::normalizeId($raw['id'] ?? null, '事件 id');
            if (isset($seen[$id])) {
                throw new InvalidArgumentException("事件 id 重复: {$id}");
            }
            $seen[$id] = true;
            $programId = self::normalizeId($raw['program_id'] ?? null, "事件 {$id} 所属程序");
            if (!isset($this->programs[$programId])) {
                throw new InvalidArgumentException("事件 {$id} 引用的程序不存在: {$programId}");
            }
            $entityType = strtolower(self::normalizeText($raw['entity_type'] ?? 'program', "事件 {$id} 实体类型"));
            if (!in_array($entityType, self::ENTITY_TYPES, true)) {
                throw new InvalidArgumentException("事件 {$id} 实体类型非法: {$entityType}");
            }
            $this->events[] = [
                'id' => $id,
                'program_id' => $programId,
                'entity_type' => $entityType,
                'entity_id' => self::normalizeText($raw['entity_id'] ?? '', "事件 {$id} 实体 id"),
                'action' => self::normalizeText($raw['action'] ?? '', "事件 {$id} 动作"),
                'actor' => self::normalizeActor($raw['actor'] ?? null),
                'message' => self::normalizeText($raw['message'] ?? '', "事件 {$id} 消息"),
                'created_at' => self::normalizeDateTime($raw['created_at'] ?? null, "事件 {$id} 时间", $this->now),
            ];
            if (preg_match('/^EV-(\d+)$/', $id, $matches) === 1) {
                $this->eventSeq = max($this->eventSeq, (int) $matches[1]);
            }
        }
    }

    /** @param array<string, mixed> $signals */
    private function loadSignals(array $signals): void
    {
        foreach ($signals as $programId => $row) {
            $programId = (string) $programId;
            if (!isset($this->programs[$programId]) || !is_array($row)) {
                continue;
            }
            $this->signals[$programId] = [
                'open_blockers' => max(0, (int) ($row['open_blockers'] ?? 0)),
                'open_issues' => max(0, (int) ($row['open_issues'] ?? 0)),
            ];
        }
    }

    /** @return array<string, mixed> */
    private function fetchProgram(string $id): array
    {
        $id = trim($id);
        if (!isset($this->programs[$id])) {
            throw new InvalidArgumentException("程序不存在: {$id}");
        }
        return $this->programs[$id];
    }

    /** @return list<array<string, mixed>> */
    private function checksOfStage(string $programId, string $stageCode): array
    {
        $out = [];
        foreach ($this->checkOrder as $key) {
            $check = $this->checks[$key];
            if ($check['program_id'] === $programId && $check['stage_code'] === $stageCode) {
                $out[] = $check;
            }
        }
        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function risksOfStage(string $programId, string $stageCode): array
    {
        $out = [];
        foreach ($this->riskOrder as $key) {
            $risk = $this->risks[$key];
            if ($risk['program_id'] !== $programId) {
                continue;
            }
            if ($risk['stage_code'] !== '' && $risk['stage_code'] !== $stageCode) {
                continue;
            }
            $out[] = $risk;
        }
        return $out;
    }

    /** @return list<string> 本阶段检查项涉及的工作流（按模板顺序） */
    private function workstreamsOfStage(string $programId, string $stageCode): array
    {
        $present = [];
        foreach ($this->checksOfStage($programId, $stageCode) as $check) {
            $present[$check['workstream']] = true;
        }
        $out = [];
        foreach (array_keys(LaptopNpiTemplates::WORKSTREAMS) as $workstream) {
            if (isset($present[$workstream])) {
                $out[] = $workstream;
            }
        }
        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function allRisks(): array
    {
        $out = [];
        foreach ($this->riskOrder as $key) {
            $out[] = $this->risks[$key];
        }
        return $out;
    }

    /** @return list<array<string, mixed>> 合规缺口（缺 blocking 认证） */
    private function complianceGaps(string $programId): array
    {
        $program = $this->programs[$programId];
        if ($program['markets'] === []) {
            return [];
        }
        $complianceChecks = [];
        foreach ($this->checkOrder as $key) {
            $check = $this->checks[$key];
            if ($check['program_id'] === $programId && $check['workstream'] === 'compliance') {
                $complianceChecks[] = $check;
            }
        }
        $allSatisfied = true;
        foreach ($complianceChecks as $check) {
            if (!in_array($check['status'], ['verified', 'waived'], true)) {
                $allSatisfied = false;
                break;
            }
        }
        if ($complianceChecks !== [] && $allSatisfied) {
            return [];
        }
        $rows = LaptopNpiTemplates::complianceForMarkets($program['markets']);
        $gaps = [];
        foreach ($rows as $market => $requirements) {
            foreach ($requirements as $requirement) {
                if (empty($requirement['blocking'])) {
                    continue;
                }
                $gaps[] = [
                    'market' => $market,
                    'code' => (string) $requirement['code'],
                    'name' => (string) $requirement['name'],
                    'category' => (string) ($requirement['category'] ?? ''),
                ];
            }
        }
        return $gaps;
    }

    /**
     * @return list<string>
     */
    private function scopeProgramIds(?string $profile): array
    {
        if ($profile === null) {
            return $this->programOrder;
        }
        $profile = strtolower(trim($profile));
        if (!isset(LaptopNpiTemplates::PROFILES[$profile])) {
            throw new InvalidArgumentException("公司画像不存在: {$profile}");
        }
        $out = [];
        foreach ($this->programOrder as $id) {
            if ($this->programs[$id]['base_profile'] === $profile) {
                $out[] = $id;
            }
        }
        return $out;
    }

    private function thresholdFor(array $program): int
    {
        $strictness = (int) ($program['gate_strictness'] ?? 2);
        return self::STRICTNESS_THRESHOLDS[$strictness] ?? 80;
    }

    private function strictnessFor(array $program): int
    {
        return (int) ($program['gate_strictness'] ?? 2);
    }

    private static function riskClosed(string $status): bool
    {
        return in_array($status, ['closed', 'accepted'], true);
    }

    private function assertStageInProgram(string $programId, string $stageCode, string $label): void
    {
        $lifecycle = $this->programs[$programId]['lifecycle_model'];
        $stages = LaptopNpiTemplates::LIFECYCLE_MODELS[$lifecycle]['stages'];
        if (!in_array($stageCode, $stages, true)) {
            throw new InvalidArgumentException("{$label}阶段不属于该程序生命周期: {$programId}/{$stageCode}");
        }
    }

    private static function normalizeDecision(string $decision): string
    {
        $decision = strtolower(trim($decision));
        if (!in_array($decision, self::DECISION_VALUES, true)) {
            throw new InvalidArgumentException("非法门禁决策: {$decision}");
        }
        return self::DECISION_ALIASES[$decision] ?? $decision;
    }

    private static function assertStageCode(string $code): string
    {
        $code = strtolower(trim($code));
        if (!isset(LaptopNpiTemplates::STAGES[$code])) {
            throw new InvalidArgumentException("非法阶段: {$code}");
        }
        return $code;
    }

    private static function assertWorkstream(string $workstream): string
    {
        $workstream = strtolower(trim($workstream));
        if (!isset(LaptopNpiTemplates::WORKSTREAMS[$workstream])) {
            throw new InvalidArgumentException("非法工作流: {$workstream}");
        }
        return $workstream;
    }

    private static function assertTaskStatus(string $status): string
    {
        $status = strtolower(trim($status));
        if (!in_array($status, self::TASK_STATUSES, true)) {
            throw new InvalidArgumentException("非法任务状态: {$status}");
        }
        return $status;
    }

    private static function assertRiskStatus(string $status): string
    {
        $status = strtolower(trim($status));
        if (!in_array($status, self::RISK_STATUSES, true)) {
            throw new InvalidArgumentException("非法风险状态: {$status}");
        }
        return $status;
    }

    private static function assertSeverity(string $severity): string
    {
        $severity = strtolower(trim($severity));
        if (!in_array($severity, self::RISK_SEVERITIES, true)) {
            throw new InvalidArgumentException("非法风险等级: {$severity}");
        }
        return $severity;
    }

    /**
     * @param array<string, mixed> $input
     * @return list<array<string, mixed>>
     */
    private static function listInput(array $input, string $key, string $label): array
    {
        $value = $input[$key] ?? [];
        if (!is_array($value)) {
            throw new InvalidArgumentException("{$label}必须是数组");
        }
        $out = [];
        foreach ($value as $row) {
            if (!is_array($row)) {
                throw new InvalidArgumentException("{$label}元素必须是数组");
            }
            $out[] = $row;
        }
        return $out;
    }

    /**
     * @return list<string>
     */
    private static function normalizeMarkets(mixed $value, string $label): array
    {
        if ($value === null) {
            return [];
        }
        if (is_string($value)) {
            $trim = trim($value);
            if ($trim === '') {
                return [];
            }
            if (str_starts_with($trim, '[')) {
                $decoded = json_decode($trim, true);
                $value = is_array($decoded) ? $decoded : preg_split('/[,;]+/', $trim);
            } else {
                $value = preg_split('/[,;]+/', $trim);
            }
        }
        if (!is_array($value)) {
            throw new InvalidArgumentException("{$label} 必须是数组");
        }
        $out = [];
        foreach ($value as $market) {
            $market = strtoupper(trim((string) $market));
            if ($market === '') {
                continue;
            }
            if (!isset(LaptopNpiTemplates::COMPLIANCE[$market]) && $market !== 'GLOBAL') {
                throw new InvalidArgumentException("{$label} 市场非法: {$market}");
            }
            $out[$market] = true;
        }
        return array_keys($out);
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

    private static function normalizeBool(mixed $value): bool
    {
        if ($value === true || $value === 1 || $value === '1' || $value === 'true') {
            return true;
        }
        if ($value === false || $value === 0 || $value === '0' || $value === 'false'
            || $value === null || $value === '') {
            return false;
        }
        throw new InvalidArgumentException('布尔标记非法');
    }

    private static function normalizeInt(mixed $value, string $label): int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_float($value) && floor($value) === $value) {
            return (int) $value;
        }
        if (is_string($value) && preg_match('/^-?\d+$/', trim($value)) === 1) {
            return (int) trim($value);
        }
        throw new InvalidArgumentException("{$label} 必须是整数");
    }

    private static function normalizeIntSuffix(mixed $value, string $label): int
    {
        $number = self::normalizeInt($value, $label);
        if ($number < 0) {
            throw new InvalidArgumentException("{$label} 必须是非负整数");
        }
        return $number;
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
