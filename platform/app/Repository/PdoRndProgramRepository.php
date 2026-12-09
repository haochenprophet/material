<?php
declare(strict_types=1);

/**
 * 企业级研发管理系统 v2 · 程序域仓储（MySQL / SQLite 兼容）。
 *
 * 对应迁移 `database/128_rnd_enterprise.sql`：程序、9 阶段门、阶段×职能矩阵、
 * 交付物、门禁评审、程序事件；`database/129_rnd_final_item.sql`：ODM Final Design Item
 *（DVT/PVT/MP 阶段退出清单）。所有读写均使用预处理语句；创建程序与门禁决策
 * 使用事务；状态/编号/关联校验失败抛 InvalidArgumentException（中文），
 * 目标记录不存在抛 RuntimeException。
 *
 * 行业/阶段/职能/交付物/Final Item 模板统一取自 `RndIndustryTemplates`，本类不复制第二份模板数据。
 */
final class PdoRndProgramRepository
{
    private const PROGRAM_STATUSES = ['active', 'paused', 'closed'];
    private const PHASE_STATUSES = ['locked', 'not_started', 'in_progress', 'gate_review', 'approved', 'rejected'];
    private const DISCIPLINE_STATUSES = ['na', 'not_started', 'in_progress', 'review', 'approved'];
    private const DELIVERABLE_STATUSES = ['draft', 'review', 'approved', 'released', 'waived'];
    private const DECISIONS = ['approved', 'rejected'];

    /** ODM Final Design Item 状态（与 RndProgramEngine 状态机一致） */
    private const FINAL_ITEM_STATUSES = ['not_started', 'in_progress', 'ready', 'verified', 'waived'];

    private const FINAL_ITEM_LABELS = [
        'not_started' => '未开始',
        'in_progress' => '进行中',
        'ready' => '已就绪',
        'verified' => '已验证',
        'waived' => '已豁免',
    ];

    /** Final Item 类型 => 默认证据类型（file/version/bom/report/cert） */
    private const EVIDENCE_TYPE_BY_ITEM_TYPE = [
        'design' => 'file',
        'policy' => 'file',
        'firmware' => 'version',
        'driver' => 'version',
        'os' => 'version',
        'app' => 'version',
        'bom' => 'bom',
        'ft' => 'report',
        'cert' => 'cert',
    ];

    private const DELIVERABLE_LABELS = [
        'draft' => '草稿',
        'review' => '评审中',
        'approved' => '已批准',
        'released' => '已发布',
        'waived' => '已豁免',
    ];

