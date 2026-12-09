<?php
declare(strict_types=1);

/**
 * 研发卓越 · 产品卓越五透镜领域引擎（纯数组，无 IO、不可变）。
 *
 * 把 docs/JOBS-PRINCIPLES-RND.md 的 PI-01~PI-24 收敛为五个可计算能力透镜：
 *   Focus 专注 / Craft 匠心 / Ownership 端到端 / Accountability 责任 / Ship 交付。
 * 引擎只读：所有方法返回数组，不修改输入；不写入任何外部状态。
 *
 * 用法：
 *   $engine = new RndExcellenceEngine([
 *       'programs'    => [...],   // R&D 程序：id/program_no/name/industry/status/current_phase
 *       'assessments' => [...],   // 按 program_id 的卓越评估
 *       'focus_items' => [...],   // kill/defer 组合清单
 *       'reviews'     => [...],   // 产品评审记录
 *       'claims'      => [...],   // 上市 claim（也可内嵌在 assessment.claims）
 *       'events'      => [...],   // 可选事件留痕
 *       'wip_limit'   => 3,       // 在研项目上限（缺省 3）
 *   ], '2026-12-07 10:00:00');
 *   $score = $engine->score('1');
 */
final class RndExcellenceEngine
{
    /** @var list<string> 五透镜（顺序固定） */
    public const LENSES = ['focus', 'craft', 'ownership', 'accountability', 'ship'];

    /** @var array<string, string> 透镜中文标签 */
    public const LENS_LABELS = [
        'focus' => '专注 Focus',
        'craft' => '匠心 Craft',
        'ownership' => '端到端 Ownership',
        'accountability' => '责任 Accountability',
        'ship' => '交付 Ship',
    ];

    /** @var array<string, string> 透镜核心问题 */
    public const LENS_QUESTIONS = [
        'focus' => '我们是否只做最重要的事？敢不敢说不/止损？',
        'craft' => '产品是否简洁、好用、经得起细节审视？',
        'ownership' => '是否有人对完整体验负责？生态是否闭环？',
        'accountability' => '每个决定/行动是否有唯一责任人？是否直接反馈？',
        'ship' => '是否用可运行证据说话？能否按时交付且不妥协？',
    ];

    /**
     * 24 条研发理念（PI-01~PI-24）及五透镜映射。
     *
     * @var list<array{code: string, title: string, lens: string}>
     */
    public const PRINCIPLES = [
        ['code' => 'PI-01', 'title' => '专注就是说不', 'lens' => 'focus'],
        ['code' => 'PI-02', 'title' => '端到端掌控（own the whole widget）', 'lens' => 'ownership'],
        ['code' => 'PI-03', 'title' => '科技与人文的交叉口', 'lens' => 'craft'],
        ['code' => 'PI-04', 'title' => '设计是「怎么运作」而非外观', 'lens' => 'craft'],
        ['code' => 'PI-05', 'title' => '品味与质量门槛', 'lens' => 'craft'],
        ['code' => 'PI-06', 'title' => '产品愿景来自领导层而非焦点小组', 'lens' => 'focus'],
        ['code' => 'PI-07', 'title' => '小团队、A 级选手、拒绝委员会', 'lens' => 'accountability'],
        ['code' => 'PI-08', 'title' => 'DRI 直接负责人', 'lens' => 'accountability'],
        ['code' => 'PI-09', 'title' => '直接反馈、争论后拍板', 'lens' => 'accountability'],
        ['code' => 'PI-10', 'title' => '高管贴近产品、每周产品评审', 'lens' => 'accountability'],
        ['code' => 'PI-11', 'title' => '保密与最小知悉', 'lens' => 'accountability'],
        ['code' => 'PI-12', 'title' => '原型驱动、展示而非描述', 'lens' => 'ship'],
        ['code' => 'PI-13', 'title' => 'Real Artists Ship（交付纪律）', 'lens' => 'ship'],
        ['code' => 'PI-14', 'title' => '简洁（Simplicity）', 'lens' => 'craft'],
        ['code' => 'PI-15', 'title' => '现实扭曲力场（愿景与挑战，不用于欺骗）', 'lens' => 'ship'],
        ['code' => 'PI-16', 'title' => '端到端体验与生态系统', 'lens' => 'ownership'],
        ['code' => 'PI-17', 'title' => '产品真相与叙事一致', 'lens' => 'ownership'],
        ['code' => 'PI-18', 'title' => 'A 玩家、好奇心与使命感', 'lens' => 'accountability'],
        ['code' => 'PI-19', 'title' => '使命驱动：make a dent in the universe', 'lens' => 'focus'],
        ['code' => 'PI-20', 'title' => '利润是结果，不是目标', 'lens' => 'focus'],
        ['code' => 'PI-21', 'title' => '砍掉不行的产品/项目要果断', 'lens' => 'focus'],
        ['code' => 'PI-22', 'title' => '细节偏执与工艺（craft）', 'lens' => 'craft'],
        ['code' => 'PI-23', 'title' => '连接点与跨域学习', 'lens' => 'ship'],
        ['code' => 'PI-24', 'title' => '生死视角与冒险（Stay hungry, stay foolish）', 'lens' => 'ship'],
    ];

    /** @var list<string> 程序状态 */
    public const PROGRAM_STATUSES = ['active', 'paused', 'closed', 'cancelled'];

    /** @var list<string> 保密等级 */
    public const SECRECY_LEVELS = ['public', 'internal', 'confidential', 'secret'];

    /** @var list<string> Demo 可体验证据类型 */
    public const DEMO_EVIDENCE_TYPES = ['prototype', 'sample', 'video', 'data', 'live_demo', 'pilot'];

    /** @var list<string> 评审节奏 */
    public const REVIEW_CADENCES = ['weekly', 'biweekly', 'monthly', 'quarterly', 'ad_hoc'];

    /** @var list<string> 组合动作 */
    public const FOCUS_ACTIONS = ['kill', 'defer'];

    /** @var list<string> 评审状态（planned 计划中 / done 已完成 / late 逾期） */
    public const REVIEW_STATUSES = ['planned', 'done', 'late'];

    /** @var list<string> 评审类型 */
    public const REVIEW_TYPES = ['product_review', 'gate_review', 'deep_dive'];

    /** @var list<string> 事件实体类型 */
    public const ENTITY_TYPES = ['program', 'assessment', 'focus', 'review', 'claim', 'function_item', 'concept_feature', 'finance_snapshot'];

    /** @var list<string> Craft 五维 */
    public const CRAFT_DIMENSIONS = ['simplicity', 'design', 'integration', 'quality', 'experience'];

    /** @var array<string, string> Craft 维度中文标签 */
    public const CRAFT_DIMENSION_LABELS = [
        'simplicity' => '简洁性',
        'design' => '设计',
        'integration' => '集成',
        'quality' => '质量',
        'experience' => '体验',
    ];

    /** Vision Brief 必填字段 */
    public const VISION_REQUIRED = ['user', 'pain', 'north_star', 'not_doing', 'mission', 'success_metric'];

    /** @var list<string> DRI 深度覆盖范围（stage/checks/tasks/risks/decisions） */
    public const DRI_SCOPES = ['stage', 'checks', 'tasks', 'risks', 'decisions'];

    /** @var array<string, string> DRI 深度范围中文标签 */
    public const DRI_SCOPE_LABELS = [
        'stage' => '阶段',
        'checks' => '检查项',
        'tasks' => '任务',
        'risks' => '风险',
        'decisions' => '决策',
    ];

    /** DRI 深度字段最大长度（字符） */
    public const DRI_SCOPE_MAX_LENGTH = 120;

    /** @var array<string, string> Vision 必填字段中文标签 */
    public const VISION_FIELD_LABELS = [
        'user' => '目标用户',
        'pain' => '核心痛点',
        'north_star' => '北极星体验',
        'not_doing' => '明确不做',
        'mission' => '使命陈述',
        'success_metric' => '成功度量',
    ];

    /** Craft 总分阻断阈值（5 维 0-5 → ×4 = 0-100） */
    public const CRAFT_THRESHOLD = 80;

    /** 单个 Craft 维度最低分 */
    public const CRAFT_DIMENSION_MIN = 3;

    /** 优秀/强/关注/风险阈值 */
    public const EXCELLENT_MIN = 90;

    public const STRONG_MIN = 75;

    public const WATCH_MIN = 60;

