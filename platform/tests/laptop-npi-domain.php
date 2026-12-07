<?php
declare(strict_types=1);

/**
 * 全球笔记本电脑 NPI 平台 · 领域引擎测试（纯数组，无 IO）。
 * 用法：php material/platform/tests/laptop-npi-domain.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo 'CLI only';
    exit(1);
}

require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;

function tp_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo '  PASS  ' . $label . PHP_EOL;
    } else {
        $fail++;
        echo '  FAIL  ' . $label . PHP_EOL;
    }
}

/** @param callable():mixed $fn */
function tp_throws(callable $fn, string $class, string $needle = ''): bool
{
    try {
        $fn();
    } catch (Throwable $e) {
        return $e instanceof $class && ($needle === '' || str_contains($e->getMessage(), $needle));
    }
    return false;
}

/**
 * 深度合并选项（关联数组递归合并，list 直接替换）。
 *
 * @param array<string, mixed> $base
 * @param array<string, mixed> ...$overrides
 * @return array<string, mixed>
 */
function ln_merge(array $base, array ...$overrides): array
{
    foreach ($overrides as $override) {
        foreach ($override as $key => $value) {
            if (is_array($value) && isset($base[$key]) && is_array($base[$key])
                && !array_is_list($value) && !array_is_list($base[$key])) {
                $base[$key] = ln_merge($base[$key], $value);
            } else {
                $base[$key] = $value;
            }
        }
    }
    return $base;
}

function ln_date_add(string $date, int $days): string
{
    return date('Y-m-d', strtotime($date . ' 00:00:00') + $days * 86400);
}

/**
 * 按 LaptopNpiTemplates 生成一个完整 NPI 程序快照（阶段/检查项/任务/风险/决策/事件）。
 *
 * @param array<string, mixed> $opts
 * @return array<string, mixed>
 */
function ln_build(string $profileCode = 'generic-global', string $programId = '1', array $opts = []): array
{
    $opts = ln_merge([
        'program' => [],
        'stage_status' => [],
        'stage_dates' => [],
        'check_status' => [],
        'check_evidence' => [],
        'check_note' => [],
        'checks_mode' => 'all',
        'extra_checks' => [],
        'task_status' => [],
        'task_due' => [],
        'tasks_mode' => 'all',
        'risks' => [],
        'decisions' => [],
        'events' => [],
    ], $opts);

    $profile = LaptopNpiTemplates::profile($profileCode);
    $programPatch = $opts['program'];
    $lifecycleModel = (string) ($programPatch['lifecycle_model'] ?? $profile['lifecycle_model']);
    $lifecycleStages = LaptopNpiTemplates::LIFECYCLE_MODELS[$lifecycleModel]['stages'];
    $startDate = (string) ($programPatch['start_date'] ?? '2026-01-01');

    $program = ln_merge([
        'program_no' => 'NPI-TEST-' . strtoupper($programId),
        'name' => 'NPI 测试程序 ' . $programId,
        'template_code' => 'tpl-' . $profileCode,
        'company_type' => (string) $profile['company_type'],
        'product_line' => '消费轻薄本',
        'product_type' => 'notebook',
        'customer' => '测试客户',
        'markets' => $profile['markets'],
        'pm_owner' => '项目经理',
        'status' => 'active',
        'current_stage' => $lifecycleStages[0],
        'start_date' => $startDate,
        'target_launch' => '2027-06-30',
        'budget_cents' => 1000000,
        'currency' => 'USD',
        'demand_qty' => 10000,
        'project_id' => null,
        'config_json' => '',
        'created_at' => '2026-01-01 09:00:00',
        'updated_at' => '2026-01-01 09:00:00',
    ], $programPatch, [
        'id' => $programId,
        'base_profile' => $profileCode,
        'lifecycle_model' => $lifecycleModel,
    ]);

    $stages = [];
    $offset = 0;
    foreach ($lifecycleStages as $index => $stageCode) {
        $definition = LaptopNpiTemplates::STAGES[$stageCode] ?? [];
        $duration = max(1, (int) ($definition['duration_days'] ?? 30));
        $dates = ln_merge([
            'planned_start' => ln_date_add($startDate, $offset),
            'planned_end' => ln_date_add($startDate, $offset + $duration - 1),
        ], $opts['stage_dates'][$stageCode] ?? []);
        $offset += $duration;
        $stages[] = [
            'id' => 'STG-' . $programId . '-' . $stageCode,
            'program_id' => $programId,
            'stage_code' => $stageCode,
            'seq' => $index + 1,
            'name' => (string) ($definition['label'] ?? $stageCode),
            'status' => $opts['stage_status'][$stageCode] ?? ($index === 0 ? 'in_progress' : 'not_started'),
            'planned_start' => $dates['planned_start'],
            'planned_end' => $dates['planned_end'],
            'actual_start' => null,
            'actual_end' => null,
            'gate_decision' => '',
            'gate_reviewer' => '',
            'gate_note' => '',
            'decided_at' => null,
            'created_at' => '2026-01-01 09:00:00',
            'updated_at' => '2026-01-01 09:00:00',
        ];
    }

    $checks = [];
    foreach ($lifecycleStages as $stageCode) {
        foreach (LaptopNpiTemplates::checksFor($profileCode, $stageCode) as $definition) {
            if ($opts['checks_mode'] === 'required' && empty($definition['required'])) {
                continue;
            }
            $code = (string) $definition['code'];
            $key = $stageCode . '|' . $code;
            $status = $opts['check_status'][$key] ?? 'not_started';
            $checks[] = [
                'id' => 'CK-' . $programId . '-' . $stageCode . '-' . $code,
                'program_id' => $programId,
                'stage_code' => $stageCode,
                'workstream' => (string) $definition['workstream'],
                'check_code' => $code,
                'name' => (string) $definition['name'],
                'description' => (string) ($definition['description'] ?? ''),
                'is_required' => !empty($definition['required']),
                'status' => $status,
                'owner_role' => (string) ($definition['role'] ?? ''),
                'owner' => '',
                'evidence' => $opts['check_evidence'][$key] ?? ($status === 'verified' ? '证据-' . $code : ''),
                'due_date' => null,
                'verified_at' => $status === 'verified' ? '2026-06-01 09:00:00' : null,
                'note' => $opts['check_note'][$key] ?? ($status === 'waived' ? '豁免说明' : ''),
                'created_at' => '2026-01-01 09:00:00',
                'updated_at' => '2026-01-01 09:00:00',
            ];
        }
    }
    foreach ($opts['extra_checks'] as $index => $raw) {
        $row = ln_merge([
            'id' => 'CK-EXTRA-' . $programId . '-' . ($index + 1),
            'program_id' => $programId,
            'stage_code' => $lifecycleStages[0],
            'workstream' => 'product_design',
            'check_code' => 'EXTRA-' . ($index + 1),
            'name' => '扩展检查项 ' . ($index + 1),
            'description' => '',
            'is_required' => true,
            'status' => 'not_started',
            'owner_role' => 'rd_lead',
            'owner' => '',
            'evidence' => '',
            'due_date' => null,
            'verified_at' => null,
            'note' => '',
            'created_at' => '2026-01-01 09:00:00',
            'updated_at' => '2026-01-01 09:00:00',
        ], $raw);
        $key = $row['stage_code'] . '|' . $row['check_code'];
        if (isset($opts['check_status'][$key])) {
            $row['status'] = $opts['check_status'][$key];
        }
        if (isset($opts['check_evidence'][$key])) {
            $row['evidence'] = $opts['check_evidence'][$key];
        }
        if (isset($opts['check_note'][$key])) {
            $row['note'] = $opts['check_note'][$key];
        }
        $checks[] = $row;
    }

    $tasks = [];
    foreach ($lifecycleStages as $stageCode) {
        $stageStart = '';
        foreach ($stages as $stageRow) {
            if ($stageRow['stage_code'] === $stageCode) {
                $stageStart = (string) $stageRow['planned_start'];
            }
        }
        foreach (LaptopNpiTemplates::tasksFor($profileCode, $stageCode) as $index => $definition) {
            if ($opts['tasks_mode'] === 'done_only' && $index > 0) {
                continue;
            }
            $code = (string) $definition['code'];
            $key = $stageCode . '|' . $code;
            $tasks[] = [
                'id' => 'TK-' . $programId . '-' . $stageCode . '-' . $code,
                'program_id' => $programId,
                'stage_code' => $stageCode,
                'workstream' => (string) $definition['workstream'],
                'task_code' => $code,
                'title' => (string) $definition['title'],
                'description' => '',
                'owner_role' => (string) ($definition['role'] ?? ''),
                'owner' => '',
                'priority' => (string) ($definition['priority'] ?? 'normal'),
                'status' => $opts['task_status'][$key] ?? 'todo',
                'due_date' => $opts['task_due'][$key] ?? ln_date_add($stageStart, (int) ($definition['offset_days'] ?? 0)),
                'evidence' => '',
                'note' => '',
                'created_at' => '2026-01-01 09:00:00',
                'updated_at' => '2026-01-01 09:00:00',
            ];
        }
    }

    $risks = [];
    foreach ($opts['risks'] as $index => $raw) {
        $risks[] = ln_merge([
            'id' => 'RK-' . $programId . '-' . ($index + 1),
            'program_id' => $programId,
            'stage_code' => $lifecycleStages[0],
            'workstream' => 'quality',
            'kind' => 'risk',
            'title' => '风险 ' . ($index + 1),
            'description' => '',
            'probability' => 3,
            'impact' => 3,
            'severity' => 'medium',
            'status' => 'open',
            'owner' => '',
            'mitigation' => '',
            'due_date' => null,
            'linked_issue_id' => null,
            'created_at' => '2026-01-01 09:00:00',
            'updated_at' => '2026-01-01 09:00:00',
        ], $raw);
    }

    $decisions = [];
    foreach ($opts['decisions'] as $index => $raw) {
        $decisions[] = ln_merge([
            'id' => 'DC-' . $programId . '-' . ($index + 1),
            'program_id' => $programId,
            'stage_code' => $lifecycleStages[0],
            'decision' => 'go',
            'rationale' => '',
            'reviewer' => '评审组',
            'evidence' => '',
            'decided_at' => '2026-06-01 09:00:00',
            'created_at' => '2026-06-01 09:00:00',
        ], $raw);
    }

    $events = [];
    foreach ($opts['events'] as $raw) {
        $events[] = ln_merge(['program_id' => $programId], $raw);
    }

    return [
        'programs' => [$program],
        'stages' => $stages,
        'checks' => $checks,
        'tasks' => $tasks,
        'risks' => $risks,
        'decisions' => $decisions,
        'events' => $events,
    ];
}

