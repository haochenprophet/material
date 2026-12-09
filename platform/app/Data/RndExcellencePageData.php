<?php
declare(strict_types=1);

/**
 * Jobs 研发卓越 · 产品卓越页面取数（迭代 2）。
 *
 * - engine()：返回 {engine, demo, source, persisted, principles, focus, summary}。
 *   DB 模式优先复用 RndProgramPageData 的 R&D 程序快照，并合并
 *   PdoRndExcellenceRepository 的 assessments/focusItems/reviews；
 *   表缺失 / 仓储异常 / 无库时降级默认评估或演示快照，不 500。
 * - demoSnapshot()：确定性演示数据（4 程序 × 评估 × focus/review/claim）。
 * - programOptions() / assessmentFor()：评估维护与组合专注表单使用的程序选项与回填。
 * - lensDefinitions()：五透镜与 PI 映射（页面分组展示用）。
 *
 * 页面只依赖本类与 RndExcellenceEngine 契约；读取不写数据库。
 */
final class RndExcellencePageData
{
    /** 演示数据固定基准日期（确定性） */
    public const DEMO_DATE = '2026-12-07';

    /** 五透镜：Focus / Craft / Ownership / Accountability / Ship */
    private const LENSES = [
        'focus' => ['label' => 'Focus 专注', 'principles' => ['PI-01', 'PI-06', 'PI-19', 'PI-20', 'PI-21']],
        'craft' => ['label' => 'Craft 匠心', 'principles' => ['PI-03', 'PI-04', 'PI-05', 'PI-14', 'PI-22']],
        'ownership' => ['label' => 'Ownership 端到端', 'principles' => ['PI-02', 'PI-16', 'PI-17']],
        'accountability' => ['label' => 'Accountability 责任', 'principles' => ['PI-07', 'PI-08', 'PI-09', 'PI-10', 'PI-11', 'PI-18']],
        'ship' => ['label' => 'Ship 交付', 'principles' => ['PI-12', 'PI-13', 'PI-15', 'PI-23', 'PI-24']],
    ];

    /** DRI 深度五维（迭代 5：阶段门/检查项/任务/风险/决策各一条 DRI）。 */
    private const DRI_SCOPES = [
        'stage' => '阶段门',
        'checks' => '检查项',
        'tasks' => '任务',
        'risks' => '风险',
        'decisions' => '决策',
    ];

    /**
     * @return array{engine: RndExcellenceEngine, demo: bool, source: string, persisted: bool, persisted_assessments: list<string>, principles: list<array<string,mixed>>, focus: array<string,mixed>, summary: array<string,mixed>, events: list<array<string,mixed>>}
     */
    public static function engine(): array
    {
        if (Database::configured()) {
            try {
                $rndLoaded = RndProgramPageData::engine();
                if ((string) ($rndLoaded['source'] ?? '') === 'database') {
                    $programs = (array) $rndLoaded['engine']->programs();
                    [$persistedAssessments, $persistedFocusItems, $persistedReviews, $persisted, $persistedEvents] = self::persistedExcellenceData();
                    $persistedAssessmentIds = [];
                    foreach ($persistedAssessments as $persistedAssessmentRow) {
                        if (is_array($persistedAssessmentRow) && (string) ($persistedAssessmentRow['program_id'] ?? '') !== '') {
                            $persistedAssessmentIds[] = (string) $persistedAssessmentRow['program_id'];
                        }
                    }
                    $snapshot = self::fromRndPrograms($programs, $persistedAssessments, $persistedFocusItems, $persistedReviews);
                    return self::result(new RndExcellenceEngine($snapshot), false, 'database', $persisted, $persistedAssessmentIds, $persistedEvents);
                }
                // 数据库已配置但 R&D 程序为空/不可用：降级演示（demo_empty/demo_error）。
                $source = (string) ($rndLoaded['source'] ?? 'demo_error');
                return self::result(new RndExcellenceEngine(self::demoSnapshot()), true, $source === 'demo_empty' ? 'demo_empty' : 'demo_error', false, []);
            } catch (Throwable $e) {
                AppLog::warning(__FILE__, $e);
                return self::result(new RndExcellenceEngine(self::demoSnapshot()), true, 'demo_error', false, []);
            }
        }

        return self::result(new RndExcellenceEngine(self::demoSnapshot()), true, 'demo_not_configured', false, []);
    }