    /**
     * 24 条理念的机制化度量（迭代6）：question 判定问题 / measure 度量口径 / auto 是否可自动判定 / rule 规则摘要。
     * manual=true 的理念明确标注“需人工评审”，不伪造覆盖。
     *
     * @var array<string, array{question: string, measure: string, auto: bool, rule: string}>
     */
    public const PRINCIPLE_MEASURES = [
        'PI-01' => ['question' => '我们是否只做最重要的事，敢不敢对另外 100 个好主意说不？', 'measure' => '在研项目 WIP 是否在上限内 + 显式 kill/defer 记录', 'auto' => true, 'rule' => 'WIP ≤ 上限；组合存在 kill/defer 记录'],
        'PI-02' => ['question' => '是否有人对完整体验负责，硬件/软件/服务是否闭环？', 'measure' => 'Craft.integration 集成/生态闭环分', 'auto' => true, 'rule' => 'craft.integration ≥ 3'],
        'PI-03' => ['question' => '技术是否与人文/体验结合？', 'measure' => 'Craft.experience 体验分', 'auto' => true, 'rule' => 'craft.experience ≥ 3'],
        'PI-04' => ['question' => '设计是否解决“怎么运作”，而非只做外观？', 'measure' => 'Craft.design 设计分', 'auto' => true, 'rule' => 'craft.design ≥ 3'],
        'PI-05' => ['question' => '质量红线是否零妥协？', 'measure' => 'redlines 红线清单', 'auto' => true, 'rule' => 'redlines 为空'],
        'PI-06' => ['question' => '是否有领导层级产品愿景而非焦点小组驱动？', 'measure' => 'Vision Brief 六必填字段完整度', 'auto' => true, 'rule' => 'Vision 六字段全部非空'],
        'PI-07' => ['question' => '是否小团队 A 级选手、拒绝匿名委员会？', 'measure' => '团队规模/A 玩家/委员会风险', 'auto' => true, 'rule' => 'team.size>0 且 committee_risk=false'],
        'PI-08' => ['question' => '每个关键行动是否有唯一 DRI？', 'measure' => '程序级 DRI + DRI 深度五范围覆盖', 'auto' => true, 'rule' => 'vision.dri 非空（深度覆盖见 dri_scopes）'],
        'PI-09' => ['question' => '是否直接反馈、记录异议与未采纳理由？', 'measure' => '评审异议/未采纳理由记录（人工）', 'auto' => false, 'rule' => '人工评审：决策日志/异议记录'],
        'PI-10' => ['question' => '高管是否贴近产品、按节奏评审？', 'measure' => '评审节奏/最近评审/下次评审', 'auto' => true, 'rule' => 'review.cadence 非空、last_review 非空、next_review 未逾期'],
        'PI-11' => ['question' => '是否保密与最小知悉？', 'measure' => '项目密级 secrecy', 'auto' => true, 'rule' => 'secrecy ∈ public/internal/confidential/secret'],
        'PI-12' => ['question' => '是否用可运行 demo 说话而非只提交文档？', 'measure' => 'Demo 证据类型/引用', 'auto' => true, 'rule' => 'evidence_type 与 evidence_ref 均非空'],
        'PI-13' => ['question' => '是否按时交付且不妥协？', 'measure' => 'Ship 里程碑承诺/实际/延期理由', 'auto' => true, 'rule' => 'milestone_committed 非空，延期有理由'],
        'PI-14' => ['question' => '是否足够简洁（功能/配置/步骤）？', 'measure' => 'Craft.simplicity 简洁分', 'auto' => true, 'rule' => 'craft.simplicity ≥ 3'],
        'PI-15' => ['question' => '是否用挑战目标推动团队但保持风险透明？', 'measure' => '目标风险双栏/可持续节奏（人工）', 'auto' => false, 'rule' => '人工评审：目标-风险-资源匹配记录'],
        'PI-16' => ['question' => '单点优秀但生态断裂是否被拦截？', 'measure' => 'Craft.integration 生态闭环分', 'auto' => true, 'rule' => 'craft.integration ≥ 3'],
        'PI-17' => ['question' => '上市叙事是否与产品真实能力一致？', 'measure' => 'Claim-Evidence 一致性', 'auto' => true, 'rule' => '全部 claim 均有证据且已验证'],
        'PI-18' => ['question' => '核心团队是否 A 玩家、有使命感？', 'measure' => 'team.size/a_players/key_roles', 'auto' => true, 'rule' => 'team.size>0 且 a_players>0'],
        'PI-19' => ['question' => '项目是否有使命/用户价值陈述？', 'measure' => 'Vision.mission 使命陈述', 'auto' => true, 'rule' => 'vision.mission 非空'],
        'PI-20' => ['question' => '是否价值优先、利润作为结果？', 'measure' => '价值-财务双轨评估（人工）', 'auto' => false, 'rule' => '人工评审：用户价值/战略价值/财务回报三轨'],
        'PI-21' => ['question' => '是否果断砍掉/延后不行的项目？', 'measure' => 'kill/defer 组合动作记录', 'auto' => true, 'rule' => '存在 kill 或 defer 记录'],
        'PI-22' => ['question' => '是否对内部工艺/细节保持偏执？', 'measure' => 'Craft.quality 质量/工艺分', 'auto' => true, 'rule' => 'craft.quality ≥ 3'],
        'PI-23' => ['question' => '是否连接点、跨域学习并沉淀复盘？', 'measure' => '复盘库/知识复用记录（人工）', 'auto' => false, 'rule' => '人工评审：复盘与知识复用记录'],
        'PI-24' => ['question' => '是否敢于高风险高回报下注并设上限？', 'measure' => '战略下注与止损上限（人工）', 'auto' => false, 'rule' => '人工评审：下注金额/止损点/复盘'],
    ];

    /** @var array<string, list<string>> 透镜 → 理念代码 */
    public const LENS_PRINCIPLES = [
        'focus' => ['PI-01', 'PI-06', 'PI-19', 'PI-20', 'PI-21'],
        'craft' => ['PI-03', 'PI-04', 'PI-05', 'PI-14', 'PI-22'],
        'ownership' => ['PI-02', 'PI-16', 'PI-17'],
        'accountability' => ['PI-07', 'PI-08', 'PI-09', 'PI-10', 'PI-11', 'PI-18'],
        'ship' => ['PI-12', 'PI-13', 'PI-15', 'PI-23', 'PI-24'],
    ];

    private string $now;

    private int $nowTs;

    private string $nowDate;

    /** @var array<string, array<string, mixed>> */
    private array $programs = [];

    /** @var list<string> */
    private array $programOrder = [];

    /** @var array<string, array<string, mixed>> programId => assessment */
    private array $assessments = [];

    /** @var array<string, array<string, mixed>> focusId => item */
    private array $focusItems = [];

    /** @var list<string> */
    private array $focusOrder = [];

    /** @var array<string, array<string, mixed>> reviewId => review */
    private array $reviews = [];

    /** @var list<string> */
    private array $reviewOrder = [];

    /** @var array<string, array<string, mixed>> claimId => claim（含评估内嵌 claim） */
    private array $claims = [];

    /** @var list<string> */
    private array $claimOrder = [];

    /** @var list<array<string, mixed>> */
    private array $events = [];

    /** @var array<string, array<string, mixed>> programId => claim 列表（评估 + 独立输入） */
    private array $programClaims = [];

    private int $wipLimit;

    /**
     * @param array{
     *   programs?: list<array<string, mixed>>,
     *   assessments?: list<array<string, mixed>>,
     *   focus_items?: list<array<string, mixed>>,
     *   reviews?: list<array<string, mixed>>,
     *   claims?: list<array<string, mixed>>,
     *   events?: list<array<string, mixed>>,
     *   wip_limit?: int|string
     * } $input
     * @param string|null $now 固定“当前时间”（缺省取系统时间；测试建议注入固定值）
     */
    public function __construct(array $input, ?string $now = null)
    {
        $this->now = self::normalizeNow($now);
        $this->nowTs = (int) strtotime($this->now);
        $this->nowDate = date('Y-m-d', $this->nowTs);
        $wipLimit = self::normalizeInt($input['wip_limit'] ?? 3, 'WIP 上限');
        if ($wipLimit < 1) {
            throw new InvalidArgumentException("WIP 上限非法: {$wipLimit}");
        }
        $this->wipLimit = $wipLimit;

        $this->loadPrograms(self::listInput($input, 'programs', '程序'));
        $this->loadAssessments(self::listInput($input, 'assessments', '评估'));
        $this->loadFocusItems(self::listInput($input, 'focus_items', '组合动作'));
        $this->loadReviews(self::listInput($input, 'reviews', '评审'));
        $this->loadClaims(self::listInput($input, 'claims', 'Claim'));
        $this->loadEvents(self::listInput($input, 'events', '事件'));
    }

    // ------------------------------------------------------------------ 读取

    /**
     * 24 条研发理念、五透镜映射与机制化度量。
     *
     * @return list<array<string, mixed>>
     */
    public function principles(): array
    {
        $out = [];
        foreach (self::PRINCIPLES as $principle) {
            $lens = $principle['lens'];
            $measure = self::PRINCIPLE_MEASURES[$principle['code']];
            $out[] = [
                'code' => $principle['code'],
                'title' => $principle['title'],
                'lens' => $lens,
                'lens_label' => self::LENS_LABELS[$lens],
                'question' => $measure['question'],
                'measure' => $measure['measure'],
                'auto' => $measure['auto'],
                'rule' => $measure['rule'],
            ];
        }
        return $out;
    }

    /**
     * 单程序 24 PI 机制覆盖（covered / gap / manual，manual 不伪造覆盖）。
     *
     * @return list<array{code: string, title: string, lens: string, question: string, measure: string, status: string, evidence: string}>
     */
    public function principleCoverage(string $programId): array
    {
        $this->fetchProgram($programId);
        $assessment = $this->assessments[$programId] ?? null;
        $portfolio = $this->focusPortfolio();
        $claims = $this->claimsByProgram($programId);
        $out = [];
        foreach (self::PRINCIPLES as $principle) {
            $code = $principle['code'];
            $measure = self::PRINCIPLE_MEASURES[$code];
            [$status, $evidence] = $this->principleStatus($code, $assessment, $portfolio, $claims);
            $out[] = [
                'code' => $code,
                'title' => $principle['title'],
                'lens' => $principle['lens'],
                'question' => $measure['question'],
                'measure' => $measure['measure'],
                'status' => $status,
                'evidence' => $evidence,
            ];
        }
        return $out;
    }

