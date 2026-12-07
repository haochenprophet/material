<?php
declare(strict_types=1);

/**
 * 企业级研发管理系统 v2 · 程序域领域引擎（纯数组，无 IO、不可变）。
 *
 * 覆盖四大行业（laptop/phone/automotive/appliance）× 九阶段（RFI→EOL）× 16 研发职能：
 * - 行业/阶段/职能/交付物模板一律引用 RndIndustryTemplates，不在本类复制第二份数据；
 * - 构造时完成校验与归一化（非法行业/阶段/职能/状态/重复 id/引用不存在均抛中文 InvalidArgumentException）；
 * - 门禁就绪度、签核、阶段推进/驳回、交付物/职能更新、健康度与度量全部基于纯数组计算；
 * - with* 方法返回新实例并自动追加事件（created_at 使用注入的 $now）。
 *
 * 用法：
 *   $engine = new RndProgramEngine($snapshot, '2026-12-07 10:00:00');
 *   $gate = $engine->gateReadiness('1', 'evt');
 *   $next = $engine->withPhaseSubmit('1', 'evt')->withPhaseDecision('1', 'evt', 'approved',
 *       ['qa' => true, 'dqa' => true], '评审组', '工程验证通过');
 */
final class RndProgramEngine
{
    /** @var array<string, string> 行业代码 => 中文名（引用模板） */
    public const INDUSTRIES = RndIndustryTemplates::INDUSTRIES;

    /** @var array<string, list<string>> 行业 => 产品形态（引用模板） */
    public const PRODUCT_TYPES = RndIndustryTemplates::PRODUCT_TYPES;

    /** @var list<string> 九阶段顺序（引用模板） */
    public const PHASES = RndIndustryTemplates::PHASES;

    /** @var array<string, string> 阶段中文标签（引用模板） */
    public const PHASE_LABELS = RndIndustryTemplates::PHASE_LABELS;

    /** @var array<string, string> 阶段目标（引用模板） */
    public const PHASE_OBJECTIVES = RndIndustryTemplates::PHASE_OBJECTIVES;

    /** @var list<string> 16 个研发职能（引用模板） */
    public const DISCIPLINES = RndIndustryTemplates::DISCIPLINES;

    /** @var array<string, string> 职能中文标签（引用模板） */
    public const DISCIPLINE_LABELS = RndIndustryTemplates::DISCIPLINE_LABELS;

    /** @var array<string, string> 职能职责（引用模板） */
    public const DISCIPLINE_ROLES = RndIndustryTemplates::DISCIPLINE_ROLES;

    /** @var array<string, list<string>> 阶段参与职能（引用模板） */
    public const PHASE_DISCIPLINES = RndIndustryTemplates::PHASE_DISCIPLINES;

    /** @var array<string, string> 交付物类型（引用模板） */
    public const DELIVERABLE_TYPES = RndIndustryTemplates::DELIVERABLE_TYPES;

    /** @var list<string> 程序状态 */
    public const PROGRAM_STATUSES = ['active', 'paused', 'closed'];

    /** @var list<string> 阶段状态 */
    public const PHASE_STATUSES = ['locked', 'not_started', 'in_progress', 'gate_review', 'approved', 'rejected'];

    /** @var array<string, string> 阶段状态中文标签 */
    public const PHASE_STATUS_LABELS = [
        'locked' => '未解锁',
        'not_started' => '未开始',
        'in_progress' => '进行中',
        'gate_review' => '门禁评审中',
        'approved' => '已通过',
        'rejected' => '已驳回',
    ];

    /** @var list<string> 职能状态 */
    public const DISCIPLINE_STATUSES = ['na', 'not_started', 'in_progress', 'review', 'approved'];

    /** @var list<string> 交付物状态 */
    public const DELIVERABLE_STATUSES = ['draft', 'review', 'approved', 'released', 'waived'];

    /** @var list<string> 阶段门评审状态 */
    public const REVIEW_STATUSES = ['pending', 'approved', 'rejected'];

    /** @var array<string, list<string>> 各阶段门禁所需签核（rfi/rfq 用 PM 评审代替） */
    public const SIGN_OFF_REQUIREMENTS = [
        'rfi' => [],
        'rfq' => [],
        'ko' => ['dqa'],
        'evt' => ['qa', 'dqa'],
        'dvt' => ['qa', 'dqa'],
        'pvt' => ['qa', 'dqa'],
        'mvt' => ['qa', 'dqa'],
        'mp' => ['qa', 'dqa', 'ca'],
        'eol' => ['dqa'],
    ];

    /** @var array<string, string> Final Design Item 类型（引用模板） */
    public const FINAL_ITEM_TYPES = RndIndustryTemplates::FINAL_ITEM_TYPES;

    /** @var list<string> Final Design Item 覆盖阶段：dvt/pvt/mp（引用模板） */
    public const FINAL_ITEM_STAGES = RndIndustryTemplates::FINAL_ITEM_STAGES;

    /** @var list<string> Final Design Item 状态 */
    public const FINAL_ITEM_STATUSES = ['not_started', 'in_progress', 'ready', 'verified', 'waived'];

    /** @var array<string, string> Final Design Item 状态中文标签 */
    public const FINAL_ITEM_STATUS_LABELS = [
        'not_started' => '未开始',
        'in_progress' => '进行中',
        'ready' => '就绪待验证',
        'verified' => '已验证',
        'waived' => '已豁免',
    ];

    /**
     * Final Design Item 状态机：not_started → in_progress → ready → verified；
     * 任意未终态可 waived；verified/waived 为终态。
     *
     * @var array<string, list<string>>
     */
    public const FINAL_ITEM_TRANSITIONS = [
        'not_started' => ['in_progress', 'waived'],
        'in_progress' => ['ready', 'waived'],
        'ready' => ['verified', 'waived'],
        'verified' => [],
        'waived' => [],
    ];

    /** @var list<string> Final Item 证据类型 */
    public const FINAL_ITEM_EVIDENCE_TYPES = ['file', 'version', 'bom', 'report', 'cert'];

    private string $now;

    private int $nowTs;

    /** @var array<string, array<string, mixed>> */
    private array $programs = [];

    /** @var list<string> */
    private array $programOrder = [];

    /** @var array<string, array<string, mixed>> key = "{programId}|{phase}" */
    private array $phases = [];

    /** @var array<string, array<string, mixed>> key = "{programId}|{phase}|{discipline}" */
    private array $disciplines = [];

    /** @var array<string, array<string, mixed>> key = "{programId}|{deliverableId}" */
    private array $deliverables = [];

    /** @var list<string> 交付物复合键，保持载入顺序 */
    private array $deliverableOrder = [];

    /** @var array<string, array<string, mixed>> key = "{programId}|{phase}" */
    private array $reviews = [];

    /** @var array<string, array<string, mixed>> key = "{programId}|{finalItemId}" */
    private array $finalItems = [];

    /** @var list<string> Final Item 复合键，保持载入顺序 */
    private array $finalItemOrder = [];

    /** @var list<array<string, mixed>> */
    private array $events = [];

    private int $eventSeq = 0;

    /** @var array<string, array<string, mixed>> programId => signals */
    private array $signals = [];

    /**
     * @param array{
     *   programs?: list<array<string, mixed>>,
     *   phases?: list<array<string, mixed>>,
     *   disciplines?: list<array<string, mixed>>,
     *   deliverables?: list<array<string, mixed>>,
     *   final_items?: list<array<string, mixed>>,
     *   reviews?: list<array<string, mixed>>,
     *   events?: list<array<string, mixed>>,
     *   signals?: array<string|int, array<string, mixed>>
     * } $input
     * @param string|null $now 固定“当前时间”（缺省取系统时间；测试建议注入固定值）
     */
    public function __construct(array $input, ?string $now = null)
    {
        $this->now = self::normalizeNow($now);
        $this->nowTs = (int) strtotime($this->now);

        $this->loadPrograms(self::listInput($input, 'programs', '程序'));
        $this->loadPhases(self::listInput($input, 'phases', '阶段'));
        $this->loadDisciplines(self::listInput($input, 'disciplines', '职能'));
        $this->loadDeliverables(self::listInput($input, 'deliverables', '交付物'));
        $this->loadReviews(self::listInput($input, 'reviews', '阶段门评审'));
        $this->loadFinalItems(self::listInput($input, 'final_items', 'Final Item'));
        $this->loadEvents(self::listInput($input, 'events', '事件'));
        $this->loadSignals($input['signals'] ?? []);
    }

    // ------------------------------------------------------------------ 读取

    /**
     * 单个程序（含行业/阶段中文标签与健康度）。
     *
     * @return array<string, mixed>
     */
    public function program(string $id): array
    {
        $program = $this->fetchProgram($id);
        $program['industry_label'] = RndIndustryTemplates::industryLabel($program['industry']);
        $program['current_phase_label'] = RndIndustryTemplates::phaseLabel($program['current_phase'], $program['industry']);
        $program['health'] = $this->programHealth($program['id']);
        return $program;
    }

    /**
     * 程序列表（可按行业过滤）。
     *
     * @return list<array<string, mixed>>
     */
    public function programs(?string $industry = null): array
    {
        $out = [];
        if ($industry === null) {
            foreach ($this->programOrder as $id) {
                $out[] = $this->program($id);
            }
            return $out;
        }
        $industry = strtolower(trim($industry));
        if (!RndIndustryTemplates::hasIndustry($industry)) {
            throw new InvalidArgumentException("非法行业: {$industry}");
        }
        foreach ($this->programOrder as $id) {
            if ($this->programs[$id]['industry'] === $industry) {
                $out[] = $this->program($id);
            }
        }
        return $out;
    }

