<?php
declare(strict_types=1);

/**
 * Unified cross-role issue repository.
 * 统一问题主干：来源渠道 + 类型化 + 双层状态 + 关系 + 时间线 + SLA + 待办。
 */
final class PdoIssueRepository
{
    public const TYPES = [
        'customer' => '客户问题',
        'order' => '订单异常',
        'quality' => '质检/质量',
        'bom' => 'BOM/项目',
        'dispute' => '交易纠纷',
        'other' => '其他问题',
    ];

    public const SCOPES = [
        'buyer' => '买家',
        'seller' => '卖家',
        'merchant' => '商家',
        'enterprise' => '企业',
        'platform' => '平台',
    ];

    public const PRIORITIES = ['low' => '低', 'normal' => '普通', 'high' => '高', 'urgent' => '紧急'];
    public const SEVERITIES = ['S1' => 'S1 致命', 'S2' => 'S2 严重', 'S3' => 'S3 一般', 'S4' => 'S4 轻微'];

    /** status => [label, category, closes] */
    public const STATUSES = [
        'triage' => ['待分诊', 'triage', false],
        'todo' => ['待处理', 'todo', false],
        'in_progress' => ['处理中', 'in_progress', false],
        'waiting' => ['等待中', 'in_progress', false],
        'verifying' => ['待验证', 'in_progress', false],
        'done' => ['已解决', 'done', true],
        'canceled' => ['已取消', 'canceled', true],
        'duplicate' => ['重复问题', 'canceled', true],
    ];

    /** @var array<string,list<string>> */
    public const TRANSITIONS = [
        'triage' => ['todo', 'in_progress', 'canceled', 'duplicate'],
        'todo' => ['in_progress', 'waiting', 'verifying', 'done', 'canceled'],
        'in_progress' => ['waiting', 'verifying', 'done', 'todo', 'canceled'],
        'waiting' => ['in_progress', 'verifying', 'done', 'canceled'],
        'verifying' => ['done', 'in_progress', 'canceled'],
        'done' => ['todo'],
        'canceled' => ['todo'],
        'duplicate' => ['todo'],
    ];

    /** @var array<string,int> */
    private const SLA_HOURS = ['low' => 72, 'normal' => 24, 'high' => 8, 'urgent' => 2];
    /** @var array<string,int> */
    private const SLA_SEVERITY_HOURS = ['S1' => 2, 'S2' => 8, 'S3' => 24, 'S4' => 72];

    public function __construct(private readonly PDO $pdo)
    {
    }

    private ?bool $plainDescription = null;

    private function hasPlainDescription(): bool
    {
        if ($this->plainDescription !== null) { return $this->plainDescription; }
        try {
            $this->pdo->query('SELECT description_plain FROM sc_issue LIMIT 0');
            $this->plainDescription = true;
        } catch (Throwable) {
            $this->plainDescription = false;
        }
        return $this->plainDescription;
    }

    /** 默认路由：按问题类型/角色/优先级分配到队列。 */
    public static function routeQueue(string $type, string $scope, string $priority, string $severity): string
    {
        if (in_array($priority, ['urgent', 'high'], true) || $severity === 'S1') { return 'escalation'; }
        return match ($type) {
            'quality' => 'quality',
            'order' => 'order_ops',
            'bom' => 'supply_chain',
            'dispute' => 'risk_control',
            'customer' => $scope === 'enterprise' ? 'enterprise_service' : 'customer_service',
            default => 'triage',
        };
    }

