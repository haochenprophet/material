<?php
declare(strict_types=1);

/**
 * 发布流水线领域服务（M10 F07）：版本批次 → 阶段推进 → 质量门禁 → Canary 灰度 → 回滚。
 *
 * 约束：
 * - 领域层不拼 SQL，仓储异常统一转结构化错误（invalid_request / release_not_found /
 *   release_conflict / release_unavailable），页面只处理 code/message，不泄露 SQL；
 * - 阶段推进必须门禁通过；Canary 阶段必须灰度比例 ≥1 且指标在阈值内；
 * - 回滚只改状态与原因，不删除任何发布数据（删除需人工确认）。
 */
final class ReleasePipelineService
{
    public const STAGES = ['build', 'test', 'staging', 'canary', 'production'];
    public const STAGE_LABELS = [
        'build' => '构建',
        'test' => '测试',
        'staging' => '预发',
        'canary' => '灰度',
        'production' => '生产',
    ];
    public const ENVIRONMENTS = ['staging', 'production'];
    public const STATUSES = ['PLANNED', 'RUNNING', 'BLOCKED', 'SUCCEEDED', 'ROLLED_BACK'];
    public const STATUS_LABELS = [
        'PLANNED' => '待开始',
        'RUNNING' => '进行中',
        'BLOCKED' => '已阻塞',
        'SUCCEEDED' => '已成功',
        'ROLLED_BACK' => '已回滚',
    ];
    public const GATES = ['ci', 'security', 'canary_slo', 'approval'];
    public const GATE_LABELS = [
        'ci' => '持续集成',
        'security' => '安全扫描',
        'canary_slo' => '灰度 SLO',
        'approval' => '发布审批',
    ];
    public const GATE_STATUSES = ['pending', 'passed', 'failed', 'waived'];
    public const CANARY_STEPS = [0, 1, 5, 10, 25, 50, 100];
    public const EVENT_TYPES = ['created', 'stage_advanced', 'gate_checked', 'canary_changed', 'blocked', 'succeeded', 'rolled_back'];

    /** 进入目标阶段前必须具备的门禁 */
    public const STAGE_GATES = [
        'build' => ['ci'],
        'test' => ['ci', 'security'],
        'staging' => ['ci', 'security'],
        'canary' => ['ci', 'security', 'canary_slo'],
        'production' => ['ci', 'security', 'canary_slo', 'approval'],
    ];
    public const CANARY_THRESHOLDS = [
        'error_rate_max' => 1.0,
        'p95_latency_ms_max' => 800,
        'min_samples' => 50,
        'max_rollback_ratio' => 0.05,
    ];
    public const ERROR_CODES = [
        'invalid_request' => 422,
        'release_not_found' => 404,
        'release_conflict' => 409,
        'release_unavailable' => 503,
    ];

    public function __construct(private readonly ?PdoReleasePipelineRepository $repository = null)
    {
    }

