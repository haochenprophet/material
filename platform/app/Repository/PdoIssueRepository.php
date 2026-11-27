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
        'done' => ['已解决', 'done', true],
        'canceled' => ['已取消', 'canceled', true],
        'duplicate' => ['重复问题', 'canceled', true],
    ];

    /** @var array<string,list<string>> */
    public const TRANSITIONS = [
        'triage' => ['todo', 'in_progress', 'canceled', 'duplicate'],
        'todo' => ['in_progress', 'waiting', 'done', 'canceled'],
        'in_progress' => ['waiting', 'done', 'todo', 'canceled'],
        'waiting' => ['in_progress', 'done', 'canceled'],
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

    /** @param array<string,mixed> $data */
    public function create(array $data, ?int $actorId = null): int
    {
        $title = trim((string) ($data['title'] ?? ''));
        $description = trim((string) ($data['description'] ?? ''));
        if ($title === '' || mb_strlen($title) > 200) { throw new InvalidArgumentException('问题标题不能为空且不超过 200 字'); }
        if ($description === '' || mb_strlen($description) > 20000) { throw new InvalidArgumentException('问题描述不能为空'); }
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
                trim((string) ($data['queue_code'] ?? 'triage')) ?: 'triage',
                $priority, $severity,
                isset($data['assignee_user_id']) && (int) $data['assignee_user_id'] > 0 ? 'todo' : 'triage',
                'open', $labels === [] ? null : json_encode($labels, JSON_UNESCAPED_UNICODE), $slaDue,
                $idempotency !== '' ? hash('sha256', $idempotency) : null,
            ]);
            $id = (int) $this->pdo->lastInsertId();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
        $reporter = (int) ($data['reporter_user_id'] ?? $actorId ?? 0);
        if ($reporter > 0) { $this->watch($id, $reporter); }
        $this->event($id, $actorId, 'created', [], ['status_code' => 'triage', 'priority' => $priority, 'severity' => $severity], '创建问题');
        $this->pdo->commit();
        if (!empty($data['assignee_user_id'])) {
            $this->assign($id, (int) $data['assignee_user_id'], $actorId);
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
    public function listForUser(int $userId, string $role, array $filters = []): array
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
        if (($filters['overdue'] ?? '') === '1') {
            $where[] = "state='open' AND sla_due_at IS NOT NULL AND sla_due_at<CURRENT_TIMESTAMP";
        }
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(title LIKE ? OR description LIKE ? OR issue_no LIKE ?)';
            $like = '%' . $q . '%';
            $args[] = $like; $args[] = $like; $args[] = $like;
        }
        $sql = 'SELECT * FROM sc_issue' . ($where === [] ? '' : ' WHERE ' . implode(' AND ', $where))
            . " ORDER BY CASE state WHEN 'open' THEN 0 ELSE 1 END, CASE priority WHEN 'urgent' THEN 4 WHEN 'high' THEN 3 WHEN 'normal' THEN 2 ELSE 1 END DESC, sla_due_at IS NULL, sla_due_at ASC, id DESC LIMIT 300";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($args);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        return array_map(fn (array $r): array => $this->decorate($r), $rows);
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
        $body = trim($body);
        if ($body === '') { throw new InvalidArgumentException('评论内容不能为空'); }
        if (mb_strlen($body) > 10000) { throw new InvalidArgumentException('评论过长'); }
        if (!in_array($type, ['public', 'internal'], true)) { throw new InvalidArgumentException('评论类型非法'); }
        $issue = $this->find($issueId);
        if ($issue === null || (string) $issue['state'] === 'closed') { throw new RuntimeException('问题不存在或已关闭'); }
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare('INSERT INTO sc_issue_note (issue_id,user_id,note_type,body,meta_json) VALUES (?,?,?,?,?)');
            $stmt->execute([$issueId, $userId, $type, $body, $meta === [] ? null : json_encode($meta, JSON_UNESCAPED_UNICODE)]);
            $id = (int) $this->pdo->lastInsertId();
            $this->pdo->prepare('UPDATE sc_issue SET first_response_at=COALESCE(first_response_at,CURRENT_TIMESTAMP),updated_at=CURRENT_TIMESTAMP WHERE id=?')->execute([$issueId]);
            $this->event($issueId, $userId, 'note_added', [], ['note_id' => $id, 'type' => $type], $type === 'internal' ? '内部备注' : '公开回复');
            $this->pdo->commit();
            return $id;
        } catch (Throwable $e) { if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); } throw $e; }
    }

    public function assign(int $issueId, int $assigneeId, ?int $actorId = null): void
    {
        if ($assigneeId < 1) { throw new InvalidArgumentException('处理人非法'); }
        $issue = $this->find($issueId);
        if ($issue === null) { throw new RuntimeException('问题不存在'); }
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('UPDATE sc_issue SET assignee_user_id=?, status_code=CASE WHEN status_code=\'triage\' THEN \'todo\' ELSE status_code END, updated_at=CURRENT_TIMESTAMP WHERE id=?')->execute([$assigneeId, $issueId]);
            $this->watch($issueId, $assigneeId);
            $this->event($issueId, $actorId, 'assigned', ['assignee_user_id' => $issue['assignee_user_id'] ?? null], ['assignee_user_id' => $assigneeId], '分派问题');
            $this->todo($assigneeId, $issueId, 'assigned', 'issue:' . $issueId . ':assigned:' . $assigneeId);
            $this->notify($assigneeId, $issue, 'issue_assigned', ['issue_no' => (string) $issue['issue_no'], 'title' => (string) $issue['title'], 'link' => '/issues/' . $issueId]);
            $this->pdo->commit();
        } catch (Throwable $e) { if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); } throw $e; }
    }

    public function transition(int $issueId, string $status, ?int $actorId = null, string $note = ''): void
    {
        if (!isset(self::STATUSES[$status])) { throw new InvalidArgumentException('状态非法'); }
        $issue = $this->find($issueId);
        if ($issue === null) { throw new RuntimeException('问题不存在'); }
        $from = (string) $issue['status_code'];
        if ($from !== $status && !in_array($status, self::TRANSITIONS[$from] ?? [], true)) {
            throw new RuntimeException('状态流转不允许');
        }
        $closes = (bool) self::STATUSES[$status][2];
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("UPDATE sc_issue SET status_code=?, state=?, resolved_at=CASE WHEN ?='done' THEN COALESCE(resolved_at,CURRENT_TIMESTAMP) ELSE resolved_at END, closed_at=CASE WHEN ?=1 THEN COALESCE(closed_at,CURRENT_TIMESTAMP) ELSE NULL END, reopen_count=reopen_count+CASE WHEN ?='todo' AND state='closed' THEN 1 ELSE 0 END, updated_at=CURRENT_TIMESTAMP WHERE id=?");
            $stmt->bindValue(1, $status, PDO::PARAM_STR);
            $stmt->bindValue(2, $closes ? 'closed' : 'open', PDO::PARAM_STR);
            $stmt->bindValue(3, $status, PDO::PARAM_STR);
            $stmt->bindValue(4, $closes ? 1 : 0, PDO::PARAM_INT);
            $stmt->bindValue(5, $status, PDO::PARAM_STR);
            $stmt->bindValue(6, $issueId, PDO::PARAM_INT);
            $stmt->execute();
            $this->event($issueId, $actorId, 'status_changed', ['status_code' => $from], ['status_code' => $status], $note !== '' ? mb_substr($note, 0, 500) : '状态变更');
            $this->pdo->commit();
        } catch (Throwable $e) { if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); } throw $e; }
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
    public function users(): array
    {
        try {
            return $this->pdo->query("SELECT id,display_name,email FROM user WHERE status='active' AND deleted_at IS NULL ORDER BY display_name LIMIT 200")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            return [];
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

    private function watch(int $issueId, int $userId): void
    {
        if ($userId < 1) { return; }
        try { $this->pdo->prepare('INSERT INTO sc_issue_watcher (issue_id,user_id) VALUES (?,?)')->execute([$issueId, $userId]); } catch (Throwable) { /* duplicate or SQLite */ }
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
        } catch (Throwable) { /* duplicate or optional table */ }
    }

    private function notify(int $userId, array $issue, string $template, array $vars): void
    {
        try {
            (new NotificationQueue($this->pdo))->enqueue($template, 'inapp', (string) $userId, $vars, ['issue_id' => (int) $issue['id']], 'issue:' . $issue['id'] . ':' . $template . ':' . $userId);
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
