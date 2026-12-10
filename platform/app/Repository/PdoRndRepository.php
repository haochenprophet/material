<?php
declare(strict_types=1);

/**
 * 研发管理领域仓储（MySQL / SQLite 兼容）。
 *
 * 对应迁移 `database/127_rnd_management.sql`：项目、需求、缺陷、迭代、发布、
 * 阶段门评审、研发事件。所有读写均使用预处理语句；写操作同步追加
 * `sc_rnd_event` 时间线；非法输入抛 InvalidArgumentException（中文），
 * 目标记录不存在抛 RuntimeException。
 *
 * 状态迁移表与 `RndDeliveryEngine`（docs/RND-MANAGEMENT-SYSTEM.md 第 4.1 节）
 * 保持一致；此处内置私有常量，不依赖引擎文件。
 */
final class PdoRndRepository
{
    private const STAGES = ['concept', 'plan', 'development', 'validation', 'launch'];

    private const PROJECT_TYPES = ['npi', 'ipd', 'platform', 'prestudy'];
    private const PROJECT_STATUSES = ['active', 'paused', 'closed'];

    private const REQ_STATUSES = ['draft', 'review', 'approved', 'in_dev', 'verified', 'released', 'rejected'];
    private const REQ_TRANSITIONS = [
        'draft' => ['review'],
        'review' => ['approved', 'rejected'],
        'approved' => ['in_dev', 'rejected'],
        'in_dev' => ['verified'],
        'verified' => ['released'],
        'released' => [],
        'rejected' => ['review'],
    ];

    private const DEFECT_STATUSES = ['open', 'triage', 'fixing', 'verifying', 'closed', 'rejected', 'reopened'];
    private const DEFECT_TRANSITIONS = [
        'open' => ['triage', 'rejected'],
        'triage' => ['fixing', 'rejected'],
        'fixing' => ['verifying'],
        'verifying' => ['closed', 'reopened'],
        'reopened' => ['triage', 'fixing'],
        'closed' => [],
        'rejected' => [],
    ];

    private const ITERATION_STATUSES = ['planned', 'active', 'closed', 'cancelled'];
    private const ITERATION_TRANSITIONS = [
        'planned' => ['active', 'cancelled'],
        'active' => ['closed'],
        'closed' => [],
        'cancelled' => [],
    ];

    private const RELEASE_STATUSES = ['draft', 'testing', 'approved', 'released', 'cancelled'];
    private const RELEASE_TRANSITIONS = [
        'draft' => ['testing', 'cancelled'],
        'testing' => ['approved', 'cancelled'],
        'approved' => ['released'],
        'released' => [],
        'cancelled' => [],
    ];