    /**
     * 读取卓越持久化数据（迁移 131 评估/专注/评审 + 审计事件）；表缺失/仓储异常时返回空并降级，不 500。
     *
     * @return array{0: list<array<string,mixed>>, 1: list<array<string,mixed>>, 2: list<array<string,mixed>>, 3: bool, 4: list<array<string,mixed>>}
     */
    private static function persistedExcellenceData(): array
    {
        if (!class_exists('PdoRndExcellenceRepository')) {
            return [[], [], [], false, []];
        }
        try {
            $repo = new PdoRndExcellenceRepository(Database::pdo());
            $assessments = method_exists($repo, 'assessments') ? (array) $repo->assessments() : [];
            $focusItems = method_exists($repo, 'focusItems') ? (array) $repo->focusItems('active') : [];
            $reviews = method_exists($repo, 'reviews') ? (array) $repo->reviews() : [];
            // 迭代 7：审计事件（events() 契约可能尚未落盘，method_exists 降级为空）。
            $events = method_exists($repo, 'events') ? (array) $repo->events() : [];
            return [$assessments, $focusItems, $reviews, true, $events];
        } catch (Throwable $e) {
            AppLog::warning(__FILE__, $e);
            return [[], [], [], false, []];
        }
    }

    /**
     * @param list<string> $persistedAssessmentIds
     * @param list<array<string,mixed>> $events
     * @return array{engine: RndExcellenceEngine, demo: bool, source: string, persisted: bool, persisted_assessments: list<string>, principles: list<array<string,mixed>>, focus: array<string,mixed>, summary: array<string,mixed>, events: list<array<string,mixed>>}
     */
    private static function result(RndExcellenceEngine $engine, bool $demo, string $source, bool $persisted = false, array $persistedAssessmentIds = [], array $events = []): array
    {
        $principles = [];
        try {
            $principles = (array) $engine->principles();
        } catch (Throwable) {
            $principles = [];
        }
        if ($principles === []) {
            $principles = self::principleFallback();
        }
        $focus = [];
        try {
            $focus = (array) $engine->focusPortfolio();
        } catch (Throwable) {
            $focus = [];
        }
        $summary = [];
        try {
            $summary = (array) $engine->kpis();
        } catch (Throwable) {
            $summary = [];
        }
        return [
            'engine' => $engine,
            'demo' => $demo,
            'source' => $source,
            'persisted' => $persisted,
            'persisted_assessments' => $persistedAssessmentIds,
            'principles' => $principles,
            'focus' => $focus,
            'summary' => $summary,
            'events' => $events,
        ];
    }

    /**
     * 表单程序选项（评估维护 / 组合专注使用）。
     *
     * @return list<array{id: string, program_no: string, name: string, industry: string, status: string, current_phase: string}>
     */
    public static function programOptions(): array
    {
        $options = [];
        try {
            $loaded = self::engine();
            foreach ($loaded['engine']->programs() as $program) {
                $options[] = [
                    'id' => (string) ($program['id'] ?? ''),
                    'program_no' => (string) ($program['program_no'] ?? ''),
                    'name' => (string) ($program['name'] ?? ''),
                    'industry' => (string) ($program['industry'] ?? ''),
                    'status' => (string) ($program['status'] ?? 'active'),
                    'current_phase' => (string) ($program['current_phase'] ?? ''),
                ];
            }
        } catch (Throwable $e) {
            AppLog::warning(__FILE__, $e);
            return [];
        }
        return $options;
    }

    /**
     * 指定程序的当前评估（用于维护表单回填）；不存在时返回空评估结构。
     *
     * @return array<string, mixed>
     */
    public static function assessmentFor(string $programId): array
    {
        try {
            $loaded = self::engine();
            return (array) $loaded['engine']->assessment($programId);
        } catch (Throwable) {
            return self::emptyAssessment();
        }
    }

    /**
     * 指定程序的卓越评分（迭代 3：R&D 程序详情只读门禁面板使用）；异常返回空数组，不抛。
     *
     * @return array<string, mixed>
     */
    public static function programScore(string $programId): array
    {
        $programId = trim($programId);
        if ($programId === '') {
            return [];
        }
        try {
            $loaded = self::engine();
            // DB 模式下仅“已持久化评估”的程序才视为有评估数据；默认“待完善”占位不对外展示为评分。
            if ((string) ($loaded['source'] ?? '') === 'database'
                && !in_array($programId, array_map('strval', (array) ($loaded['persisted_assessments'] ?? [])), true)) {
                return [];
            }
            $score = $loaded['engine']->score($programId);
            return is_array($score) ? $score : [];
        } catch (Throwable $e) {
            AppLog::warning(__FILE__, $e);
            return [];
        }
    }

    /**
     * 评审日历维护表单的程序选项（迭代 3）。
     *
     * @return list<array{id: string, program_no: string, name: string, industry: string, industry_label: string, status: string, current_phase: string, current_phase_label: string}>
     */
    public static function reviewFormPrograms(): array
    {
        $options = [];
        try {
            $loaded = self::engine();
            foreach ($loaded['engine']->programs() as $program) {
                $industry = (string) ($program['industry'] ?? '');
                $currentPhase = (string) ($program['current_phase'] ?? '');
                $options[] = [
                    'id' => (string) ($program['id'] ?? ''),
                    'program_no' => (string) ($program['program_no'] ?? ''),
                    'name' => (string) ($program['name'] ?? ''),
                    'industry' => $industry,
                    'industry_label' => $industry !== '' ? RndIndustryTemplates::industryLabel($industry) : '',
                    'status' => (string) ($program['status'] ?? 'active'),
                    'current_phase' => $currentPhase,
                    'current_phase_label' => $currentPhase !== '' ? RndIndustryTemplates::phaseLabel($currentPhase) : '',
                ];
            }
        } catch (Throwable $e) {
            AppLog::warning(__FILE__, $e);
            return [];
        }
        return $options;
    }

