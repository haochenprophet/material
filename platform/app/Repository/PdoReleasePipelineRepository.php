<?php
declare(strict_types=1);

/**
 * 发布流水线仓储（M10 F07）：
 * - sc_release_pipeline_run：发布批次（run_key 幂等，游标分页，禁止 LIMIT OFFSET）；
 * - sc_release_pipeline_event：批次事件（dedupe_key 幂等，游标分页）；
 * - sc_release_pipeline_gate：质量门禁结果（(run_key, gate_key) 幂等）。
 *
 * 约定：
 * - 非法参数抛 InvalidArgumentException，由领域服务转结构化错误；
 * - 本仓储不暴露 SQL 细节，异常信息不携带 SQL；
 * - 只新增行 / 更新状态，不删除数据（保留策略仅声明，需人工确认后执行）。
 */
final class PdoReleasePipelineRepository
{
    public const RUN_TABLE = 'sc_release_pipeline_run';
    public const EVENT_TABLE = 'sc_release_pipeline_event';
    public const GATE_TABLE = 'sc_release_pipeline_gate';
    public const MAX_LIMIT = 100;
    public const RUN_KEY_PATTERN = '/^[a-z0-9][a-z0-9._-]{2,63}$/';
    public const VERSION_PATTERN = '/^v?\d+\.\d+\.\d+([.-][A-Za-z0-9.]+)?$/';