    /**
     * 程序阶段列表（按 seq 升序）。
     *
     * @return list<array<string, mixed>>
     */
    public function phases(string $programId): array
    {
        $this->fetchProgram($programId);
        $rows = [];
        foreach (RndIndustryTemplates::PHASES as $phase) {
            $key = $programId . '|' . $phase;
            if (isset($this->phases[$key])) {
                $rows[] = $this->phases[$key];
            }
        }
        usort($rows, static function (array $a, array $b): int {
            $cmp = $a['seq'] <=> $b['seq'];
            if ($cmp !== 0) {
                return $cmp;
            }
            return RndIndustryTemplates::phaseIndex($a['phase']) <=> RndIndustryTemplates::phaseIndex($b['phase']);
        });
        return $rows;
    }

    /**
     * 单个阶段记录。
     *
     * @return array<string, mixed>
     */
    public function phase(string $programId, string $phase): array
    {
        $this->fetchProgram($programId);
        $phase = self::assertPhase($phase);
        $key = $programId . '|' . $phase;
        if (!isset($this->phases[$key])) {
            throw new InvalidArgumentException("阶段记录不存在: {$programId}/{$phase}");
        }
        return $this->phases[$key];
    }

    /**
     * 程序职能记录（可按阶段过滤）。
     *
     * @return list<array<string, mixed>>
     */
    public function disciplines(string $programId, ?string $phase = null): array
    {
        $this->fetchProgram($programId);
        if ($phase !== null) {
            $phase = self::assertPhase($phase);
        }
        $rows = [];
        foreach (RndIndustryTemplates::DISCIPLINES as $discipline) {
            foreach (RndIndustryTemplates::PHASES as $phaseCode) {
                if ($phase !== null && $phaseCode !== $phase) {
                    continue;
                }
                $key = $programId . '|' . $phaseCode . '|' . $discipline;
                if (isset($this->disciplines[$key])) {
                    $rows[] = $this->disciplines[$key];
                }
            }
        }
        return $rows;
    }

    /**
     * 16 职能 × 9 阶段矩阵：discipline => [phase => status]。
     *
     * @return array<string, array<string, string>>
     */
    public function matrix(string $programId): array
    {
        $this->fetchProgram($programId);
        $matrix = [];
        foreach (RndIndustryTemplates::DISCIPLINES as $discipline) {
            $matrix[$discipline] = [];
            foreach (RndIndustryTemplates::PHASES as $phase) {
                $key = $programId . '|' . $phase . '|' . $discipline;
                if (isset($this->disciplines[$key])) {
                    $matrix[$discipline][$phase] = $this->disciplines[$key]['status'];
                } elseif (in_array($discipline, RndIndustryTemplates::disciplinesFor($phase), true)) {
                    $matrix[$discipline][$phase] = 'not_started';
                } else {
                    $matrix[$discipline][$phase] = 'na';
                }
            }
        }
        return $matrix;
    }

    /**
     * 交付物列表（可按阶段/职能过滤）。
     *
     * @return list<array<string, mixed>>
     */
    public function deliverables(string $programId, ?string $phase = null, ?string $discipline = null): array
    {
        $this->fetchProgram($programId);
        if ($phase !== null) {
            $phase = self::assertPhase($phase);
        }
        if ($discipline !== null) {
            $discipline = self::assertDiscipline($discipline);
        }
        $out = [];
        foreach ($this->deliverableOrder as $key) {
            $row = $this->deliverables[$key];
            if ($row['program_id'] !== $programId) {
                continue;
            }
            if ($phase !== null && $row['phase'] !== $phase) {
                continue;
            }
            if ($discipline !== null && $row['discipline'] !== $discipline) {
                continue;
            }
            $out[] = $row;
        }
        return $out;
    }

    /**
     * 单个交付物。
     *
     * @return array<string, mixed>
     */
    public function deliverable(string $programId, string $deliverableId): array
    {
        $this->fetchProgram($programId);
        $key = $programId . '|' . trim($deliverableId);
        if (!isset($this->deliverables[$key])) {
            throw new InvalidArgumentException("交付物不存在: {$deliverableId}");
        }
        return $this->deliverables[$key];
    }

    /**
     * ODM Final Design Item 列表（可按 dvt/pvt/mp 阶段过滤）。
     *
     * @return list<array<string, mixed>>
     */
    public function finalItems(string $programId, ?string $stage = null): array
    {
        $this->fetchProgram($programId);
        if ($stage !== null) {
            // 合法阶段均可作为过滤条件（非 ODM 阶段返回空清单，未知阶段拒绝）
            $stage = self::assertPhaseFilter($stage);
        }
        $out = [];
        foreach ($this->finalItemOrder as $key) {
            $item = $this->finalItems[$key];
            if ($item['program_id'] !== $programId) {
                continue;
            }
            if ($stage !== null && $item['stage'] !== $stage) {
                continue;
            }
            $out[] = $item;
        }
        return $out;
    }

    /**
     * 单个 Final Design Item。
     *
     * @return array<string, mixed>
     */
    public function finalItem(string $programId, string $itemId): array
    {
        $this->fetchProgram($programId);
        return $this->fetchFinalItem($programId, $itemId);
    }

    /**
     * Final Design Item 摘要：总数/已验证/未闭环/豁免，按阶段与职能分布，完成率。
     *
     * @return array<string, mixed>
     */
    public function finalItemSummary(string $programId, ?string $stage = null): array
    {
        $this->fetchProgram($programId);
        if ($stage !== null) {
            // 合法阶段均可作为过滤条件（非 ODM 阶段返回全零摘要，未知阶段拒绝）
            $stage = self::assertPhaseFilter($stage);
        }
        $byStage = [];
        foreach (RndIndustryTemplates::FINAL_ITEM_STAGES as $stageCode) {
            $byStage[$stageCode] = ['total' => 0, 'verified' => 0, 'open' => 0, 'waived' => 0, 'blocking' => 0];
        }
        $byDiscipline = [];
        foreach (RndIndustryTemplates::DISCIPLINES as $discipline) {
            $byDiscipline[$discipline] = ['total' => 0, 'verified' => 0, 'open' => 0, 'waived' => 0];
        }
        $total = 0;
        $verified = 0;
        $open = 0;
        $waived = 0;
        $blocking = 0;
        $overdue = 0;
        foreach ($this->finalItemOrder as $key) {
            $item = $this->finalItems[$key];
            if ($item['program_id'] !== $programId) {
                continue;
            }
            if ($stage !== null && $item['stage'] !== $stage) {
                continue;
            }
            $total++;
            $status = $item['status'];
            $isOpen = !in_array($status, ['verified', 'waived'], true);
            $isOverdue = $isOpen && $item['due_date'] !== null
                && strtotime($item['due_date'] . ' 23:59:59') < $this->nowTs;
            $byStage[$item['stage']]['total']++;
            $byDiscipline[$item['discipline']]['total']++;
            if ($status === 'verified') {
                $verified++;
                $byStage[$item['stage']]['verified']++;
                $byDiscipline[$item['discipline']]['verified']++;
                continue;
            }
            if ($status === 'waived') {
                $waived++;
                $byStage[$item['stage']]['waived']++;
                $byDiscipline[$item['discipline']]['waived']++;
                continue;
            }
            $open++;
            $byStage[$item['stage']]['open']++;
            $byDiscipline[$item['discipline']]['open']++;
            if ($item['is_block_gate']) {
                $blocking++;
                $byStage[$item['stage']]['blocking']++;
            }
            if ($isOverdue) {
                $overdue++;
            }
        }
        return [
            'total' => $total,
            'verified' => $verified,
            'open' => $open,
            'waived' => $waived,
            'blocking' => $blocking,
            'overdue' => $overdue,
            'by_stage' => $byStage,
            'by_discipline' => $byDiscipline,
            'completion' => $total > 0 ? (int) round($verified / $total * 100) : 0,
        ];
    }

    /**
     * Final Design Item 阶段就绪度（仅 dvt/pvt/mp）。
     *
     * @return array{
     *   ready: bool,
     *   required: int,
     *   verified: int,
     *   open: int,
     *   blockers: list<string>,
     *   warnings: list<string>,
     *   score: int
     * }
     */
    public function finalItemReadiness(string $programId, string $stage): array
    {
        $this->fetchProgram($programId);
        $stage = self::assertFinalItemStage($stage);
        $required = 0;
        $verified = 0;
        $open = 0;
        $blockers = [];
        $warnings = [];
        foreach ($this->finalItemsOfStage($programId, $stage) as $item) {
            if ($item['is_block_gate']) {
                $required++;
            }
            $status = $item['status'];
            if ($status === 'verified') {
                $verified++;
                continue;
            }
            if ($status === 'waived') {
                if ($item['is_block_gate']) {
                    $warnings[] = "Final Item「{$item['name']}」已豁免";
                }
                continue;
            }
            $open++;
            if ($item['is_block_gate']) {
                $blockers[] = "Final Item「{$item['name']}」状态为 {$status}，需 verified/waived";
            }
        }
        return [
            'ready' => $blockers === [],
            'required' => $required,
            'verified' => $verified,
            'open' => $open,
            'blockers' => $blockers,
            'warnings' => $warnings,
            'score' => max(0, 100 - 10 * count($blockers) - 5 * count($warnings)),
        ];
    }