/**
 * @param array<string, mixed> ...$snapshots
 * @return array<string, mixed>
 */
function ln_merge_snapshots(array ...$snapshots): array
{
    $out = ['programs' => [], 'stages' => [], 'checks' => [], 'tasks' => [], 'risks' => [], 'decisions' => [], 'events' => []];
    foreach ($snapshots as $snapshot) {
        foreach ($out as $key => $unused) {
            $out[$key] = array_merge($out[$key], $snapshot[$key]);
        }
    }
    return $out;
}

/**
 * 生成“门禁可满足”的选项：前序阶段 approved + 目标阶段全部必需检查项 verified。
 *
 * @param array<string, mixed> $extra
 * @return array<string, mixed>
 */
function ln_ready_opts(string $profileCode = 'generic-global', ?string $stageCode = null, array $extra = []): array
{
    $profile = LaptopNpiTemplates::profile($profileCode);
    $stageCodes = LaptopNpiTemplates::LIFECYCLE_MODELS[$profile['lifecycle_model']]['stages'];
    if ($stageCode === null) {
        $stageCode = $stageCodes[0];
    }
    $index = array_search($stageCode, $stageCodes, true);
    if ($index === false) {
        throw new RuntimeException("生命周期缺少阶段: {$stageCode}");
    }
    $opts = ['stage_status' => [], 'check_status' => [], 'check_evidence' => []];
    for ($i = 0; $i < $index; $i++) {
        $opts['stage_status'][$stageCodes[$i]] = 'approved';
    }
    foreach (LaptopNpiTemplates::checksFor($profileCode, $stageCode) as $definition) {
        if (empty($definition['required'])) {
            continue;
        }
        $key = $stageCode . '|' . $definition['code'];
        $opts['check_status'][$key] = 'verified';
        $opts['check_evidence'][$key] = '证据-' . $definition['code'];
    }
    return ln_merge($opts, $extra);
}

/** @param array<string, mixed> $snapshot */
function ln_engine(array $snapshot, string $now = '2026-12-07 10:00:00'): LaptopNpiEngine
{
    return new LaptopNpiEngine($snapshot, $now);
}

/**
 * @param array<string, mixed> $snapshot
 * @param array<string, mixed> $patch
 * @return array<string, mixed>
 */
function ln_patch_row(array $snapshot, string $collection, int $index, array $patch): array
{
    if (!isset($snapshot[$collection][$index])) {
        throw new RuntimeException("fixture 缺少 {$collection}[{$index}]");
    }
    $snapshot[$collection][$index] = ln_merge($snapshot[$collection][$index], $patch);
    return $snapshot;
}

/**
 * @param array<string, mixed> $snapshot
 * @param array<string, mixed> $row
 * @return array<string, mixed>
 */
function ln_append_row(array $snapshot, string $collection, array $row): array
{
    $snapshot[$collection][] = $row;
    return $snapshot;
}

/** @param list<array<string, mixed>> $rows */
function ln_count_status(array $rows, string $status): int
{
    $count = 0;
    foreach ($rows as $row) {
        if ($row['status'] === $status) {
            $count++;
        }
    }
    return $count;
}

$now = '2026-12-07 10:00:00';
$genericSnapshot = ln_build('generic-global', '1');
$genericEngine = ln_engine($genericSnapshot, $now);

echo '全球笔记本 NPI 领域引擎 tests · v' . APP_VERSION . PHP_EOL;
echo '固定时间: ' . $now . ' · 模板: LaptopNpiTemplates' . PHP_EOL . PHP_EOL;

// ① 模板与常量 ---------------------------------------------------------------
echo '① 模板契约（10 画像 / 5 生命周期 / 67 检查项 / 7 工作流）' . PHP_EOL;
tp_check('引擎常量引用模板单源', LaptopNpiEngine::PROFILES === LaptopNpiTemplates::PROFILES
    && LaptopNpiEngine::LIFECYCLE_MODELS === LaptopNpiTemplates::LIFECYCLE_MODELS
    && LaptopNpiEngine::STAGES === LaptopNpiTemplates::STAGES
    && LaptopNpiEngine::WORKSTREAMS === LaptopNpiTemplates::WORKSTREAMS
    && LaptopNpiEngine::ROLES === LaptopNpiTemplates::ROLES
    && LaptopNpiEngine::COMPLIANCE === LaptopNpiTemplates::COMPLIANCE);
tp_check('10 个公司画像', count(LaptopNpiTemplates::PROFILES) === 10
    && isset(LaptopNpiTemplates::PROFILES['generic-global'], LaptopNpiTemplates::PROFILES['lenovo'],
        LaptopNpiTemplates::PROFILES['asus'], LaptopNpiTemplates::PROFILES['dell'],
        LaptopNpiTemplates::PROFILES['hp'], LaptopNpiTemplates::PROFILES['apple'],
        LaptopNpiTemplates::PROFILES['intel'], LaptopNpiTemplates::PROFILES['amd'],
        LaptopNpiTemplates::PROFILES['ibm'], LaptopNpiTemplates::PROFILES['odm']));
tp_check('5 种生命周期模型', count(LaptopNpiTemplates::LIFECYCLE_MODELS) === 5
    && count(LaptopNpiTemplates::LIFECYCLE_MODELS['global_npi']['stages']) === 12
    && count(LaptopNpiTemplates::LIFECYCLE_MODELS['ipd']['stages']) === 6
    && count(LaptopNpiTemplates::LIFECYCLE_MODELS['apqp_odm']['stages']) === 5
    && count(LaptopNpiTemplates::LIFECYCLE_MODELS['platform_vendor']['stages']) === 5
    && count(LaptopNpiTemplates::LIFECYCLE_MODELS['vertical_integration']['stages']) === 6);
$checkTotal = 0;
$requiredTotal = 0;
foreach (LaptopNpiTemplates::CHECKS as $byWorkstream) {
    foreach ($byWorkstream as $checks) {
        $checkTotal += count($checks);
        foreach ($checks as $check) {
            if (!empty($check['required'])) {
                $requiredTotal++;
            }
        }
    }
}
tp_check('67 检查项 / 62 必需项', $checkTotal === 67 && $requiredTotal === 62);
tp_check('7 工作流均有 owner', count(LaptopNpiTemplates::WORKSTREAMS) === 7
    && count(array_filter(LaptopNpiTemplates::WORKSTREAMS, static fn (array $ws): bool => ($ws['owner_role'] ?? '') !== '')) === 7);