    /** @return array<string,mixed> 当前流水线健康/汇总（无仓储时返回演示状态） */
    public function status(): array
    {
        if ($this->repository === null) {
            return $this->demoStatus();
        }
        $summary = $this->repository->summary();
        $latest = $summary['latest_run_key'] !== null ? $this->repository->findRun((string) $summary['latest_run_key']) : null;
        $gates = $latest !== null ? $this->repository->listGates((string) $latest['run_key']) : [];
        $blocked = 0;
        foreach ($gates as $gate) {
            if ($gate['status'] === 'failed') {
                $blocked++;
            }
        }
        $mode = $summary['runs_total'] === 0 ? 'empty' : ($blocked > 0 ? 'blocked' : 'ready');
        return [
            'mode' => $mode,
            'mode_label' => $mode === 'blocked' ? '门禁阻塞' : ($mode === 'empty' ? '暂无发布' : '流水线就绪'),
            'source' => 'repository',
            'summary' => $summary,
            'latest_run' => $latest,
            'gates' => $gates,
            'blocked_gates' => $blocked,
            'notice' => $blocked > 0 ? '存在未通过的质量门禁，发布已暂停' : '',
            'generated_at' => date('c'),
        ];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeStatus(): array
    {
        try {
            return $this->success($this->status());
        } catch (Throwable) {
            return $this->failure('release_unavailable', '发布流水线状态暂不可用', 503);
        }
    }

    /** @return array<string,mixed> 演示状态（无数据库时的只读样例） */
    public function demoStatus(): array
    {
        $latest = [
            'run_key' => 'rel_demo_20261126',
            'version' => '3.44.0',
            'environment' => 'production',
            'stage' => 'canary',
            'status' => 'RUNNING',
            'canary_percent' => 5,
            'created_by' => 'demo',
            'created_at' => '2026-11-26 09:00:00',
            'updated_at' => '2026-11-26 09:20:00',
            'finished_at' => null,
            'rollback_reason' => '',
        ];
        $gates = [];
        foreach (self::GATES as $gate) {
            $gates[] = [
                'id' => 0,
                'gate_key' => $gate,
                'status' => $gate === 'approval' ? 'pending' : 'passed',
                'detail' => $gate === 'approval' ? '等待发布负责人审批' : '演示数据',
                'checked_at' => '2026-11-26 09:10:00',
            ];
        }
        return [
            'mode' => 'ready',
            'mode_label' => '流水线就绪',
            'source' => 'demo',
            'summary' => ['runs_total' => 1, 'by_status' => array_fill_keys(self::STATUSES, 0) + ['RUNNING' => 1], 'canary_runs' => 1, 'latest_run_key' => 'rel_demo_20261126'],
            'latest_run' => $latest,
            'gates' => $gates,
            'blocked_gates' => 0,
            'notice' => '演示数据：未连接数据库，只读展示',
            'generated_at' => date('c'),
        ];
    }

    /**
     * 创建发布批次（run_key 幂等；未提供时按版本+环境+日期生成）。
     *
     * @param array{run_key?:string,version?:string,environment?:string,created_by?:string,gates?:array<string,mixed>} $input
     * @return array<string,mixed>
     */
    public function createRun(array $input): array
    {
        if ($this->repository === null) {
            throw new RuntimeException('发布流水线仓储不可用');
        }
        $version = trim((string) ($input['version'] ?? ''));
        $environment = strtolower(trim((string) ($input['environment'] ?? 'production')));
        $actor = trim((string) ($input['created_by'] ?? 'system'));
        $runKey = strtolower(trim((string) ($input['run_key'] ?? '')));
        if ($runKey === '') {
            $runKey = 'rel_' . date('Ymd') . '_' . substr(sha1($version . '|' . $environment . '|' . $actor . '|' . date('Ymd')), 0, 8);
        }
        $result = $this->repository->createRun([
            'run_key' => $runKey,
            'version' => $version,
            'environment' => $environment,
            'stage' => 'build',
            'status' => 'PLANNED',
            'canary_percent' => 0,
            'created_by' => $actor,
            'gates' => is_array($input['gates'] ?? null) ? $input['gates'] : [],
        ]);
        if ($result['created']) {
            $this->repository->appendEvent([
                'run_key' => $result['run_key'],
                'event_type' => 'created',
                'stage' => 'build',
                'message' => '发布批次已创建：' . $version . ' → ' . $environment,
                'actor' => $actor,
                'dedupe_key' => $result['run_key'] . ':created',
            ]);
        }
        return $result;
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeCreateRun(array $input): array
    {
        try {
            return $this->success($this->createRun($input));
        } catch (InvalidArgumentException $e) {
            return $this->failure('invalid_request', $e->getMessage(), 422);
        } catch (Throwable) {
            return $this->failure('release_unavailable', '发布批次创建失败', 503);
        }
    }

    /**
     * 推进批次到下一阶段：先更新为 RUNNING，再校验目标阶段门禁。
     *
     * @param array{actor?:string,force?:bool} $context
     * @return array<string,mixed>
     */
    public function advanceRun(string $runKey, array $context = []): array
    {
        if ($this->repository === null) {
            throw new RuntimeException('发布流水线仓储不可用');
        }
        $run = $this->requireRun($runKey);
        if (!in_array($run['status'], ['PLANNED', 'RUNNING', 'BLOCKED'], true)) {
            throw new RuntimeException('发布批次已结束，不能继续推进');
        }
        $currentIndex = array_search($run['stage'], self::STAGES, true);
        if ($currentIndex === false || $currentIndex >= count(self::STAGES) - 1) {
            throw new RuntimeException('发布批次已处于最终阶段');
        }
        $target = self::STAGES[$currentIndex + 1];
        $gates = $this->repository->listGates($runKey);
        $missing = $this->blockingGates($target, $gates);
        $actor = trim((string) ($context['actor'] ?? 'system')) ?: 'system';
        if ($missing !== [] && (bool) ($context['force'] ?? false) !== true) {
            $this->repository->updateRun($runKey, ['status' => 'BLOCKED', 'stage' => $run['stage']]);
            $this->repository->appendEvent([
                'run_key' => $runKey,
                'event_type' => 'blocked',
                'stage' => $target,
                'message' => '推进被门禁阻塞：' . implode(',', $missing),
                'actor' => $actor,
                'dedupe_key' => $runKey . ':blocked:' . $target,
            ]);
            return [
                'advanced' => false,
                'blocked' => true,
                'from_stage' => $run['stage'],
                'to_stage' => $target,
                'missing_gates' => $missing,
                'run' => $this->repository->findRun($runKey),
            ];
        }
        if ($target === 'canary' && (int) $run['canary_percent'] < 1) {
            throw new RuntimeException('进入灰度前必须设置 ≥1% 的灰度比例');
        }
        $updated = $this->repository->updateRun($runKey, ['stage' => $target, 'status' => 'RUNNING']);
        $this->repository->appendEvent([
            'run_key' => $runKey,
            'event_type' => 'stage_advanced',
            'stage' => $target,
            'message' => '阶段推进：' . $run['stage'] . ' → ' . $target,
            'actor' => $actor,
            'dedupe_key' => $runKey . ':advanced:' . $target,
        ]);
        return [
            'advanced' => true,
            'blocked' => false,
            'from_stage' => $run['stage'],
            'to_stage' => $target,
            'missing_gates' => [],
            'run' => $updated,
        ];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeAdvanceRun(string $runKey, array $context = []): array
    {
        try {
            return $this->success($this->advanceRun($runKey, $context));
        } catch (InvalidArgumentException $e) {
            return $this->failure('invalid_request', $e->getMessage(), 422);
        } catch (RuntimeException $e) {
            $code = str_contains($e->getMessage(), '不存在') || str_contains($e->getMessage(), '不能为空') ? 'release_not_found' : 'release_conflict';
            return $this->failure($code, $e->getMessage(), $code === 'release_not_found' ? 404 : 409);
        } catch (Throwable) {
            return $this->failure('release_unavailable', '发布推进失败', 503);
        }
    }

    /**
     * 设置 Canary 灰度比例并按指标判定是否放行。
     *
     * @param array{error_rate?:float|int,p95_latency_ms?:float|int,samples?:int,request_count?:int} $metrics
     * @return array<string,mixed>
     */
    public function setCanary(string $runKey, int $percent, array $metrics = [], string $actor = 'system'): array
    {
        if ($this->repository === null) {
            throw new RuntimeException('发布流水线仓储不可用');
        }
        if (!in_array($percent, self::CANARY_STEPS, true)) {
            throw new InvalidArgumentException('灰度比例必须是 ' . implode('/', self::CANARY_STEPS) . ' 之一');
        }
        $run = $this->requireRun($runKey);
        if (!in_array($run['status'], ['PLANNED', 'RUNNING', 'BLOCKED'], true)) {
            throw new RuntimeException('发布批次已结束，不能调整灰度');
        }
        $evaluation = self::evaluateCanary($metrics);
        $status = $evaluation['ok'] ? 'RUNNING' : 'BLOCKED';
        if (!$evaluation['ok']) {
            $percent = (int) $run['canary_percent'];
        }
        $updated = $this->repository->updateRun($runKey, ['canary_percent' => $percent, 'status' => $status]);
        $this->repository->appendEvent([
            'run_key' => $runKey,
            'event_type' => 'canary_changed',
            'stage' => 'canary',
            'message' => sprintf('灰度调整为 %d%%：%s', $percent, $evaluation['ok'] ? '指标正常' : implode('; ', $evaluation['reasons'])),
            'actor' => trim($actor) ?: 'system',
            'dedupe_key' => $runKey . ':canary:' . $percent . ':' . ($evaluation['ok'] ? 'ok' : 'blocked'),
        ]);
        return ['percent' => $percent, 'evaluation' => $evaluation, 'run' => $updated];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeSetCanary(string $runKey, int $percent, array $metrics = [], string $actor = 'system'): array
    {
        try {
            return $this->success($this->setCanary($runKey, $percent, $metrics, $actor));
        } catch (InvalidArgumentException $e) {
            return $this->failure('invalid_request', $e->getMessage(), 422);
        } catch (RuntimeException $e) {
            $code = str_contains($e->getMessage(), '不存在') ? 'release_not_found' : 'release_conflict';
            return $this->failure($code, $e->getMessage(), $code === 'release_not_found' ? 404 : 409);
        } catch (Throwable) {
            return $this->failure('release_unavailable', '灰度调整失败', 503);
        }
    }

    /**
     * 回滚批次：只标记状态与原因，不删除数据。
     *
     * @return array<string,mixed>
     */
    public function rollbackRun(string $runKey, string $reason, string $actor = 'system'): array
    {
        if ($this->repository === null) {
            throw new RuntimeException('发布流水线仓储不可用');
        }
        $run = $this->requireRun($runKey);
        if ($run['status'] === 'ROLLED_BACK') {
            throw new RuntimeException('发布批次已回滚');
        }
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 200) {
            throw new InvalidArgumentException('回滚原因必填且不超过 200 字符');
        }
        $updated = $this->repository->updateRun($runKey, [
            'status' => 'ROLLED_BACK',
            'finished_at' => date('Y-m-d H:i:s'),
            'rollback_reason' => $reason,
        ]);
        $this->repository->appendEvent([
            'run_key' => $runKey,
            'event_type' => 'rolled_back',
            'stage' => (string) $updated['stage'],
            'message' => '发布回滚：' . $reason,
            'actor' => trim($actor) ?: 'system',
            'dedupe_key' => $runKey . ':rolled_back:' . sha1($reason),
        ]);
        return ['run' => $updated, 'reason' => $reason];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeRollbackRun(string $runKey, string $reason, string $actor = 'system'): array
    {
        try {
            return $this->success($this->rollbackRun($runKey, $reason, $actor));
        } catch (InvalidArgumentException $e) {
            return $this->failure('invalid_request', $e->getMessage(), 422);
        } catch (RuntimeException $e) {
            $code = str_contains($e->getMessage(), '不存在') ? 'release_not_found' : 'release_conflict';
            return $this->failure($code, $e->getMessage(), $code === 'release_not_found' ? 404 : 409);
        } catch (Throwable) {
            return $this->failure('release_unavailable', '发布回滚失败', 503);
        }
    }

    /** @return array<string,mixed> 批次 + 门禁 + 事件（详情视图） */
    public function detail(string $runKey): array
    {
        if ($this->repository === null) {
            throw new RuntimeException('发布流水线仓储不可用');
        }
        $run = $this->requireRun($runKey);
        return [
            'run' => $run,
            'gates' => $this->repository->listGates($runKey),
            'events' => $this->repository->listEvents($runKey, null, 20)['items'],
            'stage_gates' => self::STAGE_GATES,
            'stages' => self::stages(),
        ];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeDetail(string $runKey): array
    {
        try {
            return $this->success($this->detail($runKey));
        } catch (InvalidArgumentException $e) {
            return $this->failure('invalid_request', $e->getMessage(), 422);
        } catch (RuntimeException $e) {
            return $this->failure('release_not_found', $e->getMessage(), 404);
        } catch (Throwable) {
            return $this->failure('release_unavailable', '发布详情暂不可用', 503);
        }
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeListRuns(array $query): array
    {
        try {
            if ($this->repository === null) {
                return $this->success(['items' => [], 'next_cursor' => null, 'limit' => 20, 'cursor_applied' => false, 'total' => 0, 'source' => 'demo', 'notice' => '数据库未配置，发布批次为空']);
            }
            $limit = max(1, min(PdoReleasePipelineRepository::MAX_LIMIT, (int) ($query['limit'] ?? 20)));
            $filters = ['status' => (string) ($query['status'] ?? ''), 'stage' => (string) ($query['stage'] ?? ''), 'q' => (string) ($query['q'] ?? ''), 'environment' => (string) ($query['environment'] ?? '')];
            $page = $this->repository->listRuns($filters, isset($query['cursor']) ? (string) $query['cursor'] : null, $limit);
            return $this->success($page + ['source' => 'repository', 'total' => $this->repository->countRuns()]);
        } catch (InvalidArgumentException $e) {
            return $this->failure('invalid_request', $e->getMessage(), 422);
        } catch (Throwable) {
            return $this->failure('release_unavailable', '发布批次列表暂不可用', 503);
        }
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeListEvents(?string $runKey, array $query = []): array
    {
        try {
            if ($this->repository === null) {
                return $this->success(['items' => [], 'next_cursor' => null, 'limit' => 20, 'source' => 'demo']);
            }
            $limit = max(1, min(PdoReleasePipelineRepository::MAX_LIMIT, (int) ($query['limit'] ?? 20)));
            return $this->success($this->repository->listEvents($runKey, isset($query['cursor']) ? (string) $query['cursor'] : null, $limit) + ['source' => 'repository']);
        } catch (InvalidArgumentException $e) {
            return $this->failure('invalid_request', $e->getMessage(), 422);
        } catch (Throwable) {
            return $this->failure('release_unavailable', '发布事件暂不可用', 503);
        }
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeSummary(): array
    {
        try {
            return $this->success($this->summary());
        } catch (Throwable) {
            return $this->failure('release_unavailable', '发布汇总暂不可用', 503);
        }
    }

    /** @return array<string,mixed> 汇总（含门禁定义） */
    public function summary(): array
    {
        $summary = ['runs_total' => 0, 'by_status' => array_fill_keys(self::STATUSES, 0), 'canary_runs' => 0, 'latest_run_key' => null];
        if ($this->repository !== null) {
            try {
                $summary = $this->repository->summary();
            } catch (Throwable) {
                $summary = ['runs_total' => 0, 'by_status' => array_fill_keys(self::STATUSES, 0), 'canary_runs' => 0, 'latest_run_key' => null];
            }
        }
        return [
            'summary' => $summary,
            'stages' => self::stages(),
            'gates' => self::gateDefinitions(),
            'canary_thresholds' => self::CANARY_THRESHOLDS,
            'stage_gates' => self::STAGE_GATES,
            'source' => $this->repository === null ? 'demo' : 'repository',
        ];
    }

    /** @return array{auto_delete:bool,keep_days:int,note:string} */
    public function retentionPolicy(): array
    {
        return $this->repository !== null
            ? $this->repository->retentionPolicy()
            : ['auto_delete' => false, 'keep_days' => 180, 'note' => '发布数据只增不删，清理需人工确认'];
    }

    /** @return array<string,mixed> 诊断信息（只读，不含 SQL） */
    public function diagnostics(): array
    {
        $status = $this->safeStatus();
        return [
            'status' => $status['ok'] ? $status['data'] : null,
            'error' => $status['error'],
            'summary' => $this->summary(),
            'retention' => $this->retentionPolicy(),
            'error_codes' => self::ERROR_CODES,
            'rules' => self::rules(),
        ];
    }

    /**
     * Canary 指标判定。
     *
     * @param array{error_rate?:float|int,p95_latency_ms?:float|int,samples?:int,request_count?:int} $metrics
     * @return array{ok:bool,reasons:array<int,string>,thresholds:array<string,float|int>}
     */
    public static function evaluateCanary(array $metrics): array
    {
        $errorRate = (float) ($metrics['error_rate'] ?? 0);
        $p95 = (float) ($metrics['p95_latency_ms'] ?? 0);
        $samples = (int) ($metrics['samples'] ?? ($metrics['request_count'] ?? 0));
        if ($errorRate < 0 || $errorRate > 100) {
            throw new InvalidArgumentException('error_rate 必须在 0–100 之间');
        }
        if ($p95 < 0) {
            throw new InvalidArgumentException('p95_latency_ms 不能为负');
        }
        if ($samples < 0) {
            throw new InvalidArgumentException('samples 不能为负');
        }
        $reasons = [];
        if ($errorRate > (float) self::CANARY_THRESHOLDS['error_rate_max']) {
            $reasons[] = sprintf('错误率 %.2f%% 超过阈值 %.2f%%', $errorRate, self::CANARY_THRESHOLDS['error_rate_max']);
        }
        if ($p95 > (float) self::CANARY_THRESHOLDS['p95_latency_ms_max']) {
            $reasons[] = sprintf('P95 延迟 %.0fms 超过阈值 %dms', $p95, self::CANARY_THRESHOLDS['p95_latency_ms_max']);
        }
        if ($samples < (int) self::CANARY_THRESHOLDS['min_samples']) {
            $reasons[] = sprintf('样本量 %d 少于最小要求 %d', $samples, self::CANARY_THRESHOLDS['min_samples']);
        }
        return ['ok' => $reasons === [], 'reasons' => $reasons, 'thresholds' => self::CANARY_THRESHOLDS];
    }

    /** @return array<int,array{key:string,label:string,order:int,stage_gates:array<int,string>}> */
    public static function stages(): array
    {
        $stages = [];
        foreach (self::STAGES as $index => $stage) {
            $stages[] = [
                'key' => $stage,
                'label' => self::STAGE_LABELS[$stage],
                'order' => $index + 1,
                'stage_gates' => self::STAGE_GATES[$stage] ?? [],
            ];
        }
        return $stages;
    }

    /** @return array<int,array{key:string,label:string,required:bool}> */
    public static function gateDefinitions(): array
    {
        $gates = [];
        foreach (self::GATES as $gate) {
            $gates[] = ['key' => $gate, 'label' => self::GATE_LABELS[$gate], 'required' => $gate !== 'approval' ? true : true];
        }
        return $gates;
    }

    /** @return array<int,string> */
    public static function rules(): array
    {
        return [
            '阶段固定 build → test → staging → canary → production，不允许跳级',
            '推进前目标阶段所需门禁必须为 passed/waived，否则批次转 BLOCKED',
            '进入 canary 前灰度比例必须 ≥1%，指标（错误率/P95/样本量）超阈值自动阻塞',
            'production 需要 approval 门禁通过；回滚只改状态不删数据',
            '所有写操作记录事件（dedupe_key 幂等），列表统一游标分页',
            '鉴权与限流由 API 层统一处理：Bearer Token + scope + 每分钟限流',
        ];
    }

    /** @return array<string,mixed> */
    private function requireRun(string $runKey): array
    {
        if ($this->repository === null) {
            throw new RuntimeException('发布流水线仓储不可用');
        }
        $run = $this->repository->findRun($runKey);
        if ($run === null) {
            throw new RuntimeException('发布批次不存在');
        }
        return $run;
    }

    /**
     * @param array<int,array<string,mixed>> $gates
     * @return array<int,string>
     */
    private function blockingGates(string $targetStage, array $gates): array
    {
        $required = self::STAGE_GATES[$targetStage] ?? [];
        $passed = [];
        foreach ($gates as $gate) {
            if (in_array($gate['status'], ['passed', 'waived'], true)) {
                $passed[] = (string) $gate['gate_key'];
            }
        }
        return array_values(array_diff($required, $passed));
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