    private const RUN_COLUMNS = 'id,run_key,version,environment,stage,status,canary_percent,gates_json,created_by,created_at,updated_at,finished_at,rollback_reason';
    private const EVENT_COLUMNS = 'id,run_key,event_type,stage,message,actor,occurred_at';
    private const GATE_COLUMNS = 'id,run_key,gate_key,status,detail,checked_at';

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * 幂等创建发布批次：run_key 已存在时返回同一行（created=false, duplicate=true）。
     *
     * @param array{run_key?:string,version?:string,environment?:string,stage?:string,status?:string,canary_percent?:int,gates?:array<string,mixed>,created_by?:string} $run
     * @return array{id:int,run_key:string,created:bool,duplicate:bool,row:array<string,mixed>}
     */
    public function createRun(array $run): array
    {
        $normalized = $this->validateRun($run);
        $existing = $this->findRun($normalized['run_key']);
        if ($existing !== null) {
            return ['id' => (int) $existing['id'], 'run_key' => $normalized['run_key'], 'created' => false, 'duplicate' => true, 'row' => $existing];
        }
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO ' . self::RUN_TABLE . ' (run_key,version,environment,stage,status,canary_percent,gates_json,created_by,created_at,updated_at,finished_at,rollback_reason)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?)'
            );
            $stmt->execute([
                $normalized['run_key'],
                $normalized['version'],
                $normalized['environment'],
                $normalized['stage'],
                $normalized['status'],
                $normalized['canary_percent'],
                $normalized['gates_json'],
                $normalized['created_by'],
                $normalized['created_at'],
                $normalized['updated_at'],
                null,
                '',
            ]);
            $row = $this->findRun($normalized['run_key']);
            if ($row === null) {
                throw new RuntimeException('发布批次写入后读取失败');
            }
            return ['id' => (int) $row['id'], 'run_key' => $normalized['run_key'], 'created' => true, 'duplicate' => false, 'row' => $row];
        } catch (PDOException $e) {
            // 并发下唯一键冲突：按幂等语义返回已存在行
            $again = $this->findRun($normalized['run_key']);
            if ($again !== null) {
                return ['id' => (int) $again['id'], 'run_key' => $normalized['run_key'], 'created' => false, 'duplicate' => true, 'row' => $again];
            }
            throw new RuntimeException('发布批次写入失败');
        }
    }

    /** @return array<string,mixed>|null */
    public function findRun(string $runKey): ?array
    {
        $runKey = trim($runKey);
        if ($runKey === '') {
            throw new InvalidArgumentException('run_key 不能为空');
        }
        if (preg_match(self::RUN_KEY_PATTERN, $runKey) !== 1) {
            throw new InvalidArgumentException('run_key 格式非法');
        }
        $stmt = $this->pdo->prepare('SELECT ' . self::RUN_COLUMNS . ' FROM ' . self::RUN_TABLE . ' WHERE run_key=? LIMIT 1');
        $stmt->execute([$runKey]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->castRun($row) : null;
    }

    /**
     * 批次列表（keyset 游标分页 + 状态/阶段/关键词过滤）。
     *
     * @param array{status?:string,stage?:string,q?:string,environment?:string} $filters
     * @return array{items:array<int,array<string,mixed>>,next_cursor:?string,limit:int,cursor_applied:bool}
     */
    public function listRuns(array $filters = [], ?string $cursor = null, int $limit = 20): array
    {
        $limit = max(1, min(self::MAX_LIMIT, $limit));
        [$clause, $args, $applied] = $this->cursorClause($cursor);
        $status = strtoupper(trim((string) ($filters['status'] ?? '')));
        if ($status !== '') {
            if (!in_array($status, ReleasePipelineService::STATUSES, true)) {
                throw new InvalidArgumentException('批次状态非法');
            }
            $clause .= ' AND status=?';
            $args[] = $status;
        }
        $stage = strtolower(trim((string) ($filters['stage'] ?? '')));
        if ($stage !== '') {
            if (!in_array($stage, ReleasePipelineService::STAGES, true)) {
                throw new InvalidArgumentException('阶段非法');
            }
            $clause .= ' AND stage=?';
            $args[] = $stage;
        }
        $env = strtolower(trim((string) ($filters['environment'] ?? '')));
        if ($env !== '') {
            if (!in_array($env, ReleasePipelineService::ENVIRONMENTS, true)) {
                throw new InvalidArgumentException('环境非法');
            }
            $clause .= ' AND environment=?';
            $args[] = $env;
        }
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            if (mb_strlen($q) > 60) {
                throw new InvalidArgumentException('查询词最长 60 字符');
            }
            $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
            $clause .= " AND (run_key LIKE ? ESCAPE '!' OR version LIKE ? ESCAPE '!')";
            $args[] = $like;
            $args[] = $like;
        }
        $stmt = $this->pdo->prepare('SELECT ' . self::RUN_COLUMNS . ' FROM ' . self::RUN_TABLE . ' WHERE 1=1' . $clause
            . ' ORDER BY id DESC LIMIT ' . ($limit + 1));
        $stmt->execute($args);
        $rows = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $rows[] = $this->castRun($row);
        }
        $page = CursorPaginator::paginate($rows, $limit, 'desc');
        return ['items' => array_values($page['items']), 'next_cursor' => $page['next_cursor'], 'limit' => $limit, 'cursor_applied' => $applied];
    }

    /**
     * 更新批次状态/阶段（不删除；未知字段忽略，返回更新后的整行）。
     *
     * @param array{stage?:string,status?:string,canary_percent?:int,finished_at?:?string,rollback_reason?:string} $changes
     * @return array<string,mixed>
     */
    public function updateRun(string $runKey, array $changes): array
    {
        $current = $this->findRun($runKey);
        if ($current === null) {
            throw new RuntimeException('发布批次不存在');
        }
        $set = [];
        $args = [];
        $stage = strtolower(trim((string) ($changes['stage'] ?? '')));
        if ($stage !== '') {
            if (!in_array($stage, ReleasePipelineService::STAGES, true)) {
                throw new InvalidArgumentException('阶段非法');
            }
            $set[] = 'stage=?';
            $args[] = $stage;
        }
        $status = strtoupper(trim((string) ($changes['status'] ?? '')));
        if ($status !== '') {
            if (!in_array($status, ReleasePipelineService::STATUSES, true)) {
                throw new InvalidArgumentException('批次状态非法');
            }
            $set[] = 'status=?';
            $args[] = $status;
        }
        if (array_key_exists('canary_percent', $changes)) {
            $percent = (int) $changes['canary_percent'];
            if (!in_array($percent, ReleasePipelineService::CANARY_STEPS, true)) {
                throw new InvalidArgumentException('灰度比例非法');
            }
            $set[] = 'canary_percent=?';
            $args[] = $percent;
        }
        if (array_key_exists('finished_at', $changes)) {
            $finished = $changes['finished_at'];
            if ($finished !== null && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', (string) $finished) !== 1) {
                throw new InvalidArgumentException('完成时间格式非法');
            }
            $set[] = 'finished_at=?';
            $args[] = $finished;
        }
        if (array_key_exists('rollback_reason', $changes)) {
            $reason = trim((string) $changes['rollback_reason']);
            if (mb_strlen($reason) > 200) {
                throw new InvalidArgumentException('回滚原因最长 200 字符');
            }
            $set[] = 'rollback_reason=?';
            $args[] = $reason;
        }
        if ($set === []) {
            return $current;
        }
        $set[] = 'updated_at=?';
        $args[] = date('Y-m-d H:i:s');
        $args[] = (string) $current['run_key'];
        $stmt = $this->pdo->prepare('UPDATE ' . self::RUN_TABLE . ' SET ' . implode(',', $set) . ' WHERE run_key=?');
        $stmt->execute($args);
        $row = $this->findRun((string) $current['run_key']);
        if ($row === null) {
            throw new RuntimeException('发布批次更新后读取失败');
        }
        return $row;
    }

    /**
     * 幂等追加事件（dedupe_key 唯一）。
     *
     * @param array{run_key?:string,event_type?:string,stage?:string,message?:string,actor?:string,dedupe_key?:string,occurred_at?:string} $event
     * @return array{id:int,created:bool,duplicate:bool,dedupe_key:string}
     */
    public function appendEvent(array $event): array
    {
        $runKey = trim((string) ($event['run_key'] ?? ''));
        if ($runKey === '' || preg_match(self::RUN_KEY_PATTERN, $runKey) !== 1) {
            throw new InvalidArgumentException('事件 run_key 非法');
        }
        $type = strtolower(trim((string) ($event['event_type'] ?? '')));
        if (!in_array($type, ReleasePipelineService::EVENT_TYPES, true)) {
            throw new InvalidArgumentException('事件类型非法');
        }
        $stage = strtolower(trim((string) ($event['stage'] ?? 'build')));
        if (!in_array($stage, ReleasePipelineService::STAGES, true)) {
            throw new InvalidArgumentException('事件阶段非法');
        }
        $message = trim((string) ($event['message'] ?? ''));
        if ($message === '' || mb_strlen($message) > 240) {
            throw new InvalidArgumentException('事件消息必填且不超过 240 字符');
        }
        $actor = trim((string) ($event['actor'] ?? 'system'));
        if ($actor === '' || mb_strlen($actor) > 40) {
            throw new InvalidArgumentException('事件操作人非法');
        }
        $dedupe = trim((string) ($event['dedupe_key'] ?? ''));
        if ($dedupe === '') {
            $dedupe = $runKey . ':' . $type . ':' . $stage . ':' . sha1($message);
        }
        if (preg_match('/^[A-Za-z0-9._:-]{3,120}$/', $dedupe) !== 1) {
            throw new InvalidArgumentException('事件 dedupe_key 非法');
        }
        $occurred = $this->normalizeTime((string) ($event['occurred_at'] ?? ''));
        $existing = $this->findEventByDedupe($dedupe);
        if ($existing !== null) {
            return ['id' => (int) $existing['id'], 'created' => false, 'duplicate' => true, 'dedupe_key' => $dedupe];
        }
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO ' . self::EVENT_TABLE . ' (run_key,event_type,stage,message,actor,occurred_at,dedupe_key) VALUES (?,?,?,?,?,?,?)'
            );
            $stmt->execute([$runKey, $type, $stage, $message, $actor, $occurred, $dedupe]);
            return ['id' => (int) $this->pdo->lastInsertId(), 'created' => true, 'duplicate' => false, 'dedupe_key' => $dedupe];
        } catch (PDOException $e) {
            $again = $this->findEventByDedupe($dedupe);
            if ($again !== null) {
                return ['id' => (int) $again['id'], 'created' => false, 'duplicate' => true, 'dedupe_key' => $dedupe];
            }
            throw new RuntimeException('发布事件写入失败');
        }
    }

    /** @return array<string,mixed>|null */
    private function findEventByDedupe(string $dedupe): ?array
    {
        $stmt = $this->pdo->prepare('SELECT ' . self::EVENT_COLUMNS . ',dedupe_key FROM ' . self::EVENT_TABLE . ' WHERE dedupe_key=? LIMIT 1');
        $stmt->execute([$dedupe]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /**
     * 事件列表（可选按 run_key 过滤，游标分页）。
     *
     * @return array{items:array<int,array<string,mixed>>,next_cursor:?string,limit:int,cursor_applied:bool}
     */
    public function listEvents(?string $runKey = null, ?string $cursor = null, int $limit = 20): array
    {
        $limit = max(1, min(self::MAX_LIMIT, $limit));
        [$clause, $args, $applied] = $this->cursorClause($cursor);
        $runKey = $runKey === null ? '' : trim($runKey);
        if ($runKey !== '') {
            if (preg_match(self::RUN_KEY_PATTERN, $runKey) !== 1) {
                throw new InvalidArgumentException('run_key 格式非法');
            }
            $clause .= ' AND run_key=?';
            $args[] = $runKey;
        }
        $stmt = $this->pdo->prepare('SELECT ' . self::EVENT_COLUMNS . ' FROM ' . self::EVENT_TABLE . ' WHERE 1=1' . $clause
            . ' ORDER BY id DESC LIMIT ' . ($limit + 1));
        $stmt->execute($args);
        $page = CursorPaginator::paginate($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [], $limit, 'desc');
        return ['items' => array_values($page['items']), 'next_cursor' => $page['next_cursor'], 'limit' => $limit, 'cursor_applied' => $applied];
    }

    /**
     * 幂等写入门禁结果：(run_key, gate_key) 唯一；重复调用返回同一 id，状态以最后一次为准。
     *
     * @param array{run_key?:string,gate_key?:string,status?:string,detail?:string,checked_at?:string} $gate
     * @return array{id:int,created:bool,duplicate:bool}
     */
    public function recordGate(array $gate): array
    {
        $runKey = trim((string) ($gate['run_key'] ?? ''));
        if ($runKey === '' || preg_match(self::RUN_KEY_PATTERN, $runKey) !== 1) {
            throw new InvalidArgumentException('门禁 run_key 非法');
        }
        $gateKey = strtolower(trim((string) ($gate['gate_key'] ?? '')));
        if (!in_array($gateKey, ReleasePipelineService::GATES, true)) {
            throw new InvalidArgumentException('门禁类型非法');
        }
        $status = strtolower(trim((string) ($gate['status'] ?? '')));
        if (!in_array($status, ReleasePipelineService::GATE_STATUSES, true)) {
            throw new InvalidArgumentException('门禁状态非法');
        }
        $detail = trim((string) ($gate['detail'] ?? ''));
        if (mb_strlen($detail) > 240) {
            throw new InvalidArgumentException('门禁说明最长 240 字符');
        }
        $checked = $this->normalizeTime((string) ($gate['checked_at'] ?? ''));
        $existing = $this->findGate($runKey, $gateKey);
        if ($existing !== null) {
            $stmt = $this->pdo->prepare('UPDATE ' . self::GATE_TABLE . ' SET status=?,detail=?,checked_at=? WHERE id=?');
            $stmt->execute([$status, $detail, $checked, (int) $existing['id']]);
            return ['id' => (int) $existing['id'], 'created' => false, 'duplicate' => true];
        }
        try {
            $stmt = $this->pdo->prepare('INSERT INTO ' . self::GATE_TABLE . ' (run_key,gate_key,status,detail,checked_at) VALUES (?,?,?,?,?)');
            $stmt->execute([$runKey, $gateKey, $status, $detail, $checked]);
            return ['id' => (int) $this->pdo->lastInsertId(), 'created' => true, 'duplicate' => false];
        } catch (PDOException $e) {
            $again = $this->findGate($runKey, $gateKey);
            if ($again !== null) {
                return ['id' => (int) $again['id'], 'created' => false, 'duplicate' => true];
            }
            throw new RuntimeException('门禁结果写入失败');
        }
    }

    /** @return array<string,mixed>|null */
    private function findGate(string $runKey, string $gateKey): ?array
    {
        $stmt = $this->pdo->prepare('SELECT ' . self::GATE_COLUMNS . ' FROM ' . self::GATE_TABLE . ' WHERE run_key=? AND gate_key=? LIMIT 1');
        $stmt->execute([$runKey, $gateKey]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<int,array<string,mixed>> 批次门禁（固定顺序，缺失视为待检） */
    public function listGates(string $runKey): array
    {
        $runKey = trim($runKey);
        if ($runKey === '') {
            throw new InvalidArgumentException('run_key 不能为空');
        }
        $stmt = $this->pdo->prepare('SELECT ' . self::GATE_COLUMNS . ' FROM ' . self::GATE_TABLE . ' WHERE run_key=?');
        $stmt->execute([$runKey]);
        $byKey = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $byKey[(string) $row['gate_key']] = [
                'id' => (int) $row['id'],
                'gate_key' => (string) $row['gate_key'],
                'status' => (string) $row['status'],
                'detail' => (string) $row['detail'],
                'checked_at' => (string) $row['checked_at'],
            ];
        }
        $gates = [];
        foreach (ReleasePipelineService::GATES as $gateKey) {
            $gates[] = $byKey[$gateKey] ?? [
                'id' => 0,
                'gate_key' => $gateKey,
                'status' => 'pending',
                'detail' => '',
                'checked_at' => '',
            ];
        }
        return $gates;
    }

    /**
     * 汇总统计：总批次 / 各状态计数 / 最近批次。
     *
     * @return array{runs_total:int,by_status:array<string,int>,canary_runs:int,latest_run_key:?string}
     */
    public function summary(): array
    {
        $byStatus = array_fill_keys(ReleasePipelineService::STATUSES, 0);
        $stmt = $this->pdo->query('SELECT status,COUNT(*) AS c FROM ' . self::RUN_TABLE . ' GROUP BY status');
        foreach (($stmt !== false ? $stmt->fetchAll(PDO::FETCH_ASSOC) : []) ?: [] as $row) {
            $byStatus[(string) $row['status']] = (int) $row['c'];
        }
        $total = array_sum($byStatus);
        $latest = $this->listRuns([], null, 1)['items'][0] ?? null;
        $canary = 0;
        $stmt = $this->pdo->query('SELECT COUNT(*) AS c FROM ' . self::RUN_TABLE . ' WHERE canary_percent>0');
        $row = $stmt !== false ? $stmt->fetch(PDO::FETCH_ASSOC) : false;
        if (is_array($row)) {
            $canary = (int) $row['c'];
        }
        return [
            'runs_total' => $total,
            'by_status' => $byStatus,
            'canary_runs' => $canary,
            'latest_run_key' => $latest !== null ? (string) $latest['run_key'] : null,
        ];
    }

    public function countRuns(): int
    {
        $stmt = $this->pdo->query('SELECT COUNT(*) AS c FROM ' . self::RUN_TABLE);
        $row = $stmt !== false ? $stmt->fetch(PDO::FETCH_ASSOC) : false;
        return is_array($row) ? (int) $row['c'] : 0;
    }

    public function healthCheck(): bool
    {
        try {
            $stmt = $this->pdo->query('SELECT 1 FROM ' . self::RUN_TABLE . ' WHERE 1=0');
            return $stmt !== false;
        } catch (Throwable) {
            return false;
        }
    }

    /** @return array{auto_delete:bool,keep_days:int,note:string} */
    public function retentionPolicy(): array
    {
        return ['auto_delete' => false, 'keep_days' => 180, 'note' => '发布批次与事件只增不删；清理需人工确认后按 keep_days 归档'];
    }

    /** @return array{id:string,sort:string}|null */
    private function decodeCursor(?string $cursor): ?array
    {
        if ($cursor === null || $cursor === '') {
            return null;
        }
        $decoded = CursorPaginator::decode($cursor);
        if ($decoded === null) {
            throw new InvalidArgumentException('游标非法');
        }
        return $decoded;
    }

    /** @return array{0:string,1:array<int,mixed>,2:bool} */
    private function cursorClause(?string $cursor): array
    {
        $decoded = $this->decodeCursor($cursor);
        if ($decoded === null) {
            return ['', [], false];
        }
        return [' AND id < ?', [(int) $decoded['id']], true];
    }

    /**
     * @param array<string,mixed> $run
     * @return array<string,mixed>
     */
    private function validateRun(array $run): array
    {
        $runKey = strtolower(trim((string) ($run['run_key'] ?? '')));
        if ($runKey === '' || preg_match(self::RUN_KEY_PATTERN, $runKey) !== 1) {
            throw new InvalidArgumentException('run_key 必须是 3–64 位小写字母/数字/._-');
        }
        $version = trim((string) ($run['version'] ?? ''));
        if ($version === '' || preg_match(self::VERSION_PATTERN, $version) !== 1) {
            throw new InvalidArgumentException('version 必须是语义化版本，如 3.44.0');
        }
        $environment = strtolower(trim((string) ($run['environment'] ?? 'production')));
        if (!in_array($environment, ReleasePipelineService::ENVIRONMENTS, true)) {
            throw new InvalidArgumentException('environment 非法');
        }
        $stage = strtolower(trim((string) ($run['stage'] ?? 'build')));
        if (!in_array($stage, ReleasePipelineService::STAGES, true)) {
            throw new InvalidArgumentException('stage 非法');
        }
        $status = strtoupper(trim((string) ($run['status'] ?? 'PLANNED')));
        if (!in_array($status, ReleasePipelineService::STATUSES, true)) {
            throw new InvalidArgumentException('status 非法');
        }
        $canary = (int) ($run['canary_percent'] ?? 0);
        if (!in_array($canary, ReleasePipelineService::CANARY_STEPS, true)) {
            throw new InvalidArgumentException('canary_percent 非法');
        }
        $gates = $run['gates'] ?? [];
        if (!is_array($gates)) {
            throw new InvalidArgumentException('gates 必须是数组');
        }
        $actor = trim((string) ($run['created_by'] ?? 'system'));
        if ($actor === '' || mb_strlen($actor) > 40) {
            throw new InvalidArgumentException('created_by 非法');
        }
        $now = date('Y-m-d H:i:s');
        return [
            'run_key' => $runKey,
            'version' => $version,
            'environment' => $environment,
            'stage' => $stage,
            'status' => $status,
            'canary_percent' => $canary,
            'gates_json' => json_encode($gates, JSON_UNESCAPED_UNICODE) ?: '{}',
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
    private function castRun(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'run_key' => (string) $row['run_key'],
            'version' => (string) $row['version'],
            'environment' => (string) $row['environment'],
            'stage' => (string) $row['stage'],
            'status' => (string) $row['status'],
            'canary_percent' => (int) $row['canary_percent'],
            'created_by' => (string) $row['created_by'],
            'created_at' => (string) $row['created_at'],
            'updated_at' => (string) $row['updated_at'],
            'finished_at' => $row['finished_at'] === null ? null : (string) $row['finished_at'],
            'rollback_reason' => (string) ($row['rollback_reason'] ?? ''),
        ];
    }
}
