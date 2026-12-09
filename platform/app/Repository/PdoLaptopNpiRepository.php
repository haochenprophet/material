<?php
declare(strict_types=1);

/**
 * 全球笔记本电脑 NPI 平台 · 程序域仓储（MySQL / SQLite 兼容）。
 *
 * 对应迁移 `database/130_laptop_npi.sql`：模板、项目、阶段、检查项、任务、风险、
 * 决策、事件。模板单源取自 `LaptopNpiTemplates`（画像/生命周期/阶段/工作流/检查/任务）。
 *
 * 约定：
 * - 全部读写使用预处理语句；创建项目与门禁决策使用事务；
 * - 所有写操作追加 `sc_laptop_npi_event` 时间线，无任何删除方法；
 * - 门禁就绪度校验由 `LaptopNpiEngine`（Router 先行调用）负责，本仓储只做持久化与
 *   硬校验（枚举、目标存在、check 的 verified 证据 / waived 说明）；
 * - 非法参数抛 InvalidArgumentException（中文），目标记录不存在抛 RuntimeException。
 */
final class PdoLaptopNpiRepository
{
    private const PROGRAM_STATUSES = ['active', 'paused', 'closed', 'cancelled'];
    private const STAGE_STATUSES = ['not_started', 'in_progress', 'gate_review', 'approved', 'rejected'];
    private const CHECK_STATUSES = ['not_started', 'in_progress', 'verified', 'waived', 'failed'];
    private const TASK_STATUSES = ['todo', 'doing', 'blocked', 'done', 'cancelled'];
    private const TASK_PRIORITIES = ['low', 'normal', 'high', 'critical'];
    private const RISK_STATUSES = ['open', 'mitigating', 'closed', 'accepted'];
    private const RISK_KINDS = ['risk', 'issue', 'change'];
    private const RISK_SEVERITIES = ['low', 'medium', 'high', 'critical'];

    /** 门禁决策别名：approved/rejected 归入 go/hold（契约 §4） */
    private const DECISION_ALIASES = ['go' => 'go', 'approved' => 'go', 'hold' => 'hold', 'rejected' => 'hold', 'kill' => 'kill', 'recycle' => 'recycle'];

    private const CHECK_LABELS = [
        'not_started' => '未开始',
        'in_progress' => '进行中',
        'verified' => '已验证',
        'waived' => '已豁免',
        'failed' => '未通过',
    ];

    private const TASK_LABELS = [
        'todo' => '待办',
        'doing' => '进行中',
        'blocked' => '阻塞',
        'done' => '已完成',
        'cancelled' => '已取消',
    ];

    private const RISK_LABELS = [
        'open' => '未关闭',
        'mitigating' => '缓解中',
        'closed' => '已关闭',
        'accepted' => '已接受',
    ];

    private const DECISION_LABELS = [
        'go' => 'GO 通过',
        'hold' => 'HOLD 暂缓',
        'kill' => 'KILL 终止',
        'recycle' => 'RECYCLE 回收',
    ];

    public function __construct(private readonly PDO $pdo)
    {
    }

    // ------------------------------------------------------------------
    // 项目创建（事务：项目 + 阶段 + 检查项 + 任务 + 事件）
    // ------------------------------------------------------------------