    /**
     * 单 PI 覆盖判定。
     *
     * @param array<string, mixed>|null $assessment
     * @param array<string, mixed> $portfolio
     * @param list<array<string, mixed>> $claims
     * @return array{0: string, 1: string} [status, evidence]
     */
    private function principleStatus(string $code, ?array $assessment, array $portfolio, array $claims): array
    {
        $measure = self::PRINCIPLE_MEASURES[$code];
        if (($measure['auto'] ?? false) !== true) {
            return ['manual', '需人工评审记录（不伪造覆盖）'];
        }
        if ($assessment === null) {
            return ['gap', '未提交卓越评估'];
        }
        $vision = $assessment['vision'];
        $team = $assessment['team'];
        $craft = $assessment['craft'];
        $demo = $assessment['demo'];
        $ship = $assessment['ship'];
        $review = $assessment['review'];
        $driScopes = $assessment['dri_scopes'];
        $scopeCoverage = 0;
        foreach (self::DRI_SCOPES as $scope) {
            if (trim((string) ($driScopes[$scope] ?? '')) !== '') {
                $scopeCoverage++;
            }
        }
        $craftSatisfied = static fn (string $dimension): bool => (float) ($craft[$dimension] ?? 0) >= self::CRAFT_DIMENSION_MIN;
        $delayed = false;
        if ($ship['milestone_committed'] !== null) {
            $committedTs = self::endOfDayTs((string) $ship['milestone_committed']);
            $actualTs = $ship['milestone_actual'] !== null ? (int) strtotime((string) $ship['milestone_actual']) : null;
            $delayed = $actualTs !== null ? $actualTs > $committedTs : $committedTs < $this->nowTs;
        }
        switch ($code) {
            case 'PI-01':
                if ($portfolio['over_limit']) {
                    return ['gap', 'WIP ' . $portfolio['wip'] . '/上限 ' . $portfolio['wip_limit'] . '，超出专注上限'];
                }
                return ['covered', 'WIP ' . $portfolio['wip'] . '/上限 ' . $portfolio['wip_limit']];
            case 'PI-02':
            case 'PI-16':
                return $craftSatisfied('integration')
                    ? ['covered', 'craft.integration=' . $craft['integration']]
                    : ['gap', 'craft.integration=' . $craft['integration'] . ' < ' . self::CRAFT_DIMENSION_MIN];
            case 'PI-03':
                return $craftSatisfied('experience')
                    ? ['covered', 'craft.experience=' . $craft['experience']]
                    : ['gap', 'craft.experience=' . $craft['experience'] . ' < ' . self::CRAFT_DIMENSION_MIN];
            case 'PI-04':
                return $craftSatisfied('design')
                    ? ['covered', 'craft.design=' . $craft['design']]
                    : ['gap', 'craft.design=' . $craft['design'] . ' < ' . self::CRAFT_DIMENSION_MIN];
            case 'PI-05':
                return $assessment['redlines'] === []
                    ? ['covered', '质量红线 0 项']
                    : ['gap', '质量红线未关闭：' . implode('、', $assessment['redlines'])];
            case 'PI-06':
                $missing = $this->visionMissing($vision);
                return $missing === []
                    ? ['covered', 'Vision Brief 六字段完整']
                    : ['gap', 'Vision 缺少：' . implode('、', array_map(
                        static fn (string $field): string => self::VISION_FIELD_LABELS[$field] ?? $field,
                        $missing
                    ))];
            case 'PI-07':
                $committee = (bool) $team['committee_risk'];
                if ((int) $team['size'] <= 0 || $committee) {
                    return ['gap', '团队 ' . $team['size'] . ' 人' . ($committee ? '，存在委员会风险' : '')];
                }
                return ['covered', '团队 ' . $team['size'] . ' 人，无委员会风险'];
            case 'PI-08':
                return $vision['dri'] !== ''
                    ? ['covered', 'DRI ' . $vision['dri'] . '，深度覆盖 ' . $scopeCoverage . '/5']
                    : ['gap', '缺少程序级 DRI'];
            case 'PI-10':
                $overdue = $review['next_review'] !== null
                    && self::endOfDayTs((string) $review['next_review']) < $this->nowTs;
                if ($review['cadence'] === '' || $review['last_review'] === null || $overdue) {
                    return ['gap', 'cadence=' . ($review['cadence'] !== '' ? $review['cadence'] : '空')
                        . '，last_review=' . ($review['last_review'] ?? '空')
                        . ($overdue ? '，next_review 已逾期' : '')];
                }
                return ['covered', 'cadence=' . $review['cadence'] . '，last=' . $review['last_review']];
            case 'PI-11':
                return ['covered', '密级 ' . $assessment['secrecy']];
            case 'PI-12':
                return ($demo['evidence_type'] !== '' && $demo['evidence_ref'] !== '')
                    ? ['covered', $demo['evidence_type'] . '：' . $demo['evidence_ref']]
                    : ['gap', '缺少可体验 Demo 证据'];
            case 'PI-13':
                if ($ship['milestone_committed'] === null) {
                    return ['gap', '未承诺 Ship 里程碑'];
                }
                if ($delayed && $ship['delay_reason'] === '') {
                    return ['gap', '里程碑延期且无理由'];
                }
                return ['covered', 'committed=' . $ship['milestone_committed'] . '，actual=' . ($ship['milestone_actual'] ?? '未交付')];
            case 'PI-14':
                return $craftSatisfied('simplicity')
                    ? ['covered', 'craft.simplicity=' . $craft['simplicity']]
                    : ['gap', 'craft.simplicity=' . $craft['simplicity'] . ' < ' . self::CRAFT_DIMENSION_MIN];
            case 'PI-17':
                if ($claims === []) {
                    return ['covered', '无对外 claim（无需一致性校验）'];
                }
                $consistent = true;
                foreach ($claims as $claim) {
                    if (!$claim['verified'] || $claim['evidence'] === '') {
                        $consistent = false;
                        break;
                    }
                }
                return $consistent
                    ? ['covered', 'Claim ' . count($claims) . ' 条均有证据且已验证']
                    : ['gap', '存在无证据或未验证的 Claim'];
            case 'PI-18':
                return ((int) $team['size'] > 0 && (int) $team['a_players'] > 0)
                    ? ['covered', 'A 玩家 ' . $team['a_players'] . '/' . $team['size']]
                    : ['gap', '团队 A 玩家信息缺失（' . $team['a_players'] . '/' . $team['size'] . '）'];
            case 'PI-19':
                return $vision['mission'] !== ''
                    ? ['covered', '使命：' . $vision['mission']]
                    : ['gap', '缺少 mission 使命陈述'];
            case 'PI-21':
                $actions = count($portfolio['kill']) + count($portfolio['defer']);
                return $actions > 0
                    ? ['covered', 'kill/defer 记录 ' . $actions . ' 条']
                    : ['gap', '无 kill/defer 组合动作记录'];
            case 'PI-22':
                return $craftSatisfied('quality')
                    ? ['covered', 'craft.quality=' . $craft['quality']]
                    : ['gap', 'craft.quality=' . $craft['quality'] . ' < ' . self::CRAFT_DIMENSION_MIN];
            default:
                return ['manual', '需人工评审记录（不伪造覆盖）'];
        }
    }

    /**
     * 五透镜元数据。
     *
     * @return list<array{code: string, label: string, question: string, principles: list<string>}>
     */
    public function lenses(): array
    {
        $out = [];
        foreach (self::LENSES as $lens) {
            $out[] = [
                'code' => $lens,
                'label' => self::LENS_LABELS[$lens],
                'question' => self::LENS_QUESTIONS[$lens],
                'principles' => self::LENS_PRINCIPLES[$lens],
            ];
        }
        return $out;
    }

    /** @return list<array<string, mixed>> */
    public function programs(): array
    {
        $out = [];
        foreach ($this->programOrder as $id) {
            $out[] = $this->programs[$id];
        }
        return $out;
    }

    /** @return array<string, mixed> */
    public function program(string $id): array
    {
        return $this->fetchProgram($id);
    }

    /** @return array<string, mixed> */
    public function assessment(string $id): array
    {
        $this->fetchProgram($id);
        if (!isset($this->assessments[$id])) {
            throw new InvalidArgumentException("卓越评估不存在: {$id}");
        }
        return $this->assessments[$id];
    }

    /**
     * 单程序卓越评分（0-100 + 五透镜分 + 等级 + 阻断/警告）。
     *
     * @return array<string, mixed>
     */
    public function score(string $id): array
    {
        $evaluation = $this->evaluate($id);
        $lensScores = [];
        foreach (self::LENSES as $lens) {
            $blockerCount = 0;
            $warningCount = 0;
            foreach ($evaluation['blockers'] as $entry) {
                if ($entry['lens'] === $lens) {
                    $blockerCount++;
                }
            }
            foreach ($evaluation['warnings'] as $entry) {
                if ($entry['lens'] === $lens) {
                    $warningCount++;
                }
            }
            $lensScores[$lens] = max(0, min(100, 100 - 10 * $blockerCount - 5 * $warningCount));
        }
        return [
            'program_id' => $evaluation['program_id'],
            'program_no' => $evaluation['program_no'],
            'name' => $evaluation['name'],
            'score' => $evaluation['score'],
            'level' => $evaluation['level'],
            'unassessed' => $evaluation['unassessed'],
            'lenses' => $lensScores,
            'blockers' => $evaluation['blocker_messages'],
            'warnings' => $evaluation['warning_messages'],
            'craft_total' => $evaluation['craft_total'],
            'craft_dims' => $evaluation['craft_dims'],
            'dri' => $evaluation['dri'],
            'dri_scopes' => $evaluation['dri_scopes'],
            'dri_scope_coverage' => $evaluation['dri_scope_coverage'],
        ];
    }

    /**
     * 组合专注组合：WIP、上限、kill/defer、Vision 完整率。
     *
     * @return array<string, mixed>
     */
    public function focusPortfolio(): array
    {
        $active = [];
        foreach ($this->programOrder as $id) {
            if ($this->programs[$id]['status'] === 'active') {
                $active[] = $this->programs[$id];
            }
        }
        $wip = count($active);
        $overLimit = $wip > $this->wipLimit;
        $blockers = [];
        $warnings = [];
        if ($overLimit) {
            $blockers[] = "在研项目 WIP {$wip} 超过上限 {$this->wipLimit}（Focus：对好主意说不）";
        }
        $kill = [];
        $defer = [];
        foreach ($this->focusOrder as $id) {
            $item = $this->focusItems[$id];
            $programName = '';
            if ($item['program_id'] !== null && isset($this->programs[$item['program_id']])) {
                $programName = (string) $this->programs[$item['program_id']]['name'];
            }
            $label = $item['name'] !== '' ? $item['name'] : ($programName !== '' ? $programName : $item['id']);
            $row = $item + ['display_name' => $label];
            if ($item['reason'] === '') {
                $warnings[] = "组合动作「{$label}」（{$item['action']}）未记录理由";
            }
            if ($item['action'] === 'kill') {
                $kill[] = $row;
            } else {
                $defer[] = $row;
            }
        }
        $completeVision = 0;
        foreach ($active as $program) {
            $id = $program['id'];
            if (!isset($this->assessments[$id])) {
                continue;
            }
            $missing = $this->visionMissing($this->assessments[$id]['vision']);
            if ($missing === []) {
                $completeVision++;
            }
        }
        return [
            'wip' => $wip,
            'active' => $wip,
            'wip_limit' => $this->wipLimit,
            'limit' => $this->wipLimit,
            'over_limit' => $overLimit,
            'active_programs' => array_map(static fn (array $p): string => $p['id'], $active),
            'kill' => $kill,
            'defer' => $defer,
            'vision_completeness' => $wip > 0 ? (int) round($completeVision / $wip * 100) : 0,
            'blockers' => $blockers,
            'warnings' => $warnings,
        ];
    }

    /**
     * DRI 矩阵：逐程序的唯一责任人与团队信息。
     *
     * @return list<array<string, mixed>>
     */
    public function driMatrix(): array
    {
        $out = [];
        foreach ($this->programOrder as $id) {
            $program = $this->programs[$id];
            $assessment = $this->assessments[$id] ?? null;
            $dri = $assessment !== null ? $assessment['vision']['dri'] : '';
            $team = $assessment['team'] ?? [
                'size' => 0, 'a_players' => 0, 'key_roles' => [], 'committee_risk' => false,
            ];
            $driScopes = $assessment['dri_scopes'] ?? array_fill_keys(self::DRI_SCOPES, '');
            $scopeCoverage = 0;
            foreach (self::DRI_SCOPES as $scope) {
                if (trim((string) ($driScopes[$scope] ?? '')) !== '') {
                    $scopeCoverage++;
                }
            }
            $out[] = [
                'program_id' => $id,
                'program_no' => $program['program_no'],
                'name' => $program['name'],
                'current_phase' => $program['current_phase'],
                'status' => $program['status'],
                'dri' => $dri,
                'dri_assigned' => $dri !== '',
                'dri_scopes' => $driScopes,
                'dri_scope_coverage' => $scopeCoverage,
                'committee_risk' => (bool) $team['committee_risk'],
                'team_size' => (int) $team['size'],
                'a_players' => (int) $team['a_players'],
                'key_roles' => $team['key_roles'],
                'unassessed' => $assessment === null,
            ];
        }
        return $out;
    }