    /** @return array<string,mixed>|null */
    public function slaInfo(int $issueId): ?array
    {
        try {
            $stmt = $this->pdo->prepare('SELECT * FROM sc_issue_sla WHERE issue_id=?');
            $stmt->execute([$issueId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return is_array($row) ? $row : null;
        } catch (Throwable) { return null; }
    }

    public function hasSlaTable(): bool
    {
        try { return $this->pdo->query('SELECT 1 FROM sc_issue_sla LIMIT 1') !== false; } catch (Throwable) { return false; }
    }

    private function ensureSlaSnapshot(int $issueId): void
    {
        try {
            $issue = $this->find($issueId);
            if ($issue === null) { return; }
            $exists = $this->pdo->prepare('SELECT 1 FROM sc_issue_sla WHERE issue_id=?');
            $exists->execute([$issueId]);
            if ($exists->fetchColumn() !== false) { return; }
            $first = date('Y-m-d H:i:s', strtotime((string) $issue['created_at']) + min(self::SLA_HOURS[(string) $issue['priority']] ?? 24, self::SLA_SEVERITY_HOURS[(string) $issue['severity']] ?? 24) * 3600);
            $stmt = $this->pdo->prepare('INSERT INTO sc_issue_sla (issue_id,policy_code,first_response_due_at,resolution_due_at,first_response_at,resolved_at) VALUES (?,?,?,?,?,?)');
            $stmt->execute([$issueId, 'default-v1', $first, $issue['sla_due_at'], $issue['first_response_at'], $issue['resolved_at']]);
        } catch (Throwable) { /* optional 091 table */ }
    }

    public function pauseSla(int $issueId, ?int $actorId, string $reason = ''): bool
    {
        $this->ensureSlaSnapshot($issueId);
        $stmt = $this->pdo->prepare('UPDATE sc_issue_sla SET paused_at=COALESCE(paused_at,CURRENT_TIMESTAMP), pause_reason=? WHERE issue_id=? AND paused_at IS NULL');
        $stmt->execute([mb_substr($reason, 0, 255), $issueId]);
        if ($stmt->rowCount() > 0) {
            $this->event($issueId, $actorId, 'sla_paused', [], ['reason' => $reason], 'SLA 暂停');
            return true;
        }
        return false;
    }

    public function resumeSla(int $issueId, ?int $actorId, string $reason = ''): bool
    {
        $info = $this->slaInfo($issueId);
        if ($info === null || empty($info['paused_at'])) { return false; }
        $paused = max(0, time() - (int) strtotime((string) $info['paused_at']));
        $seconds = (int) ($info['paused_seconds'] ?? 0) + $paused;
        $own = !$this->pdo->inTransaction();
        if ($own) { $this->pdo->beginTransaction(); }
        try {
            // 条件更新防并发双重恢复：只有仍处于暂停态的那次调用才能结算 paused_seconds。
            $stmt = $this->pdo->prepare('UPDATE sc_issue_sla SET paused_at=NULL, paused_seconds=?, pause_reason=NULL WHERE issue_id=? AND paused_at IS NOT NULL');
            $stmt->execute([$seconds, $issueId]);
            if ($stmt->rowCount() < 1) {
                if ($own) { $this->pdo->commit(); }
                return false;
            }
            $due = strtotime((string) ($info['resolution_due_at'] ?? '')) + $paused;
            if ($due > 0) {
                $this->pdo->prepare('UPDATE sc_issue SET sla_due_at=? WHERE id=?')->execute([date('Y-m-d H:i:s', $due), $issueId]);
                $this->pdo->prepare('UPDATE sc_issue_sla SET resolution_due_at=? WHERE issue_id=?')->execute([date('Y-m-d H:i:s', $due), $issueId]);
            }
            $this->event($issueId, $actorId, 'sla_resumed', [], ['paused_seconds' => $seconds], $reason !== '' ? $reason : 'SLA 恢复');
            if ($own) { $this->pdo->commit(); }
        } catch (Throwable $e) {
            if ($own && $this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
        return true;
    }

    /** CSAT：关闭后邀请，唯一 token；返回 token 或 null。 */
    public function inviteCsat(int $issueId): ?string
    {
        try {
            $exists = $this->pdo->prepare('SELECT token FROM sc_issue_csat WHERE issue_id=?');
            $exists->execute([$issueId]);
            $token = $exists->fetchColumn();
            if ($token !== false) { return (string) $token; }
            $token = bin2hex(random_bytes(24));
            $this->pdo->prepare('INSERT INTO sc_issue_csat (issue_id,token,invited_at) VALUES (?,?,CURRENT_TIMESTAMP)')->execute([$issueId, $token]);
            return $token;
        } catch (Throwable) { return null; }
    }

    public function submitCsat(string $token, int $score, string $comment = ''): bool
    {
        if ($score < 1 || $score > 5) { throw new InvalidArgumentException('满意度评分必须为 1-5'); }
        $stmt = $this->pdo->prepare('UPDATE sc_issue_csat SET score=?, comment=?, submitted_at=CURRENT_TIMESTAMP WHERE token=? AND submitted_at IS NULL');
        $stmt->execute([$score, mb_substr($comment, 0, 2000), $token]);
        return $stmt->rowCount() > 0;
    }

    /** @return array<string,mixed>|null */
    public function csatForIssue(int $issueId): ?array
    {
        try {
            $stmt = $this->pdo->prepare('SELECT * FROM sc_issue_csat WHERE issue_id=?');
            $stmt->execute([$issueId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return is_array($row) ? $row : null;
        } catch (Throwable) { return null; }
    }

    /** @return array<string,mixed>|null */
    public function csatByToken(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{48}$/', $token)) { return null; }
        try {
            $stmt = $this->pdo->prepare('SELECT c.*, i.issue_no, i.title FROM sc_issue_csat c LEFT JOIN sc_issue i ON i.id=c.issue_id WHERE c.token=? LIMIT 1');
            $stmt->execute([$token]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return is_array($row) ? $row : null;
        } catch (Throwable) { return null; }
    }

    /** SLA 升级扫描：仅更新侧表与事件，不删除数据。 @return array<int,array<string,mixed>> */
    public function sweepSla(bool $apply = false): array
    {
        if (!$this->hasSlaTable()) { return []; }
        $rows = $this->pdo->query("SELECT s.*, i.issue_no, i.state, i.status_code, i.sla_due_at FROM sc_issue_sla s JOIN sc_issue i ON i.id=s.issue_id WHERE i.state='open' AND s.paused_at IS NULL AND s.escalation_level < 3")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $out = [];
        $now = time();
        $own = $apply && $rows !== [] && !$this->pdo->inTransaction();
        if ($own) { $this->pdo->beginTransaction(); }
        try {
            foreach ($rows as $row) {
                $due = strtotime((string) ($row['resolution_due_at'] ?: $row['sla_due_at'] ?: ''));
                if ($due === false) { continue; }
                $level = $now >= $due ? 3 : ($now >= $due - 3600 ? 2 : ($now >= $due - 14400 ? 1 : 0));
                if ($level <= (int) ($row['escalation_level'] ?? 0)) { continue; }
                if (!$apply) {
                    $out[] = ['issue_id' => (int) $row['issue_id'], 'issue_no' => (string) ($row['issue_no'] ?? ''), 'level' => $level];
                    continue;
                }
                // 选择与落库之间问题可能已关闭：更新条件再次校验 state，避免给已关闭问题记升级。
                $upd = $this->pdo->prepare("UPDATE sc_issue_sla SET escalation_level=?, last_escalated_at=CURRENT_TIMESTAMP WHERE issue_id=? AND escalation_level<? AND EXISTS (SELECT 1 FROM sc_issue WHERE id=? AND state='open')");
                $upd->execute([$level, (int) $row['issue_id'], $level, (int) $row['issue_id']]);
                if ($upd->rowCount() > 0) {
                    $this->event((int) $row['issue_id'], null, 'sla_escalated', ['level' => (int) $row['escalation_level']], ['level' => $level], 'SLA 升级到 L' . $level);
                    $out[] = ['issue_id' => (int) $row['issue_id'], 'issue_no' => (string) ($row['issue_no'] ?? ''), 'level' => $level];
                }
            }
            if ($own) { $this->pdo->commit(); }
        } catch (Throwable $e) {
            if ($own && $this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
        return $out;
    }

    /** @param array<string,mixed> $data */
    public function create(array $data, ?int $actorId = null, bool $seedTrace = true): int
    {
        $title = trim((string) ($data['title'] ?? ''));
        $description = trim((string) ($data['description'] ?? ''));
        if (RichText::isRich($description)) {
            $description = RichText::sanitize($description, 20000);
        }
        if ($title === '' || mb_strlen($title) > 200) { throw new InvalidArgumentException('问题标题不能为空且不超过 200 字'); }
        if ($description === '' || RichText::plainText($description) === '' || mb_strlen(RichText::plainText($description), 'UTF-8') > 20000) { throw new InvalidArgumentException('问题描述不能为空且不超过 20000 字'); }
        $type = (string) ($data['issue_type'] ?? 'customer');
        if (!isset(self::TYPES[$type])) { $type = 'other'; }
        $scope = (string) ($data['scope_type'] ?? 'buyer');
        if (!isset(self::SCOPES[$scope])) { $scope = 'buyer'; }
        $priority = (string) ($data['priority'] ?? 'normal');
        if (!isset(self::PRIORITIES[$priority])) { $priority = 'normal'; }
        $severity = strtoupper((string) ($data['severity'] ?? 'S3'));
        if (!isset(self::SEVERITIES[$severity])) { $severity = 'S3'; }
        $idempotency = trim((string) ($data['idempotency_key'] ?? ''));
        if ($idempotency !== '' && !preg_match('/^[A-Za-z0-9:_-]{8,64}$/', $idempotency)) {
            throw new InvalidArgumentException('幂等键非法');
        }
        if ($idempotency !== '') {
            $stmt = $this->pdo->prepare('SELECT id FROM sc_issue WHERE idempotency_key=? LIMIT 1');
            $stmt->execute([hash('sha256', $idempotency)]);
            $existing = $stmt->fetchColumn();
            if ($existing !== false) { return (int) $existing; }
        }
        $slaHours = min(self::SLA_HOURS[$priority], self::SLA_SEVERITY_HOURS[$severity]);
        $slaDue = date('Y-m-d H:i:s', time() + $slaHours * 3600);
        $no = 'ISS-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
        $labels = $this->normalizeLabels($data['labels'] ?? []);
        $queueCode = trim((string) ($data['queue_code'] ?? ''));
        if ($queueCode === '') { $queueCode = self::routeQueue($type, $scope, $priority, $severity); }
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare('INSERT INTO sc_issue (issue_no,issue_type,scope_type,owner_party_id,title,description,source_channel,source_ref_type,source_ref_id,reporter_user_id,reporter_role,reporter_contact,assignee_user_id,queue_code,priority,severity,status_code,state,labels_json,sla_due_at,idempotency_key) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
            $stmt->execute([
                $no, $type, $scope,
                isset($data['owner_party_id']) && (int) $data['owner_party_id'] > 0 ? (int) $data['owner_party_id'] : null,
                $title, $description,
                trim((string) ($data['source_channel'] ?? 'web')) ?: 'web',
                trim((string) ($data['source_ref_type'] ?? '')) ?: null,
                trim((string) ($data['source_ref_id'] ?? '')) ?: null,
                isset($data['reporter_user_id']) && (int) $data['reporter_user_id'] > 0 ? (int) $data['reporter_user_id'] : $actorId,
                trim((string) ($data['reporter_role'] ?? $scope)) ?: $scope,
                trim((string) ($data['reporter_contact'] ?? '')) ?: null,
                isset($data['assignee_user_id']) && (int) $data['assignee_user_id'] > 0 ? (int) $data['assignee_user_id'] : null,
                $queueCode,
                $priority, $severity,
                isset($data['assignee_user_id']) && (int) $data['assignee_user_id'] > 0 ? 'todo' : 'triage',
                'open', $labels === [] ? null : json_encode($labels, JSON_UNESCAPED_UNICODE), $slaDue,
                $idempotency !== '' ? hash('sha256', $idempotency) : null,
            ]);
            $id = (int) $this->pdo->lastInsertId();
            $reporter = (int) ($data['reporter_user_id'] ?? $actorId ?? 0);
            if ($reporter > 0) { $this->watch($id, $reporter); }
            $this->event($id, $actorId, 'created', [], ['status_code' => 'triage', 'priority' => $priority, 'severity' => $severity], '创建问题');
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            // 并发幂等创建：另一个请求已插入相同 idempotency_key，返回既有问题。
            if ($idempotency !== '' && $e instanceof PDOException && (string) $e->getCode() === '23000') {
                $stmt = $this->pdo->prepare('SELECT id FROM sc_issue WHERE idempotency_key=? LIMIT 1');
                $stmt->execute([hash('sha256', $idempotency)]);
                $existing = $stmt->fetchColumn();
                if ($existing !== false) { return (int) $existing; }
            }
            throw $e;
        }
        try { $this->ensureSlaSnapshot($id); } catch (Throwable) { /* optional 091 */ }
        if (!empty($data['assignee_user_id'])) {
            $this->assign($id, (int) $data['assignee_user_id'], $actorId);
        }
        // 提报即进入问题追踪表：自动生成首条 Trace（已有 Trace 时幂等跳过）。
        if ($seedTrace) {
            try { $this->ensureTraceSeed($id, $actorId); } catch (Throwable) { /* Trace 初始化失败不影响问题创建 */ }
        }
        return $id;
    }

    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_issue WHERE id=?');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->decorate($row) : null;
    }

    public function findByNo(string $issueNo): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_issue WHERE issue_no=?');
        $stmt->execute([trim($issueNo)]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->decorate($row) : null;
    }

    public function findBySource(string $refType, string $refId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_issue WHERE source_ref_type=? AND source_ref_id=? ORDER BY id DESC LIMIT 1');
        $stmt->execute([trim($refType), trim($refId)]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->decorate($row) : null;
    }

    /** @param array<string,string> $filters */
    public function listForUser(int $userId, string $role, array $filters = [], int $limit = 300): array
    {
        $where = [];
        $args = [];
        if ($role !== 'admin') {
            $where[] = '(reporter_user_id=? OR assignee_user_id=? OR id IN (SELECT issue_id FROM sc_issue_watcher WHERE user_id=?))';
            $args[] = $userId; $args[] = $userId; $args[] = $userId;
        }
        $status = trim((string) ($filters['status'] ?? ''));
        if ($status === 'open') { $where[] = "state='open'"; }
        elseif ($status === 'closed') { $where[] = "state='closed'"; }
        elseif ($status !== '' && isset(self::STATUSES[$status])) { $where[] = 'status_code=?'; $args[] = $status; }
        $priority = trim((string) ($filters['priority'] ?? ''));
        if (isset(self::PRIORITIES[$priority])) { $where[] = 'priority=?'; $args[] = $priority; }
        $scope = trim((string) ($filters['scope'] ?? ''));
        if (isset(self::SCOPES[$scope])) { $where[] = 'scope_type=?'; $args[] = $scope; }
        $type = trim((string) ($filters['type'] ?? ''));
        if (isset(self::TYPES[$type])) { $where[] = 'issue_type=?'; $args[] = $type; }
        $assignee = trim((string) ($filters['assignee'] ?? ''));
        if ($assignee === '0') { $where[] = 'assignee_user_id IS NULL'; }
        elseif ($assignee !== '' && ctype_digit($assignee)) { $where[] = 'assignee_user_id=?'; $args[] = (int) $assignee; }
        if (($filters['overdue'] ?? '') === '1' || ($filters['sla'] ?? '') === 'breached') {
            $where[] = "state='open' AND sla_due_at IS NOT NULL AND sla_due_at<CURRENT_TIMESTAMP";
        }
        if (trim((string) ($filters['sla'] ?? '')) === 'at_risk') {
            // 在 SQL 层过滤，避免“先 LIMIT 再 PHP 过滤”漏掉排在后面的临期问题。
            $where[] = "state='open' AND sla_due_at IS NOT NULL AND sla_due_at>? AND sla_due_at<=?";
            $args[] = date('Y-m-d H:i:s');
            $args[] = date('Y-m-d H:i:s', time() + 7200);
        }
        $completeness = trim((string) ($filters['completeness'] ?? ''));
        if ($completeness !== '') {
            if ($this->hasW5H2()) {
                $expr = 'COALESCE((SELECT completeness FROM sc_issue_5w2h w WHERE w.issue_id=sc_issue.id),0)';
                $where[] = match ($completeness) {
                    'missing' => "{$expr}=0",
                    'incomplete' => "{$expr}>0 AND {$expr}<100",
                    'complete' => "{$expr}>=100",
                    default => '1=1',
                };
            } elseif ($completeness !== 'missing') {
                // 没有 5W2H 表时所有问题都视为缺失，不完整/完整过滤结果为空。
                $where[] = '1=0';
            }
        }
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $where[] = "(title LIKE ? ESCAPE '!' OR description LIKE ? ESCAPE '!' OR issue_no LIKE ? ESCAPE '!')";
            $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
            $args[] = $like; $args[] = $like; $args[] = $like;
        }
        $select = $this->hasW5H2()
            ? 'SELECT sc_issue.*, (SELECT completeness FROM sc_issue_5w2h w WHERE w.issue_id=sc_issue.id) AS w5h2_completeness FROM sc_issue'
            : 'SELECT sc_issue.*, NULL AS w5h2_completeness FROM sc_issue';
        $limit = max(1, min(5000, $limit));
        $sql = $select . ($where === [] ? '' : ' WHERE ' . implode(' AND ', $where))
            . " ORDER BY CASE state WHEN 'open' THEN 0 ELSE 1 END, CASE priority WHEN 'urgent' THEN 4 WHEN 'high' THEN 3 WHEN 'normal' THEN 2 ELSE 1 END DESC, sla_due_at IS NULL, sla_due_at ASC, id DESC LIMIT " . $limit;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($args);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $rows = array_map(fn (array $r): array => $this->decorate($r), $rows);        if ($rows !== [] && $this->hasTrace()) {
            $ids = array_map(static fn (array $r): int => (int) $r['id'], $rows);
            $traceStats = $this->traceStatsMap($ids);
            foreach ($rows as &$row) {
                $stat = $traceStats[(int) $row['id']] ?? null;
                $row['trace_total'] = (int) ($stat['total'] ?? 0);
                $row['trace_done'] = (int) ($stat['done'] ?? 0);
                $row['trace_blocked'] = (int) ($stat['blocked'] ?? 0);
                $row['trace_key'] = (int) ($stat['key'] ?? 0);
            }
            unset($row);
        }
        return $rows;
    }

    public function summary(int $userId = 0, string $role = 'admin'): array
    {
        $where = '';
        $args = [];
        if ($role !== 'admin' && $userId > 0) {
            $where = ' WHERE (reporter_user_id=? OR assignee_user_id=? OR id IN (SELECT issue_id FROM sc_issue_watcher WHERE user_id=?))';
            $args = [$userId, $userId, $userId];
        }
        $r = $this->pdo->prepare("SELECT COUNT(*) total,
            COALESCE(SUM(state='open'),0) open_count,
            COALESCE(SUM(state='open' AND status_code='triage'),0) triage,
            COALESCE(SUM(state='open' AND sla_due_at IS NOT NULL AND sla_due_at<CURRENT_TIMESTAMP),0) overdue,
            COALESCE(SUM(state='closed'),0) closed
            FROM sc_issue{$where}");
        $r->execute($args);
        $row = $r->fetch(PDO::FETCH_ASSOC) ?: [];
        return ['total' => (int) ($row['total'] ?? 0), 'open' => (int) ($row['open_count'] ?? 0), 'triage' => (int) ($row['triage'] ?? 0), 'overdue' => (int) ($row['overdue'] ?? 0), 'closed' => (int) ($row['closed'] ?? 0)];
    }

    /** @return array<int,array<string,mixed>> */
    public function notes(int $issueId, bool $includeInternal = false): array
    {
        $sql = 'SELECT * FROM sc_issue_note WHERE issue_id=?' . ($includeInternal ? '' : " AND note_type='public'") . ' ORDER BY id ASC LIMIT 500';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$issueId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as &$r) { $r['meta'] = $r['meta_json'] ? (json_decode((string) $r['meta_json'], true) ?: []) : []; unset($r['meta_json']); }
        return $rows;
    }

    /** @return array<int,array<string,mixed>> */
    public function events(int $issueId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_issue_event WHERE issue_id=? ORDER BY id ASC LIMIT 500');
        $stmt->execute([$issueId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as &$r) { $r['from'] = $r['from_json'] ? (json_decode((string) $r['from_json'], true) ?: []) : []; $r['to'] = $r['to_json'] ? (json_decode((string) $r['to_json'], true) ?: []) : []; unset($r['from_json'], $r['to_json']); }
        return $rows;
    }

    public function addNote(int $issueId, ?int $userId, string $body, string $type = 'public', array $meta = []): int
    {
        $body = RichText::sanitize(trim($body), 10000);
        if (RichText::plainText($body) === '' && preg_match('/<\s*(img|video|audio)\b/i', $body) !== 1) { throw new InvalidArgumentException('评论内容不能为空'); }
        if (mb_strlen(RichText::plainText($body), 'UTF-8') > 10000) { throw new InvalidArgumentException('评论过长'); }
        if (!in_array($type, ['public', 'internal'], true)) { throw new InvalidArgumentException('评论类型非法'); }
        $issue = $this->find($issueId);
        if ($issue === null || (string) $issue['state'] === 'closed') { throw new RuntimeException('问题不存在或已关闭'); }
        $own = !$this->pdo->inTransaction();
        if ($own) { $this->pdo->beginTransaction(); }
        try {
            $stmt = $this->pdo->prepare('INSERT INTO sc_issue_note (issue_id,user_id,note_type,body,meta_json) VALUES (?,?,?,?,?)');
            $stmt->execute([$issueId, $userId, $type, $body, $meta === [] ? null : json_encode($meta, JSON_UNESCAPED_UNICODE)]);
            $id = (int) $this->pdo->lastInsertId();
            $this->pdo->prepare('UPDATE sc_issue SET first_response_at=COALESCE(first_response_at,CURRENT_TIMESTAMP),updated_at=CURRENT_TIMESTAMP WHERE id=?')->execute([$issueId]);
            $this->event($issueId, $userId, 'note_added', [], ['note_id' => $id, 'type' => $type], $type === 'internal' ? '内部备注' : '公开回复');
            if ($own) { $this->pdo->commit(); }
            $this->notifyStakeholders($issueId, $userId, 'note:' . $id);
            return $id;
        } catch (Throwable $e) { if ($own && $this->pdo->inTransaction()) { $this->pdo->rollBack(); } throw $e; }
    }

    public function assign(int $issueId, int $assigneeId, ?int $actorId = null): void
    {
        if ($assigneeId < 1) { throw new InvalidArgumentException('处理人非法'); }
        $issue = $this->find($issueId);
        if ($issue === null) { throw new RuntimeException('问题不存在'); }
        $own = !$this->pdo->inTransaction();
        if ($own) { $this->pdo->beginTransaction(); }
        try {
            $this->pdo->prepare('UPDATE sc_issue SET assignee_user_id=?, status_code=CASE WHEN status_code=\'triage\' THEN \'todo\' ELSE status_code END, updated_at=CURRENT_TIMESTAMP WHERE id=?')->execute([$assigneeId, $issueId]);
            $this->watch($issueId, $assigneeId);
            $this->event($issueId, $actorId, 'assigned', ['assignee_user_id' => $issue['assignee_user_id'] ?? null], ['assignee_user_id' => $assigneeId], '分派问题');
            $this->todo($assigneeId, $issueId, 'assigned', 'issue:' . $issueId . ':assigned:' . $assigneeId);
            $this->notify($assigneeId, $issue, 'issue_assigned', ['issue_no' => (string) $issue['issue_no'], 'title' => (string) $issue['title'], 'link' => '/issues/' . $issueId]);
            if ($own) { $this->pdo->commit(); }
        } catch (Throwable $e) { if ($own && $this->pdo->inTransaction()) { $this->pdo->rollBack(); } throw $e; }
    }

    public function transition(int $issueId, string $status, ?int $actorId = null, string $note = '', bool $force = false): void
    {
        if (!isset(self::STATUSES[$status])) { throw new InvalidArgumentException('状态非法'); }
        $issue = $this->find($issueId);
        if ($issue === null) { throw new RuntimeException('问题不存在'); }
        $from = (string) $issue['status_code'];
        if ($from !== $status && !in_array($status, self::TRANSITIONS[$from] ?? [], true)) {
            throw new RuntimeException('状态流转不允许');
        }
        $forcedMissing = null;
        // 5W2H 闭环门禁：进入 done 前必须补齐七维画像、根因、纠正措施与验证结果。
        if ($status === 'done' && $this->hasW5H2()) {
            $gate = Issue5W2H::closureGate($this->w5h2For($issueId, $issue));
            if (!$gate['ok']) {
                if (!$force) {
                    throw new RuntimeException('闭环资料不完整：' . implode('、', $gate['missing']));
                }
                $forcedMissing = $gate['missing'];
            }
        }
        $closes = (bool) self::STATUSES[$status][2];
        $own = !$this->pdo->inTransaction();
        if ($own) { $this->pdo->beginTransaction(); }
        try {
            $stmt = $this->pdo->prepare("UPDATE sc_issue SET status_code=?, state=?, resolved_at=CASE WHEN ?='done' THEN COALESCE(resolved_at,CURRENT_TIMESTAMP) ELSE resolved_at END, closed_at=CASE WHEN ?=1 THEN COALESCE(closed_at,CURRENT_TIMESTAMP) ELSE NULL END, reopen_count=reopen_count+CASE WHEN ?='todo' AND state='closed' THEN 1 ELSE 0 END, updated_at=CURRENT_TIMESTAMP WHERE id=? AND status_code=? AND state=?");
            $stmt->bindValue(1, $status, PDO::PARAM_STR);
            $stmt->bindValue(2, $closes ? 'closed' : 'open', PDO::PARAM_STR);
            $stmt->bindValue(3, $status, PDO::PARAM_STR);
            $stmt->bindValue(4, $closes ? 1 : 0, PDO::PARAM_INT);
            $stmt->bindValue(5, $status, PDO::PARAM_STR);
            $stmt->bindValue(6, $issueId, PDO::PARAM_INT);
            $stmt->bindValue(7, $from, PDO::PARAM_STR);
            $stmt->bindValue(8, (string) $issue['state'], PDO::PARAM_STR);
            $stmt->execute();
            if ($stmt->rowCount() < 1) {
                throw new RuntimeException('问题状态已变化，请刷新后重试');
            }
            $this->event($issueId, $actorId, 'status_changed', ['status_code' => $from], ['status_code' => $status], $note !== '' ? mb_substr($note, 0, 500) : '状态变更');
            if ($forcedMissing !== null) {
                $this->event($issueId, $actorId, 'closure_forced', ['missing' => $forcedMissing], ['status_code' => $status], '强制关闭：闭环资料不完整');
            }
            if ($this->hasW5H2()) {
                if ($status === 'done') {
                    $this->pdo->prepare("UPDATE sc_issue_5w2h SET closed_by=?, closed_at=COALESCE(closed_at,CURRENT_TIMESTAMP), updated_by=?, updated_at=CURRENT_TIMESTAMP WHERE issue_id=?")->execute([$actorId, $actorId, $issueId]);
                } elseif ((string) $issue['state'] === 'closed' && in_array($status, ['todo', 'in_progress'], true)) {
                    $this->pdo->prepare("UPDATE sc_issue_5w2h SET closed_at=NULL, closed_by=NULL, verify_result='pending', updated_at=CURRENT_TIMESTAMP WHERE issue_id=?")->execute([$issueId]);
                }
            }
            if ($own) { $this->pdo->commit(); }
        } catch (Throwable $e) {
            if ($own && $this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
        $this->notifyStakeholders($issueId, $actorId, 'status:' . $status . ':' . $issueId);
    }

    public function setPriority(int $issueId, string $priority, string $severity, ?int $actorId = null): void
    {
        if (!isset(self::PRIORITIES[$priority])) { throw new InvalidArgumentException('优先级非法'); }
        $severity = strtoupper($severity);
        if (!isset(self::SEVERITIES[$severity])) { throw new InvalidArgumentException('严重度非法'); }
        $issue = $this->find($issueId);
        if ($issue === null) { throw new RuntimeException('问题不存在'); }
        $hours = min(self::SLA_HOURS[$priority], self::SLA_SEVERITY_HOURS[$severity]);
        $this->pdo->prepare('UPDATE sc_issue SET priority=?,severity=?,sla_due_at=?,updated_at=CURRENT_TIMESTAMP WHERE id=?')->execute([$priority, $severity, date('Y-m-d H:i:s', time() + $hours * 3600), $issueId]);
        $this->event($issueId, $actorId, 'priority_changed', ['priority' => $issue['priority'], 'severity' => $issue['severity']], ['priority' => $priority, 'severity' => $severity], '优先级/严重度调整');
    }

    public function toggleWatch(int $issueId, int $userId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM sc_issue_watcher WHERE issue_id=? AND user_id=?');
        $stmt->execute([$issueId, $userId]);
        if ($stmt->fetchColumn() !== false) {
            $this->pdo->prepare('DELETE FROM sc_issue_watcher WHERE issue_id=? AND user_id=?')->execute([$issueId, $userId]);
            return false;
        }
        $this->watch($issueId, $userId);
        return true;
    }

    public function isWatcher(int $issueId, int $userId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM sc_issue_watcher WHERE issue_id=? AND user_id=?');
        $stmt->execute([$issueId, $userId]);
        return $stmt->fetchColumn() !== false;
    }

    public function canView(array $issue, int $userId, string $role): bool
    {
        if ($role === 'admin') { return true; }
        if ($userId < 1) { return false; }
        if ((int) ($issue['reporter_user_id'] ?? 0) === $userId || (int) ($issue['assignee_user_id'] ?? 0) === $userId) { return true; }
        return $this->isWatcher((int) $issue['id'], $userId);
    }

    public function addLink(int $issueId, int $linkedId, string $relation, ?int $actorId = null): void
    {
        if ($issueId === $linkedId || $linkedId < 1) { throw new InvalidArgumentException('关联问题非法'); }
        if (!in_array($relation, ['related', 'duplicate', 'blocks', 'blocked_by'], true)) { throw new InvalidArgumentException('关联类型非法'); }
        if ($this->find($linkedId) === null) { throw new RuntimeException('被关联问题不存在'); }
        $this->pdo->prepare('INSERT INTO sc_issue_link (issue_id,linked_issue_id,relation,created_by) VALUES (?,?,?,?)')->execute([$issueId, $linkedId, $relation, $actorId]);
        $this->event($issueId, $actorId, 'link_added', [], ['linked_issue_id' => $linkedId, 'relation' => $relation], '关联问题');
    }

    /** 关闭为重复并双向链接；不删除任何数据。 */
    public function markDuplicate(int $issueId, int $duplicateOfId, ?int $actorId = null): void
    {
        if ($issueId === $duplicateOfId || $duplicateOfId < 1) { throw new InvalidArgumentException('重复问题非法'); }
        if ($this->find($duplicateOfId) === null) { throw new RuntimeException('目标问题不存在'); }
        $this->pdo->beginTransaction();
        try {
            $this->addLink($issueId, $duplicateOfId, 'duplicate', $actorId);
            $this->addLink($duplicateOfId, $issueId, 'duplicate', $actorId);
            $this->pdo->prepare("UPDATE sc_issue SET duplicate_of_id=?, status_code='duplicate', state='closed', closed_at=COALESCE(closed_at,CURRENT_TIMESTAMP), updated_at=CURRENT_TIMESTAMP WHERE id=?")->execute([$duplicateOfId, $issueId]);
            $this->event($issueId, $actorId, 'duplicate_linked', [], ['duplicate_of_id' => $duplicateOfId], '标记为重复');
            $this->pdo->commit();
        } catch (Throwable $e) { if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); } throw $e; }
    }

    /** @return array<int,array<string,mixed>> */
    public function links(int $issueId): array
    {
        $stmt = $this->pdo->prepare('SELECT l.*, i.issue_no, i.title, i.state, i.status_code FROM sc_issue_link l JOIN sc_issue i ON i.id=l.linked_issue_id WHERE l.issue_id=? ORDER BY l.id DESC');
        $stmt->execute([$issueId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int,array<string,mixed>> */
    public function participants(int $issueId): array
    {
        try {
            $stmt = $this->pdo->prepare('SELECT * FROM sc_issue_participant WHERE issue_id=? AND active=1 ORDER BY participant_role, id');
            $stmt->execute([$issueId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) { return []; }
    }

    /** 参与方只做 active 软移除，不做物理删除。 */
    public function setParticipant(int $issueId, int $userId, string $role, ?int $actorId, bool $active = true): void
    {
        if (!in_array($role, ['follower', 'approver', 'requester', 'stakeholder'], true)) { $role = 'follower'; }
        $update = $this->pdo->prepare('UPDATE sc_issue_participant SET participant_role=?, active=?, updated_at=CURRENT_TIMESTAMP WHERE issue_id=? AND user_id=?');
        $update->execute([$role, $active ? 1 : 0, $issueId, $userId]);
        if ($update->rowCount() === 0) {
            try {
                $this->pdo->prepare('INSERT INTO sc_issue_participant (issue_id,user_id,participant_role,active,added_by) VALUES (?,?,?,?,?)')->execute([$issueId, $userId, $role, $active ? 1 : 0, $actorId]);
            } catch (Throwable) {
                $this->pdo->prepare('UPDATE sc_issue_participant SET participant_role=?, active=?, updated_at=CURRENT_TIMESTAMP WHERE issue_id=? AND user_id=?')->execute([$role, $active ? 1 : 0, $issueId, $userId]);
            }
        }
        $this->event($issueId, $actorId, $active ? 'participant_added' : 'participant_removed', [], ['user_id' => $userId, 'role' => $role], $active ? '新增参与方' : '暂停参与方');
        if ($active) { $this->notifyStakeholders($issueId, $actorId, 'participant:' . $userId . ':' . $issueId); }
    }

    /** @return array<int,array<string,mixed>> */
    public function attachments(int $issueId): array
    {
        try {
            $stmt = $this->pdo->prepare('SELECT * FROM sc_issue_attachment WHERE issue_id=? ORDER BY id DESC LIMIT 100');
            $stmt->execute([$issueId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) { return []; }
    }

    /** @param array{kind?:string,url?:string,name?:string,mime?:string,size?:int,sha256?:string} $media */
    public function addAttachment(int $issueId, ?int $userId, array $media, string $visibility = 'public'): int
    {
        $url = trim((string) ($media['url'] ?? ''));
        if (!str_starts_with($url, '/uploads/')) { throw new InvalidArgumentException('附件地址非法'); }
        if (!in_array($visibility, ['public', 'internal'], true)) { $visibility = 'public'; }
        $own = !$this->pdo->inTransaction();
        if ($own) { $this->pdo->beginTransaction(); }
        try {
            $stmt = $this->pdo->prepare('INSERT INTO sc_issue_attachment (issue_id,uploader_user_id,kind,url,original_name,mime,size_bytes,sha256,visibility) VALUES (?,?,?,?,?,?,?,?,?)');
            $stmt->execute([
                $issueId, $userId,
                in_array((string) ($media['type'] ?? ''), ['image', 'video', 'file'], true) ? (string) $media['type'] : 'file',
                $url, mb_substr((string) ($media['name'] ?? 'attachment'), 0, 255),
                mb_substr((string) ($media['mime'] ?? ''), 0, 120), (int) ($media['size'] ?? 0),
                (string) ($media['sha256'] ?? '') !== '' ? (string) $media['sha256'] : null,
                $visibility,
            ]);
            $id = (int) $this->pdo->lastInsertId();
            $this->event($issueId, $userId, 'attachment_added', [], ['attachment_id' => $id, 'name' => (string) ($media['name'] ?? ''), 'visibility' => $visibility], '新增附件');
            $this->pdo->prepare('UPDATE sc_issue SET updated_at=CURRENT_TIMESTAMP WHERE id=?')->execute([$issueId]);
            if ($own) { $this->pdo->commit(); }
            return $id;
        } catch (Throwable $e) {
            if ($own && $this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
    }

    /** 重建最近 N 天的日粒度问题指标；只写预聚合表，不删业务数据。 */
    public function rebuildDailyMetrics(int $days = 30): int
    {
        $days = max(1, min(365, $days));
        $since = date('Y-m-d 00:00:00', time() - ($days - 1) * 86400);
        $own = !$this->pdo->inTransaction();
        if ($own) { $this->pdo->beginTransaction(); }
        try {
            $issues = $this->pdo->prepare('SELECT * FROM sc_issue WHERE created_at>=? OR closed_at>=? ORDER BY id LIMIT 20000');
            $issues->execute([$since, $since]);
            $rows = $issues->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $ids = array_map(static fn (array $r): int => (int) $r['id'], $rows);
            $traceMap = $this->traceStatsMap($ids);
            $csat = [];
            try {
                $stmt = $this->pdo->query("SELECT issue_id, score FROM sc_issue_csat WHERE submitted_at IS NOT NULL AND score IS NOT NULL");
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $c) { $csat[(int) $c['issue_id']] = (float) $c['score']; }
            } catch (Throwable) { }
            $buckets = [];
            $now = time();
            foreach ($rows as $issue) {
                $created = strtotime((string) ($issue['created_at'] ?? ''));
                if ($created === false) { continue; }
                $day = date('Y-m-d', $created);
                if ($day < substr($since, 0, 10)) { continue; }
                $keys = [
                    [$day, 'all', 'all', 'all'],
                    [$day, (string) ($issue['scope_type'] ?? 'unknown'), (string) ($issue['issue_type'] ?? 'other'), (string) ($issue['queue_code'] ?? 'triage')],
                ];
                foreach ($keys as $key) {
                    $k = implode('|', $key);
                    $buckets[$k] ??= ['opened' => 0, 'closed' => 0, 'total' => 0, 'overdue' => 0, 'first' => [], 'resolve' => [], 'csat' => [], 'trace_total' => 0, 'trace_done' => 0];
                    $buckets[$k]['opened']++;
                    $buckets[$k]['total']++;
                    if (!empty($issue['closed_at']) && substr((string) $issue['closed_at'], 0, 10) === $day) { $buckets[$k]['closed']++; }
                    if ((string) ($issue['state'] ?? 'open') === 'open' && !empty($issue['sla_due_at']) && strtotime((string) $issue['sla_due_at']) < $now) { $buckets[$k]['overdue']++; }
                    if (!empty($issue['first_response_at'])) {
                        $h = (strtotime((string) $issue['first_response_at']) - $created) / 3600;
                        if ($h >= 0) { $buckets[$k]['first'][] = $h; }
                    }
                    if (!empty($issue['resolved_at'])) {
                        $h = (strtotime((string) $issue['resolved_at']) - $created) / 3600;
                        if ($h >= 0) { $buckets[$k]['resolve'][] = $h; }
                    }
                    if (isset($csat[(int) $issue['id']])) { $buckets[$k]['csat'][] = $csat[(int) $issue['id']]; }
                    $t = $traceMap[(int) $issue['id']] ?? null;
                    if (is_array($t)) { $buckets[$k]['trace_total'] += (int) $t['total']; $buckets[$k]['trace_done'] += (int) $t['done']; }
                }
            }
            $count = 0;
            foreach ($buckets as $key => $b) {
                [$day, $scope, $type, $queue] = explode('|', $key, 4);
                $avg = static fn (array $a): ?float => $a === [] ? null : round(array_sum($a) / count($a), 2);
                $values = [$b['opened'], $b['closed'], $b['total'], $b['overdue'], $avg($b['first']), $avg($b['resolve']), $avg($b['csat']), $b['trace_total'], $b['trace_done']];
                $update = $this->pdo->prepare('UPDATE sc_issue_metric_daily SET opened_count=?,closed_count=?,total_count=?,overdue_count=?,avg_first_response_hours=?,avg_resolution_hours=?,csat_avg=?,trace_total=?,trace_done=?,updated_at=CURRENT_TIMESTAMP WHERE metric_day=? AND scope_key=? AND issue_type=? AND queue_code=?');
                $update->execute(array_merge($values, [$day, $scope, $type, $queue]));
                if ($update->rowCount() === 0) {
                    try {
                        $this->pdo->prepare('INSERT INTO sc_issue_metric_daily (opened_count,closed_count,total_count,overdue_count,avg_first_response_hours,avg_resolution_hours,csat_avg,trace_total,trace_done,metric_day,scope_key,issue_type,queue_code) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)')
                            ->execute(array_merge($values, [$day, $scope, $type, $queue]));
                    } catch (Throwable) { }
                }
                $count++;
            }
            if ($own) { $this->pdo->commit(); }
            return $count;
        } catch (Throwable $e) {
            if ($own && $this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            return 0;
        }
    }

    /** @return array<int,array<string,mixed>> */
    public function dailyMetrics(int $days = 14): array
    {
        $days = max(1, min(365, $days));
        try {
            $since = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
            $stmt = $this->pdo->prepare('SELECT * FROM sc_issue_metric_daily WHERE metric_day >= ? ORDER BY metric_day DESC, scope_key, issue_type LIMIT 500');
            $stmt->execute([$since]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) { return []; }
    }

    /** @return array<int,array<string,mixed>> */
    public function users(): array
    {
        try {
            return $this->pdo->query("SELECT id,display_name,email FROM user WHERE status='active' AND deleted_at IS NULL ORDER BY display_name LIMIT 200")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            return [];
        }
    }

    /** @return array<int,array<string,mixed>> */
    public function savedViews(int $userId): array
    {
        try {
            $stmt = $this->pdo->prepare("SELECT * FROM sc_issue_saved_view WHERE owner_user_id=? OR visibility='shared' ORDER BY updated_at DESC, id DESC LIMIT 50");
            $stmt->execute([$userId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            foreach ($rows as &$row) {
                $row['filters'] = $row['filters_json'] ? (json_decode((string) $row['filters_json'], true) ?: []) : [];
                unset($row['filters_json']);
            }
            return $rows;
        } catch (Throwable) { return []; }
    }

    /** @param array<string,string> $filters */
    public function saveView(int $userId, string $name, array $filters, string $scope = 'platform', string $visibility = 'private'): int
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 80) { throw new InvalidArgumentException('视图名称不能为空且不超过 80 字'); }
        if (!in_array($visibility, ['private', 'shared'], true)) { $visibility = 'private'; }
        $json = json_encode(array_filter($filters, static fn ($v): bool => trim((string) $v) !== ''), JSON_UNESCAPED_UNICODE) ?: '{}';
        try {
            $stmt = $this->pdo->prepare('SELECT id FROM sc_issue_saved_view WHERE owner_user_id=? AND name=? LIMIT 1');
            $stmt->execute([$userId, $name]);
            $existing = $stmt->fetchColumn();
            if ($existing !== false) {
                $this->pdo->prepare('UPDATE sc_issue_saved_view SET filters_json=?, scope_type=?, visibility=?, updated_at=CURRENT_TIMESTAMP WHERE id=?')
                    ->execute([$json, $scope, $visibility, (int) $existing]);
                return (int) $existing;
            }
            $this->pdo->prepare('INSERT INTO sc_issue_saved_view (owner_user_id,name,scope_type,filters_json,visibility) VALUES (?,?,?,?,?)')
                ->execute([$userId, $name, $scope, $json, $visibility]);
            return (int) $this->pdo->lastInsertId();
        } catch (Throwable $e) {
            // 不把底层 SQL/连接错误原文返回给调用方；日志保留完整堆栈。
            AppLog::warning(__FILE__, $e);
            throw new RuntimeException('保存视图失败', 0, $e);
        }
    }

    /** @return array<int,array<string,mixed>> */
    public function todos(int $userId): array
    {
        $stmt = $this->pdo->prepare("SELECT t.*, i.issue_no, i.title FROM sc_todo t LEFT JOIN sc_issue i ON i.id=t.issue_id WHERE t.user_id=? AND t.state='pending' ORDER BY t.id DESC LIMIT 100");
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function completeTodo(int $id, int $userId): bool
    {
        $stmt = $this->pdo->prepare("UPDATE sc_todo SET state='done',done_at=CURRENT_TIMESTAMP WHERE id=? AND user_id=? AND state='pending'");
        $stmt->execute([$id, $userId]);
        return $stmt->rowCount() > 0;
    }

    public function createFromTicket(array $ticket, ?int $actorId = null): int
    {
        $account = (string) ($ticket['account_type'] ?? 'buyer');
        $type = 'customer';
        $category = (string) ($ticket['category'] ?? '');
        if (str_contains($category, '订单')) { $type = 'order'; }
        elseif (str_contains($category, '质量')) { $type = 'quality'; }
        elseif (str_contains($category, '库存')) { $type = 'bom'; }
        return $this->create([
            'issue_type' => $type,
            'scope_type' => in_array($account, ['buyer', 'seller', 'merchant', 'enterprise'], true) ? $account : 'buyer',
            'owner_party_id' => (int) ($ticket['enterprise_id'] ?? 0),
            'title' => (string) ($ticket['subject'] ?? '服务工单'),
            'description' => (string) ($ticket['description'] ?? ''),
            'source_channel' => 'support',
            'source_ref_type' => 'ticket',
            'source_ref_id' => (string) ($ticket['id'] ?? ''),
            'reporter_user_id' => (int) ($ticket['user_id'] ?? 0),
            'reporter_role' => $account,
            'priority' => (string) ($ticket['priority'] ?? 'normal'),
            'labels' => [$category],
            'idempotency_key' => 'ticket:' . (string) ($ticket['id'] ?? ''),
        ], $actorId);
    }

    // ---------------------------------------------------------------------
    // 5W2H：问题画像 / 追踪 / 闭环（089 迁移后的 sc_issue_5w2h）
    // ---------------------------------------------------------------------

    private ?bool $w5h2Available = null;

    /** 089 迁移是否已应用；未应用时保持 086 的旧行为，避免页面 500。 */
    public function hasW5H2(): bool
    {
        if ($this->w5h2Available !== null) { return $this->w5h2Available; }
        try {
            $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                $stmt = $this->pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='sc_issue_5w2h'");
            } else {
                $stmt = $this->pdo->query("SHOW TABLES LIKE 'sc_issue_5w2h'");
            }
            $this->w5h2Available = $stmt !== false && $stmt->fetchColumn() !== false;
        } catch (Throwable) {
            $this->w5h2Available = false;
        }
        return $this->w5h2Available;
    }

    /** @return array<string,mixed> */
    public function w5h2(int $issueId): array
    {
        return $this->w5h2For($issueId, $this->find($issueId));
    }

    /** @param array<string,mixed>|null $issue 已加载的问题行，避免重复查询 */
    private function w5h2For(int $issueId, ?array $issue): array
    {
        $row = null;
        if ($this->hasW5H2()) {
            $stmt = $this->pdo->prepare('SELECT * FROM sc_issue_5w2h WHERE issue_id=?');
            $stmt->execute([$issueId]);
            $fetched = $stmt->fetch(PDO::FETCH_ASSOC);
            if (is_array($fetched)) { $row = $fetched; }
        }
        return $this->w5h2Build($issue, $row);
    }

    /**
     * @param array<string,mixed>|null $issue
     * @param array<string,mixed>|null $row 已加载的 5W2H 行
     * @return array<string,mixed>
     */
    private function w5h2Build(?array $issue, ?array $row): array
    {
        $w = $row !== null ? Issue5W2H::normalize($row) : Issue5W2H::empty();
        $w['completeness'] = Issue5W2H::completeness($w)['score'];
        $w['closure_quality'] = Issue5W2H::closureQuality($w)['score'];
        $w['gate_stage'] = $issue !== null ? Issue5W2H::stage($issue, $w)['code'] : 'intake';
        $w['closed_at'] = $row['closed_at'] ?? null;
        $w['closed_by'] = isset($row['closed_by']) ? (int) $row['closed_by'] : null;
        $w['updated_at'] = $row['updated_at'] ?? null;
        return $w;
    }

    /**
     * @param array<int,int> $issueIds
     * @return array<int,array<string,mixed>>
     */
    public function w5h2Map(array $issueIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $issueIds), static fn (int $v): bool => $v > 0)));
        if ($ids === [] || !$this->hasW5H2()) { return []; }
        $out = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $in = implode(',', array_fill(0, count($chunk), '?'));
            $stmt = $this->pdo->prepare('SELECT * FROM sc_issue_5w2h WHERE issue_id IN (' . $in . ')');
            $stmt->execute($chunk);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $w = Issue5W2H::normalize($row);
                $w['completeness'] = Issue5W2H::completeness($w)['score'];
                $w['closure_quality'] = Issue5W2H::closureQuality($w)['score'];
                $out[(int) $row['issue_id']] = $w;
            }
        }
        return $out;
    }

    /**
     * 保存 5W2H（upsert，不删除任何数据）。
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function save5W2H(int $issueId, array $data, ?int $actorId = null): array
    {
        if (!$this->hasW5H2()) {
            throw new RuntimeException('5W2H 表未初始化，请先按流程应用 089_issue_5w2h.sql');
        }
        $issue = $this->find($issueId);
        if ($issue === null) { throw new RuntimeException('问题不存在'); }
        $w = Issue5W2H::normalize($data);
        $completeness = Issue5W2H::completeness($w);
        $closure = Issue5W2H::closureQuality($w);
        $stage = Issue5W2H::stage($issue, $w);
        $cols = array_keys($w);
        $values = [];
        foreach ($cols as $col) {
            $value = $w[$col];
            if (in_array($col, ['when_occurred', 'when_detected', 'when_expect'], true)) {
                $value = $value === '' ? null : $value;
            }
            $values[] = $value;
        }
        $extra = ['gate_stage' => $stage['code'], 'completeness' => $completeness['score'], 'closure_quality' => $closure['score']];
        $this->pdo->beginTransaction();
        try {
            $exists = $this->pdo->prepare('SELECT 1 FROM sc_issue_5w2h WHERE issue_id=?');
            $exists->execute([$issueId]);
            if ($exists->fetchColumn() !== false) {
                $sets = [];
                $updateValues = [];
                foreach (array_merge($cols, array_keys($extra)) as $col) {
                    $sets[] = $col . '=?';
                    $updateValues[] = $extra[$col] ?? $values[array_search($col, $cols, true)];
                }
                $updateValues[] = $actorId;
                $updateValues[] = $issueId;
                $this->pdo->prepare('UPDATE sc_issue_5w2h SET ' . implode(',', $sets) . ', updated_by=?, updated_at=CURRENT_TIMESTAMP WHERE issue_id=?')->execute($updateValues);
            } else {
                $insertCols = array_merge($cols, array_keys($extra), ['created_by', 'updated_by']);
                $insertValues = array_merge($values, array_values($extra), [$actorId, $actorId]);
                $this->pdo->prepare('INSERT INTO sc_issue_5w2h (issue_id,' . implode(',', $insertCols) . ') VALUES (?' . str_repeat(',?', count($insertCols)) . ')')->execute(array_merge([$issueId], $insertValues));
            }
            $this->event($issueId, $actorId, '5w2h_updated', [], ['completeness' => $completeness['score'], 'gate_stage' => $stage['code']], '更新 5W2H 画像');
            $this->pdo->prepare('UPDATE sc_issue SET updated_at=CURRENT_TIMESTAMP WHERE id=?')->execute([$issueId]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
        return $this->w5h2($issueId);
    }

    /**
     * 验证结果登记（验证通过/未通过）。
     */
    public function setVerify(int $issueId, string $result, string $note = '', ?int $actorId = null): void
    {
        if (!$this->hasW5H2()) { throw new RuntimeException('5W2H 表未初始化'); }
        if (!isset(Issue5W2H::VERIFY_RESULTS[$result]) || $result === 'pending') { throw new InvalidArgumentException('验证结果非法'); }
        if ($this->find($issueId) === null) { throw new RuntimeException('问题不存在'); }
        $exists = $this->pdo->prepare('SELECT 1 FROM sc_issue_5w2h WHERE issue_id=?');
        $exists->execute([$issueId]);
        if ($exists->fetchColumn() === false) {
            $this->save5W2H($issueId, ['verify_result' => $result, 'verify_note' => $note], $actorId);
        } else {
            $this->pdo->prepare('UPDATE sc_issue_5w2h SET verify_result=?, verify_note=?, updated_by=?, updated_at=CURRENT_TIMESTAMP WHERE issue_id=?')->execute([$result, mb_substr(trim($note), 0, 2000), $actorId, $issueId]);
        }
        $this->event($issueId, $actorId, 'verified', [], ['verify_result' => $result], $result === 'passed' ? '验证通过' : '验证未通过');
        $this->pdo->prepare('UPDATE sc_issue SET updated_at=CURRENT_TIMESTAMP WHERE id=?')->execute([$issueId]);
    }

    /**
     * 保存 5W2H 并闭环（强制关闭时记录审计事件）。
     * @param array<string,mixed> $data
     */
    public function close5W2H(int $issueId, array $data, ?int $actorId = null, bool $force = false, string $note = ''): void
    {
        $current = $this->w5h2($issueId);
        $data = array_merge($current, $data);
        $data['verify_result'] = 'passed';
        $this->save5W2H($issueId, $data, $actorId);
        $this->transition($issueId, 'done', $actorId, $note !== '' ? $note : '5W2H 闭环', $force);
        try { $this->inviteCsat($issueId); } catch (Throwable) { /* optional 091 table */ }
    }

    /**
     * 追踪投影：问题 + 5W2H + 时间线 + 下一步动作 + 风险。
     * @return array<string,mixed>
     */
    public function tracking(int $issueId): array
    {
        $issue = $this->find($issueId);
        if ($issue === null) { throw new RuntimeException('问题不存在'); }
        $w = $this->w5h2For($issueId, $issue);
        return [
            'issue' => $issue,
            'w5h2' => $w,
            'stage' => Issue5W2H::stage($issue, $w),
            'tracking' => Issue5W2H::tracking($issue, $w),
            'notes' => $this->notes($issueId, true),
            'events' => $this->events($issueId),
            'links' => $this->links($issueId),
            'traces' => $this->traces($issueId),
            'trace_summary' => $this->traceSummary($issueId),
        ];
    }

    /**
     * 看板：按状态列分组（不包含 done/canceled，避免看板无限长）。
     * @param array<string,string> $filters
     * @return array{columns:array<string,string>,groups:array<string,array<int,array<string,mixed>>>}
     */
    public function boardForUser(int $userId, string $role, array $filters = []): array
    {
        $rows = $this->listForUser($userId, $role, $filters, 800);
        $columns = [];
        $groups = [];
        foreach (self::STATUSES as $code => $meta) {
            if (in_array($code, ['done', 'canceled', 'duplicate'], true)) { continue; }
            $columns[$code] = (string) $meta[0];
            $groups[$code] = [];
        }
        foreach ($rows as $row) {
            $code = (string) $row['status_code'];
            if (!isset($groups[$code])) { continue; }
            $groups[$code][] = $row;
        }
        return ['columns' => $columns, 'groups' => $groups];
    }

    /**
     * 报告：按时间窗口聚合（PHP 侧聚合，兼容 SQLite/MySQL）。
     * @param array<string,string> $filters
     * @return array<string,mixed>
     */
    public function reportForUser(int $userId, string $role, int $days = 30, array $filters = []): array
    {
        $days = max(1, min(365, $days));
        $rows = $this->listForUser($userId, $role, $filters, 5000);
        $ids = array_map(static fn (array $r): int => (int) $r['id'], $rows);
        $wMap = $this->w5h2Map($ids);
        $traceMap = $this->hasTrace() ? $this->traceStatsMap($ids) : [];
        return Issue5W2H::report($rows, $wMap, $days, $traceMap);
    }

    /**
     * 导出：返回问题 + 5W2H 行（由 Router 写 CSV）。
     * @param array<string,string> $filters
     * @return array<int,array<string,mixed>>
     */
    public function exportRows(int $userId, string $role, array $filters = []): array
    {
        $rows = $this->listForUser($userId, $role, $filters, 5000);
        $ids = array_map(static fn (array $r): int => (int) $r['id'], $rows);
        $wMap = $this->w5h2Map($ids);
        $traceMap = $this->hasTrace() ? $this->traceStatsMap($ids) : [];
        $out = [];
        foreach ($rows as $row) {
            $out[] = ['issue' => $row, 'w5h2' => $wMap[(int) $row['id']] ?? Issue5W2H::empty(), 'trace' => $traceMap[(int) $row['id']] ?? []];
        }
        return $out;
    }

    /**
     * 相似问题提示（建单时防重复；只提示，不自动合并/删除）。
     * @return array<int,array<string,mixed>>
     */
    public function similar(string $title, string $description = '', int $excludeId = 0): array
    {
        $title = trim($title);
        if ($title === '') { return []; }
        $keyword = mb_substr($title, 0, 12);
        $descExpr = $this->hasPlainDescription() ? 'COALESCE(description_plain,description)' : 'description';
        $sql = "SELECT id,issue_no,title,state,status_code,priority,severity,created_at FROM sc_issue WHERE state='open' AND id<>? AND (title LIKE ? ESCAPE '!' OR " . $descExpr . " LIKE ? ESCAPE '!') ORDER BY updated_at DESC LIMIT 5";
        $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $keyword) . '%';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$excludeId, $like, '%' . mb_substr(RichText::plainText(trim($description)), 0, 12) . '%']);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    // ---------------------------------------------------------------------
    // 问题 Trace：可编辑的追踪/行动计划表（090 迁移后的 sc_issue_trace）
    // ---------------------------------------------------------------------

    public const TRACE_TYPES = [
        'action' => '行动',
        'task' => '任务',
        'decision' => '决策',
        'risk' => '风险',
        'check' => '检查',
        'change' => '变更',
        'other' => '其他',
    ];

    public const TRACE_STATUSES = [
        'todo' => '待办',
        'doing' => '进行中',
        'done' => '已完成',
        'blocked' => '阻塞',
        'canceled' => '取消',
        'void' => '作废',
    ];

    public const TRACE_STAGES = [
        'intake' => '提报',
        'triage' => '分诊',
        'handle' => '处理',
        'verify' => '验证',
        'close' => '闭环',
    ];

    public const TRACE_LEVELS = ['P0' => 'P0 最高', 'P1' => 'P1 高', 'P2' => 'P2 中', 'P3' => 'P3 低'];

    private static ?bool $traceAvailable = null;

    public function hasTrace(): bool
    {
        if (self::$traceAvailable !== null) { return self::$traceAvailable; }
        try {
            $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                $stmt = $this->pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='sc_issue_trace'");
            } else {
                $stmt = $this->pdo->query("SHOW TABLES LIKE 'sc_issue_trace'");
            }
            self::$traceAvailable = $stmt !== false && $stmt->fetchColumn() !== false;
        } catch (Throwable) {
            self::$traceAvailable = false;
        }
        return self::$traceAvailable;
    }

    /**
     * 批量读取 Trace 统计，供列表/看板/报告/导出复用。
     * @param array<int,int> $issueIds
     * @return array<int,array{total:int,done:int,blocked:int,key:int}>
     */
    public function traceStatsMap(array $issueIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $issueIds), static fn (int $v): bool => $v > 0)));
        if ($ids === [] || !$this->hasTrace()) { return []; }
        $out = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $in = implode(',', array_fill(0, count($chunk), '?'));
            $sql = "SELECT issue_id,
                COUNT(*) AS total,
                COALESCE(SUM(CASE WHEN status='done' AND voided_at IS NULL THEN 1 ELSE 0 END),0) AS done,
                COALESCE(SUM(CASE WHEN status='blocked' AND voided_at IS NULL THEN 1 ELSE 0 END),0) AS blocked,
                COALESCE(SUM(CASE WHEN is_key=1 AND voided_at IS NULL THEN 1 ELSE 0 END),0) AS key_count
                FROM sc_issue_trace WHERE issue_id IN (" . $in . ') GROUP BY issue_id';
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($chunk);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $out[(int) $row['issue_id']] = [
                    'total' => (int) $row['total'],
                    'done' => (int) $row['done'],
                    'blocked' => (int) $row['blocked'],
                    'key' => (int) $row['key_count'],
                ];
            }
        }
        return $out;
    }

    /**
     * Trace 列表筛选：all / open / done / blocked / key。
     * 仅用于展示过滤，不改变 sc_issue_trace 数据。
     * @param array<int,array<string,mixed>> $traces
     * @return array<int,array<string,mixed>>
     */
    public function filterTraces(array $traces, string $filter = 'all'): array
    {
        if (!in_array($filter, ['all', 'open', 'done', 'blocked', 'key'], true)) { $filter = 'all'; }
        if ($filter === 'all') { return $traces; }
        return array_values(array_filter($traces, static function (array $row) use ($filter): bool {
            if (!empty($row['voided_at'])) { return false; }
            $status = (string) ($row['status'] ?? 'todo');
            return match ($filter) {
                'open' => !in_array($status, ['done', 'blocked'], true),
                'done' => $status === 'done',
                'blocked' => $status === 'blocked',
                'key' => (int) ($row['is_key'] ?? 0) === 1,
                default => true,
            };
        }));
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function traces(int $issueId, bool $includeVoided = true, string $order = 'desc'): array
    {
        if (!$this->hasTrace()) { return []; }
        $direction = strtolower($order) === 'asc' ? 'ASC' : 'DESC';
        $sql = 'SELECT * FROM sc_issue_trace WHERE issue_id=?' . ($includeVoided ? '' : ' AND voided_at IS NULL') . ' ORDER BY id ' . $direction;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$issueId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array{total:int,open:int,done:int,blocked:int,key:int,voided:int,last_updated_at:string} */
    public function traceSummary(int $issueId): array
    {
        $out = ['total' => 0, 'open' => 0, 'done' => 0, 'blocked' => 0, 'key' => 0, 'voided' => 0, 'last_updated_at' => ''];
        foreach ($this->traces($issueId) as $row) {
            $out['total']++;
            if ((string) ($row['updated_at'] ?? '') > $out['last_updated_at']) { $out['last_updated_at'] = (string) $row['updated_at']; }
            if (!empty($row['voided_at'])) { $out['voided']++; continue; }
            if ((string) $row['status'] === 'done') { $out['done']++; }
            elseif ((string) $row['status'] === 'blocked') { $out['blocked']++; }
            else { $out['open']++; }
            if ((int) $row['is_key'] === 1) { $out['key']++; }
        }
        return $out;
    }

    /**
     * 为单个问题补建首条 Trace（提报/历史问题均可调用，幂等）。
     * 有任意 Trace 行（含作废）时不再生成，避免重复。
     */
    public function ensureTraceSeed(int $issueId, ?int $actorId = null): bool
    {
        if (!$this->hasTrace()) { return false; }
        $issue = $this->find($issueId);
        if ($issue === null) { return false; }
        $exists = $this->pdo->prepare('SELECT COUNT(*) FROM sc_issue_trace WHERE issue_id=?');
        $exists->execute([$issueId]);
        if ((int) $exists->fetchColumn() > 0) { return false; }
        $w = $this->w5h2For($issueId, $issue);
        return $this->seedTraceFor($issue, $w, $actorId);
    }

    /** @param array<string,mixed> $issue @param array<string,mixed> $w */
    private function seedTraceFor(array $issue, array $w, ?int $actorId): bool
    {
        $issueId = (int) $issue['id'];
        $what = trim((string) $issue['title']);
        if ($what === '') { $what = (string) $issue['issue_no']; }
        $why = trim((string) ($w['why_reason'] ?? ''));
        if ($why === '') { $why = mb_substr(RichText::plainText(trim((string) $issue['description'])), 0, 4000); }
        $how = trim((string) ($w['how_action'] ?? ''));
        $levelMap = ['urgent' => 'P0', 'high' => 'P1', 'normal' => 'P2', 'low' => 'P3'];
        $level = $levelMap[(string) $issue['priority']] ?? 'P2';
        $closed = (string) $issue['state'] === 'closed';
        $status = $closed ? 'done' : 'todo';
        $stage = $closed ? 'close' : 'intake';
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare('INSERT INTO sc_issue_trace (issue_id,seq_no,timeline_at,what_item,item_type,trace_ref,status,who_leading,when_target,stage,trace_level,is_key,why_do,how_do,remark,created_by,updated_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
            $stmt->execute([
                $issueId, 1, (string) $issue['created_at'], mb_substr($what, 0, 500), 'action', (string) $issue['issue_no'],
                $status, '', $issue['sla_due_at'], $stage, $level, 1, mb_substr($why, 0, 4000), mb_substr($how, 0, 4000),
                '由问题提报自动生成', $actorId, $actorId,
            ]);
            $this->event($issueId, $actorId, 'trace_seeded', [], ['issue_no' => (string) $issue['issue_no'], 'status' => $status], '问题提报自动生成追踪项');
            $this->pdo->prepare('UPDATE sc_issue SET updated_at=CURRENT_TIMESTAMP WHERE id=?')->execute([$issueId]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
        return true;
    }

    /**
     * 批量补建 Trace（全局追踪页使用），返回新增数量。
     * @param array<int,int> $issueIds
     */
    public function ensureTraceSeeds(array $issueIds, ?int $actorId = null): int
    {
        if (!$this->hasTrace()) { return 0; }
        $ids = array_values(array_unique(array_filter(array_map('intval', $issueIds), static fn (int $v): bool => $v > 0)));
        if ($ids === []) { return 0; }
        $existing = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $in = implode(',', array_fill(0, count($chunk), '?'));
            $stmt = $this->pdo->prepare('SELECT DISTINCT issue_id FROM sc_issue_trace WHERE issue_id IN (' . $in . ')');
            $stmt->execute($chunk);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) ?: [] as $id) { $existing[(int) $id] = true; }
        }
        $missing = [];
        foreach ($ids as $id) {
            if (!isset($existing[$id])) { $missing[] = $id; }
        }
        if ($missing === []) { return 0; }

        $issues = [];
        $w5h2Rows = [];
        $withW5H2 = $this->hasW5H2();
        foreach (array_chunk($missing, 500) as $chunk) {
            $in = implode(',', array_fill(0, count($chunk), '?'));
            $stmt = $this->pdo->prepare('SELECT * FROM sc_issue WHERE id IN (' . $in . ')');
            $stmt->execute($chunk);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $issues[(int) $row['id']] = $row;
            }
            if ($withW5H2) {
                $stmt = $this->pdo->prepare('SELECT * FROM sc_issue_5w2h WHERE issue_id IN (' . $in . ')');
                $stmt->execute($chunk);
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                    $w5h2Rows[(int) $row['issue_id']] = $row;
                }
            }
        }

        $created = 0;
        foreach ($missing as $id) {
            $issue = $issues[$id] ?? null;
            if ($issue === null) { continue; }
            $w = $this->w5h2Build($issue, $w5h2Rows[$id] ?? null);
            if ($this->seedTraceFor($issue, $w, $actorId)) { $created++; }
        }
        return $created;
    }

    /**
     * 批量保存 Trace（upsert；作废为软删除，不物理删除）。
     * @param array<int,array<string,mixed>> $rows
     * @return array{inserted:int,updated:int,voided:int,total:int}
     */
    public function saveTraces(int $issueId, array $rows, ?int $actorId = null): array
    {
        if (!$this->hasTrace()) {
            throw new RuntimeException('Trace 表未初始化，请先按流程应用 090_issue_trace.sql');
        }
        if ($this->find($issueId) === null) { throw new RuntimeException('问题不存在'); }
        $clean = [];
        foreach ($rows as $row) {
            if (!is_array($row)) { continue; }
            $what = trim((string) ($row['what_item'] ?? ''));
            $id = (int) ($row['id'] ?? 0);
            if ($what === '') {
                if ($id > 0) { throw new InvalidArgumentException('What Item 不能为空（如需停用请改为「作废」）'); }
                continue;
            }
            if (mb_strlen($what) > 500) { throw new InvalidArgumentException('What Item 不能超过 500 字'); }
            $type = (string) ($row['item_type'] ?? 'action');
            if (!isset(self::TRACE_TYPES[$type])) { $type = 'action'; }
            $status = (string) ($row['status'] ?? 'todo');
            if (!isset(self::TRACE_STATUSES[$status])) { $status = 'todo'; }
            $stage = trim((string) ($row['stage'] ?? ''));
            if ($stage !== '' && !isset(self::TRACE_STAGES[$stage])) { $stage = ''; }
            $level = strtoupper(trim((string) ($row['trace_level'] ?? '')));
            if ($level !== '' && !isset(self::TRACE_LEVELS[$level])) { $level = ''; }
            $timeline = $this->traceTime((string) ($row['timeline_at'] ?? ''));
            $target = $this->traceTime((string) ($row['when_target'] ?? ''));
            $clean[] = [
                'id' => $id,
                'what_item' => $what,
                'item_type' => $type,
                'trace_ref' => mb_substr(trim((string) ($row['trace_ref'] ?? '')), 0, 500),
                'status' => $status,
                'who_leading' => mb_substr(trim((string) ($row['who_leading'] ?? '')), 0, 200),
                'stage' => $stage,
                'trace_level' => $level,
                'is_key' => !empty($row['is_key']) ? 1 : 0,
                'why_do' => RichText::sanitize(trim((string) ($row['why_do'] ?? '')), 4000),
                'how_do' => RichText::sanitize(trim((string) ($row['how_do'] ?? '')), 4000),
                'remark' => RichText::sanitize(trim((string) ($row['remark'] ?? '')), 1000),
                'timeline_at' => $timeline,
                'when_target' => $target,
                'voided_at' => $status === 'void' ? date('Y-m-d H:i:s') : null,
            ];
        }
        $inserted = 0;
        $updated = 0;
        $voided = 0;
        $maxSeqStmt = $this->pdo->prepare('SELECT COALESCE(MAX(seq_no),0) FROM sc_issue_trace WHERE issue_id=?');
        $maxSeqStmt->execute([$issueId]);
        $maxSeq = (int) $maxSeqStmt->fetchColumn();
        $this->pdo->beginTransaction();
        try {
            foreach ($clean as $index => $item) {
                if ((int) $item['id'] > 0) {
                    $stmt = $this->pdo->prepare('UPDATE sc_issue_trace SET timeline_at=?, what_item=?, item_type=?, trace_ref=?, status=?, who_leading=?, when_target=?, stage=?, trace_level=?, is_key=?, why_do=?, how_do=?, remark=?, voided_at=?, updated_by=?, updated_at=CURRENT_TIMESTAMP WHERE id=? AND issue_id=?');
                    $stmt->execute([$item['timeline_at'], $item['what_item'], $item['item_type'], $item['trace_ref'], $item['status'], $item['who_leading'], $item['when_target'], $item['stage'], $item['trace_level'], $item['is_key'], $item['why_do'], $item['how_do'], $item['remark'], $item['voided_at'], $actorId, (int) $item['id'], $issueId]);
                    $updated++;
                } else {
                    $maxSeq++;
                    $stmt = $this->pdo->prepare('INSERT INTO sc_issue_trace (issue_id,seq_no,timeline_at,what_item,item_type,trace_ref,status,who_leading,when_target,stage,trace_level,is_key,why_do,how_do,remark,voided_at,created_by,updated_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
                    $stmt->execute([$issueId, $maxSeq, $item['timeline_at'], $item['what_item'], $item['item_type'], $item['trace_ref'], $item['status'], $item['who_leading'], $item['when_target'], $item['stage'], $item['trace_level'], $item['is_key'], $item['why_do'], $item['how_do'], $item['remark'], $item['voided_at'], $actorId, $actorId]);
                    $inserted++;
                }
                if ($item['status'] === 'void') { $voided++; }
            }
            $this->event($issueId, $actorId, 'trace_saved', [], ['inserted' => $inserted, 'updated' => $updated, 'voided' => $voided], 'Trace 更新：新增 ' . $inserted . ' / 更新 ' . $updated . ' / 作废 ' . $voided);
            $this->pdo->prepare('UPDATE sc_issue SET updated_at=CURRENT_TIMESTAMP WHERE id=?')->execute([$issueId]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
        return ['inserted' => $inserted, 'updated' => $updated, 'voided' => $voided, 'total' => count($clean)];
    }

    private function traceTime(string $raw): ?string
    {
        $raw = trim($raw);
        if ($raw === '') { return null; }
        $ts = strtotime($raw);
        return $ts === false ? null : date('Y-m-d H:i:s', $ts);
    }

    private function watch(int $issueId, int $userId): void
    {
        if ($userId < 1) { return; }
        try {
            $this->pdo->prepare('INSERT INTO sc_issue_watcher (issue_id,user_id) VALUES (?,?)')->execute([$issueId, $userId]);
        } catch (PDOException $e) {
            if ((string) $e->getCode() !== '23000') { AppLog::warning(__FILE__, $e); }
        }
    }

    private function event(int $issueId, ?int $actorId, string $type, array $from, array $to, string $note = ''): void
    {
        $stmt = $this->pdo->prepare('INSERT INTO sc_issue_event (issue_id,actor_user_id,event_type,from_json,to_json,note) VALUES (?,?,?,?,?,?)');
        $stmt->execute([$issueId, $actorId, $type, $from === [] ? null : json_encode($from, JSON_UNESCAPED_UNICODE), $to === [] ? null : json_encode($to, JSON_UNESCAPED_UNICODE), mb_substr($note, 0, 500)]);
    }

    private function todo(int $userId, int $issueId, string $action, string $dedupe): void
    {
        try {
            $this->pdo->prepare('INSERT INTO sc_todo (user_id,issue_id,action,state,dedupe_key) VALUES (?,?,?,\'pending\',?)')->execute([$userId, $issueId, $action, hash('sha256', $dedupe)]);
        } catch (PDOException $e) {
            if ((string) $e->getCode() !== '23000') { AppLog::warning(__FILE__, $e); }
        }
    }

    private function notifyStakeholders(int $issueId, ?int $actorId, string $eventKey): void
    {
        try {
            $issue = $this->find($issueId);
            if ($issue === null) { return; }
            $ids = [(int) ($issue['reporter_user_id'] ?? 0), (int) ($issue['assignee_user_id'] ?? 0)];
            try { $stmt = $this->pdo->prepare('SELECT user_id FROM sc_issue_watcher WHERE issue_id=?'); $stmt->execute([$issueId]); $ids = array_merge($ids, array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [])); } catch (Throwable) { }
            foreach (array_values(array_unique(array_filter($ids, static fn (int $v): bool => $v > 0 && $v !== $actorId))) as $recipient) {
                $this->notify($recipient, $issue, 'issue_updated', ['issue_no' => (string) $issue['issue_no'], 'title' => (string) $issue['title'], 'link' => '/issues/' . $issueId], $eventKey . ':' . $recipient);
            }
        } catch (Throwable) { /* notification best effort */ }
    }

    private function notify(int $userId, array $issue, string $template, array $vars, string $eventKey = ''): void
    {
        try {
            $dedupe = 'issue:' . $issue['id'] . ':' . $template . ':' . $userId . ($eventKey !== '' ? ':' . $eventKey : '');
            (new NotificationQueue($this->pdo))->enqueue($template, 'inapp', (string) $userId, $vars, ['issue_id' => (int) $issue['id']], $dedupe);
        } catch (Throwable) { /* notification is best-effort */ }
    }

    /** @param mixed $labels */
    private function normalizeLabels(mixed $labels): array
    {
        if (is_string($labels)) { $labels = preg_split('/[,，\s]+/u', $labels) ?: []; }
        if (!is_array($labels)) { return []; }
        $out = [];
        foreach ($labels as $l) {
            $l = trim((string) $l);
            if ($l !== '' && mb_strlen($l) <= 40) { $out[] = $l; }
            if (count($out) >= 20) { break; }
        }
        return array_values(array_unique($out));
    }

    private function decorate(array $row): array
    {
        if (array_key_exists('w5h2_completeness', $row)) {
            $row['w5h2_completeness'] = $row['w5h2_completeness'] === null ? null : (int) $row['w5h2_completeness'];
        }
        $row['labels'] = $row['labels_json'] ? (json_decode((string) $row['labels_json'], true) ?: []) : [];
        unset($row['labels_json']);
        $row['labels'] = is_array($row['labels']) ? $row['labels'] : [];
        $row['status_label'] = self::STATUSES[(string) $row['status_code']][0] ?? (string) $row['status_code'];
        $row['priority_label'] = self::PRIORITIES[(string) $row['priority']] ?? (string) $row['priority'];
        $row['severity_label'] = self::SEVERITIES[(string) $row['severity']] ?? (string) $row['severity'];
        $row['type_label'] = self::TYPES[(string) $row['issue_type']] ?? (string) $row['issue_type'];
        $row['scope_label'] = self::SCOPES[(string) $row['scope_type']] ?? (string) $row['scope_type'];
        $row['sla_state'] = 'none';
        if ((string) $row['state'] === 'closed') { $row['sla_state'] = 'closed'; }
        elseif (!empty($row['sla_due_at'])) {
            $due = strtotime((string) $row['sla_due_at']);
            if ($due !== false) {
                $row['sla_state'] = time() > $due ? 'breached' : (($due - time()) < 7200 ? 'at_risk' : 'ok');
            }
        }
        return $row;
    }
}
