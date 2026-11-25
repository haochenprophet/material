<?php
declare(strict_types=1);

/** Supply-chain follow-up: material→production→transport→logistics→delivery→inspection→payment. */
final class PdoSupplyFollowupRepository
{
    private const STAGES = ['material_ready', 'production', 'transport', 'logistics', 'delivery', 'inspection', 'payment', 'closed'];
    private const DUE_HOURS = ['material_ready' => 24, 'production' => 72, 'transport' => 24, 'logistics' => 48, 'delivery' => 24, 'inspection' => 24, 'payment' => 72, 'closed' => 0];

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function createCase(?int $enterpriseId, ?int $projectId, ?int $supplierId, string $part, string $name, string $poRef = '', ?int $owner = null, ?string $now = null): int
    {
        if (trim($part) === '' || trim($name) === '') { throw new InvalidArgumentException('物料不能为空'); }
        $no = 'FU-' . date('Ymd', strtotime($now ?? 'now')) . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
        $due = $this->due('material_ready', $now);
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("INSERT INTO sc_followup_case (case_no,enterprise_id,project_id,supplier_id,material_part,material_name,po_ref,stage,status,owner_user_id,due_at,last_event_at) VALUES (?,?,?,?,?,?,?,'material_ready','open',?,?,CURRENT_TIMESTAMP)");
            $stmt->execute([$no, $enterpriseId, $projectId, $supplierId, trim($part), trim($name), $poRef, $owner, $due]);
            $id = (int) $this->pdo->lastInsertId();
            $this->event($id, 'material_ready', 'created', '跟单建立', $owner);
            $this->notify($id, '跟单已建立', '物料 ' . $part . ' 已进入备料跟进，请供应商确认。');
            $this->pdo->commit();
            return $id;
        } catch (Throwable $e) { if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); } throw $e; }
    }

    public function advance(int $caseId, string $stage, ?int $actor = null, string $note = ''): void
    {
        if (!in_array($stage, self::STAGES, true)) { throw new InvalidArgumentException('阶段非法'); }
        $stmt = $this->pdo->prepare('SELECT stage,status FROM sc_followup_case WHERE id=?');
        $stmt->execute([$caseId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) { throw new RuntimeException('跟单不存在'); }
        if ($row['status'] === 'closed') { throw new RuntimeException('跟单已关闭'); }
        $current = array_search((string) $row['stage'], self::STAGES, true);
        $target = array_search($stage, self::STAGES, true);
        if ($target !== $current + 1) { throw new RuntimeException('阶段必须顺序推进'); }
        $status = $stage === 'closed' ? 'closed' : 'open';
        $due = $this->due($stage);
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare('UPDATE sc_followup_case SET stage=?,status=?,due_at=?,last_event_at=CURRENT_TIMESTAMP WHERE id=?');
            $stmt->execute([$stage, $status, $due, $caseId]);
            $this->event($caseId, $stage, 'stage', $note !== '' ? $note : ('推进到 ' . $stage), $actor);
            $this->notify($caseId, '跟单阶段更新', '阶段已推进至 ' . $stage . ($note !== '' ? '：' . $note : ''));
            $this->pdo->commit();
        } catch (Throwable $e) { if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); } throw $e; }
    }

    /** @return array<int,array<string,mixed>> */
    public function cases(string $status = ''): array
    {
        $where = $status !== '' ? 'WHERE status=?' : '';
        $stmt = $this->pdo->prepare("SELECT *, CASE WHEN status='open' AND due_at<CURRENT_TIMESTAMP THEN 1 ELSE 0 END AS overdue FROM sc_followup_case {$where} ORDER BY id DESC LIMIT 200");
        $stmt->execute($status !== '' ? [$status] : []);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_followup_case WHERE id=?');
        $stmt->execute([$id]);
        $r = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($r) ? $r : null;
    }

    /** @return array<int,array<string,mixed>> */
    public function events(int $caseId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_followup_event WHERE case_id=? ORDER BY id ASC');
        $stmt->execute([$caseId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int,array<string,mixed>> */
    public function notifications(int $caseId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_followup_notification WHERE case_id=? ORDER BY id DESC LIMIT 100');
        $stmt->execute([$caseId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function markNotificationRead(int $id): void
    {
        $stmt = $this->pdo->prepare("UPDATE sc_followup_notification SET status='read' WHERE id=?");
        $stmt->execute([$id]);
    }

    /** @return array{total:int,open:int,at_risk:int,closed:int} */
    public function summary(): array
    {
        $r = $this->pdo->query("SELECT COUNT(*) AS total, COALESCE(SUM(status='open'),0) AS open_count, COALESCE(SUM(status='open' AND due_at<CURRENT_TIMESTAMP),0) AS at_risk, COALESCE(SUM(status='closed'),0) AS closed_count FROM sc_followup_case")->fetch(PDO::FETCH_ASSOC) ?: [];
        return ['total' => (int) ($r['total'] ?? 0), 'open' => (int) ($r['open_count'] ?? 0), 'at_risk' => (int) ($r['at_risk'] ?? 0), 'closed' => (int) ($r['closed_count'] ?? 0)];
    }

    private function due(string $stage, ?string $now = null): ?string
    {
        $hours = self::DUE_HOURS[$stage] ?? 24;
        if ($hours === 0) { return null; }
        return date('Y-m-d H:i:s', strtotime(($now ?? 'now') . ' +' . $hours . ' hours'));
    }

    private function event(int $caseId, string $stage, string $type, string $note, ?int $actor): void
    {
        $stmt = $this->pdo->prepare('INSERT INTO sc_followup_event (case_id,stage,event_type,note,actor_user_id) VALUES (?,?,?,?,?)');
        $stmt->execute([$caseId, $stage, $type, mb_substr($note, 0, 500), $actor]);
    }

    private function notify(int $caseId, string $title, string $body): void
    {
        foreach (['supplier', 'buyer', 'platform'] as $type) {
            $stmt = $this->pdo->prepare("INSERT INTO sc_followup_notification (case_id,recipient_type,title,body,status,sent_at) VALUES (?,?,?,?,'sent',CURRENT_TIMESTAMP)");
            $stmt->execute([$caseId, $type, mb_substr($title, 0, 200), mb_substr($body, 0, 1000)]);
        }
    }
}
