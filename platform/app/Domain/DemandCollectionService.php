<?php
declare(strict_types=1);

/** 逾期应收催收：生成分级任务、发送通知、记录承诺/关闭状态。 */
final class DemandCollectionService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string,mixed> */
    public function scan(bool $execute = true): array
    {
        $created = 0; $updated = 0; $notified = 0; $tasks = [];
        $today = new DateTimeImmutable('today');
        try {
            $stmt = $this->pdo->query('SELECT bill_no,rfq_no,buyer_id,amount,received_amount,due_date FROM sc_demand_receivable WHERE amount>received_amount');
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            $rows = [];
        }
        foreach ($rows as $row) {
            $due = (string) ($row['due_date'] ?? '');
            $outstanding = round((float) $row['amount'] - (float) $row['received_amount'], 2);
            if ($outstanding <= 0 || $due === '' || $due >= $today->format('Y-m-d')) { continue; }
            $days = (int) $today->diff(new DateTimeImmutable($due))->format('%a');
            $level = $days > 60 ? 3 : ($days > 30 ? 2 : 1);
            $billNo = (string) $row['bill_no'];
            $existing = $this->find($billNo);
            $now = date('Y-m-d H:i:s');
            if ($execute) {
                if ($existing === null) {
                    $this->pdo->prepare("INSERT INTO sc_demand_collection_task (bill_no,rfq_no,buyer_id,overdue_days,outstanding,level,status,last_notified_at,created_at,updated_at) VALUES (?,?,?,?,?,?,'open',?,?,?)")
                        ->execute([$billNo, (string) $row['rfq_no'], (int) $row['buyer_id'], $days, $outstanding, $level, $now, $now, $now]);
                    $created++;
                } else {
                    $status = (string) ($existing['status'] ?? 'open');
                    if ($status === 'closed') { $status = 'open'; }
                    $this->pdo->prepare('UPDATE sc_demand_collection_task SET overdue_days=?,outstanding=?,level=?,status=?,last_notified_at=?,updated_at=? WHERE bill_no=?')
                        ->execute([$days, $outstanding, max($level, (int) ($existing['level'] ?? 1)), $status, $now, $now, $billNo]);
                    $updated++;
                }
                try {
                    (new PdoDemandNotificationRepository($this->pdo))->push((int) $row['buyer_id'], '', (string) $row['rfq_no'], 'collection', '应收逾期提醒', '账单 ' . $billNo . ' 已逾期 ' . $days . ' 天，待收 ' . number_format($outstanding, 2) . ' 元，请尽快处理。', '/demands/finance', 'demand:collection:' . $billNo . ':' . date('Ymd') . ':' . $level);
                    $notified++;
                } catch (Throwable) {}
            }
            $tasks[] = ['bill_no' => $billNo, 'rfq_no' => (string) $row['rfq_no'], 'buyer_id' => (int) $row['buyer_id'], 'overdue_days' => $days, 'outstanding' => $outstanding, 'level' => $level];
        }
        return ['execute' => $execute, 'created' => $created, 'updated' => $updated, 'notified' => $notified, 'tasks' => $tasks];
    }

    /** @return array<int,array<string,mixed>> */
    public function list(int $limit = 100): array
    {
        $limit = max(1, min(500, $limit));
        try { return $this->pdo->query('SELECT * FROM sc_demand_collection_task ORDER BY level DESC, overdue_days DESC, id DESC LIMIT ' . $limit)->fetchAll(PDO::FETCH_ASSOC) ?: []; } catch (Throwable) { return []; }
    }

    /** @return array<string,mixed>|null */
    public function find(string $billNo): ?array
    {
        try {
            $stmt = $this->pdo->prepare('SELECT * FROM sc_demand_collection_task WHERE bill_no=? LIMIT 1');
            $stmt->execute([$billNo]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return is_array($row) ? $row : null;
        } catch (Throwable) { return null; }
    }

    public function updateStatus(int $id, string $status, int $assigneeId = 0, ?string $promiseDate = null, string $note = ''): void
    {
        if (!in_array($status, ['open', 'contacted', 'promised', 'closed'], true)) { throw new InvalidArgumentException('催收状态非法'); }
        $this->pdo->prepare('UPDATE sc_demand_collection_task SET status=?,assignee_id=?,promise_date=?,note=?,updated_at=? WHERE id=?')
            ->execute([$status, $assigneeId, $promiseDate, mb_substr($note, 0, 500), date('Y-m-d H:i:s'), $id]);
    }
}