    /**
     * 评审日历：历史评审 + 计划评审（按日期升序）。
     *
     * @return list<array<string, mixed>>
     */
    public function reviewCalendar(): array
    {
        $rows = [];
        foreach ($this->reviewOrder as $id) {
            $review = $this->reviews[$id];
            $program = $this->programs[$review['program_id']];
            $date = (string) $review['review_date'];
            $isPast = self::endOfDayTs($date) < $this->nowTs;
            $inputStatus = (string) $review['status'];
            $status = $inputStatus;
            if ($inputStatus === 'planned' && $isPast) {
                $status = 'late';
            }
            $late = $status === 'late';
            $done = $status === 'done';
            $rows[] = [
                'id' => $id,
                'program_id' => $review['program_id'],
                'program_no' => $program['program_no'],
                'program_name' => $program['name'],
                'type' => $review['review_type'],
                'date' => $date,
                'cadence' => '',
                'attendees' => $review['attendees'],
                'executives' => $review['executives'],
                'notes' => $review['notes'],
                'source' => 'review',
                'status' => $status,
                'done' => $done,
                'upcoming' => $status === 'planned' && !$isPast,
                'late' => $late,
            ];
        }
        foreach ($this->programOrder as $programId) {
            if (!isset($this->assessments[$programId])) {
                continue;
            }
            $program = $this->programs[$programId];
            $review = $this->assessments[$programId]['review'];
            if ($review['next_review'] !== null) {
                $date = (string) $review['next_review'];
                $isLate = self::endOfDayTs($date) < $this->nowTs;
                $rows[] = [
                    'id' => 'PLAN-' . $programId,
                    'program_id' => $programId,
                    'program_no' => $program['program_no'],
                    'program_name' => $program['name'],
                    'type' => 'planned_review',
                    'date' => $date,
                    'cadence' => $review['cadence'],
                    'attendees' => $review['attendees'],
                    'executives' => [],
                    'notes' => '',
                    'source' => 'assessment',
                    'status' => $isLate ? 'late' : 'planned',
                    'done' => false,
                    'upcoming' => !$isLate,
                    'late' => $isLate,
                ];
            }
        }
        usort($rows, static function (array $a, array $b): int {
            $cmp = strcmp((string) $a['date'], (string) $b['date']);
            if ($cmp !== 0) {
                return $cmp;
            }
            $cmp = strcmp((string) $a['program_id'], (string) $b['program_id']);
            return $cmp !== 0 ? $cmp : strcmp((string) $a['id'], (string) $b['id']);
        });
        return $rows;
    }

    /**
     * 卓越门禁阻断聚合（供 R&D/NPI 门禁守卫使用）：
     * unassessed + 评分 blockers + 组合 WIP 超限 + Ship 里程碑缺失/延期无理由 + 评审逾期。
     * 去重、顺序稳定；未知程序返回空数组，不抛异常。
     *
     * @return list<string>
     */
    public function gateBlockers(string $programId): array
    {
        $programId = trim($programId);
        if (!isset($this->programs[$programId])) {
            return [];
        }
        $evaluation = $this->evaluate($programId);
        $blockers = [];
        if ($evaluation['unassessed']) {
            $blockers[] = '产品卓越评估未提交（unassessed）';
        }
        foreach ($evaluation['blocker_messages'] as $message) {
            $blockers[] = $message;
        }
        $portfolio = $this->focusPortfolio();
        if ($portfolio['over_limit']) {
            $blockers[] = '在研项目 WIP 超限（' . $portfolio['wip'] . '/上限 ' . $portfolio['wip_limit'] . '）';
        }
        $assessment = $this->assessments[$programId] ?? null;
        $ship = $assessment['ship'] ?? null;
        if ($ship === null || $ship['milestone_committed'] === null) {
            $blockers[] = '未承诺 Ship 里程碑';
        } elseif ($ship['milestone_actual'] === null
            && $ship['delay_reason'] === ''
            && self::endOfDayTs((string) $ship['milestone_committed']) < $this->nowTs) {
            $blockers[] = 'Ship 里程碑延期且无理由';
        }
        foreach ($this->reviewCalendar() as $row) {
            if ($row['program_id'] === $programId && $row['late'] === true) {
                $blockers[] = '存在逾期评审';
                break;
            }
        }
        return array_values(array_unique($blockers));
    }

    /**
     * Ship 就绪度：里程碑承诺/实际、延期理由、取舍、claim 一致性。
     *
     * @return list<array<string, mixed>>
     */
    public function shipReadiness(): array
    {
        $out = [];
        foreach ($this->programOrder as $programId) {
            $program = $this->programs[$programId];
            $assessment = $this->assessments[$programId] ?? null;
            $ship = $assessment['ship'] ?? [
                'milestone_committed' => null, 'milestone_actual' => null,
                'delay_reason' => '', 'tradeoffs' => [],
            ];
            $blockers = [];
            $warnings = [];
            $claims = $this->claimsByProgram($programId);
            $claimConsistent = true;
            foreach ($claims as $claim) {
                if (!$claim['verified'] || $claim['evidence'] === '') {
                    $claimConsistent = false;
                }
            }
            if ($ship['milestone_committed'] === null) {
                $blockers[] = '未承诺交付里程碑（Ship）';
            }
            foreach ($claims as $claim) {
                if ($claim['evidence'] === '') {
                    $blockers[] = 'Claim「' . $claim['claim'] . '」缺少证据';
                }
                if (!$claim['verified']) {
                    $blockers[] = 'Claim「' . $claim['claim'] . '」未验证';
                }
            }
            $committed = $ship['milestone_committed'];
            $actual = $ship['milestone_actual'];
            $delayed = false;
            if ($committed !== null) {
                if ($actual !== null) {
                    $delayed = strtotime((string) $actual) > strtotime((string) $committed);
                } elseif (self::endOfDayTs((string) $committed) < $this->nowTs) {
                    $delayed = true;
                }
            }
            if ($delayed && $ship['delay_reason'] === '') {
                $warnings[] = '里程碑延期但未记录延期理由（Ship）';
            }
            if ($delayed && $ship['tradeoffs'] === []) {
                $warnings[] = '延期未记录取舍清单（Ship）';
            }
            $onTime = null;
            if ($committed !== null && $actual !== null) {
                $onTime = strtotime((string) $actual) <= strtotime((string) $committed);
            }
            $out[] = [
                'program_id' => $programId,
                'program_no' => $program['program_no'],
                'program_name' => $program['name'],
                'milestone_committed' => $committed,
                'milestone_actual' => $actual,
                'on_time' => $onTime,
                'delayed' => $delayed,
                'delay_reason' => $ship['delay_reason'],
                'tradeoffs' => $ship['tradeoffs'],
                'claims_total' => count($claims),
                'claims_verified' => count(array_filter(
                    $claims,
                    static fn (array $claim): bool => $claim['verified'] && $claim['evidence'] !== ''
                )),
                'claim_consistent' => $claimConsistent,
                'ready' => $blockers === [],
                'blockers' => $blockers,
                'warnings' => $warnings,
                'unassessed' => $assessment === null,
            ];
        }
        return $out;
    }

    /**
     * Claim 清单（评估内嵌 + 独立输入合并）。
     *
     * @return list<array<string, mixed>>
     */
    public function claims(?string $programId = null): array
    {
        if ($programId !== null) {
            $this->fetchProgram($programId);
        }
        $out = [];
        foreach ($this->claimOrder as $id) {
            $claim = $this->claims[$id];
            if ($programId !== null && $claim['program_id'] !== $programId) {
                continue;
            }
            $out[] = $claim;
        }
        return $out;
    }

    /**
     * 单程序指导面板：top gaps / next actions / recommended decision / owner。
     *
     * @return array<string, mixed>
     */
    public function guidance(string $id): array
    {
        $evaluation = $this->evaluate($id);
        $gaps = [];
        foreach ($evaluation['blocker_messages'] as $message) {
            $gaps[] = $message;
        }
        foreach ($evaluation['warning_messages'] as $message) {
            $gaps[] = $message;
        }
        $gaps = array_slice(array_values(array_unique($gaps)), 0, 5);

        $actions = [];
        if ($evaluation['unassessed']) {
            $actions[] = '提交产品卓越评估（Vision Brief / Craft / Demo / Claims）';
        }
        foreach ($evaluation['blocker_messages'] as $message) {
            $actions[] = '修复阻断：' . $message;
        }
        foreach (array_slice($evaluation['warning_messages'], 0, 3) as $message) {
            $actions[] = '关注：' . $message;
        }
        $portfolio = $this->focusPortfolio();
        foreach (array_slice($portfolio['blockers'], 0, 2) as $blocker) {
            $actions[] = '组合层面：' . $blocker;
        }
        $actions = array_slice(array_values(array_unique($actions)), 0, 8);

        $hasCraftBlocker = false;
        foreach ($evaluation['blockers'] as $entry) {
            if ($entry['lens'] === 'craft') {
                $hasCraftBlocker = true;
                break;
            }
        }
        if ($evaluation['unassessed']) {
            $decision = 'assess';
        } elseif ($evaluation['blocker_messages'] !== []) {
            $decision = $hasCraftBlocker ? 'redesign' : 'hold';
        } elseif ($evaluation['warning_messages'] !== []) {
            $decision = 'conditional_go';
        } else {
            $decision = 'go';
        }
        return [
            'program_id' => $evaluation['program_id'],
            'program_no' => $evaluation['program_no'],
            'score' => $evaluation['score'],
            'level' => $evaluation['level'],
            'unassessed' => $evaluation['unassessed'],
            'top_gaps' => $gaps,
            'next_actions' => $actions,
            'recommended_decision' => $decision,
            'owner' => $evaluation['dri'] !== '' ? $evaluation['dri'] : '未指派',
            'blockers' => $evaluation['blocker_messages'],
            'warnings' => $evaluation['warning_messages'],
        ];
    }

    /**
     * 卓越 KPI。
     *
     * @return array<string, mixed>
     */
    public function kpis(): array
    {
        $programCount = count($this->programOrder);
        $activeCount = 0;
        foreach ($this->programOrder as $id) {
            if ($this->programs[$id]['status'] === 'active') {
                $activeCount++;
            }
        }
        $driCovered = 0;
        $demoCovered = 0;
        $assessed = 0;
        $craftTotal = 0.0;
        $blockerTotal = 0;
        $warningTotal = 0;
        $unassessed = 0;
        foreach ($this->programOrder as $programId) {
            $assessment = $this->assessments[$programId] ?? null;
            $evaluation = $this->evaluate($programId);
            $blockerTotal += count($evaluation['blockers']);
            $warningTotal += count($evaluation['warnings']);
            if ($assessment === null) {
                $unassessed++;
                continue;
            }
            $assessed++;
            if ($assessment['vision']['dri'] !== '') {
                $driCovered++;
            }
            if ($assessment['demo']['evidence_type'] !== '' && $assessment['demo']['evidence_ref'] !== '') {
                $demoCovered++;
            }
            $craftTotal += $evaluation['craft_total'];
        }
        // 评审 KPI：基于 reviewCalendar 的 done/(done+planned+late)，无评审时 100。
        $reviewsTotal = 0;
        $reviewsDone = 0;
        $reviewsPlanned = 0;
        $reviewsLate = 0;
        foreach ($this->reviewCalendar() as $reviewRow) {
            $reviewsTotal++;
            if ($reviewRow['status'] === 'done') {
                $reviewsDone++;
            } elseif ($reviewRow['status'] === 'planned') {
                $reviewsPlanned++;
            } elseif ($reviewRow['status'] === 'late') {
                $reviewsLate++;
            }
        }
        $reviewCompliance = $reviewsTotal > 0
            ? (int) round($reviewsDone / $reviewsTotal * 100)
            : 100;
        $allClaims = $this->claims();
        $claimTotal = count($allClaims);
        $claimVerified = 0;
        foreach ($allClaims as $claim) {
            if ($claim['verified'] && $claim['evidence'] !== '') {
                $claimVerified++;
            }
        }
        $shipped = 0;
        $onTime = 0;
        foreach ($this->shipReadiness() as $row) {
            if ($row['on_time'] !== null) {
                $shipped++;
                if ($row['on_time'] === true) {
                    $onTime++;
                }
            }
        }
        return [
            'programs' => $programCount,
            'active_programs' => $activeCount,
            'assessments' => $assessed,
            'unassessed' => $unassessed,
            'focus_index' => round($activeCount / $this->wipLimit, 2),
            'wip' => $activeCount,
            'wip_limit' => $this->wipLimit,
            'wip_over_limit' => $activeCount > $this->wipLimit,
            'dri_coverage' => $programCount > 0 ? (int) round($driCovered / $programCount * 100) : 0,
            'demo_coverage' => $programCount > 0 ? (int) round($demoCovered / $programCount * 100) : 0,
            'craft_avg' => $assessed > 0 ? round($craftTotal / $assessed, 1) : 0.0,
            'review_compliance' => $reviewCompliance,
            'reviews_total' => $reviewsTotal,
            'reviews_done' => $reviewsDone,
            'reviews_planned' => $reviewsPlanned,
            'reviews_late' => $reviewsLate,
            'claim_consistency' => $claimTotal > 0 ? (int) round($claimVerified / $claimTotal * 100) : 100,
            'claim_total' => $claimTotal,
            'claim_verified' => $claimVerified,
            'ship_adherence' => $shipped > 0 ? (int) round($onTime / $shipped * 100) : 100,
            'blockers' => $blockerTotal,
            'warnings' => $warningTotal,
        ];
    }