    /**
     * 空评估结构（表单回填兜底；与引擎 emptyAssessment 对齐）。
     *
     * @return array<string, mixed>
     */
    private static function emptyAssessment(): array
    {
        return [
            'vision' => ['user' => '', 'pain' => '', 'north_star' => '', 'not_doing' => '', 'mission' => '', 'success_metric' => '', 'dri' => ''],
            'team' => ['size' => 0, 'a_players' => 0, 'key_roles' => [], 'committee_risk' => false],
            'craft' => ['simplicity' => 0, 'design' => 0, 'integration' => 0, 'quality' => 0, 'experience' => 0],
            'demo' => ['evidence_type' => '', 'evidence_ref' => '', 'reviewed_at' => '', 'executives' => []],
            'ship' => ['milestone_committed' => '', 'milestone_actual' => '', 'delay_reason' => '', 'tradeoffs' => []],
            'review' => ['cadence' => '', 'last_review' => '', 'next_review' => '', 'attendees' => []],
            'dri_scopes' => ['stage' => '', 'checks' => '', 'tasks' => '', 'risks' => '', 'decisions' => ''],
            'secrecy' => 'internal',
            'redlines' => [],
            'claims' => [],
        ];
    }

    /**
     * 五透镜定义（code => label/principles），页面分组与 KPI 使用。
     *
     * @return array<string, array{label: string, principles: list<string>}>
     */
    public static function lensDefinitions(): array
    {
        return self::LENSES;
    }

