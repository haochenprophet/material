<?php
declare(strict_types=1);

/**
 * 回滚演练领域服务（M10 F08）：计划 → 执行步骤 → 校验点 → 完成/中止 → 报告。
 *
 * 约束：
 * - 领域层不拼 SQL；仓储异常统一转结构化错误（invalid_request / drill_not_found /
 *   drill_conflict / drill_unavailable），页面只消费 code/message，不泄露 SQL；
 * - 校验点超阈值自动 BLOCKED；中止/完成只改状态，不删除演练数据；
 * - 关键指标阈值：错误率 ≤ baseline×(1+tolerance%)、P95/吞吐/命中率按 baseline 比较。
 */
final class RollbackDrillService
{
    public const STATUSES = ['PLANNED', 'RUNNING', 'BLOCKED', 'COMPLETED', 'ABORTED'];
    public const STATUS_LABELS = [
        'PLANNED' => '待执行',
        'RUNNING' => '演练中',
        'BLOCKED' => '已阻塞',
        'COMPLETED' => '已完成',
        'ABORTED' => '已中止',
    ];
    public const STEP_STATUSES = ['pending', 'running', 'done', 'failed', 'skipped'];
    public const STEP_LABELS = [
        'pending' => '待执行',
        'running' => '执行中',
        'done' => '已完成',
        'failed' => '失败',
        'skipped' => '跳过',
    ];
    public const METRICS = ['error_rate', 'p95_latency_ms', 'throughput_rps', 'cache_hit_rate', 'latency_ms'];
    public const METRIC_LABELS = [
        'error_rate' => '错误率',
        'p95_latency_ms' => 'P95 延迟',
        'throughput_rps' => '吞吐',
        'cache_hit_rate' => '缓存命中率',
        'latency_ms' => '平均延迟',
    ];
    public const DEFAULT_STEPS = [
        '冻结变更并通知相关方',
        '流量切换到备用集群',
        '回滚到上一个稳定版本',
        '校验核心指标与数据一致性',
        '恢复流量并输出演练总结',
    ];
    public const DEFAULT_TOLERANCE = 20.0;
    public const ERROR_CODES = [
        'invalid_request' => 422,
        'drill_not_found' => 404,
        'drill_conflict' => 409,
        'drill_unavailable' => 503,
    ];

    public function __construct(private readonly ?PdoRollbackDrillRepository $repository = null)
    {
    }

