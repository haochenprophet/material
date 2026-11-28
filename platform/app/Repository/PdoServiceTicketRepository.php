<?php
declare(strict_types=1);

/** Cross-segment service tickets: buyer/seller/merchant/enterprise support. */
final class PdoServiceTicketRepository
{
    private const SLA_HOURS = ['low' => 72, 'normal' => 24, 'high' => 8, 'urgent' => 2];
    private const TYPES = ['buyer', 'seller', 'merchant', 'enterprise'];
    private const STATUSES = ['open', 'in_progress', 'waiting', 'resolved', 'closed'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function create(string $accountType, ?int $userId, ?int $enterpriseId, string $category, string $subject, string $description, string $priority = 'normal'): int
    {
        if (!in_array($accountType, self::TYPES, true)) { throw new InvalidArgumentException('服务对象非法'); }
        if (trim($category) === '' || trim($subject) === '' || trim($description) === '') { throw new InvalidArgumentException('分类/标题/描述不能为空'); }
        if (!isset(self::SLA_HOURS[$priority])) { throw new InvalidArgumentException('优先级非法'); }
        $no = 'SV-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
        $due = date('Y-m-d H:i:s', time() + self::SLA_HOURS[$priority] * 3600);
        $stmt = $this->pdo->prepare("INSERT INTO sc_service_ticket (ticket_no,account_type,user_id,enterprise_id,category,subject,description,priority,status,sla_due_at) VALUES (?,?,?,?,?,?,?,?,'open',?)");
        $stmt->execute([$no, $accountType, $userId, $enterpriseId, trim($category), trim($subject), trim($description), $priority, $due]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @return array<int,array<string,mixed>> */
    public function ticketsForUser(int $userId): array
    {
        $stmt = $this->pdo->prepare('SELECT *, CASE WHEN status IN (\'open\',\'in_progress\',\'waiting\') AND sla_due_at<CURRENT_TIMESTAMP THEN 1 ELSE 0 END AS overdue FROM sc_service_ticket WHERE user_id=? ORDER BY id DESC LIMIT 100');
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int,array<string,mixed>> */
    public function all(string $status = ''): array
    {
        if ($status !== '') {
            $stmt = $this->pdo->prepare('SELECT * FROM sc_service_ticket WHERE status=? ORDER BY id DESC LIMIT 200');
            $stmt->execute([$status]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }
        return $this->pdo->query('SELECT * FROM sc_service_ticket ORDER BY id DESC LIMIT 200')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_service_ticket WHERE id=?');
        $stmt->execute([$id]);
        $r = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($r) ? $r : null;
    }

    /** @return array<int,array<string,mixed>> */
    public function replies(int $ticketId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_service_reply WHERE ticket_id=? ORDER BY id ASC');
        $stmt->execute([$ticketId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function reply(int $ticketId, ?int $userId, string $body, string $role = 'user'): int
    {
        if (trim($body) === '') { throw new InvalidArgumentException('回复内容不能为空'); }
        if (!in_array($role, ['user', 'staff'], true)) { throw new InvalidArgumentException('回复角色非法'); }
        if ($this->find($ticketId) === null) { throw new RuntimeException('工单不存在'); }
        $stmt = $this->pdo->prepare('INSERT INTO sc_service_reply (ticket_id,user_id,author_role,body) VALUES (?,?,?,?)');
        $stmt->execute([$ticketId, $userId, $role, trim($body)]);
        $id = (int) $this->pdo->lastInsertId();
        $stmt = $this->pdo->prepare("UPDATE sc_service_ticket SET status=CASE WHEN status='resolved' OR status='closed' THEN status ELSE 'in_progress' END WHERE id=?");
        $stmt->execute([$ticketId]);
        return $id;
    }

    public function setStatus(int $ticketId, string $status, ?int $assignee = null): void
    {
        if (!in_array($status, self::STATUSES, true)) { throw new InvalidArgumentException('状态非法'); }
        $stmt = $this->pdo->prepare('UPDATE sc_service_ticket SET status=?, assignee_user_id=COALESCE(?,assignee_user_id) WHERE id=?');
        $stmt->execute([$status, $assignee, $ticketId]);
        if ($stmt->rowCount() < 1) {
            $exists = $this->pdo->prepare('SELECT 1 FROM sc_service_ticket WHERE id=? LIMIT 1');
            $exists->execute([$ticketId]);
            if ($exists->fetchColumn() === false) { throw new RuntimeException('工单不存在'); }
        }
    }

    /** @return array{total:int,open:int,overdue:int,resolved:int} */
    public function summary(): array
    {
        $r = $this->pdo->query("SELECT COUNT(*) AS total, COALESCE(SUM(status IN ('open','in_progress','waiting')),0) AS open_count, COALESCE(SUM(status IN ('open','in_progress','waiting') AND sla_due_at<CURRENT_TIMESTAMP),0) AS overdue, COALESCE(SUM(status IN ('resolved','closed')),0) AS resolved FROM sc_service_ticket")->fetch(PDO::FETCH_ASSOC) ?: [];
        return ['total' => (int) ($r['total'] ?? 0), 'open' => (int) ($r['open_count'] ?? 0), 'overdue' => (int) ($r['overdue'] ?? 0), 'resolved' => (int) ($r['resolved'] ?? 0)];
    }
}