    /**
     * 4 个 R&D 程序演示快照（复用 v2 程序风格的行业/阶段语义）。
     *
     * @return array<string, mixed>
     */
    public static function demoSnapshot(): array
    {
        $today = self::DEMO_DATE;
        $programs = [
            ['id' => '1', 'program_no' => 'RDP-20260601-A1B2C', 'name' => '擎云 X1 旗舰超极本', 'industry' => 'laptop', 'status' => 'active', 'current_phase' => 'dvt'],
            ['id' => '2', 'program_no' => 'RDP-20260301-9A0B1', 'name' => '智驾域控制器 ADC-3', 'industry' => 'automotive', 'status' => 'active', 'current_phase' => 'pvt'],
            ['id' => '3', 'program_no' => 'RDP-20260815-D3E4F', 'name' => '星曜 S9 折叠屏手机', 'industry' => 'phone', 'status' => 'active', 'current_phase' => 'evt'],
            ['id' => '4', 'program_no' => 'RDP-20260901-7C8D9', 'name' => '云净空气净化器 A6', 'industry' => 'appliance', 'status' => 'active', 'current_phase' => 'mp'],
        ];
        $assessments = [
            // P1：五透镜完整、无阻断无警告（excellent 基线）。
            [
                'id' => 1,
                'program_id' => '1',
                'vision' => [
                    'user' => '全球高端商务与专业办公用户',
                    'pain' => '移动办公续航焦虑、隐私不可感知、跨设备协同割裂',
                    'north_star' => '开盖即用、全天续航、隐私状态可感可控',
                    'not_doing' => '不做游戏本价格战，不追多端口堆料',
                    'mission' => '让专业办公在任何地点保持专注',
                    'success_metric' => '续航 ≥18h，企业客户满意度 ≥90%',
                    'dri' => '陈工',
                ],
                'team' => ['size' => 12, 'a_players' => 8, 'key_roles' => ['PM', 'EE', 'ME', 'QA', 'CA'], 'committee_risk' => false],
                'dri_scopes' => ['stage' => '陈工', 'checks' => '陈工', 'tasks' => '陈工', 'risks' => '陈工', 'decisions' => '陈工'],
                'craft' => ['simplicity' => 5, 'design' => 4, 'integration' => 5, 'quality' => 4, 'experience' => 4],
                'demo' => ['evidence_type' => 'live_demo', 'evidence_ref' => 'Proto-A-2026-12', 'reviewed_at' => '2026-12-04', 'executives' => ['CTO', '产品 VP']],
                'ship' => ['milestone_committed' => '2027-01-31', 'milestone_actual' => '2027-01-28', 'delay_reason' => '', 'tradeoffs' => ['减少一个 USB-A 端口换取整机厚度']],
                'review' => ['cadence' => 'weekly', 'last_review' => '2026-12-04', 'next_review' => '2026-12-11', 'attendees' => ['CTO', 'PM', 'EE', 'QA']],
                'secrecy' => 'confidential',
                'redlines' => [],
                'claims' => [
                    ['claim' => '整机续航 18 小时', 'evidence' => 'BATT-18H 实测报告', 'verified' => true],
                    ['claim' => 'IP54 防尘防水', 'evidence' => '可靠性测试 REL-IP54', 'verified' => true],
                ],
            ],
            // P2：评估完整但存在委员会风险 / 延期无理由 / defer 未记录理由（strong/警告场景）。
            [
                'id' => 2,
                'program_id' => '2',
                'vision' => [
                    'user' => '主机厂 L2+ 智驾平台团队',
                    'pain' => '域控散热与功能安全验证周期不可控',
                    'north_star' => '功能安全可审计、量产一次通过',
                    'not_doing' => '不做整车软件，只做域控与基础软件',
                    'mission' => '让智能驾驶控制器安全可靠地量产',
                    'success_metric' => 'PPAP 一次通过，DPPM < 50',
                    'dri' => '周工',
                ],
                'team' => ['size' => 26, 'a_players' => 12, 'key_roles' => ['PM', 'EE', 'ME', 'QA', 'CA'], 'committee_risk' => true],
                'dri_scopes' => ['stage' => '周工', 'checks' => '周工', 'tasks' => '周工', 'risks' => '周工', 'decisions' => '周工'],
                'craft' => ['simplicity' => 4, 'design' => 4, 'integration' => 4, 'quality' => 4, 'experience' => 4],
                'demo' => ['evidence_type' => 'prototype', 'evidence_ref' => 'ADC3-PVT-Build01', 'reviewed_at' => '2026-12-03', 'executives' => ['CTO']],
                'ship' => ['milestone_committed' => '2026-12-15', 'milestone_actual' => '2026-12-22', 'delay_reason' => '', 'tradeoffs' => ['先交付 A 样功能，B 样补充热管理']],
                'review' => ['cadence' => 'biweekly', 'last_review' => '2026-12-02', 'next_review' => '2026-12-16', 'attendees' => ['CTO', 'PM', 'QA']],
                'secrecy' => 'internal',
                'redlines' => [],
                'claims' => [
                    ['claim' => 'PPAP 一次通过', 'evidence' => 'PPAP 预审报告', 'verified' => true],
                    ['claim' => '量产一次通过', 'evidence' => 'PPAP 预审（待客户确认）', 'verified' => false],
                ],
            ],
            // P3：Craft 维度 <3 + claim 缺证据（watch/阻断场景）。
            [
                'id' => 3,
                'program_id' => '3',
                'vision' => [
                    'user' => '高端折叠屏手机用户',
                    'pain' => '折痕、续航与影像体验难以兼得',
                    'north_star' => '展开即平板、合起即手机的无缝体验',
                    'not_doing' => '不追参数第一，不做低端折叠',
                    'mission' => '让折叠屏成为可靠的日常主力机',
                    'success_metric' => '折痕可见度 <0.2，首年返修率 <2%',
                    'dri' => '李工',
                ],
                'team' => ['size' => 32, 'a_players' => 20, 'key_roles' => ['PM', 'EE', 'ME', 'QA', 'CA'], 'committee_risk' => false],
                'dri_scopes' => ['stage' => '李工', 'checks' => '李工', 'tasks' => '李工', 'risks' => '李工', 'decisions' => '李工'],
                'craft' => ['simplicity' => 4, 'design' => 4, 'integration' => 3, 'quality' => 4, 'experience' => 4],
                'demo' => ['evidence_type' => 'sample', 'evidence_ref' => 'EVT-Build-07', 'reviewed_at' => '2026-11-28', 'executives' => ['CTO']],
                'ship' => ['milestone_committed' => '2027-03-15', 'milestone_actual' => '', 'delay_reason' => '', 'tradeoffs' => ['影像模组先沿用上一代']],
                'review' => ['cadence' => 'weekly', 'last_review' => '2026-11-28', 'next_review' => '2026-12-05', 'attendees' => ['PM', 'EE', 'QA']],
                'secrecy' => 'secret',
                'redlines' => ['包装缝隙公差超标'],
                'claims' => [
                    ['claim' => '首年返修率 <2%', 'evidence' => '', 'verified' => false],
                ],
            ],
            // P4：Vision 缺失 / 无 demo 证据 / DRI 缺失 / 未验证 claim（risk/多阻断场景）。
            [
                'id' => 4,
                'program_id' => '4',
                'vision' => [
                    'user' => '',
                    'pain' => '空气净化效率与噪音难以平衡',
                    'north_star' => '',
                    'not_doing' => '',
                    'mission' => '',
                    'success_metric' => '',
                    'dri' => '',
                ],
                'team' => ['size' => 9, 'a_players' => 3, 'key_roles' => ['PM', 'QA'], 'committee_risk' => false],
                'dri_scopes' => ['stage' => '王工', 'checks' => '王工', 'tasks' => '王工', 'risks' => '王工', 'decisions' => '王工'],
                'craft' => ['simplicity' => 3, 'design' => 2, 'integration' => 2, 'quality' => 3, 'experience' => 2],
                'demo' => ['evidence_type' => '', 'evidence_ref' => '', 'reviewed_at' => '', 'executives' => []],
                'ship' => ['milestone_committed' => '2027-02-15', 'milestone_actual' => '', 'delay_reason' => '供应链认证延期', 'tradeoffs' => []],
                'review' => ['cadence' => 'monthly', 'last_review' => '', 'next_review' => '2026-12-20', 'attendees' => []],
                'secrecy' => 'internal',
                'redlines' => ['能效标识缺失'],
                'claims' => [
                    ['claim' => '能效一级', 'evidence' => '', 'verified' => false],
                    ['claim' => '静音 20dB', 'evidence' => '噪音测试 NOISE-20', 'verified' => true],
                ],
            ],
        ];
        $focusItems = [
            ['id' => 1, 'program_id' => '2', 'name' => '', 'action' => 'defer', 'reason' => '等待平台认证窗口与客户项目节奏', 'recommit_condition' => '2027-Q1 认证窗口确认后重提', 'decided_at' => '2026-12-01', 'decided_by' => '周工'],
            ['id' => 2, 'program_id' => '4', 'name' => '', 'action' => 'kill', 'reason' => '', 'recommit_condition' => '若供应链与认证可在 2027-Q2 前闭环可重提', 'decided_at' => '2026-12-02', 'decided_by' => '王工'],
            ['id' => 3, 'program_id' => '1', 'name' => '战略下注：隐私体验差异化', 'action' => 'defer', 'reason' => '战略下注暂缓：DVT 结束后评估投入产出', 'recommit_condition' => 'DVT 门禁通过后重提', 'decided_at' => '2026-11-20', 'decided_by' => '陈工'],
        ];
        $reviews = [
            ['id' => 1, 'program_id' => '1', 'review_type' => 'deep_dive', 'review_date' => '2026-12-04', 'attendees' => ['CTO', 'PM', 'EE', 'QA'], 'executives' => ['CTO'], 'notes' => '深潜：续航实测与拆机'],
            ['id' => 2, 'program_id' => '2', 'review_type' => 'product_review', 'review_date' => '2026-12-02', 'attendees' => ['CTO', 'PM', 'QA'], 'executives' => ['CTO'], 'notes' => 'PPAP 预审与热管理'],
            ['id' => 3, 'program_id' => '3', 'review_type' => 'product_review', 'review_date' => '2026-11-28', 'attendees' => ['PM', 'EE', 'QA'], 'executives' => [], 'notes' => '折痕与包装红线整改'],
            ['id' => 4, 'program_id' => '4', 'review_type' => 'gate_review', 'review_date' => '2026-11-30', 'attendees' => ['PM', 'QA'], 'executives' => [], 'notes' => '能效认证与 demo 补齐'],
        ];
        return [
            'programs' => $programs,
            'assessments' => $assessments,
            'focus_items' => $focusItems,
            'reviews' => $reviews,
            'claims' => [],
            'wip_limit' => 3,
            'events' => [],
        ];
    }

