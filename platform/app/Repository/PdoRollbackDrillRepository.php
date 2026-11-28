<?php
declare(strict_types=1);

/**
 * 回滚演练仓储（M10 F08）：
 * - sc_rollback_drill：演练主记录（drill_key 幂等，keyset 游标分页）；
 * - sc_rollback_drill_step：演练步骤（(drill_key, step_no) 幂等，重放不产生重复行）；
 * - sc_rollback_drill_checkpoint：校验点（checkpoint_key 幂等，游标分页）。
 *
 * 约定：
 * - 非法参数抛 InvalidArgumentException，由领域服务转结构化错误；
 * - 只新增 / 更新状态，不删除数据（cleanup 需人工确认）；
 * - 仓储异常不携带 SQL。
 */
final class PdoRollbackDrillRepository
{
    public const DRILL_TABLE = 'sc_rollback_drill';
    public const STEP_TABLE = 'sc_rollback_drill_step';
    public const CHECKPOINT_TABLE = 'sc_rollback_drill_checkpoint';
    public const MAX_LIMIT = 100;
    public const DRILL_KEY_PATTERN = '/^[a-z0-9][a-z0-9._-]{2,63}$/';
    public const STEP_MAX = 20;

    private const DRILL_COLUMNS = 'id,drill_key,service,target_version,rollback_version,status,steps_total,steps_done,reason,created_by,created_at,updated_at,finished_at';
    private const STEP_COLUMNS = 'id,drill_key,step_no,name,status,detail,started_at,finished_at';
    private const CHECKPOINT_COLUMNS = 'id,drill_key,checkpoint_key,metric,baseline,observed,tolerance,ok,captured_at';

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * 幂等创建演练。
     *
     * @param array{drill_key?:string,service?:string,target_version?:string,rollback_version?:string,steps?:array<int,string>,reason?:string,created_by?:string} $drill
     * @return array{id:int,drill_key:string,created:bool,duplicate:bool,row:array<string,mixed>}
     */
    public function createDrill(array $drill): array
    {
        $normalized = $this->validateDrill($drill);
        $existing = $this->findDrill($normalized['drill_key']);
        if ($existing !== null) {
            return ['id' => (int) $existing['id'], 'drill_key' => $normalized['drill_key'], 'created' => false, 'duplicate' => true, 'row' => $existing];
        }
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO ' . self::DRILL_TABLE . ' (drill_key,service,target_version,rollback_version,status,steps_total,steps_done,reason,created_by,created_at,updated_at,finished_at)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?)'
            );
            $stmt->execute([
                $normalized['drill_key'],
                $normalized['service'],
                $normalized['target_version'],
                $normalized['rollback_version'],
                'PLANNED',
                0,
                0,
                $normalized['reason'],
                $normalized['created_by'],
                $normalized['created_at'],
                $normalized['updated_at'],
                null,
            ]);
            $row = $this->findDrill($normalized['drill_key']);
            if ($row === null) {
                throw new RuntimeException('回滚演练写入后读取失败');
            }
            return ['id' => (int) $row['id'], 'drill_key' => $normalized['drill_key'], 'created' => true, 'duplicate' => false, 'row' => $row];
        } catch (PDOException) {
            $again = $this->findDrill($normalized['drill_key']);
            if ($again !== null) {
                return ['id' => (int) $again['id'], 'drill_key' => $normalized['drill_key'], 'created' => false, 'duplicate' => true, 'row' => $again];
            }
            throw new RuntimeException('回滚演练写入失败');
        }
    }

    /** @return array<string,mixed>|null */
    public function findDrill(string $drillKey): ?array
    {
        $drillKey = trim($drillKey);
        if ($drillKey === '') {
            throw new InvalidArgumentException('drill_key 不能为空');
        }
        if (preg_match(self::DRILL_KEY_PATTERN, $drillKey) !== 1) {
            throw new InvalidArgumentException('drill_key 格式非法');
        }
        $stmt = $this->pdo->prepare('SELECT ' . self::DRILL_COLUMNS . ' FROM ' . self::DRILL_TABLE . ' WHERE drill_key=? LIMIT 1');
        $stmt->execute([$drillKey]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->castDrill($row) : null;
    }

    /**
     * 演练列表（游标分页 + 状态/服务过滤）。
     *
     * @param array{status?:string,service?:string} $filters
     * @return array{items:array<int,array<string,mixed>>,next_cursor:?string,limit:int,cursor_applied:bool}
     */
    public function listDrills(array $filters = [], ?string $cursor = null, int $limit = 20): array
    {
        $limit = max(1, min(self::MAX_LIMIT, $limit));
        [$clause, $args, $applied] = $this->cursorClause($cursor, null);
        $status = strtoupper(trim((string) ($filters['status'] ?? '')));
        if ($status !== '') {
            if (!in_array($status, RollbackDrillService::STATUSES, true)) {
                throw new InvalidArgumentException('演练状态非法');
            }
            $clause .= ' AND status=?';
            $args[] = $status;
        }
        $service = trim((string) ($filters['service'] ?? ''));
        if ($service !== '') {
            if (preg_match('/^[a-z0-9][a-z0-9._-]{1,39}$/', $service) !== 1) {
                throw new InvalidArgumentException('service 非法');
            }
            $clause .= ' AND service=?';
            $args[] = $service;
        }
        $stmt = $this->pdo->prepare('SELECT ' . self::DRILL_COLUMNS . ' FROM ' . self::DRILL_TABLE . ' WHERE 1=1' . $clause
            . ' ORDER BY id DESC LIMIT ' . ($limit + 1));
        $stmt->execute($args);
        $rows = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $rows[] = $this->castDrill($row);
        }
        $page = CursorPaginator::paginate($rows, $limit, 'desc');
        return ['items' => array_values($page['items']), 'next_cursor' => $page['next_cursor'], 'limit' => $limit, 'cursor_applied' => $applied];
    }

    /**
     * 更新演练状态/进度（未知字段忽略）。
     *
     * @param array{status?:string,steps_total?:int,steps_done?:int,reason?:string,finished_at?:?string} $changes
     * @return array<string,mixed>
     */
    public function updateDrill(string $drillKey, array $changes): array
    {
        $current = $this->findDrill($drillKey);
        if ($current === null) {
            throw new RuntimeException('回滚演练不存在');
        }
        $set = [];
        $args = [];
        if (array_key_exists('status', $changes)) {
            $status = strtoupper(trim((string) $changes['status']));
            if (!in_array($status, RollbackDrillService::STATUSES, true)) {
                throw new InvalidArgumentException('演练状态非法');
            }
            $set[] = 'status=?';
            $args[] = $status;
        }
        if (array_key_exists('steps_total', $changes)) {
            $total = (int) $changes['steps_total'];
            if ($total < 0 || $total > self::STEP_MAX) {
                throw new InvalidArgumentException('步骤总数越界');
            }
            $set[] = 'steps_total=?';
            $args[] = $total;
        }
        if (array_key_exists('steps_done', $changes)) {
            $done = (int) $changes['steps_done'];
            if ($done < 0 || $done > self::STEP_MAX) {
                throw new InvalidArgumentException('已完成步骤数越界');
            }
            $set[] = 'steps_done=?';
            $args[] = $done;
        }
        if (array_key_exists('reason', $changes)) {
            $reason = trim((string) $changes['reason']);
            if (mb_strlen($reason) > 200) {
                throw new InvalidArgumentException('原因最长 200 字符');
            }
            $set[] = 'reason=?';
            $args[] = $reason;
        }
        if (array_key_exists('finished_at', $changes)) {
            $finished = $changes['finished_at'];
            if ($finished !== null && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', (string) $finished) !== 1) {
                throw new InvalidArgumentException('完成时间格式非法');
            }
            $set[] = 'finished_at=?';
            $args[] = $finished;
        }
        if ($set === []) {
            return $current;
        }
        $set[] = 'updated_at=?';
        $args[] = date('Y-m-d H:i:s');
        $args[] = (string) $current['drill_key'];
        $stmt = $this->pdo->prepare('UPDATE ' . self::DRILL_TABLE . ' SET ' . implode(',', $set) . ' WHERE drill_key=?');
        $stmt->execute($args);
        $row = $this->findDrill((string) $current['drill_key']);
        if ($row === null) {
            throw new RuntimeException('回滚演练更新后读取失败');
        }
        return $row;
    }

    /**
     * 幂等写入步骤：(drill_key, step_no) 唯一；重放时更新状态与说明。
     *
     * @param array{drill_key?:string,step_no?:int,name?:string,status?:string,detail?:string,started_at?:string,finished_at?:?string} $step
     * @return array{id:int,created:bool,duplicate:bool,step_no:int}
     */
    public function addStep(array $step): array
    {
        $drillKey = trim((string) ($step['drill_key'] ?? ''));
        if ($drillKey === '' || preg_match(self::DRILL_KEY_PATTERN, $drillKey) !== 1) {
            throw new InvalidArgumentException('步骤 drill_key 非法');
        }
        $stepNo = (int) ($step['step_no'] ?? 0);
        if ($stepNo < 1 || $stepNo > self::STEP_MAX) {
            throw new InvalidArgumentException('step_no 必须在 1–20');
        }
        $name = trim((string) ($step['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 80) {
            throw new InvalidArgumentException('步骤名称必填且不超过 80 字符');
        }
        $status = strtolower(trim((string) ($step['status'] ?? 'pending')));
        if (!in_array($status, RollbackDrillService::STEP_STATUSES, true)) {
            throw new InvalidArgumentException('步骤状态非法');
        }
        $detail = trim((string) ($step['detail'] ?? ''));
        if (mb_strlen($detail) > 240) {
            throw new InvalidArgumentException('步骤说明最长 240 字符');
        }
        $started = $this->normalizeTime((string) ($step['started_at'] ?? ''));
        $finished = isset($step['finished_at']) && $step['finished_at'] !== null ? $this->normalizeTime((string) $step['finished_at']) : null;
        $existing = $this->findStep($drillKey, $stepNo);
        if ($existing !== null) {
            $stmt = $this->pdo->prepare('UPDATE ' . self::STEP_TABLE . ' SET name=?,status=?,detail=?,finished_at=? WHERE id=?');
            $stmt->execute([$name, $status, $detail, $finished, (int) $existing['id']]);
            return ['id' => (int) $existing['id'], 'created' => false, 'duplicate' => true, 'step_no' => $stepNo];
        }
        try {
            $stmt = $this->pdo->prepare('INSERT INTO ' . self::STEP_TABLE . ' (drill_key,step_no,name,status,detail,started_at,finished_at) VALUES (?,?,?,?,?,?,?)');
            $stmt->execute([$drillKey, $stepNo, $name, $status, $detail, $started, $finished]);
            return ['id' => (int) $this->pdo->lastInsertId(), 'created' => true, 'duplicate' => false, 'step_no' => $stepNo];
        } catch (PDOException) {
            $again = $this->findStep($drillKey, $stepNo);
            if ($again !== null) {
                return ['id' => (int) $again['id'], 'created' => false, 'duplicate' => true, 'step_no' => $stepNo];
            }
            throw new RuntimeException('回滚步骤写入失败');
        }
    }

    /** @return array<string,mixed>|null */
    private function findStep(string $drillKey, int $stepNo): ?array
    {
        $stmt = $this->pdo->prepare('SELECT ' . self::STEP_COLUMNS . ' FROM ' . self::STEP_TABLE . ' WHERE drill_key=? AND step_no=? LIMIT 1');
        $stmt->execute([$drillKey, $stepNo]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /**
     * 步骤列表（按 step_no 升序；最多 20 条，无需翻页）。
     *
     * @return array<int,array<string,mixed>>
     */
    public function listSteps(string $drillKey): array
    {
        $drillKey = trim($drillKey);
        if (preg_match(self::DRILL_KEY_PATTERN, $drillKey) !== 1) {
            throw new InvalidArgumentException('drill_key 格式非法');
        }
        $stmt = $this->pdo->prepare('SELECT ' . self::STEP_COLUMNS . ' FROM ' . self::STEP_TABLE . ' WHERE drill_key=? ORDER BY step_no ASC');
        $stmt->execute([$drillKey]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * 幂等写入校验点（checkpoint_key 唯一）。
     *
     * @param array{drill_key?:string,checkpoint_key?:string,metric?:string,baseline?:float|int,observed?:float|int,tolerance?:float|int,captured_at?:string} $checkpoint
     * @return array{id:int,created:bool,duplicate:bool,ok:bool}
     */
    public function recordCheckpoint(array $checkpoint): array
    {
        $drillKey = trim((string) ($checkpoint['drill_key'] ?? ''));
        if ($drillKey === '' || preg_match(self::DRILL_KEY_PATTERN, $drillKey) !== 1) {
            throw new InvalidArgumentException('校验点 drill_key 非法');
        }
        $key = trim((string) ($checkpoint['checkpoint_key'] ?? ''));
        if ($key === '' || preg_match('/^[a-z0-9][a-z0-9._:-]{2,79}$/', $key) !== 1) {
            throw new InvalidArgumentException('checkpoint_key 非法');
        }
        $metric = strtolower(trim((string) ($checkpoint['metric'] ?? '')));
        if (!in_array($metric, RollbackDrillService::METRICS, true)) {
            throw new InvalidArgumentException('metric 非法');
        }
        $baseline = (float) ($checkpoint['baseline'] ?? 0);
        $observed = (float) ($checkpoint['observed'] ?? 0);
        $tolerance = (float) ($checkpoint['tolerance'] ?? 0);
        if ($baseline < 0 || $observed < 0) {
            throw new InvalidArgumentException('baseline/observed 不能为负');
        }
        if ($tolerance < 0 || $tolerance > 100) {
            throw new InvalidArgumentException('tolerance 必须在 0–100 之间');
        }
        $allowed = round($baseline * (1 + $tolerance / 100), 4);
        $ok = $observed <= $allowed;
        $captured = $this->normalizeTime((string) ($checkpoint['captured_at'] ?? ''));
        $existing = $this->findCheckpoint($key);
        if ($existing !== null) {
            return ['id' => (int) $existing['id'], 'created' => false, 'duplicate' => true, 'ok' => (bool) $existing['ok']];
        }
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO ' . self::CHECKPOINT_TABLE . ' (drill_key,checkpoint_key,metric,baseline,observed,tolerance,ok,captured_at) VALUES (?,?,?,?,?,?,?,?)'
            );
            $stmt->execute([$drillKey, $key, $metric, $baseline, $observed, $tolerance, $ok ? 1 : 0, $captured]);
            return ['id' => (int) $this->pdo->lastInsertId(), 'created' => true, 'duplicate' => false, 'ok' => $ok];
        } catch (PDOException) {
            $again = $this->findCheckpoint($key);
            if ($again !== null) {
                return ['id' => (int) $again['id'], 'created' => false, 'duplicate' => true, 'ok' => (bool) $again['ok']];
            }
            throw new RuntimeException('校验点写入失败');
        }
    }

    /** @return array<string,mixed>|null */
    private function findCheckpoint(string $key): ?array
    {
        $stmt = $this->pdo->prepare('SELECT ' . self::CHECKPOINT_COLUMNS . ' FROM ' . self::CHECKPOINT_TABLE . ' WHERE checkpoint_key=? LIMIT 1');
        $stmt->execute([$key]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /**
     * 校验点列表（游标分页，可按 drill_key 过滤）。
     *
     * @return array{items:array<int,array<string,mixed>>,next_cursor:?string,limit:int,cursor_applied:bool}
     */
    public function listCheckpoints(?string $drillKey = null, ?string $cursor = null, int $limit = 20): array
    {
        $limit = max(1, min(self::MAX_LIMIT, $limit));
        [$clause, $args, $applied] = $this->cursorClause($cursor, 'id');
        $drillKey = $drillKey === null ? '' : trim($drillKey);
        if ($drillKey !== '') {
            if (preg_match(self::DRILL_KEY_PATTERN, $drillKey) !== 1) {
                throw new InvalidArgumentException('drill_key 格式非法');
            }
            $clause .= ' AND drill_key=?';
            $args[] = $drillKey;
        }
        $stmt = $this->pdo->prepare('SELECT ' . self::CHECKPOINT_COLUMNS . ' FROM ' . self::CHECKPOINT_TABLE . ' WHERE 1=1' . $clause
            . ' ORDER BY id DESC LIMIT ' . ($limit + 1));
        $stmt->execute($args);
        $rows = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $rows[] = $this->castCheckpoint($row);
        }
        $page = CursorPaginator::paginate($rows, $limit, 'desc');
        return ['items' => array_values($page['items']), 'next_cursor' => $page['next_cursor'], 'limit' => $limit, 'cursor_applied' => $applied];
    }

    /**
     * 汇总：总数 / 各状态 / 校验通过率。
     *
     * @return array{drills_total:int,by_status:array<string,int>,checkpoints_total:int,checks_passed:int,checks_failed:int,latest_drill_key:?string}
     */
    public function summary(): array
    {
        $byStatus = array_fill_keys(RollbackDrillService::STATUSES, 0);
        $checksPassed = 0;
        $checksFailed = 0;
        $sql = 'SELECT status,COUNT(*) AS c,NULL AS passed,NULL AS failed FROM ' . self::DRILL_TABLE . ' GROUP BY status'
            . ' UNION ALL '
            . 'SELECT NULL AS status,0 AS c,COALESCE(SUM(CASE WHEN ok=1 THEN 1 ELSE 0 END),0) AS passed,COALESCE(SUM(CASE WHEN ok<>1 THEN 1 ELSE 0 END),0) AS failed FROM ' . self::CHECKPOINT_TABLE;
        $stmt = $this->pdo->query($sql);
        foreach (($stmt !== false ? $stmt->fetchAll(PDO::FETCH_ASSOC) : []) ?: [] as $row) {
            if ($row['status'] === null) {
                $checksPassed = (int) $row['passed'];
                $checksFailed = (int) $row['failed'];
                continue;
            }
            $byStatus[(string) $row['status']] = (int) $row['c'];
        }
        $total = array_sum($byStatus);
        $latest = $this->listDrills([], null, 1)['items'][0] ?? null;
        return [
            'drills_total' => $total,
            'by_status' => $byStatus,
            'checkpoints_total' => $checksPassed + $checksFailed,
            'checks_passed' => $checksPassed,
            'checks_failed' => $checksFailed,
            'latest_drill_key' => $latest !== null ? (string) $latest['drill_key'] : null,
        ];
    }

    public function countDrills(): int
    {
        $stmt = $this->pdo->query('SELECT COUNT(*) AS c FROM ' . self::DRILL_TABLE);
        $row = $stmt !== false ? $stmt->fetch(PDO::FETCH_ASSOC) : false;
        return is_array($row) ? (int) $row['c'] : 0;
    }

    public function healthCheck(): bool
    {
        try {
            return $this->pdo->query('SELECT 1 FROM ' . self::DRILL_TABLE . ' WHERE 1=0') !== false;
        } catch (Throwable) {
            return false;
        }
    }

    /** @return array{auto_delete:bool,keep_days:int,note:string} */
    public function retentionPolicy(): array
    {
        return ['auto_delete' => false, 'keep_days' => 90, 'note' => '演练记录与校验点只增不删；清理需人工确认后按 keep_days 归档'];
    }

    /** @return array{0:string,1:array<int,mixed>,2:bool} */
    private function cursorClause(?string $cursor, ?string $column): array
    {
        if ($cursor === null || $cursor === '') {
            return ['', [], false];
        }
        $decoded = CursorPaginator::decode($cursor);
        if ($decoded === null) {
            throw new InvalidArgumentException('游标非法');
        }
        return [' AND id < ?', [(int) $decoded['id']], true];
    }

    /**
     * @param array<string,mixed> $drill
     * @return array<string,mixed>
     */
    private function validateDrill(array $drill): array
    {
        $drillKey = strtolower(trim((string) ($drill['drill_key'] ?? '')));
        if ($drillKey === '' || preg_match(self::DRILL_KEY_PATTERN, $drillKey) !== 1) {
            throw new InvalidArgumentException('drill_key 必须是 3–64 位小写字母/数字/._-');
        }
        $service = strtolower(trim((string) ($drill['service'] ?? '')));
        if ($service === '' || preg_match('/^[a-z0-9][a-z0-9._-]{1,39}$/', $service) !== 1) {
            throw new InvalidArgumentException('service 非法');
        }
        $target = trim((string) ($drill['target_version'] ?? ''));
        if ($target === '' || preg_match('/^v?\d+\.\d+\.\d+$/', $target) !== 1) {
            throw new InvalidArgumentException('target_version 必须是语义化版本');
        }
        $rollback = trim((string) ($drill['rollback_version'] ?? ''));
        if ($rollback === '' || preg_match('/^v?\d+\.\d+\.\d+$/', $rollback) !== 1) {
            throw new InvalidArgumentException('rollback_version 必须是语义化版本');
        }
        $reason = trim((string) ($drill['reason'] ?? ''));
        if (mb_strlen($reason) > 200) {
            throw new InvalidArgumentException('原因最长 200 字符');
        }
        $actor = trim((string) ($drill['created_by'] ?? 'system'));
        if ($actor === '' || mb_strlen($actor) > 40) {
            throw new InvalidArgumentException('created_by 非法');
        }
        $now = date('Y-m-d H:i:s');
        return [
            'drill_key' => $drillKey,
            'service' => $service,
            'target_version' => $target,
            'rollback_version' => $rollback,
            'reason' => $reason,
            'created_by' => $actor,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    private function normalizeTime(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return date('Y-m-d H:i:s');
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value) !== 1) {
            throw new InvalidArgumentException('时间格式必须为 Y-m-d H:i:s');
        }
        return $value;
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function castDrill(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'drill_key' => (string) $row['drill_key'],
            'service' => (string) $row['service'],
            'target_version' => (string) $row['target_version'],
            'rollback_version' => (string) $row['rollback_version'],
            'status' => (string) $row['status'],
            'steps_total' => (int) $row['steps_total'],
            'steps_done' => (int) $row['steps_done'],
            'reason' => (string) $row['reason'],
            'created_by' => (string) $row['created_by'],
            'created_at' => (string) $row['created_at'],
            'updated_at' => (string) $row['updated_at'],
            'finished_at' => $row['finished_at'] === null ? null : (string) $row['finished_at'],
        ];
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function castCheckpoint(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'drill_key' => (string) $row['drill_key'],
            'checkpoint_key' => (string) $row['checkpoint_key'],
            'metric' => (string) $row['metric'],
            'baseline' => (float) $row['baseline'],
            'observed' => (float) $row['observed'],
            'tolerance' => (float) $row['tolerance'],
            'ok' => (bool) $row['ok'],
            'captured_at' => (string) $row['captured_at'],
        ];
    }
}