    /**
     * 生成演练计划（不落库）：默认 5 步 + drill_key。
     *
     * @param array{drill_key?:string,service?:string,target_version?:string,rollback_version?:string,reason?:string,created_by?:string} $input
     * @return array<string,mixed>
     */
    public function planDrill(array $input): array
    {
        $service = strtolower(trim((string) ($input['service'] ?? '')));
        if ($service === '' || preg_match('/^[a-z0-9][a-z0-9._-]{1,39}$/', $service) !== 1) {
            throw new InvalidArgumentException('service 必须是 2–40 位小写字母/数字/._-');
        }
        $target = trim((string) ($input['target_version'] ?? ''));
        if (preg_match('/^v?\d+\.\d+\.\d+$/', $target) !== 1) {
            throw new InvalidArgumentException('target_version 必须是语义化版本');
        }
        $rollback = trim((string) ($input['rollback_version'] ?? ''));
        if (preg_match('/^v?\d+\.\d+\.\d+$/', $rollback) !== 1) {
            throw new InvalidArgumentException('rollback_version 必须是语义化版本');
        }
        $drillKey = strtolower(trim((string) ($input['drill_key'] ?? '')));
        if ($drillKey === '') {
            $drillKey = 'drl_' . date('Ymd') . '_' . substr(sha1($service . '|' . $target . '|' . $rollback . '|' . date('Ymd')), 0, 8);
        }
        if (preg_match(PdoRollbackDrillRepository::DRILL_KEY_PATTERN, $drillKey) !== 1) {
            throw new InvalidArgumentException('drill_key 格式非法');
        }
        $steps = [];
        foreach (self::DEFAULT_STEPS as $index => $name) {
            $steps[] = ['step_no' => $index + 1, 'name' => $name, 'status' => 'pending'];
        }
        return [
            'drill_key' => $drillKey,
            'service' => $service,
            'target_version' => $target,
            'rollback_version' => $rollback,
            'reason' => trim((string) ($input['reason'] ?? '')),
            'created_by' => trim((string) ($input['created_by'] ?? 'system')) ?: 'system',
            'steps' => $steps,
            'steps_total' => count($steps),
            'metrics' => self::METRICS,
            'default_tolerance' => self::DEFAULT_TOLERANCE,
        ];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safePlanDrill(array $input): array
    {
        try {
            return $this->success($this->planDrill($input));
        } catch (InvalidArgumentException $e) {
            return $this->failure('invalid_request', $e->getMessage(), 422);
        } catch (Throwable) {
            return $this->failure('drill_unavailable', '演练计划生成失败', 503);
        }
    }

    /**
     * 创建演练（drill_key 幂等）+ 播种默认步骤（步骤幂等）。
     *
     * @return array<string,mixed>
     */
    public function createDrill(array $input): array
    {
        if ($this->repository === null) {
            throw new RuntimeException('回滚演练仓储不可用');
        }
        $plan = $this->planDrill($input);
        $created = $this->repository->createDrill([
            'drill_key' => $plan['drill_key'],
            'service' => $plan['service'],
            'target_version' => $plan['target_version'],
            'rollback_version' => $plan['rollback_version'],
            'reason' => $plan['reason'],
            'created_by' => $plan['created_by'],
        ]);
        foreach ($plan['steps'] as $step) {
            $this->repository->addStep([
                'drill_key' => $plan['drill_key'],
                'step_no' => $step['step_no'],
                'name' => $step['name'],
                'status' => 'pending',
            ]);
        }
        if ($created['duplicate']) {
            $row = $this->repository->findDrill($plan['drill_key']);
            return ['drill' => $row, 'created' => false, 'duplicate' => true, 'steps' => $this->repository->listSteps($plan['drill_key'])];
        }
        $updated = $this->repository->updateDrill($plan['drill_key'], ['steps_total' => $plan['steps_total'], 'steps_done' => 0]);
        return ['drill' => $updated, 'created' => true, 'duplicate' => false, 'steps' => $this->repository->listSteps($plan['drill_key'])];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeCreateDrill(array $input): array
    {
        try {
            return $this->success($this->createDrill($input));
        } catch (InvalidArgumentException $e) {
            return $this->failure('invalid_request', $e->getMessage(), 422);
        } catch (Throwable) {
            return $this->failure('drill_unavailable', '演练创建失败', 503);
        }
    }

    /** @return array<string,mixed> */
    public function startDrill(string $drillKey, string $actor = 'system'): array
    {
        $run = $this->requireDrill($drillKey);
        if (!in_array($run['status'], ['PLANNED', 'BLOCKED'], true)) {
            throw new RuntimeException('演练当前状态不能启动');
        }
        $steps = $this->repository === null ? [] : $this->repository->listSteps($drillKey);
        $first = null;
        foreach ($steps as $step) {
            if ($step['status'] === 'pending') {
                $first = (int) $step['step_no'];
                break;
            }
        }
        if ($first !== null) {
            $this->repository?->addStep(['drill_key' => $drillKey, 'step_no' => $first, 'name' => (string) $steps[$first - 1]['name'], 'status' => 'running']);
        }
        $updated = $this->repository?->updateDrill($drillKey, ['status' => 'RUNNING']) ?? $run;
        return ['drill' => $updated, 'current_step' => $first, 'actor' => trim($actor) ?: 'system'];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeStartDrill(string $drillKey, string $actor = 'system'): array
    {
        try {
            return $this->success($this->startDrill($drillKey, $actor));
        } catch (InvalidArgumentException $e) {
            return $this->failure('invalid_request', $e->getMessage(), 422);
        } catch (RuntimeException $e) {
            $code = str_contains($e->getMessage(), '不存在') ? 'drill_not_found' : 'drill_conflict';
            return $this->failure($code, $e->getMessage(), $code === 'drill_not_found' ? 404 : 409);
        } catch (Throwable) {
            return $this->failure('drill_unavailable', '演练启动失败', 503);
        }
    }

    /**
     * 推进一步：标记完成并更新 steps_done；全部完成自动 COMPLETED。
     *
     * @return array<string,mixed>
     */
    public function advanceStep(string $drillKey, int $stepNo, string $detail = '', string $actor = 'system'): array
    {
        $run = $this->requireDrill($drillKey);
        if ($run['status'] !== 'RUNNING') {
            throw new RuntimeException('演练未在运行中，不能推进步骤');
        }
        if ($stepNo < 1 || $stepNo > PdoRollbackDrillRepository::STEP_MAX) {
            throw new InvalidArgumentException('step_no 必须在 1–20');
        }
        $steps = $this->repository->listSteps($drillKey);
        $target = null;
        foreach ($steps as $step) {
            if ((int) $step['step_no'] === $stepNo) {
                $target = $step;
                break;
            }
        }
        if ($target === null) {
            throw new InvalidArgumentException('步骤不存在');
        }
        if ($target['status'] === 'done') {
            return ['drill' => $run, 'step' => $target, 'advanced' => false, 'duplicate' => true];
        }
        $this->repository->addStep([
            'drill_key' => $drillKey,
            'step_no' => $stepNo,
            'name' => (string) $target['name'],
            'status' => 'done',
            'detail' => trim($detail),
            'finished_at' => date('Y-m-d H:i:s'),
        ]);
        $done = 0;
        foreach ($steps as $step) {
            if ((int) $step['step_no'] === $stepNo || $step['status'] === 'done') {
                $done++;
            }
        }
        $changes = ['steps_done' => $done];
        $notify = '';
        if ($done >= (int) $run['steps_total'] && (int) $run['steps_total'] > 0) {
            $changes['status'] = 'COMPLETED';
            $changes['finished_at'] = date('Y-m-d H:i:s');
            $notify = '演练全部步骤完成';
        }
        $updated = $this->repository->updateDrill($drillKey, $changes);
        return ['drill' => $updated, 'step' => $this->stepByNo($drillKey, $stepNo), 'advanced' => true, 'duplicate' => false, 'done' => $done, 'notify' => $notify, 'actor' => trim($actor) ?: 'system'];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeAdvanceStep(string $drillKey, int $stepNo, string $detail = '', string $actor = 'system'): array
    {
        try {
            return $this->success($this->advanceStep($drillKey, $stepNo, $detail, $actor));
        } catch (InvalidArgumentException $e) {
            return $this->failure('invalid_request', $e->getMessage(), 422);
        } catch (RuntimeException $e) {
            $code = str_contains($e->getMessage(), '不存在') ? 'drill_not_found' : 'drill_conflict';
            return $this->failure($code, $e->getMessage(), $code === 'drill_not_found' ? 404 : 409);
        } catch (Throwable) {
            return $this->failure('drill_unavailable', '演练步骤推进失败', 503);
        }
    }

    /**
     * 记录校验点：observed ≤ baseline×(1+tolerance%) 为通过；不通过则演练转 BLOCKED。
     *
     * @param array{checkpoint_key?:string,metric?:string,baseline?:float|int,observed?:float|int,tolerance?:float|int} $checkpoint
     * @return array<string,mixed>
     */
    public function recordCheckpoint(string $drillKey, array $checkpoint, string $actor = 'system'): array
    {
        $run = $this->requireDrill($drillKey);
        if (in_array($run['status'], ['COMPLETED', 'ABORTED'], true)) {
            throw new RuntimeException('演练已结束，不能写入校验点');
        }
        $metric = strtolower(trim((string) ($checkpoint['metric'] ?? '')));
        if (!in_array($metric, self::METRICS, true)) {
            throw new InvalidArgumentException('metric 必须在 ' . implode('/', self::METRICS));
        }
        if (!isset($checkpoint['baseline'], $checkpoint['observed'])) {
            throw new InvalidArgumentException('baseline 与 observed 必填');
        }
        $tolerance = isset($checkpoint['tolerance']) ? (float) $checkpoint['tolerance'] : self::DEFAULT_TOLERANCE;
        $key = trim((string) ($checkpoint['checkpoint_key'] ?? ''));
        if ($key === '') {
            $key = $drillKey . ':cp:' . substr(sha1($metric . '|' . (string) $checkpoint['observed'] . '|' . date('YmdHi')), 0, 10);
        }
        $recorded = $this->repository->recordCheckpoint([
            'drill_key' => $drillKey,
            'checkpoint_key' => $key,
            'metric' => $metric,
            'baseline' => (float) $checkpoint['baseline'],
            'observed' => (float) $checkpoint['observed'],
            'tolerance' => $tolerance,
        ]);
        $updated = $run;
        if (!$recorded['ok']) {
            $updated = $this->repository->updateDrill($drillKey, ['status' => 'BLOCKED']);
        }
        return [
            'checkpoint' => $this->repository->listCheckpoints($drillKey, null, 1)['items'][0] ?? [],
            'recorded' => $recorded,
            'drill' => $updated,
            'blocked' => !$recorded['ok'],
            'actor' => trim($actor) ?: 'system',
        ];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeRecordCheckpoint(string $drillKey, array $checkpoint, string $actor = 'system'): array
    {
        try {
            return $this->success($this->recordCheckpoint($drillKey, $checkpoint, $actor));
        } catch (InvalidArgumentException $e) {
            return $this->failure('invalid_request', $e->getMessage(), 422);
        } catch (RuntimeException $e) {
            $code = str_contains($e->getMessage(), '不存在') ? 'drill_not_found' : 'drill_conflict';
            return $this->failure($code, $e->getMessage(), $code === 'drill_not_found' ? 404 : 409);
        } catch (Throwable) {
            return $this->failure('drill_unavailable', '校验点写入失败', 503);
        }
    }

    /** @return array<string,mixed> */
    public function abortDrill(string $drillKey, string $reason, string $actor = 'system'): array
    {
        $run = $this->requireDrill($drillKey);
        if (in_array($run['status'], ['COMPLETED', 'ABORTED'], true)) {
            throw new RuntimeException('演练已结束');
        }
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 200) {
            throw new InvalidArgumentException('中止原因必填且不超过 200 字符');
        }
        $updated = $this->repository->updateDrill($drillKey, ['status' => 'ABORTED', 'reason' => $reason, 'finished_at' => date('Y-m-d H:i:s')]);
        return ['drill' => $updated, 'reason' => $reason, 'actor' => trim($actor) ?: 'system'];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeAbortDrill(string $drillKey, string $reason, string $actor = 'system'): array
    {
        try {
            return $this->success($this->abortDrill($drillKey, $reason, $actor));
        } catch (InvalidArgumentException $e) {
            return $this->failure('invalid_request', $e->getMessage(), 422);
        } catch (RuntimeException $e) {
            $code = str_contains($e->getMessage(), '不存在') ? 'drill_not_found' : 'drill_conflict';
            return $this->failure($code, $e->getMessage(), $code === 'drill_not_found' ? 404 : 409);
        } catch (Throwable) {
            return $this->failure('drill_unavailable', '演练中止失败', 503);
        }
    }

    /** @return array<string,mixed> */
    public function completeDrill(string $drillKey, string $actor = 'system'): array
    {
        $run = $this->requireDrill($drillKey);
        if ($run['status'] === 'COMPLETED') {
            return ['drill' => $run, 'completed' => false, 'duplicate' => true];
        }
        if ($run['status'] !== 'RUNNING') {
            throw new RuntimeException('只有运行中的演练可以完成');
        }
        $steps = $this->repository->listSteps($drillKey);
        $pending = array_values(array_filter($steps, static fn (array $step): bool => $step['status'] !== 'done'));
        $checks = $this->repository->listCheckpoints($drillKey, null, 100)['items'];
        $failed = array_values(array_filter($checks, static fn (array $check): bool => $check['ok'] !== true));
        if ($pending !== [] || $failed !== []) {
            throw new RuntimeException('步骤未全部完成或存在失败校验点');
        }
        $updated = $this->repository->updateDrill($drillKey, ['status' => 'COMPLETED', 'finished_at' => date('Y-m-d H:i:s')]);
        return ['drill' => $updated, 'completed' => true, 'duplicate' => false, 'actor' => trim($actor) ?: 'system'];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeCompleteDrill(string $drillKey, string $actor = 'system'): array
    {
        try {
            return $this->success($this->completeDrill($drillKey, $actor));
        } catch (InvalidArgumentException $e) {
            return $this->failure('invalid_request', $e->getMessage(), 422);
        } catch (RuntimeException $e) {
            $code = str_contains($e->getMessage(), '不存在') ? 'drill_not_found' : 'drill_conflict';
            return $this->failure($code, $e->getMessage(), $code === 'drill_not_found' ? 404 : 409);
        } catch (Throwable) {
            return $this->failure('drill_unavailable', '演练完成操作失败', 503);
        }
    }

    /** @return array<string,mixed> */
    public function dashboard(): array
    {
        if ($this->repository === null) {
            return $this->demoDashboard();
        }
        $summary = $this->repository->summary();
        $latestKey = (string) ($summary['latest_drill_key'] ?? '');
        $latest = $latestKey !== '' ? $this->repository->findDrill($latestKey) : null;
        $steps = $latest !== null ? $this->repository->listSteps((string) $latest['drill_key']) : [];
        $checks = $latest !== null ? $this->repository->listCheckpoints((string) $latest['drill_key'], null, 20)['items'] : [];
        return [
            'summary' => $summary,
            'latest' => $latest,
            'latest_steps' => $steps,
            'latest_checkpoints' => $checks,
            'mode' => $summary['drills_total'] === 0 ? 'empty' : ($summary['checks_failed'] > 0 ? 'blocked' : 'ready'),
            'notice' => $summary['checks_failed'] > 0 ? '存在失败校验点，演练已阻塞' : '',
            'generated_at' => date('c'),
        ];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeDashboard(): array
    {
        try {
            return $this->success($this->dashboard());
        } catch (Throwable) {
            return $this->failure('drill_unavailable', '回滚演练看板暂不可用', 503);
        }
    }

    /** @return array<string,mixed> */
    public function demoDashboard(): array
    {
        $steps = [];
        foreach (self::DEFAULT_STEPS as $index => $name) {
            $steps[] = [
                'id' => $index + 1,
                'drill_key' => 'drl_demo_20261126',
                'step_no' => $index + 1,
                'name' => $name,
                'status' => $index < 3 ? 'done' : ($index === 3 ? 'running' : 'pending'),
                'detail' => $index < 3 ? '演示数据' : '',
                'started_at' => '2026-11-26 10:0' . $index . ':00',
                'finished_at' => $index < 3 ? '2026-11-26 10:0' . ($index + 1) . ':00' : null,
            ];
        }
        return [
            'summary' => [
                'drills_total' => 1,
                'by_status' => ['PLANNED' => 0, 'RUNNING' => 1, 'BLOCKED' => 0, 'COMPLETED' => 0, 'ABORTED' => 0],
                'checkpoints_total' => 2,
                'checks_passed' => 2,
                'checks_failed' => 0,
                'latest_drill_key' => 'drl_demo_20261126',
            ],
            'latest' => [
                'id' => 1,
                'drill_key' => 'drl_demo_20261126',
                'service' => 'search-api',
                'target_version' => '3.44.0',
                'rollback_version' => '3.43.2',
                'status' => 'RUNNING',
                'steps_total' => count(self::DEFAULT_STEPS),
                'steps_done' => 3,
                'reason' => '季度回滚演练',
                'created_by' => 'demo',
                'created_at' => '2026-11-26 10:00:00',
                'updated_at' => '2026-11-26 10:04:00',
                'finished_at' => null,
            ],
            'latest_steps' => $steps,
            'latest_checkpoints' => [
                ['id' => 1, 'drill_key' => 'drl_demo_20261126', 'checkpoint_key' => 'drl_demo_20261126:cp:1', 'metric' => 'error_rate', 'baseline' => 0.5, 'observed' => 0.4, 'tolerance' => 20.0, 'ok' => true, 'captured_at' => '2026-11-26 10:03:00'],
                ['id' => 2, 'drill_key' => 'drl_demo_20261126', 'checkpoint_key' => 'drl_demo_20261126:cp:2', 'metric' => 'p95_latency_ms', 'baseline' => 300, 'observed' => 280, 'tolerance' => 20.0, 'ok' => true, 'captured_at' => '2026-11-26 10:04:00'],
            ],
            'mode' => 'ready',
            'notice' => '演示数据：未连接数据库，只读展示',
            'generated_at' => date('c'),
        ];
    }

    /** @return array<string,mixed> */
    public function detail(string $drillKey): array
    {
        $drill = $this->requireDrill($drillKey);
        return [
            'drill' => $drill,
            'steps' => $this->repository?->listSteps($drillKey) ?? [],
            'checkpoints' => $this->repository?->listCheckpoints($drillKey, null, 100)['items'] ?? [],
            'status_label' => self::STATUS_LABELS[(string) $drill['status']] ?? (string) $drill['status'],
        ];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeDetail(string $drillKey): array
    {
        try {
            return $this->success($this->detail($drillKey));
        } catch (InvalidArgumentException $e) {
            return $this->failure('invalid_request', $e->getMessage(), 422);
        } catch (RuntimeException $e) {
            return $this->failure('drill_not_found', $e->getMessage(), 404);
        } catch (Throwable) {
            return $this->failure('drill_unavailable', '演练详情暂不可用', 503);
        }
    }

    /**
     * 演练报告（结构化，可直接渲染）。
     *
     * @return array<string,mixed>
     */
    public function report(string $drillKey): array
    {
        $detail = $this->detail($drillKey);
        $steps = (array) $detail['steps'];
        $checks = (array) $detail['checkpoints'];
        $done = count(array_filter($steps, static fn (array $step): bool => $step['status'] === 'done'));
        $passed = count(array_filter($checks, static fn (array $check): bool => $check['ok'] === true));
        return [
            'drill_key' => $drillKey,
            'service' => $detail['drill']['service'],
            'status' => $detail['drill']['status'],
            'steps_total' => count($steps),
            'steps_done' => $done,
            'progress_percent' => count($steps) > 0 ? round($done / count($steps) * 100, 1) : 0.0,
            'checks_total' => count($checks),
            'checks_passed' => $passed,
            'checks_failed' => count($checks) - $passed,
            'verdict' => $checks === [] ? 'no_checkpoint' : ($passed === count($checks) ? 'pass' : 'fail'),
            'verdict_label' => $checks === [] ? '暂无校验点' : ($passed === count($checks) ? '通过' : '未通过'),
            'generated_at' => date('c'),
        ];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeReport(string $drillKey): array
    {
        try {
            return $this->success($this->report($drillKey));
        } catch (InvalidArgumentException $e) {
            return $this->failure('invalid_request', $e->getMessage(), 422);
        } catch (RuntimeException $e) {
            return $this->failure('drill_not_found', $e->getMessage(), 404);
        } catch (Throwable) {
            return $this->failure('drill_unavailable', '演练报告暂不可用', 503);
        }
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeListDrills(array $query): array
    {
        try {
            if ($this->repository === null) {
                return $this->success(['items' => [], 'next_cursor' => null, 'limit' => 20, 'cursor_applied' => false, 'total' => 0, 'source' => 'demo']);
            }
            $limit = max(1, min(PdoRollbackDrillRepository::MAX_LIMIT, (int) ($query['limit'] ?? 20)));
            $page = $this->repository->listDrills(
                ['status' => (string) ($query['status'] ?? ''), 'service' => (string) ($query['service'] ?? '')],
                isset($query['cursor']) ? (string) $query['cursor'] : null,
                $limit
            );
            return $this->success($page + ['total' => $this->repository->countDrills(), 'source' => 'repository']);
        } catch (InvalidArgumentException $e) {
            return $this->failure('invalid_request', $e->getMessage(), 422);
        } catch (Throwable) {
            return $this->failure('drill_unavailable', '演练列表暂不可用', 503);
        }
    }

    /** @return array<string,mixed> 汇总（含阈值与定义） */
    public function summary(): array
    {
        $summary = [
            'drills_total' => 0,
            'by_status' => array_fill_keys(self::STATUSES, 0),
            'checkpoints_total' => 0,
            'checks_passed' => 0,
            'checks_failed' => 0,
            'latest_drill_key' => null,
        ];
        if ($this->repository !== null) {
            try {
                $summary = $this->repository->summary();
            } catch (Throwable) {
                // 保持空汇总，由 safe 方法给出结构化错误
            }
        }
        return [
            'summary' => $summary,
            'statuses' => self::STATUS_LABELS,
            'step_statuses' => self::STEP_LABELS,
            'metrics' => self::METRIC_LABELS,
            'default_steps' => self::DEFAULT_STEPS,
            'default_tolerance' => self::DEFAULT_TOLERANCE,
            'source' => $this->repository === null ? 'demo' : 'repository',
        ];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeSummary(): array
    {
        try {
            return $this->success($this->summary());
        } catch (Throwable) {
            return $this->failure('drill_unavailable', '演练汇总暂不可用', 503);
        }
    }

    /** @return array{auto_delete:bool,keep_days:int,note:string} */
    public function retentionPolicy(): array
    {
        return $this->repository !== null
            ? $this->repository->retentionPolicy()
            : ['auto_delete' => false, 'keep_days' => 90, 'note' => '演练数据只增不删，清理需人工确认'];
    }

    /** @return array<string,mixed> 诊断（只读，不含 SQL） */
    public function diagnostics(): array
    {
        return [
            'dashboard' => $this->safeDashboard()['data'],
            'summary' => $this->summary(),
            'retention' => $this->retentionPolicy(),
            'error_codes' => self::ERROR_CODES,
            'rules' => self::rules(),
        ];
    }

    /** @return array<int,string> */
    public static function rules(): array
    {
        return [
            '演练固定 5 步：冻结变更 → 切流量 → 回滚版本 → 校验指标 → 恢复流量',
            '步骤以 (drill_key, step_no) 幂等，重复推进不会产生重复行',
            '校验点 observed ≤ baseline×(1+tolerance%) 为通过，否则演练自动 BLOCKED',
            '只有 RUNNING 的演练能推进步骤/完成；中止/完成只改状态不删数据',
            '所有列表游标分页，错误结构化返回，页面不出现 SQL 片段',
            '鉴权与限流由 API 层统一处理（Bearer Token + scope + 每分钟限流）',
        ];
    }

    /** @return array<string,mixed> */
    private function requireDrill(string $drillKey): array
    {
        if ($this->repository === null) {
            throw new RuntimeException('回滚演练仓储不可用');
        }
        $drill = $this->repository->findDrill($drillKey);
        if ($drill === null) {
            throw new RuntimeException('回滚演练不存在');
        }
        return $drill;
    }

    /** @return array<string,mixed>|null */
    private function stepByNo(string $drillKey, int $stepNo): ?array
    {
        foreach ($this->repository?->listSteps($drillKey) ?? [] as $step) {
            if ((int) $step['step_no'] === $stepNo) {
                return $step;
            }
        }
        return null;
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    private function success(array $data): array
    {
        return ['ok' => true, 'data' => $data, 'error' => null];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    private function failure(string $code, string $message, int $status): array
    {
        return ['ok' => false, 'data' => null, 'error' => ['code' => $code, 'message' => $message, 'status' => $status]];
    }
}