    /**
     * DB 模式：R&D 程序快照 + 持久化评估/focus/review 合并；缺失评估回填默认“待完善”，不失败。
     *
     * @param list<array<string,mixed>> $programs
     * @param list<array<string,mixed>> $persistedAssessments
     * @param list<array<string,mixed>> $persistedFocusItems
     * @param list<array<string,mixed>> $persistedReviews
     * @return array<string, mixed>
     */
    private static function fromRndPrograms(
        array $programs,
        array $persistedAssessments = [],
        array $persistedFocusItems = [],
        array $persistedReviews = []
    ): array {
        $excellencePrograms = [];
        $assessments = [];
        $programIds = [];
        $persistedAssessmentMap = [];
        foreach ($persistedAssessments as $persistedAssessment) {
            if (!is_array($persistedAssessment)) {
                continue;
            }
            $persistedProgramId = (string) ($persistedAssessment['program_id'] ?? '');
            if ($persistedProgramId !== '') {
                $persistedAssessmentMap[$persistedProgramId] = $persistedAssessment;
            }
        }
        foreach ($programs as $program) {
            $programId = (string) ($program['id'] ?? '');
            if ($programId === '') {
                continue;
            }
            $programIds[$programId] = true;
            $excellencePrograms[] = [
                'id' => $programId,
                'program_no' => (string) ($program['program_no'] ?? $programId),
                'name' => (string) ($program['name'] ?? ''),
                'industry' => (string) ($program['industry'] ?? ''),
                'status' => (string) ($program['status'] ?? 'active'),
                'current_phase' => (string) ($program['current_phase'] ?? ''),
            ];
            // 迭代 4：DB 模式只合并持久化评估；未评估程序不生成默认评估，保证引擎 unassessed 口径正确。
            if (isset($persistedAssessmentMap[$programId])) {
                $assessments[] = self::mergePersistedAssessment(self::emptyAssessment(), $persistedAssessmentMap[$programId]);
            }
        }

        // 组合专注：仅接受合法 kill/defer 且程序引用存在，避免仓储脏数据导致引擎构造失败。
        $focusItems = [];
        $focusIndex = 0;
        foreach ($persistedFocusItems as $focusItem) {
            if (!is_array($focusItem)) {
                continue;
            }
            $action = strtolower((string) ($focusItem['action'] ?? ''));
            if (!in_array($action, ['kill', 'defer'], true)) {
                continue;
            }
            $status = (string) ($focusItem['status'] ?? 'active');
            if ($status !== '' && $status !== 'active') {
                continue;
            }
            $focusProgramId = $focusItem['program_id'] ?? null;
            $focusProgramId = $focusProgramId !== null && $focusProgramId !== '' ? (string) $focusProgramId : null;
            if ($focusProgramId !== null && !isset($programIds[$focusProgramId])) {
                continue;
            }
            $focusIndex++;
            $focusItems[] = [
                'id' => (string) ($focusItem['id'] ?? ('FOCUS-' . $focusIndex)),
                'program_id' => $focusProgramId,
                'name' => (string) ($focusItem['title'] ?? $focusItem['name'] ?? ''),
                'action' => $action,
                'reason' => (string) ($focusItem['reason'] ?? ''),
                'recommit_condition' => (string) ($focusItem['revisit_condition'] ?? $focusItem['recommit_condition'] ?? ''),
                'decided_at' => substr((string) ($focusItem['created_at'] ?? ''), 0, 10),
                'decided_by' => (string) ($focusItem['created_by'] ?? ''),
            ];
        }

        // 评审：映射仓储记录为引擎 review 输入（program/类型/日期非法则跳过）。
        $reviews = [];
        $reviewIndex = 0;
        foreach ($persistedReviews as $reviewRow) {
            if (!is_array($reviewRow)) {
                continue;
            }
            $reviewProgramId = (string) ($reviewRow['program_id'] ?? '');
            if (!isset($programIds[$reviewProgramId])) {
                continue;
            }
            $reviewType = strtolower((string) ($reviewRow['review_type'] ?? 'product_review'));
            if (!in_array($reviewType, ['product_review', 'gate_review', 'deep_dive'], true)) {
                $reviewType = 'product_review';
            }
            $reviewDate = substr((string) ($reviewRow['scheduled_at'] ?? ''), 0, 10);
            if ($reviewDate === '') {
                continue;
            }
            $reviewIndex++;
            $reviewStatus = strtolower((string) ($reviewRow['status'] ?? 'planned'));
            if (!in_array($reviewStatus, ['planned', 'done', 'late'], true)) {
                $reviewStatus = 'planned';
            }
            $reviewAttendees = $reviewRow['attendees'] ?? [];
            if (is_string($reviewAttendees)) {
                $decodedAttendees = json_decode($reviewAttendees, true);
                $reviewAttendees = is_array($decodedAttendees) ? $decodedAttendees : [];
            }
            $reviews[] = [
                'id' => (string) ($reviewRow['id'] ?? ('REV-' . $reviewIndex)),
                'program_id' => $reviewProgramId,
                'review_type' => $reviewType,
                'review_date' => $reviewDate,
                // 迭代 4：评审状态（planned/done/late）映射进引擎，reviewCalendar 据此区分状态。
                'status' => $reviewStatus,
                'attendees' => is_array($reviewAttendees) ? array_values($reviewAttendees) : [],
                'executives' => [],
                'notes' => (string) ($reviewRow['note'] ?? ''),
            ];
        }

        return [
            'programs' => $excellencePrograms,
            'assessments' => $assessments,
            'focus_items' => $focusItems,
            'reviews' => $reviews,
            'claims' => [],
            'wip_limit' => 3,
            'events' => [],
        ];
    }