tp_check('合规矩阵覆盖 8 市场', count(LaptopNpiTemplates::COMPLIANCE) === 8
    && isset(LaptopNpiTemplates::COMPLIANCE['CN'], LaptopNpiTemplates::COMPLIANCE['US'],
        LaptopNpiTemplates::COMPLIANCE['EU'], LaptopNpiTemplates::COMPLIANCE['JP'],
        LaptopNpiTemplates::COMPLIANCE['KR'], LaptopNpiTemplates::COMPLIANCE['IN'],
        LaptopNpiTemplates::COMPLIANCE['BR'], LaptopNpiTemplates::COMPLIANCE['AU']));
tp_check('每画像阶段均有检查项', (static function (): bool {
    foreach (LaptopNpiTemplates::PROFILES as $code => $profile) {
        foreach (LaptopNpiTemplates::stagesForProfile($code) as $stage) {
            if (LaptopNpiTemplates::checksFor($code, $stage) === []) {
                return false;
            }
        }
    }
    return true;
})());
tp_check('每阶段至少覆盖 3 个工作流', (static function (): bool {
    foreach (LaptopNpiTemplates::CHECKS as $byWorkstream) {
        if (count($byWorkstream) < 3) {
            return false;
        }
    }
    return true;
})());
$profileExpect = [
    'generic-global' => ['global_npi', 12, 67, 29],
    'lenovo' => ['global_npi', 12, 67, 29],
    'apple' => ['vertical_integration', 6, 35, 13],
    'intel' => ['platform_vendor', 5, 29, 11],
    'ibm' => ['ipd', 6, 38, 15],
    'odm' => ['apqp_odm', 5, 31, 12],
];
foreach ($profileExpect as $profileCode => [$model, $stageCount, $checks, $tasks]) {
    $profile = LaptopNpiTemplates::profile($profileCode);
    $allChecks = LaptopNpiTemplates::allChecksForProfile($profileCode);
    $allTasks = 0;
    foreach (LaptopNpiTemplates::stagesForProfile($profileCode) as $stage) {
        $allTasks += count(LaptopNpiTemplates::tasksFor($profileCode, $stage));
    }
    tp_check("画像 {$profileCode} 模板规模（{$stageCount} 阶段 / {$checks} 检查 / {$tasks} 任务）",
        $profile['lifecycle_model'] === $model
        && count(LaptopNpiTemplates::stagesForProfile($profileCode)) === $stageCount
        && count($allChecks) === $checks
        && $allTasks === $tasks
        && !empty($profile['gate_strictness']));
}

// ② 构造与读取 ---------------------------------------------------------------
echo '② 构造与读取 API' . PHP_EOL;
$program = $genericEngine->program('1');
tp_check('程序读取含画像/生命周期/阶段标签', $program['base_profile_label'] === '通用全球品牌（参考）'
    && $program['lifecycle_label'] === '全球标准 NPI（12 阶段）'
    && $program['current_stage_label'] === '战略与组合'
    && $program['threshold'] === 80);
tp_check('程序列表与画像过滤', count($genericEngine->programs()) === 1
    && count($genericEngine->programs('generic-global')) === 1
    && $genericEngine->programs('lenovo') === []);
tp_check('非法画像过滤拒绝', tp_throws(static fn (): array => $genericEngine->programs('nokia'), InvalidArgumentException::class, '公司画像不存在'));
tp_check('未知程序读取拒绝', tp_throws(static fn (): array => $genericEngine->program('404'), InvalidArgumentException::class, '程序不存在'));
$stageRows = $genericEngine->stages('1');
tp_check('阶段列表 12 条且按 seq 升序', count($stageRows) === 12
    && array_column($stageRows, 'seq') === range(1, 12)
    && $stageRows[0]['stage_code'] === 'strategy'
    && $stageRows[0]['status'] === 'in_progress'
    && $stageRows[11]['stage_code'] === 'eol');
tp_check('单阶段读取', $genericEngine->stage('1', 'evt')['stage_code'] === 'evt');
tp_check('非法阶段代码拒绝', tp_throws(static fn (): array => $genericEngine->stage('1', 'xxx'), InvalidArgumentException::class, '非法阶段'));
tp_check('生命周期外阶段读取拒绝', tp_throws(static fn (): array => ln_engine(ln_build('ibm', '1'))->stage('1', 'evt'), InvalidArgumentException::class, '阶段记录不存在'));
tp_check('检查项全量与过滤', count($genericEngine->checks('1')) === 67
    && count($genericEngine->checks('1', 'strategy')) === 5
    && count($genericEngine->checks('1', null, 'commercial')) === count(array_filter(
        $genericEngine->checks('1'),
        static fn (array $row): bool => $row['workstream'] === 'commercial'
    )));
tp_check('检查项阶段+工作流双过滤', count($genericEngine->checks('1', 'plan', 'quality')) === 1
    && $genericEngine->checks('1', 'plan', 'quality')[0]['check_code'] === 'PLN-QA');
tp_check('非法工作流过滤拒绝', tp_throws(static fn (): array => $genericEngine->checks('1', null, 'sales'), InvalidArgumentException::class, '非法工作流'));
tp_check('任务全量与过滤', count($genericEngine->tasks('1')) === 29
    && count($genericEngine->tasks('1', 'strategy')) === 2
    && count($genericEngine->tasks('1', null, null, 'todo')) === 29);
tp_check('非法任务状态过滤拒绝', tp_throws(static fn (): array => $genericEngine->tasks('1', null, null, 'donee'), InvalidArgumentException::class, '非法任务状态'));
$riskSnapshot = ln_build('generic-global', '1', ['risks' => [
    ['title' => '关键风险', 'severity' => 'critical', 'status' => 'open'],
    ['title' => '已关闭风险', 'severity' => 'high', 'status' => 'closed'],
]]);
$riskEngine = ln_engine($riskSnapshot);
tp_check('风险读取与过滤', count($riskEngine->risks('1')) === 2
    && count($riskEngine->risks('1', 'strategy')) === 2
    && count($riskEngine->risks('1', null, 'open')) === 1
    && count($riskEngine->risks('1', null, null, 'critical')) === 1);
tp_check('非法风险等级过滤拒绝', tp_throws(static fn (): array => $riskEngine->risks('1', null, null, 'urgent'), InvalidArgumentException::class, '非法风险等级'));
$decisionSnapshot = ln_build('generic-global', '1', ['decisions' => [
    ['stage_code' => 'strategy', 'decision' => 'go', 'reviewer' => '评审组'],
]]);
$decisionEngine = ln_engine($decisionSnapshot);
tp_check('决策日志读取', count($decisionEngine->decisions('1')) === 1
    && count($decisionEngine->decisions('1', 'strategy')) === 1
    && $decisionEngine->decisions('1')[0]['decision'] === 'go');
tp_check('决策阶段过滤为空', $decisionEngine->decisions('1', 'rfi') === []);
$eventSnapshot = ln_build('generic-global', '1', ['events' => [
    ['id' => 'E1', 'entity_type' => 'program', 'entity_id' => '1', 'action' => 'created', 'actor' => 'PM', 'message' => '创建', 'created_at' => '2026-01-01 09:00:00'],
    ['id' => 'E3', 'entity_type' => 'stage', 'entity_id' => 'strategy', 'action' => 'submitted', 'actor' => 'PM', 'message' => '提交', 'created_at' => '2026-03-01 09:00:00'],
    ['id' => 'E2', 'entity_type' => 'check', 'entity_id' => 'CK-1-strategy-STR-MKT', 'action' => 'verified', 'actor' => 'QA', 'message' => '验证', 'created_at' => '2026-02-01 09:00:00'],
]]);
$eventEngine = ln_engine($eventSnapshot);
tp_check('事件时间线倒序', count($eventEngine->timeline('1')) === 3
    && $eventEngine->timeline('1')[0]['id'] === 'E3'
    && $eventEngine->timeline('1')[1]['id'] === 'E2'
    && $eventEngine->timeline('1')[2]['id'] === 'E1');
tp_check('未知程序时间线拒绝', tp_throws(static fn (): array => $eventEngine->timeline('404'), InvalidArgumentException::class, '程序不存在'));

// ③ gateReadiness ------------------------------------------------------------
echo '③ 阶段门就绪度 gateReadiness' . PHP_EOL;
$freshGate = $genericEngine->gateReadiness('1', 'strategy');
tp_check('首阶段门禁阻断（必需检查 + 工作流阈值）', $freshGate['ready'] === false
    && $freshGate['required'] === 4
    && $freshGate['verified'] === 0
    && $freshGate['waived'] === 0
    && count($freshGate['blockers']) === 7
    && $freshGate['score'] === 30
    && $freshGate['warnings'] === []);