    /**
     * 引擎快照（页面/JSON 输出用）。
     *
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        $scores = [];
        foreach ($this->programOrder as $id) {
            $scores[] = $this->score($id);
        }
        return [
            'now' => $this->now,
            'principles' => $this->principles(),
            'lenses' => $this->lenses(),
            'programs' => $this->programs(),
            'scores' => $scores,
            'focus' => $this->focusPortfolio(),
            'dri' => $this->driMatrix(),
            'reviews' => $this->reviewCalendar(),
            'ship' => $this->shipReadiness(),
            'claims' => $this->claims(),
            'kpis' => $this->kpis(),
            'events' => $this->events,
        ];
    }

    // ---------------------------------------------------------------- 内部实现

    /**
     * 计算单程序卓越评估（阻断/警告按透镜归类）。
     *
     * @return array<string, mixed>
     */
    private function evaluate(string $programId): array
    {
        $program = $this->fetchProgram($programId);
        $assessment = $this->assessments[$programId] ?? null;
        $blockers = [];
        $warnings = [];
        $unassessed = false;
        if ($assessment === null) {
            $unassessed = true;
            $assessment = self::emptyAssessment();
            $blockers[] = ['message' => '产品卓越评估未提交（unassessed）', 'lens' => 'focus'];
        }
        $vision = $assessment['vision'];
        $dri = $vision['dri'];

        // 1. DRI（PI-08）：程序级 DRI + 深度覆盖（stage/checks/tasks/risks/decisions）
        if ($dri === '') {
            $blockers[] = ['message' => '缺少唯一 DRI（vision.dri）', 'lens' => 'accountability'];
        }
        $driScopes = $assessment['dri_scopes'] ?? array_fill_keys(self::DRI_SCOPES, '');
        if (!$unassessed) {
            $filledScopes = [];
            $missingScopes = [];
            foreach (self::DRI_SCOPES as $scope) {
                if (trim((string) ($driScopes[$scope] ?? '')) !== '') {
                    $filledScopes[] = $scope;
                } else {
                    $missingScopes[] = self::DRI_SCOPE_LABELS[$scope];
                }
            }
            if ($filledScopes === []) {
                $warnings[] = [
                    'message' => 'DRI 仅到程序级，未覆盖检查项/任务/风险/决策',
                    'lens' => 'accountability',
                ];
            } elseif ($missingScopes !== []) {
                $blockers[] = [
                    'message' => 'DRI 覆盖不完整（缺少：' . implode('、', $missingScopes) . '）',
                    'lens' => 'accountability',
                ];
            }
        } else {
            // 未评估程序已由 unassessed 阻断，不重复叠加 DRI 深度警告（兼容既有口径）。
            $filledScopes = [];
        }

        // 2. Vision Brief 必填（PI-06/19/20）
        $missing = $this->visionMissing($vision);
        if ($missing !== []) {
            $labels = array_map(
                static fn (string $field): string => self::VISION_FIELD_LABELS[$field] ?? $field,
                $missing
            );
            $blockers[] = ['message' => 'Vision Brief 必填字段缺失: ' . implode('、', $labels), 'lens' => 'focus'];
        }

        // 3. Craft 匠心（PI-03/04/05/14/22）
        $craftTotal = $this->craftTotal($assessment['craft']);
        if ($craftTotal < self::CRAFT_THRESHOLD) {
            $blockers[] = [
                'message' => 'Craft 总分 ' . $craftTotal . ' 低于阈值 ' . self::CRAFT_THRESHOLD,
                'lens' => 'craft',
            ];
        }
        $lowDimensions = [];
        foreach (self::CRAFT_DIMENSIONS as $dimension) {
            if ($assessment['craft'][$dimension] < self::CRAFT_DIMENSION_MIN) {
                $lowDimensions[] = self::CRAFT_DIMENSION_LABELS[$dimension] . '（' . $assessment['craft'][$dimension] . '）';
            }
        }
        if ($lowDimensions !== []) {
            $blockers[] = [
                'message' => 'Craft 维度低于 ' . self::CRAFT_DIMENSION_MIN . ' 分: ' . implode('、', $lowDimensions),
                'lens' => 'craft',
            ];
        }
        if ($assessment['redlines'] !== []) {
            $blockers[] = [
                'message' => '质量红线未关闭: ' . implode('、', $assessment['redlines']),
                'lens' => 'craft',
            ];
        }

        // 4. Demo 可体验证据（PI-12）
        if ($assessment['demo']['evidence_type'] === '' || $assessment['demo']['evidence_ref'] === '') {
            $blockers[] = ['message' => '缺少可体验 Demo 证据（evidence_type / evidence_ref）', 'lens' => 'ship'];
        }

        // 5. Claim-Evidence 一致性（PI-17）
        $claims = $this->claimsByProgram($programId);
        foreach ($claims as $claim) {
            if ($claim['evidence'] === '') {
                $blockers[] = [
                    'message' => 'Claim「' . $claim['claim'] . '」缺少证据',
                    'lens' => 'ownership',
                ];
            }
            if (!$claim['verified']) {
                $blockers[] = [
                    'message' => 'Claim「' . $claim['claim'] . '」未验证',
                    'lens' => 'ownership',
                ];
            }
        }

        // 6. 委员会风险（PI-07）
        if ($assessment['team']['committee_risk']) {
            $warnings[] = ['message' => '决策存在委员会风险（committee_risk=true）', 'lens' => 'accountability'];
        }

        // 7. 延期无理由（PI-13）
        $ship = $assessment['ship'];
        if ($ship['milestone_committed'] !== null) {
            $committedTs = strtotime((string) $ship['milestone_committed']);
            $actualTs = $ship['milestone_actual'] !== null ? strtotime((string) $ship['milestone_actual']) : null;
            $delayed = $actualTs !== null
                ? $actualTs > $committedTs
                : self::endOfDayTs((string) $ship['milestone_committed']) < $this->nowTs;
            if ($delayed && $ship['delay_reason'] === '') {
                $warnings[] = ['message' => '里程碑延期但未记录延期理由（Ship）', 'lens' => 'ship'];
            }
        }

        $blockerMessages = array_map(static fn (array $entry): string => $entry['message'], $blockers);
        $warningMessages = array_map(static fn (array $entry): string => $entry['message'], $warnings);
        $blockerCount = count($blockers);
        $warningCount = count($warnings);
        $score = max(0, min(100, 100 - 10 * $blockerCount - 5 * $warningCount));
        // 等级规则（迭代4）：excellent 需 0 blocker + 0 warning + score>=90；
        // strong 需 score>=75 且 blocker<=1；watch 需 score>=60；否则 risk。
        if ($blockerCount === 0 && $warningCount === 0 && $score >= self::EXCELLENT_MIN) {
            $level = 'excellent';
        } elseif ($score >= self::STRONG_MIN && $blockerCount <= 1) {
            $level = 'strong';
        } elseif ($score >= self::WATCH_MIN) {
            $level = 'watch';
        } else {
            $level = 'risk';
        }
        return [
            'program_id' => $program['id'],
            'program_no' => $program['program_no'],
            'name' => $program['name'],
            'score' => $score,
            'level' => $level,
            'unassessed' => $unassessed,
            'dri' => $dri,
            'blockers' => $blockers,
            'warnings' => $warnings,
            'blocker_messages' => $blockerMessages,
            'warning_messages' => $warningMessages,
            'craft_total' => $craftTotal,
            'craft_dims' => $assessment['craft'],
            'dri_scopes' => $driScopes,
            'dri_scope_coverage' => count($filledScopes),
        ];
    }

    /** @param array<string, mixed> $vision @return list<string> */
    private function visionMissing(array $vision): array
    {
        $missing = [];
        foreach (self::VISION_REQUIRED as $field) {
            if (trim((string) ($vision[$field] ?? '')) === '') {
                $missing[] = $field;
            }
        }
        return $missing;
    }

    /** @param array<string, mixed> $craft */
    private function craftTotal(array $craft): int
    {
        $sum = 0.0;
        foreach (self::CRAFT_DIMENSIONS as $dimension) {
            $sum += (float) ($craft[$dimension] ?? 0);
        }
        return (int) round($sum * 4);
    }

