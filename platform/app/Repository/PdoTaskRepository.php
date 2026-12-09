<?php
declare(strict_types=1);

/** Cross-role task persistence and dependency management. */
final class PdoTaskRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function create(string $role, ?int $ownerUserId, ?int $enterpriseId, ?int $projectId, string $title, string $description = '', string $priority = 'normal', ?string $dueDate = null, float $estimateHours = 0, int $parentId = 0): int
    {
        if (trim($title) === '') { throw new InvalidArgumentException('任务标题不能为空'); }
        if (!in_array($role, ['buyer', 'seller', 'merchant', 'enterprise', 'platform'], true)) { throw new InvalidArgumentException('角色非法'); }
        if (!in_array($priority, ['low', 'normal', 'high', 'urgent'], true)) { throw new InvalidArgumentException('优先级非法'); }
        $no = 'TK-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
        $stmt = $this->pdo->prepare("INSERT INTO sc_task (task_no,title,description,role,owner_user_id,enterprise_id,project_id,parent_id,priority,status,progress,due_date,estimate_hours) VALUES (?,?,?,?,?,?,?,?,?,'todo',0,?,?)");
        $stmt->execute([$no, trim($title), $description, $role, $ownerUserId, $enterpriseId, $projectId, $parentId, $priority, $dueDate, max(0, $estimateHours)]);
        $id = (int) $this->pdo->lastInsertId();
        $this->log($id, $ownerUserId, 'created', $title);
        return $id;
    }

    /** @return array<int,array<string,mixed>> */
    public function list(string $role = '', ?int $ownerUserId = null, string $status = '', ?int $projectId = null, string $dueFilter = ''): array
    {
        $where = []; $args = [];
        if ($role !== '') { $where[] = 'role=?'; $args[] = $role; }
        if ($ownerUserId !== null && $ownerUserId > 0) { $where[] = 'owner_user_id=?'; $args[] = $ownerUserId; }
        if ($status !== '') { $where[] = 'status=?'; $args[] = $status; }
        if ($projectId !== null && $projectId > 0) { $where[] = 'project_id=?'; $args[] = $projectId; }
        if ($dueFilter === 'overdue') {
            $where[] = "due_date IS NOT NULL AND due_date <> '' AND due_date < ? AND status NOT IN ('done','cancelled')";
            $args[] = date('Y-m-d');
        } elseif ($dueFilter === 'today') {
            $where[] = "due_date = ?";
            $args[] = date('Y-m-d');
        } elseif ($dueFilter === 'unowned') {
            $where[] = '(owner_user_id IS NULL OR owner_user_id=0)';
        }
        $sql = 'SELECT * FROM sc_task' . ($where === [] ? '' : ' WHERE ' . implode(' AND ', $where)) . ' ORDER BY CASE priority WHEN \'urgent\' THEN 4 WHEN \'high\' THEN 3 WHEN \'normal\' THEN 2 ELSE 1 END DESC, due_date IS NULL, due_date ASC, id DESC LIMIT 300';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($args);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function update(int $id, string $status, int $progress, ?int $userId = null, string $note = ''): void
    {
        if (!in_array($status, ['todo', 'doing', 'blocked', 'review', 'done', 'cancelled'], true)) { throw new InvalidArgumentException('状态非法'); }
        $progress = max(0, min(100, $progress));
        $this->transaction(function () use ($id, $status, $progress, $userId, $note): void {
            if ($status === 'done') {
                $blocking = $this->incompleteDependencies($id);
                if ($blocking !== []) {
                    throw new InvalidArgumentException('依赖未完成，不能标记完成：' . implode('、', array_map(static fn (array $row): string => '#' . $row['id'], array_slice($blocking, 0, 3))));
                }
            }
            $stmt = $this->pdo->prepare('UPDATE sc_task SET status=?,progress=?,updated_at=CURRENT_TIMESTAMP WHERE id=?');
            $stmt->execute([$status, $progress, $id]);
            if ($stmt->rowCount() === 0) {
                // MySQL 同秒同值更新可能返回 0；用存在性区分“无变化”和“不存在”。
                $exists = $this->pdo->prepare('SELECT 1 FROM sc_task WHERE id=? LIMIT 1');
                $exists->execute([$id]);
                if ($exists->fetchColumn() === false) { throw new RuntimeException('任务不存在'); }
                return;
            }
            $this->log($id, $userId, $status, $note);
        });
    }

    private function transaction(callable $work): mixed
    {
        $owns = !$this->pdo->inTransaction();
        if ($owns) { $this->pdo->beginTransaction(); }
        try {
            $result = $work();
            if ($owns && $this->pdo->inTransaction()) { $this->pdo->commit(); }
            return $result;
        } catch (Throwable $e) {
            if ($owns && $this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
    }

    public function addDependency(int $taskId, int $dependsOnId): void
    {
        if ($taskId < 1 || $dependsOnId < 1 || $taskId === $dependsOnId) { throw new InvalidArgumentException('依赖非法'); }
        if ($this->hasPath($dependsOnId, $taskId)) { throw new RuntimeException('循环依赖拒绝'); }
        $stmt = $this->pdo->prepare('INSERT INTO sc_task_dependency (task_id,depends_on_id) VALUES (?,?)');
        try {
            $stmt->execute([$taskId, $dependsOnId]);
        } catch (PDOException $e) {
            // 仅唯一键冲突映射为“依赖已存在”，连接/表结构错误继续上抛。
            if ((string) $e->getCode() === '23000') {
                throw new RuntimeException('依赖已存在', 0, $e);
            }
            throw $e;
        }
    }

    public function hasPath(int $from, int $to): bool
    {
        $seen = []; $stack = [$from];
        $stmt = $this->pdo->prepare('SELECT depends_on_id FROM sc_task_dependency WHERE task_id=?');
        while ($stack !== []) {
            $id = array_pop($stack);
            if ($id === $to && $from !== $to) { return true; }
            if (isset($seen[$id])) { continue; }
            $seen[$id] = true;
            $stmt->execute([$id]);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) ?: [] as $next) { $stack[] = (int) $next; }
        }
        return false;
    }

    /** @return array<int,array<int,string>> */
    public function dependencyMap(): array
    {
        $out = [];
        foreach ($this->pdo->query('SELECT task_id,depends_on_id FROM sc_task_dependency')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) { $out[(int) $r['task_id']][] = (string) $r['depends_on_id']; }
        return $out;
    }

    /** @return array<string,int> */
    /** @return array<int,list<array{id:int,title:string,status:string}>> task_id => 依赖详情 */
    public function dependencyDetails(): array
    {
        $out = [];
        $stmt = $this->pdo->prepare('SELECT d.task_id,d.depends_on_id,t.title,t.status FROM sc_task_dependency d LEFT JOIN sc_task t ON t.id=d.depends_on_id ORDER BY d.task_id,d.depends_on_id');
        $stmt->execute();
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[(int) $row['task_id']][] = [
                'id' => (int) $row['depends_on_id'],
                'title' => (string) ($row['title'] ?? ''),
                'status' => (string) ($row['status'] ?? ''),
            ];
        }
        return $out;
    }

    /** @return list<array{id:int,title:string,status:string}> 未完成依赖 */
    public function incompleteDependencies(int $taskId): array
    {
        $stmt = $this->pdo->prepare("SELECT t.id,t.title,t.status FROM sc_task_dependency d JOIN sc_task t ON t.id=d.depends_on_id WHERE d.task_id=? AND t.status NOT IN ('done','cancelled') ORDER BY t.id");
        $stmt->execute([$taskId]);
        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'title' => (string) ($row['title'] ?? ''),
            'status' => (string) ($row['status'] ?? ''),
        ], $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    public function summary(?int $projectId = null): array
    {
        $out = ['todo' => 0, 'doing' => 0, 'blocked' => 0, 'review' => 0, 'done' => 0, 'cancelled' => 0];
        $sql = 'SELECT status,COUNT(*) n FROM sc_task' . ($projectId !== null && $projectId > 0 ? ' WHERE project_id=?' : '') . ' GROUP BY status';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($projectId !== null && $projectId > 0 ? [$projectId] : []);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) { $out[(string) $r['status']] = (int) $r['n']; }
        return $out;
    }

    private function log(int $taskId, ?int $userId, string $action, string $note): void
    {
        $stmt = $this->pdo->prepare('INSERT INTO sc_task_log (task_id,user_id,action,note) VALUES (?,?,?,?)');
        $stmt->execute([$taskId, $userId, $action, mb_substr($note, 0, 500)]);
    }
}