tp_check('门禁决策建议与工作流分解', $freshGate['decision_hint'] === 'recycle'
    && count($freshGate['by_workstream']) === 4);
$freshByWs = [];
foreach ($freshGate['by_workstream'] as $row) {
    $freshByWs[$row['workstream']] = $row;
}
tp_check('by_workstream 阈值与就绪标记', $freshByWs['commercial']['required'] === 2
    && $freshByWs['commercial']['score'] === 0
    && $freshByWs['commercial']['threshold'] === 80
    && $freshByWs['commercial']['ready'] === false
    && $freshByWs['supply_chain']['score'] === 100
    && $freshByWs['supply_chain']['ready'] === true);
tp_check('门禁阶段标签', $freshGate['stage'] === 'strategy' && $freshGate['label'] === '战略与组合');
tp_check('未知程序门禁拒绝', tp_throws(static fn (): array => $genericEngine->gateReadiness('404', 'strategy'), InvalidArgumentException::class, '程序不存在'));
tp_check('非法阶段门禁拒绝', tp_throws(static fn (): array => $genericEngine->gateReadiness('1', 'xxx'), InvalidArgumentException::class, '非法阶段'));
tp_check('无阶段记录门禁拒绝', tp_throws(static fn (): array => ln_engine(ln_build('ibm', '1'))->gateReadiness('1', 'evt'), InvalidArgumentException::class, '阶段记录不存在'));

$readyEngine = ln_engine(ln_build('generic-global', '1', ln_ready_opts('generic-global')), $now);
$readyGate = $readyEngine->gateReadiness('1', 'strategy');
tp_check('满足必需检查后首阶段门禁就绪', $readyGate['ready'] === true
    && $readyGate['score'] === 100
    && $readyGate['blockers'] === []
    && $readyGate['required'] === 4
    && $readyGate['verified'] === 4
    && $readyGate['decision_hint'] === 'go');
$waivedOptions = ln_ready_opts('generic-global', 'strategy', [
    'check_status' => ['strategy|STR-BIZ' => 'waived'],
    'check_note' => ['strategy|STR-BIZ' => '客户同意豁免'],
]);
$waivedGate = ln_engine(ln_build('generic-global', '1', $waivedOptions), $now)->gateReadiness('1', 'strategy');
tp_check('必需检查豁免计入 warning', $waivedGate['ready'] === true
    && $waivedGate['waived'] === 1
    && count($waivedGate['warnings']) === 1
    && $waivedGate['score'] === 95
    && $waivedGate['decision_hint'] === 'go');
$partialOptions = ln_ready_opts('generic-global', 'strategy', [
    'check_status' => ['strategy|STR-BIZ' => 'in_progress'],
]);
$partialGate = ln_engine(ln_build('generic-global', '1', $partialOptions), $now)->gateReadiness('1', 'strategy');
tp_check('必需检查未完成 + 工作流阈值双阻断', $partialGate['ready'] === false
    && count($partialGate['blockers']) === 2
    && str_contains(implode('|', $partialGate['blockers']), '低于阈值 80')
    && $partialGate['score'] === 80
    && $partialGate['decision_hint'] === 'hold');
$rfiOptions = ['check_status' => [], 'check_evidence' => []];
foreach (LaptopNpiTemplates::checksFor('generic-global', 'rfi') as $definition) {
    if (empty($definition['required'])) {
        continue;
    }
    $rfiOptions['check_status']['rfi|' . $definition['code']] = 'verified';
    $rfiOptions['check_evidence']['rfi|' . $definition['code']] = '证据';
}
$prevBlockedGate = ln_engine(ln_build('generic-global', '1', $rfiOptions), $now)->gateReadiness('1', 'rfi');
tp_check('前序阶段未通过阻断', $prevBlockedGate['ready'] === false
    && count($prevBlockedGate['blockers']) === 1
    && str_contains($prevBlockedGate['blockers'][0], '前序阶段')
    && $prevBlockedGate['score'] === 90);
$criticalRiskSnapshot = ln_build('generic-global', '1', ln_merge($readyOptions = ln_ready_opts('generic-global'), [
    'risks' => [[
        'id' => 'RK-CRIT', 'stage_code' => 'strategy', 'workstream' => 'quality',
        'title' => '严重供应风险', 'severity' => 'critical', 'status' => 'open',
    ]],
]));
$criticalRiskEngine = ln_engine($criticalRiskSnapshot, $now);
$criticalRiskGate = $criticalRiskEngine->gateReadiness('1', 'strategy');
tp_check('open critical 风险阻断门禁', $criticalRiskGate['ready'] === false
    && count($criticalRiskGate['blockers']) === 1
    && str_contains($criticalRiskGate['blockers'][0], '严重风险')
    && $criticalRiskGate['score'] === 90);
$criticalClosedEngine = $criticalRiskEngine->withRiskStatus('1', 'RK-CRIT', 'closed', '已关闭', 'PM');
tp_check('关闭 critical 风险后门禁解除', $criticalClosedEngine->gateReadiness('1', 'strategy')['ready'] === true
    && $criticalClosedEngine->gateReadiness('1', 'strategy')['score'] === 100);
$highRiskGate = ln_engine(ln_build('generic-global', '1', ln_merge(ln_ready_opts('generic-global'), [
    'risks' => [['id' => 'RK-HIGH', 'stage_code' => 'strategy', 'workstream' => 'quality', 'title' => '高风险', 'severity' => 'high', 'status' => 'open']],
])), $now)->gateReadiness('1', 'strategy');
tp_check('high 风险不阻断门禁', $highRiskGate['ready'] === true && $highRiskGate['score'] === 100);
$strictLenovo = ln_engine(ln_build('lenovo', '1', ln_ready_opts('lenovo')), $now);
tp_check('严格画像阈值 90', $strictLenovo->program('1')['threshold'] === 90
    && (static function (array $gate): bool {
        foreach ($gate['by_workstream'] as $row) {
            if ($row['workstream'] === 'commercial') {
                return $row['threshold'] === 90;
            }
        }
        return false;
    })($strictLenovo->gateReadiness('1', 'strategy')));

// 阈值 70/80/90 区分：自定义扩展检查项
$extraChecks = [];
for ($i = 1; $i <= 5; $i++) {
    $extraChecks[] = [
        'id' => 'CK-X' . $i,
        'stage_code' => 'strategy',
        'workstream' => 'commercial',
        'check_code' => 'X-' . $i,
        'name' => '扩展检查 ' . $i,
        'is_required' => true,
    ];
}
$thresholdBase = ln_ready_opts('generic-global', 'strategy', [
    'extra_checks' => $extraChecks,
    'check_status' => [
        'strategy|X-1' => 'verified',
        'strategy|X-2' => 'verified',
        'strategy|X-3' => 'verified',
    ],
    'check_evidence' => [
        'strategy|X-1' => '证据', 'strategy|X-2' => '证据', 'strategy|X-3' => '证据',
    ],
]);
$threshold70 = ln_engine(ln_build('generic-global', '1', ln_merge($thresholdBase, ['program' => ['gate_strictness' => 1]])), $now)
    ->gateReadiness('1', 'strategy');
$threshold80 = ln_engine(ln_build('generic-global', '1', ln_merge($thresholdBase, ['program' => ['gate_strictness' => 2]])), $now)
    ->gateReadiness('1', 'strategy');
$threshold90 = ln_engine(ln_build('generic-global', '1', ln_merge($thresholdBase, ['program' => ['gate_strictness' => 3]])), $now)
    ->gateReadiness('1', 'strategy');
tp_check('阈值 70 时 71% 工作流不阻断', !str_contains(implode('|', $threshold70['blockers']), '低于阈值')
    && (static function (array $gate): int {
        foreach ($gate['by_workstream'] as $row) {
            if ($row['workstream'] === 'commercial') {
                return (int) $row['score'];
            }
        }
        return -1;
    })($threshold70) === 71);