    /**
     * DRI 深度五维定义（迭代 5：阶段门/检查项/任务/风险/决策），页面表单与覆盖提示复用。
     *
     * @return array<string, string>
     */
    public static function driScopeDefinitions(): array
    {
        return self::DRI_SCOPES;
    }

    /**
     * 评估的 DRI 深度覆盖（5/5 或缺失维度），页面 DRI 矩阵/评分卡/详情门禁复用。
     *
     * @param array<string, mixed> $assessment
     * @return array{covered: int, total: int, missing: list<string>, percent: int}
     */
    public static function driCoverage(array $assessment): array
    {
        $scopes = is_array($assessment['dri_scopes'] ?? null) ? $assessment['dri_scopes'] : [];
        $covered = 0;
        $missing = [];
        foreach (self::DRI_SCOPES as $scopeKey => $scopeLabel) {
            if (trim((string) ($scopes[$scopeKey] ?? '')) !== '') {
                $covered++;
            } else {
                $missing[] = $scopeLabel;
            }
        }
        $total = count(self::DRI_SCOPES);
        return [
            'covered' => $covered,
            'total' => $total,
            'missing' => $missing,
            'percent' => $total > 0 ? (int) round($covered / $total * 100) : 0,
        ];
    }

    /**
     * 指定程序的 24 PI 覆盖（迭代 6 代理；引擎方法未落盘/异常时返回空，页面降级）。
     *
     * @return array<string, mixed>
     */
    public static function principleCoverage(string $programId): array
    {
        $programId = trim($programId);
        if ($programId === '') {
            return [];
        }
        try {
            $loaded = self::engine();
            $engineObject = $loaded['engine'];
            if (!is_object($engineObject) || !method_exists($engineObject, 'principleCoverage')) {
                return [];
            }
            $coverage = $engineObject->principleCoverage($programId);
            return is_array($coverage) ? $coverage : [];
        } catch (Throwable $e) {
            AppLog::warning(__FILE__, $e);
            return [];
        }
    }