    /** @return list<array<string, mixed>> */
    private function claimsByProgram(string $programId): array
    {
        $out = [];
        foreach ($this->programClaims[$programId] ?? [] as $claim) {
            $out[] = $claim;
        }
        return $out;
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
    private static function emptyAssessment(): array
    {
        return [
            'vision' => [
                'user' => '', 'pain' => '', 'north_star' => '', 'not_doing' => '',
                'mission' => '', 'success_metric' => '', 'dri' => '',
            ],
            'team' => ['size' => 0, 'a_players' => 0, 'key_roles' => [], 'committee_risk' => false],
            'craft' => array_fill_keys(self::CRAFT_DIMENSIONS, 0.0),
            'demo' => ['evidence_type' => '', 'evidence_ref' => '', 'reviewed_at' => null, 'executives' => []],
            'ship' => ['milestone_committed' => null, 'milestone_actual' => null, 'delay_reason' => '', 'tradeoffs' => []],
            'review' => ['cadence' => '', 'last_review' => null, 'next_review' => null, 'attendees' => []],
            'secrecy' => 'internal',
            'redlines' => [],
            'claims' => [],
            'dri_scopes' => array_fill_keys(self::DRI_SCOPES, ''),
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
            $industry = strtolower(self::normalizeText($raw['industry'] ?? '', "程序 {$id} 行业"));
            if (!isset(RndIndustryTemplates::INDUSTRIES[$industry])) {
                throw new InvalidArgumentException("程序 {$id} 行业非法: {$industry}");
            }
            $status = strtolower(self::normalizeText($raw['status'] ?? 'active', "程序 {$id} 状态"));
            if (!in_array($status, self::PROGRAM_STATUSES, true)) {
                throw new InvalidArgumentException("程序 {$id} 状态非法: {$status}");
            }
            $currentPhase = strtolower(self::normalizeText($raw['current_phase'] ?? '', "程序 {$id} 当前阶段"));
            if (!in_array($currentPhase, RndIndustryTemplates::PHASES, true)) {
                throw new InvalidArgumentException("程序 {$id} 当前阶段非法: {$currentPhase}");
            }
            $core = [
                'id' => $id,
                'program_no' => $programNo !== '' ? $programNo : ('RDP-XL-' . $id),
                'name' => self::normalizeText($raw['name'] ?? $id, "程序 {$id} 名称"),
                'industry' => $industry,
                'industry_label' => RndIndustryTemplates::industryLabel($industry),
                'status' => $status,
                'current_phase' => $currentPhase,
                'current_phase_label' => RndIndustryTemplates::phaseLabel($currentPhase),
            ];
            $this->programs[$id] = $core + $raw;
            $this->programOrder[] = $id;
        }
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function loadAssessments(array $rows): void
    {
        foreach ($rows as $raw) {
            $programId = self::normalizeId($raw['program_id'] ?? null, '评估所属程序');
            if (!isset($this->programs[$programId])) {
                throw new InvalidArgumentException("评估引用的程序不存在: {$programId}");
            }
            if (isset($this->assessments[$programId])) {
                throw new InvalidArgumentException("程序 {$programId} 的卓越评估重复");
            }
            $assessment = $this->normalizeAssessment($raw, $programId);
            $this->assessments[$programId] = $assessment;
            foreach ($assessment['claims'] as $claim) {
                $this->claims[$claim['id']] = $claim;
                $this->claimOrder[] = $claim['id'];
                $this->programClaims[$programId][] = $claim;
            }
        }
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    private function normalizeAssessment(array $raw, string $programId): array
    {
        $visionRaw = is_array($raw['vision'] ?? null) ? $raw['vision'] : [];
        $vision = [];
        foreach (['user', 'pain', 'north_star', 'not_doing', 'mission', 'success_metric', 'dri'] as $field) {
            $vision[$field] = self::normalizeText($visionRaw[$field] ?? '', "程序 {$programId} vision.{$field}");
        }
        $teamRaw = is_array($raw['team'] ?? null) ? $raw['team'] : [];
        $team = [
            'size' => self::normalizeIntSuffix($teamRaw['size'] ?? 0, "程序 {$programId} team.size"),
            'a_players' => self::normalizeIntSuffix($teamRaw['a_players'] ?? 0, "程序 {$programId} team.a_players"),
            'key_roles' => self::normalizeStringList($teamRaw['key_roles'] ?? [], "程序 {$programId} team.key_roles"),
            'committee_risk' => self::normalizeBool($teamRaw['committee_risk'] ?? false),
        ];
        $craftRaw = is_array($raw['craft'] ?? null) ? $raw['craft'] : [];
        $craft = [];
        foreach (self::CRAFT_DIMENSIONS as $dimension) {
            $value = self::normalizeNumber($craftRaw[$dimension] ?? 0, "程序 {$programId} craft.{$dimension}");
            if ($value > 5) {
                throw new InvalidArgumentException("程序 {$programId} craft.{$dimension} 评分必须在 0-5 之间");
            }
            $craft[$dimension] = $value;
        }
        $demoRaw = is_array($raw['demo'] ?? null) ? $raw['demo'] : [];
        $evidenceType = strtolower(self::normalizeText($demoRaw['evidence_type'] ?? '', "程序 {$programId} demo.evidence_type"));
        if ($evidenceType !== '' && !in_array($evidenceType, self::DEMO_EVIDENCE_TYPES, true)) {
            throw new InvalidArgumentException("程序 {$programId} demo.evidence_type 非法: {$evidenceType}");
        }
        $demo = [
            'evidence_type' => $evidenceType,
            'evidence_ref' => self::normalizeText($demoRaw['evidence_ref'] ?? '', "程序 {$programId} demo.evidence_ref"),
            'reviewed_at' => self::normalizeDateLike($demoRaw['reviewed_at'] ?? null, "程序 {$programId} demo.reviewed_at"),
            'executives' => self::normalizeStringList($demoRaw['executives'] ?? [], "程序 {$programId} demo.executives"),
        ];
        $shipRaw = is_array($raw['ship'] ?? null) ? $raw['ship'] : [];
        $ship = [
            'milestone_committed' => self::normalizeDateLike($shipRaw['milestone_committed'] ?? null, "程序 {$programId} ship.milestone_committed"),
            'milestone_actual' => self::normalizeDateLike($shipRaw['milestone_actual'] ?? null, "程序 {$programId} ship.milestone_actual"),
            'delay_reason' => self::normalizeText($shipRaw['delay_reason'] ?? '', "程序 {$programId} ship.delay_reason"),
            'tradeoffs' => self::normalizeStringList($shipRaw['tradeoffs'] ?? [], "程序 {$programId} ship.tradeoffs"),
        ];
        $reviewRaw = is_array($raw['review'] ?? null) ? $raw['review'] : [];
        $cadence = strtolower(self::normalizeText($reviewRaw['cadence'] ?? '', "程序 {$programId} review.cadence"));
        if ($cadence !== '' && !in_array($cadence, self::REVIEW_CADENCES, true)) {
            throw new InvalidArgumentException("程序 {$programId} review.cadence 非法: {$cadence}");
        }
        $review = [
            'cadence' => $cadence,
            'last_review' => self::normalizeDateLike($reviewRaw['last_review'] ?? null, "程序 {$programId} review.last_review"),
            'next_review' => self::normalizeDateLike($reviewRaw['next_review'] ?? null, "程序 {$programId} review.next_review"),
            'attendees' => self::normalizeStringList($reviewRaw['attendees'] ?? [], "程序 {$programId} review.attendees"),
        ];
        $secrecy = strtolower(self::normalizeText($raw['secrecy'] ?? 'internal', "程序 {$programId} 保密等级"));
        if (!in_array($secrecy, self::SECRECY_LEVELS, true)) {
            throw new InvalidArgumentException("程序 {$programId} 保密等级非法: {$secrecy}");
        }
        $redlines = self::normalizeStringList($raw['redlines'] ?? [], "程序 {$programId} 质量红线");
        $claimsRaw = is_array($raw['claims'] ?? null) ? $raw['claims'] : [];
        $claims = [];
        $seenClaimIds = [];
        foreach ($claimsRaw as $index => $claimRaw) {
            if (!is_array($claimRaw)) {
                throw new InvalidArgumentException("程序 {$programId} claim 必须是数组");
            }
            $claimText = self::normalizeText($claimRaw['claim'] ?? '', "程序 {$programId} claim 内容");
            if ($claimText === '') {
                throw new InvalidArgumentException("程序 {$programId} claim 内容不能为空");
            }
            $claimId = self::normalizeText($claimRaw['id'] ?? ('ACL-' . $programId . '-' . ($index + 1)), "程序 {$programId} claim id");
            if (isset($seenClaimIds[$claimId])) {
                throw new InvalidArgumentException("Claim id 重复: {$claimId}");
            }
            $seenClaimIds[$claimId] = true;
            $claim = [
                'id' => $claimId,
                'program_id' => $programId,
                'claim' => $claimText,
                'evidence' => self::normalizeText($claimRaw['evidence'] ?? '', "程序 {$programId} claim evidence"),
                'verified' => self::normalizeBool($claimRaw['verified'] ?? false),
                'source' => 'assessment',
                'created_at' => self::normalizeDateTime($claimRaw['created_at'] ?? null, "程序 {$programId} claim 创建时间", $this->now),
            ];
            if (isset($this->claims[$claimId])) {
                throw new InvalidArgumentException("Claim id 重复: {$claimId}");
            }
            $claims[] = $claim;
        }
        $driScopes = self::normalizeDriScopes($raw['dri_scopes'] ?? [], "程序 {$programId}");
        return [
            'program_id' => $programId,
            'vision' => $vision,
            'team' => $team,
            'craft' => $craft,
            'demo' => $demo,
            'ship' => $ship,
            'review' => $review,
            'secrecy' => $secrecy,
            'redlines' => $redlines,
            'claims' => $claims,
            'dri_scopes' => $driScopes,
        ];
    }

    /**
     * DRI 深度范围归一：五键字符串（stage/checks/tasks/risks/decisions），≤120 字符，缺省空。
     * 与 PdoRndExcellenceRepository::normalizeDriScopes 口径一致（非法结构/超长抛异常）。
     *
     * @return array<string, string>
     */
    private static function normalizeDriScopes(mixed $value, string $label): array
    {
        if ($value === null || $value === '') {
            $value = [];
        }
        if (!is_array($value)) {
            throw new InvalidArgumentException("{$label} dri_scopes 必须是数组");
        }
        $out = [];
        foreach (self::DRI_SCOPES as $scope) {
            $rawScope = $value[$scope] ?? '';
            if (!is_string($rawScope) && $rawScope !== null) {
                throw new InvalidArgumentException("{$label} dri_scopes.{$scope} 必须为字符串");
            }
            $text = trim((string) $rawScope);
            if (mb_strlen($text, 'UTF-8') > self::DRI_SCOPE_MAX_LENGTH) {
                throw new InvalidArgumentException(
                    "{$label} dri_scopes.{$scope} 不能超过 " . self::DRI_SCOPE_MAX_LENGTH . ' 字'
                );
            }
            $out[$scope] = $text;
        }
        return $out;
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function loadFocusItems(array $rows): void
    {
        foreach ($rows as $raw) {
            $id = self::normalizeId($raw['id'] ?? null, '组合动作 id');
            if (isset($this->focusItems[$id])) {
                throw new InvalidArgumentException("组合动作 id 重复: {$id}");
            }
            $action = strtolower(self::normalizeText($raw['action'] ?? '', "组合动作 {$id} 动作"));
            if (!in_array($action, self::FOCUS_ACTIONS, true)) {
                throw new InvalidArgumentException("组合动作 {$id} 动作非法: {$action}");
            }
            $programId = self::normalizeOptionalId($raw['program_id'] ?? null, "组合动作 {$id} 程序");
            $name = self::normalizeText($raw['name'] ?? '', "组合动作 {$id} 名称");
            if ($programId !== null && !isset($this->programs[$programId])) {
                throw new InvalidArgumentException("组合动作 {$id} 引用的程序不存在: {$programId}");
            }
            if ($programId === null && $name === '') {
                throw new InvalidArgumentException("组合动作 {$id} 必须引用程序或提供名称");
            }
            $this->focusItems[$id] = [
                'id' => $id,
                'program_id' => $programId,
                'name' => $name,
                'action' => $action,
                'reason' => self::normalizeText($raw['reason'] ?? '', "组合动作 {$id} 理由"),
                'recommit_condition' => self::normalizeText($raw['recommit_condition'] ?? '', "组合动作 {$id} 重提条件"),
                'decided_at' => self::normalizeDateLike($raw['decided_at'] ?? null, "组合动作 {$id} 决策时间"),
                'decided_by' => self::normalizeText($raw['decided_by'] ?? '', "组合动作 {$id} 决策人"),
            ];
            $this->focusOrder[] = $id;
        }
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function loadReviews(array $rows): void
    {
        foreach ($rows as $raw) {
            $id = self::normalizeId($raw['id'] ?? null, '评审 id');
            if (isset($this->reviews[$id])) {
                throw new InvalidArgumentException("评审 id 重复: {$id}");
            }
            $programId = self::normalizeId($raw['program_id'] ?? null, "评审 {$id} 所属程序");
            if (!isset($this->programs[$programId])) {
                throw new InvalidArgumentException("评审 {$id} 引用的程序不存在: {$programId}");
            }
            $reviewType = strtolower(self::normalizeText($raw['review_type'] ?? 'product_review', "评审 {$id} 类型"));
            if (!in_array($reviewType, self::REVIEW_TYPES, true)) {
                throw new InvalidArgumentException("评审 {$id} 类型非法: {$reviewType}");
            }
            $reviewDate = self::normalizeDateLike($raw['review_date'] ?? $raw['scheduled_at'] ?? null, "评审 {$id} 日期");
            if ($reviewDate === null) {
                throw new InvalidArgumentException("评审 {$id} 日期不能为空");
            }
            $reviewStatus = strtolower(self::normalizeText($raw['status'] ?? 'done', "评审 {$id} 状态"));
            if (!in_array($reviewStatus, self::REVIEW_STATUSES, true)) {
                throw new InvalidArgumentException("评审 {$id} 状态非法: {$reviewStatus}");
            }
            $this->reviews[$id] = [
                'id' => $id,
                'program_id' => $programId,
                'review_type' => $reviewType,
                'review_date' => $reviewDate,
                'status' => $reviewStatus,
                'attendees' => self::normalizeStringList($raw['attendees'] ?? [], "评审 {$id} attendees"),
                'executives' => self::normalizeStringList($raw['executives'] ?? [], "评审 {$id} executives"),
                'notes' => self::normalizeText($raw['notes'] ?? '', "评审 {$id} 备注"),
            ];
            $this->reviewOrder[] = $id;
        }
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function loadClaims(array $rows): void
    {
        foreach ($rows as $raw) {
            $id = self::normalizeId($raw['id'] ?? null, 'Claim id');
            if (isset($this->claims[$id])) {
                throw new InvalidArgumentException("Claim id 重复: {$id}");
            }
            $programId = self::normalizeId($raw['program_id'] ?? null, "Claim {$id} 所属程序");
            if (!isset($this->programs[$programId])) {
                throw new InvalidArgumentException("Claim {$id} 引用的程序不存在: {$programId}");
            }
            $claimText = self::normalizeText($raw['claim'] ?? '', "Claim {$id} 内容");
            if ($claimText === '') {
                throw new InvalidArgumentException("Claim {$id} 内容不能为空");
            }
            $claim = [
                'id' => $id,
                'program_id' => $programId,
                'claim' => $claimText,
                'evidence' => self::normalizeText($raw['evidence'] ?? '', "Claim {$id} 证据"),
                'verified' => self::normalizeBool($raw['verified'] ?? false),
                'source' => 'input',
                'created_at' => self::normalizeDateTime($raw['created_at'] ?? null, "Claim {$id} 创建时间", $this->now),
            ];
            $this->claims[$id] = $claim;
            $this->claimOrder[] = $id;
            $this->programClaims[$programId][] = $claim;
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
                'actor' => self::normalizeText($raw['actor'] ?? '系统', "事件 {$id} 操作人"),
                'message' => self::normalizeText($raw['message'] ?? '', "事件 {$id} 消息"),
                'created_at' => self::normalizeDateTime($raw['created_at'] ?? null, "事件 {$id} 时间", $this->now),
            ];
        }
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
     * @param list<mixed> $values
     * @return list<string>
     */
    private static function normalizeStringList(mixed $values, string $label): array
    {
        if ($values === null) {
            return [];
        }
        if (!is_array($values)) {
            throw new InvalidArgumentException("{$label} 必须是数组");
        }
        $out = [];
        foreach ($values as $value) {
            if (!is_string($value) && !is_int($value) && !is_float($value)) {
                throw new InvalidArgumentException("{$label} 元素必须是字符串");
            }
            $text = trim((string) $value);
            if ($text !== '') {
                $out[] = $text;
            }
        }
        return array_values(array_unique($out));
    }

    /** 日期/日期时间 → 当日结束时间戳（仅日期补 23:59:59）。 */
    private static function endOfDayTs(string $dateLike): int
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateLike) === 1) {
            return (int) strtotime($dateLike . ' 23:59:59');
        }
        return (int) strtotime($dateLike);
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

    /**
     * 接受 Y-m-d 或带时间的字符串；日期原样返回，时间归一化为 Y-m-d H:i:s。
     */
    private static function normalizeDateLike(mixed $value, string $label): ?string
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
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            [$year, $month, $day] = array_map('intval', explode('-', $value));
            if (!checkdate($month, $day, $year)) {
                throw new InvalidArgumentException("{$label} 日期非法: {$value}");
            }
            return $value;
        }
        $ts = strtotime($value);
        if ($ts === false) {
            throw new InvalidArgumentException("{$label} 日期格式非法: {$value}");
        }
        return date('Y-m-d H:i:s', $ts);
    }

    /** 笔电硬件 NPI 门禁键（迭代2） */
    public const HARDWARE_GATES = [
        'tradeoff_table' => '硬件取舍表',
        'prototype_evidence' => '原型轮次证据',
        'thermal_validation' => '热验证',
        'battery_validation' => '电池验证',
        'sku_deletion' => 'SKU/接口删除',
        'serviceability_decision' => '可维修性决策',
    ];

    /**
     * 笔电硬件 NPI 就绪度：纯函数，不读写数据库。
     * 输入键：tradeoffs[], prototype_rounds, thermal{validated,max_surface_c},
     * battery{validated,wh,hours}, new_sku, sku_deletion,
     * serviceability{decision,reason}。
     *
     * @param array<string, mixed> $input
     * @return array{gates: list<array<string, mixed>>, blockers: list<string>, warnings: list<string>, ready: bool, complete: int, total: int, tradeoffs: list<array<string, mixed>>}
     */
    /**
     * AI 辅助设计证据（只读，不改变门禁）：是否使用、工具、评审人、评审证据、迭代次数。
     * @param array<string,mixed> $input
     * @return array{assisted:bool, tool:string, reviewer:string, evidence:string, iterations:int}
     */
    public function aiDesignMeta(array $input): array
    {
        $meta = is_array($input['ai_design'] ?? null) ? $input['ai_design'] : [];
        return [
            'assisted' => ($meta['assisted'] ?? false) === true,
            'tool' => mb_substr(trim((string) ($meta['tool'] ?? '')), 0, 80),
            'reviewer' => mb_substr(trim((string) ($meta['reviewer'] ?? '')), 0, 80),
            'evidence' => mb_substr(trim((string) ($meta['evidence'] ?? '')), 0, 160),
            'iterations' => max(0, (int) ($meta['iterations'] ?? 0)),
        ];
    }

    /**
     * 维修评分/服务契约证据（只读，不改变门禁）：score/source/method/guarantee_years/spare_part_price_index。
     * @param array<string,mixed> $input
     * @return array{score:?float, source:string, method:string, guarantee_years:int, spare_part_price_index:?float}
     */
    public function repairEvidenceMeta(array $input): array
    {
        $meta = is_array($input['repair_evidence_meta'] ?? null) ? $input['repair_evidence_meta'] : [];
        $score = $meta['score'] ?? null;
        $scoreValue = is_numeric($score) ? max(0.0, min(100.0, (float) $score)) : null;
        $priceIndex = $meta['spare_part_price_index'] ?? null;
        return [
            'score' => $scoreValue,
            'source' => mb_substr(trim((string) ($meta['source'] ?? '')), 0, 120),
            'method' => mb_substr(trim((string) ($meta['method'] ?? '')), 0, 120),
            'guarantee_years' => max(0, (int) ($meta['guarantee_years'] ?? 0)),
            'spare_part_price_index' => is_numeric($priceIndex) ? max(0.0, (float) $priceIndex) : null,
        ];
    }

    /**
     * 服务就绪（只读，不改变硬件门禁）：备件/工具/手册/诊断四件套 + 电池更换耗时记录。
     * @param array<string,mixed> $input
     * @return array{ready: bool, complete: int, total: int, missing: list<string>, items: array<string,bool>, battery_replace_time_min: int}
     */
    public function serviceReadiness(array $input): array
    {
        $kit = is_array($input['service_kit'] ?? null) ? $input['service_kit'] : [];
        $keys = ['parts', 'tools', 'manual', 'diagnostics'];
        $items = [];
        $missing = [];
        foreach ($keys as $key) {
            $ok = ($kit[$key] ?? false) === true;
            $items[$key] = $ok;
            if (!$ok) {
                $missing[] = $key;
            }
        }
        return [
            'ready' => $missing === [],
            'complete' => count($keys) - count($missing),
            'total' => count($keys),
            'missing' => $missing,
            'items' => $items,
            'battery_replace_time_min' => max(0, (int) ($input['battery_replace_time_min'] ?? 0)),
        ];
    }

    public function hardwareReadiness(array $input): array
    {
        $tradeoffs = [];
        foreach ((array) ($input['tradeoffs'] ?? []) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $item = [
                'decision' => trim((string) ($row['decision'] ?? '')),
                'option_a' => trim((string) ($row['option_a'] ?? '')),
                'option_b' => trim((string) ($row['option_b'] ?? '')),
                'cost_delta' => (float) ($row['cost_delta'] ?? 0),
                'impact' => trim((string) ($row['impact'] ?? '')),
                'dropped' => trim((string) ($row['dropped'] ?? '')),
                'modular' => !empty($row['modular']),
                'thickness_delta_mm' => array_key_exists('thickness_delta_mm', $row) ? (float) $row['thickness_delta_mm'] : null,
                'weight_delta_g' => array_key_exists('weight_delta_g', $row) ? (float) $row['weight_delta_g'] : null,
                'connector_cycles' => array_key_exists('connector_cycles', $row) ? (int) $row['connector_cycles'] : null,
            ];
            if ($item['decision'] === '' && $item['option_a'] === '' && $item['option_b'] === '' && $item['impact'] === '') {
                continue;
            }
            $tradeoffs[] = $item;
        }
        $prototypeRounds = max(0, (int) ($input['prototype_rounds'] ?? 0));
        $thermal = is_array($input['thermal'] ?? null) ? $input['thermal'] : [];
        $battery = is_array($input['battery'] ?? null) ? $input['battery'] : [];
        $serviceability = is_array($input['serviceability'] ?? null) ? $input['serviceability'] : [];
        $newSku = !empty($input['new_sku']);
        $hasSkuDecision = array_key_exists('new_sku', $input);
        $skuDeletion = trim((string) ($input['sku_deletion'] ?? ''));
        $thermalValidated = ($thermal['validated'] ?? false) === true;
        $thermalMax = (float) ($thermal['max_surface_c'] ?? 0);
        $batteryValidated = ($battery['validated'] ?? false) === true;
        $batteryWh = (float) ($battery['wh'] ?? 0);
        $batteryHours = (float) ($battery['hours'] ?? 0);
        $serviceDecision = trim((string) ($serviceability['decision'] ?? ''));
        $serviceReason = trim((string) ($serviceability['reason'] ?? ''));
        // 迭代19（S11）：持续负载场景；缺省不追溯旧 payload，存在则必须联合验收。
        $sustained = is_array($input['sustained_load'] ?? null) ? $input['sustained_load'] : [];
        $sustainedMinutes = (int) ($sustained['load_minutes'] ?? 0);
        $sustainedMaxC = (float) ($sustained['max_surface_c'] ?? 0);
        $sustainedHours = (float) ($sustained['battery_hours'] ?? 0);
        $sustainedThrottled = ($sustained['throttled'] ?? false) === true;
        $hasSustained = $sustained !== [];
        // 迭代19（S9/S12）：可维修性证据；缺省不追溯旧 payload，存在则须可核对。
        $repair = is_array($input['repair_evidence'] ?? null) ? $input['repair_evidence'] : [];
        $repairSteps = max(0, (int) ($repair['disassembly_steps'] ?? 0));
        $repairKeyParts = ($repair['key_parts_reachable'] ?? false) === true;
        $repairTools = is_array($repair['tools'] ?? null) ? array_values(array_filter(array_map('trim', array_map('strval', $repair['tools'])), static fn (string $v): bool => $v !== '')) : [];
        $repairFasteners = ($repair['fasteners_standard'] ?? false) === true;
        $hasRepairEvidence = $repair !== [];
        // 迭代48（S13/S14/S15）：服务寿命与法规口径；缺省不追溯旧 payload，存在则须可核对。
        $serviceLifeProvided = false;
        foreach (['spare_parts_years', 'manual_available', 'key_modules_replaceable', 'regulatory_scope'] as $serviceLifeKey) {
            if (array_key_exists($serviceLifeKey, $input)) {
                $serviceLifeProvided = true;
                break;
            }
        }
        $sparePartsYears = max(0, (int) ($input['spare_parts_years'] ?? 0));
        $manualAvailable = ($input['manual_available'] ?? false) === true;
        $keyModulesReplaceable = ($input['key_modules_replaceable'] ?? false) === true;
        $regulatoryScope = is_array($input['regulatory_scope'] ?? null) ? $input['regulatory_scope'] : [];
        $regulatoryStatus = trim((string) ($regulatoryScope['status'] ?? ''));
        $regulatoryNote = trim((string) ($regulatoryScope['note'] ?? ''));
        // 迭代67（S17/S18）：电池可更换单项要求；只有显式提供字段才追溯。
        $batteryReplaceProvided = array_key_exists('battery_replaceable_by_user', $input)
            || array_key_exists('battery_applies_date', $input)
            || array_key_exists('battery_exception_note', $input);
        $batteryReplaceable = $input['battery_replaceable_by_user'] ?? null;
        $batteryAppliesDate = trim((string) ($input['battery_applies_date'] ?? ''));
        $batteryExceptionNote = trim((string) ($input['battery_exception_note'] ?? ''));

        $tradeoffOk = $tradeoffs !== [];
        if ($tradeoffOk) {
            foreach ($tradeoffs as $row) {
                if ($row['decision'] === '' || $row['option_a'] === '' || $row['option_b'] === '' || $row['impact'] === '') {
                    $tradeoffOk = false;
                    break;
                }
                // 迭代20（S10）：模块化必须付结构账：厚度/重量/连接器寿命三项齐全且连接器寿命≥10000。
                if ($row['modular'] === true) {
                    if ($row['thickness_delta_mm'] === null || $row['weight_delta_g'] === null || $row['connector_cycles'] === null || $row['connector_cycles'] < 10000) {
                        $tradeoffOk = false;
                        break;
                    }
                }
            }
        }
        $prototypeOk = $prototypeRounds >= 2;
        $thermalOk = $thermalValidated && $thermalMax > 0 && $thermalMax <= 45.0;
        $thermalDetail = $thermalValidated ? '最高表面温度 ' . $thermalMax . '℃（需≤45）' : '未完成热验证';
        if ($thermalOk && $hasSustained) {
            $thermalOk = $sustainedMinutes >= 30 && $sustainedMaxC > 0 && $sustainedMaxC <= 45.0 && !$sustainedThrottled;
            $thermalDetail = $thermalOk
                ? '持续负载 ' . $sustainedMinutes . ' 分钟 / ' . $sustainedMaxC . '℃ / 未降频'
                : '持续负载需≥30 分钟、表面≤45℃ 且不降频（当前 ' . $sustainedMinutes . ' 分钟 / ' . $sustainedMaxC . '℃ / ' . ($sustainedThrottled ? '降频' : '未降频') . '）';
        }
        $batteryOk = $batteryValidated && $batteryWh > 0 && $batteryHours > 0;
        $batteryDetail = $batteryValidated ? '电池 ' . $batteryWh . 'Wh / ' . $batteryHours . 'h' : '未完成电池验证';
        if ($batteryOk && $hasSustained) {
            $batteryOk = $sustainedHours >= 5.0;
            $batteryDetail = $batteryOk
                ? '持续负载续航 ' . $sustainedHours . 'h（需≥5）'
                : '持续负载续航 ' . $sustainedHours . 'h（需≥5）';
        }
        $skuOk = $hasSkuDecision && (!$newSku || $skuDeletion !== '');
        $serviceOk = in_array($serviceDecision, ['repairable', 'sealed', 'modular'], true) && $serviceReason !== '';
        $serviceDetail = $serviceOk ? ($serviceDecision . '：' . $serviceReason) : '需选择 repairable/sealed/modular 并写理由';
        if ($serviceOk && $hasRepairEvidence) {
            $serviceOk = $repairSteps >= 5 && $repairKeyParts && $repairTools !== [] && $repairFasteners;
            $serviceDetail = $serviceOk
                ? '拆解 ' . $repairSteps . ' 步 / 工具 ' . count($repairTools) . ' 项 / 关键件可达'
                : '可维修证据需≥5 步、关键件可达、工具清单、标准紧固件';
        }
        if ($serviceOk && $serviceLifeProvided) {
            $serviceOk = $sparePartsYears >= 5 && $manualAvailable && $keyModulesReplaceable
                && in_array($regulatoryStatus, ['applies', 'not_applicable'], true) && $regulatoryNote !== '';
            $serviceDetail = $serviceOk
                ? '备件 ' . $sparePartsYears . ' 年 / 手册可用 / 关键模块可换 / 法规口径 ' . $regulatoryStatus
                : '服务寿命需备件≥5年、手册可用、关键模块可换，且法规口径 applies/not_applicable + 备注';
        }
        if ($serviceOk && $batteryReplaceProvided) {
            $parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $batteryAppliesDate);
            $dateOk = $parsedDate instanceof DateTimeImmutable && $parsedDate->format('Y-m-d') === $batteryAppliesDate;
            $serviceOk = is_bool($batteryReplaceable) && $dateOk
                && ($batteryReplaceable === true || $batteryExceptionNote !== '');
            $serviceDetail = $serviceOk
                ? '电池用户可更换 ' . ($batteryReplaceable ? 'yes' : 'no(exception)') . ' / 适用日 ' . $batteryAppliesDate
                : '电池可更换需显式 yes/no + 真实日历日期 YYYY-MM-DD；no 时必须有例外备注';
        }

        $gates = [];
        $blockers = [];
        $warnings = [];
        $addGate = static function (string $key, bool $ok, string $detail, bool $blocker) use (&$gates, &$blockers): void {
            if (!$ok) {
                if ($blocker) {
                    $blockers[] = self::HARDWARE_GATES[$key] . '未通过：' . $detail;
                }
            }
            $gates[] = [
                'key' => $key,
                'label' => self::HARDWARE_GATES[$key],
                'status' => $ok,
                'detail' => $detail,
            ];
        };
        $addGate('tradeoff_table', $tradeoffOk, $tradeoffOk ? '已记录 ' . count($tradeoffs) . ' 条取舍' : '缺少决策/A/B 方案/影响；模块化取舍需厚度/重量/连接器寿命（≥10000）', true);
        $addGate('prototype_evidence', $prototypeOk, '原型轮次 ' . $prototypeRounds . '（需≥2）', true);
        $addGate('thermal_validation', $thermalOk, $thermalDetail, true);
        $addGate('battery_validation', $batteryOk, $batteryDetail, true);
        $addGate('sku_deletion', $skuOk, !$hasSkuDecision ? '未声明是否新增 SKU/接口' : ($newSku ? ('删除项：' . ($skuDeletion !== '' ? $skuDeletion : '未填写')) : '未新增 SKU/接口，无需删除'), true);
        $addGate('serviceability_decision', $serviceOk, $serviceDetail, true);
        if ($tradeoffs !== []) {
            foreach ($tradeoffs as $row) {
                if ($row['dropped'] === '') {
                    $warnings[] = '取舍「' . ($row['decision'] !== '' ? $row['decision'] : '未命名') . '」未记录被删项';
                }
            }
        }
        $complete = 0;
        foreach ($gates as $gate) {
            if ($gate['status'] === true) {
                $complete++;
            }
        }
        $claimVerification = RndClaimVerification::evaluate((array) ($input['claims'] ?? []));
        if (($claimVerification['incomplete'] ?? 0) > 0) {
            $warnings[] = '对外声明有 ' . (int) $claimVerification['incomplete'] . ' 条证据不完整（不影响硬门禁 ready）';
        }
        if (($claimVerification['self_reported'] ?? 0) > 0) {
            $warnings[] = '对外声明含 ' . (int) $claimVerification['self_reported'] . ' 条厂商自述，不能当第三方验证';
        }
        return [
            'gates' => $gates,
            'blockers' => $blockers,
            'warnings' => $warnings,
            'ready' => $blockers === [],
            'complete' => $complete,
            'total' => count(self::HARDWARE_GATES),
            'tradeoffs' => $tradeoffs,
            'claim_verification' => $claimVerification,
        ];
    }

    /**
     * 笔电硬件 NPI 门禁阻断项（可直接并入阶段门）。
     *
     * @param array<string, mixed> $input
     * @return list<string>
     */
    public function hardwareGateBlockers(array $input): array
    {
        return $this->hardwareReadiness($input)['blockers'];
    }

    /**
     * NPI/R&D 阶段门聚合：既有卓越门禁 + 笔电硬件门禁。
     *
     * @param array<string, mixed> $hardwareInput
     * @return list<string>
     */
    public function npiGateBlockers(string $programId, array $hardwareInput): array
    {
        $blockers = [];
        if (isset($this->programs[trim($programId)])) {
            $blockers = $this->gateBlockers($programId);
        }
        return array_values(array_unique(array_merge($blockers, $this->hardwareGateBlockers($hardwareInput))));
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