tp_check('阈值 80 时 71% 工作流阻断', str_contains(implode('|', $threshold80['blockers']), '低于阈值 80'));
tp_check('阈值 90 时 71% 工作流阻断', str_contains(implode('|', $threshold90['blockers']), '低于阈值 90'));
$extraFour = [];
for ($i = 1; $i <= 4; $i++) {
    $extraFour[] = [
        'id' => 'CK-Y' . $i,
        'stage_code' => 'strategy',
        'workstream' => 'commercial',
        'check_code' => 'Y-' . $i,
        'name' => '扩展检查 Y' . $i,
        'is_required' => true,
    ];
}
$thresholdBase83 = ln_ready_opts('generic-global', 'strategy', [
    'extra_checks' => $extraFour,
    'check_status' => [
        'strategy|Y-1' => 'verified', 'strategy|Y-2' => 'verified', 'strategy|Y-3' => 'verified',
        'strategy|Y-4' => 'in_progress',
    ],
    'check_evidence' => [
        'strategy|Y-1' => '证据', 'strategy|Y-2' => '证据', 'strategy|Y-3' => '证据',
    ],
]);
$threshold83strict = ln_engine(ln_build('generic-global', '1', ln_merge($thresholdBase83, ['program' => ['gate_strictness' => 3]])), $now)
    ->gateReadiness('1', 'strategy');
tp_check('阈值 90 时 83% 工作流阻断且保留必需检查阻断', count($threshold83strict['blockers']) === 2
    && str_contains(implode('|', $threshold83strict['blockers']), '低于阈值 90')
    && $threshold83strict['score'] === 80);
$clampRisks = [];
for ($i = 1; $i <= 5; $i++) {
    $clampRisks[] = [
        'id' => 'RK-CLAMP-' . $i,
        'stage_code' => 'strategy',
        'workstream' => 'quality',
        'title' => '严重风险 ' . $i,
        'severity' => 'critical',
        'status' => 'open',
    ];
}
$clampGate = ln_engine(ln_build('generic-global', '1', ['risks' => $clampRisks]), $now)
    ->gateReadiness('1', 'strategy');
tp_check('门禁分数夹取 0..100', $clampGate['score'] === 0
    && count($clampGate['blockers']) === 12
    && $clampGate['ready'] === false);

// ④ workstreamReadiness ------------------------------------------------------
echo '④ 七工作流就绪度 workstreamReadiness' . PHP_EOL;
$workstreamRows = $genericEngine->workstreamReadiness('1');
tp_check('七工作流就绪度结构', count($workstreamRows) === 7
    && array_column($workstreamRows, 'workstream') === array_keys(LaptopNpiTemplates::WORKSTREAMS)
    && isset($workstreamRows[0]['checks'], $workstreamRows[0]['tasks'], $workstreamRows[0]['risks'])
    && $workstreamRows[0]['owner'] === 'rd_lead'
    && $workstreamRows[0]['owner_label'] === '研发负责人');
$wsByCode = [];
foreach ($workstreamRows as $row) {
    $wsByCode[$row['workstream']] = $row;
}
tp_check('工作流检查项统计', $wsByCode['supply_chain']['checks']['required'] === count(array_filter(
    $genericEngine->checks('1', null, 'supply_chain'),
    static fn (array $row): bool => $row['is_required']
))
    && $wsByCode['supply_chain']['checks']['verified'] === 0
    && $wsByCode['supply_chain']['score'] === 0
    && $wsByCode['supply_chain']['ready'] === false);
$stageWorkstreamRows = $genericEngine->workstreamReadiness('1', 'strategy');
$stageWs = [];
foreach ($stageWorkstreamRows as $row) {
    $stageWs[$row['workstream']] = $row;
}
tp_check('阶段过滤后工作流统计', count($stageWorkstreamRows) === 7
    && $stageWs['commercial']['checks']['total'] === 2
    && $stageWs['commercial']['checks']['required'] === 2
    && $stageWs['commercial']['tasks']['total'] === 1
    && $stageWs['product_design']['checks']['total'] === 1
    && $stageWs['quality']['checks']['total'] === 0
    && $stageWs['quality']['score'] === 100);
tp_check('非法阶段工作流就绪拒绝', tp_throws(static fn (): array => $genericEngine->workstreamReadiness('1', 'xxx'), InvalidArgumentException::class, '非法阶段'));
tp_check('未知程序工作流就绪拒绝', tp_throws(static fn (): array => $genericEngine->workstreamReadiness('404'), InvalidArgumentException::class, '程序不存在'));

// ⑤ guidance ----------------------------------------------------------------
echo '⑤ 指导面板 guidance' . PHP_EOL;
$guidance = $genericEngine->guidance('1');
tp_check('指导面板结构完整', isset($guidance['next_actions'], $guidance['blockers'], $guidance['risks'],
    $guidance['overdue_tasks'], $guidance['compliance_gaps'], $guidance['recommended_decision'], $guidance['owner_focus']));
tp_check('指导面板阻断与建议', $guidance['blockers'] !== []
    && $guidance['recommended_decision'] === 'recycle'
    && $guidance['next_actions'] !== []
    && is_string($guidance['next_actions'][0]));
$expectedOverdue = 0;
foreach ($genericSnapshot['tasks'] as $taskRow) {
    if (!in_array($taskRow['status'], ['done', 'cancelled'], true)
        && $taskRow['due_date'] !== null
        && strtotime($taskRow['due_date'] . ' 23:59:59') < strtotime($now)) {
        $expectedOverdue++;
    }
}
tp_check('逾期任务识别', count($guidance['overdue_tasks']) === min(10, $expectedOverdue) && $expectedOverdue > 0);
tp_check('合规缺口按市场展开（21 项 blocking）', count($guidance['compliance_gaps']) === 21
    && $guidance['compliance_gaps'][0]['market'] === 'CN'
    && $guidance['compliance_gaps'][0]['code'] === 'CCC'
    && $guidance['compliance_gaps'][0]['name'] !== '');
$ownerFocus = $guidance['owner_focus'];
$ownerFocusSorted = true;
for ($i = 1; $i < count($ownerFocus); $i++) {
    if ($ownerFocus[$i - 1]['score'] > $ownerFocus[$i]['score']) {
        $ownerFocusSorted = false;
    }
}
tp_check('owner_focus 按就绪分升序且含 owner', $ownerFocus !== [] && $ownerFocusSorted
    && isset($ownerFocus[0]['workstream'], $ownerFocus[0]['owner'], $ownerFocus[0]['score'], $ownerFocus[0]['threshold']));
$readyGuidance = $readyEngine->guidance('1');
tp_check('就绪程序指导建议 go', $readyGuidance['blockers'] === []
    && $readyGuidance['recommended_decision'] === 'go');
$complianceEngine = $readyEngine;
foreach ($complianceEngine->checks('1', null, 'compliance') as $complianceCheck) {
    if ($complianceCheck['status'] !== 'verified') {
        $complianceEngine = $complianceEngine->withCheckStatus('1', $complianceCheck['id'], 'verified', 'CA', '认证 PASS');
    }
}
tp_check('合规检查全部通过后缺口清零', $complianceEngine->guidance('1')['compliance_gaps'] === []
    && count($complianceEngine->checks('1', null, 'compliance')) === 9);

// ⑥ kpis ---------------------------------------------------------------------
echo '⑥ 组合 KPI kpis' . PHP_EOL;
$kpis = $genericEngine->kpis();
tp_check('KPI 程序/门禁计数', $kpis['programs'] === 1
    && $kpis['gates_ready'] === 0
    && $kpis['gates_blocked'] === 1);
tp_check('KPI 检查项计数', $kpis['checks_total'] === 67
    && $kpis['verified'] === 0
    && $kpis['checks_waived'] === 0
    && $kpis['by_workstream']['product_design']['total'] === count(array_filter(
        $genericSnapshot['checks'],
        static fn (array $row): bool => $row['workstream'] === 'product_design'
    )));
tp_check('KPI 任务与风险计数', $kpis['tasks_total'] === 29
    && $kpis['tasks_open'] === 29
    && $kpis['overdue'] === $expectedOverdue
    && $kpis['risks'] === 0
    && $kpis['compliance_gaps'] === 21);
tp_check('KPI 阶段/画像分布', $kpis['by_stage']['strategy'] === 1
    && $kpis['by_stage']['evt'] === 0
    && $kpis['by_profile']['generic-global'] === 1
    && $kpis['by_profile']['lenovo'] === 0);
$twoProgramSnapshot = ln_merge_snapshots(ln_build('generic-global', '1'), ln_build('lenovo', '2'));
$twoProgramEngine = ln_engine($twoProgramSnapshot, $now);
tp_check('多程序 KPI 与画像过滤', $twoProgramEngine->kpis()['programs'] === 2
    && $twoProgramEngine->kpis()['by_profile']['lenovo'] === 1
    && $twoProgramEngine->kpis('lenovo')['programs'] === 1
    && $twoProgramEngine->kpis('lenovo')['gates_blocked'] === 1);