    private const SEVERITIES = ['blocker', 'critical', 'major', 'minor'];
    private const PRIORITIES = ['p0', 'p1', 'p2', 'p3'];
    private const GATE_DECISIONS = ['approved', 'rejected', 'pending'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    // ------------------------------------------------------------------
    // 项目
    // ------------------------------------------------------------------

    public function createProject(array $input): int
    {
        $name = $this->requireText($input, 'name', '项目名称');
        $projectType = $this->requireEnum($input, 'project_type', self::PROJECT_TYPES, '项目类型');
        $stage = $this->optionalEnum($input, 'stage', self::STAGES, '项目阶段', 'concept');
        $status = $this->optionalEnum($input, 'status', self::PROJECT_STATUSES, '项目状态', 'active');
        $owner = $this->optionalText($input, 'owner', 80);
        $startDate = $this->dateOrNull($input['start_date'] ?? null, '开始日期');
        $targetDate = $this->dateOrNull($input['target_date'] ?? null, '目标日期');
        if ($startDate !== null && $targetDate !== null && $targetDate < $startDate) {
            throw new InvalidArgumentException('目标日期不得早于开始日期');
        }
        $budget = $this->nonNegativeInt($input['budget_cents'] ?? 0, '项目预算');
        $spent = $this->nonNegativeInt($input['spent_cents'] ?? 0, '项目已用预算');
        $now = $this->now();

        $stmt = $this->pdo->prepare('INSERT INTO sc_rnd_project (project_no,name,project_type,stage,status,owner,start_date,target_date,budget_cents,spent_cents,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
        $stmt->execute([$this->number('RDP'), $name, $projectType, $stage, $status, $owner, $startDate, $targetDate, $budget, $spent, $now, $now]);
        $id = (int) $this->pdo->lastInsertId();
        $this->event($id, 'project', $id, 'created', '项目已创建：' . $name, $owner);
        return $id;
    }

    /** @return array<int,array<string,mixed>> */
    public function projects(): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_rnd_project ORDER BY id DESC LIMIT 300');
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<string,mixed>|null */
    public function findProject(int $id): ?array
    {
        if ($id < 1) {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT * FROM sc_rnd_project WHERE id=? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    // ------------------------------------------------------------------
    // 需求
    // ------------------------------------------------------------------

    public function createRequirement(array $input): int
    {
        $projectId = $this->projectId($input);
        $this->assertProjectExists($projectId);
        $title = $this->requireText($input, 'title', '需求标题');
        $priority = $this->optionalEnum($input, 'priority', self::PRIORITIES, '需求优先级', 'p2');
        $status = $this->optionalEnum($input, 'status', self::REQ_STATUSES, '需求状态', 'draft');
        $estimate = $this->nonNegativeFloat($input['estimate_points'] ?? 0, '需求估算点');
        $iterationId = $this->optionalId($input['iteration_id'] ?? null);
        $releaseId = $this->optionalId($input['release_id'] ?? null);
        $this->assertReferenceInProject('sc_rnd_iteration', $iterationId, $projectId, '迭代');
        $this->assertReferenceInProject('sc_rnd_release', $releaseId, $projectId, '发布');
        $dueDate = $this->dateOrNull($input['due_date'] ?? null, '需求截止日期');
        $now = $this->now();

        $stmt = $this->pdo->prepare('INSERT INTO sc_rnd_requirement (req_no,project_id,title,description,priority,status,owner,acceptance_criteria,estimate_points,iteration_id,release_id,due_date,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $stmt->execute([
            $this->number('REQ'), $projectId, $title, $this->text($input, 'description'), $priority, $status,
            $this->optionalText($input, 'owner', 80), $this->text($input, 'acceptance_criteria'), $estimate,
            $iterationId, $releaseId, $dueDate, $now, $now,
        ]);
        $id = (int) $this->pdo->lastInsertId();
        $this->event($projectId, 'requirement', $id, 'created', '需求已创建：' . $title);
        return $id;
    }

    /** @return array<int,array<string,mixed>> */
    public function requirements(?int $projectId = null, string $status = ''): array
    {
        $where = [];
        $args = [];
        if ($projectId !== null && $projectId > 0) {
            $where[] = 'project_id=?';
            $args[] = $projectId;
        }
        if ($status !== '') {
            $where[] = 'status=?';
            $args[] = $status;
        }
        $sql = 'SELECT * FROM sc_rnd_requirement' . ($where === [] ? '' : ' WHERE ' . implode(' AND ', $where)) . ' ORDER BY id DESC LIMIT 300';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($args);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function transitionRequirement(int $id, string $to, ?int $actorUserId = null, string $note = ''): void
    {
        $this->applyTransition('sc_rnd_requirement', 'requirement', '需求', self::REQ_TRANSITIONS, self::REQ_STATUSES, $id, $to, $actorUserId, $note, 'project_id', 'req_no');
    }

    // ------------------------------------------------------------------
    // 缺陷
    // ------------------------------------------------------------------

    public function createDefect(array $input): int
    {
        $projectId = $this->projectId($input);
        $this->assertProjectExists($projectId);
        $title = $this->requireText($input, 'title', '缺陷标题');
        $severity = $this->optionalEnum($input, 'severity', self::SEVERITIES, '缺陷严重级', 'major');
        $status = $this->optionalEnum($input, 'status', self::DEFECT_STATUSES, '缺陷状态', 'open');
        $requirementId = $this->optionalId($input['requirement_id'] ?? null);
        $this->assertReferenceInProject('sc_rnd_requirement', $requirementId, $projectId, '需求');
        $now = $this->now();

        $stmt = $this->pdo->prepare('INSERT INTO sc_rnd_defect (defect_no,project_id,requirement_id,title,description,severity,status,owner,found_in_release,root_cause,resolved_in_release,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $stmt->execute([
            $this->number('DEF'), $projectId, $requirementId, $title, $this->text($input, 'description'), $severity, $status,
            $this->optionalText($input, 'owner', 80), $this->optionalText($input, 'found_in_release', 40),
            $this->text($input, 'root_cause'), $this->nullableText($input, 'resolved_in_release', 40), $now, $now,
        ]);
        $id = (int) $this->pdo->lastInsertId();
        $this->event($projectId, 'defect', $id, 'created', '缺陷已创建：' . $title);
        return $id;
    }

    /** @return array<int,array<string,mixed>> */
    public function defects(?int $projectId = null, string $status = ''): array
    {
        $where = [];
        $args = [];
        if ($projectId !== null && $projectId > 0) {
            $where[] = 'project_id=?';
            $args[] = $projectId;
        }
        if ($status !== '') {
            $where[] = 'status=?';
            $args[] = $status;
        }
        $sql = 'SELECT * FROM sc_rnd_defect' . ($where === [] ? '' : ' WHERE ' . implode(' AND ', $where)) . ' ORDER BY id DESC LIMIT 300';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($args);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function transitionDefect(int $id, string $to, ?int $actorUserId = null, string $note = ''): void
    {
        $this->applyTransition('sc_rnd_defect', 'defect', '缺陷', self::DEFECT_TRANSITIONS, self::DEFECT_STATUSES, $id, $to, $actorUserId, $note, 'project_id', 'defect_no');
    }

    // ------------------------------------------------------------------
    // 迭代
    // ------------------------------------------------------------------

    public function createIteration(array $input): int
    {
        $projectId = $this->projectId($input);
        $this->assertProjectExists($projectId);
        $name = $this->requireText($input, 'name', '迭代名称');
        $status = $this->optionalEnum($input, 'status', self::ITERATION_STATUSES, '迭代状态', 'planned');
        $capacity = $this->nonNegativeFloat($input['capacity_points'] ?? 0, '迭代容量');
        $planned = $this->nonNegativeFloat($input['planned_points'] ?? 0, '迭代计划点');
        $startDate = $this->dateOrNull($input['start_date'] ?? null, '迭代开始日期');
        $endDate = $this->dateOrNull($input['end_date'] ?? null, '迭代结束日期');
        if ($startDate !== null && $endDate !== null && $endDate < $startDate) {
            throw new InvalidArgumentException('迭代结束日期不得早于开始日期');
        }
        $now = $this->now();

        $stmt = $this->pdo->prepare('INSERT INTO sc_rnd_iteration (iteration_no,project_id,name,goal,status,capacity_points,planned_points,start_date,end_date,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
        $stmt->execute([$this->number('ITR'), $projectId, $name, $this->text($input, 'goal'), $status, $capacity, $planned, $startDate, $endDate, $now, $now]);
        $id = (int) $this->pdo->lastInsertId();
        $this->event($projectId, 'iteration', $id, 'created', '迭代已创建：' . $name);
        return $id;
    }

    /** @return array<int,array<string,mixed>> */
    public function iterations(?int $projectId = null): array
    {
        $sql = 'SELECT * FROM sc_rnd_iteration';
        $args = [];
        if ($projectId !== null && $projectId > 0) {
            $sql .= ' WHERE project_id=?';
            $args[] = $projectId;
        }
        $stmt = $this->pdo->prepare($sql . ' ORDER BY id DESC LIMIT 300');
        $stmt->execute($args);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function transitionIteration(int $id, string $to): void
    {
        $this->applyTransition('sc_rnd_iteration', 'iteration', '迭代', self::ITERATION_TRANSITIONS, self::ITERATION_STATUSES, $id, $to, null, '', 'project_id', 'iteration_no');
    }

    // ------------------------------------------------------------------
    // 发布
    // ------------------------------------------------------------------

    public function createRelease(array $input): int
    {
        $projectId = $this->projectId($input);
        $this->assertProjectExists($projectId);
        $version = $this->requireText($input, 'version', '发布版本');
        $gate = $this->optionalEnum($input, 'gate', self::STAGES, '发布阶段门', 'validation');
        $status = $this->optionalEnum($input, 'status', self::RELEASE_STATUSES, '发布状态', 'draft');
        $plannedDate = $this->dateOrNull($input['planned_date'] ?? null, '发布计划日期');
        $name = $this->optionalText($input, 'name', 160);
        $now = $this->now();

        $stmt = $this->pdo->prepare('INSERT INTO sc_rnd_release (release_no,project_id,version,name,status,gate,planned_date,released_at,notes,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
        $stmt->execute([$this->number('REL'), $projectId, $version, $name, $status, $gate, $plannedDate, null, $this->text($input, 'notes'), $now, $now]);
        $id = (int) $this->pdo->lastInsertId();
        $this->event($projectId, 'release', $id, 'created', '发布已创建：' . trim($version . ' ' . $name));
        return $id;
    }

    /** @return array<int,array<string,mixed>> */
    public function releases(?int $projectId = null): array
    {
        $sql = 'SELECT * FROM sc_rnd_release';
        $args = [];
        if ($projectId !== null && $projectId > 0) {
            $sql .= ' WHERE project_id=?';
            $args[] = $projectId;
        }
        $stmt = $this->pdo->prepare($sql . ' ORDER BY id DESC LIMIT 300');
        $stmt->execute($args);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function transitionRelease(int $id, string $to): void
    {
        $target = strtolower(trim($to));
        $extra = $target === 'released' ? ['released_at' => $this->now()] : [];
        $this->applyTransition('sc_rnd_release', 'release', '发布', self::RELEASE_TRANSITIONS, self::RELEASE_STATUSES, $id, $target, null, '', 'project_id', 'release_no', $extra);
    }

    // ------------------------------------------------------------------
    // 阶段门评审
    // ------------------------------------------------------------------

    public function reviewGate(int $projectId, string $gate, string $decision, string $reviewer, string $note = ''): int
    {
        if ($projectId < 1) {
            throw new InvalidArgumentException('项目 ID 非法');
        }
        $this->assertProjectExists($projectId);
        $gateKey = strtolower(trim($gate));
        if (!in_array($gateKey, self::STAGES, true)) {
            throw new InvalidArgumentException('阶段门非法：' . $gate);
        }
        $decisionKey = strtolower(trim($decision));
        if (!in_array($decisionKey, self::GATE_DECISIONS, true)) {
            throw new InvalidArgumentException('评审结论非法：' . $decision);
        }
        $reviewer = mb_substr(trim($reviewer), 0, 80);
        $note = mb_substr(trim($note), 0, 500);
        $now = $this->now();
        $decidedAt = $decisionKey === 'pending' ? null : $now;

        $find = $this->pdo->prepare('SELECT id FROM sc_rnd_gate_review WHERE project_id=? AND gate=? LIMIT 1');
        $find->execute([$projectId, $gateKey]);
        $id = (int) ($find->fetchColumn() ?: 0);
        if ($id > 0) {
            $update = $this->pdo->prepare('UPDATE sc_rnd_gate_review SET status=?,reviewer=?,decision_note=?,decided_at=? WHERE id=?');
            $update->execute([$decisionKey, $reviewer, $note, $decidedAt, $id]);
        } else {
            $insert = $this->pdo->prepare('INSERT INTO sc_rnd_gate_review (project_id,gate,status,reviewer,decision_note,decided_at,created_at) VALUES (?,?,?,?,?,?,?)');
            $insert->execute([$projectId, $gateKey, $decisionKey, $reviewer, $note, $decidedAt, $now]);
            $id = (int) $this->pdo->lastInsertId();
        }
        $this->event($projectId, 'gate', $id, $decisionKey, '阶段门「' . $this->label($gateKey) . '」评审结论：' . $this->decisionLabel($decisionKey), $reviewer);
        return $id;
    }

    /** @return array<int,array<string,mixed>> */
    public function gateReviews(int $projectId): array
    {
        if ($projectId < 1) {
            return [];
        }
        $stmt = $this->pdo->prepare('SELECT * FROM sc_rnd_gate_review WHERE project_id=? ORDER BY id DESC LIMIT 300');
        $stmt->execute([$projectId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    // ------------------------------------------------------------------
    // 事件与度量
    // ------------------------------------------------------------------

    /** @return array<int,array<string,mixed>> */
    public function events(?int $projectId = null, int $limit = 50): array
    {
        $limit = max(1, min(300, $limit));
        $sql = 'SELECT * FROM sc_rnd_event';
        $args = [];
        if ($projectId !== null && $projectId > 0) {
            $sql .= ' WHERE project_id=?';
            $args[] = $projectId;
        }
        $stmt = $this->pdo->prepare($sql . ' ORDER BY created_at DESC, id DESC LIMIT ?');
        $index = 1;
        foreach ($args as $arg) {
            $stmt->bindValue($index++, $arg, PDO::PARAM_INT);
        }
        $stmt->bindValue($index, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * 研发度量汇总（与 RndDeliveryEngine::metrics() 对齐的计数键与口径）。
     *
     * @return array{projects:int,active_projects:int,requirements:int,released_requirements:int,open_defects:int,blocker_defects:int,critical_defects:int,wip:int,release_total:int,release_ready:int,overdue_requirements:int}
     */
    public function summary(): array
    {
        $now = date('Y-m-d H:i:s');
        $project = $this->aggregate('SELECT COUNT(*) AS total, COALESCE(SUM(CASE WHEN status=? THEN 1 ELSE 0 END),0) AS active FROM sc_rnd_project', ['active']);
        $requirement = $this->aggregate(
            'SELECT COUNT(*) AS total, COALESCE(SUM(CASE WHEN status=? THEN 1 ELSE 0 END),0) AS released, COALESCE(SUM(CASE WHEN status=? THEN 1 ELSE 0 END),0) AS wip, COALESCE(SUM(CASE WHEN status NOT IN (?,?,?) AND due_date IS NOT NULL AND due_date<? THEN 1 ELSE 0 END),0) AS overdue FROM sc_rnd_requirement',
            ['released', 'in_dev', 'verified', 'released', 'rejected', $now]
        );
        $defect = $this->aggregate(
            'SELECT COALESCE(SUM(CASE WHEN status NOT IN (?,?) THEN 1 ELSE 0 END),0) AS open_total, COALESCE(SUM(CASE WHEN severity=? AND status NOT IN (?,?) THEN 1 ELSE 0 END),0) AS blocker_total, COALESCE(SUM(CASE WHEN severity=? AND status NOT IN (?,?) THEN 1 ELSE 0 END),0) AS critical_total, COALESCE(SUM(CASE WHEN status IN (?,?) THEN 1 ELSE 0 END),0) AS wip_total FROM sc_rnd_defect',
            ['closed', 'rejected', 'blocker', 'closed', 'rejected', 'critical', 'closed', 'rejected', 'triage', 'fixing']
        );
        // 发布就绪度与引擎一致：发布内需求均已验证/发布、无关联 blocker/critical 未关闭缺陷、发布阶段门评审已通过。
        $release = $this->aggregate(
            'SELECT COUNT(*) AS total, COALESCE(SUM(CASE WHEN NOT EXISTS (SELECT 1 FROM sc_rnd_requirement q WHERE q.release_id=r.id AND q.status NOT IN (?,?)) AND NOT EXISTS (SELECT 1 FROM sc_rnd_defect f WHERE f.project_id=r.project_id AND f.severity IN (?,?) AND f.status NOT IN (?,?) AND (f.requirement_id IN (SELECT q2.id FROM sc_rnd_requirement q2 WHERE q2.release_id=r.id) OR (f.found_in_release<>? AND f.found_in_release=r.version))) AND EXISTS (SELECT 1 FROM sc_rnd_gate_review g WHERE g.project_id=r.project_id AND g.gate=r.gate AND g.status=?) THEN 1 ELSE 0 END),0) AS ready FROM sc_rnd_release r',
            ['verified', 'released', 'blocker', 'critical', 'closed', 'rejected', '', 'approved']
        );

        return [
            'projects' => (int) ($project['total'] ?? 0),
            'active_projects' => (int) ($project['active'] ?? 0),
            'requirements' => (int) ($requirement['total'] ?? 0),
            'released_requirements' => (int) ($requirement['released'] ?? 0),
            'open_defects' => (int) ($defect['open_total'] ?? 0),
            'blocker_defects' => (int) ($defect['blocker_total'] ?? 0),
            'critical_defects' => (int) ($defect['critical_total'] ?? 0),
            'wip' => (int) ($requirement['wip'] ?? 0) + (int) ($defect['wip_total'] ?? 0),
            'release_total' => (int) ($release['total'] ?? 0),
            'release_ready' => (int) ($release['ready'] ?? 0),
            'overdue_requirements' => (int) ($requirement['overdue'] ?? 0),
        ];
    }

    // ------------------------------------------------------------------
    // 内部：状态迁移 / 事件 / 校验
    // ------------------------------------------------------------------

    /**
     * 通用状态迁移：校验目标状态与迁移表，更新后写事件。
     *
     * @param array<string,list<string>> $transitions
     * @param list<string> $statuses
     * @param array<string,string|null> $extra
     */
    private function applyTransition(string $table, string $entityType, string $entityLabel, array $transitions, array $statuses, int $id, string $to, ?int $actorUserId, string $note, string $projectColumn, string $noColumn, array $extra = []): void
    {
        $target = strtolower(trim($to));
        $row = $this->fetchRow($table, $id, $entityLabel);
        if (!in_array($target, $statuses, true)) {
            throw new InvalidArgumentException($entityLabel . '目标状态非法：' . $target);
        }
        $from = (string) ($row['status'] ?? '');
        if (!isset($transitions[$from]) || !in_array($target, $transitions[$from], true)) {
            throw new InvalidArgumentException($entityLabel . '状态迁移非法：' . $this->label($from) . ' → ' . $this->label($target));
        }
        $now = $this->now();
        $sets = 'status=?,updated_at=?';
        $args = [$target, $now];
        foreach ($extra as $column => $value) {
            $sets .= ',' . $column . '=?';
            $args[] = $value;
        }
        $args[] = $id;
        $stmt = $this->pdo->prepare('UPDATE ' . $table . ' SET ' . $sets . ' WHERE id=?');
        $stmt->execute($args);

        $projectId = (int) ($row[$projectColumn] ?? 0);
        $number = (string) ($row[$noColumn] ?? ('#' . $id));
        $message = $entityLabel . ' ' . $number . ' 状态由「' . $this->label($from) . '」变更为「' . $this->label($target) . '」';
        $note = trim($note);
        if ($note !== '') {
            $message .= '；备注：' . $note;
        }
        $this->event($projectId, $entityType, $id, $target, $message, $this->actor($actorUserId));
    }

    /** @param array<string,mixed> $row */
    private function event(int $projectId, string $entityType, int $entityId, string $action, string $message, string $actor = ''): void
    {
        $stmt = $this->pdo->prepare('INSERT INTO sc_rnd_event (project_id,entity_type,entity_id,actor,action,message,created_at) VALUES (?,?,?,?,?,?,?)');
        $stmt->execute([
            max(0, $projectId),
            mb_substr($entityType, 0, 16),
            max(0, $entityId),
            mb_substr($actor, 0, 80),
            mb_substr($action, 0, 32),
            mb_substr($message, 0, 500),
            $this->now(),
        ]);
    }

    /** @return array<string,mixed> */
    private function fetchRow(string $table, int $id, string $entityLabel): array
    {
        if ($id < 1) {
            throw new InvalidArgumentException($entityLabel . ' ID 非法');
        }
        $stmt = $this->pdo->prepare('SELECT * FROM ' . $table . ' WHERE id=? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            throw new RuntimeException($entityLabel . '不存在：' . $id);
        }
        return $row;
    }

    /** @return array<string,mixed> */
    private function aggregate(string $sql, array $args = []): array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($args);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? [] : $row;
    }

    private function assertProjectExists(int $projectId): void
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM sc_rnd_project WHERE id=? LIMIT 1');
        $stmt->execute([$projectId]);
        if ($stmt->fetchColumn() === false) {
            throw new RuntimeException('项目不存在：' . $projectId);
        }
    }

    private function projectId(array $input): int
    {
        $projectId = (int) ($input['project_id'] ?? 0);
        if ($projectId < 1) {
            throw new InvalidArgumentException('项目 ID 非法');
        }
        return $projectId;
    }

    private function requireText(array $input, string $key, string $label): string
    {
        $value = trim((string) ($input[$key] ?? ''));
        if ($value === '') {
            throw new InvalidArgumentException($label . '不能为空');
        }
        return $value;
    }

    private function text(array $input, string $key): string
    {
        $value = trim((string) ($input[$key] ?? ''));
        if (RichText::isRich($value)) { $value = RichText::sanitize($value, 8000); }
        return $value;
    }

    private function optionalText(array $input, string $key, int $limit = 0): string
    {
        $value = trim((string) ($input[$key] ?? ''));
        return $limit > 0 ? mb_substr($value, 0, $limit) : $value;
    }

    private function nullableText(array $input, string $key, int $limit = 0): ?string
    {
        $value = $this->optionalText($input, $key, $limit);
        return $value === '' ? null : $value;
    }

    /** @param list<string> $allowed */
    private function requireEnum(array $input, string $key, array $allowed, string $label): string
    {
        $raw = trim((string) ($input[$key] ?? ''));
        if ($raw === '') {
            throw new InvalidArgumentException($label . '不能为空');
        }
        $value = strtolower($raw);
        if (!in_array($value, $allowed, true)) {
            throw new InvalidArgumentException($label . '非法：' . $raw);
        }
        return $value;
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

    private function nonNegativeFloat(mixed $value, string $label): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }
        if (!is_numeric($value)) {
            throw new InvalidArgumentException($label . '必须为非负数字');
        }
        $number = (float) $value;
        if ($number < 0) {
            throw new InvalidArgumentException($label . '不能为负数');
        }
        return round($number, 1);
    }

    private function optionalId(mixed $value): ?int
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

    private function actor(?int $actorUserId): string
    {
        return $actorUserId !== null && $actorUserId > 0 ? (string) $actorUserId : '系统';
    }

    /**
     * 校验可选引用存在且属于同一项目，避免孤儿/跨项目脏数据让引擎整域回退。
     * 表名只接受固定白名单，值全部走绑定参数。
     */
    private function assertReferenceInProject(string $table, ?int $id, int $projectId, string $label): void
    {
        if ($id === null || $id < 1) {
            return;
        }
        if (!in_array($table, ['sc_rnd_requirement', 'sc_rnd_iteration', 'sc_rnd_release'], true)) {
            throw new InvalidArgumentException('关联类型非法');
        }
        $stmt = $this->pdo->prepare('SELECT project_id FROM ' . $table . ' WHERE id=? LIMIT 1');
        $stmt->execute([$id]);
        $rowProjectId = $stmt->fetchColumn();
        if ($rowProjectId === false) {
            throw new RuntimeException($label . '不存在');
        }
        if ((int) $rowProjectId !== $projectId) {
            throw new RuntimeException($label . '不属于该项目');
        }
    }

    private function number(string $prefix): string
    {
        return $prefix . '-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
    }

    private function now(): string
    {
        return date('Y-m-d H:i:s');
    }

    private function label(string $value): string
    {
        return [
            'draft' => '草稿',
            'review' => '评审中',
            'approved' => '已批准',
            'in_dev' => '开发中',
            'verified' => '已验证',
            'released' => '已发布',
            'rejected' => '已拒绝',
            'open' => '待处理',
            'triage' => '分诊中',
            'fixing' => '修复中',
            'verifying' => '验证中',
            'closed' => '已关闭',
            'reopened' => '已重开',
            'planned' => '已计划',
            'active' => '进行中',
            'cancelled' => '已取消',
            'testing' => '测试中',
            'pending' => '待定',
            'paused' => '已暂停',
            'concept' => '概念',
            'plan' => '计划',
            'development' => '开发',
            'validation' => '验证',
            'launch' => '发布',
        ][$value] ?? $value;
    }

    private function decisionLabel(string $decision): string
    {
        return [
            'approved' => '通过',
            'rejected' => '驳回',
            'pending' => '待定',
        ][$decision] ?? $decision;
    }
}