    private const DISCIPLINE_LABELS = [
        'na' => '不适用',
        'not_started' => '未开始',
        'in_progress' => '进行中',
        'review' => '评审中',
        'approved' => '已通过',
    ];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * 当前用户可见的 R&D 程序 id 集合（成员表未建/无 DB 时返回空，调用方 fail-closed）。
     * @return list<int>
     */
    public function memberProgramIdsForUser(int $userId): array
    {
        if ($userId < 1) {
            return [];
        }
        try {
            $stmt = $this->pdo->prepare("SELECT program_id FROM sc_rnd_program_member WHERE user_id=? AND member_role<>'revoked' ORDER BY program_id ASC");
            $stmt->execute([$userId]);
            return array_values(array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []));
        } catch (Throwable) {
            return [];
        }
    }

    public function addMember(int $programId, int $userId, string $role = 'member'): bool
    {
        if ($programId < 1 || $userId < 1) {
            return false;
        }
        $role = mb_substr(trim($role) !== '' ? trim($role) : 'member', 0, 32);
        try {
            $stmt = $this->pdo->prepare('INSERT INTO sc_rnd_program_member (program_id,user_id,member_role,created_at) VALUES (?,?,?,?)');
            $stmt->execute([$programId, $userId, $role, date('Y-m-d H:i:s')]);
            return true;
        } catch (Throwable) {
            try {
                $reactivate = $this->pdo->prepare("UPDATE sc_rnd_program_member SET member_role=?, created_at=? WHERE program_id=? AND user_id=? AND member_role='revoked'");
                $reactivate->execute([$role, date('Y-m-d H:i:s'), $programId, $userId]);
                return $reactivate->rowCount() > 0;
            } catch (Throwable) {
                return false;
            }
        }
    }

    /** 软撤销成员（仅改 member_role='revoked'，不删除行）。 */
    public function revokeMember(int $programId, int $userId): bool
    {
        if ($programId < 1 || $userId < 1) {
            return false;
        }
        try {
            $stmt = $this->pdo->prepare("UPDATE sc_rnd_program_member SET member_role='revoked' WHERE program_id=? AND user_id=? AND member_role<>'revoked'");
            $stmt->execute([$programId, $userId]);
            return $stmt->rowCount() > 0;
        } catch (Throwable) {
            return false;
        }
    }

    /** @return list<array{user_id:int,member_role:string,created_at:string}> */
    public function members(int $programId): array
    {
        if ($programId < 1) {
            return [];
        }
        try {
            $stmt = $this->pdo->prepare("SELECT user_id,member_role,created_at FROM sc_rnd_program_member WHERE program_id=? AND member_role<>'revoked' ORDER BY user_id ASC");
            $stmt->execute([$programId]);
            $out = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $out[] = ['user_id' => (int) ($row['user_id'] ?? 0), 'member_role' => (string) ($row['member_role'] ?? 'member'), 'created_at' => (string) ($row['created_at'] ?? '')];
            }
            return $out;
        } catch (Throwable) {
            return [];
        }
    }

    /** 操作者是否已是程序成员（程序级成员管理授权）。 */
    public function memberExists(int $programId, int $userId): bool
    {
        if ($programId < 1 || $userId < 1) {
            return false;
        }
        try {
            $stmt = $this->pdo->prepare("SELECT 1 FROM sc_rnd_program_member WHERE program_id=? AND user_id=? AND member_role<>'revoked' LIMIT 1");
            $stmt->execute([$programId, $userId]);
            return $stmt->fetchColumn() !== false;
        } catch (Throwable) {
            return false;
        }
    }

    /** 目标用户存在且启用（表缺失/查询异常时 fail-closed）。 */
    public function userIsActive(int $userId): bool
    {
        if ($userId < 1) {
            return false;
        }
        try {
            $stmt = $this->pdo->prepare('SELECT 1 FROM `user` WHERE id=? AND status=\'active\' AND deleted_at IS NULL LIMIT 1');
            $stmt->execute([$userId]);
            return $stmt->fetchColumn() !== false;
        } catch (Throwable) {
            return false;
        }
    }

    // ------------------------------------------------------------------
    // 程序创建（事务：程序 + 9 阶段 + 阶段×职能 + 交付物 + 评审 + 事件）
    // ------------------------------------------------------------------

    public function createProgram(array $input): int
    {
        $name = $this->requireText($input, 'name', '程序名称');
        $industry = strtolower(trim((string) ($input['industry'] ?? '')));
        if ($industry === '') {
            throw new InvalidArgumentException('行业不能为空');
        }
        if (!RndIndustryTemplates::hasIndustry($industry)) {
            throw new InvalidArgumentException('行业非法：' . $industry);
        }
        $productTypes = RndIndustryTemplates::PRODUCT_TYPES[$industry] ?? [];
        $productType = strtolower(trim((string) ($input['product_type'] ?? '')));
        if ($productType === '') {
            $productType = (string) ($productTypes[0] ?? '');
        }
        if (!in_array($productType, $productTypes, true)) {
            throw new InvalidArgumentException('产品形态非法：' . $productType);
        }
        $status = $this->optionalEnum($input, 'status', self::PROGRAM_STATUSES, '程序状态', 'active');
        $customer = $this->optionalText($input, 'customer', 160);
        $pmOwner = $this->optionalText($input, 'pm_owner', 80);
        $startDate = $this->dateOrNull($input['start_date'] ?? null, '开始日期');
        $targetDate = $this->dateOrNull($input['target_date'] ?? null, '目标日期');
        if ($startDate !== null && $targetDate !== null && $targetDate < $startDate) {
            throw new InvalidArgumentException('目标日期不得早于开始日期');
        }
        $budget = $this->nonNegativeInt($input['budget_cents'] ?? 0, '程序预算');
        $spent = $this->nonNegativeInt($input['spent_cents'] ?? 0, '程序已用预算');
        $projectId = $this->optionalPositiveId($input['project_id'] ?? null);
        $description = $this->optionalText($input, 'description', 2000);
        $now = $this->now();

        return $this->transaction(function () use ($name, $industry, $productType, $customer, $pmOwner, $status, $startDate, $targetDate, $budget, $spent, $projectId, $description, $now): int {
            $stmt = $this->pdo->prepare('INSERT INTO sc_rnd_program (program_no,name,industry,product_type,customer,pm_owner,status,current_phase,health_score,start_date,target_date,budget_cents,spent_cents,project_id,description,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
            $stmt->execute([
                $this->programNumber(), $name, $industry, $productType, $customer, $pmOwner, $status,
                'rfi', 0, $startDate, $targetDate, $budget, $spent, $projectId, $description, $now, $now,
            ]);
            $programId = (int) $this->pdo->lastInsertId();
            $this->seedProgram($programId, $industry, $now, $startDate, $targetDate);
            $this->event($programId, 'program', $programId, 'created', '程序已创建：' . $name . '（' . RndIndustryTemplates::industryLabel($industry) . '）', $pmOwner !== '' ? $pmOwner : '系统');
            return $programId;
        });
    }

    // ------------------------------------------------------------------
    // 读取
    // ------------------------------------------------------------------

    /** @return array<int,array<string,mixed>> */
    public function programs(?string $industry = null): array
    {
        $sql = 'SELECT * FROM sc_rnd_program';
        $args = [];
        if ($industry !== null && trim($industry) !== '') {
            $sql .= ' WHERE industry=?';
            $args[] = trim($industry);
        }
        $stmt = $this->pdo->prepare($sql . ' ORDER BY id DESC LIMIT 300');
        $stmt->execute($args);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<string,mixed>|null */
    public function findProgram(int $id): ?array
    {
        if ($id < 1) {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT * FROM sc_rnd_program WHERE id=? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    /** @return array<int,array<string,mixed>> */
    public function phases(int $programId): array
    {
        if ($programId < 1) {
            return [];
        }
        $stmt = $this->pdo->prepare('SELECT * FROM sc_rnd_program_phase WHERE program_id=? ORDER BY seq ASC LIMIT 100');
        $stmt->execute([$programId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<string,mixed>|null */
    public function findPhase(int $programId, string $phase): ?array
    {
        if ($programId < 1) {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT * FROM sc_rnd_program_phase WHERE program_id=? AND phase=? LIMIT 1');
        $stmt->execute([$programId, strtolower(trim($phase))]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    /** @return array<int,array<string,mixed>> */
    public function disciplines(int $programId, ?string $phase = null): array
    {
        if ($programId < 1) {
            return [];
        }
        $sql = 'SELECT * FROM sc_rnd_program_discipline WHERE program_id=?';
        $args = [$programId];
        if ($phase !== null && trim($phase) !== '') {
            $sql .= ' AND phase=?';
            $args[] = strtolower(trim($phase));
        }
        $stmt = $this->pdo->prepare($sql . ' ORDER BY id ASC LIMIT 300');
        $stmt->execute($args);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int,array<string,mixed>> */
    public function deliverables(int $programId, ?string $phase = null, ?string $discipline = null): array
    {
        if ($programId < 1) {
            return [];
        }
        $sql = 'SELECT * FROM sc_rnd_deliverable WHERE program_id=?';
        $args = [$programId];
        if ($phase !== null && trim($phase) !== '') {
            $sql .= ' AND phase=?';
            $args[] = strtolower(trim($phase));
        }
        if ($discipline !== null && trim($discipline) !== '') {
            $sql .= ' AND discipline=?';
            $args[] = strtolower(trim($discipline));
        }
        $stmt = $this->pdo->prepare($sql . ' ORDER BY id ASC LIMIT 300');
        $stmt->execute($args);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<string,mixed>|null */
    public function findDeliverable(int $programId, int $deliverableId): ?array
    {
        if ($programId < 1 || $deliverableId < 1) {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT * FROM sc_rnd_deliverable WHERE id=? AND program_id=? LIMIT 1');
        $stmt->execute([$deliverableId, $programId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    /** @return array<int,array<string,mixed>> */
    public function reviews(int $programId): array
    {
        if ($programId < 1) {
            return [];
        }
        $stmt = $this->pdo->prepare('SELECT * FROM sc_rnd_program_review WHERE program_id=? ORDER BY id ASC LIMIT 100');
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
        $stmt = $this->pdo->prepare('SELECT * FROM sc_rnd_program_event WHERE program_id=? ORDER BY created_at DESC, id DESC LIMIT ?');
        $stmt->bindValue(1, $programId, PDO::PARAM_INT);
        $stmt->bindValue(2, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    // ------------------------------------------------------------------
    // 交付物 / 职能状态更新
    // ------------------------------------------------------------------

    public function updateDeliverable(int $programId, int $deliverableId, string $status, ?string $owner = null, string $note = ''): void
    {
        $status = strtolower(trim($status));
        if (!in_array($status, self::DELIVERABLE_STATUSES, true)) {
            throw new InvalidArgumentException('交付物状态非法：' . $status);
        }
        $row = $this->fetchDeliverable($programId, $deliverableId);
        $ownerValue = $owner === null ? (string) ($row['owner'] ?? '') : mb_substr(trim($owner), 0, 80);
        $noteValue = mb_substr(trim($note), 0, 1000);
        $now = $this->now();
        $this->transaction(function () use ($programId, $deliverableId, $status, $ownerValue, $noteValue, $row, $now): void {
            $stmt = $this->pdo->prepare('UPDATE sc_rnd_deliverable SET status=?,owner=?,note=?,updated_at=? WHERE id=? AND program_id=?');
            $stmt->execute([$status, $ownerValue, $noteValue, $now, $deliverableId, $programId]);
            $message = '交付物「' . (string) ($row['name'] ?? ('#' . $deliverableId)) . '」状态更新为「' . self::DELIVERABLE_LABELS[$status] . '」';
            if ($ownerValue !== '') {
                $message .= '；负责人：' . $ownerValue;
            }
            $this->event($programId, 'deliverable', $deliverableId, $status, $message, $ownerValue !== '' ? $ownerValue : '系统');
        });
    }

    public function updateDiscipline(int $programId, string $phase, string $discipline, string $status, ?string $owner = null): void
    {
        $phase = $this->requirePhase($phase);
        $discipline = $this->requireDiscipline($discipline);
        $status = strtolower(trim($status));
        if (!in_array($status, self::DISCIPLINE_STATUSES, true)) {
            throw new InvalidArgumentException('职能状态非法：' . $status);
        }
        $row = $this->fetchDiscipline($programId, $phase, $discipline);
        $ownerValue = $owner === null ? (string) ($row['owner'] ?? '') : mb_substr(trim($owner), 0, 80);
        $now = $this->now();
        $this->transaction(function () use ($programId, $phase, $discipline, $status, $ownerValue, $row, $now): void {
            $stmt = $this->pdo->prepare('UPDATE sc_rnd_program_discipline SET status=?,owner=?,updated_at=? WHERE id=? AND program_id=?');
            $stmt->execute([$status, $ownerValue, $now, (int) $row['id'], $programId]);
            $message = '阶段「' . RndIndustryTemplates::phaseLabel($phase) . '」职能「' . RndIndustryTemplates::disciplineLabel($discipline) . '」状态更新为「' . self::DISCIPLINE_LABELS[$status] . '」';
            if ($ownerValue !== '') {
                $message .= '；负责人：' . $ownerValue;
            }
            $this->event($programId, 'discipline', (int) $row['id'], $status, $message, $ownerValue !== '' ? $ownerValue : '系统');
        });
    }

    // ------------------------------------------------------------------
    // ODM Final Design Item（DVT/PVT/MP 阶段退出清单）
    // ------------------------------------------------------------------

    /** @return array<int,array<string,mixed>> */
    public function finalItems(int $programId, ?string $stage = null): array
    {
        if ($programId < 1) {
            return [];
        }
        $sql = 'SELECT * FROM sc_rnd_final_item WHERE program_id=?';
        $args = [$programId];
        if ($stage !== null && trim($stage) !== '') {
            $sql .= ' AND stage=?';
            $args[] = $this->requirePhase(trim($stage));
        }
        $stmt = $this->pdo->prepare($sql . ' ORDER BY id ASC LIMIT 300');
        $stmt->execute($args);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<string,mixed>|null */
    public function findFinalItem(int $programId, int $itemId): ?array
    {
        if ($programId < 1 || $itemId < 1) {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT * FROM sc_rnd_final_item WHERE id=? AND program_id=? LIMIT 1');
        $stmt->execute([$itemId, $programId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    /**
     * 更新 Final Design Item 状态/负责人/证据/备注。
     *
     * 校验（契约 §3/§4）：状态必须合法；`verified` 必须有证据；`waived` 必须有豁免说明。
     * 状态机跃迁合法性由 `RndProgramEngine::withFinalItemStatus` 负责，仓储只做持久化与硬校验。
     */
    public function updateFinalItem(int $programId, int $itemId, string $status, ?string $owner = null, string $evidence = '', string $note = ''): void
    {
        $status = strtolower(trim($status));
        if (!in_array($status, self::FINAL_ITEM_STATUSES, true)) {
            throw new InvalidArgumentException('最终设计项状态非法：' . $status);
        }
        $row = $this->fetchFinalItem($programId, $itemId);
        $itemName = (string) ($row['name'] ?? ('#' . $itemId));
        $evidenceRef = trim($evidence) !== '' ? mb_substr(trim($evidence), 0, 300) : (string) ($row['evidence_ref'] ?? '');
        $noteValue = trim($note) !== '' ? mb_substr(trim($note), 0, 500) : (string) ($row['note'] ?? '');
        if ($status === 'verified' && $evidenceRef === '') {
            throw new InvalidArgumentException('最终设计项「' . $itemName . '」标记 verified 必须提供证据（文件/版本/BOM 号/报告）');
        }
        if ($status === 'waived' && $noteValue === '') {
            throw new InvalidArgumentException('最终设计项「' . $itemName . '」标记 waived 必须填写豁免说明');
        }
        $ownerValue = $owner === null ? (string) ($row['owner'] ?? '') : mb_substr(trim($owner), 0, 80);
        $now = $this->now();
        $verifiedAt = $status === 'verified' ? $now : null;
        $this->transaction(function () use ($programId, $itemId, $status, $ownerValue, $evidenceRef, $noteValue, $verifiedAt, $now, $itemName): void {
            $stmt = $this->pdo->prepare('UPDATE sc_rnd_final_item SET status=?,owner=?,evidence_ref=?,verified_at=?,note=?,updated_at=? WHERE id=? AND program_id=?');
            $stmt->execute([$status, $ownerValue, $evidenceRef, $verifiedAt, $noteValue, $now, $itemId, $programId]);
            $message = '最终设计项「' . $itemName . '」状态更新为「' . self::FINAL_ITEM_LABELS[$status] . '」';
            if ($evidenceRef !== '') {
                $message .= '；证据：' . $evidenceRef;
            }
            if ($noteValue !== '') {
                $message .= '；备注：' . $noteValue;
            }
            $this->event($programId, 'final_item', $itemId, $status, $message, $ownerValue !== '' ? $ownerValue : '系统');
        });
    }

    /**
     * Final Item 摘要（与 RndProgramEngine::finalItemSummary 对齐）。
     *
     * @return array{total:int,verified:int,open:int,waived:int,blocking:int,overdue:int,by_stage:array<string,array{total:int,verified:int,open:int,waived:int,blocking:int}>,by_discipline:array<string,array{total:int,verified:int,open:int,waived:int}>,completion:int}
     */
    public function finalItemSummary(int $programId, ?string $stage = null): array
    {
        $byStage = [];
        foreach (RndIndustryTemplates::FINAL_ITEM_STAGES as $phase) {
            $byStage[$phase] = ['total' => 0, 'verified' => 0, 'open' => 0, 'waived' => 0, 'blocking' => 0];
        }
        $byDiscipline = [];
        foreach (RndIndustryTemplates::DISCIPLINES as $discipline) {
            $byDiscipline[$discipline] = ['total' => 0, 'verified' => 0, 'open' => 0, 'waived' => 0];
        }
        $nowTs = strtotime($this->now());
        $total = 0;
        $verified = 0;
        $waived = 0;
        $open = 0;
        $blocking = 0;
        $overdue = 0;
        foreach ($this->finalItems($programId, $stage) as $row) {
            $rowStage = (string) ($row['stage'] ?? '');
            $discipline = (string) ($row['owner_discipline'] ?? '');
            $itemStatus = (string) ($row['status'] ?? '');
            $isVerified = $itemStatus === 'verified';
            $isWaived = $itemStatus === 'waived';
            $isOpen = !$isVerified && !$isWaived;
            $total++;
            if (!isset($byStage[$rowStage])) {
                $byStage[$rowStage] = ['total' => 0, 'verified' => 0, 'open' => 0, 'waived' => 0, 'blocking' => 0];
            }
            if (!isset($byDiscipline[$discipline])) {
                $byDiscipline[$discipline] = ['total' => 0, 'verified' => 0, 'open' => 0, 'waived' => 0];
            }
            $byStage[$rowStage]['total']++;
            $byDiscipline[$discipline]['total']++;
            if ($isVerified) {
                $verified++;
                $byStage[$rowStage]['verified']++;
                $byDiscipline[$discipline]['verified']++;
                continue;
            }
            if ($isWaived) {
                $waived++;
                $byStage[$rowStage]['waived']++;
                $byDiscipline[$discipline]['waived']++;
                continue;
            }
            $open++;
            $byStage[$rowStage]['open']++;
            $byDiscipline[$discipline]['open']++;
            if (!empty($row['is_block_gate'])) {
                $blocking++;
                $byStage[$rowStage]['blocking']++;
            }
            $dueDate = (string) ($row['due_date'] ?? '');
            if ($dueDate !== '' && strtotime($dueDate . ' 23:59:59') < $nowTs) {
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

    // ------------------------------------------------------------------
    // 门禁：提交 / 决策（事务）
    // ------------------------------------------------------------------

    public function submitPhase(int $programId, string $phase, string $actor = '系统'): void
    {
        $program = $this->fetchProgram($programId);
        if ((string) ($program['status'] ?? 'active') === 'closed') {
            throw new InvalidArgumentException('程序已关闭，不能提交阶段');
        }
        $phase = $this->requirePhase($phase);
        $phaseRow = $this->fetchPhaseRow($programId, $phase);
        $current = (string) ($program['current_phase'] ?? 'rfi');
        $eolReady = $phase === 'eol' && $current === 'mp'
            && (string) ($this->findPhase($programId, 'mp')['status'] ?? '') === 'approved';
        if ($phase !== $current && !$eolReady) {
            throw new InvalidArgumentException('只能提交当前阶段：' . $current);
        }
        $status = (string) ($phaseRow['status'] ?? '');
        if ($status === 'approved') {
            throw new InvalidArgumentException('阶段已通过，不能重复提交');
        }
        if ($status === 'gate_review') {
            throw new InvalidArgumentException('阶段已在门禁评审中');
        }
        $actor = mb_substr(trim($actor), 0, 80);
        $today = date('Y-m-d');
        $now = $this->now();
        $industry = (string) ($program['industry'] ?? '');
        $this->transaction(function () use ($programId, $phase, $phaseRow, $actor, $today, $now, $industry): void {
            $update = $this->pdo->prepare('UPDATE sc_rnd_program_phase SET status=?,actual_start=COALESCE(actual_start,?),updated_at=? WHERE id=? AND program_id=?');
            $update->execute(['gate_review', $today, $now, (int) $phaseRow['id'], $programId]);
            $this->resetReview($programId, $phase, $now);
            $this->event($programId, 'phase', (int) $phaseRow['id'], 'submitted', '阶段「' . RndIndustryTemplates::phaseLabel($phase, $industry) . '」已提交门禁评审', $actor !== '' ? $actor : '系统');
        });
    }

    /**
     * @param array<string,mixed> $signoffs 允许键：qa / dqa / ca（bool 或 0/1/'0'/'1'）
     */
    public function recordSignoff(int $programId, string $phase, string $role, string $actor): void
    {
        $program = $this->fetchProgram($programId);
        $phase = strtolower(trim($phase));
        if (!RndIndustryTemplates::hasPhase($phase)) {
            throw new InvalidArgumentException('阶段非法：' . $phase);
        }
        $role = strtolower(trim($role));
        $required = (array) (RndProgramEngine::SIGN_OFF_REQUIREMENTS[$phase] ?? []);
        if (!in_array($role, $required, true)) {
            throw new InvalidArgumentException('该阶段不需要此角色签核');
        }
        $actor = trim($actor);
        if ($actor === '') {
            throw new InvalidArgumentException('签核账号不能为空');
        }
        $phaseRow = $this->fetchPhaseRow($programId, $phase);
        if ((string) ($phaseRow['status'] ?? '') !== 'gate_review') {
            throw new InvalidArgumentException('阶段不在门禁评审中，无法签核');
        }
        $flagColumn = match ($role) {
            'qa' => 'qa_signoff',
            'dqa' => 'dqa_signoff',
            'ca' => 'ca_signoff',
            default => throw new InvalidArgumentException('签核角色非法'),
        };
        $this->transaction(function () use ($programId, $phase, $role, $actor, $flagColumn): void {
            $find = $this->pdo->prepare('SELECT id FROM sc_rnd_program_review WHERE program_id=? AND phase=? LIMIT 1');
            $find->execute([$programId, $phase]);
            $reviewId = (int) ($find->fetchColumn() ?: 0);
            if ($reviewId < 1) {
                throw new RuntimeException('门禁评审行不存在');
            }
            $update = $this->pdo->prepare('UPDATE sc_rnd_program_review SET ' . $flagColumn . '=1 WHERE id=?');
            $update->execute([$reviewId]);
            $this->event($programId, 'signoff', $reviewId, 'signoff_' . $role, '签核 ' . strtoupper($role) . '：' . $phase, $actor);
        });
    }

    /** @return array<string, string> role => 最新签核账号 */
    public function signoffAccounts(int $programId, string $phase): array
    {
        $phase = strtolower(trim($phase));
        if (!RndIndustryTemplates::hasPhase($phase)) {
            return [];
        }
        $find = $this->pdo->prepare('SELECT id FROM sc_rnd_program_review WHERE program_id=? AND phase=? LIMIT 1');
        $find->execute([$programId, $phase]);
        $reviewId = (int) ($find->fetchColumn() ?: 0);
        if ($reviewId < 1) {
            return [];
        }
        $stmt = $this->pdo->prepare("SELECT action,actor FROM sc_rnd_program_event WHERE program_id=? AND entity_type='signoff' AND entity_id=? AND action IN ('signoff_qa','signoff_dqa','signoff_ca') ORDER BY id DESC");
        $stmt->execute([$programId, $reviewId]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $role = strtolower(substr((string) $row['action'], strlen('signoff_')));
            if (!isset($out[$role]) && trim((string) $row['actor']) !== '') {
                $out[$role] = (string) $row['actor'];
            }
        }
        return $out;
    }

    public function decideGate(int $programId, string $phase, string $decision, array $signoffs, string $reviewer, string $note = '', ?callable $afterDecision = null): void
    {
        $program = $this->fetchProgram($programId);
        if ((string) ($program['status'] ?? 'active') === 'closed') {
            throw new InvalidArgumentException('程序已关闭，不能进行门禁决策');
        }
        $phase = $this->requirePhase($phase);
        $decision = strtolower(trim($decision));
        if (!in_array($decision, self::DECISIONS, true)) {
            throw new InvalidArgumentException('评审结论非法：' . $decision);
        }
        $phaseRow = $this->fetchPhaseRow($programId, $phase);
        if ((string) ($phaseRow['status'] ?? '') !== 'gate_review') {
            throw new InvalidArgumentException('阶段不在门禁评审中，无法决策：' . $phase);
        }
        $signoffQa = $this->flag($signoffs['qa'] ?? false);
        $signoffDqa = $this->flag($signoffs['dqa'] ?? false);
        $signoffCa = $this->flag($signoffs['ca'] ?? false);
        $reviewer = mb_substr(trim($reviewer), 0, 80);
        if ($reviewer === '') {
            $reviewer = '系统';
        }
        $note = mb_substr(trim($note), 0, 500);
        $now = $this->now();
        $today = date('Y-m-d');
        $actor = $reviewer !== '' ? $reviewer : '系统';
        $industry = (string) ($program['industry'] ?? '');

        $this->transaction(function () use ($programId, $phase, $decision, $signoffQa, $signoffDqa, $signoffCa, $reviewer, $note, $now, $today, $actor, $industry, $program, $phaseRow, $afterDecision): void {
            // 1) 门禁评审
            $find = $this->pdo->prepare('SELECT id FROM sc_rnd_program_review WHERE program_id=? AND phase=? LIMIT 1');
            $find->execute([$programId, $phase]);
            $reviewId = (int) ($find->fetchColumn() ?: 0);
            $decidedAt = $now;
            if ($reviewId > 0) {
                $update = $this->pdo->prepare('UPDATE sc_rnd_program_review SET status=?,reviewer=?,qa_signoff=?,dqa_signoff=?,ca_signoff=?,decision_note=?,decided_at=? WHERE id=?');
                $update->execute([$decision, $reviewer, $signoffQa ? 1 : 0, $signoffDqa ? 1 : 0, $signoffCa ? 1 : 0, $note, $decidedAt, $reviewId]);
            } else {
                $insert = $this->pdo->prepare('INSERT INTO sc_rnd_program_review (program_id,phase,status,reviewer,qa_signoff,dqa_signoff,ca_signoff,decision_note,decided_at,created_at) VALUES (?,?,?,?,?,?,?,?,?,?)');
                $insert->execute([$programId, $phase, $decision, $reviewer, $signoffQa ? 1 : 0, $signoffDqa ? 1 : 0, $signoffCa ? 1 : 0, $note, $decidedAt, $now]);
                $reviewId = (int) $this->pdo->lastInsertId();
            }

            // 2) 阶段
            $actualEnd = $decision === 'approved' ? ((string) ($phaseRow['actual_end'] ?? '') !== '' ? (string) $phaseRow['actual_end'] : $today) : ($phaseRow['actual_end'] ?? null);
            $phaseUpdate = $this->pdo->prepare('UPDATE sc_rnd_program_phase SET status=?,gate_decision=?,gate_reviewer=?,gate_note=?,decided_at=?,actual_end=?,updated_at=? WHERE id=? AND program_id=?');
            $phaseUpdate->execute([$decision, $decision, $reviewer, $note, $decidedAt, $actualEnd, $now, (int) $phaseRow['id'], $programId]);

            // 3) 程序推进
            $current = (string) ($program['current_phase'] ?? 'rfi');
            $programStatus = (string) ($program['status'] ?? 'active');
            $newCurrent = $current;
            if ($decision === 'approved') {
                if ($phase === 'mp') {
                    $newCurrent = 'mp';
                } elseif ($phase === 'eol') {
                    $newCurrent = 'eol';
                    $programStatus = 'closed';
                } else {
                    $phaseMap = $this->phaseStatusMap($programId);
                    $after = false;
                    foreach ($phaseMap as $rowPhase => $rowStatus) {
                        if (!$after) {
                            if ($rowPhase === $phase) { $after = true; }
                            continue;
                        }
                        if ($rowStatus !== 'approved') { $newCurrent = $rowPhase; break; }
                    }
                    if ($newCurrent !== $phase && $newCurrent !== $current) {
                        $nextUpdate = $this->pdo->prepare('UPDATE sc_rnd_program_phase SET status=CASE WHEN status IN (?,?) THEN ? ELSE status END,actual_start=COALESCE(actual_start,?),updated_at=? WHERE program_id=? AND phase=?');
                        $nextUpdate->execute(['not_started', 'locked', 'in_progress', $today, $now, $programId, $newCurrent]);
                    }
                }
            }
            $programUpdate = $this->pdo->prepare('UPDATE sc_rnd_program SET current_phase=?,status=?,updated_at=? WHERE id=?');
            $programUpdate->execute([$newCurrent, $programStatus, $now, $programId]);

            // 4) 事件
            $label = RndIndustryTemplates::phaseLabel($phase, $industry);
            $message = $decision === 'approved'
                ? '阶段「' . $label . '」门禁评审通过'
                : '阶段「' . $label . '」门禁评审驳回';
            if ($note !== '') {
                $message .= '；结论：' . $note;
            }
            $this->event($programId, 'phase', (int) $phaseRow['id'], $decision, $message, $actor);
            if ($afterDecision !== null) {
                $afterDecision($reviewId);
            }
        });
    }

    // ------------------------------------------------------------------
    // 汇总
    // ------------------------------------------------------------------

    /**
     * @return array{programs:int,active:int,paused:int,closed:int,by_industry:array<string,int>,phase_distribution:array<string,int>,gate_review:int,pending_reviews:int,eol:int,deliverables:int,required_deliverables:int,approved_deliverables:int}
     */
    public function summary(?string $industry = null): array
    {
        $filter = '';
        $filterArgs = [];
        if ($industry !== null && trim($industry) !== '') {
            $filter = ' WHERE industry=?';
            $filterArgs[] = trim($industry);
        }
        $base = $this->aggregate(
            'SELECT COUNT(*) AS total, COALESCE(SUM(CASE WHEN status=? THEN 1 ELSE 0 END),0) AS active, COALESCE(SUM(CASE WHEN status=? THEN 1 ELSE 0 END),0) AS paused, COALESCE(SUM(CASE WHEN status=? THEN 1 ELSE 0 END),0) AS closed FROM sc_rnd_program' . $filter,
            array_merge(['active', 'paused', 'closed'], $filterArgs)
        );
        $byIndustry = array_fill_keys(array_keys(RndIndustryTemplates::INDUSTRIES), 0);
        foreach ($this->countsBy('SELECT industry AS k, COUNT(*) AS n FROM sc_rnd_program' . $filter . ' GROUP BY industry', $filterArgs) as $key => $count) {
            if (array_key_exists($key, $byIndustry)) { $byIndustry[$key] = $count; }
        }
        $phaseDistribution = array_fill_keys(RndIndustryTemplates::PHASES, 0);
        foreach ($this->countsBy('SELECT current_phase AS k, COUNT(*) AS n FROM sc_rnd_program' . $filter . ' GROUP BY current_phase', $filterArgs) as $key => $count) {
            if (array_key_exists($key, $phaseDistribution)) { $phaseDistribution[$key] = $count; }
        }
        $joinFilter = $filter === '' ? '' : ' AND p.industry=?';
        $gateReview = (int) ($this->aggregate('SELECT COUNT(*) AS n FROM sc_rnd_program p JOIN sc_rnd_program_phase ph ON ph.program_id=p.id AND ph.phase=p.current_phase WHERE ph.status=?' . $joinFilter, array_merge(['gate_review'], $filterArgs))['n'] ?? 0);
        $pendingReviews = (int) ($this->aggregate('SELECT COUNT(*) AS n FROM sc_rnd_program_review r JOIN sc_rnd_program p ON p.id=r.program_id WHERE r.status=?' . $joinFilter, array_merge(['pending'], $filterArgs))['n'] ?? 0);
        $deliverables = $this->aggregate(
            'SELECT COUNT(*) AS total, COALESCE(SUM(CASE WHEN d.is_required=1 THEN 1 ELSE 0 END),0) AS required_total, COALESCE(SUM(CASE WHEN d.status IN (?,?) THEN 1 ELSE 0 END),0) AS approved_total FROM sc_rnd_deliverable d JOIN sc_rnd_program p ON p.id=d.program_id WHERE 1=1' . $joinFilter,
            array_merge(['approved', 'released'], $filterArgs)
        );

        return [
            'programs' => (int) ($base['total'] ?? 0),
            'active' => (int) ($base['active'] ?? 0),
            'paused' => (int) ($base['paused'] ?? 0),
            'closed' => (int) ($base['closed'] ?? 0),
            'by_industry' => $byIndustry,
            'phase_distribution' => $phaseDistribution,
            'gate_review' => $gateReview,
            'pending_reviews' => $pendingReviews,
            'eol' => (int) ($phaseDistribution['eol'] ?? 0),
            'deliverables' => (int) ($deliverables['total'] ?? 0),
            'required_deliverables' => (int) ($deliverables['required_total'] ?? 0),
            'approved_deliverables' => (int) ($deliverables['approved_total'] ?? 0),
        ];
    }

    // ------------------------------------------------------------------
    // 内部：模板种入
    // ------------------------------------------------------------------

    /**
     * 为存量程序补齐 Final Design Item 清单（129 迁移后的回填入口；幂等）。
     *
     * @return array{programs:int,items:int,skipped:int}
     */
    public function backfillFinalItems(): array
    {
        $stmt = $this->pdo->query('SELECT id, industry FROM sc_rnd_program ORDER BY id ASC');
        $programs = $stmt === false ? [] : $stmt->fetchAll(PDO::FETCH_ASSOC);
        $now = date('Y-m-d H:i:s');
        $insert = $this->pdo->prepare('INSERT INTO sc_rnd_final_item (program_id,stage,item_no,name,item_type,owner_discipline,artifact,goal,is_block_gate,status,owner,evidence_ref,evidence_type,due_date,verified_at,note,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $count = 0;
        $skipped = 0;
        $this->pdo->beginTransaction();
        try {
            foreach ($programs as $row) {
                $programId = (int) ($row['id'] ?? 0);
                $industry = (string) ($row['industry'] ?? '');
                if ($programId < 1 || !RndIndustryTemplates::hasIndustry($industry)) {
                    continue;
                }
                $existing = $this->pdo->prepare('SELECT COUNT(*) FROM sc_rnd_final_item WHERE program_id=?');
                $existing->execute([$programId]);
                if ((int) $existing->fetchColumn() > 0) {
                    $skipped++;
                    continue;
                }
                foreach (RndIndustryTemplates::finalItemsFor($industry) as $item) {
                    $itemType = (string) ($item['type'] ?? 'design');
                    $insert->execute([
                        $programId, (string) ($item['stage'] ?? ''), (int) ($item['no'] ?? 0), (string) ($item['name'] ?? ''),
                        $itemType, (string) ($item['owner_discipline'] ?? ''), (string) ($item['artifact'] ?? ''),
                        (string) ($item['goal'] ?? ''), !empty($item['is_block_gate']) ? 1 : 0, 'not_started', '', '',
                        self::EVIDENCE_TYPE_BY_ITEM_TYPE[$itemType] ?? '', null, null, '', $now, $now,
                    ]);
                    $count++;
                }
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
        return ['programs' => count($programs), 'items' => $count, 'skipped' => $skipped];
    }

    private function seedProgram(int $programId, string $industry, string $now, ?string $startDate = null, ?string $targetDate = null): void
    {
        $template = RndIndustryTemplates::template($industry);
        $phaseCount = max(1, count($template['phases']));
        $startTs = strtotime($startDate ?? date('Y-m-d')) ?: time();
        $targetTs = strtotime($targetDate ?? date('Y-m-d', strtotime('+180 days', $startTs))) ?: $startTs;
        if ($targetTs < $startTs) {
            $targetTs = $startTs;
        }
        $spanDays = max(0, (int) floor(($targetTs - $startTs) / 86400));
        $phaseCount = max(1, count($template['phases']));
        $boundaries = [];
        $offsets = RndIndustryTemplates::PHASE_PLAN_OFFSETS;
        $totalOffset = (int) ($offsets[count($offsets) - 1] ?? 420);
        for ($i = 0; $i <= $phaseCount; $i++) {
            if ($phaseCount === 9 && isset($offsets[$i]) && $totalOffset > 0) {
                $boundaries[$i] = (int) round($spanDays * $offsets[$i] / $totalOffset);
            } else {
                $boundaries[$i] = (int) round($spanDays * $i / $phaseCount);
            }
        }
        $boundaries[$phaseCount] = $spanDays;
        $phaseDates = [];
        foreach (array_keys($template['phases']) as $index) {
            $phaseStartTs = $startTs + $boundaries[$index] * 86400;
            $phaseEndTs = $index === $phaseCount - 1
                ? $targetTs
                : $startTs + ($boundaries[$index + 1] * 86400) - 86400;
            if ($phaseEndTs < $phaseStartTs) {
                $phaseEndTs = $phaseStartTs;
            }
            $phase = (string) $template['phases'][$index]['phase'];
            $phaseDates[$phase] = ['start' => date('Y-m-d', $phaseStartTs), 'end' => date('Y-m-d', $phaseEndTs)];
        }
        $finalPhaseEnd = date('Y-m-d', $targetTs);

        $phaseStmt = $this->pdo->prepare('INSERT INTO sc_rnd_program_phase (program_id,phase,seq,status,planned_start,planned_end,actual_start,actual_end,gate_decision,gate_reviewer,gate_note,decided_at,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $disciplineStmt = $this->pdo->prepare('INSERT INTO sc_rnd_program_discipline (program_id,phase,discipline,status,owner,progress,note,updated_at) VALUES (?,?,?,?,?,?,?,?)');
        $deliverableStmt = $this->pdo->prepare('INSERT INTO sc_rnd_deliverable (program_id,phase,discipline,name,doc_type,is_required,status,owner,due_date,version,file_ref,note,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $reviewStmt = $this->pdo->prepare('INSERT INTO sc_rnd_program_review (program_id,phase,status,reviewer,qa_signoff,dqa_signoff,ca_signoff,decision_note,decided_at,created_at) VALUES (?,?,?,?,?,?,?,?,?,?)');
        $finalItemStmt = $this->pdo->prepare('INSERT INTO sc_rnd_final_item (program_id,stage,item_no,name,item_type,owner_discipline,artifact,goal,is_block_gate,status,owner,evidence_ref,evidence_type,due_date,verified_at,note,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');

        foreach ($template['phases'] as $index => $meta) {
            $phase = (string) $meta['phase'];
            $phaseStart = $phaseDates[$phase]['start'] ?? date('Y-m-d', $startTs);
            $phaseEnd = $phaseDates[$phase]['end'] ?? $finalPhaseEnd;
            $phaseStmt->execute([
                $programId, $phase, $index + 1, $index === 0 ? 'in_progress' : 'not_started',
                $phaseStart, $phaseEnd, $index === 0 ? date('Y-m-d') : null, null,
                '', '', '', null, $now, $now,
            ]);
            foreach ($meta['disciplines'] as $discipline) {
                $disciplineStmt->execute([$programId, $phase, (string) $discipline, 'not_started', '', 0, '', $now]);
            }
            $reviewStmt->execute([$programId, $phase, 'pending', '', 0, 0, 0, '', null, $now]);
        }
        foreach ($template['deliverables'] as $phase => $items) {
            $dueDate = $phaseDates[(string) $phase]['end'] ?? $finalPhaseEnd;
            foreach ($items as $item) {
                $deliverableStmt->execute([
                    $programId, (string) $phase, (string) $item['discipline'], (string) $item['name'],
                    (string) $item['type'], !empty($item['required']) ? 1 : 0, 'draft', '', $dueDate, 'v1', '', '', $now, $now,
                ]);
            }
        }
        foreach (RndIndustryTemplates::finalItemsFor($industry) as $item) {
            $itemType = (string) ($item['type'] ?? 'design');
            $itemStage = (string) ($item['stage'] ?? '');
            $finalItemStmt->execute([
                $programId, $itemStage, (int) ($item['no'] ?? 0), (string) ($item['name'] ?? ''),
                $itemType, (string) ($item['owner_discipline'] ?? ''), (string) ($item['artifact'] ?? ''),
                (string) ($item['goal'] ?? ''), !empty($item['is_block_gate']) ? 1 : 0, 'not_started', '', '',
                self::EVIDENCE_TYPE_BY_ITEM_TYPE[$itemType] ?? '', $phaseDates[$itemStage]['end'] ?? $finalPhaseEnd, null, '', $now, $now,
            ]);
        }
    }

    private function resetReview(int $programId, string $phase, string $now): void
    {
        $find = $this->pdo->prepare('SELECT id FROM sc_rnd_program_review WHERE program_id=? AND phase=? LIMIT 1');
        $find->execute([$programId, $phase]);
        $id = (int) ($find->fetchColumn() ?: 0);
        if ($id > 0) {
            $update = $this->pdo->prepare('UPDATE sc_rnd_program_review SET status=?,reviewer=?,qa_signoff=0,dqa_signoff=0,ca_signoff=0,decision_note=?,decided_at=NULL WHERE id=?');
            $update->execute(['pending', '', '', $id]);
            return;
        }
        $insert = $this->pdo->prepare('INSERT INTO sc_rnd_program_review (program_id,phase,status,reviewer,qa_signoff,dqa_signoff,ca_signoff,decision_note,decided_at,created_at) VALUES (?,?,?,?,?,?,?,?,?,?)');
        $insert->execute([$programId, $phase, 'pending', '', 0, 0, 0, '', null, $now]);
    }

    // ------------------------------------------------------------------
    // 内部：事件 / 查询 / 事务
    // ------------------------------------------------------------------

    private function event(int $programId, string $entityType, int $entityId, string $action, string $message, string $actor = ''): void
    {
        $stmt = $this->pdo->prepare('INSERT INTO sc_rnd_program_event (program_id,entity_type,entity_id,actor,action,message,created_at) VALUES (?,?,?,?,?,?,?)');
        $stmt->execute([
            max(0, $programId),
            mb_substr($entityType, 0, 16),
            max(0, $entityId),
            mb_substr($actor, 0, 80),
            mb_substr($action, 0, 32),
            mb_substr($message, 0, 500),
            $this->now(),
        ]);
    }

    /** @return array<string,mixed> */
    private function fetchProgram(int $programId): array
    {
        if ($programId < 1) {
            throw new InvalidArgumentException('程序 ID 非法');
        }
        $stmt = $this->pdo->prepare('SELECT * FROM sc_rnd_program WHERE id=? LIMIT 1');
        $stmt->execute([$programId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            throw new RuntimeException('程序不存在：' . $programId);
        }
        return $row;
    }

    /** @return array<string,mixed> */
    private function fetchPhaseRow(int $programId, string $phase): array
    {
        if ($programId < 1) {
            throw new InvalidArgumentException('程序 ID 非法');
        }
        $stmt = $this->pdo->prepare('SELECT * FROM sc_rnd_program_phase WHERE program_id=? AND phase=? LIMIT 1');
        $stmt->execute([$programId, $phase]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            throw new RuntimeException('阶段不存在：' . $phase);
        }
        return $row;
    }

    /** @return array<string,mixed> */
    private function fetchDeliverable(int $programId, int $deliverableId): array
    {
        if ($programId < 1) {
            throw new InvalidArgumentException('程序 ID 非法');
        }
        if ($deliverableId < 1) {
            throw new InvalidArgumentException('交付物 ID 非法');
        }
        $stmt = $this->pdo->prepare('SELECT * FROM sc_rnd_deliverable WHERE id=? AND program_id=? LIMIT 1');
        $stmt->execute([$deliverableId, $programId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            throw new RuntimeException('交付物不存在：' . $deliverableId);
        }
        return $row;
    }

    /** @return array<string,mixed> */
    private function fetchFinalItem(int $programId, int $itemId): array
    {
        if ($programId < 1) {
            throw new InvalidArgumentException('程序 ID 非法');
        }
        if ($itemId < 1) {
            throw new InvalidArgumentException('最终设计项 ID 非法');
        }
        $stmt = $this->pdo->prepare('SELECT * FROM sc_rnd_final_item WHERE id=? AND program_id=? LIMIT 1');
        $stmt->execute([$itemId, $programId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            throw new RuntimeException('最终设计项不存在：' . $itemId);
        }
        return $row;
    }

    /** @return array<string,mixed> */
    private function fetchDiscipline(int $programId, string $phase, string $discipline): array
    {
        if ($programId < 1) {
            throw new InvalidArgumentException('程序 ID 非法');
        }
        $stmt = $this->pdo->prepare('SELECT * FROM sc_rnd_program_discipline WHERE program_id=? AND phase=? AND discipline=? LIMIT 1');
        $stmt->execute([$programId, $phase, $discipline]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            throw new RuntimeException('阶段×职能记录不存在：' . $phase . '/' . $discipline);
        }
        return $row;
    }

    /** @return array<string,string> phase => status（按 seq 升序） */
    private function phaseStatusMap(int $programId): array
    {
        $stmt = $this->pdo->prepare('SELECT phase,status FROM sc_rnd_program_phase WHERE program_id=? ORDER BY seq ASC LIMIT 100');
        $stmt->execute([$programId]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[(string) $row['phase']] = (string) $row['status'];
        }
        return $out;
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
        return 'RDP2-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
    }

    private function now(): string
    {
        return date('Y-m-d H:i:s');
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

    private function requirePhase(string $phase): string
    {
        $value = strtolower(trim($phase));
        if ($value === '') {
            throw new InvalidArgumentException('阶段不能为空');
        }
        if (!RndIndustryTemplates::hasPhase($value)) {
            throw new InvalidArgumentException('阶段非法：' . $phase);
        }
        return $value;
    }

    private function requireDiscipline(string $discipline): string
    {
        $value = strtolower(trim($discipline));
        if ($value === '') {
            throw new InvalidArgumentException('职能不能为空');
        }
        if (!RndIndustryTemplates::hasDiscipline($value)) {
            throw new InvalidArgumentException('职能非法：' . $discipline);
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
            throw new InvalidArgumentException('关联项目 ID 非法');
        }
        $id = (int) $value;
        if ($id < 0) {
            throw new InvalidArgumentException('关联项目 ID 非法');
        }
        return $id > 0 ? $id : null;
    }

    private function flag(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return $value != 0;
        }
        if (is_string($value)) {
            return in_array(strtolower(trim($value)), ['1', 'true', 'on', 'yes'], true);
        }
        return false;
    }
}