tp_check('非法画像 KPI 拒绝', tp_throws(static fn (): array => $twoProgramEngine->kpis('nokia'), InvalidArgumentException::class, '公司画像不存在'));
$readyKpis = $readyEngine->kpis();
tp_check('就绪程序 KPI', $readyKpis['gates_ready'] === 1
    && $readyKpis['gates_blocked'] === 0
    && $readyKpis['verified'] === 4);
$evtSnapshot = ln_build('generic-global', '1', ['program' => ['current_stage' => 'evt'], 'stage_status' => ['evt' => 'in_progress']]);
tp_check('KPI 阶段漏斗按 canonical 归类', ln_engine($evtSnapshot, $now)->kpis()['by_stage']['evt'] === 1);

// ⑦ 阶段提交 / 门禁决策 --------------------------------------------------------
echo '⑦ 阶段提交与门禁决策（不可变）' . PHP_EOL;
$submitted = $genericEngine->withStageSubmit('1', 'strategy', '张工');
tp_check('提交当前阶段进入 gate_review', $submitted->stage('1', 'strategy')['status'] === 'gate_review'
    && $genericEngine->stage('1', 'strategy')['status'] === 'in_progress'
    && $submitted->stage('1', 'strategy')['actual_start'] === $now);
tp_check('提交事件记录', count($submitted->timeline('1')) === 1
    && $submitted->timeline('1')[0]['entity_type'] === 'stage'
    && $submitted->timeline('1')[0]['entity_id'] === 'strategy'
    && $submitted->timeline('1')[0]['action'] === 'submitted'
    && $submitted->timeline('1')[0]['actor'] === '张工'
    && $submitted->timeline('1')[0]['created_at'] === $now);
tp_check('重复提交拒绝', tp_throws(static fn (): LaptopNpiEngine => $submitted->withStageSubmit('1', 'strategy'), InvalidArgumentException::class, '状态迁移非法'));
tp_check('提交非当前阶段拒绝', tp_throws(static fn (): LaptopNpiEngine => $genericEngine->withStageSubmit('1', 'rfi'), InvalidArgumentException::class, '只允许提交当前阶段'));
tp_check('非法阶段提交拒绝', tp_throws(static fn (): LaptopNpiEngine => $genericEngine->withStageSubmit('1', 'xxx'), InvalidArgumentException::class, '非法阶段'));
$closedSnapshot = ln_build('generic-global', '1', ['program' => ['status' => 'closed']]);
tp_check('已关闭程序提交拒绝', tp_throws(static fn (): LaptopNpiEngine => ln_engine($closedSnapshot)->withStageSubmit('1', 'strategy'), InvalidArgumentException::class, '程序已关闭'));
tp_check('未提交阶段不可决策', tp_throws(static fn (): LaptopNpiEngine => $genericEngine->withGateDecision('1', 'strategy', 'go', '评审组'), InvalidArgumentException::class, '状态迁移非法'));
tp_check('门禁未就绪禁止批准', tp_throws(static fn (): LaptopNpiEngine => $submitted->withGateDecision('1', 'strategy', 'go', '评审组'), InvalidArgumentException::class, '门禁未就绪'));
tp_check('非法决策值拒绝', tp_throws(static fn (): LaptopNpiEngine => $readyEngine->withStageSubmit('1', 'strategy')->withGateDecision('1', 'strategy', 'maybe', '评审组'), InvalidArgumentException::class, '非法门禁决策'));
$readySubmitted = $readyEngine->withStageSubmit('1', 'strategy', '张工');
$approved = $readySubmitted->withGateDecision('1', 'strategy', 'go', '评审组', '门禁通过', '评审纪要.pdf');
tp_check('GO 批准推进到下一阶段', $approved->stage('1', 'strategy')['status'] === 'approved'
    && $approved->program('1')['current_stage'] === 'rfi'
    && $approved->stage('1', 'strategy')['gate_decision'] === 'go'
    && $approved->stage('1', 'strategy')['gate_reviewer'] === '评审组'
    && $approved->stage('1', 'strategy')['decided_at'] === $now
    && $readySubmitted->program('1')['current_stage'] === 'strategy');
tp_check('批准后下一阶段自动进入 in_progress', $approved->stage('1', 'rfi')['status'] === 'in_progress'
    && $approved->stage('1', 'rfi')['actual_start'] === $now);
tp_check('决策日志追加', count($approved->decisions('1')) === 1
    && $approved->decisions('1')[0]['decision'] === 'go'
    && $approved->decisions('1')[0]['reviewer'] === '评审组'
    && $approved->decisions('1')[0]['rationale'] === '门禁通过'
    && $approved->decisions('1')[0]['evidence'] === '评审纪要.pdf'
    && $approved->decisions('1')[0]['decided_at'] === $now);
tp_check('决策事件记录', $approved->timeline('1')[0]['entity_type'] === 'decision'
    && $approved->timeline('1')[0]['action'] === 'go'
    && $approved->timeline('1')[0]['actor'] === '评审组'
    && $approved->timeline('1')[0]['created_at'] === $now);
$readySubmitted2 = $readyEngine->withStageSubmit('1', 'strategy');
$held = $readySubmitted2->withGateDecision('1', 'strategy', 'hold', '评审组', '资料待补充');
tp_check('HOLD 驳回保持当前阶段', $held->stage('1', 'strategy')['status'] === 'rejected'
    && $held->program('1')['current_stage'] === 'strategy'
    && $held->decisions('1')[0]['decision'] === 'hold');
$resubmitted = $held->withStageSubmit('1', 'strategy', '张工');
tp_check('驳回后可重新提交', $resubmitted->stage('1', 'strategy')['status'] === 'gate_review');
$approvedAfterRetry = $resubmitted->withGateDecision('1', 'strategy', 'go', '评审组');
tp_check('重提后可批准推进', $approvedAfterRetry->stage('1', 'strategy')['status'] === 'approved'
    && $approvedAfterRetry->program('1')['current_stage'] === 'rfi');
$killed = $readyEngine->withStageSubmit('1', 'strategy')->withGateDecision('1', 'strategy', 'kill', '评审组', '终止');
$recycled = $readyEngine->withStageSubmit('1', 'strategy')->withGateDecision('1', 'strategy', 'recycle', '评审组', '回收重做');
tp_check('KILL/RECYCLE 映射 rejected 并记录', $killed->stage('1', 'strategy')['status'] === 'rejected'
    && $killed->decisions('1')[0]['decision'] === 'kill'
    && $recycled->stage('1', 'strategy')['status'] === 'rejected'
    && $recycled->decisions('1')[0]['decision'] === 'recycle');
$aliasApproved = $readyEngine->withStageSubmit('1', 'strategy')->withGateDecision('1', 'strategy', 'approved', '评审组');
$aliasRejected = $readyEngine->withStageSubmit('1', 'strategy')->withGateDecision('1', 'strategy', 'rejected', '评审组', '拒绝原因');
tp_check('approved/rejected 别名归一化', $aliasApproved->decisions('1')[0]['decision'] === 'go'
    && $aliasRejected->decisions('1')[0]['decision'] === 'hold'
    && $aliasApproved->stage('1', 'strategy')['status'] === 'approved'
    && $aliasRejected->stage('1', 'strategy')['status'] === 'rejected');

// 完整生命周期推进到 EOL 关闭
$lifecycleEngine = $genericEngine;
$checkUpdateCount = 0;
foreach (LaptopNpiTemplates::stagesForProfile('generic-global') as $stageCode) {
    foreach ($lifecycleEngine->checks('1', $stageCode) as $check) {
        if ($check['is_required'] && !in_array($check['status'], ['verified', 'waived'], true)) {
            $lifecycleEngine = $lifecycleEngine->withCheckStatus('1', $check['id'], 'verified', 'QA', '证据-' . $check['check_code']);
            $checkUpdateCount++;
        }
    }
    $lifecycleEngine = $lifecycleEngine->withStageSubmit('1', $stageCode, 'PM');
    $lifecycleEngine = $lifecycleEngine->withGateDecision('1', $stageCode, 'go', '评审组');
}
tp_check('12 阶段全链路推进到 EOL 关闭', $lifecycleEngine->program('1')['status'] === 'closed'
    && $lifecycleEngine->program('1')['current_stage'] === 'eol'
    && $lifecycleEngine->stage('1', 'eol')['status'] === 'approved'
    && $lifecycleEngine->stage('1', 'strategy')['status'] === 'approved');
tp_check('全链路决策 12 条且事件截断 50', count($lifecycleEngine->decisions('1')) === 12
    && count($lifecycleEngine->timeline('1')) === 50
    && $checkUpdateCount === 62);