    /**
     * 密级 → 所需权限（迭代 9：页面级密级访问控制）。
     * public/internal → rnd.view；confidential → rnd.manage；secret → rnd.excellence.secret（当前仅 admin 通配符具备）。
     *
     * @return array<string, string>
     */
    public static function secrecyClearance(): array
    {
        return [
            'public' => 'rnd.view',
            'internal' => 'rnd.view',
            'confidential' => 'rnd.manage',
            'secret' => 'rnd.excellence.secret',
        ];
    }

    /**
     * 当前登录用户是否能查看指定密级评估（未知密级默认不可见）。
     */
    public static function canViewSecrecy(string $level): bool
    {
        $level = strtolower(trim($level));
        $clearance = self::secrecyClearance();
        if (!isset($clearance[$level]) || !Auth::check()) {
            return false;
        }
        return Auth::can($clearance[$level]);
    }

    /**
     * 密级中文标签。
     */
    public static function secrecyLabel(string $level): string
    {
        $labels = ['public' => '公开', 'internal' => '内部', 'confidential' => '机密', 'secret' => '绝密'];
        $level = strtolower(trim($level));
        return $labels[$level] ?? ($level !== '' ? $level : '未知');
    }

    /**
     * 按密级脱敏评估：不可见时只保留 secrecy/级别与 restricted=true，清空详情结构。
     *
     * @param array<string, mixed> $assessment
     * @return array<string, mixed>
     */
    public static function redactAssessment(array $assessment, string $level): array
    {
        $level = strtolower(trim($level));
        if (self::canViewSecrecy($level)) {
            return $assessment;
        }
        return [
            'program_id' => (string) ($assessment['program_id'] ?? ''),
            'secrecy' => $level,
            'secrecy_label' => self::secrecyLabel($level),
            'restricted' => true,
            'vision' => [],
            'team' => [],
            'craft' => [],
            'demo' => [],
            'ship' => [],
            'review' => [],
            'dri_scopes' => [],
            'redlines' => [],
            'claims' => [],
        ];
    }

