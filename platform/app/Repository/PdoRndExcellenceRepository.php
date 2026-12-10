<?php
declare(strict_types=1);

/**
 * Jobs 研发卓越 · 迭代2 仓储（MySQL / SQLite 兼容）。
 *
 * 对应迁移 `database/131_rnd_excellence.sql`：产品卓越评估（每程序唯一，upsert）、
 * 组合专注动作（kill/defer，仅归档不删除）、卓越评审日历。
 *
 * 约定：
 * - 全部读写使用预处理语句；所有写操作先校验再事务写入；
 * - 评估/专注/评审均无删除方法：专注动作归档使用 UPDATE status=archived；
 * - 非法参数抛 InvalidArgumentException（中文），目标记录不存在抛 RuntimeException；
 * - 评估 JSON 与 `RndExcellenceEngine` 的结构保持一致（vision/team/craft/demo/ship/review/secrecy/redlines/claims）。
 */
final class PdoRndExcellenceRepository
{
    private const SECRECY_LEVELS = ['public', 'internal', 'confidential', 'secret'];
    private const CRAFT_DIMENSIONS = ['simplicity', 'design', 'integration', 'quality', 'experience'];
    private const DEMO_EVIDENCE_TYPES = ['prototype', 'sample', 'video', 'data', 'live_demo', 'pilot'];
    private const REVIEW_CADENCES = ['weekly', 'biweekly', 'monthly', 'quarterly', 'ad_hoc'];
    private const FOCUS_ACTIONS = ['kill', 'defer'];
    private const FOCUS_STATUSES = ['active', 'archived'];
    private const REVIEW_TYPES = ['product_review', 'gate_review', 'deep_dive'];
    private const REVIEW_STATUSES = ['planned', 'done', 'late'];

    /** DRI 深度覆盖范围（契约 §迭代5）：程序级 DRI 之外逐层下沉 */
    private const DRI_SCOPES = ['stage', 'checks', 'tasks', 'risks', 'decisions'];

    /** DRI 深度字段最大长度（字符） */
    private const DRI_SCOPE_MAX_LENGTH = 120;

    /** 审计事件哈希链创世前序哈希（64 个 0） */
    private const GENESIS_HASH = '0000000000000000000000000000000000000000000000000000000000000000';
    private const CHAIN_NAME = 'rnd_excellence';

    public function __construct(private readonly PDO $pdo)
    {
    }

    // ------------------------------------------------------------------
    // 卓越评估：每程序唯一，upsert（select → update / insert）
    // ------------------------------------------------------------------