tp_check('关闭后不可再提交/决策', tp_throws(static fn (): LaptopNpiEngine => $lifecycleEngine->withStageSubmit('1', 'eol'), InvalidArgumentException::class, '程序已关闭')
    && tp_throws(static fn (): LaptopNpiEngine => $lifecycleEngine->withGateDecision('1', 'eol', 'go', '评审组'), InvalidArgumentException::class, '程序已关闭'));
$ibmEngine = ln_engine(ln_build('ibm', '1'), $now);
foreach (LaptopNpiTemplates::stagesForProfile('ibm') as $stageCode) {
    foreach ($ibmEngine->checks('1', $stageCode) as $check) {
        if (!in_array($check['status'], ['verified', 'waived'], true)) {
            $ibmEngine = $ibmEngine->withCheckStatus('1', $check['id'], 'verified', 'QA', '证据-' . $check['check_code']);
        }
    }
    $ibmEngine = $ibmEngine->withStageSubmit('1', $stageCode, 'PM')
        ->withGateDecision('1', $stageCode, 'go', '评审组');
}
tp_check('IPD 生命周期末阶段通过后不关闭（仅 EOL 关闭）', $ibmEngine->program('1')['status'] === 'active'
    && $ibmEngine->program('1')['current_stage'] === 'sustain'
    && $ibmEngine->stage('1', 'sustain')['status'] === 'approved'
    && count($ibmEngine->decisions('1')) === 6);

// ⑧ 检查项 / 任务 / 风险更新 ---------------------------------------------------
echo '⑧ 检查项 / 任务 / 风险更新（证据校验）' . PHP_EOL;
$firstCheck = $genericEngine->checks('1', 'strategy')[0];
$checkUpdated = $genericEngine->withCheckStatus('1', $firstCheck['id'], 'verified', 'QA', 'MA-报告.pdf', '复测通过');
tp_check('检查项验证成功且原实例不变', $checkUpdated->checks('1', 'strategy')[0]['status'] === 'verified'
    && $genericEngine->checks('1', 'strategy')[0]['status'] === 'not_started'
    && $checkUpdated->checks('1', 'strategy')[0]['owner'] === 'QA'
    && $checkUpdated->checks('1', 'strategy')[0]['evidence'] === 'MA-报告.pdf'
    && $checkUpdated->checks('1', 'strategy')[0]['verified_at'] === $now);
tp_check('检查项更新事件', $checkUpdated->timeline('1')[0]['entity_type'] === 'check'
    && $checkUpdated->timeline('1')[0]['entity_id'] === $firstCheck['id']
    && $checkUpdated->timeline('1')[0]['action'] === 'verified'
    && $checkUpdated->timeline('1')[0]['actor'] === 'QA');
tp_check('verified 缺少证据拒绝', tp_throws(static fn (): LaptopNpiEngine => $genericEngine->withCheckStatus('1', $firstCheck['id'], 'verified', 'QA'), InvalidArgumentException::class, '证据'));
tp_check('waived 缺少说明拒绝', tp_throws(static fn (): LaptopNpiEngine => $genericEngine->withCheckStatus('1', $firstCheck['id'], 'waived', 'QA'), InvalidArgumentException::class, '豁免'));
tp_check('非法检查项状态拒绝', tp_throws(static fn (): LaptopNpiEngine => $genericEngine->withCheckStatus('1', $firstCheck['id'], 'done'), InvalidArgumentException::class, '非法检查项状态'));
tp_check('未知检查项更新拒绝', tp_throws(static fn (): LaptopNpiEngine => $genericEngine->withCheckStatus('1', 'CK-404', 'in_progress'), InvalidArgumentException::class, '检查项不存在'));
$waivedCheckEngine = $readyEngine->withCheckStatus('1', 'CK-1-strategy-STR-BIZ', 'waived', 'PM', '', '客户同意豁免');
$waivedCheckGate = $waivedCheckEngine->gateReadiness('1', 'strategy');
tp_check('检查项豁免后门禁保持就绪', $waivedCheckGate['ready'] === true
    && count($waivedCheckGate['warnings']) === 1
    && $waivedCheckGate['waived'] === 1
    && $waivedCheckGate['score'] === 95);

$firstTask = $genericEngine->tasks('1', 'strategy')[0];
$taskUpdated = $genericEngine->withTaskStatus('1', $firstTask['id'], 'done', '张工', '已完成');
tp_check('任务状态更新且原实例不变', $taskUpdated->tasks('1', 'strategy')[0]['status'] === 'done'
    && $genericEngine->tasks('1', 'strategy')[0]['status'] === 'todo'
    && $taskUpdated->tasks('1', 'strategy')[0]['owner'] === '张工');
tp_check('任务更新事件', $taskUpdated->timeline('1')[0]['entity_type'] === 'task'
    && $taskUpdated->timeline('1')[0]['entity_id'] === $firstTask['id']
    && $taskUpdated->timeline('1')[0]['action'] === 'done');
tp_check('非法任务状态拒绝', tp_throws(static fn (): LaptopNpiEngine => $genericEngine->withTaskStatus('1', $firstTask['id'], 'doingg'), InvalidArgumentException::class, '非法任务状态'));
tp_check('未知任务更新拒绝', tp_throws(static fn (): LaptopNpiEngine => $genericEngine->withTaskStatus('1', 'TK-404', 'done'), InvalidArgumentException::class, '任务不存在'));
$overdueTask = null;
foreach ($genericEngine->tasks('1') as $task) {
    if ($task['due_date'] !== null && strtotime($task['due_date'] . ' 23:59:59') < strtotime($now)) {
        $overdueTask = $task;
        break;
    }
}
tp_check('完成逾期任务后 KPI 逾期下降', $overdueTask !== null
    && $genericEngine->withTaskStatus('1', $overdueTask['id'], 'done')->kpis()['overdue']
        === max(0, $genericEngine->kpis()['overdue'] - 1));

$riskUpdated = $riskEngine->withRiskStatus('1', 'RK-1-1', 'closed', '已缓解关闭', 'PM');
tp_check('风险状态更新且原实例不变', $riskUpdated->risks('1', null, 'open') === []
    && $riskUpdated->risks('1')[0]['mitigation'] === '已缓解关闭'
    && $riskEngine->risks('1', null, 'open') !== []
    && $riskUpdated->timeline('1')[0]['entity_type'] === 'risk');
tp_check('非法风险状态拒绝', tp_throws(static fn (): LaptopNpiEngine => $riskEngine->withRiskStatus('1', 'RK-1-1', 'done'), InvalidArgumentException::class, '非法风险状态'));
tp_check('未知风险更新拒绝', tp_throws(static fn (): LaptopNpiEngine => $riskEngine->withRiskStatus('1', 'RK-404', 'closed'), InvalidArgumentException::class, '风险不存在'));