    /**
     * 事件时间线：created_at DESC、id DESC，最多 50 条。
     *
     * @return list<array<string, mixed>>
     */
    public function timeline(?string $programId = null): array
    {
        $rows = [];
        if ($programId === null) {
            $rows = $this->events;
        } else {
            $program = $this->fetchProgram($programId);
            foreach ($this->events as $event) {
                if (($event['program_id'] ?? '') === $program['id']) {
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

    // ------------------------------------------------------------------ 判定

    /**
     * 阶段进度：当前阶段、已通过/未通过阶段、百分比与是否延期。
     *
     * @return array{current: string, approved: list<string>, pending: list<string>, percent: int, delayed: bool}
     */
    public function phaseProgress(string $programId): array
    {
        $program = $this->fetchProgram($programId);
        $approved = [];
        $pending = [];
        foreach (RndIndustryTemplates::PHASES as $phase) {
            $row = $this->phases[$programId . '|' . $phase] ?? null;
            $status = $row['status'] ?? 'not_started';
            if ($status === 'approved') {
                $approved[] = $phase;
            } else {
                $pending[] = $phase;
            }
        }
        $percent = (int) round(count($approved) / count(RndIndustryTemplates::PHASES) * 100);
        $delayed = false;
        foreach ($this->phasesForProgram($programId) as $row) {
            if ($row['planned_end'] !== null && $row['status'] !== 'approved'
                && strtotime($row['planned_end'] . ' 23:59:59') < $this->nowTs) {
                $delayed = true;
                break;
            }
        }
        return [
            'current' => $program['current_phase'],
            'approved' => $approved,
            'pending' => $pending,
            'percent' => $percent,
            'delayed' => $delayed,
        ];
    }

    /**
     * 阶段门就绪度（契约 §3.2 五条规则 + score）。
     *
     * @return array{
     *   phase: string,
     *   label: string,
     *   ready: bool,
     *   score: int,
     *   blockers: list<string>,
     *   warnings: list<string>,
     *   signoffs: array{qa: bool, dqa: bool, ca: bool}
     * }
     */
    public function gateReadiness(string $programId, string $phase, ?array $signoffOverride = null): array
    {
        $program = $this->fetchProgram($programId);
        $phase = self::assertPhase($phase);
        $label = RndIndustryTemplates::phaseLabel($phase, $program['industry']);
        $blockers = [];
        $warnings = [];

        // 1. 上一阶段必须 approved（rfi 除外）
        $index = RndIndustryTemplates::phaseIndex($phase);
        if ($index > 0) {
            $previous = RndIndustryTemplates::PHASES[$index - 1];
            $previousRow = $this->phases[$programId . '|' . $previous] ?? null;
            $previousStatus = $previousRow['status'] ?? 'not_started';
            if ($previousStatus !== 'approved') {
                $previousLabel = RndIndustryTemplates::phaseLabel($previous, $program['industry']);
                $blockers[] = "上一阶段「{$previousLabel}」未通过（当前 {$previousStatus}）";
            }
        }

        // 2. 本阶段必需交付物必须 approved/released，waived 计入 warning
        foreach ($this->deliverablesOfPhase($programId, $phase) as $deliverable) {
            if (!$deliverable['is_required']) {
                continue;
            }
            if (in_array($deliverable['status'], ['approved', 'released'], true)) {
                continue;
            }
            if ($deliverable['status'] === 'waived') {
                $warnings[] = "必需交付物「{$deliverable['name']}」已豁免";
                continue;
            }
            $blockers[] = "必需交付物「{$deliverable['name']}」状态为 {$deliverable['status']}，需 approved/released";
        }

        // 3. 本阶段参与的每个职能状态必须 review/approved（na 视为满足）
        foreach (RndIndustryTemplates::disciplinesFor($phase) as $discipline) {
            $row = $this->disciplines[$programId . '|' . $phase . '|' . $discipline] ?? null;
            $status = $row['status'] ?? 'not_started';
            if (in_array($status, ['review', 'approved', 'na'], true)) {
                continue;
            }
            $disciplineLabel = RndIndustryTemplates::disciplineLabel($discipline);
            $blockers[] = "职能「{$disciplineLabel}」状态为 {$status}，需 review/approved";
        }

        // 4. 签核要求（EVT/DVT/PVT/MVT/MP/KO/EOL）；决策时可用本次提交的签核覆盖库内记录
        $signoffs = [
            'qa' => false,
            'dqa' => false,
            'ca' => false,
        ];
        if ($signoffOverride !== null) {
            $signoffs = self::normalizeSignoffs($signoffOverride);
        } else {
            $review = $this->reviews[$programId . '|' . $phase] ?? null;
            if ($review !== null) {
                $signoffs = [
                    'qa' => (bool) $review['qa_signoff'],
                    'dqa' => (bool) $review['dqa_signoff'],
                    'ca' => (bool) $review['ca_signoff'],
                ];
            }
        }
        foreach (self::SIGN_OFF_REQUIREMENTS[$phase] ?? [] as $signoff) {
            if (!$signoffs[$signoff]) {
                $blockers[] = '缺少 ' . strtoupper($signoff) . ' 签核';
            }
        }

        // 5. 外部信号：未关闭阻断问题
        $openBlockers = (int) ($this->signals[$programId]['open_blockers'] ?? 0);
        if ($openBlockers > 0) {
            $blockers[] = "存在 {$openBlockers} 个未关闭阻断问题";
        }

        // 6. ODM Final Design Item：dvt/pvt/mp 阶段门强制清单（阻断项 -10，waived 计 warning）
        if (in_array($phase, RndIndustryTemplates::FINAL_ITEM_STAGES, true)) {
            foreach ($this->finalItemsOfStage($programId, $phase) as $finalItem) {
                if (!$finalItem['is_block_gate']) {
                    continue;
                }
                if ($finalItem['status'] === 'verified') {
                    continue;
                }
                if ($finalItem['status'] === 'waived') {
                    $warnings[] = "Final Item「{$finalItem['name']}」已豁免";
                    continue;
                }
                $blockers[] = "Final Item「{$finalItem['name']}」状态为 {$finalItem['status']}，需 verified/waived";
            }
        }

        $score = max(0, 100 - 10 * count($blockers) - 5 * count($warnings));
        return [
            'phase' => $phase,
            'label' => $label,
            'ready' => $blockers === [],
            'score' => $score,
            'blockers' => $blockers,
            'warnings' => $warnings,
            'signoffs' => $signoffs,
        ];
    }

    /**
     * 职能在程序内的汇总。
     *
     * @return array{active: int, approved: int, pending: int, deliverables: int, coverage: int}
     */
    public function disciplineSummary(string $programId, string $discipline): array
    {
        $this->fetchProgram($programId);
        $discipline = self::assertDiscipline($discipline);
        $participating = 0;
        $active = 0;
        $approved = 0;
        $pending = 0;
        foreach (RndIndustryTemplates::PHASES as $phase) {
            if (!in_array($discipline, RndIndustryTemplates::disciplinesFor($phase), true)) {
                continue;
            }
            $participating++;
            $row = $this->disciplines[$programId . '|' . $phase . '|' . $discipline] ?? null;
            $status = $row['status'] ?? 'not_started';
            if (in_array($status, ['in_progress', 'review'], true)) {
                $active++;
            } elseif ($status === 'approved') {
                $approved++;
            } elseif ($status === 'not_started') {
                $pending++;
            }
        }
        $deliverableCount = 0;
        foreach ($this->deliverableOrder as $key) {
            $row = $this->deliverables[$key];
            if ($row['program_id'] === $programId && $row['discipline'] === $discipline) {
                $deliverableCount++;
            }
        }
        $coverage = $participating > 0 ? (int) round($approved / $participating * 100) : 0;
        return [
            'active' => $active,
            'approved' => $approved,
            'pending' => $pending,
            'deliverables' => $deliverableCount,
            'coverage' => $coverage,
        ];
    }

    /**
     * 程序健康度：100 分起按交付物逾期/阶段延期/阻断问题/无 PM 扣分。
     *
     * @return array{score: int, level: 'healthy'|'watch'|'risk', reasons: list<string>}
     */
    public function programHealth(string $programId): array
    {
        $program = $this->fetchProgram($programId);
        $score = 100;
        $reasons = [];

        $overdue = [];
        foreach ($this->deliverableOrder as $key) {
            $deliverable = $this->deliverables[$key];
            if ($deliverable['program_id'] !== $programId || !$deliverable['is_required']) {
                continue;
            }
            if (in_array($deliverable['status'], ['approved', 'released', 'waived'], true)) {
                continue;
            }
            if ($deliverable['due_date'] !== null && strtotime($deliverable['due_date'] . ' 23:59:59') < $this->nowTs) {
                $overdue[] = $deliverable['name'];
            }
        }
        if ($overdue !== []) {
            $score -= 5 * count($overdue);
            $reasons[] = '必需交付物逾期 ' . count($overdue) . ' 项: ' . implode('、', $overdue);
        }

        $delayedPhases = [];
        foreach ($this->phasesForProgram($programId) as $row) {
            if ($row['planned_end'] !== null && $row['status'] !== 'approved'
                && strtotime($row['planned_end'] . ' 23:59:59') < $this->nowTs) {
                $delayedPhases[] = RndIndustryTemplates::phaseLabel($row['phase'], $program['industry']);
            }
        }
        if ($delayedPhases !== []) {
            $score -= 10 * count($delayedPhases);
            $reasons[] = '阶段计划结束日已过且未通过 ' . count($delayedPhases) . ' 个: ' . implode('、', $delayedPhases);
        }

        $openBlockers = (int) ($this->signals[$programId]['open_blockers'] ?? 0);
        if ($openBlockers > 0) {
            $score -= 15 * $openBlockers;
            $reasons[] = "存在 {$openBlockers} 个未关闭阻断问题";
        }
        $openIssues = (int) ($this->signals[$programId]['open_issues'] ?? 0);
        if ($openIssues > 10) {
            $score -= 5;
            $reasons[] = "未关闭问题 {$openIssues} 个，超过 10 个阈值";
        }

        if (trim($program['pm_owner']) === '') {
            $score -= 10;
            $reasons[] = '程序未指派 PM 负责人';
        }

        // ODM Final Design Item：仅当前阶段门禁阻断 + 全阶段逾期项扣分（未来阶段未启动项不扣分）
        $finalItemProblems = [];
        $currentPhase = (string) ($program['current_phase'] ?? '');
        foreach ($this->finalItemOrder as $key) {
            $item = $this->finalItems[$key];
            if ($item['program_id'] !== $programId) {
                continue;
            }
            if (in_array($item['status'], ['verified', 'waived'], true)) {
                continue;
            }
            $isCurrentBlocking = $item['is_block_gate'] && $item['stage'] === $currentPhase;
            $isOverdue = $item['due_date'] !== null
                && strtotime($item['due_date'] . ' 23:59:59') < $this->nowTs;
            if ($isCurrentBlocking || $isOverdue) {
                $finalItemProblems[] = $item['name'];
            }
        }
        if ($finalItemProblems !== []) {
            $score -= 5 * count($finalItemProblems);
            $reasons[] = 'Final Item 逾期或门禁阻断 ' . count($finalItemProblems)
                . ' 项: ' . implode('、', array_slice($finalItemProblems, 0, 5))
                . (count($finalItemProblems) > 5 ? ' 等' : '');
        }

        $score = max(0, min(100, $score));
        $level = $score >= 80 ? 'healthy' : ($score >= 60 ? 'watch' : 'risk');
        if ($reasons === []) {
            $reasons[] = '程序健康，无风险项';
        }
        return ['score' => $score, 'level' => $level, 'reasons' => $reasons];
    }

    /**
     * 研发程序度量（可按行业过滤）。
     *
     * @return array<string, mixed>
     */
    public function metrics(?string $industry = null): array
    {
        $programIds = $this->scopeProgramIds($industry);
        $programSet = array_flip($programIds);

        $byIndustry = array_fill_keys(array_keys(RndIndustryTemplates::INDUSTRIES), 0);
        $phaseDistribution = array_fill_keys(RndIndustryTemplates::PHASES, 0);
        $disciplineLoad = array_fill_keys(RndIndustryTemplates::DISCIPLINES, 0);
        $active = 0;
        $gateReady = 0;
        $gateBlocked = 0;
        $delayed = 0;
        $eol = 0;
        $healthTotal = 0;

        foreach ($programIds as $programId) {
            $program = $this->programs[$programId];
            $byIndustry[$program['industry']]++;
            $phaseDistribution[$program['current_phase']]++;
            if ($program['status'] === 'active') {
                $active++;
            }
            $gate = $this->gateReadiness($programId, $program['current_phase']);
            if ($gate['ready']) {
                $gateReady++;
            } else {
                $gateBlocked++;
            }
            $progress = $this->phaseProgress($programId);
            if ($progress['delayed']) {
                $delayed++;
            }
            if ($program['current_phase'] === 'eol') {
                $eol++;
            }
            $healthTotal += $this->programHealth($programId)['score'];
        }

        $certPending = 0;
        foreach ($this->deliverableOrder as $key) {
            $deliverable = $this->deliverables[$key];
            if (!isset($programSet[$deliverable['program_id']])) {
                continue;
            }
            if (in_array($deliverable['status'], ['draft', 'review'], true)) {
                $disciplineLoad[$deliverable['discipline']]++;
                if ($deliverable['doc_type'] === 'cert') {
                    $certPending++;
                }
            }
        }

        // ODM Final Design Item 度量
        $finalItemsTotal = 0;
        $finalItemsVerified = 0;
        $finalItemsOpen = 0;
        $finalItemsWaived = 0;
        $finalItemsOverdue = 0;
        $finalItemsBlocking = 0;
        $finalItemsBlockingCurrent = 0;
        $currentPhaseByProgram = [];
        foreach ($programIds as $programId) {
            $currentPhaseByProgram[$programId] = (string) ($this->programs[$programId]['current_phase'] ?? '');
        }
        foreach ($this->finalItemOrder as $key) {
            $item = $this->finalItems[$key];
            if (!isset($programSet[$item['program_id']])) {
                continue;
            }
            $finalItemsTotal++;
            $status = $item['status'];
            if ($status === 'verified') {
                $finalItemsVerified++;
                continue;
            }
            if ($status === 'waived') {
                $finalItemsWaived++;
                continue;
            }
            $finalItemsOpen++;
            if ($item['is_block_gate']) {
                $finalItemsBlocking++;
                if (($currentPhaseByProgram[$item['program_id']] ?? '') === $item['stage']) {
                    $finalItemsBlockingCurrent++;
                }
            }
            if ($item['due_date'] !== null
                && strtotime($item['due_date'] . ' 23:59:59') < $this->nowTs) {
                $finalItemsOverdue++;
            }
        }

        $count = count($programIds);
        return [
            'programs' => $count,
            'active' => $active,
            'by_industry' => $byIndustry,
            'phase_distribution' => $phaseDistribution,
            'gate_ready' => $gateReady,
            'gate_blocked' => $gateBlocked,
            'delayed' => $delayed,
            'cert_pending' => $certPending,
            'discipline_load' => $disciplineLoad,
            'avg_health' => $count > 0 ? round($healthTotal / $count, 1) : 0.0,
            'eol' => $eol,
            'final_items_total' => $finalItemsTotal,
            'final_items_verified' => $finalItemsVerified,
            'final_items_open' => $finalItemsOpen,
            'final_items_waived' => $finalItemsWaived,
            'final_items_overdue' => $finalItemsOverdue,
            'final_items_blocking' => $finalItemsBlocking,
            'final_items_blocking_current' => $finalItemsBlockingCurrent,
        ];
    }

    /**
     * 研发程序驾驶舱。
     *
     * @return array<string, mixed>
     */
    public function dashboard(): array
    {
        $industries = [];
        foreach (RndIndustryTemplates::INDUSTRIES as $code => $label) {
            $rows = $this->programs($code);
            $scoreTotal = 0;
            foreach ($rows as $row) {
                $scoreTotal += $row['health']['score'];
            }
            $industries[] = [
                'industry' => $code,
                'label' => $label,
                'programs' => count($rows),
                'active' => count(array_filter($rows, static fn (array $row): bool => $row['status'] === 'active')),
                'avg_health' => $rows === [] ? 0.0 : round($scoreTotal / count($rows), 1),
            ];
        }

        $funnel = [];
        foreach (RndIndustryTemplates::PHASES as $index => $phase) {
            $reached = 0;
            $approved = 0;
            $current = 0;
            foreach ($this->programOrder as $programId) {
                $program = $this->programs[$programId];
                $phaseRow = $this->phases[$programId . '|' . $phase] ?? null;
                $phaseStatus = $phaseRow['status'] ?? 'not_started';
                if ($phaseStatus === 'approved') {
                    $approved++;
                }
                if ($phaseStatus === 'approved'
                    || RndIndustryTemplates::phaseIndex($program['current_phase']) >= $index) {
                    $reached++;
                }
                if ($program['current_phase'] === $phase) {
                    $current++;
                }
            }
            $funnel[] = [
                'phase' => $phase,
                'label' => RndIndustryTemplates::PHASE_LABELS[$phase],
                'reached' => $reached,
                'approved' => $approved,
                'current' => $current,
            ];
        }

        $gateQueue = [];
        $risks = [];
        foreach ($this->programOrder as $programId) {
            $program = $this->programs[$programId];
            $phase = $program['current_phase'];
            $readiness = $this->gateReadiness($programId, $phase);
            $phaseRow = $this->phases[$programId . '|' . $phase] ?? null;
            $gateQueue[] = [
                'program_id' => $programId,
                'program_no' => $program['program_no'],
                'name' => $program['name'],
                'industry' => $program['industry'],
                'industry_label' => RndIndustryTemplates::industryLabel($program['industry']),
                'phase' => $phase,
                'label' => $readiness['label'],
                'status' => $phaseRow['status'] ?? 'not_started',
                'ready' => $readiness['ready'],
                'score' => $readiness['score'],
                'blockers' => count($readiness['blockers']),
                'submitted' => ($phaseRow['status'] ?? '') === 'gate_review',
            ];
            if (!$readiness['ready']) {
                $risks[] = [
                    'type' => 'gate_blocked',
                    'program_id' => $programId,
                    'message' => "程序 {$program['program_no']} 当前阶段「{$readiness['label']}」门禁未就绪，阻断 " . count($readiness['blockers']) . ' 项',
                    'level' => 'high',
                ];
            }
            $health = $this->programHealth($programId);
            $overdue = [];
            foreach ($this->deliverableOrder as $key) {
                $deliverable = $this->deliverables[$key];
                if ($deliverable['program_id'] !== $programId || !$deliverable['is_required']) {
                    continue;
                }
                if (in_array($deliverable['status'], ['approved', 'released', 'waived'], true)) {
                    continue;
                }
                if ($deliverable['due_date'] !== null && strtotime($deliverable['due_date'] . ' 23:59:59') < $this->nowTs) {
                    $overdue[] = $deliverable['id'];
                }
            }
            if ($overdue !== []) {
                $risks[] = [
                    'type' => 'deliverable_overdue',
                    'program_id' => $programId,
                    'message' => "程序 {$program['program_no']} 有 " . count($overdue) . ' 项必需交付物逾期',
                    'level' => 'high',
                ];
            }
            $progress = $this->phaseProgress($programId);
            if ($progress['delayed']) {
                $risks[] = [
                    'type' => 'phase_delayed',
                    'program_id' => $programId,
                    'message' => "程序 {$program['program_no']} 存在计划结束日已过且未通过的阶段",
                    'level' => 'medium',
                ];
            }
            $openBlockers = (int) ($this->signals[$programId]['open_blockers'] ?? 0);
            if ($openBlockers > 0) {
                $risks[] = [
                    'type' => 'open_blocker',
                    'program_id' => $programId,
                    'message' => "程序 {$program['program_no']} 存在 {$openBlockers} 个未关闭阻断问题",
                    'level' => 'high',
                ];
            }
            if (trim($program['pm_owner']) === '') {
                $risks[] = [
                    'type' => 'no_pm',
                    'program_id' => $programId,
                    'message' => "程序 {$program['program_no']} 未指派 PM 负责人",
                    'level' => 'medium',
                ];
            }
            if ($health['level'] === 'risk') {
                $risks[] = [
                    'type' => 'health_risk',
                    'program_id' => $programId,
                    'message' => "程序 {$program['program_no']} 健康度 {$health['score']} 分（风险）",
                    'level' => 'high',
                ];
            }
            // ODM Final Design Item：当前阶段门禁阻断风险 + 逾期风险
            if (in_array($phase, RndIndustryTemplates::FINAL_ITEM_STAGES, true)) {
                $finalReadiness = $this->finalItemReadiness($programId, $phase);
                if ($finalReadiness['ready'] === false) {
                    $risks[] = [
                        'type' => 'final_item_blocked',
                        'program_id' => $programId,
                        'message' => "程序 {$program['program_no']} 当前阶段「{$readiness['label']}」有 "
                            . count($finalReadiness['blockers']) . ' 项 Final Design Item 未闭环',
                        'level' => 'high',
                    ];
                }
            }
            $finalOverdue = [];
            foreach ($this->finalItemOrder as $key) {
                $item = $this->finalItems[$key];
                if ($item['program_id'] !== $programId) {
                    continue;
                }
                if (in_array($item['status'], ['verified', 'waived'], true)) {
                    continue;
                }
                if ($item['due_date'] !== null
                    && strtotime($item['due_date'] . ' 23:59:59') < $this->nowTs) {
                    $finalOverdue[] = $item['id'];
                }
            }
            if ($finalOverdue !== []) {
                $risks[] = [
                    'type' => 'final_item_overdue',
                    'program_id' => $programId,
                    'message' => "程序 {$program['program_no']} 有 " . count($finalOverdue) . ' 项 Final Design Item 逾期',
                    'level' => 'high',
                ];
            }
        }

        $metrics = $this->metrics();
        $finalItemOverview = [
            'total' => (int) $metrics['final_items_total'],
            'verified' => (int) $metrics['final_items_verified'],
            'open' => (int) $metrics['final_items_open'],
            'waived' => (int) $metrics['final_items_waived'],
            'overdue' => (int) $metrics['final_items_overdue'],
            'blocking' => (int) $metrics['final_items_blocking'],
            'blocking_current' => (int) ($metrics['final_items_blocking_current'] ?? 0),
            'completion' => $metrics['final_items_total'] > 0
                ? (int) round($metrics['final_items_verified'] / $metrics['final_items_total'] * 100)
                : 0,
        ];

        return [
            'metrics' => $metrics,
            'industries' => $industries,
            'industry_breakdown' => $industries,
            'phase_funnel' => $funnel,
            'gate_queue' => $gateQueue,
            'risks' => $risks,
            'final_items' => $finalItemOverview,
            'final_items_total' => $finalItemOverview['total'],
            'final_items_verified' => $finalItemOverview['verified'],
            'final_items_open' => $finalItemOverview['open'],
            'final_items_overdue' => $finalItemOverview['overdue'],
            'final_items_blocking' => $finalItemOverview['blocking'],
            'final_items_blocking_current' => $finalItemOverview['blocking_current'],
            'recent_events' => array_slice($this->timeline(), 0, 5),
        ];
    }

    /**
     * 引擎快照（页面/JSON 输出用）。
     *
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        return [
            'now' => $this->now,
            'metrics' => $this->metrics(),
            'programs' => $this->programs(),
            'final_items' => $this->allFinalItems(),
            'timeline' => $this->timeline(),
            'dashboard' => $this->dashboard(),
        ];
    }

    // -------------------------------------------------------------- 不可变更新

    /**
     * 阶段门决策（approved / rejected），返回新实例。
     *
     * @param array{qa?:bool|int|string,dqa?:bool|int|string,ca?:bool|int|string} $signoffs
     */
    public function withPhaseDecision(
        string $programId,
        string $phase,
        string $decision,
        array $signoffs,
        string $reviewer,
        string $note = ''
    ): self {
        $program = $this->fetchProgram($programId);
        $phase = self::assertPhase($phase);
        $decision = strtolower(trim($decision));
        if (!in_array($decision, ['approved', 'rejected'], true)) {
            throw new InvalidArgumentException("非法门禁决策: {$decision}");
        }
        $key = $programId . '|' . $phase;
        if (!isset($this->phases[$key])) {
            throw new InvalidArgumentException("阶段记录不存在: {$programId}/{$phase}");
        }
        $phaseRow = $this->phases[$key];
        if ($program['status'] === 'closed') {
            throw new InvalidArgumentException("程序已关闭: {$programId}");
        }
        if ($phaseRow['status'] !== 'gate_review') {
            throw new InvalidArgumentException("状态迁移非法: 阶段 {$phase} 当前状态 {$phaseRow['status']} 不可决策");
        }
        $normalizedSignoffs = self::normalizeSignoffs($signoffs);
        if ($decision === 'approved') {
            $readiness = $this->gateReadiness($programId, $phase, $normalizedSignoffs);
            if (($readiness['ready'] ?? false) !== true) {
                $reasons = array_slice((array) ($readiness['blockers'] ?? []), 0, 5);
                throw new InvalidArgumentException('阶段门未就绪，禁止批准：' . implode('；', $reasons));
            }
        }
        $reviewer = trim($reviewer);
        if ($reviewer === '') {
            $reviewer = '系统';
        }
        $note = trim($note);
        $label = RndIndustryTemplates::phaseLabel($phase, $program['industry']);

        $clone = clone $this;
        $clone->phases[$key]['status'] = $decision;
        $clone->phases[$key]['gate_decision'] = $decision;
        $clone->phases[$key]['gate_reviewer'] = $reviewer;
        $clone->phases[$key]['gate_note'] = $note;
        $clone->phases[$key]['decided_at'] = $this->now;
        $clone->phases[$key]['updated_at'] = $this->now;
        if ($decision === 'approved') {
            $clone->phases[$key]['actual_end'] = $this->now;
        }

        $reviewKey = $programId . '|' . $phase;
        $review = $this->reviews[$reviewKey] ?? [
            'id' => 'REV-' . $programId . '-' . $phase,
            'program_id' => $programId,
            'phase' => $phase,
            'reviewer' => '',
            'decision_note' => '',
            'created_at' => $this->now,
        ];
        $clone->reviews[$reviewKey] = array_merge($review, [
            'status' => $decision,
            'reviewer' => $reviewer,
            'qa_signoff' => $normalizedSignoffs['qa'],
            'dqa_signoff' => $normalizedSignoffs['dqa'],
            'ca_signoff' => $normalizedSignoffs['ca'],
            'decision_note' => $note,
            'decided_at' => $this->now,
        ]);

        if ($decision === 'approved') {
            if ($phase === 'eol') {
                $clone->programs[$programId]['current_phase'] = 'eol';
                $clone->programs[$programId]['status'] = 'closed';
            } elseif ($phase === 'mp') {
                $clone->programs[$programId]['current_phase'] = 'mp';
            } else {
                $next = null;
                foreach (RndIndustryTemplates::PHASES as $candidate) {
                    if (RndIndustryTemplates::phaseIndex($candidate) <= RndIndustryTemplates::phaseIndex($phase)) {
                        continue;
                    }
                    $candidateKey = $programId . '|' . $candidate;
                    $candidateStatus = $clone->phases[$candidateKey]['status'] ?? 'not_started';
                    if ($candidateStatus !== 'approved') {
                        $next = $candidate;
                        break;
                    }
                }
                if ($next !== null) {
                    $clone->programs[$programId]['current_phase'] = $next;
                }
            }
        }
        $clone->programs[$programId]['updated_at'] = $this->now;

        $decisionLabel = $decision === 'approved' ? '通过' : '驳回';
        $clone->appendEvent(
            $programId,
            'phase',
            $phase,
            $reviewer,
            $decision,
            "阶段「{$label}」门禁评审{$decisionLabel}" . ($note !== '' ? "：{$note}" : '')
        );
        return $clone;
    }

    /**
     * 提交阶段门评审（只允许当前阶段；EOL 可在 MP 通过后提交），返回新实例。
     */
    public function withPhaseSubmit(string $programId, string $phase, string $actor = '系统'): self
    {
        $program = $this->fetchProgram($programId);
        $phase = self::assertPhase($phase);
        $key = $programId . '|' . $phase;
        if (!isset($this->phases[$key])) {
            throw new InvalidArgumentException("阶段记录不存在: {$programId}/{$phase}");
        }
        if ($program['status'] === 'closed') {
            throw new InvalidArgumentException("程序已关闭: {$programId}");
        }
        $status = $this->phases[$key]['status'];
        if ($status === 'gate_review') {
            throw new InvalidArgumentException("状态迁移非法: 阶段 {$phase} 已处于门禁评审中");
        }
        if ($status === 'approved') {
            throw new InvalidArgumentException("状态迁移非法: 阶段 {$phase} 已通过门禁");
        }
        $isCurrent = $program['current_phase'] === $phase;
        $eolReady = $phase === 'eol'
            && $program['current_phase'] === 'mp'
            && ($this->phases[$programId . '|mp']['status'] ?? '') === 'approved';
        if (!$isCurrent && !$eolReady) {
            throw new InvalidArgumentException("只允许提交当前阶段: {$program['current_phase']}");
        }
        $actor = self::normalizeActor($actor);
        $label = RndIndustryTemplates::phaseLabel($phase, $program['industry']);

        $clone = clone $this;
        $clone->phases[$key]['status'] = 'gate_review';
        $clone->phases[$key]['updated_at'] = $this->now;

        $reviewKey = $programId . '|' . $phase;
        $review = $this->reviews[$reviewKey] ?? [
            'id' => 'REV-' . $programId . '-' . $phase,
            'program_id' => $programId,
            'phase' => $phase,
            'created_at' => $this->now,
        ];
        $clone->reviews[$reviewKey] = array_merge($review, [
            'status' => 'pending',
            'reviewer' => '',
            'qa_signoff' => false,
            'dqa_signoff' => false,
            'ca_signoff' => false,
            'decision_note' => '',
            'decided_at' => null,
        ]);
        $clone->appendEvent(
            $programId,
            'phase',
            $phase,
            $actor,
            'submitted',
            "阶段「{$label}」提交门禁评审"
        );
        return $clone;
    }

    /**
     * 更新交付物状态，返回新实例；事件 actor 使用 $actor（缺省“系统”）。
     */
    public function withDeliverableStatus(
        string $programId,
        string $deliverableId,
        string $status,
        ?string $actor = null
    ): self {
        $this->fetchProgram($programId);
        $deliverable = $this->deliverable($programId, $deliverableId);
        $status = strtolower(trim($status));
        if (!in_array($status, self::DELIVERABLE_STATUSES, true)) {
            throw new InvalidArgumentException("非法交付物状态: {$status}");
        }
        $actor = self::normalizeActor($actor);
        $previous = $deliverable['status'];

        $clone = clone $this;
        $key = $programId . '|' . $deliverable['id'];
        $clone->deliverables[$key]['status'] = $status;
        $clone->deliverables[$key]['updated_at'] = $this->now;
        $clone->appendEvent(
            $programId,
            'deliverable',
            $deliverable['id'],
            $actor,
            $status,
            "交付物「{$deliverable['name']}」状态由 {$previous} 变更为 {$status}"
        );
        return $clone;
    }

    /**
     * 更新职能状态（可同时指派 owner），返回新实例。
     */
    public function withDisciplineStatus(
        string $programId,
        string $phase,
        string $discipline,
        string $status,
        ?string $owner = null
    ): self {
        $program = $this->fetchProgram($programId);
        $phase = self::assertPhase($phase);
        $discipline = self::assertDiscipline($discipline);
        $status = strtolower(trim($status));
        if (!in_array($status, self::DISCIPLINE_STATUSES, true)) {
            throw new InvalidArgumentException("非法职能状态: {$status}");
        }
        $key = $programId . '|' . $phase . '|' . $discipline;
        if (!isset($this->disciplines[$key])) {
            throw new InvalidArgumentException("职能记录不存在: {$programId}/{$phase}/{$discipline}");
        }
        $row = $this->disciplines[$key];
        $previous = $row['status'];
        $actor = $owner !== null && trim($owner) !== '' ? trim($owner) : '系统';

        $clone = clone $this;
        $clone->disciplines[$key]['status'] = $status;
        if ($owner !== null && trim($owner) !== '') {
            $clone->disciplines[$key]['owner'] = trim($owner);
        }
        $clone->disciplines[$key]['updated_at'] = $this->now;
        $phaseLabel = RndIndustryTemplates::phaseLabel($phase, $program['industry']);
        $disciplineLabel = RndIndustryTemplates::disciplineLabel($discipline);
        $clone->appendEvent(
            $programId,
            'discipline',
            $discipline,
            $actor,
            $status,
            "阶段「{$phaseLabel}」职能「{$disciplineLabel}」状态由 {$previous} 变更为 {$status}"
        );
        return $clone;
    }

    /**
     * 更新 ODM Final Design Item 状态，返回新实例；状态机/证据/豁免说明强校验。
     */
    public function withFinalItemStatus(
        string $programId,
        string $itemId,
        string $status,
        ?string $owner = null,
        string $evidence = '',
        string $note = ''
    ): self {
        $this->fetchProgram($programId);
        $item = $this->fetchFinalItem($programId, $itemId);
        $status = strtolower(trim($status));
        if (!in_array($status, self::FINAL_ITEM_STATUSES, true)) {
            throw new InvalidArgumentException("非法 Final Item 状态: {$status}");
        }
        $previous = $item['status'];
        if ($previous === $status
            || !in_array($status, self::FINAL_ITEM_TRANSITIONS[$previous] ?? [], true)) {
            throw new InvalidArgumentException("状态迁移非法: Final Item {$item['id']} {$previous} → {$status}");
        }
        $evidence = trim($evidence);
        $note = trim($note);
        if ($status === 'verified' && $evidence === '') {
            throw new InvalidArgumentException('Final Item 验证必须填写证据（evidence）');
        }
        if ($status === 'waived' && $note === '') {
            throw new InvalidArgumentException('Final Item 豁免必须填写豁免说明（note）');
        }
        $owner = $owner !== null ? trim($owner) : '';
        $actor = $owner !== '' ? $owner : '系统';

        $clone = clone $this;
        $key = $programId . '|' . $item['id'];
        $clone->finalItems[$key]['status'] = $status;
        $clone->finalItems[$key]['updated_at'] = $this->now;
        if ($owner !== '') {
            $clone->finalItems[$key]['owner'] = $owner;
        }
        if ($evidence !== '') {
            $clone->finalItems[$key]['evidence_ref'] = $evidence;
        }
        if ($note !== '') {
            $clone->finalItems[$key]['note'] = $note;
        }
        if ($status === 'verified') {
            $clone->finalItems[$key]['verified_at'] = $this->now;
        }
        $clone->appendEvent(
            $programId,
            'final_item',
            $item['id'],
            $actor,
            $status,
            "Final Item「{$item['name']}」状态由 {$previous} 变更为 {$status}"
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
            'actor' => $actor,
            'action' => $action,
            'message' => $message,
            'created_at' => $this->now,
        ];
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function loadPrograms(array $rows): void
    {
        $programNos = [];
        foreach ($rows as $raw) {
            $id = self::normalizeId($raw['id'] ?? null, '程序 id');
            if (isset($this->programs[$id])) {
                throw new InvalidArgumentException("程序 id 重复: {$id}");
            }
            $programNo = self::normalizeText($raw['program_no'] ?? '', "程序 {$id} 编号");
            if ($programNo !== '') {
                if (isset($programNos[$programNo])) {
                    throw new InvalidArgumentException("程序编号重复: {$programNo}");
                }
                $programNos[$programNo] = true;
            }
            $industry = strtolower(self::normalizeText($raw['industry'] ?? '', "程序 {$id} 行业"));
            if (!RndIndustryTemplates::hasIndustry($industry)) {
                throw new InvalidArgumentException("程序 {$id} 行业非法: {$industry}");
            }
            $productType = strtolower(self::normalizeText($raw['product_type'] ?? '', "程序 {$id} 产品形态"));
            if ($productType !== ''
                && !in_array($productType, RndIndustryTemplates::PRODUCT_TYPES[$industry], true)) {
                throw new InvalidArgumentException("程序 {$id} 产品形态非法: {$productType}");
            }
            $status = strtolower(self::normalizeText($raw['status'] ?? 'active', "程序 {$id} 状态"));
            if (!in_array($status, self::PROGRAM_STATUSES, true)) {
                throw new InvalidArgumentException("程序 {$id} 状态非法: {$status}");
            }
            $currentPhase = strtolower(self::normalizeText(
                $raw['current_phase'] ?? RndIndustryTemplates::PHASES[0],
                "程序 {$id} 当前阶段"
            ));
            if (!RndIndustryTemplates::hasPhase($currentPhase)) {
                throw new InvalidArgumentException("程序 {$id} 当前阶段非法: {$currentPhase}");
            }
            $startDate = self::normalizeDate($raw['start_date'] ?? null, "程序 {$id} 开始日期");
            $targetDate = self::normalizeDate($raw['target_date'] ?? null, "程序 {$id} 目标日期");
            if ($startDate !== null && $targetDate !== null && strtotime($targetDate) < strtotime($startDate)) {
                throw new InvalidArgumentException("程序 {$id} 目标日期不得早于开始日期");
            }
            $this->programs[$id] = [
                'id' => $id,
                'program_no' => $programNo,
                'name' => self::normalizeText($raw['name'] ?? $id, "程序 {$id} 名称"),
                'industry' => $industry,
                'product_type' => $productType,
                'customer' => self::normalizeText($raw['customer'] ?? '', "程序 {$id} 客户"),
                'pm_owner' => self::normalizeText($raw['pm_owner'] ?? '', "程序 {$id} PM"),
                'status' => $status,
                'current_phase' => $currentPhase,
                'start_date' => $startDate,
                'target_date' => $targetDate,
                'budget_cents' => self::normalizeCents($raw['budget_cents'] ?? 0, "程序 {$id} 预算"),
                'spent_cents' => self::normalizeCents($raw['spent_cents'] ?? 0, "程序 {$id} 已用"),
                'project_id' => self::normalizeOptionalId($raw['project_id'] ?? null, "程序 {$id} 关联项目"),
                'description' => self::normalizeText($raw['description'] ?? '', "程序 {$id} 描述"),
                'created_at' => self::normalizeDateTime($raw['created_at'] ?? null, "程序 {$id} 创建时间", $this->now),
                'updated_at' => self::normalizeDateTime($raw['updated_at'] ?? null, "程序 {$id} 更新时间", $this->now),
            ];
            $this->programOrder[] = $id;
        }
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function loadPhases(array $rows): void
    {
        foreach ($rows as $raw) {
            $programId = self::normalizeId($raw['program_id'] ?? null, '阶段所属程序');
            if (!isset($this->programs[$programId])) {
                throw new InvalidArgumentException("阶段引用的程序不存在: {$programId}");
            }
            $phase = self::assertPhase($raw['phase'] ?? '');
            $key = $programId . '|' . $phase;
            if (isset($this->phases[$key])) {
                throw new InvalidArgumentException("阶段记录重复: {$programId}/{$phase}");
            }
            $status = strtolower(self::normalizeText($raw['status'] ?? 'not_started', "阶段 {$programId}/{$phase} 状态"));
            if (!in_array($status, self::PHASE_STATUSES, true)) {
                throw new InvalidArgumentException("阶段 {$programId}/{$phase} 状态非法: {$status}");
            }
            $this->phases[$key] = [
                'id' => self::normalizeText($raw['id'] ?? ('PH-' . $programId . '-' . $phase), "阶段 {$programId}/{$phase} id"),
                'program_id' => $programId,
                'phase' => $phase,
                'seq' => self::normalizeInt(
                    $raw['seq'] ?? (RndIndustryTemplates::phaseIndex($phase) + 1),
                    "阶段 {$programId}/{$phase} seq"
                ),
                'status' => $status,
                'planned_start' => self::normalizeDate($raw['planned_start'] ?? null, "阶段 {$programId}/{$phase} 计划开始"),
                'planned_end' => self::normalizeDate($raw['planned_end'] ?? null, "阶段 {$programId}/{$phase} 计划结束"),
                'actual_start' => self::normalizeDate($raw['actual_start'] ?? null, "阶段 {$programId}/{$phase} 实际开始"),
                'actual_end' => self::normalizeDate($raw['actual_end'] ?? null, "阶段 {$programId}/{$phase} 实际结束"),
                'gate_decision' => self::normalizeText($raw['gate_decision'] ?? '', "阶段 {$programId}/{$phase} 门禁决策"),
                'gate_reviewer' => self::normalizeText($raw['gate_reviewer'] ?? '', "阶段 {$programId}/{$phase} 评审人"),
                'gate_note' => self::normalizeText($raw['gate_note'] ?? '', "阶段 {$programId}/{$phase} 评审意见"),
                'decided_at' => self::normalizeDateTime($raw['decided_at'] ?? null, "阶段 {$programId}/{$phase} 决策时间"),
                'created_at' => self::normalizeDateTime($raw['created_at'] ?? null, "阶段 {$programId}/{$phase} 创建时间", $this->now),
                'updated_at' => self::normalizeDateTime($raw['updated_at'] ?? null, "阶段 {$programId}/{$phase} 更新时间", $this->now),
            ];
        }
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function loadDisciplines(array $rows): void
    {
        foreach ($rows as $raw) {
            $programId = self::normalizeId($raw['program_id'] ?? null, '职能所属程序');
            if (!isset($this->programs[$programId])) {
                throw new InvalidArgumentException("职能引用的程序不存在: {$programId}");
            }
            $phase = self::assertPhase($raw['phase'] ?? '');
            $discipline = self::assertDiscipline($raw['discipline'] ?? '');
            $key = $programId . '|' . $phase . '|' . $discipline;
            if (isset($this->disciplines[$key])) {
                throw new InvalidArgumentException("职能记录重复: {$programId}/{$phase}/{$discipline}");
            }
            $status = strtolower(self::normalizeText(
                $raw['status'] ?? 'not_started',
                "职能 {$programId}/{$phase}/{$discipline} 状态"
            ));
            if (!in_array($status, self::DISCIPLINE_STATUSES, true)) {
                throw new InvalidArgumentException("职能 {$programId}/{$phase}/{$discipline} 状态非法: {$status}");
            }
            $progress = self::normalizeInt($raw['progress'] ?? 0, "职能 {$programId}/{$phase}/{$discipline} 进度");
            if ($progress < 0 || $progress > 100) {
                throw new InvalidArgumentException("职能 {$programId}/{$phase}/{$discipline} 进度必须在 0-100 之间");
            }
            $this->disciplines[$key] = [
                'id' => self::normalizeText(
                    $raw['id'] ?? ('PD-' . $programId . '-' . $phase . '-' . $discipline),
                    "职能 {$programId}/{$phase}/{$discipline} id"
                ),
                'program_id' => $programId,
                'phase' => $phase,
                'discipline' => $discipline,
                'status' => $status,
                'owner' => self::normalizeText($raw['owner'] ?? '', "职能 {$programId}/{$phase}/{$discipline} 负责人"),
                'progress' => $progress,
                'note' => self::normalizeText($raw['note'] ?? '', "职能 {$programId}/{$phase}/{$discipline} 备注"),
                'updated_at' => self::normalizeDateTime(
                    $raw['updated_at'] ?? null,
                    "职能 {$programId}/{$phase}/{$discipline} 更新时间",
                    $this->now
                ),
            ];
        }
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function loadDeliverables(array $rows): void
    {
        foreach ($rows as $raw) {
            $programId = self::normalizeId($raw['program_id'] ?? null, '交付物所属程序');
            if (!isset($this->programs[$programId])) {
                throw new InvalidArgumentException("交付物引用的程序不存在: {$programId}");
            }
            $phase = self::assertPhase($raw['phase'] ?? '');
            $discipline = self::assertDiscipline($raw['discipline'] ?? '');
            $id = self::normalizeId($raw['id'] ?? null, '交付物 id');
            $key = $programId . '|' . $id;
            if (isset($this->deliverables[$key])) {
                throw new InvalidArgumentException("交付物 id 重复: {$programId}/{$id}");
            }
            $docType = strtolower(self::normalizeText($raw['doc_type'] ?? 'doc', "交付物 {$id} 类型"));
            if (!isset(RndIndustryTemplates::DELIVERABLE_TYPES[$docType])) {
                throw new InvalidArgumentException("交付物 {$id} 类型非法: {$docType}");
            }
            $status = strtolower(self::normalizeText($raw['status'] ?? 'draft', "交付物 {$id} 状态"));
            if (!in_array($status, self::DELIVERABLE_STATUSES, true)) {
                throw new InvalidArgumentException("交付物 {$id} 状态非法: {$status}");
            }
            $this->deliverables[$key] = [
                'id' => $id,
                'program_id' => $programId,
                'phase' => $phase,
                'discipline' => $discipline,
                'name' => self::normalizeText($raw['name'] ?? $id, "交付物 {$id} 名称"),
                'doc_type' => $docType,
                'is_required' => self::normalizeBool($raw['is_required'] ?? false),
                'status' => $status,
                'owner' => self::normalizeText($raw['owner'] ?? '', "交付物 {$id} 负责人"),
                'due_date' => self::normalizeDate($raw['due_date'] ?? null, "交付物 {$id} 截止日期"),
                'version' => self::normalizeText($raw['version'] ?? '', "交付物 {$id} 版本"),
                'file_ref' => self::normalizeText($raw['file_ref'] ?? '', "交付物 {$id} 文件"),
                'note' => self::normalizeText($raw['note'] ?? '', "交付物 {$id} 备注"),
                'created_at' => self::normalizeDateTime($raw['created_at'] ?? null, "交付物 {$id} 创建时间", $this->now),
                'updated_at' => self::normalizeDateTime($raw['updated_at'] ?? null, "交付物 {$id} 更新时间", $this->now),
            ];
            $this->deliverableOrder[] = $key;
        }
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function loadReviews(array $rows): void
    {
        foreach ($rows as $raw) {
            $programId = self::normalizeId($raw['program_id'] ?? null, '阶段门评审所属程序');
            if (!isset($this->programs[$programId])) {
                throw new InvalidArgumentException("阶段门评审引用的程序不存在: {$programId}");
            }
            $phase = self::assertPhase($raw['phase'] ?? '');
            $key = $programId . '|' . $phase;
            if (isset($this->reviews[$key])) {
                throw new InvalidArgumentException("阶段门评审重复: {$programId}/{$phase}");
            }
            $status = strtolower(self::normalizeText($raw['status'] ?? 'pending', "阶段门评审 {$programId}/{$phase} 状态"));
            if (!in_array($status, self::REVIEW_STATUSES, true)) {
                throw new InvalidArgumentException("阶段门评审 {$programId}/{$phase} 状态非法: {$status}");
            }
            $this->reviews[$key] = [
                'id' => self::normalizeText(
                    $raw['id'] ?? ('REV-' . $programId . '-' . $phase),
                    "阶段门评审 {$programId}/{$phase} id"
                ),
                'program_id' => $programId,
                'phase' => $phase,
                'status' => $status,
                'reviewer' => self::normalizeText($raw['reviewer'] ?? '', "阶段门评审 {$programId}/{$phase} 评审人"),
                'qa_signoff' => self::normalizeBool($raw['qa_signoff'] ?? false),
                'dqa_signoff' => self::normalizeBool($raw['dqa_signoff'] ?? false),
                'ca_signoff' => self::normalizeBool($raw['ca_signoff'] ?? false),
                'decision_note' => self::normalizeText($raw['decision_note'] ?? '', "阶段门评审 {$programId}/{$phase} 结论"),
                'decided_at' => self::normalizeDateTime($raw['decided_at'] ?? null, "阶段门评审 {$programId}/{$phase} 决策时间"),
                'created_at' => self::normalizeDateTime($raw['created_at'] ?? null, "阶段门评审 {$programId}/{$phase} 创建时间", $this->now),
            ];
        }
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function loadFinalItems(array $rows): void
    {
        foreach ($rows as $raw) {
            $programId = self::normalizeId($raw['program_id'] ?? null, 'Final Item 所属程序');
            if (!isset($this->programs[$programId])) {
                throw new InvalidArgumentException("Final Item 引用的程序不存在: {$programId}");
            }
            $id = self::normalizeId($raw['id'] ?? null, 'Final Item id');
            $key = $programId . '|' . $id;
            if (isset($this->finalItems[$key])) {
                throw new InvalidArgumentException("Final Item id 重复: {$programId}/{$id}");
            }
            $stage = self::assertFinalItemStage($raw['stage'] ?? '');
            $itemType = strtolower(self::normalizeText($raw['item_type'] ?? '', "Final Item {$id} 类型"));
            if (!isset(RndIndustryTemplates::FINAL_ITEM_TYPES[$itemType])) {
                throw new InvalidArgumentException("Final Item {$id} 类型非法: {$itemType}");
            }
            $discipline = self::assertDiscipline($raw['owner_discipline'] ?? '');
            $status = strtolower(self::normalizeText($raw['status'] ?? 'not_started', "Final Item {$id} 状态"));
            if (!in_array($status, self::FINAL_ITEM_STATUSES, true)) {
                throw new InvalidArgumentException("Final Item {$id} 状态非法: {$status}");
            }
            $evidenceType = strtolower(self::normalizeText($raw['evidence_type'] ?? '', "Final Item {$id} 证据类型"));
            if ($evidenceType !== '' && !in_array($evidenceType, self::FINAL_ITEM_EVIDENCE_TYPES, true)) {
                throw new InvalidArgumentException("Final Item {$id} 证据类型非法: {$evidenceType}");
            }
            $this->finalItems[$key] = [
                'id' => $id,
                'program_id' => $programId,
                'stage' => $stage,
                'item_no' => self::normalizeInt(
                    $raw['item_no'] ?? (RndIndustryTemplates::phaseIndex($stage) + 1),
                    "Final Item {$id} 条目序号"
                ),
                'name' => self::normalizeText($raw['name'] ?? $id, "Final Item {$id} 名称"),
                'item_type' => $itemType,
                'discipline' => $discipline,
                'artifact' => self::normalizeText($raw['artifact'] ?? '', "Final Item {$id} 产物说明"),
                'goal' => self::normalizeText($raw['goal'] ?? '', "Final Item {$id} 验收目标"),
                'is_block_gate' => self::normalizeBool($raw['is_block_gate'] ?? true),
                'status' => $status,
                'owner' => self::normalizeText($raw['owner'] ?? '', "Final Item {$id} 负责人"),
                'evidence_ref' => self::normalizeText($raw['evidence_ref'] ?? '', "Final Item {$id} 证据"),
                'evidence_type' => $evidenceType,
                'due_date' => self::normalizeDate($raw['due_date'] ?? null, "Final Item {$id} 截止日期"),
                'verified_at' => self::normalizeDateTime($raw['verified_at'] ?? null, "Final Item {$id} 验证时间"),
                'note' => self::normalizeText($raw['note'] ?? '', "Final Item {$id} 备注"),
                'created_at' => self::normalizeDateTime($raw['created_at'] ?? null, "Final Item {$id} 创建时间", $this->now),
                'updated_at' => self::normalizeDateTime($raw['updated_at'] ?? null, "Final Item {$id} 更新时间", $this->now),
            ];
            $this->finalItemOrder[] = $key;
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
            $programId = self::normalizeText($raw['program_id'] ?? '', "事件 {$id} 程序");
            if ($programId !== '' && !isset($this->programs[$programId])) {
                throw new InvalidArgumentException("事件 {$id} 引用的程序不存在: {$programId}");
            }
            $this->events[] = [
                'id' => $id,
                'program_id' => $programId,
                'entity_type' => strtolower(self::normalizeText($raw['entity_type'] ?? 'program', "事件 {$id} 实体类型")),
                'entity_id' => self::normalizeText($raw['entity_id'] ?? '', "事件 {$id} 实体 id"),
                'actor' => self::normalizeActor($raw['actor'] ?? null),
                'action' => self::normalizeText($raw['action'] ?? '', "事件 {$id} 动作"),
                'message' => self::normalizeText($raw['message'] ?? '', "事件 {$id} 消息"),
                'created_at' => self::normalizeDateTime($raw['created_at'] ?? null, "事件 {$id} 时间", $this->now),
            ];
            if (preg_match('/^EV-(\d+)$/', $id, $matches) === 1) {
                $this->eventSeq = max($this->eventSeq, (int) $matches[1]);
            }
        }
    }

    /**
     * @param mixed $signals
     */
    private function loadSignals(mixed $signals): void
    {
        if ($signals === null) {
            return;
        }
        if (!is_array($signals)) {
            throw new InvalidArgumentException('signals 必须是数组');
        }
        foreach ($signals as $programId => $signal) {
            if (!is_array($signal)) {
                throw new InvalidArgumentException("程序 {$programId} 的 signals 必须是数组");
            }
            $normalizedProgramId = trim((string) $programId);
            if ($normalizedProgramId === '') {
                throw new InvalidArgumentException('signals 的程序 id 不能为空');
            }
            $this->signals[$normalizedProgramId] = [
                'open_blockers' => self::normalizeIntSuffix($signal['open_blockers'] ?? 0, "程序 {$normalizedProgramId} open_blockers"),
                'open_issues' => self::normalizeIntSuffix($signal['open_issues'] ?? 0, "程序 {$normalizedProgramId} open_issues"),
                'linked_project_id' => self::normalizeOptionalId(
                    $signal['linked_project_id'] ?? null,
                    "程序 {$normalizedProgramId} 关联项目"
                ),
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

    /** @return array<string, mixed> */
    private function fetchFinalItem(string $programId, string $itemId): array
    {
        $itemId = trim($itemId);
        $key = $programId . '|' . $itemId;
        if (!isset($this->finalItems[$key])) {
            throw new InvalidArgumentException("Final Item 不存在: {$itemId}");
        }
        return $this->finalItems[$key];
    }

    /** @return list<array<string, mixed>> */
    private function allFinalItems(): array
    {
        $out = [];
        foreach ($this->finalItemOrder as $key) {
            $out[] = $this->finalItems[$key];
        }
        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function finalItemsOfStage(string $programId, string $stage): array
    {
        $out = [];
        foreach ($this->finalItemOrder as $key) {
            $item = $this->finalItems[$key];
            if ($item['program_id'] === $programId && $item['stage'] === $stage) {
                $out[] = $item;
            }
        }
        return $out;
    }

    private static function assertFinalItemStage(string $stage): string
    {
        $stage = strtolower(trim($stage));
        if (!in_array($stage, RndIndustryTemplates::FINAL_ITEM_STAGES, true)) {
            throw new InvalidArgumentException("非法 Final Item 阶段: {$stage}");
        }
        return $stage;
    }

    /** 阶段过滤参数：允许 9 个合法阶段（非 ODM 阶段返回空结果），未知阶段拒绝。 */
    private static function assertPhaseFilter(string $stage): string
    {
        $stage = strtolower(trim($stage));
        if (!RndIndustryTemplates::hasPhase($stage)) {
            throw new InvalidArgumentException("非法阶段: {$stage}");
        }
        return $stage;
    }

    /** @return list<array<string, mixed>> */
    private function phasesForProgram(string $programId): array
    {
        $rows = [];
        foreach (RndIndustryTemplates::PHASES as $phase) {
            $key = $programId . '|' . $phase;
            if (isset($this->phases[$key])) {
                $rows[] = $this->phases[$key];
            }
        }
        return $rows;
    }

    /** @return list<array<string, mixed>> */
    private function deliverablesOfPhase(string $programId, string $phase): array
    {
        $rows = [];
        foreach ($this->deliverableOrder as $key) {
            $row = $this->deliverables[$key];
            if ($row['program_id'] === $programId && $row['phase'] === $phase) {
                $rows[] = $row;
            }
        }
        return $rows;
    }

    /**
     * @return list<string>
     */
    private function scopeProgramIds(?string $industry): array
    {
        if ($industry === null) {
            return $this->programOrder;
        }
        $industry = strtolower(trim($industry));
        if (!RndIndustryTemplates::hasIndustry($industry)) {
            throw new InvalidArgumentException("非法行业: {$industry}");
        }
        $out = [];
        foreach ($this->programOrder as $id) {
            if ($this->programs[$id]['industry'] === $industry) {
                $out[] = $id;
            }
        }
        return $out;
    }

    /**
     * @param array<string, mixed> $signoffs
     * @return array{qa: bool, dqa: bool, ca: bool}
     */
    private static function normalizeSignoffs(array $signoffs): array
    {
        $normalized = ['qa' => false, 'dqa' => false, 'ca' => false];
        if (array_is_list($signoffs)) {
            foreach ($signoffs as $signoff) {
                if (is_string($signoff) && isset($normalized[$signoff])) {
                    $normalized[$signoff] = true;
                }
            }
            return $normalized;
        }
        foreach ($normalized as $key => $unused) {
            $normalized[$key] = self::normalizeBool($signoffs[$key] ?? false);
        }
        return $normalized;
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

    private static function assertPhase(string $phase): string
    {
        $phase = strtolower(trim($phase));
        if (!RndIndustryTemplates::hasPhase($phase)) {
            throw new InvalidArgumentException("非法阶段: {$phase}");
        }
        return $phase;
    }

    private static function assertDiscipline(string $discipline): string
    {
        $discipline = strtolower(trim($discipline));
        if (!RndIndustryTemplates::hasDiscipline($discipline)) {
            throw new InvalidArgumentException("非法职能: {$discipline}");
        }
        return $discipline;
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
        if ($value === false || $value === 0 || $value === '0' || $value === 'false' || $value === null || $value === '') {
            return false;
        }
        if (is_bool($value)) {
            return $value;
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