    /**
     * 指定程序评估的密级（迭代 9b：R&D 详情页等跨页密级判断）；无评估/未知/异常返回 null。
     */
    public static function assessmentSecrecy(string $programId): ?string
    {
        $programId = trim($programId);
        if ($programId === '') {
            return null;
        }
        try {
            $loaded = self::engine();
            $assessment = $loaded['engine']->assessment($programId);
            if (!is_array($assessment) || $assessment === []) {
                return null;
            }
            $level = strtolower(trim((string) ($assessment['secrecy'] ?? 'internal')));
            return $level !== '' ? $level : 'internal';
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * 评估内容版本：用于保存时检测并发覆盖（未持久化返回空串）。
     */
    public static function assessmentVersion(string $programId): string
    {
        if (!Database::configured()) {
            return '';
        }
        try {
            $row = (new PdoRndExcellenceRepository(Database::pdo()))->assessment((int) $programId);
            if (!is_array($row) || $row === []) {
                return '';
            }
            $core = [
                'secrecy' => (string) ($row['secrecy'] ?? ''),
                'vision' => $row['vision'] ?? [],
                'team' => $row['team'] ?? [],
                'craft' => $row['craft'] ?? [],
                'demo' => $row['demo'] ?? [],
                'ship' => $row['ship'] ?? [],
                'review' => $row['review'] ?? [],
                'redlines' => $row['redlines'] ?? [],
                'claims' => $row['claims'] ?? [],
                'dri_scopes' => $row['dri_scopes'] ?? [],
            ];
            return hash('sha256', (string) json_encode($core, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        } catch (Throwable $e) {
            return '';
        }
    }

    /**
     * 当前登录用户是否可查看指定程序的评估（无评估/未知/异常返回 false）。
     */
    public static function canViewProgramAssessment(string $programId): bool
    {
        $secrecy = self::assessmentSecrecy($programId);
        if ($secrecy === null) {
            return false;
        }
        return self::canViewSecrecy($secrecy);
    }

    /**
     * 评审状态选项（迭代 4：planned/done/late），页面状态更新表单与徽标使用。
     *
     * @return array<string, string>
     */
    public static function reviewStatusOptions(): array
    {
        return ['planned' => '已计划', 'done' => '已完成', 'late' => '已逾期'];
    }

    /**
     * 持久化评估与默认评估合并（JSON 字段兼容字符串/数组，缺失字段回填默认）。
     *
     * @param array<string, mixed> $default
     * @param array<string, mixed> $persisted
     * @return array<string, mixed>
     */
    private static function mergePersistedAssessment(array $default, array $persisted): array
    {
        foreach (['vision', 'team', 'craft', 'demo', 'ship', 'review'] as $section) {
            $persistedSection = $persisted[$section] ?? [];
            if (is_string($persistedSection)) {
                $decoded = json_decode($persistedSection, true);
                $persistedSection = is_array($decoded) ? $decoded : [];
            }
            if (is_array($persistedSection)) {
                $default[$section] = array_merge((array) $default[$section], $persistedSection);
            }
        }
        $driScopesRaw = $persisted['dri_scopes'] ?? $persisted['dri_scopes_json'] ?? [];
        if (is_string($driScopesRaw)) {
            $decodedDriScopes = json_decode($driScopesRaw, true);
            $driScopesRaw = is_array($decodedDriScopes) ? $decodedDriScopes : [];
        }
        $driScopes = (array) ($default['dri_scopes'] ?? []);
        foreach (self::DRI_SCOPES as $scopeKey => $scopeLabel) {
            $scopeValue = is_array($driScopesRaw) && array_key_exists($scopeKey, $driScopesRaw)
                ? $driScopesRaw[$scopeKey]
                : ($persisted['dri_' . $scopeKey] ?? null);
            if ($scopeValue !== null && is_scalar($scopeValue)) {
                $driScopes[$scopeKey] = mb_substr(trim((string) $scopeValue), 0, 80);
            }
        }
        $default['dri_scopes'] = $driScopes;
        $secrecy = strtolower(trim((string) ($persisted['secrecy'] ?? '')));
        if (in_array($secrecy, ['public', 'internal', 'confidential', 'secret'], true)) {
            $default['secrecy'] = $secrecy;
        }
        $redlines = $persisted['redlines'] ?? [];
        if (is_string($redlines)) {
            $decodedRedlines = json_decode($redlines, true);
            $redlines = is_array($decodedRedlines) ? $decodedRedlines : array_filter(array_map('trim', explode("\n", $redlines)));
        }
        if (is_array($redlines)) {
            $default['redlines'] = array_values(array_map('strval', $redlines));
        }
        $claims = $persisted['claims'] ?? [];
        if (is_string($claims)) {
            $decodedClaims = json_decode($claims, true);
            $claims = is_array($decodedClaims) ? $decodedClaims : [];
        }
        if (is_array($claims)) {
            $default['claims'] = array_values(array_filter(array_map(
                static fn ($claim): array => is_array($claim) ? $claim : [],
                $claims
            )));
        }
        if (isset($persisted['program_id'])) {
            $default['program_id'] = (string) $persisted['program_id'];
        }
        return $default;
    }

    /**
     * 24 条理念兜底（引擎 principles() 不可用时使用；只含页面展示所需的 code/title/lens）。
     *
     * @return list<array<string, mixed>>
     */
    private static function principleFallback(): array
    {
        $definitions = [
            'PI-01' => ['专注就是说不', 'focus'], 'PI-02' => ['端到端掌控', 'ownership'], 'PI-03' => ['科技与人文的交叉口', 'craft'],
            'PI-04' => ['设计是怎么运作', 'craft'], 'PI-05' => ['品味与质量门槛', 'craft'], 'PI-06' => ['产品愿景来自领导层', 'focus'],
            'PI-07' => ['小团队与 A 级选手', 'accountability'], 'PI-08' => ['DRI 直接负责人', 'accountability'], 'PI-09' => ['直接反馈与拍板', 'accountability'],
            'PI-10' => ['高管贴近产品与周评审', 'accountability'], 'PI-11' => ['保密与最小知悉', 'accountability'], 'PI-12' => ['原型驱动、展示而非描述', 'ship'],
            'PI-13' => ['Real Artists Ship', 'ship'], 'PI-14' => ['简洁', 'craft'], 'PI-15' => ['现实扭曲力场（健康版）', 'ship'],
            'PI-16' => ['端到端体验与生态', 'ownership'], 'PI-17' => ['产品真相与叙事一致', 'ownership'], 'PI-18' => ['招聘与团队文化', 'accountability'],
            'PI-19' => ['使命驱动', 'focus'], 'PI-20' => ['利润是结果', 'focus'], 'PI-21' => ['果断砍掉不行的项目', 'focus'],
            'PI-22' => ['细节偏执与工艺', 'craft'], 'PI-23' => ['连接点与跨域学习', 'ship'], 'PI-24' => ['生死视角与冒险', 'ship'],
        ];
        $rows = [];
        foreach ($definitions as $code => [$title, $lens]) {
            $rows[] = ['code' => $code, 'title' => $title, 'lens' => $lens];
        }
        return $rows;
    }
}