// ⑨ 构造校验 ---------------------------------------------------------------
echo '⑨ 构造校验（引用/枚举/重复 id/日期）' . PHP_EOL;
tp_check('重复程序 id 拒绝', tp_throws(static fn (): LaptopNpiEngine => ln_engine(ln_merge_snapshots(ln_build('generic-global', '1'), ln_build('lenovo', '1'))), InvalidArgumentException::class, '重复'));
tp_check('重复程序编号拒绝', tp_throws(static fn (): LaptopNpiEngine => ln_engine(ln_merge_snapshots(
    ln_build('generic-global', '1'),
    ln_build('lenovo', '2', ['program' => ['program_no' => 'NPI-TEST-1']])
)), InvalidArgumentException::class, '程序编号重复'));
tp_check('非法公司画像拒绝', tp_throws(static fn (): LaptopNpiEngine => ln_engine(ln_patch_row(ln_build('generic-global'), 'programs', 0, ['base_profile' => 'nokia'])), InvalidArgumentException::class, '公司画像非法'));
tp_check('非法生命周期拒绝', tp_throws(static fn (): LaptopNpiEngine => ln_engine(ln_patch_row(ln_build('generic-global'), 'programs', 0, ['lifecycle_model' => 'agile'])), InvalidArgumentException::class, '生命周期模型非法'));
tp_check('非法当前阶段拒绝', tp_throws(static fn (): LaptopNpiEngine => ln_engine(ln_patch_row(ln_build('generic-global'), 'programs', 0, ['current_stage' => 'xxx'])), InvalidArgumentException::class, '当前阶段非法'));
tp_check('非法程序状态拒绝', tp_throws(static fn (): LaptopNpiEngine => ln_engine(ln_patch_row(ln_build('generic-global'), 'programs', 0, ['status' => 'running'])), InvalidArgumentException::class, '状态非法'));
tp_check('非法市场拒绝', tp_throws(static fn (): LaptopNpiEngine => ln_engine(ln_patch_row(ln_build('generic-global'), 'programs', 0, ['markets' => ['CN', 'ZZ']])), InvalidArgumentException::class, '市场非法'));
tp_check('上市日期早于开始日期拒绝', tp_throws(static fn (): LaptopNpiEngine => ln_engine(ln_patch_row(ln_build('generic-global'), 'programs', 0, ['target_launch' => '2025-01-01'])), InvalidArgumentException::class, '不得早于'));
tp_check('负预算拒绝', tp_throws(static fn (): LaptopNpiEngine => ln_engine(ln_patch_row(ln_build('generic-global'), 'programs', 0, ['budget_cents' => -1])), InvalidArgumentException::class, '非负'));
tp_check('非法门禁严格度拒绝', tp_throws(static fn (): LaptopNpiEngine => ln_engine(ln_patch_row(ln_build('generic-global'), 'programs', 0, ['gate_strictness' => 5])), InvalidArgumentException::class, '严格度非法'));
tp_check('非法阶段代码拒绝', tp_throws(static fn (): LaptopNpiEngine => ln_engine(ln_patch_row(ln_build('generic-global'), 'stages', 0, ['stage_code' => 'xxx'])), InvalidArgumentException::class, '非法阶段'));
tp_check('重复阶段记录拒绝', tp_throws(static fn (): LaptopNpiEngine => ln_engine(ln_append_row(ln_build('generic-global'), 'stages', ln_build('generic-global')['stages'][0])), InvalidArgumentException::class, '阶段记录重复'));
tp_check('阶段引用不存在程序拒绝', tp_throws(static fn (): LaptopNpiEngine => ln_engine(ln_patch_row(ln_build('generic-global'), 'stages', 0, ['program_id' => '404'])), InvalidArgumentException::class, '程序不存在'));
tp_check('阶段不属于生命周期拒绝', tp_throws(static fn (): LaptopNpiEngine => ln_engine(ln_append_row(ln_build('generic-global'), 'stages', [
    'id' => 'STG-X', 'program_id' => '1', 'stage_code' => 'develop', 'seq' => 99, 'status' => 'not_started',
])), InvalidArgumentException::class, '不属于该程序生命周期'));
tp_check('非法阶段状态拒绝', tp_throws(static fn (): LaptopNpiEngine => ln_engine(ln_patch_row(ln_build('generic-global'), 'stages', 0, ['status' => 'done'])), InvalidArgumentException::class, '状态非法'));
tp_check('非法工作流检查项拒绝', tp_throws(static fn (): LaptopNpiEngine => ln_engine(ln_patch_row(ln_build('generic-global'), 'checks', 0, ['workstream' => 'sales'])), InvalidArgumentException::class, '非法工作流'));
tp_check('非法检查项状态拒绝', tp_throws(static fn (): LaptopNpiEngine => ln_engine(ln_patch_row(ln_build('generic-global'), 'checks', 0, ['status' => 'done'])), InvalidArgumentException::class, '状态非法'));
tp_check('重复检查项拒绝', tp_throws(static fn (): LaptopNpiEngine => ln_engine(ln_append_row(
    ln_build('generic-global'),
    'checks',
    ln_build('generic-global')['checks'][0]
)), InvalidArgumentException::class, '重复'));
tp_check('重复检查项 id 拒绝', tp_throws(static fn (): LaptopNpiEngine => ln_engine(ln_append_row(
    ln_build('generic-global'),
    'checks',
    ln_merge(ln_build('generic-global')['checks'][1], ['id' => ln_build('generic-global')['checks'][0]['id']])
)), InvalidArgumentException::class, '检查项 id 重复'));
tp_check('非法任务优先级拒绝', tp_throws(static fn (): LaptopNpiEngine => ln_engine(ln_patch_row(ln_build('generic-global'), 'tasks', 0, ['priority' => 'urgent'])), InvalidArgumentException::class, '优先级非法'));
tp_check('非法任务状态构造拒绝', tp_throws(static fn (): LaptopNpiEngine => ln_engine(ln_patch_row(ln_build('generic-global'), 'tasks', 0, ['status' => 'finished'])), InvalidArgumentException::class, '状态非法'));
tp_check('非法风险等级拒绝', tp_throws(static fn (): LaptopNpiEngine => ln_engine(ln_build('generic-global', '1', ['risks' => [['severity' => 'urgent']]])), InvalidArgumentException::class, '等级非法'));
tp_check('非法风险状态拒绝', tp_throws(static fn (): LaptopNpiEngine => ln_engine(ln_build('generic-global', '1', ['risks' => [['status' => 'done']]])), InvalidArgumentException::class, '状态非法'));
tp_check('非法风险类型拒绝', tp_throws(static fn (): LaptopNpiEngine => ln_engine(ln_build('generic-global', '1', ['risks' => [['kind' => 'incident']]])), InvalidArgumentException::class, '类型非法'));
tp_check('非法决策值构造拒绝', tp_throws(static fn (): LaptopNpiEngine => ln_engine(ln_build('generic-global', '1', ['decisions' => [['decision' => 'approve']]])), InvalidArgumentException::class, '非法门禁决策'));
tp_check('重复事件 id 拒绝', tp_throws(static fn (): LaptopNpiEngine => ln_engine(ln_build('generic-global', '1', ['events' => [
    ['id' => 'E1', 'entity_type' => 'program', 'entity_id' => '1', 'action' => 'created', 'message' => '创建'],
    ['id' => 'E1', 'entity_type' => 'program', 'entity_id' => '1', 'action' => 'created', 'message' => '重复'],
]])), InvalidArgumentException::class, '事件 id 重复'));
tp_check('非法事件实体类型拒绝', tp_throws(static fn (): LaptopNpiEngine => ln_engine(ln_build('generic-global', '1', ['events' => [
    ['id' => 'E1', 'entity_type' => 'gate', 'entity_id' => '1', 'action' => 'created', 'message' => '创建'],
]])), InvalidArgumentException::class, '实体类型非法'));
tp_check('事件引用不存在程序拒绝', tp_throws(static fn (): LaptopNpiEngine => ln_engine(ln_build('generic-global', '1', ['events' => [
    ['id' => 'E1', 'program_id' => '404', 'entity_type' => 'program', 'entity_id' => '404', 'action' => 'created', 'message' => '创建'],
]])), InvalidArgumentException::class, '程序不存在'));
tp_check('非法日期格式拒绝', tp_throws(static fn (): LaptopNpiEngine => ln_engine(ln_patch_row(ln_build('generic-global'), 'programs', 0, ['start_date' => '2026/01/01'])), InvalidArgumentException::class, '日期格式非法'));
tp_check('非数组输入拒绝', tp_throws(static fn (): LaptopNpiEngine => new LaptopNpiEngine(['programs' => 'bad'], $now), InvalidArgumentException::class, '必须是数组'));
tp_check('非法当前时间拒绝', tp_throws(static fn (): LaptopNpiEngine => new LaptopNpiEngine($genericSnapshot, 'not-a-time'), InvalidArgumentException::class, '时间格式非法'));

// ⑩ 快照 -------------------------------------------------------------------
echo '⑩ 引擎快照 snapshot' . PHP_EOL;
$snapshot = $twoProgramEngine->snapshot();
tp_check('快照结构完整', isset($snapshot['now'], $snapshot['kpis'], $snapshot['programs'], $snapshot['gates'],
    $snapshot['overdue_tasks'], $snapshot['open_risks'])
    && $snapshot['now'] === $now
    && count($snapshot['programs']) === 2
    && count($snapshot['gates']) === 2);
tp_check('快照 KPI 与 kpis() 一致', $snapshot['kpis'] === $twoProgramEngine->kpis()
    && $snapshot['gates'][0]['ready'] === false
    && $snapshot['gates'][0]['decision_hint'] === 'recycle');
$riskSnapshotForSnap = ln_build('generic-global', '1', ['risks' => [
    ['title' => '风险 A', 'severity' => 'critical', 'status' => 'open'],
    ['title' => '风险 B', 'severity' => 'high', 'status' => 'closed'],
]]);
$snapWithRisk = ln_engine($riskSnapshotForSnap)->snapshot();
tp_check('快照风险与逾期任务', count($snapWithRisk['open_risks']) === 1
    && $snapWithRisk['open_risks'][0]['title'] === '风险 A'
    && count($snapWithRisk['overdue_tasks']) === count(array_filter(
        $riskSnapshotForSnap['tasks'],
        static fn (array $row): bool => $row['due_date'] !== null
            && strtotime($row['due_date'] . ' 23:59:59') < strtotime($now)
    )));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