    /** @return array<int,array<string,mixed>> */
    public function assessments(): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_rnd_excellence_assessment ORDER BY updated_at DESC, id DESC LIMIT 300');
        $stmt->execute();
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[] = $this->hydrateAssessment($row);
        }
        return $out;
    }

    /** @return array<string,mixed>|null */
    public function assessment(int $programId): ?array
    {
        if ($programId < 1) {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT * FROM sc_rnd_excellence_assessment WHERE program_id=? LIMIT 1');
        $stmt->execute([$programId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $this->hydrateAssessment($row);
    }

    public function saveAssessment(int $programId, array $data, string $actor = '系统'): void
    {
        if ($programId < 1) {
            throw new InvalidArgumentException('程序 ID 非法');
        }
        if (!array_key_exists('hardware', $data)) {
            $existingForMerge = $this->assessment($programId);
            if (is_array($existingForMerge['hardware'] ?? null)) {
                $data['hardware'] = $existingForMerge['hardware'];
            }
        }
        $normalized = $this->normalizeAssessment($programId, $data);
        $actor = mb_substr(trim($actor), 0, 80);
        if ($actor === '') {
            $actor = '系统';
        }
        $now = $this->now();
        $this->transaction(function () use ($programId, $normalized, $actor, $now): void {
            $find = $this->pdo->prepare('SELECT id FROM sc_rnd_excellence_assessment WHERE program_id=? LIMIT 1');
            $find->execute([$programId]);
            $existingId = (int) ($find->fetchColumn() ?: 0);
            $update = function (int $assessmentId) use ($normalized, $actor, $now): void {
                $stmt = $this->pdo->prepare('UPDATE sc_rnd_excellence_assessment SET vision_json=?,team_json=?,craft_json=?,demo_json=?,ship_json=?,review_json=?,secrecy=?,redlines_json=?,claims_json=?,dri_json=?,hardware_json=?,updated_by=?,updated_at=? WHERE id=?');
                $stmt->execute([
                    $this->jsonEncode($normalized['vision']), $this->jsonEncode($normalized['team']),
                    $this->jsonEncode($normalized['craft']), $this->jsonEncode($normalized['demo']),
                    $this->jsonEncode($normalized['ship']), $this->jsonEncode($normalized['review']),
                    $normalized['secrecy'], $this->jsonEncode($normalized['redlines']),
                    $this->jsonEncode($normalized['claims']), $this->jsonEncode($normalized['dri_scopes']),
                    $this->jsonEncode($normalized['hardware']),
                    $actor, $now, $assessmentId,
                ]);
            };
            if ($existingId > 0) {
                $update($existingId);
                $assessmentId = $existingId;
            } else {
                try {
                    $stmt = $this->pdo->prepare('INSERT INTO sc_rnd_excellence_assessment (program_id,vision_json,team_json,craft_json,demo_json,ship_json,review_json,secrecy,redlines_json,claims_json,dri_json,hardware_json,updated_by,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
                    $stmt->execute([
                        $programId, $this->jsonEncode($normalized['vision']), $this->jsonEncode($normalized['team']),
                        $this->jsonEncode($normalized['craft']), $this->jsonEncode($normalized['demo']),
                        $this->jsonEncode($normalized['ship']), $this->jsonEncode($normalized['review']),
                        $normalized['secrecy'], $this->jsonEncode($normalized['redlines']),
                        $this->jsonEncode($normalized['claims']), $this->jsonEncode($normalized['dri_scopes']),
                        $this->jsonEncode($normalized['hardware']),
                        $actor, $now, $now,
                    ]);
                    $assessmentId = (int) $this->pdo->lastInsertId();
                } catch (PDOException $e) {
                    // 并发首写竞争（UNIQUE(program_id)）：另一连接已插入 → 重试 UPDATE 一次。
                    if (!$this->isUniqueViolation($e)) {
                        throw $e;
                    }
                    $find->execute([$programId]);
                    $retryId = (int) ($find->fetchColumn() ?: 0);
                    if ($retryId < 1) {
                        throw $e;
                    }
                    $update($retryId);
                    $assessmentId = $retryId;
                }
            }
            $this->event($programId, 'assessment', $assessmentId, 'assessment_saved', $actor, [
                'program_id' => $programId,
                'secrecy' => $normalized['secrecy'],
                'claims' => count($normalized['claims']),
                'dri_filled' => count(array_filter($normalized['dri_scopes'], static fn (string $value): bool => $value !== '')),
            ]);
        });
    }

    // ------------------------------------------------------------------
    // 组合专注：kill/defer 新增与归档（不删除）
    // ------------------------------------------------------------------

    /** @return array<int,array<string,mixed>> */
    public function focusItems(?string $status = null): array
    {
        $sql = 'SELECT * FROM sc_rnd_excellence_focus';
        $args = [];
        if ($status !== null && trim($status) !== '') {
            $status = strtolower(trim($status));
            if (!in_array($status, self::FOCUS_STATUSES, true)) {
                throw new InvalidArgumentException('专注动作状态非法：' . $status);
            }
            $sql .= ' WHERE status=?';
            $args[] = $status;
        }
        $stmt = $this->pdo->prepare($sql . ' ORDER BY id DESC LIMIT 300');
        $stmt->execute($args);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function addFocusItem(array $data, string $actor = '系统'): int
    {
        $action = strtolower(trim((string) ($data['action'] ?? '')));
        if (!in_array($action, self::FOCUS_ACTIONS, true)) {
            throw new InvalidArgumentException('专注动作非法：' . $action);
        }
        $title = $this->requireText($data, 'title', '专注动作标题');
        $reason = RichText::sanitize($this->requireText($data, 'reason', '专注动作理由'), 2000);
        if (RichText::plainText($reason) === '') { throw new InvalidArgumentException('专注动作理由不能为空'); }
        $revisitCondition = mb_substr($this->optionalText($data, 'revisit_condition'), 0, 500);
        $programId = $this->optionalPositiveId($data['program_id'] ?? null);
        $status = $this->optionalEnum($data, 'status', self::FOCUS_STATUSES, '专注动作状态', 'active');
        $actor = mb_substr(trim($actor), 0, 80);
        $now = $this->now();
        return $this->transaction(function () use ($programId, $action, $title, $reason, $revisitCondition, $status, $actor, $now): int {
            $stmt = $this->pdo->prepare('INSERT INTO sc_rnd_excellence_focus (program_id,action,title,reason,revisit_condition,status,created_by,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?)');
            $stmt->execute([$programId, $action, mb_substr($title, 0, 200), $reason, $revisitCondition, $status, $actor, $now, $now]);
            $id = (int) $this->pdo->lastInsertId();
            $this->event($programId ?? 0, 'focus', $id, 'focus_added', $actor, [
                'program_id' => $programId,
                'action' => $action,
                'status' => $status,
                'title' => mb_substr($title, 0, 120),
            ]);
            return $id;
        });
    }

    public function archiveFocusItem(int $id, string $actor = '系统'): void
    {
        if ($id < 1) {
            throw new InvalidArgumentException('专注动作 ID 非法');
        }
        $row = $this->fetchFocusItem($id);
        $actor = mb_substr(trim($actor), 0, 80);
        if ($actor === '') {
            $actor = '系统';
        }
        $now = $this->now();
        $this->transaction(function () use ($id, $now, $row, $actor): void {
            // 只归档、不删除；重复归档幂等。
            $stmt = $this->pdo->prepare('UPDATE sc_rnd_excellence_focus SET status=?,updated_at=? WHERE id=?');
            $stmt->execute(['archived', $now, (int) $row['id']]);
            $this->event((int) ($row['program_id'] ?? 0), 'focus', (int) $row['id'], 'focus_archived', $actor, [
                'program_id' => $row['program_id'] ?? null,
                'status' => 'archived',
            ]);
        });
    }

    // ------------------------------------------------------------------
    // 卓越评审日历
    // ------------------------------------------------------------------

    /** @return array<int,array<string,mixed>> */
    public function reviews(?int $programId = null): array
    {
        $sql = 'SELECT * FROM sc_rnd_excellence_review';
        $args = [];
        if ($programId !== null && $programId > 0) {
            $sql .= ' WHERE program_id=?';
            $args[] = $programId;
        }
        $stmt = $this->pdo->prepare($sql . ' ORDER BY scheduled_at DESC, id DESC LIMIT 300');
        $stmt->execute($args);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[] = $this->hydrateReview($row);
        }
        return $out;
    }

    public function addReview(array $data): int
    {
        $programId = (int) ($data['program_id'] ?? 0);
        if ($programId < 1) {
            throw new InvalidArgumentException('评审所属程序 ID 非法');
        }
        $stageCode = strtolower(mb_substr(trim((string) ($data['stage_code'] ?? '')), 0, 32));
        $reviewType = $this->optionalEnum($data, 'review_type', self::REVIEW_TYPES, '评审类型', 'product_review');
        $status = $this->optionalEnum($data, 'status', self::REVIEW_STATUSES, '评审状态', 'planned');
        $scheduledAt = $this->dateTimeRequired($data['scheduled_at'] ?? null, '评审计划时间');
        $attendees = $this->stringList($data['attendees'] ?? [], '评审参与人');
        $note = mb_substr($this->optionalText($data, 'note'), 0, 2000);
        $actor = mb_substr(trim((string) ($data['actor'] ?? $data['created_by'] ?? '系统')), 0, 80);
        if ($actor === '') {
            $actor = '系统';
        }
        $now = $this->now();
        return $this->transaction(function () use ($programId, $stageCode, $reviewType, $status, $scheduledAt, $attendees, $note, $now, $actor): int {
            $stmt = $this->pdo->prepare('INSERT INTO sc_rnd_excellence_review (program_id,stage_code,review_type,status,scheduled_at,attendees_json,note,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?)');
            $stmt->execute([$programId, $stageCode, $reviewType, $status, $scheduledAt, $this->jsonEncode($attendees), $note, $now, $now]);
            $id = (int) $this->pdo->lastInsertId();
            $this->event($programId, 'review', $id, 'review_created', $actor, [
                'program_id' => $programId,
                'review_type' => $reviewType,
                'status' => $status,
                'scheduled_at' => $scheduledAt,
                'attendees' => count($attendees),
            ]);
            return $id;
        });
    }

    public function updateReviewStatus(int $id, string $status, string $actor = '系统'): void
    {
        if ($id < 1) {
            throw new InvalidArgumentException('评审 ID 非法');
        }
        $status = strtolower(trim($status));
        if (!in_array($status, self::REVIEW_STATUSES, true)) {
            throw new InvalidArgumentException('评审状态非法：' . $status);
        }
        $row = $this->fetchReview($id);
        $actor = mb_substr(trim($actor), 0, 80);
        if ($actor === '') {
            $actor = '系统';
        }
        $now = $this->now();
        $this->transaction(function () use ($id, $status, $now, $row, $actor): void {
            $stmt = $this->pdo->prepare('UPDATE sc_rnd_excellence_review SET status=?,updated_at=? WHERE id=?');
            $stmt->execute([$status, $now, (int) $row['id']]);
            $this->event((int) ($row['program_id'] ?? 0), 'review', (int) $row['id'], 'review_status_updated', $actor, [
                'program_id' => (int) ($row['program_id'] ?? 0),
                'previous' => (string) ($row['status'] ?? ''),
                'status' => $status,
            ]);
        });
    }

    // ------------------------------------------------------------------
    // 汇总
    // ------------------------------------------------------------------

    /**
     * @return array{assessments:int,focus:int,focus_active:int,focus_archived:int,focus_kill:int,focus_defer:int,reviews:int,reviews_planned:int,reviews_done:int,reviews_late:int}
     */
    public function summary(): array
    {
        $assessments = (int) $this->scalar('SELECT COUNT(*) FROM sc_rnd_excellence_assessment');
        $focus = (int) $this->scalar('SELECT COUNT(*) FROM sc_rnd_excellence_focus');
        $focusActive = (int) $this->scalar('SELECT COUNT(*) FROM sc_rnd_excellence_focus WHERE status=?', ['active']);
        $focusArchived = (int) $this->scalar('SELECT COUNT(*) FROM sc_rnd_excellence_focus WHERE status=?', ['archived']);
        $focusKill = (int) $this->scalar('SELECT COUNT(*) FROM sc_rnd_excellence_focus WHERE action=?', ['kill']);
        $focusDefer = (int) $this->scalar('SELECT COUNT(*) FROM sc_rnd_excellence_focus WHERE action=?', ['defer']);
        $reviews = (int) $this->scalar('SELECT COUNT(*) FROM sc_rnd_excellence_review');
        return [
            'assessments' => $assessments,
            'focus' => $focus,
            'focus_active' => $focusActive,
            'focus_archived' => $focusArchived,
            'focus_kill' => $focusKill,
            'focus_defer' => $focusDefer,
            'reviews' => $reviews,
            'reviews_planned' => (int) $this->scalar('SELECT COUNT(*) FROM sc_rnd_excellence_review WHERE status=?', ['planned']),
            'reviews_done' => (int) $this->scalar('SELECT COUNT(*) FROM sc_rnd_excellence_review WHERE status=?', ['done']),
            'reviews_late' => (int) $this->scalar('SELECT COUNT(*) FROM sc_rnd_excellence_review WHERE status=?', ['late']),
        ];
    }

    // ------------------------------------------------------------------
    // 审计事件（迭代7）
    // ------------------------------------------------------------------

    /**
     * 卓越操作审计事件（按 id 倒序）。旧库未建 event 表时降级为空数组。
     *
     * @return array<int,array<string,mixed>>
     */
    public function events(?int $programId = null, int $limit = 50): array
    {
        $limit = max(1, min(300, $limit));
        $sql = 'SELECT * FROM sc_rnd_excellence_event';
        $args = [];
        if ($programId !== null && $programId > 0) {
            $sql .= ' WHERE program_id=?';
            $args[] = $programId;
        }
        try {
            $stmt = $this->pdo->prepare($sql . ' ORDER BY id DESC LIMIT ?');
            $index = 1;
            foreach ($args as $arg) {
                $stmt->bindValue($index++, (int) $arg, PDO::PARAM_INT);
            }
            $stmt->bindValue($index, $limit, PDO::PARAM_INT);
            $stmt->execute();
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            return [];
        }
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'id' => (int) ($row['id'] ?? 0),
                'program_id' => (int) ($row['program_id'] ?? 0),
                'entity_type' => (string) ($row['entity_type'] ?? ''),
                'entity_id' => (int) ($row['entity_id'] ?? 0),
                'action' => (string) ($row['action'] ?? ''),
                'actor' => (string) ($row['actor'] ?? ''),
                'payload' => $this->jsonDecode($row['payload_json'] ?? ''),
                'payload_json' => (string) ($row['payload_json'] ?? ''),
                'prev_hash' => (string) ($row['prev_hash'] ?? ''),
                'row_hash' => (string) ($row['row_hash'] ?? ''),
                'created_at' => (string) ($row['created_at'] ?? ''),
            ];
        }
        return $out;
    }

    /**
     * 校验审计事件 SHA-256 哈希链。
     *
     * 规则：首条事件前序为 64 个 0；后续每条 prev_hash 必须等于上一条 row_hash，
     * 且 row_hash = sha256(prev|program_id|entity_type|entity_id|action|actor|payload_json|created_at)。
     * 旧行（row_hash 为空）视为 legacy 跳过，并把期望前序重置为空串（随后首条新事件 prev 为空串）。
     *
     * @return array{valid:bool,checked:int,broken_id:int|null,legacy_skipped:int}
     */
    public function verifyEventChain(): array
    {
        $result = ['valid' => true, 'checked' => 0, 'broken_id' => null, 'legacy_skipped' => 0];
        try {
            $stmt = $this->pdo->prepare('SELECT * FROM sc_rnd_excellence_event ORDER BY id ASC');
            $stmt->execute();
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            AppLog::warning(__FILE__, $e);
            return $result;
        }
        $expectedPrev = self::GENESIS_HASH;
        foreach ($rows as $row) {
            $rowHash = (string) ($row['row_hash'] ?? '');
            if ($rowHash === '') {
                // 迭代7 之前的旧事件：跳过并重置前序（升级后的首条新事件 prev 为空串）。
                $result['legacy_skipped']++;
                $expectedPrev = '';
                continue;
            }
            $result['checked']++;
            $prevHash = (string) ($row['prev_hash'] ?? '');
            $computed = $this->hashEventRow(
                $prevHash,
                (int) ($row['program_id'] ?? 0),
                (string) ($row['entity_type'] ?? ''),
                (int) ($row['entity_id'] ?? 0),
                (string) ($row['action'] ?? ''),
                (string) ($row['actor'] ?? ''),
                (string) ($row['payload_json'] ?? ''),
                (string) ($row['created_at'] ?? '')
            );
            if ($result['broken_id'] === null && (!hash_equals($rowHash, $computed) || !hash_equals($prevHash, $expectedPrev))) {
                $result['valid'] = false;
                $result['broken_id'] = (int) ($row['id'] ?? 0);
            }
            $expectedPrev = $rowHash;
        }
        return $result;
    }

    /**
     * 校验链头行与最后一条事件是否一致（只读；链头表缺失时 available=false 但 valid=true）。
     *
     * @return array{available: bool, valid: bool, head_hash: string, last_row_hash: string, error: string}
     */
    public function verifyChainHead(): array
    {
        $out = ['available' => false, 'valid' => true, 'head_hash' => '', 'last_row_hash' => '', 'error' => ''];
        try {
            $headStmt = $this->pdo->prepare('SELECT last_hash FROM sc_rnd_excellence_event_head WHERE chain_name=?');
            $headStmt->execute([self::CHAIN_NAME]);
            $head = $headStmt->fetchColumn();
            if ($head === false) {
                $out['error'] = 'head_row_missing';
                $out['valid'] = false;
                return $out;
            }
            $out['available'] = true;
            $out['head_hash'] = (string) $head;
            $lastStmt = $this->pdo->prepare('SELECT row_hash FROM sc_rnd_excellence_event ORDER BY id DESC LIMIT 1');
            $lastStmt->execute();
            $last = $lastStmt->fetchColumn();
            $out['last_row_hash'] = $last === false ? self::GENESIS_HASH : (string) $last;
            $out['valid'] = hash_equals($out['head_hash'], $out['last_row_hash']);
            return $out;
        } catch (Throwable $e) {
            $out['error'] = mb_substr($e->getMessage(), 0, 200);
            if ($out['available']) {
                $out['valid'] = false;
            } else {
                $message = strtolower($out['error']);
                $out['valid'] = str_contains($message, 'no such table')
                    || str_contains($message, "doesn't exist")
                    || str_contains($message, 'unknown table');
            }
            return $out;
        }
    }

    // ------------------------------------------------------------------
    // 内部：评估结构校验与归一
    // ------------------------------------------------------------------

    /**
     * @return array{vision:array<string,string>,team:array<string,mixed>,craft:array<string,float>,demo:array<string,mixed>,ship:array<string,mixed>,review:array<string,mixed>,secrecy:string,redlines:list<string>,claims:list<array<string,mixed>>}
     */
    private function normalizeAssessment(int $programId, array $data): array
    {
        $visionRaw = $this->arrayField($data, 'vision');
        $vision = [];
        foreach (['user', 'pain', 'north_star', 'not_doing', 'mission', 'success_metric', 'dri'] as $field) {
            $vision[$field] = mb_substr(trim((string) ($visionRaw[$field] ?? '')), 0, 1000);
        }
        $teamRaw = $this->arrayField($data, 'team');
        $team = [
            'size' => $this->nonNegativeInt($teamRaw['size'] ?? 0, '团队规模'),
            'a_players' => $this->nonNegativeInt($teamRaw['a_players'] ?? 0, 'A 玩家数'),
            'key_roles' => $this->stringList($teamRaw['key_roles'] ?? [], '关键角色'),
            'committee_risk' => $this->flag($teamRaw['committee_risk'] ?? false),
        ];
        $craftRaw = $this->arrayField($data, 'craft');
        $craft = [];
        foreach (self::CRAFT_DIMENSIONS as $dimension) {
            $craft[$dimension] = $this->craftScore($craftRaw[$dimension] ?? 0, 'Craft 维度 ' . $dimension);
        }
        $demoRaw = $this->arrayField($data, 'demo');
        $evidenceType = strtolower(trim((string) ($demoRaw['evidence_type'] ?? '')));
        if ($evidenceType !== '' && !in_array($evidenceType, self::DEMO_EVIDENCE_TYPES, true)) {
            throw new InvalidArgumentException('Demo 证据类型非法：' . $evidenceType);
        }
        $demo = [
            'evidence_type' => $evidenceType,
            'evidence_ref' => mb_substr(trim((string) ($demoRaw['evidence_ref'] ?? '')), 0, 300),
            'reviewed_at' => $this->dateLike($demoRaw['reviewed_at'] ?? null, 'Demo 评审时间'),
            'executives' => $this->stringList($demoRaw['executives'] ?? [], 'Demo 高管'),
        ];
        $shipRaw = $this->arrayField($data, 'ship');
        $ship = [
            'milestone_committed' => $this->dateLike($shipRaw['milestone_committed'] ?? null, '承诺里程碑'),
            'milestone_actual' => $this->dateLike($shipRaw['milestone_actual'] ?? null, '实际里程碑'),
            'delay_reason' => mb_substr(trim((string) ($shipRaw['delay_reason'] ?? '')), 0, 500),
            'tradeoffs' => $this->stringList($shipRaw['tradeoffs'] ?? [], '取舍项'),
        ];
        $reviewRaw = $this->arrayField($data, 'review');
        $cadence = strtolower(trim((string) ($reviewRaw['cadence'] ?? '')));
        if ($cadence !== '' && !in_array($cadence, self::REVIEW_CADENCES, true)) {
            throw new InvalidArgumentException('评审节奏非法：' . $cadence);
        }
        $review = [
            'cadence' => $cadence,
            'last_review' => $this->dateLike($reviewRaw['last_review'] ?? null, '上次评审时间'),
            'next_review' => $this->dateLike($reviewRaw['next_review'] ?? null, '下次评审时间'),
            'attendees' => $this->stringList($reviewRaw['attendees'] ?? [], '评审参与人'),
        ];
        $secrecy = strtolower(trim((string) ($data['secrecy'] ?? 'internal')));
        if ($secrecy === '') {
            $secrecy = 'internal';
        }
        if (!in_array($secrecy, self::SECRECY_LEVELS, true)) {
            throw new InvalidArgumentException('保密等级非法：' . $secrecy);
        }
        $redlines = $this->stringList($data['redlines'] ?? [], '质量红线');
        $claims = $this->normalizeClaims($programId, $data['claims'] ?? []);
        $driScopes = $this->normalizeDriScopes($data['dri_scopes'] ?? []);
        $hardware = is_array($data['hardware'] ?? null) ? $data['hardware'] : [];
        return [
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
            'hardware' => $hardware,
        ];
    }

    /** @return list<array<string,mixed>> */
    private function normalizeClaims(int $programId, mixed $value): array
    {
        if ($value === null || $value === '') {
            return [];
        }
        if (!is_array($value)) {
            throw new InvalidArgumentException('上市 claim 必须为数组');
        }
        $out = [];
        $seen = [];
        foreach (array_values($value) as $index => $raw) {
            if (!is_array($raw)) {
                throw new InvalidArgumentException('上市 claim 条目必须为数组');
            }
            $claimText = trim((string) ($raw['claim'] ?? ''));
            if ($claimText === '') {
                throw new InvalidArgumentException('上市 claim 内容不能为空');
            }
            $claimId = trim((string) ($raw['id'] ?? ''));
            if ($claimId === '') {
                $claimId = 'ACL-' . $programId . '-' . ($index + 1);
            }
            $claimId = mb_substr($claimId, 0, 80);
            if (isset($seen[$claimId])) {
                throw new InvalidArgumentException('上市 claim ID 重复：' . $claimId);
            }
            $seen[$claimId] = true;
            $out[] = [
                'id' => $claimId,
                'claim' => mb_substr($claimText, 0, 500),
                'evidence' => mb_substr(trim((string) ($raw['evidence'] ?? '')), 0, 300),
                'verified' => $this->flag($raw['verified'] ?? false),
            ];
        }
        return $out;
    }

    /**
     * DRI 深度结构归一：五个范围（stage/checks/tasks/risks/decisions）各一个 DRI 字符串，§迭代5。
     * 缺省全空；未知键忽略（向前兼容）；单字段超长抛 InvalidArgumentException。
     *
     * @return array{stage:string,checks:string,tasks:string,risks:string,decisions:string}
     */
    private function normalizeDriScopes(mixed $value): array
    {
        if ($value === null || $value === '') {
            $value = [];
        }
        if (!is_array($value)) {
            throw new InvalidArgumentException('DRI 深度字段必须为数组（stage/checks/tasks/risks/decisions）');
        }
        $out = [];
        foreach (self::DRI_SCOPES as $scope) {
            $raw = $value[$scope] ?? '';
            if (!is_string($raw) && $raw !== null) {
                throw new InvalidArgumentException('DRI 深度字段 ' . $scope . ' 必须为字符串');
            }
            $text = trim((string) $raw);
            if (mb_strlen($text, 'UTF-8') > self::DRI_SCOPE_MAX_LENGTH) {
                throw new InvalidArgumentException('DRI 深度字段 ' . $scope . ' 不能超过 ' . self::DRI_SCOPE_MAX_LENGTH . ' 字');
            }
            $out[$scope] = $text;
        }
        return $out;
    }

    /**
     * 读取时解码 dri_json：缺失/损坏时回退空结构，保证引擎与页面拿到稳定五键数组。
     *
     * @return array{stage:string,checks:string,tasks:string,risks:string,decisions:string}
     */
    private function hydrateDriScopes(mixed $value): array
    {
        $decoded = $this->jsonDecode($value);
        $out = [];
        foreach (self::DRI_SCOPES as $scope) {
            $raw = $decoded[$scope] ?? '';
            $text = is_scalar($raw) ? trim((string) $raw) : '';
            if (mb_strlen($text, 'UTF-8') > self::DRI_SCOPE_MAX_LENGTH) {
                $text = mb_substr($text, 0, self::DRI_SCOPE_MAX_LENGTH, 'UTF-8');
            }
            $out[$scope] = $text;
        }
        return $out;
    }

    /** @return array<string,mixed> */
    private function arrayField(array $data, string $key): array
    {
        if (!array_key_exists($key, $data) || $data[$key] === null || $data[$key] === '') {
            return [];
        }
        if (!is_array($data[$key])) {
            throw new InvalidArgumentException('卓越评估字段必须是数组：' . $key);
        }
        return $data[$key];
    }

    /** @return array<int,array<string,mixed>> */
    private function hydrateAssessment(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'program_id' => (int) ($row['program_id'] ?? 0),
            'vision' => $this->jsonDecode($row['vision_json'] ?? ''),
            'team' => $this->jsonDecode($row['team_json'] ?? ''),
            'craft' => $this->jsonDecode($row['craft_json'] ?? ''),
            'demo' => $this->jsonDecode($row['demo_json'] ?? ''),
            'ship' => $this->jsonDecode($row['ship_json'] ?? ''),
            'review' => $this->jsonDecode($row['review_json'] ?? ''),
            'secrecy' => (string) ($row['secrecy'] ?? 'internal'),
            'redlines' => array_values($this->jsonDecode($row['redlines_json'] ?? '')),
            'claims' => array_values($this->jsonDecode($row['claims_json'] ?? '')),
            'dri_scopes' => $this->hydrateDriScopes($row['dri_json'] ?? ''),
            'hardware' => $this->jsonDecode($row['hardware_json'] ?? ''),
            'updated_by' => (string) ($row['updated_by'] ?? ''),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
        ];
    }

    /** @return array<string,mixed> */
    private function hydrateReview(array $row): array
    {
        $attendees = $this->jsonDecode($row['attendees_json'] ?? '');
        return [
            'id' => (int) ($row['id'] ?? 0),
            'program_id' => (int) ($row['program_id'] ?? 0),
            'stage_code' => (string) ($row['stage_code'] ?? ''),
            'review_type' => (string) ($row['review_type'] ?? 'product_review'),
            'status' => (string) ($row['status'] ?? 'planned'),
            'scheduled_at' => (string) ($row['scheduled_at'] ?? ''),
            'attendees' => array_values(array_map('strval', $attendees)),
            'attendees_json' => (string) ($row['attendees_json'] ?? ''),
            'note' => (string) ($row['note'] ?? ''),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
        ];
    }

    // ------------------------------------------------------------------
    // 内部：查询 / 事务 / JSON / 校验
    // ------------------------------------------------------------------

    /** @return array<string,mixed> */
    private function fetchFocusItem(int $id): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_rnd_excellence_focus WHERE id=? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            throw new RuntimeException('专注动作不存在：' . $id);
        }
        return $row;
    }

    /** @return array<string,mixed> */
    private function fetchReview(int $id): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_rnd_excellence_review WHERE id=? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            throw new RuntimeException('评审不存在：' . $id);
        }
        return $row;
    }

    /** @param array<int,mixed> $args */
    private function scalar(string $sql, array $args = []): mixed
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($args);
        return $stmt->fetchColumn();
    }

    /**
     * 写审计事件（与主操作同一事务）。event 表缺失/写入异常时静默降级，
     * 保证旧库向后兼容且不阻断主操作。
     *
     * @param array<string,mixed> $payload
     */
    /**
     * 追加审计事件（供其他仓储/Router 复用同一哈希链）。
     *
     * @param array<string, mixed> $payload
     */
    public function appendEvent(int $programId, string $entityType, int $entityId, string $action, string $actor, array $payload, bool $strict = false): bool
    {
        return $this->event($programId, $entityType, $entityId, $action, $actor, $payload, $strict);
    }

    private function event(int $programId, string $entityType, int $entityId, string $action, string $actor, array $payload, bool $strict = false): bool
    {
        try {
            $programId = max(0, $programId);
            $entityType = mb_substr($entityType, 0, 16);
            $entityId = max(0, $entityId);
            $action = mb_substr($action, 0, 40);
            $actor = mb_substr($actor, 0, 80);
            $payloadJson = $this->jsonEncode($this->sanitizeEventPayload($payload));
            if (strlen($payloadJson) > 8000) {
                $payloadJson = $this->jsonEncode(['truncated' => true, 'original_size' => strlen($payloadJson)]);
            }
            $createdAt = $this->now();
            return $this->transaction(function () use ($programId, $entityType, $entityId, $action, $actor, $payloadJson, $createdAt, $strict): bool {
                $headReady = true;
                try {
                    $prevHash = $this->chainHeadHash();
                } catch (Throwable $headError) {
                    AppLog::warning(__FILE__, $headError);
                    if ($strict) {
                        throw new RuntimeException('审计链头不可用，请执行迁移后重试', 0, $headError);
                    }
                    $headReady = false;
                    $prevHash = $this->lastEventHash(false);
                }
                $rowHash = $this->hashEventRow($prevHash, $programId, $entityType, $entityId, $action, $actor, $payloadJson, $createdAt);
                $stmt = $this->pdo->prepare('INSERT INTO sc_rnd_excellence_event (program_id,entity_type,entity_id,action,actor,payload_json,prev_hash,row_hash,created_at) VALUES (?,?,?,?,?,?,?,?,?)');
                $stmt->execute([$programId, $entityType, $entityId, $action, $actor, $payloadJson, $prevHash, $rowHash, $createdAt]);
                if ($headReady) {
                    $this->advanceChainHead($rowHash);
                }
                return true;
            });
        } catch (Throwable $e) {
            // 降级：不记录事件，主操作继续提交；严格模式下由调用方回滚。
            AppLog::warning(__FILE__, $e);
            if ($strict) {
                throw new RuntimeException('审计事件写入失败，请重试或联系管理员', 0, $e);
            }
            return false;
        }
    }

    /** 链头行：INSERT 幂等 + 写锁 + 读取；缺失表/行失败时抛出，由调用方决定降级或回滚。 */
    private function chainHeadHash(): string
    {
        $insert = 'INSERT OR IGNORE INTO sc_rnd_excellence_event_head (chain_name,last_hash,updated_at) VALUES (?,?,?)';
        try {
            $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'mysql') {
                $insert = 'INSERT IGNORE INTO sc_rnd_excellence_event_head (chain_name,last_hash,updated_at) VALUES (?,?,?)';
            }
        } catch (Throwable) {
        }
        $init = $this->pdo->prepare($insert);
        $init->execute([self::CHAIN_NAME, self::GENESIS_HASH, $this->now()]);
        // 先做一次 no-op UPDATE，MySQL 取行锁、SQLite 取写锁，随后读取链头。
        $lock = $this->pdo->prepare('UPDATE sc_rnd_excellence_event_head SET updated_at=updated_at WHERE chain_name=?');
        $lock->execute([self::CHAIN_NAME]);
        $stmt = $this->pdo->prepare('SELECT last_hash FROM sc_rnd_excellence_event_head WHERE chain_name=?');
        $stmt->execute([self::CHAIN_NAME]);
        $hash = $stmt->fetchColumn();
        if ($hash === false || trim((string) $hash) === '') {
            return self::GENESIS_HASH;
        }
        return (string) $hash;
    }

    private function advanceChainHead(string $rowHash): void
    {
        $stmt = $this->pdo->prepare('UPDATE sc_rnd_excellence_event_head SET last_hash=?,updated_at=? WHERE chain_name=?');
        $stmt->execute([$rowHash, $this->now(), self::CHAIN_NAME]);
    }

    /**
     * 审计 payload 脱敏/限量：敏感键替换为 [redacted]，长字符串截断，未知类型丢弃。
     */
    private function sanitizeEventPayload(mixed $value, int $depth = 0): mixed
    {
        if ($depth > 4) {
            return '[truncated]';
        }
        if (is_array($value)) {
            $out = [];
            foreach ($value as $key => $item) {
                $keyString = (string) $key;
                if (preg_match('/(^|_)(pass(word)?|token|secret|api[_-]?key|authorization|cookie|csrf|credential)(_|$)/i', $keyString) === 1) {
                    $out[$key] = '[redacted]';
                    continue;
                }
                $out[$key] = $this->sanitizeEventPayload($item, $depth + 1);
            }
            return $out;
        }
        if (is_string($value)) {
            return mb_strlen($value) > 500 ? mb_substr($value, 0, 500) . '…' : $value;
        }
        if (is_int($value) || is_float($value) || is_bool($value) || $value === null) {
            return $value;
        }
        return '[unsupported]';
    }

    /** 读取最后一条事件 row_hash；无事件返回创世哈希，旧行空哈希返回空串（链重启）。 */    private function lastEventHash(bool $strict = false): string
    {
        try {
            $driver = '';
            try {
                $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            } catch (Throwable) {
                $driver = '';
            }
            // MySQL：锁最后一条事件，尽量串行化链写入；SQLite 由写事务/库锁串行化。
            $sql = 'SELECT row_hash FROM sc_rnd_excellence_event ORDER BY id DESC LIMIT 1' . ($driver === 'mysql' ? ' FOR UPDATE' : '');
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute();
            $hash = $stmt->fetchColumn();
            if ($hash === false) {
                return self::GENESIS_HASH;
            }
            return (string) $hash;
        } catch (Throwable $e) {
            if ($strict) {
                throw new RuntimeException('审计链头读取失败，已阻止写入', 0, $e);
            }
            return self::GENESIS_HASH;
        }
    }

    private function hashEventRow(string $prevHash, int $programId, string $entityType, int $entityId, string $action, string $actor, string $payloadJson, string $createdAt): string
    {
        return hash('sha256', implode('|', [
            $prevHash,
            (string) $programId,
            $entityType,
            (string) $entityId,
            $action,
            $actor,
            $payloadJson,
            $this->canonicalTimestamp($createdAt),
        ]));
    }

    /** MySQL DATETIME(3) 读回带毫秒时，按秒级规范化后再入哈希，保证读写一致。 */
    private function canonicalTimestamp(string $value): string
    {
        if (preg_match('/^(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})/', $value, $matches) === 1) {
            return $matches[1];
        }
        return $value;
    }

    private function isUniqueViolation(PDOException $e): bool
    {
        $code = (string) $e->getCode();
        if ($code === '23000' || $code === '23505') {
            return true;
        }
        $message = strtolower($e->getMessage());
        return str_contains($message, 'unique constraint') || str_contains($message, 'duplicate entry');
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

    private function jsonEncode(array $value): string
    {
        $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return is_string($json) ? $json : '{}';
    }

    /** @return array<string,mixed> */
    private function jsonDecode(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if (!is_string($value) || trim($value) === '') {
            return [];
        }
        $decoded = json_decode($value, true);
        return is_array($decoded) ? $decoded : [];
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

    private function optionalText(array $input, string $key): string
    {
        return trim((string) ($input[$key] ?? ''));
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

    /** @return list<string> */
    private function stringList(mixed $value, string $label): array
    {
        if ($value === null || $value === '') {
            return [];
        }
        $items = [];
        if (is_array($value)) {
            $items = $value;
        } elseif (is_string($value)) {
            $items = preg_split('/[,，;；]+/', $value) ?: [];
        } else {
            throw new InvalidArgumentException($label . '必须为数组');
        }
        $out = [];
        foreach ($items as $item) {
            if (is_array($item) || is_object($item)) {
                throw new InvalidArgumentException($label . '元素必须为字符串');
            }
            $text = trim((string) $item);
            if ($text !== '' && !in_array($text, $out, true)) {
                $out[] = mb_substr($text, 0, 120);
            }
        }
        return $out;
    }

    private function craftScore(mixed $value, string $label): float
    {
        if (!is_numeric($value)) {
            throw new InvalidArgumentException($label . '必须为 0-5 的数字');
        }
        $score = (float) $value;
        if ($score < 0 || $score > 5) {
            throw new InvalidArgumentException($label . '必须在 0-5 之间');
        }
        return round($score, 1);
    }

    private function nonNegativeInt(mixed $value, string $label): int
    {
        if ($value === null || $value === '') {
            return 0;
        }
        if (!is_numeric($value)) {
            throw new InvalidArgumentException($label . '必须为非负整数');
        }
        $number = (int) round((float) $value);
        if ($number < 0) {
            throw new InvalidArgumentException($label . '不能为负数');
        }
        return $number;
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

    private function dateLike(mixed $value, string $label): ?string
    {
        if ($value === null) {
            return null;
        }
        $text = trim((string) $value);
        if ($text === '') {
            return null;
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $text, $m) === 1) {
            if (!checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                throw new InvalidArgumentException($label . '日期非法：' . $text);
            }
            return $text;
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})(?::(\d{2}))?$/', $text, $m) === 1) {
            if (!checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || (int) $m[4] > 23 || (int) $m[5] > 59 || (int) ($m[6] ?? 0) > 59) {
                throw new InvalidArgumentException($label . '时间非法：' . $text);
            }
            return sprintf('%s-%s-%s %s:%s:%s', $m[1], $m[2], $m[3], $m[4], $m[5], $m[6] ?? '00');
        }
        throw new InvalidArgumentException($label . '需为 Y-m-d 或 Y-m-d H:i:s：' . $text);
    }

    private function dateTimeRequired(mixed $value, string $label): string
    {
        $normalized = $this->dateLike($value, $label);
        if ($normalized === null) {
            throw new InvalidArgumentException($label . '不能为空');
        }
        return strlen($normalized) === 10 ? $normalized . ' 00:00:00' : $normalized;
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