    public function createProgram(array $data): int
    {
        $name = $this->requireText($data, 'name', 'NPI 项目名称');
        $baseProfile = strtolower(trim((string) ($data['base_profile'] ?? '')));
        if ($baseProfile === '') {
            $baseProfile = 'generic-global';
        }
        $profile = LaptopNpiTemplates::profile($baseProfile);
        $lifecycleModel = strtolower(trim((string) ($data['lifecycle_model'] ?? '')));
        if ($lifecycleModel === '') {
            $lifecycleModel = (string) $profile['lifecycle_model'];
        }
        $lifecycle = LaptopNpiTemplates::lifecycle($lifecycleModel);
        $templateCode = mb_substr(trim((string) ($data['template_code'] ?? '')), 0, 64);
        if ($templateCode === '') {
            $templateCode = 'tpl-' . $baseProfile;
        } elseif (isset(LaptopNpiTemplates::PROFILES[$templateCode])) {
            // Router 以 base_profile 作为 template_code 传入：归一为系统模板编号，便于模板中心对照。
            $templateCode = 'tpl-' . $templateCode;
        }
        $status = $this->optionalEnum($data, 'status', self::PROGRAM_STATUSES, '项目状态', 'active');
        $productLine = $this->optionalText($data, 'product_line', 80);
        $productType = $this->optionalText($data, 'product_type', 80);
        $customer = $this->optionalText($data, 'customer', 160);
        $pmOwner = $this->optionalText($data, 'pm_owner', 80);
        $markets = $this->normalizeMarkets($data['markets'] ?? [], (array) ($profile['markets'] ?? []));
        $startDate = $this->dateOrNull($data['start_date'] ?? null, '开始日期');
        $targetLaunch = $this->dateOrNull($data['target_launch'] ?? null, '上市日期');
        if ($startDate !== null && $targetLaunch !== null && $targetLaunch < $startDate) {
            throw new InvalidArgumentException('上市日期不得早于开始日期');
        }
        $budget = $this->nonNegativeInt($data['budget_cents'] ?? $data['budget'] ?? 0, '项目预算');
        $demandQty = $this->nonNegativeInt($data['demand_qty'] ?? 0, '需求量');
        $currency = $this->currency($data['currency'] ?? 'CNY');
        $projectId = $this->optionalPositiveId($data['project_id'] ?? null);
        $now = $this->now();
        $configJson = $this->jsonEncode([
            'template_code' => $templateCode,
            'base_profile' => $baseProfile,
            'gate_strictness' => (int) ($profile['gate_strictness'] ?? 2),
            'workstream_weights' => $profile['workstream_weights'] ?? [],
            'markets' => $markets,
            'lifecycle_label' => (string) ($lifecycle['label'] ?? ''),
        ]);
        $stageCodes = array_values(array_map('strval', (array) ($lifecycle['stages'] ?? [])));
        if ($stageCodes === []) {
            throw new InvalidArgumentException('生命周期模型未配置阶段：' . $lifecycleModel);
        }
        $firstStage = $stageCodes[0];

        return $this->transaction(function () use ($name, $templateCode, $baseProfile, $profile, $lifecycleModel, $stageCodes, $firstStage, $status, $productLine, $productType, $customer, $pmOwner, $markets, $startDate, $targetLaunch, $budget, $demandQty, $currency, $projectId, $configJson, $now): int {
            $stmt = $this->pdo->prepare('INSERT INTO sc_laptop_npi_program (program_no,name,template_code,base_profile,company_type,product_line,product_type,customer,markets,lifecycle_model,current_stage,status,pm_owner,start_date,target_launch,budget_cents,currency,demand_qty,project_id,config_json,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
            $stmt->execute([
                $this->programNumber(), $name, $templateCode, $baseProfile, (string) ($profile['company_type'] ?? ''),
                $productLine, $productType, $customer, $this->jsonEncode($markets), $lifecycleModel, $firstStage, $status,
                $pmOwner, $startDate, $targetLaunch, $budget, $currency, $demandQty, $projectId, $configJson, $now, $now,
            ]);
            $programId = (int) $this->pdo->lastInsertId();
            $this->seedProgram($programId, $baseProfile, $stageCodes, $startDate, $now);
            $this->event($programId, 'program', $programId, 'created', 'NPI 项目已创建：' . $name . '（' . (string) $profile['label'] . ' / ' . (string) ($lifecycle['label'] ?? $lifecycleModel) . '）', $pmOwner !== '' ? $pmOwner : '系统');
            return $programId;
        });
    }

    // ------------------------------------------------------------------
    // 读取
    // ------------------------------------------------------------------

    /** @return array<int,array<string,mixed>> */
    public function programs(?string $profile = null): array
    {
        $sql = 'SELECT * FROM sc_laptop_npi_program';
        $args = [];
        if ($profile !== null && trim($profile) !== '') {
            $sql .= ' WHERE base_profile=?';
            $args[] = strtolower(trim($profile));
        }
        $stmt = $this->pdo->prepare($sql . ' ORDER BY id DESC LIMIT 300');
        $stmt->execute($args);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<string,mixed> */
    public function findProgram(int $id): array
    {
        return $this->fetchProgram($id);
    }

    /** @return array<int,array<string,mixed>> */
    public function stages(int $programId): array
    {
        if ($programId < 1) {
            return [];
        }
        $stmt = $this->pdo->prepare('SELECT * FROM sc_laptop_npi_stage WHERE program_id=? ORDER BY seq ASC LIMIT 100');
        $stmt->execute([$programId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int,array<string,mixed>> */
    public function checks(int $programId, ?string $stage = null): array
    {
        if ($programId < 1) {
            return [];
        }
        $sql = 'SELECT * FROM sc_laptop_npi_check WHERE program_id=?';
        $args = [$programId];
        if ($stage !== null && trim($stage) !== '') {
            $sql .= ' AND stage_code=?';
            $args[] = strtolower(trim($stage));
        }
        $stmt = $this->pdo->prepare($sql . ' ORDER BY id ASC LIMIT 500');
        $stmt->execute($args);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int,array<string,mixed>> */
    public function tasks(int $programId, ?string $stage = null): array
    {
        if ($programId < 1) {
            return [];
        }
        $sql = 'SELECT * FROM sc_laptop_npi_task WHERE program_id=?';
        $args = [$programId];
        if ($stage !== null && trim($stage) !== '') {
            $sql .= ' AND stage_code=?';
            $args[] = strtolower(trim($stage));
        }
        $stmt = $this->pdo->prepare($sql . ' ORDER BY id ASC LIMIT 500');
        $stmt->execute($args);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int,array<string,mixed>> */
    public function risks(int $programId, ?string $stage = null): array
    {
        if ($programId < 1) {
            return [];
        }
        $sql = 'SELECT * FROM sc_laptop_npi_risk WHERE program_id=?';
        $args = [$programId];
        if ($stage !== null && trim($stage) !== '') {
            $sql .= ' AND stage_code=?';
            $args[] = strtolower(trim($stage));
        }
        $stmt = $this->pdo->prepare($sql . ' ORDER BY id DESC LIMIT 300');
        $stmt->execute($args);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int,array<string,mixed>> */
    public function decisions(int $programId): array
    {
        if ($programId < 1) {
            return [];
        }
        $stmt = $this->pdo->prepare('SELECT * FROM sc_laptop_npi_decision WHERE program_id=? ORDER BY id DESC LIMIT 300');
        $stmt->execute([$programId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int,array<string,mixed>> */
    public function events(int $programId, int $limit = 50): array
    {
        if ($programId < 1) {
            return [];
        }
        $limit = max(1, min(300, $limit));
        $stmt = $this->pdo->prepare('SELECT * FROM sc_laptop_npi_event WHERE program_id=? ORDER BY created_at DESC, id DESC LIMIT ?');
        $stmt->bindValue(1, $programId, PDO::PARAM_INT);
        $stmt->bindValue(2, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * 系统模板（来自 `LaptopNpiTemplates` 常量）+ 自定义模板（来自 `sc_laptop_npi_template`）。
     *
     * @return array<int,array<string,mixed>>
     */
    public function templates(): array
    {
        $out = [];
        foreach (LaptopNpiTemplates::PROFILES as $code => $profile) {
            $lifecycleModel = (string) ($profile['lifecycle_model'] ?? 'global_npi');
            $lifecycle = LaptopNpiTemplates::LIFECYCLE_MODELS[$lifecycleModel] ?? ['label' => $lifecycleModel, 'stages' => []];
            $checkCount = 0;
            foreach ((array) ($lifecycle['stages'] ?? []) as $stage) {
                $checkCount += count(LaptopNpiTemplates::checksFor((string) $code, (string) $stage));
            }
            $out[] = [
                'id' => 0,
                'code' => 'tpl-' . $code,
                'name' => (string) $profile['label'],
                'base_profile' => (string) $code,
                'lifecycle_model' => $lifecycleModel,
                'config_json' => $this->jsonEncode([
                    'gate_strictness' => (int) ($profile['gate_strictness'] ?? 2),
                    'workstream_weights' => $profile['workstream_weights'] ?? [],
                    'markets' => $profile['markets'] ?? [],
                    'stages' => array_values((array) ($lifecycle['stages'] ?? [])),
                    'checks' => $checkCount,
                ]),
                'is_system' => 1,
                'status' => 'active',
                'created_at' => null,
                'updated_at' => null,
            ];
        }
        $stmt = $this->pdo->prepare("SELECT * FROM sc_laptop_npi_template WHERE status='active' ORDER BY id DESC LIMIT 200");
        $stmt->execute();
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $row['is_system'] = (int) ($row['is_system'] ?? 0);
            $out[] = $row;
        }
        return $out;
    }

    /**
     * 复制画像生成公司自定义模板（POST /laptop-npi/templates/copy 使用）。
     */
    public function copyTemplate(string $baseProfile, string $name): int
    {
        $baseProfile = strtolower(trim($baseProfile));
        if ($baseProfile === '') {
            $baseProfile = 'generic-global';
        }
        $profile = LaptopNpiTemplates::profile($baseProfile);
        $name = trim($name);
        if ($name === '') {
            throw new InvalidArgumentException('模板名称不能为空');
        }
        $code = 'tpl-custom-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
        $now = $this->now();
        $configJson = $this->jsonEncode([
            'copied_from' => $baseProfile,
            'gate_strictness' => (int) ($profile['gate_strictness'] ?? 2),
            'workstream_weights' => $profile['workstream_weights'] ?? [],
            'markets' => $profile['markets'] ?? [],
        ]);
        return $this->transaction(function () use ($code, $name, $baseProfile, $profile, $configJson, $now): int {
            $stmt = $this->pdo->prepare('INSERT INTO sc_laptop_npi_template (code,name,base_profile,lifecycle_model,config_json,is_system,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?)');
            $stmt->execute([$code, mb_substr($name, 0, 160), $baseProfile, (string) $profile['lifecycle_model'], $configJson, 0, 'active', $now, $now]);
            $id = (int) $this->pdo->lastInsertId();
            $this->event(0, 'template', $id, 'created', '自定义 NPI 模板已创建：' . $name . '（基于 ' . (string) $profile['label'] . '）', '系统');
            return $id;
        });
    }

    /**
     * NPI 汇总计数（供列表/驾驶舱/QA 使用）。
     *
     * @return array{programs:int,active:int,paused:int,closed:int,by_profile:array<string,int>,by_stage:array<string,int>,checks_total:int,checks_verified:int,checks_waived:int,checks_open:int,tasks_total:int,tasks_open:int,tasks_overdue:int,tasks_blocked:int,risks_open:int,risks_critical:int,decisions_total:int,eol:int}
     */
    public function summary(?string $profile = null): array
    {
        $filter = '';
        $args = [];
        if ($profile !== null && trim($profile) !== '') {
            $filter = ' WHERE base_profile=?';
            $args[] = strtolower(trim($profile));
        }
        $base = $this->aggregate(
            'SELECT COUNT(*) AS total, COALESCE(SUM(CASE WHEN status=? THEN 1 ELSE 0 END),0) AS active, COALESCE(SUM(CASE WHEN status=? THEN 1 ELSE 0 END),0) AS paused, COALESCE(SUM(CASE WHEN status=? THEN 1 ELSE 0 END),0) AS closed FROM sc_laptop_npi_program' . $filter,
            array_merge(['active', 'paused', 'closed'], $args)
        );
        $byProfile = array_fill_keys(array_keys(LaptopNpiTemplates::PROFILES), 0);
        foreach ($this->countsBy('SELECT base_profile AS k, COUNT(*) AS n FROM sc_laptop_npi_program' . $filter . ' GROUP BY base_profile', $args) as $key => $count) {
            if (array_key_exists($key, $byProfile)) { $byProfile[$key] = $count; }
        }
        $byStage = array_fill_keys(array_keys(LaptopNpiTemplates::STAGES), 0);
        foreach ($this->countsBy('SELECT current_stage AS k, COUNT(*) AS n FROM sc_laptop_npi_program' . $filter . ' GROUP BY current_stage', $args) as $key => $count) {
            if (array_key_exists($key, $byStage)) { $byStage[$key] = $count; }
        }
        $joinFilter = $filter === '' ? '' : ' AND p.base_profile=?';
        $checks = $this->aggregate(
            'SELECT COUNT(*) AS total, COALESCE(SUM(CASE WHEN c.status=? THEN 1 ELSE 0 END),0) AS verified_count, COALESCE(SUM(CASE WHEN c.status=? THEN 1 ELSE 0 END),0) AS waived_count, COALESCE(SUM(CASE WHEN c.status NOT IN (?,?) THEN 1 ELSE 0 END),0) AS open_count FROM sc_laptop_npi_check c JOIN sc_laptop_npi_program p ON p.id=c.program_id WHERE 1=1' . $joinFilter,
            array_merge(['verified', 'waived', 'verified', 'waived'], $args)
        );
        $today = date('Y-m-d');
        $tasks = $this->aggregate(
            'SELECT COUNT(*) AS total, COALESCE(SUM(CASE WHEN t.status NOT IN (?,?) THEN 1 ELSE 0 END),0) AS open_count, COALESCE(SUM(CASE WHEN t.status NOT IN (?,?) AND t.due_date IS NOT NULL AND t.due_date<? THEN 1 ELSE 0 END),0) AS overdue_count, COALESCE(SUM(CASE WHEN t.status=? THEN 1 ELSE 0 END),0) AS blocked_count FROM sc_laptop_npi_task t JOIN sc_laptop_npi_program p ON p.id=t.program_id WHERE 1=1' . $joinFilter,
            array_merge(['done', 'cancelled', 'done', 'cancelled', $today, 'blocked'], $args)
        );
        $risks = $this->aggregate(
            'SELECT COALESCE(SUM(CASE WHEN r.status=? THEN 1 ELSE 0 END),0) AS open_count, COALESCE(SUM(CASE WHEN r.status=? AND r.severity=? THEN 1 ELSE 0 END),0) AS critical_count FROM sc_laptop_npi_risk r JOIN sc_laptop_npi_program p ON p.id=r.program_id WHERE 1=1' . $joinFilter,
            array_merge(['open', 'open', 'critical'], $args)
        );
        $decisions = (int) ($this->aggregate(
            'SELECT COUNT(*) AS n FROM sc_laptop_npi_decision d JOIN sc_laptop_npi_program p ON p.id=d.program_id WHERE 1=1' . $joinFilter,
            $args
        )['n'] ?? 0);

        return [
            'programs' => (int) ($base['total'] ?? 0),
            'active' => (int) ($base['active'] ?? 0),
            'paused' => (int) ($base['paused'] ?? 0),
            'closed' => (int) ($base['closed'] ?? 0),
            'by_profile' => $byProfile,
            'by_stage' => $byStage,
            'checks_total' => (int) ($checks['total'] ?? 0),
            'checks_verified' => (int) ($checks['verified_count'] ?? 0),
            'checks_waived' => (int) ($checks['waived_count'] ?? 0),
            'checks_open' => (int) ($checks['open_count'] ?? 0),
            'tasks_total' => (int) ($tasks['total'] ?? 0),
            'tasks_open' => (int) ($tasks['open_count'] ?? 0),
            'tasks_overdue' => (int) ($tasks['overdue_count'] ?? 0),
            'tasks_blocked' => (int) ($tasks['blocked_count'] ?? 0),
            'risks_open' => (int) ($risks['open_count'] ?? 0),
            'risks_critical' => (int) ($risks['critical_count'] ?? 0),
            'decisions_total' => $decisions,
            'eol' => (int) ($byStage['eol'] ?? 0),
        ];
    }

    // ------------------------------------------------------------------
    // 门禁：提交 / 决策（事务）
    // ------------------------------------------------------------------

    public function submitStage(int $programId, string $stage, string $actor = '系统'): void
    {
        $program = $this->fetchProgram($programId);
        if ((string) ($program['status'] ?? 'active') === 'closed') {
            throw new InvalidArgumentException('NPI 项目已关闭，不能提交阶段');
        }
        $stage = $this->requireStage($stage);
        $stageRow = $this->fetchStageRow($programId, $stage);
        $current = (string) ($program['current_stage'] ?? '');
        if ($stage !== $current) {
            throw new InvalidArgumentException('只能提交当前阶段：' . $current);
        }
        $status = (string) ($stageRow['status'] ?? '');
        if ($status === 'gate_review') {
            throw new InvalidArgumentException('阶段已在门禁评审中：' . $stage);
        }
        if ($status === 'approved') {
            throw new InvalidArgumentException('阶段已通过，不能重复提交：' . $stage);
        }
        $actor = mb_substr(trim($actor), 0, 80);
        $today = date('Y-m-d');
        $now = $this->now();
        $this->transaction(function () use ($programId, $stage, $stageRow, $actor, $today, $now): void {
            $stmt = $this->pdo->prepare('UPDATE sc_laptop_npi_stage SET status=?,actual_start=COALESCE(actual_start,?),updated_at=? WHERE id=? AND program_id=?');
            $stmt->execute(['gate_review', $today, $now, (int) $stageRow['id'], $programId]);
            $this->event($programId, 'stage', (int) $stageRow['id'], 'submitted', '阶段「' . LaptopNpiTemplates::stageLabel($stage) . '」提交门禁评审', $actor !== '' ? $actor : '系统');
        });
    }

    public function decideStage(int $programId, string $stage, string $decision, string $reviewer, string $note = '', string $evidence = '', ?callable $afterDecision = null): void
    {
        $program = $this->fetchProgram($programId);
        if (in_array((string) ($program['status'] ?? 'active'), ['closed', 'cancelled'], true)) {
            throw new InvalidArgumentException('NPI 项目已关闭或取消，不能进行门禁决策');
        }
        $stage = $this->requireStage($stage);
        $rawDecision = strtolower(trim($decision));
        if (!isset(self::DECISION_ALIASES[$rawDecision])) {
            throw new InvalidArgumentException('门禁决策非法：' . $decision);
        }
        $decisionCode = self::DECISION_ALIASES[$rawDecision];
        $outcome = NpiDecisionPolicy::resolve($decisionCode);
        $approved = $outcome['advance'];
        $stageRow = $this->fetchStageRow($programId, $stage);
        if ((string) ($stageRow['status'] ?? '') !== 'gate_review') {
            throw new InvalidArgumentException('阶段不在门禁评审中，无法决策：' . $stage);
        }
        $reviewer = mb_substr(trim($reviewer), 0, 80);
        if ($reviewer === '') {
            $reviewer = '系统';
        }
        $note = mb_substr(trim($note), 0, 2000);
        $evidence = mb_substr(trim($evidence), 0, 300);
        $now = $this->now();
        $today = date('Y-m-d');
        $this->transaction(function () use ($programId, $stage, $decisionCode, $outcome, $reviewer, $note, $evidence, $now, $today, $program, $stageRow, $afterDecision): void {
            // 1) 决策日志（追加不可改）
            $insert = $this->pdo->prepare('INSERT INTO sc_laptop_npi_decision (program_id,stage_code,decision,rationale,reviewer,evidence,decided_at,created_at) VALUES (?,?,?,?,?,?,?,?)');
            $insert->execute([$programId, $stage, $decisionCode, $note, $reviewer, $evidence, $now, $now]);
            $decisionId = (int) $this->pdo->lastInsertId();

            // 2) 阶段状态
            $approved = (bool) $outcome['advance'];
            $actualEnd = $approved ? ((string) ($stageRow['actual_end'] ?? '') !== '' ? (string) $stageRow['actual_end'] : $today) : ($stageRow['actual_end'] ?? null);
            $stageStmt = $this->pdo->prepare('UPDATE sc_laptop_npi_stage SET status=?,gate_decision=?,gate_reviewer=?,gate_note=?,decided_at=?,actual_end=?,updated_at=? WHERE id=? AND program_id=?');
            $stageStmt->execute([(string) $outcome['stage_status'], $decisionCode, $reviewer, $note, $now, $actualEnd, $now, (int) $stageRow['id'], $programId]);

            // 3) 程序推进/状态
            $current = (string) ($program['current_stage'] ?? $stage);
            $programStatus = $approved ? 'active' : (string) $outcome['program_status'];
            $newCurrent = $current;
            if ($approved) {
                $next = $this->nextUnapprovedStage($programId, (int) $stageRow['seq']);
                if ($next !== null) {
                    $advance = $this->pdo->prepare('UPDATE sc_laptop_npi_stage SET status=CASE WHEN status IN (?,?) THEN ? ELSE status END,actual_start=COALESCE(actual_start,?),updated_at=? WHERE program_id=? AND stage_code=?');
                    $advance->execute(['not_started', 'rejected', 'in_progress', $today, $now, $programId, $next]);
                    $newCurrent = $next;
                } elseif ($stage === 'eol') {
                    $newCurrent = 'eol';
                    $programStatus = 'closed';
                }
            }
            $programStmt = $this->pdo->prepare('UPDATE sc_laptop_npi_program SET current_stage=?,status=?,updated_at=? WHERE id=?');
            $programStmt->execute([$newCurrent, $programStatus, $now, $programId]);

            // 4) 事件
            $this->event($programId, 'decision', $decisionId, $decisionCode, '阶段「' . LaptopNpiTemplates::stageLabel($stage) . '」门禁决策：' . self::DECISION_LABELS[$decisionCode] . ($note !== '' ? '；依据：' . $note : ''), $reviewer);
            if ($afterDecision !== null) {
                $afterDecision($decisionId);
            }
        });
    }

    // ------------------------------------------------------------------
    // 检查项 / 任务 / 风险
    // ------------------------------------------------------------------

    public function updateCheck(int $programId, int $checkId, string $status, string $owner = '', string $evidence = '', string $note = ''): void
    {
        $status = strtolower(trim($status));
        if (!in_array($status, self::CHECK_STATUSES, true)) {
            throw new InvalidArgumentException('检查项状态非法：' . $status);
        }
        $row = $this->fetchCheck($programId, $checkId);
        $checkName = (string) ($row['name'] ?? ('#' . $checkId));
        $ownerValue = trim($owner) !== '' ? mb_substr(trim($owner), 0, 80) : (string) ($row['owner'] ?? '');
        $evidenceValue = trim($evidence) !== '' ? mb_substr(trim($evidence), 0, 300) : (string) ($row['evidence'] ?? '');
        $noteValue = trim($note) !== '' ? mb_substr(trim($note), 0, 500) : (string) ($row['note'] ?? '');
        if ($status === 'verified' && $evidenceValue === '') {
            throw new InvalidArgumentException('检查项「' . $checkName . '」标记 verified 必须提供证据');
        }
        if ($status === 'waived' && $noteValue === '') {
            throw new InvalidArgumentException('检查项「' . $checkName . '」标记 waived 必须填写豁免说明');
        }
        $now = $this->now();
        $verifiedAt = $status === 'verified' ? $now : null;
        $this->transaction(function () use ($programId, $checkId, $status, $ownerValue, $evidenceValue, $noteValue, $verifiedAt, $now, $checkName, $row): void {
            $stmt = $this->pdo->prepare('UPDATE sc_laptop_npi_check SET status=?,owner=?,evidence=?,note=?,verified_at=?,updated_at=? WHERE id=? AND program_id=?');
            $stmt->execute([$status, $ownerValue, $evidenceValue, $noteValue, $verifiedAt, $now, $checkId, $programId]);
            $message = '检查项「' . $checkName . '」（' . LaptopNpiTemplates::stageLabel((string) ($row['stage_code'] ?? '')) . '）状态更新为「' . self::CHECK_LABELS[$status] . '」';
            if ($evidenceValue !== '') {
                $message .= '；证据：' . $evidenceValue;
            }
            $this->event($programId, 'check', $checkId, $status, $message, $ownerValue !== '' ? $ownerValue : '系统');
        });
    }

    public function updateTask(int $programId, int $taskId, string $status, ?string $owner = null, string $note = ''): void
    {
        $status = strtolower(trim($status));
        if (!in_array($status, self::TASK_STATUSES, true)) {
            throw new InvalidArgumentException('任务状态非法：' . $status);
        }
        $row = $this->fetchTask($programId, $taskId);
        $ownerValue = $owner === null || trim($owner) === '' ? (string) ($row['owner'] ?? '') : mb_substr(trim($owner), 0, 80);
        $noteValue = trim($note) !== '' ? mb_substr(trim($note), 0, 500) : (string) ($row['note'] ?? '');
        $now = $this->now();
        $title = (string) ($row['title'] ?? ('#' . $taskId));
        $this->transaction(function () use ($programId, $taskId, $status, $ownerValue, $noteValue, $now, $title): void {
            $stmt = $this->pdo->prepare('UPDATE sc_laptop_npi_task SET status=?,owner=?,note=?,updated_at=? WHERE id=? AND program_id=?');
            $stmt->execute([$status, $ownerValue, $noteValue, $now, $taskId, $programId]);
            $this->event($programId, 'task', $taskId, $status, '任务「' . $title . '」状态更新为「' . self::TASK_LABELS[$status] . '」', $ownerValue !== '' ? $ownerValue : '系统');
        });
    }

    public function createTask(int $programId, array $input): int
    {
        $program = $this->fetchProgram($programId);
        $stage = $this->requireStage((string) ($input['stage_code'] ?? ''));
        $this->assertProgramStage($program, $stage);
        $title = $this->requireText($input, 'title', '任务标题');
        $workstream = $this->requireWorkstream((string) ($input['workstream'] ?? ''), '任务');
        $ownerRole = $this->optionalRole((string) ($input['owner_role'] ?? ''));
        $owner = $this->optionalText($input, 'owner', 80);
        $priority = $this->optionalEnum($input, 'priority', self::TASK_PRIORITIES, '任务优先级', 'normal');
        $status = $this->optionalEnum($input, 'status', self::TASK_STATUSES, '任务状态', 'todo');
        $dueDate = $this->dateOrNull($input['due_date'] ?? null, '任务截止日期');
        $description = $this->optionalText($input, 'description', 2000);
        $now = $this->now();
        $taskCode = 'MAN-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
        return $this->transaction(function () use ($programId, $stage, $workstream, $taskCode, $title, $description, $ownerRole, $owner, $priority, $status, $dueDate, $now): int {
            $stmt = $this->pdo->prepare('INSERT INTO sc_laptop_npi_task (program_id,stage_code,workstream,task_code,title,description,owner_role,owner,priority,status,due_date,evidence,note,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
            $stmt->execute([$programId, $stage, $workstream, $taskCode, $title, $description, $ownerRole, $owner, $priority, $status, $dueDate, '', '', $now, $now]);
            $id = (int) $this->pdo->lastInsertId();
            $this->event($programId, 'task', $id, 'created', '任务已创建：' . $title, $owner !== '' ? $owner : '系统');
            return $id;
        });
    }

    public function updateRisk(int $programId, int $riskId, string $status, string $mitigation = '', string $owner = ''): void
    {
        $status = strtolower(trim($status));
        if (!in_array($status, self::RISK_STATUSES, true)) {
            throw new InvalidArgumentException('风险状态非法：' . $status);
        }
        $row = $this->fetchRisk($programId, $riskId);
        $title = (string) ($row['title'] ?? ('#' . $riskId));
        $ownerValue = trim($owner) !== '' ? mb_substr(trim($owner), 0, 80) : (string) ($row['owner'] ?? '');
        $mitigationValue = trim($mitigation) !== '' ? mb_substr(trim($mitigation), 0, 2000) : (string) ($row['mitigation'] ?? '');
        $now = $this->now();
        $this->transaction(function () use ($programId, $riskId, $status, $mitigationValue, $ownerValue, $now, $title): void {
            $stmt = $this->pdo->prepare('UPDATE sc_laptop_npi_risk SET status=?,mitigation=?,owner=?,updated_at=? WHERE id=? AND program_id=?');
            $stmt->execute([$status, $mitigationValue, $ownerValue, $now, $riskId, $programId]);
            $this->event($programId, 'risk', $riskId, $status, '风险「' . $title . '」状态更新为「' . self::RISK_LABELS[$status] . '」', $ownerValue !== '' ? $ownerValue : '系统');
        });
    }

    public function createRisk(int $programId, array $input): int
    {
        $program = $this->fetchProgram($programId);
        $stage = trim((string) ($input['stage_code'] ?? ''));
        if ($stage !== '') {
            $stage = $this->requireStage($stage);
            $this->assertProgramStage($program, $stage);
        }
        $kind = $this->optionalEnum($input, 'kind', self::RISK_KINDS, '风险类型', 'risk');
        $title = $this->requireText($input, 'title', '风险标题');
        $description = $this->optionalText($input, 'description', 2000);
        $workstream = $this->requireWorkstream((string) ($input['workstream'] ?? ''), '风险');
        $probability = $this->rating($input['probability'] ?? 3, '风险概率');
        $impact = $this->rating($input['impact'] ?? 3, '风险影响');
        $severity = strtolower(trim((string) ($input['severity'] ?? '')));
        if ($severity === '') {
            $severity = $this->riskSeverity($probability, $impact);
        } elseif (!in_array($severity, self::RISK_SEVERITIES, true)) {
            throw new InvalidArgumentException('风险等级非法：' . $severity);
        }
        $status = $this->optionalEnum($input, 'status', self::RISK_STATUSES, '风险状态', 'open');
        $owner = $this->optionalText($input, 'owner', 80);
        $mitigation = $this->optionalText($input, 'mitigation', 2000);
        $dueDate = $this->dateOrNull($input['due_date'] ?? null, '风险截止日期');
        $linkedIssueId = $this->optionalPositiveId($input['linked_issue_id'] ?? null);
        $now = $this->now();
        return $this->transaction(function () use ($programId, $stage, $workstream, $kind, $title, $description, $probability, $impact, $severity, $status, $owner, $mitigation, $dueDate, $linkedIssueId, $now): int {
            $stmt = $this->pdo->prepare('INSERT INTO sc_laptop_npi_risk (program_id,stage_code,workstream,kind,title,description,probability,impact,severity,status,owner,mitigation,due_date,linked_issue_id,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
            $stmt->execute([$programId, $stage, $workstream, $kind, $title, $description, $probability, $impact, $severity, $status, $owner, $mitigation, $dueDate, $linkedIssueId, $now, $now]);
            $id = (int) $this->pdo->lastInsertId();
            $this->event($programId, 'risk', $id, 'created', '风险已登记：' . $title . '（' . $severity . '）', $owner !== '' ? $owner : '系统');
            return $id;
        });
    }

    // ------------------------------------------------------------------
    // 内部：模板种入
    // ------------------------------------------------------------------

    /** @param list<string> $stageCodes */
    private function seedProgram(int $programId, string $profile, array $stageCodes, ?string $startDate, string $now): void
    {
        $stageStmt = $this->pdo->prepare('INSERT INTO sc_laptop_npi_stage (program_id,stage_code,seq,name,status,planned_start,planned_end,actual_start,actual_end,gate_decision,gate_reviewer,gate_note,decided_at,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $checkStmt = $this->pdo->prepare('INSERT INTO sc_laptop_npi_check (program_id,stage_code,workstream,check_code,name,description,is_required,status,owner_role,owner,evidence,due_date,verified_at,note,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $taskStmt = $this->pdo->prepare('INSERT INTO sc_laptop_npi_task (program_id,stage_code,workstream,task_code,title,description,owner_role,owner,priority,status,due_date,evidence,note,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');

        $cursor = $startDate !== null ? (int) strtotime($startDate . ' 00:00:00') : 0;
        foreach ($stageCodes as $index => $stageCode) {
            $definition = LaptopNpiTemplates::stage($stageCode);
            $duration = max(1, (int) ($definition['duration_days'] ?? 30));
            $plannedStart = null;
            $plannedEnd = null;
            if ($startDate !== null && $cursor > 0) {
                $plannedStart = date('Y-m-d', $cursor);
                $plannedEnd = date('Y-m-d', $cursor + ($duration - 1) * 86400);
                $cursor += $duration * 86400;
            }
            $stageStmt->execute([
                $programId, $stageCode, $index + 1, (string) ($definition['label'] ?? $stageCode),
                $index === 0 ? 'in_progress' : 'not_started', $plannedStart, $plannedEnd,
                $index === 0 ? $startDate : null, null, '', '', '', null, $now, $now,
            ]);
            foreach (LaptopNpiTemplates::checksFor($profile, $stageCode) as $check) {
                $checkStmt->execute([
                    $programId, $stageCode, (string) ($check['workstream'] ?? ''), (string) ($check['code'] ?? ''),
                    (string) ($check['name'] ?? ''), (string) ($check['description'] ?? ''),
                    !empty($check['required']) ? 1 : 0, 'not_started', (string) ($check['role'] ?? ''), '', '',
                    $plannedEnd, null, '', $now, $now,
                ]);
            }
            foreach (LaptopNpiTemplates::tasksFor($profile, $stageCode) as $task) {
                $offset = (int) ($task['offset_days'] ?? 0);
                $taskDue = $startDate !== null ? date('Y-m-d', (int) strtotime($startDate . ' 00:00:00') + $offset * 86400) : null;
                $taskStmt->execute([
                    $programId, $stageCode, (string) ($task['workstream'] ?? ''), (string) ($task['code'] ?? ''),
                    (string) ($task['title'] ?? ''), '', (string) ($task['role'] ?? ''), '',
                    (string) ($task['priority'] ?? 'normal'), 'todo', $taskDue, '', '', $now, $now,
                ]);
            }
        }
    }

    // ------------------------------------------------------------------
    // 内部：事件 / 查询 / 事务
    // ------------------------------------------------------------------

    private function event(int $programId, string $entityType, int $entityId, string $action, string $message, string $actor = ''): void
    {
        $stmt = $this->pdo->prepare('INSERT INTO sc_laptop_npi_event (program_id,entity_type,entity_id,action,actor,message,created_at) VALUES (?,?,?,?,?,?,?)');
        $stmt->execute([
            max(0, $programId),
            mb_substr($entityType, 0, 16),
            max(0, $entityId),
            mb_substr($action, 0, 32),
            mb_substr($actor, 0, 80),
            mb_substr($message, 0, 500),
            $this->now(),
        ]);
    }

    /** @return array<string,mixed> */
    private function fetchProgram(int $programId): array
    {
        if ($programId < 1) {
            throw new InvalidArgumentException('NPI 项目 ID 非法');
        }
        $stmt = $this->pdo->prepare('SELECT * FROM sc_laptop_npi_program WHERE id=? LIMIT 1');
        $stmt->execute([$programId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            throw new RuntimeException('NPI 项目不存在：' . $programId);
        }
        return $row;
    }

    /** @return array<string,mixed> */
    private function fetchStageRow(int $programId, string $stage): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_laptop_npi_stage WHERE program_id=? AND stage_code=? LIMIT 1');
        $stmt->execute([$programId, $stage]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            throw new RuntimeException('NPI 阶段不存在：' . $stage);
        }
        return $row;
    }

    /** @return array<string,mixed> */
    private function fetchCheck(int $programId, int $checkId): array
    {
        if ($programId < 1) {
            throw new InvalidArgumentException('NPI 项目 ID 非法');
        }
        if ($checkId < 1) {
            throw new InvalidArgumentException('检查项 ID 非法');
        }
        $stmt = $this->pdo->prepare('SELECT * FROM sc_laptop_npi_check WHERE id=? AND program_id=? LIMIT 1');
        $stmt->execute([$checkId, $programId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            throw new RuntimeException('检查项不存在：' . $checkId);
        }
        return $row;
    }

    /** @return array<string,mixed> */
    private function fetchTask(int $programId, int $taskId): array
    {
        if ($programId < 1) {
            throw new InvalidArgumentException('NPI 项目 ID 非法');
        }
        if ($taskId < 1) {
            throw new InvalidArgumentException('任务 ID 非法');
        }
        $stmt = $this->pdo->prepare('SELECT * FROM sc_laptop_npi_task WHERE id=? AND program_id=? LIMIT 1');
        $stmt->execute([$taskId, $programId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            throw new RuntimeException('任务不存在：' . $taskId);
        }
        return $row;
    }

    /** @return array<string,mixed> */
    private function fetchRisk(int $programId, int $riskId): array
    {
        if ($programId < 1) {
            throw new InvalidArgumentException('NPI 项目 ID 非法');
        }
        if ($riskId < 1) {
            throw new InvalidArgumentException('风险 ID 非法');
        }
        $stmt = $this->pdo->prepare('SELECT * FROM sc_laptop_npi_risk WHERE id=? AND program_id=? LIMIT 1');
        $stmt->execute([$riskId, $programId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            throw new RuntimeException('风险不存在：' . $riskId);
        }
        return $row;
    }

    private function nextUnapprovedStage(int $programId, int $afterSeq): ?string
    {
        $stmt = $this->pdo->prepare('SELECT stage_code,status FROM sc_laptop_npi_stage WHERE program_id=? AND seq>? ORDER BY seq ASC LIMIT 100');
        $stmt->execute([$programId, $afterSeq]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            if ((string) ($row['status'] ?? '') !== 'approved') {
                return (string) $row['stage_code'];
            }
        }
        return null;
    }

    /** @param array<string,mixed> $program */
    private function assertProgramStage(array $program, string $stage): void
    {
        $stages = (array) (LaptopNpiTemplates::lifecycle((string) ($program['lifecycle_model'] ?? 'global_npi'))['stages'] ?? []);
        if (!in_array($stage, array_map('strval', $stages), true)) {
            throw new InvalidArgumentException('阶段不属于该 NPI 项目生命周期：' . $stage);
        }
    }

    /** @return array<string,mixed> */
    private function aggregate(string $sql, array $args = []): array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($args);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? [] : $row;
    }

    /** @return array<string,int> */
    private function countsBy(string $sql, array $args = []): array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($args);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[(string) ($row['k'] ?? '')] = (int) ($row['n'] ?? 0);
        }
        return $out;
    }

    private function transaction(callable $work): mixed
    {
        $owns = !$this->pdo->inTransaction();
        if ($owns) {
            $this->pdo->beginTransaction();
        }
        try {
            $result = $work();
            if ($owns && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }
            return $result;
        } catch (Throwable $e) {
            if ($owns && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    // ------------------------------------------------------------------
    // 内部：输入校验与格式化
    // ------------------------------------------------------------------

    private function programNumber(): string
    {
        return 'LNP-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
    }

    private function now(): string
    {
        return date('Y-m-d H:i:s');
    }

    private function jsonEncode(array $value): string
    {
        $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return is_string($json) ? $json : '{}';
    }

    /** @param array<mixed> $fallback @return list<string> */
    private function normalizeMarkets(mixed $value, array $fallback): array
    {
        $markets = [];
        if (is_array($value)) {
            $markets = $value;
        } elseif (is_string($value) && trim($value) !== '') {
            $markets = preg_split('/[,，\s]+/', $value) ?: [];
        }
        $markets = array_map(static fn ($market): string => strtoupper(trim((string) $market)), $markets);
        $markets = array_values(array_filter($markets, static fn (string $market): bool => $market !== ''));
        if ($markets === []) {
            $markets = array_map(static fn ($market): string => strtoupper(trim((string) $market)), $fallback);
        }
        $allowed = array_keys(LaptopNpiTemplates::COMPLIANCE);
        $allowed[] = 'GLOBAL';
        $out = [];
        foreach ($markets as $market) {
            if (!in_array($market, $allowed, true)) {
                throw new InvalidArgumentException('目标市场代码非法：' . $market);
            }
            if (!in_array($market, $out, true)) {
                $out[] = $market;
            }
        }
        return $out;
    }

    private function currency(mixed $value): string
    {
        $currency = strtoupper(trim((string) $value));
        if ($currency === '') {
            return 'CNY';
        }
        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new InvalidArgumentException('币种需为 3 位字母代码：' . $currency);
        }
        return $currency;
    }

    /**
     * 风险等级矩阵：probability × impact（1-5）→ low/medium/high/critical。
     */
    private function riskSeverity(int $probability, int $impact): string
    {
        $score = $probability * $impact;
        if ($score >= 16) {
            return 'critical';
        }
        if ($score >= 9) {
            return 'high';
        }
        if ($score >= 4) {
            return 'medium';
        }
        return 'low';
    }

    private function rating(mixed $value, string $label): int
    {
        if (!is_numeric($value)) {
            throw new InvalidArgumentException($label . '必须为 1-5 的数字');
        }
        $rating = (int) round((float) $value);
        if ($rating < 1 || $rating > 5) {
            throw new InvalidArgumentException($label . '必须在 1-5 之间');
        }
        return $rating;
    }

    private function requireText(array $input, string $key, string $label): string
    {
        $value = trim((string) ($input[$key] ?? ''));
        if ($value === '') {
            throw new InvalidArgumentException($label . '不能为空');
        }
        return $value;
    }

    private function optionalText(array $input, string $key, int $limit = 0): string
    {
        $value = trim((string) ($input[$key] ?? ''));
        return $limit > 0 ? mb_substr($value, 0, $limit) : $value;
    }

    /** @param list<string> $allowed */
    private function optionalEnum(array $input, string $key, array $allowed, string $label, string $default): string
    {
        $raw = trim((string) ($input[$key] ?? ''));
        if ($raw === '') {
            return $default;
        }
        $value = strtolower($raw);
        if (!in_array($value, $allowed, true)) {
            throw new InvalidArgumentException($label . '非法：' . $raw);
        }
        return $value;
    }

    private function requireWorkstream(string $workstream, string $label = '工作流'): string
    {
        $value = strtolower(trim($workstream));
        if ($value === '') {
            throw new InvalidArgumentException($label . '工作流不能为空');
        }
        if (!isset(LaptopNpiTemplates::WORKSTREAMS[$value])) {
            throw new InvalidArgumentException($label . '工作流非法：' . $workstream);
        }
        return $value;
    }

    private function optionalRole(string $role): string
    {
        $value = strtolower(trim($role));
        if ($value === '') {
            return '';
        }
        if (!isset(LaptopNpiTemplates::ROLES[$value])) {
            throw new InvalidArgumentException('角色非法：' . $role);
        }
        return $value;
    }

    private function requireStage(string $stage): string
    {
        $value = strtolower(trim($stage));
        if ($value === '') {
            throw new InvalidArgumentException('阶段不能为空');
        }
        if (!isset(LaptopNpiTemplates::STAGES[$value])) {
            throw new InvalidArgumentException('阶段非法：' . $stage);
        }
        return $value;
    }

    private function dateOrNull(mixed $value, string $label): ?string
    {
        if ($value === null) {
            return null;
        }
        $text = trim((string) $value);
        if ($text === '') {
            return null;
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $text, $m) !== 1 || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            throw new InvalidArgumentException($label . '需为 Y-m-d 格式：' . $text);
        }
        return $text;
    }

    private function nonNegativeInt(mixed $value, string $label): int
    {
        if ($value === null || $value === '') {
            return 0;
        }
        if (!is_numeric($value)) {
            throw new InvalidArgumentException($label . '必须为非负整数');
        }
        $number = (float) $value;
        if ($number < 0) {
            throw new InvalidArgumentException($label . '不能为负数');
        }
        return (int) round($number);
    }

    private function optionalPositiveId(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_numeric($value)) {
            throw new InvalidArgumentException('关联 ID 非法');
        }
        $id = (int) $value;
        if ($id < 0) {
            throw new InvalidArgumentException('关联 ID 非法');
        }
        return $id > 0 ? $id : null;
    }
}
