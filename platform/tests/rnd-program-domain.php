<?php
declare(strict_types=1);

/**
 * 研发程序领域引擎（企业级 v2）测试：纯数组、无 IO。
 * 用法：php material/platform/tests/rnd-program-domain.php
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
 * 按 RndIndustryTemplates 模板生成一个完整程序的演示快照（9 phase / phase×职能 / 交付物 / review）。
 *
 * @param array<string, mixed> $opts
 * @return array<string, mixed>
 */
function rp_build(string $programId, string $industry, array $opts = []): array
{
    $opts = array_merge([
        'program' => [],
        'phase_status' => [],
        'phase_planned' => [],
        'required_deliverables' => [],
        'all_deliverables' => [],
        'deliverable_status' => [],
        'deliverable_due' => [],
        'participating_disciplines' => [],
        'discipline_status' => [],
        'discipline_owner' => [],
        'review_status' => [],
        'signoffs' => [],
        'signals' => ['open_blockers' => 0, 'open_issues' => 0],
        'events' => [],
        'ready' => false,
        'seed_final_items' => false,
        'final_items' => [],
        'final_item_status' => [],
        'final_item_evidence' => [],
        'final_item_owner' => [],
        'final_item_due' => [],
        'final_item_note' => [],
    ], $opts);

    $template = RndIndustryTemplates::template($industry);
    $program = array_merge([
        'program_no' => 'RDP2-TEST-' . strtoupper($programId),
        'name' => '测试程序 ' . $programId,
        'product_type' => RndIndustryTemplates::PRODUCT_TYPES[$industry][0],
        'customer' => '测试客户',
        'pm_owner' => '项目经理',
        'status' => 'active',
        'current_phase' => 'rfi',
        'start_date' => '2026-01-01',
        'target_date' => '2027-12-31',
        'budget_cents' => 1000000,
        'spent_cents' => 100000,
        'project_id' => null,
        'description' => '测试程序',
    ], $opts['program'], [
        'id' => $programId,
        'industry' => $industry,
        'created_at' => '2026-01-01 09:00:00',
        'updated_at' => '2026-06-01 09:00:00',
    ]);

    $phases = [];
    foreach ($template['phases'] as $index => $info) {
        $phase = $info['phase'];
        $planned = array_merge(
            ['planned_start' => null, 'planned_end' => null],
            $opts['phase_planned'][$phase] ?? []
        );
        $phases[] = [
            'id' => 'PH-' . $programId . '-' . $phase,
            'program_id' => $programId,
            'phase' => $phase,
            'seq' => $index + 1,
            'status' => $opts['phase_status'][$phase] ?? ($index === 0 ? 'not_started' : 'locked'),
            'planned_start' => $planned['planned_start'],
            'planned_end' => $planned['planned_end'],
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

    $disciplines = [];
    foreach ($template['phases'] as $info) {
        $phase = $info['phase'];
        foreach ($info['disciplines'] as $discipline) {
            $key = $phase . '|' . $discipline;
            $status = 'not_started';
            if (isset($opts['participating_disciplines'][$phase])) {
                $status = $opts['participating_disciplines'][$phase];
            }
            if (isset($opts['discipline_status'][$key])) {
                $status = $opts['discipline_status'][$key];
            }
            if (($opts['ready'] ?? false) === true) {
                $status = 'approved';
            }
            $disciplines[] = [
                'id' => 'PD-' . $programId . '-' . $phase . '-' . $discipline,
                'program_id' => $programId,
                'phase' => $phase,
                'discipline' => $discipline,
                'status' => $status,
                'owner' => $opts['discipline_owner'][$key] ?? '',
                'progress' => 0,
                'note' => '',
                'updated_at' => '2026-01-01 09:00:00',
            ];
        }
    }

    $deliverables = [];
    foreach ($template['phases'] as $info) {
        $phase = $info['phase'];
        foreach ($template['deliverables'][$phase] as $index => $definition) {
            $id = 'DL-' . $programId . '-' . $phase . '-' . $index;
            $status = 'draft';
            if (isset($opts['all_deliverables'][$phase])) {
                $status = $opts['all_deliverables'][$phase];
            }
            if ($definition['required'] && isset($opts['required_deliverables'][$phase])) {
                $status = $opts['required_deliverables'][$phase];
            }
            if (isset($opts['deliverable_status'][$id])) {
                $status = $opts['deliverable_status'][$id];
            }
            if (($opts['ready'] ?? false) === true) {
                $status = 'approved';
            }
            $deliverables[] = [
                'id' => $id,
                'program_id' => $programId,
                'phase' => $phase,
                'discipline' => $definition['discipline'],
                'name' => $definition['name'],
                'doc_type' => $definition['type'],
                'is_required' => $definition['required'],
                'status' => $status,
                'owner' => '',
                'due_date' => $opts['deliverable_due'][$id] ?? null,
                'version' => '',
                'file_ref' => '',
                'note' => '',
                'created_at' => '2026-01-01 09:00:00',
                'updated_at' => '2026-01-01 09:00:00',
            ];
        }
    }

    $reviews = [];
    foreach ($template['phases'] as $info) {
        $phase = $info['phase'];
        $signoffs = array_merge(
            ['qa' => false, 'dqa' => false, 'ca' => false],
            $opts['signoffs'][$phase] ?? []
        );
        $reviews[] = [
            'id' => 'RV-' . $programId . '-' . $phase,
            'program_id' => $programId,
            'phase' => $phase,
            'status' => $opts['review_status'][$phase] ?? 'pending',
            'reviewer' => '',
            'qa_signoff' => $signoffs['qa'],
            'dqa_signoff' => $signoffs['dqa'],
            'ca_signoff' => $signoffs['ca'],
            'decision_note' => '',
            'decided_at' => null,
            'created_at' => '2026-01-01 09:00:00',
        ];
    }

    $finalItems = [];
    if (($opts['seed_final_items'] ?? false) === true) {
        foreach (RndIndustryTemplates::finalItemsFor($industry) as $definition) {
            $itemId = 'FI-' . $programId . '-' . $definition['stage'] . '-' . $definition['no'];
            $itemStatus = $opts['final_item_status'][$itemId] ?? 'not_started';
            $finalItems[] = [
                'id' => $itemId,
                'program_id' => $programId,
                'stage' => $definition['stage'],
                'item_no' => $definition['no'],
                'name' => $definition['name'],
                'item_type' => $definition['type'],
                'owner_discipline' => $definition['owner_discipline'],
                'artifact' => $definition['artifact'],
                'goal' => $definition['goal'],
                'is_block_gate' => $definition['is_block_gate'],
                'status' => $itemStatus,
                'owner' => $opts['final_item_owner'][$itemId] ?? '',
                'evidence_ref' => $opts['final_item_evidence'][$itemId]
                    ?? ($itemStatus === 'verified' ? 'seed-evidence' : ''),
                'evidence_type' => $itemStatus === 'verified' ? 'file' : '',
                'due_date' => $opts['final_item_due'][$itemId] ?? null,
                'verified_at' => $itemStatus === 'verified' ? '2026-06-01 09:00:00' : null,
                'note' => $opts['final_item_note'][$itemId]
                    ?? ($itemStatus === 'waived' ? 'seed waiver' : ''),
                'created_at' => '2026-01-01 09:00:00',
                'updated_at' => '2026-01-01 09:00:00',
            ];
        }
    }
    foreach ($opts['final_items'] as $row) {
        $finalItems[] = $row;
    }

    return [
        'programs' => [$program],
        'phases' => $phases,
        'disciplines' => $disciplines,
        'deliverables' => $deliverables,
        'reviews' => $reviews,
        'final_items' => $finalItems,
        'events' => $opts['events'],
        'signals' => [$programId => $opts['signals']],
    ];
}

/**
 * @param array<string, mixed> ...$snapshots
 * @return array<string, mixed>
 */
function rp_merge(array ...$snapshots): array
{
    $out = [
        'programs' => [],
        'phases' => [],
        'disciplines' => [],
        'deliverables' => [],
        'reviews' => [],
        'final_items' => [],
        'events' => [],
        'signals' => [],
    ];
    foreach ($snapshots as $snapshot) {
        foreach (['programs', 'phases', 'disciplines', 'deliverables', 'reviews', 'events'] as $key) {
            $out[$key] = array_merge($out[$key], $snapshot[$key]);
        }
        $out['final_items'] = array_merge($out['final_items'], $snapshot['final_items'] ?? []);
        $out['signals'] = array_merge($out['signals'], $snapshot['signals']);
    }
    return $out;
}

/**
 * @param array<string, mixed> $snapshot
 * @param array<string, mixed> $patch
 * @return array<string, mixed>
 */
function rp_patch_row(array $snapshot, string $collection, int $index, array $patch): array
{
    if (!isset($snapshot[$collection][$index])) {
        throw new RuntimeException("fixture 缺少 {$collection}[{$index}]");
    }
    $snapshot[$collection][$index] = array_merge($snapshot[$collection][$index], $patch);
    return $snapshot;
}

/**
 * @param array<string, mixed> $snapshot
 * @param array<string, mixed> $row
 * @return array<string, mixed>
 */
function rp_append_row(array $snapshot, string $collection, array $row): array
{
    $snapshot[$collection][] = $row;
    return $snapshot;
}

/**
 * @param array<string, mixed> $snapshot
 * @return list<array<string, mixed>>
 */
function rp_required_of(array $snapshot, string $programId, string $phase): array
{
    $rows = [];
    foreach ($snapshot['deliverables'] as $row) {
        if ($row['program_id'] === $programId && $row['phase'] === $phase && $row['is_required']) {
            $rows[] = $row;
        }
    }
    return $rows;
}

/** @param list<array<string, mixed>> $rows 模板行（required）或引擎行（is_required） */
function rp_sum_required(array $rows): int
{
    $count = 0;
    foreach ($rows as $row) {
        if ((bool) ($row['required'] ?? $row['is_required'] ?? false)) {
            $count++;
        }
    }
    return $count;
}

/**
 * 模板中的一条 Final Design Item 定义。
 *
 * @return array<string, mixed>
 */
function rp_final_template(string $industry, string $stage, string $name): array
{
    foreach (RndIndustryTemplates::finalItemsFor($industry) as $definition) {
        if ($definition['stage'] === $stage && $definition['name'] === $name) {
            return $definition;
        }
    }
    throw new RuntimeException("模板缺少 Final Item: {$industry}/{$stage}/{$name}");
}

/** 按 rp_build 的种子规则计算 Final Item id。 */
function rp_final_item_id(string $programId, string $industry, string $stage, string $name): string
{
    $definition = rp_final_template($industry, $stage, $name);
    return 'FI-' . $programId . '-' . $stage . '-' . $definition['no'];
}

/**
 * @param array<string, mixed> $snapshot
 * @return list<array<string, mixed>>
 */
function rp_final_items_of(array $snapshot, string $programId, ?string $stage = null): array
{
    $out = [];
    foreach ($snapshot['final_items'] ?? [] as $row) {
        if ($row['program_id'] !== $programId) {
            continue;
        }
        if ($stage !== null && $row['stage'] !== $stage) {
            continue;
        }
        $out[] = $row;
    }
    return $out;
}

/**
 * 通过合法状态机把一批 Final Item 推进到 verified。
 *
 * @param list<array<string, mixed>> $items 引擎 finalItems() 行（需含 id）
 */
function rp_verify_final_items(RndProgramEngine $engine, string $programId, array $items): RndProgramEngine
{
    foreach ($items as $item) {
        $itemId = (string) $item['id'];
        $engine = $engine->withFinalItemStatus($programId, $itemId, 'in_progress', '验证员');
        $engine = $engine->withFinalItemStatus($programId, $itemId, 'ready', '验证员');
        $engine = $engine->withFinalItemStatus($programId, $itemId, 'verified', '验证员', 'EV-' . $itemId);
    }
    return $engine;
}

$now = '2026-12-07 10:00:00';
$laptopFreshSnapshot = rp_build('1', 'laptop');
$laptopFreshEngine = new RndProgramEngine($laptopFreshSnapshot, $now);

echo '研发程序领域引擎 tests · v' . APP_VERSION . PHP_EOL;
echo '固定时间: ' . $now . ' · 模板: RndIndustryTemplates' . PHP_EOL . PHP_EOL;

// ① 模板常量与 4 行业 -------------------------------------------------------
echo '① 4 行业模板与常量引用' . PHP_EOL;
tp_check('引擎常量引用行业模板（无第二份数据）', RndProgramEngine::INDUSTRIES === RndIndustryTemplates::INDUSTRIES
    && RndProgramEngine::PRODUCT_TYPES === RndIndustryTemplates::PRODUCT_TYPES
    && RndProgramEngine::PHASES === RndIndustryTemplates::PHASES
    && RndProgramEngine::PHASE_LABELS === RndIndustryTemplates::PHASE_LABELS
    && RndProgramEngine::DISCIPLINES === RndIndustryTemplates::DISCIPLINES
    && RndProgramEngine::PHASE_DISCIPLINES === RndIndustryTemplates::PHASE_DISCIPLINES
    && RndProgramEngine::DELIVERABLE_TYPES === RndIndustryTemplates::DELIVERABLE_TYPES);
tp_check('模板行业数量为 4、阶段数量为 9、职能数量为 16', count(RndIndustryTemplates::INDUSTRIES) === 4
    && count(RndIndustryTemplates::PHASES) === 9
    && count(RndIndustryTemplates::DISCIPLINES) === 16);

foreach (RndIndustryTemplates::INDUSTRIES as $industry => $industryLabel) {
    $template = RndIndustryTemplates::template($industry);
    $deliverableTotal = 0;
    $requiredTotal = 0;
    $phaseDisciplineTotal = 0;
    foreach (RndIndustryTemplates::PHASES as $phase) {
        $deliverableTotal += count($template['deliverables'][$phase]);
        $requiredTotal += rp_sum_required($template['deliverables'][$phase]);
        $phaseDisciplineTotal += count(RndIndustryTemplates::disciplinesFor($phase));
    }
    $fixture = rp_build('1', $industry);
    $engine = new RndProgramEngine($fixture, $now);
    $program = $engine->program('1');
    tp_check("行业 {$industryLabel} · 9 阶段 / 交付物 / 职能种子与模板一致",
        count($engine->phases('1')) === 9
        && count($engine->deliverables('1')) === $deliverableTotal
        && rp_sum_required($engine->deliverables('1')) === $requiredTotal
        && count($engine->disciplines('1')) === $phaseDisciplineTotal
        && $program['industry_label'] === $industryLabel
        && $program['product_type'] === RndIndustryTemplates::PRODUCT_TYPES[$industry][0]);
}

$automotiveAlias = (new RndProgramEngine(
    rp_build('1', 'automotive', ['program' => ['current_phase' => 'evt']]),
    $now
))->program('1');
tp_check('汽车行业阶段别名（EVT/A 样）', $automotiveAlias['current_phase_label'] === 'EVT/A 样');
$laptopReadyLabel = (new RndProgramEngine(
    rp_build('1', 'laptop', ['program' => ['current_phase' => 'evt']]),
    $now
))->program('1');
tp_check('通用阶段标签（EVT 工程验证）', $laptopReadyLabel['current_phase_label'] === 'EVT 工程验证');

// ② 读取 API ---------------------------------------------------------------
echo '② 读取 API（program/phases/matrix/deliverables/timeline）' . PHP_EOL;
$readSnapshot = rp_merge(
    rp_build('1', 'laptop'),
    rp_build('2', 'phone'),
    rp_build('3', 'automotive'),
    rp_build('4', 'appliance')
);
$readEngine = new RndProgramEngine($readSnapshot, $now);
tp_check('程序列表全量与按行业过滤', count($readEngine->programs()) === 4
    && count($readEngine->programs('phone')) === 1
    && $readEngine->programs('phone')[0]['id'] === '2');
tp_check('未知行业过滤拒绝', tp_throws(static fn (): array => $readEngine->programs('tv'), InvalidArgumentException::class, '非法行业'));
$programOne = $readEngine->program('1');
tp_check('程序读取含行业/阶段标签与健康度', $programOne['industry_label'] === '笔记本电脑'
    && $programOne['current_phase_label'] === 'RFI 需求意向'
    && isset($programOne['health']['score'], $programOne['health']['level'], $programOne['health']['reasons']));
tp_check('未知程序读取拒绝', tp_throws(static fn (): array => $readEngine->program('404'), InvalidArgumentException::class, '程序不存在'));
$phaseRows = $readEngine->phases('1');
$seqs = array_column($phaseRows, 'seq');
tp_check('阶段列表 9 条且按 seq 升序', count($phaseRows) === 9 && $seqs === [1, 2, 3, 4, 5, 6, 7, 8, 9]);
tp_check('单阶段读取', $readEngine->phase('1', 'rfi')['status'] === 'not_started');
tp_check('非法阶段代码拒绝', tp_throws(static fn (): array => $readEngine->phase('1', 'beta'), InvalidArgumentException::class, '非法阶段'));
$noPhaseSnapshot = $readSnapshot;
$noPhaseSnapshot['phases'] = array_values(array_filter(
    $noPhaseSnapshot['phases'],
    static fn (array $row): bool => $row['program_id'] !== '2'
));
$noPhaseEngine = new RndProgramEngine($noPhaseSnapshot, $now);
tp_check('缺少阶段记录时读取拒绝', tp_throws(static fn (): array => $noPhaseEngine->phase('2', 'rfi'), InvalidArgumentException::class, '阶段记录不存在'));
$disciplineTotal = 0;
foreach (RndIndustryTemplates::PHASES as $phase) {
    $disciplineTotal += count(RndIndustryTemplates::disciplinesFor($phase));
}
tp_check('职能列表按模板参与阶段生成', count($readEngine->disciplines('1')) === $disciplineTotal
    && count($readEngine->disciplines('1', 'evt')) === count(RndIndustryTemplates::disciplinesFor('evt')));
$matrix = $readEngine->matrix('1');
$matrixShape = count($matrix) === 16;
$matrixStatuses = true;
foreach (RndIndustryTemplates::DISCIPLINES as $discipline) {
    if (!isset($matrix[$discipline]) || count($matrix[$discipline]) !== 9) {
        $matrixShape = false;
        continue;
    }
    foreach ($matrix[$discipline] as $status) {
        if (!in_array($status, RndProgramEngine::DISCIPLINE_STATUSES, true)) {
            $matrixStatuses = false;
        }
    }
}
tp_check('16×9 矩阵结构完整', $matrixShape && $matrixStatuses && $matrix['bios']['rfi'] === 'na' && $matrix['pm']['rfi'] === 'not_started');
$templateTotal = 0;
$templateQaTotal = 0;
foreach (RndIndustryTemplates::PHASES as $phase) {
    foreach (RndIndustryTemplates::template('laptop')['deliverables'][$phase] as $definition) {
        $templateTotal++;
        if ($definition['discipline'] === 'qa') {
            $templateQaTotal++;
        }
    }
}
tp_check('交付物列表与过滤', count($readEngine->deliverables('1')) === $templateTotal
    && count($readEngine->deliverables('1', 'evt')) === count(RndIndustryTemplates::template('laptop')['deliverables']['evt'])
    && count($readEngine->deliverables('1', null, 'qa')) === $templateQaTotal);
$firstDeliverable = $readEngine->deliverables('1')[0];
tp_check('单交付物读取', $readEngine->deliverable('1', $firstDeliverable['id'])['name'] === $firstDeliverable['name']);
tp_check('未知交付物读取拒绝', tp_throws(static fn (): array => $readEngine->deliverable('1', 'DL404'), InvalidArgumentException::class, '交付物不存在'));
tp_check('时间线初始为空', count($readEngine->timeline()) === 0);
$readUpdated = $readEngine->withDisciplineStatus('1', 'rfi', 'pm', 'approved');
tp_check('矩阵反映职能状态且原实例不变', $readUpdated->matrix('1')['pm']['rfi'] === 'approved'
    && $readEngine->matrix('1')['pm']['rfi'] === 'not_started');
tp_check('未知程序职能/交付物读取拒绝', tp_throws(static fn (): array => $readEngine->disciplines('404'), InvalidArgumentException::class, '程序不存在')
    && tp_throws(static fn (): array => $readEngine->deliverables('404'), InvalidArgumentException::class, '程序不存在'));
$minimalEngine = new RndProgramEngine(['programs' => [['id' => 7, 'industry' => 'laptop', 'name' => '最小程序']]], $now);
tp_check('最小输入（仅程序）可读取且度量可用', count($minimalEngine->programs()) === 1
    && $minimalEngine->programs()[0]['id'] === '7'
    && $minimalEngine->metrics()['programs'] === 1
    && $minimalEngine->phases('7') === []);
$minimalGate = $minimalEngine->gateReadiness('7', 'rfi');
tp_check('缺少种子数据时门禁按模板参与职能阻断', $minimalGate['ready'] === false
    && count($minimalGate['blockers']) === count(RndIndustryTemplates::disciplinesFor('rfi'))
    && $minimalGate['label'] === 'RFI 需求意向');
$emptyEngine = new RndProgramEngine([], $now);
tp_check('空输入引擎可用', $emptyEngine->programs() === []
    && $emptyEngine->metrics()['programs'] === 0
    && $emptyEngine->dashboard()['gate_queue'] === []);

// ③ phaseProgress ----------------------------------------------------------
echo '③ 阶段进度 phaseProgress' . PHP_EOL;
$freshProgress = $laptopFreshEngine->phaseProgress('1');
tp_check('初始进度 0% 且 9 阶段待通过', $freshProgress['current'] === 'rfi'
    && $freshProgress['approved'] === []
    && count($freshProgress['pending']) === 9
    && $freshProgress['percent'] === 0
    && $freshProgress['delayed'] === false);
$advancedProgress = (new RndProgramEngine(rp_build('1', 'laptop', [
    'program' => ['current_phase' => 'ko'],
    'phase_status' => ['rfi' => 'approved', 'rfq' => 'approved'],
]), $now))->phaseProgress('1');
tp_check('两阶段通过后进度 22%', $advancedProgress['current'] === 'ko'
    && $advancedProgress['approved'] === ['rfi', 'rfq']
    && count($advancedProgress['pending']) === 7
    && $advancedProgress['percent'] === 22);
$delayedProgress = (new RndProgramEngine(rp_build('1', 'laptop', [
    'phase_planned' => ['rfi' => ['planned_end' => '2026-01-01']],
]), $now))->phaseProgress('1');
tp_check('计划结束日已过视为延期', $delayedProgress['delayed'] === true);
$approvedNoDelay = (new RndProgramEngine(rp_build('1', 'laptop', [
    'phase_status' => ['rfi' => 'approved'],
    'phase_planned' => ['rfi' => ['planned_end' => '2026-01-01']],
]), $now))->phaseProgress('1');
tp_check('已通过阶段不计延期', $approvedNoDelay['delayed'] === false);
tp_check('未知程序进度拒绝', tp_throws(static fn (): array => $laptopFreshEngine->phaseProgress('404'), InvalidArgumentException::class, '程序不存在'));

// ④ 阶段门就绪度 -----------------------------------------------------------
echo '④ 阶段门就绪度 gateReadiness' . PHP_EOL;
$templateRfi = RndIndustryTemplates::template('laptop')['deliverables']['rfi'];
$rfiRequiredCount = rp_sum_required($templateRfi);
$rfiDisciplineCount = count(RndIndustryTemplates::disciplinesFor('rfi'));
$freshGate = $laptopFreshEngine->gateReadiness('1', 'rfi');
tp_check('未满足的 RFI 门禁阻断且分数归零', $freshGate['ready'] === false
    && count($freshGate['blockers']) === $rfiRequiredCount + $rfiDisciplineCount
    && $freshGate['score'] === 0);
tp_check('门禁签核结构完整（qa/dqa/ca）', $freshGate['signoffs'] === ['qa' => false, 'dqa' => false, 'ca' => false]);

$rfiReady = new RndProgramEngine(rp_build('1', 'laptop', [
    'required_deliverables' => ['rfi' => 'approved'],
    'participating_disciplines' => ['rfi' => 'approved'],
]), $now);
$rfiGate = $rfiReady->gateReadiness('1', 'rfi');
tp_check('RFI 交付物+职能满足后门禁就绪 100 分', $rfiGate['ready'] === true && $rfiGate['score'] === 100 && $rfiGate['blockers'] === []);

$rfqGate = (new RndProgramEngine(rp_build('1', 'laptop', [
    'phase_status' => ['rfi' => 'approved'],
    'required_deliverables' => ['rfq' => 'approved'],
    'participating_disciplines' => ['rfq' => 'approved'],
]), $now))->gateReadiness('1', 'rfq');
tp_check('RFQ 以 PM 评审代替签核即可就绪', $rfqGate['ready'] === true && $rfqGate['score'] === 100);

$koMissingDqa = (new RndProgramEngine(rp_build('1', 'laptop', [
    'phase_status' => ['rfi' => 'approved', 'rfq' => 'approved'],
    'required_deliverables' => ['ko' => 'approved'],
    'participating_disciplines' => ['ko' => 'approved'],
    'signoffs' => ['ko' => ['dqa' => false]],
]), $now))->gateReadiness('1', 'ko');
tp_check('KO 缺少 DQA 签核阻断', $koMissingDqa['ready'] === false
    && count($koMissingDqa['blockers']) === 1
    && str_contains($koMissingDqa['blockers'][0], 'DQA')
    && $koMissingDqa['score'] === 90
    && $koMissingDqa['signoffs']['dqa'] === false);
$koWithDqa = (new RndProgramEngine(rp_build('1', 'laptop', [
    'phase_status' => ['rfi' => 'approved', 'rfq' => 'approved'],
    'required_deliverables' => ['ko' => 'approved'],
    'participating_disciplines' => ['ko' => 'approved'],
    'signoffs' => ['ko' => ['dqa' => true]],
]), $now))->gateReadiness('1', 'ko');
tp_check('KO DQA 签核后门禁就绪', $koWithDqa['ready'] === true && $koWithDqa['score'] === 100);

$evtOptions = [
    'program' => ['current_phase' => 'evt'],
    'phase_status' => ['rfi' => 'approved', 'rfq' => 'approved', 'ko' => 'approved', 'evt' => 'gate_review'],
    'required_deliverables' => ['evt' => 'approved'],
    'participating_disciplines' => ['evt' => 'approved'],
    'signoffs' => ['evt' => ['qa' => true, 'dqa' => true]],
];
$evtReady = (new RndProgramEngine(rp_build('1', 'laptop', $evtOptions), $now))->gateReadiness('1', 'evt');
tp_check('EVT 全满足后门禁就绪 100 分', $evtReady['ready'] === true && $evtReady['score'] === 100);
tp_check('EVT 签核回显 qa/dqa 通过、ca 未签', $evtReady['signoffs'] === ['qa' => true, 'dqa' => true, 'ca' => false]);

$evtPrevBlockedOptions = $evtOptions;
$evtPrevBlockedOptions['phase_status']['ko'] = 'in_progress';
$evtPrevBlocked = (new RndProgramEngine(rp_build('1', 'laptop', $evtPrevBlockedOptions), $now))->gateReadiness('1', 'evt');
tp_check('上一阶段未通过时门禁阻断', $evtPrevBlocked['ready'] === false
    && count($evtPrevBlocked['blockers']) === 1
    && str_contains($evtPrevBlocked['blockers'][0], '上一阶段')
    && $evtPrevBlocked['score'] === 90);

$evtNoDqaOptions = $evtOptions;
$evtNoDqaOptions['signoffs'] = ['evt' => ['qa' => true, 'dqa' => false]];
$evtNoDqa = (new RndProgramEngine(rp_build('1', 'laptop', $evtNoDqaOptions), $now))->gateReadiness('1', 'evt');
tp_check('EVT 缺少 DQA 签核阻断', $evtNoDqa['ready'] === false && $evtNoDqa['score'] === 90
    && str_contains(implode('|', $evtNoDqa['blockers']), 'DQA'));

$evtRequiredRows = rp_required_of(rp_build('1', 'laptop', $evtOptions), '1', 'evt');
$firstEvtRequired = $evtRequiredRows[0];
$evtDeliverableBlockedOptions = $evtOptions;
$evtDeliverableBlockedOptions['deliverable_status'] = [$firstEvtRequired['id'] => 'draft'];
$evtDeliverableBlocked = (new RndProgramEngine(rp_build('1', 'laptop', $evtDeliverableBlockedOptions), $now))
    ->gateReadiness('1', 'evt');
tp_check('必需交付物未批准阻断', $evtDeliverableBlocked['ready'] === false
    && count($evtDeliverableBlocked['blockers']) === 1
    && str_contains($evtDeliverableBlocked['blockers'][0], '必需交付物')
    && $evtDeliverableBlocked['score'] === 90);

$evtDisciplineBlockedOptions = $evtOptions;
$evtDisciplineBlockedOptions['discipline_status'] = ['evt|qa' => 'in_progress'];
$evtDisciplineBlocked = (new RndProgramEngine(rp_build('1', 'laptop', $evtDisciplineBlockedOptions), $now))
    ->gateReadiness('1', 'evt');
tp_check('参与职能未 review/approved 阻断', $evtDisciplineBlocked['ready'] === false
    && count($evtDisciplineBlocked['blockers']) === 1
    && str_contains($evtDisciplineBlocked['blockers'][0], '职能')
    && $evtDisciplineBlocked['score'] === 90);

$evtWaivedOptions = $evtOptions;
$evtWaivedOptions['deliverable_status'] = [$firstEvtRequired['id'] => 'waived'];
$evtWaived = (new RndProgramEngine(rp_build('1', 'laptop', $evtWaivedOptions), $now))->gateReadiness('1', 'evt');
tp_check('必需交付物豁免计入 warning 且 -5 分', $evtWaived['ready'] === true
    && $evtWaived['blockers'] === []
    && count($evtWaived['warnings']) === 1
    && $evtWaived['score'] === 95);

$evtSignalBlockedOptions = $evtOptions;
$evtSignalBlockedOptions['signals'] = ['open_blockers' => 2, 'open_issues' => 3];
$evtSignalBlocked = (new RndProgramEngine(rp_build('1', 'laptop', $evtSignalBlockedOptions), $now))
    ->gateReadiness('1', 'evt');
tp_check('外部未关闭阻断问题阻断门禁', $evtSignalBlocked['ready'] === false
    && count($evtSignalBlocked['blockers']) === 1
    && str_contains($evtSignalBlocked['blockers'][0], '未关闭阻断')
    && $evtSignalBlocked['score'] === 90);

$mpBaseOptions = [
    'program' => ['current_phase' => 'mp'],
    'phase_status' => ['mvt' => 'approved', 'mp' => 'gate_review'],
    'required_deliverables' => ['mp' => 'approved'],
    'participating_disciplines' => ['mp' => 'approved'],
    'signoffs' => ['mp' => ['qa' => true, 'dqa' => true, 'ca' => false]],
];
$mpMissingCa = (new RndProgramEngine(rp_build('1', 'laptop', $mpBaseOptions), $now))->gateReadiness('1', 'mp');
tp_check('MP 需要 CA 签核（缺失即阻断）', $mpMissingCa['ready'] === false
    && count($mpMissingCa['blockers']) === 1
    && str_contains($mpMissingCa['blockers'][0], 'CA')
    && $mpMissingCa['score'] === 90);
$mpWithCaOptions = $mpBaseOptions;
$mpWithCaOptions['signoffs'] = ['mp' => ['qa' => true, 'dqa' => true, 'ca' => true]];
$mpWithCa = (new RndProgramEngine(rp_build('1', 'laptop', $mpWithCaOptions), $now))->gateReadiness('1', 'mp');
tp_check('MP 三签核完成后就绪', $mpWithCa['ready'] === true && $mpWithCa['score'] === 100);

$automotiveGate = (new RndProgramEngine(
    rp_build('1', 'automotive', ['program' => ['current_phase' => 'evt']]),
    $now
))->gateReadiness('1', 'evt');
tp_check('汽车行业门禁标签使用阶段别名', $automotiveGate['label'] === 'EVT/A 样');
tp_check('非法阶段门禁拒绝', tp_throws(static fn (): array => $laptopFreshEngine->gateReadiness('1', 'beta'), InvalidArgumentException::class, '非法阶段'));
tp_check('未知程序门禁拒绝', tp_throws(static fn (): array => $laptopFreshEngine->gateReadiness('404', 'rfi'), InvalidArgumentException::class, '程序不存在'));

// ⑤ 职能汇总 ---------------------------------------------------------------
echo '⑤ 职能汇总 disciplineSummary' . PHP_EOL;
$summarySnapshot = rp_build('1', 'laptop', [
    'discipline_status' => [
        'rfi|pm' => 'approved',
        'evt|pm' => 'review',
        'ko|pm' => 'in_progress',
    ],
]);
$summaryEngine = new RndProgramEngine($summarySnapshot, $now);
$participatingPm = array_values(array_filter(
    RndIndustryTemplates::PHASES,
    static fn (string $phase): bool => in_array('pm', RndIndustryTemplates::disciplinesFor($phase), true)
));
$pmDeliverables = 0;
foreach (RndIndustryTemplates::PHASES as $phase) {
    foreach (RndIndustryTemplates::template('laptop')['deliverables'][$phase] as $definition) {
        if ($definition['discipline'] === 'pm') {
            $pmDeliverables++;
        }
    }
}
$pmSummary = $summaryEngine->disciplineSummary('1', 'pm');
tp_check('PM 职能汇总（active/approved/pending/coverage）', $pmSummary['active'] === 2
    && $pmSummary['approved'] === 1
    && $pmSummary['pending'] === count($participatingPm) - 3
    && $pmSummary['coverage'] === (int) round(1 / count($participatingPm) * 100)
    && $pmSummary['deliverables'] === $pmDeliverables);
$idSummary = $summaryEngine->disciplineSummary('1', 'id');
tp_check('ID 职能初始覆盖率 0', $idSummary['coverage'] === 0
    && $idSummary['approved'] === 0
    && $idSummary['pending'] === 4
    && $idSummary['active'] === 0);
tp_check('非法职能汇总拒绝', tp_throws(static fn (): array => $summaryEngine->disciplineSummary('1', 'zz'), InvalidArgumentException::class, '非法职能'));
tp_check('未知程序职能汇总拒绝', tp_throws(static fn (): array => $summaryEngine->disciplineSummary('404', 'pm'), InvalidArgumentException::class, '程序不存在'));

// ⑥ 程序健康度 -------------------------------------------------------------
echo '⑥ 程序健康度 programHealth' . PHP_EOL;
$healthy = $laptopFreshEngine->programHealth('1');
tp_check('健康程序 100 分 healthy', $healthy['score'] === 100 && $healthy['level'] === 'healthy' && $healthy['reasons'] !== []);
$noPm = (new RndProgramEngine(rp_build('1', 'laptop', ['program' => ['pm_owner' => '']]), $now))->programHealth('1');
tp_check('无 PM 负责人 -10 分', $noPm['score'] === 90 && str_contains(implode('|', $noPm['reasons']), 'PM'));
$firstRequiredRfi = rp_required_of($laptopFreshSnapshot, '1', 'rfi')[0];
$overdueSnapshot = rp_build('1', 'laptop', ['deliverable_due' => [$firstRequiredRfi['id'] => '2026-01-01']]);
$overdueHealth = (new RndProgramEngine($overdueSnapshot, $now))->programHealth('1');
tp_check('必需交付物逾期 -5 分/项', $overdueHealth['score'] === 95 && str_contains(implode('|', $overdueHealth['reasons']), '逾期'));
$delayedHealth = (new RndProgramEngine(rp_build('1', 'laptop', [
    'phase_planned' => ['rfi' => ['planned_end' => '2026-01-01']],
]), $now))->programHealth('1');
tp_check('阶段计划结束日已过 -10 分/阶段', $delayedHealth['score'] === 90 && str_contains(implode('|', $delayedHealth['reasons']), '阶段'));
$watchHealth = (new RndProgramEngine(rp_build('1', 'laptop', [
    'program' => ['pm_owner' => ''],
    'signals' => ['open_blockers' => 1, 'open_issues' => 0],
    'deliverable_due' => [$firstRequiredRfi['id'] => '2026-01-01'],
    'phase_planned' => ['rfi' => ['planned_end' => '2026-01-01']],
]), $now))->programHealth('1');
tp_check('多重扣分进入 watch（60 分）', $watchHealth['score'] === 60 && $watchHealth['level'] === 'watch');
$riskHealth = (new RndProgramEngine(rp_build('1', 'laptop', [
    'program' => ['pm_owner' => ''],
    'signals' => ['open_blockers' => 2, 'open_issues' => 11],
    'deliverable_due' => [$firstRequiredRfi['id'] => '2026-01-01'],
    'phase_planned' => ['rfi' => ['planned_end' => '2026-01-01']],
]), $now))->programHealth('1');
tp_check('重度扣分进入 risk 且 0-100 夹取', $riskHealth['score'] === 40 && $riskHealth['level'] === 'risk'
    && count($riskHealth['reasons']) === 5);
tp_check('未知程序健康度拒绝', tp_throws(static fn (): array => $laptopFreshEngine->programHealth('404'), InvalidArgumentException::class, '程序不存在'));

// ⑦ 研发度量 ---------------------------------------------------------------
echo '⑦ 研发度量 metrics' . PHP_EOL;
$metricProgramOne = rp_build('1', 'laptop', [
    'phase_planned' => ['rfi' => ['planned_end' => '2026-01-01']],
]);
$metricProgramTwo = rp_build('2', 'phone', [
    'program' => ['current_phase' => 'evt'],
    'phase_status' => ['rfi' => 'approved', 'rfq' => 'approved', 'ko' => 'approved', 'evt' => 'gate_review'],
    'required_deliverables' => ['evt' => 'approved'],
    'participating_disciplines' => ['evt' => 'approved'],
    'signoffs' => ['evt' => ['qa' => true, 'dqa' => true]],
]);
$metricProgramThree = rp_build('3', 'automotive');
$metricProgramFour = rp_build('4', 'appliance', [
    'program' => ['current_phase' => 'eol', 'status' => 'closed'],
    'phase_status' => array_fill_keys(RndIndustryTemplates::PHASES, 'approved'),
    'required_deliverables' => array_fill_keys(RndIndustryTemplates::PHASES, 'approved'),
    'participating_disciplines' => array_fill_keys(RndIndustryTemplates::PHASES, 'approved'),
    'signoffs' => ['eol' => ['dqa' => true]],
]);
$metricsSnapshot = rp_merge($metricProgramOne, $metricProgramTwo, $metricProgramThree, $metricProgramFour);
$metricsEngine = new RndProgramEngine($metricsSnapshot, $now);
$metrics = $metricsEngine->metrics();
tp_check('程序/活跃程序计数', $metrics['programs'] === 4 && $metrics['active'] === 3);
tp_check('行业分布统计', $metrics['by_industry'] === ['laptop' => 1, 'phone' => 1, 'automotive' => 1, 'appliance' => 1]);
tp_check('阶段分布统计', $metrics['phase_distribution'] === [
    'rfi' => 2, 'rfq' => 0, 'ko' => 0, 'evt' => 1, 'dvt' => 0, 'pvt' => 0, 'mvt' => 0, 'mp' => 0, 'eol' => 1,
]);
tp_check('门禁就绪/阻断统计', $metrics['gate_ready'] === 2 && $metrics['gate_blocked'] === 2
    && $metrics['gate_ready'] + $metrics['gate_blocked'] === $metrics['programs']);
tp_check('延期程序与 EOL 统计', $metrics['delayed'] === 1 && $metrics['eol'] === 1);
$expectedCertPending = 0;
$expectedDisciplineLoad = array_fill_keys(RndIndustryTemplates::DISCIPLINES, 0);
$pendingDeliverableTotal = 0;
foreach ($metricsSnapshot['deliverables'] as $row) {
    if (in_array($row['status'], ['draft', 'review'], true)) {
        $pendingDeliverableTotal++;
        $expectedDisciplineLoad[$row['discipline']]++;
        if ($row['doc_type'] === 'cert') {
            $expectedCertPending++;
        }
    }
}
tp_check('认证待办统计', $metrics['cert_pending'] === $expectedCertPending && $expectedCertPending === 9);
tp_check('16 职能负载统计', count($metrics['discipline_load']) === 16
    && $metrics['discipline_load'] === $expectedDisciplineLoad
    && array_sum($metrics['discipline_load']) === $pendingDeliverableTotal);
$healthTotal = 0;
foreach ($metricsEngine->programs() as $programRow) {
    $healthTotal += $programRow['health']['score'];
}
tp_check('平均健康分四舍五入 1 位', $metrics['avg_health'] === round($healthTotal / 4, 1) && $metrics['avg_health'] >= 0 && $metrics['avg_health'] <= 100);
$phoneMetrics = $metricsEngine->metrics('phone');
tp_check('按行业过滤度量', $phoneMetrics['programs'] === 1
    && $phoneMetrics['by_industry'] === ['laptop' => 0, 'phone' => 1, 'automotive' => 0, 'appliance' => 0]
    && $phoneMetrics['phase_distribution']['evt'] === 1
    && $phoneMetrics['gate_ready'] === 1
    && $phoneMetrics['gate_blocked'] === 0);
tp_check('非法行业度量拒绝', tp_throws(static fn (): array => $metricsEngine->metrics('tv'), InvalidArgumentException::class, '非法行业'));

// ⑧ 驾驶舱 ---------------------------------------------------------------
echo '⑧ 程序驾驶舱 dashboard' . PHP_EOL;
$dashboard = $metricsEngine->dashboard();
tp_check('驾驶舱结构完整', isset($dashboard['metrics'], $dashboard['industries'], $dashboard['industry_breakdown'],
    $dashboard['phase_funnel'], $dashboard['gate_queue'], $dashboard['risks'], $dashboard['recent_events']));
tp_check('驾驶舱行业分解 4 行且程序数合计正确', count($dashboard['industries']) === 4
    && $dashboard['industry_breakdown'] === $dashboard['industries']
    && array_sum(array_column($dashboard['industries'], 'programs')) === 4);
tp_check('阶段漏斗 9 行且当前阶段计数正确', count($dashboard['phase_funnel']) === 9
    && $dashboard['phase_funnel'][0]['phase'] === 'rfi'
    && $dashboard['phase_funnel'][0]['current'] === 2
    && $dashboard['phase_funnel'][3]['phase'] === 'evt'
    && $dashboard['phase_funnel'][3]['current'] === 1
    && $dashboard['phase_funnel'][8]['phase'] === 'eol'
    && $dashboard['phase_funnel'][8]['current'] === 1);
$funnelValid = true;
foreach ($dashboard['phase_funnel'] as $row) {
    if ($row['reached'] < $row['approved'] || $row['reached'] < $row['current']) {
        $funnelValid = false;
    }
}
tp_check('阶段漏斗 reached >= approved/current', $funnelValid);
tp_check('门禁队列覆盖所有程序', count($dashboard['gate_queue']) === 4
    && isset($dashboard['gate_queue'][0]['program_id'], $dashboard['gate_queue'][0]['phase'],
        $dashboard['gate_queue'][0]['ready'], $dashboard['gate_queue'][0]['score'])
    && $dashboard['gate_queue'][0]['program_id'] === '1'
    && $dashboard['gate_queue'][1]['program_id'] === '2'
    && $dashboard['gate_queue'][1]['ready'] === true);
$riskTypes = array_column($dashboard['risks'], 'type');
$riskValid = $dashboard['risks'] !== [];
foreach ($dashboard['risks'] as $risk) {
    if (!isset($risk['type'], $risk['program_id'], $risk['message'], $risk['level']) || $risk['message'] === '') {
        $riskValid = false;
    }
}
tp_check('风险清单包含门禁阻断与阶段延期', $riskValid
    && in_array('gate_blocked', $riskTypes, true)
    && in_array('phase_delayed', $riskTypes, true));
tp_check('最近事件最多 5 条', count($dashboard['recent_events']) === min(5, count($metricsEngine->timeline())));
tp_check('驾驶舱指标与 metrics() 一致', $dashboard['metrics'] === $metrics);
$snapshot = $metricsEngine->snapshot();
tp_check('引擎快照聚合', $snapshot['now'] === $now
    && $snapshot['metrics']['programs'] === 4
    && count($snapshot['programs']) === 4
    && $snapshot['dashboard'] === $dashboard);

// ⑨ 时间线 ---------------------------------------------------------------
echo '⑨ 时间线 timeline' . PHP_EOL;
$timelineSnapshot = rp_merge(
    rp_build('1', 'laptop', ['events' => [
        ['id' => 'E1', 'program_id' => '1', 'entity_type' => 'program', 'entity_id' => '1', 'actor' => 'PM', 'action' => 'created', 'message' => '程序创建', 'created_at' => '2026-01-01 09:00:00'],
        ['id' => 'E3', 'program_id' => '1', 'entity_type' => 'phase', 'entity_id' => 'rfi', 'actor' => 'PM', 'action' => 'approved', 'message' => 'RFI 通过', 'created_at' => '2026-03-01 09:00:00'],
    ]]),
    rp_build('2', 'phone', ['events' => [
        ['id' => 'E2', 'program_id' => '2', 'entity_type' => 'program', 'entity_id' => '2', 'actor' => 'PM', 'action' => 'created', 'message' => '程序创建', 'created_at' => '2026-02-01 09:00:00'],
    ]])
);
$timelineEngine = new RndProgramEngine($timelineSnapshot, $now);
$timeline = $timelineEngine->timeline();
tp_check('时间线按 created_at 倒序', count($timeline) === 3
    && $timeline[0]['id'] === 'E3' && $timeline[1]['id'] === 'E2' && $timeline[2]['id'] === 'E1');
tp_check('时间线支持程序过滤', count($timelineEngine->timeline('1')) === 2
    && $timelineEngine->timeline('1')[0]['program_id'] === '1');
$afterSubmitTimeline = $timelineEngine->withPhaseSubmit('1', 'rfi')->timeline();
tp_check('迁移事件排在时间线最前', $afterSubmitTimeline[0]['id'] === 'EV-1'
    && $afterSubmitTimeline[0]['created_at'] === $now
    && count($afterSubmitTimeline) === 4);
$manyEvents = rp_build('1', 'laptop');
$manyEvents['events'] = [];
for ($i = 1; $i <= 60; $i++) {
    $manyEvents['events'][] = [
        'id' => 'E' . $i,
        'program_id' => '1',
        'entity_type' => 'program',
        'entity_id' => '1',
        'actor' => 'PM',
        'action' => 'created',
        'message' => '事件 ' . $i,
        'created_at' => '2026-11-' . str_pad((string) ((($i - 1) % 28) + 1), 2, '0', STR_PAD_LEFT) . ' 10:00:00',
    ];
}
$manyTimelineEngine = new RndProgramEngine($manyEvents, $now);
tp_check('时间线截断为最多 50 条', count($manyTimelineEngine->timeline()) === 50 && count($manyTimelineEngine->timeline('1')) === 50);
tp_check('未知程序时间线拒绝', tp_throws(static fn (): array => $timelineEngine->timeline('404'), InvalidArgumentException::class, '程序不存在'));

// ⑩ 提交 / 决策 / 驳回重提 / 推进 -------------------------------------------------
echo '⑩ 阶段提交与门禁决策（不可变）' . PHP_EOL;
// 门禁批准现在会校验就绪度：本段使用“交付物/职能全部通过”的夹具；阻断场景见 ⑫。
$readyEngine = new RndProgramEngine(rp_build('1', 'laptop', ['ready' => true]), $now);
$submitted = $readyEngine->withPhaseSubmit('1', 'rfi', '张工');
tp_check('提交当前阶段进入 gate_review', $submitted->phase('1', 'rfi')['status'] === 'gate_review'
    && $readyEngine->phase('1', 'rfi')['status'] === 'not_started');
tp_check('提交追加事件（submitted/actor/now）', count($submitted->timeline()) === 1
    && $submitted->timeline()[0]['id'] === 'EV-1'
    && $submitted->timeline()[0]['entity_type'] === 'phase'
    && $submitted->timeline()[0]['entity_id'] === 'rfi'
    && $submitted->timeline()[0]['action'] === 'submitted'
    && $submitted->timeline()[0]['actor'] === '张工'
    && $submitted->timeline()[0]['created_at'] === $now);
tp_check('重复提交同一阶段拒绝', tp_throws(static fn (): RndProgramEngine => $submitted->withPhaseSubmit('1', 'rfi'), InvalidArgumentException::class, '状态迁移非法'));
tp_check('提交非当前阶段拒绝', tp_throws(static fn (): RndProgramEngine => $readyEngine->withPhaseSubmit('1', 'rfq'), InvalidArgumentException::class, '只允许提交当前阶段'));
tp_check('提交非法阶段拒绝', tp_throws(static fn (): RndProgramEngine => $readyEngine->withPhaseSubmit('1', 'beta'), InvalidArgumentException::class, '非法阶段'));

$approved = $submitted->withPhaseDecision('1', 'rfi', 'approved', ['dqa' => false], '评审组', 'RFI 通过');
tp_check('批准后阶段 approved 且推进到 RFQ', $approved->phase('1', 'rfi')['status'] === 'approved'
    && $approved->program('1')['current_phase'] === 'rfq'
    && $readyEngine->program('1')['current_phase'] === 'rfi');
tp_check('批准追加事件（approved）', $approved->timeline()[0]['action'] === 'approved'
    && str_contains($approved->timeline()[0]['message'], 'RFI'));
tp_check('决策记录评审人/决策时间', $approved->phase('1', 'rfi')['gate_reviewer'] === '评审组'
    && $approved->phase('1', 'rfi')['decided_at'] === $now);
tp_check('未提交阶段不可决策', tp_throws(static fn (): RndProgramEngine => $readyEngine->withPhaseDecision('1', 'rfi', 'approved', [], 'PM'), InvalidArgumentException::class, '状态迁移非法'));
$notReadySubmitted = $laptopFreshEngine->withPhaseSubmit('1', 'rfi');
tp_check('门禁未就绪时禁止批准（服务端强制）', tp_throws(
    static fn (): RndProgramEngine => $notReadySubmitted->withPhaseDecision('1', 'rfi', 'approved', ['dqa' => true], '评审组'),
    InvalidArgumentException::class,
    '阶段门未就绪'
));
tp_check('非法门禁决策值拒绝', tp_throws(static fn (): RndProgramEngine => $submitted->withPhaseDecision('1', 'rfi', 'maybe', [], 'PM'), InvalidArgumentException::class, '非法门禁决策'));
$listSignoffApproved = $readyEngine->withPhaseSubmit('1', 'rfi')
    ->withPhaseDecision('1', 'rfi', 'approved', ['qa', 'dqa', 'ca'], '评审组');
tp_check('签核支持字符串列表形式', $listSignoffApproved->phase('1', 'rfi')['status'] === 'approved'
    && $listSignoffApproved->program('1')['current_phase'] === 'rfq');

$submittedAgain = $readyEngine->withPhaseSubmit('1', 'rfi');
$rejected = $submittedAgain->withPhaseDecision('1', 'rfi', 'rejected', ['dqa' => true], '评审组', '资料不足');
tp_check('驳回后阶段 rejected 且不移动当前阶段', $rejected->phase('1', 'rfi')['status'] === 'rejected'
    && $rejected->program('1')['current_phase'] === 'rfi');
$resubmitted = $rejected->withPhaseSubmit('1', 'rfi', '张工');
tp_check('驳回后可重新提交', $resubmitted->phase('1', 'rfi')['status'] === 'gate_review'
    && $resubmitted->timeline()[0]['action'] === 'submitted');
$approvedAfterRetry = $resubmitted->withPhaseDecision('1', 'rfi', 'approved', ['dqa' => true], '评审组');
tp_check('重提后可批准并推进', $approvedAfterRetry->phase('1', 'rfi')['status'] === 'approved'
    && $approvedAfterRetry->program('1')['current_phase'] === 'rfq');

$progressEngine = $readyEngine;
$afterMp = null;
foreach (RndIndustryTemplates::PHASES as $phase) {
    $progressEngine = $progressEngine->withPhaseSubmit('1', $phase);
    $progressEngine = $progressEngine->withPhaseDecision('1', $phase, 'approved', ['qa' => true, 'dqa' => true, 'ca' => true], '评审组');
    if ($phase === 'mp') {
        $afterMp = $progressEngine;
    }
}
tp_check('MP 通过后 current_phase=MP', $afterMp !== null
    && $afterMp->program('1')['current_phase'] === 'mp'
    && $afterMp->program('1')['status'] === 'active');
$eolSubmitted = $afterMp !== null ? $afterMp->withPhaseSubmit('1', 'eol') : null;
tp_check('MP 通过后可提交 EOL', $eolSubmitted !== null && $eolSubmitted->phase('1', 'eol')['status'] === 'gate_review');
tp_check('EOL 通过后程序 closed', $progressEngine->program('1')['status'] === 'closed'
    && $progressEngine->program('1')['current_phase'] === 'eol'
    && $progressEngine->phase('1', 'eol')['status'] === 'approved');
$approvedPhases = 0;
foreach ($progressEngine->phases('1') as $phaseRow) {
    if ($phaseRow['status'] === 'approved') {
        $approvedPhases++;
    }
}
tp_check('9 阶段全部通过且事件 18 条', $approvedPhases === 9 && count($progressEngine->timeline()) === 18);
tp_check('关闭后的程序不可再提交/决策', tp_throws(static fn (): RndProgramEngine => $progressEngine->withPhaseSubmit('1', 'eol'), InvalidArgumentException::class, '程序已关闭')
    && tp_throws(static fn (): RndProgramEngine => $progressEngine->withPhaseDecision('1', 'eol', 'approved', [], 'PM'), InvalidArgumentException::class, '程序已关闭'));

// ⑪ 交付物 / 职能状态更新 -----------------------------------------------------------
echo '⑪ 交付物与职能不可变更新' . PHP_EOL;
$firstRequiredDeliverable = rp_required_of($laptopFreshSnapshot, '1', 'rfi')[0];
$deliverableUpdated = $laptopFreshEngine->withDeliverableStatus('1', $firstRequiredDeliverable['id'], 'approved', 'QA');
tp_check('交付物状态更新成功且原实例不变', $deliverableUpdated->deliverable('1', $firstRequiredDeliverable['id'])['status'] === 'approved'
    && $laptopFreshEngine->deliverable('1', $firstRequiredDeliverable['id'])['status'] === 'draft');
tp_check('交付物更新事件已记录', count($deliverableUpdated->timeline()) === 1
    && $deliverableUpdated->timeline()[0]['entity_type'] === 'deliverable'
    && $deliverableUpdated->timeline()[0]['entity_id'] === $firstRequiredDeliverable['id']
    && $deliverableUpdated->timeline()[0]['action'] === 'approved'
    && $deliverableUpdated->timeline()[0]['actor'] === 'QA');
tp_check('非法交付物状态拒绝', tp_throws(static fn (): RndProgramEngine => $laptopFreshEngine->withDeliverableStatus('1', $firstRequiredDeliverable['id'], 'done'), InvalidArgumentException::class, '非法交付物状态'));
tp_check('未知交付物更新拒绝', tp_throws(static fn (): RndProgramEngine => $laptopFreshEngine->withDeliverableStatus('1', 'DL404', 'approved'), InvalidArgumentException::class, '交付物不存在'));

$disciplineUpdated = $laptopFreshEngine->withDisciplineStatus('1', 'rfi', 'pm', 'review', '王工');
$updatedRfiPm = null;
foreach ($disciplineUpdated->disciplines('1', 'rfi') as $disciplineRow) {
    if ($disciplineRow['discipline'] === 'pm') {
        $updatedRfiPm = $disciplineRow;
    }
}
tp_check('职能状态更新成功且原实例不变', $disciplineUpdated->matrix('1')['pm']['rfi'] === 'review'
    && $laptopFreshEngine->matrix('1')['pm']['rfi'] === 'not_started'
    && $updatedRfiPm !== null
    && $updatedRfiPm['owner'] === '王工');
tp_check('职能更新事件已记录', count($disciplineUpdated->timeline()) === 1
    && $disciplineUpdated->timeline()[0]['entity_type'] === 'discipline'
    && $disciplineUpdated->timeline()[0]['action'] === 'review'
    && $disciplineUpdated->timeline()[0]['actor'] === '王工');
tp_check('非法职能状态拒绝', tp_throws(static fn (): RndProgramEngine => $laptopFreshEngine->withDisciplineStatus('1', 'rfi', 'pm', 'done'), InvalidArgumentException::class, '非法职能状态'));
tp_check('非法职能代码拒绝', tp_throws(static fn (): RndProgramEngine => $laptopFreshEngine->withDisciplineStatus('1', 'rfi', 'zz', 'review'), InvalidArgumentException::class, '非法职能'));
tp_check('非参与职能记录不存在拒绝', tp_throws(static fn (): RndProgramEngine => $laptopFreshEngine->withDisciplineStatus('1', 'rfi', 'bios', 'review'), InvalidArgumentException::class, '职能记录不存在'));

$satisfiedEngine = $laptopFreshEngine;
foreach (rp_required_of($laptopFreshSnapshot, '1', 'rfi') as $requiredRow) {
    $satisfiedEngine = $satisfiedEngine->withDeliverableStatus('1', $requiredRow['id'], 'approved');
}
foreach (RndIndustryTemplates::disciplinesFor('rfi') as $discipline) {
    $satisfiedEngine = $satisfiedEngine->withDisciplineStatus('1', 'rfi', $discipline, 'approved');
}
$satisfiedGate = $satisfiedEngine->gateReadiness('1', 'rfi');
tp_check('更新交付物/职能后 RFI 门禁就绪', $satisfiedGate['ready'] === true
    && $satisfiedGate['score'] === 100
    && count($satisfiedEngine->timeline()) === count(rp_required_of($laptopFreshSnapshot, '1', 'rfi')) + count(RndIndustryTemplates::disciplinesFor('rfi')));

$twoProgramSnapshot = rp_merge(rp_build('1', 'laptop'), rp_build('2', 'phone'));
$twoProgramEngine = new RndProgramEngine($twoProgramSnapshot, $now);
$phoneDeliverableId = rp_required_of($twoProgramSnapshot, '2', 'rfi')[0]['id'];
tp_check('交付物按程序隔离', tp_throws(static fn (): RndProgramEngine => $twoProgramEngine->withDeliverableStatus('1', $phoneDeliverableId, 'approved'), InvalidArgumentException::class, '交付物不存在'));

// ⑫ 构造校验 ---------------------------------------------------------------
echo '⑫ 构造校验（重复 id / 非法枚举 / 引用 / 日期与金额）' . PHP_EOL;
tp_check('重复程序 id 拒绝', tp_throws(static fn (): RndProgramEngine => new RndProgramEngine(
    rp_merge(rp_build('1', 'laptop'), rp_build('1', 'phone')),
    $now
), InvalidArgumentException::class, '重复'));
tp_check('重复程序编号拒绝', tp_throws(static fn (): RndProgramEngine => new RndProgramEngine(
    rp_merge(rp_build('1', 'laptop'), rp_build('2', 'phone', ['program' => ['program_no' => 'RDP2-TEST-1']])),
    $now
), InvalidArgumentException::class, '重复'));
tp_check('非法行业拒绝', tp_throws(static fn (): RndProgramEngine => new RndProgramEngine(
    rp_patch_row(rp_build('1', 'laptop'), 'programs', 0, ['industry' => 'tv']),
    $now
), InvalidArgumentException::class, '行业非法'));
tp_check('非法产品形态拒绝', tp_throws(static fn (): RndProgramEngine => new RndProgramEngine(
    rp_patch_row(rp_build('1', 'laptop'), 'programs', 0, ['product_type' => 'smartphone']),
    $now
), InvalidArgumentException::class, '产品形态非法'));
tp_check('非法程序状态拒绝', tp_throws(static fn (): RndProgramEngine => new RndProgramEngine(
    rp_patch_row(rp_build('1', 'laptop'), 'programs', 0, ['status' => 'done']),
    $now
), InvalidArgumentException::class, '状态非法'));
tp_check('非法当前阶段拒绝', tp_throws(static fn (): RndProgramEngine => new RndProgramEngine(
    rp_patch_row(rp_build('1', 'laptop'), 'programs', 0, ['current_phase' => 'xx']),
    $now
), InvalidArgumentException::class, '当前阶段非法'));
tp_check('目标日期早于开始日期拒绝', tp_throws(static fn (): RndProgramEngine => new RndProgramEngine(
    rp_patch_row(rp_build('1', 'laptop'), 'programs', 0, ['target_date' => '2025-01-01']),
    $now
), InvalidArgumentException::class, '不得早于'));
tp_check('负预算拒绝', tp_throws(static fn (): RndProgramEngine => new RndProgramEngine(
    rp_patch_row(rp_build('1', 'laptop'), 'programs', 0, ['budget_cents' => -1]),
    $now
), InvalidArgumentException::class, '非负'));
tp_check('非法阶段代码拒绝', tp_throws(static fn (): RndProgramEngine => new RndProgramEngine(
    rp_patch_row(rp_build('1', 'laptop'), 'phases', 0, ['phase' => 'xx']),
    $now
), InvalidArgumentException::class, '非法阶段'));
tp_check('非法阶段状态拒绝', tp_throws(static fn (): RndProgramEngine => new RndProgramEngine(
    rp_patch_row(rp_build('1', 'laptop'), 'phases', 0, ['status' => 'done']),
    $now
), InvalidArgumentException::class, '状态非法'));
tp_check('重复阶段记录拒绝', tp_throws(static fn (): RndProgramEngine => new RndProgramEngine(
    rp_append_row(rp_build('1', 'laptop'), 'phases', rp_build('1', 'laptop')['phases'][0]),
    $now
), InvalidArgumentException::class, '重复'));
tp_check('阶段引用不存在程序拒绝', tp_throws(static fn (): RndProgramEngine => new RndProgramEngine(
    rp_patch_row(rp_build('1', 'laptop'), 'phases', 0, ['program_id' => '404']),
    $now
), InvalidArgumentException::class, '程序不存在'));
tp_check('非法职能代码拒绝', tp_throws(static fn (): RndProgramEngine => new RndProgramEngine(
    rp_patch_row(rp_build('1', 'laptop'), 'disciplines', 0, ['discipline' => 'zz']),
    $now
), InvalidArgumentException::class, '非法职能'));
tp_check('非法职能状态拒绝', tp_throws(static fn (): RndProgramEngine => new RndProgramEngine(
    rp_patch_row(rp_build('1', 'laptop'), 'disciplines', 0, ['status' => 'done']),
    $now
), InvalidArgumentException::class, '状态非法'));
tp_check('重复职能记录拒绝', tp_throws(static fn (): RndProgramEngine => new RndProgramEngine(
    rp_append_row(rp_build('1', 'laptop'), 'disciplines', rp_build('1', 'laptop')['disciplines'][0]),
    $now
), InvalidArgumentException::class, '重复'));
tp_check('非法交付物类型拒绝', tp_throws(static fn (): RndProgramEngine => new RndProgramEngine(
    rp_patch_row(rp_build('1', 'laptop'), 'deliverables', 0, ['doc_type' => 'exe']),
    $now
), InvalidArgumentException::class, '类型非法'));
tp_check('非法交付物状态拒绝', tp_throws(static fn (): RndProgramEngine => new RndProgramEngine(
    rp_patch_row(rp_build('1', 'laptop'), 'deliverables', 0, ['status' => 'done']),
    $now
), InvalidArgumentException::class, '状态非法'));
tp_check('重复交付物 id 拒绝', tp_throws(static fn (): RndProgramEngine => new RndProgramEngine(
    rp_append_row(rp_build('1', 'laptop'), 'deliverables', rp_build('1', 'laptop')['deliverables'][0]),
    $now
), InvalidArgumentException::class, '重复'));
tp_check('交付物引用不存在程序拒绝', tp_throws(static fn (): RndProgramEngine => new RndProgramEngine(
    rp_patch_row(rp_build('1', 'laptop'), 'deliverables', 0, ['program_id' => '404']),
    $now
), InvalidArgumentException::class, '程序不存在'));
tp_check('非法评审状态拒绝', tp_throws(static fn (): RndProgramEngine => new RndProgramEngine(
    rp_patch_row(rp_build('1', 'laptop'), 'reviews', 0, ['status' => 'done']),
    $now
), InvalidArgumentException::class, '状态非法'));
tp_check('重复阶段门评审拒绝', tp_throws(static fn (): RndProgramEngine => new RndProgramEngine(
    rp_append_row(rp_build('1', 'laptop'), 'reviews', rp_build('1', 'laptop')['reviews'][0]),
    $now
), InvalidArgumentException::class, '重复'));
$duplicateEventSnapshot = rp_build('1', 'laptop', ['events' => [
    ['id' => 'E1', 'program_id' => '1', 'entity_type' => 'program', 'entity_id' => '1', 'actor' => 'PM', 'action' => 'created', 'message' => '创建', 'created_at' => '2026-01-01 09:00:00'],
    ['id' => 'E1', 'program_id' => '1', 'entity_type' => 'program', 'entity_id' => '1', 'actor' => 'PM', 'action' => 'created', 'message' => '重复', 'created_at' => '2026-01-02 09:00:00'],
]]);
tp_check('重复事件 id 拒绝', tp_throws(static fn (): RndProgramEngine => new RndProgramEngine($duplicateEventSnapshot, $now), InvalidArgumentException::class, '重复'));
$badEventSnapshot = rp_build('1', 'laptop', ['events' => [
    ['id' => 'E1', 'program_id' => '404', 'entity_type' => 'program', 'entity_id' => '404', 'actor' => 'PM', 'action' => 'created', 'message' => '创建', 'created_at' => '2026-01-01 09:00:00'],
]]);
tp_check('事件引用不存在程序拒绝', tp_throws(static fn (): RndProgramEngine => new RndProgramEngine($badEventSnapshot, $now), InvalidArgumentException::class, '程序不存在'));
tp_check('负 open_blockers 拒绝', tp_throws(static fn (): RndProgramEngine => new RndProgramEngine(
    rp_build('1', 'laptop', ['signals' => ['open_blockers' => -1]]),
    $now
), InvalidArgumentException::class, '非负'));
tp_check('signals 非数组拒绝', tp_throws(static fn (): RndProgramEngine => new RndProgramEngine(
    ['programs' => [], 'signals' => 'bad'],
    $now
), InvalidArgumentException::class, 'signals 必须是数组'));
tp_check('非法当前时间拒绝', tp_throws(static fn (): RndProgramEngine => new RndProgramEngine($laptopFreshSnapshot, 'not-a-time'), InvalidArgumentException::class, '时间格式非法'));
tp_check('非数组输入拒绝', tp_throws(static fn (): RndProgramEngine => new RndProgramEngine(['programs' => 'bad'], $now), InvalidArgumentException::class, '必须是数组'));

// ⑬ Final Item 模板与读取 ------------------------------------------------------
echo '⑬ ODM Final Item 模板与读取' . PHP_EOL;
tp_check('Final Item 常量引用模板与状态机', RndProgramEngine::FINAL_ITEM_TYPES === RndIndustryTemplates::FINAL_ITEM_TYPES
    && RndProgramEngine::FINAL_ITEM_STAGES === RndIndustryTemplates::FINAL_ITEM_STAGES
    && RndProgramEngine::FINAL_ITEM_STATUSES === ['not_started', 'in_progress', 'ready', 'verified', 'waived']
    && RndProgramEngine::FINAL_ITEM_TRANSITIONS['ready'] === ['verified', 'waived']
    && RndProgramEngine::FINAL_ITEM_TRANSITIONS['verified'] === []
    && RndProgramEngine::FINAL_ITEM_EVIDENCE_TYPES === ['file', 'version', 'bom', 'report', 'cert']);
$laptopFinalItems = RndIndustryTemplates::finalItemsFor('laptop');
$laptopFinalStageCounts = array_count_values(array_column($laptopFinalItems, 'stage'));
tp_check('笔记本 Final Item 恰 18 条（DVT 4 / PVT 8 / MP 6）', count($laptopFinalItems) === 18
    && $laptopFinalStageCounts === ['dvt' => 4, 'pvt' => 8, 'mp' => 6]);
$allIndustriesFinalOk = true;
foreach (RndIndustryTemplates::INDUSTRIES as $industryCode => $unusedLabel) {
    if (count(RndIndustryTemplates::finalItemsFor($industryCode)) < 15) {
        $allIndustriesFinalOk = false;
    }
}
tp_check('4 行业 Final Item 均 ≥15 条', $allIndustriesFinalOk);
$mappingOk = rp_final_template('laptop', 'dvt', 'ME design')['owner_discipline'] === 'me'
    && rp_final_template('laptop', 'pvt', 'Thermal policy')['owner_discipline'] === 'me'
    && rp_final_template('laptop', 'pvt', 'Part firmware')['owner_discipline'] === 'ee'
    && rp_final_template('laptop', 'pvt', 'APP list & version')['owner_discipline'] === 'os'
    && rp_final_template('laptop', 'mp', 'Factory Test')['owner_discipline'] === 'ft'
    && rp_final_template('laptop', 'mp', 'Certification')['owner_discipline'] === 'ca'
    && rp_final_template('laptop', 'mp', 'ME BOM')['type'] === 'bom'
    && rp_final_template('laptop', 'pvt', 'BIOS firmware')['type'] === 'firmware';
tp_check('Final Item 类型 / owner 映射正确', $mappingOk);

$finalSeedSnapshot = rp_build('1', 'laptop', ['seed_final_items' => true]);
$finalSeedEngine = new RndProgramEngine($finalSeedSnapshot, $now);
tp_check('Final Item 读取与阶段过滤', count($finalSeedEngine->finalItems('1')) === 18
    && count($finalSeedEngine->finalItems('1', 'dvt')) === 4
    && count($finalSeedEngine->finalItems('1', 'pvt')) === 8
    && count($finalSeedEngine->finalItems('1', 'mp')) === 6);
$meDesignId = rp_final_item_id('1', 'laptop', 'dvt', 'ME design');
$meDesignItem = $finalSeedEngine->finalItem('1', $meDesignId);
tp_check('单条 Final Item 字段完整', $meDesignItem['name'] === 'ME design'
    && $meDesignItem['stage'] === 'dvt'
    && $meDesignItem['item_type'] === 'design'
    && $meDesignItem['discipline'] === 'me'
    && $meDesignItem['status'] === 'not_started'
    && $meDesignItem['is_block_gate'] === true
    && $meDesignItem['artifact'] === 'ME ABCD design');
tp_check('Final Item 非 ODM 阶段过滤返回空', $finalSeedEngine->finalItems('1', 'evt') === []
    && tp_throws(static fn (): array => $finalSeedEngine->finalItems('1', 'xxx'), InvalidArgumentException::class, '非法阶段'));
tp_check('未知 Final Item 拒绝', tp_throws(static fn (): array => $finalSeedEngine->finalItem('1', 'FI404'), InvalidArgumentException::class, 'Final Item 不存在'));
tp_check('未知程序 Final Item 读取拒绝', tp_throws(static fn (): array => $finalSeedEngine->finalItems('404'), InvalidArgumentException::class, '程序不存在'));
$twoFinalPrograms = rp_merge(
    rp_build('1', 'laptop', ['seed_final_items' => true]),
    rp_build('2', 'phone', ['seed_final_items' => true])
);
$twoFinalEngine = new RndProgramEngine($twoFinalPrograms, $now);
$phoneFinalId = rp_final_item_id('2', 'phone', 'mp', 'Certification');
tp_check('Final Item 按程序隔离', count($twoFinalEngine->finalItems('2')) === 18
    && $twoFinalEngine->finalItem('2', $phoneFinalId)['discipline'] === 'ca'
    && tp_throws(static fn (): array => $twoFinalEngine->finalItem('1', $phoneFinalId), InvalidArgumentException::class, 'Final Item 不存在'));
tp_check('快照包含 Final Item', count($finalSeedEngine->snapshot()['final_items']) === 18);

// ⑭ Final Item 摘要与阶段就绪度 --------------------------------------------------
echo '⑭ Final Item 摘要与阶段就绪度' . PHP_EOL;
$finalSummary = $finalSeedEngine->finalItemSummary('1');
tp_check('Final Item 摘要总计', $finalSummary['total'] === 18 && $finalSummary['verified'] === 0
    && $finalSummary['open'] === 18 && $finalSummary['waived'] === 0
    && $finalSummary['blocking'] === 18 && $finalSummary['completion'] === 0);
tp_check('Final Item 按阶段分布', $finalSummary['by_stage']['dvt']['total'] === 4
    && $finalSummary['by_stage']['pvt']['total'] === 8
    && $finalSummary['by_stage']['mp']['total'] === 6
    && $finalSummary['by_stage']['dvt']['blocking'] === 4);
$expectedDisciplineFinal = array_fill_keys(RndIndustryTemplates::DISCIPLINES, 0);
foreach ($laptopFinalItems as $definition) {
    $expectedDisciplineFinal[$definition['owner_discipline']]++;
}
$finalDisciplineTotals = array_map(static fn (array $row): int => $row['total'], $finalSummary['by_discipline']);
tp_check('Final Item 按职能分布', $finalDisciplineTotals === $expectedDisciplineFinal
    && array_sum($finalDisciplineTotals) === 18);
tp_check('Final Item 阶段过滤摘要', $finalSeedEngine->finalItemSummary('1', 'pvt')['total'] === 8
    && $finalSeedEngine->finalItemSummary('1', 'pvt')['by_stage']['dvt']['total'] === 0);
tp_check('Final Item 非 ODM 阶段摘要为零', $finalSeedEngine->finalItemSummary('1', 'evt')['total'] === 0
    && $finalSeedEngine->finalItemSummary('1', 'evt')['by_stage']['dvt']['total'] === 0
    && tp_throws(static fn (): array => $finalSeedEngine->finalItemSummary('1', 'xxx'), InvalidArgumentException::class, '非法阶段'));

$verifiedTwoEngine = $finalSeedEngine;
foreach (['ME design' => 'ME-ABCD-v1.0', 'Power design' => 'PWR-v1.0'] as $itemName => $evidence) {
    $itemId = rp_final_item_id('1', 'laptop', 'dvt', $itemName);
    $verifiedTwoEngine = $verifiedTwoEngine->withFinalItemStatus('1', $itemId, 'in_progress', '验证员');
    $verifiedTwoEngine = $verifiedTwoEngine->withFinalItemStatus('1', $itemId, 'ready', '验证员');
    $verifiedTwoEngine = $verifiedTwoEngine->withFinalItemStatus('1', $itemId, 'verified', '验证员', $evidence);
}
$verifiedTwoSummary = $verifiedTwoEngine->finalItemSummary('1');
tp_check('已验证 2 条后摘要与完成率', $verifiedTwoSummary['verified'] === 2 && $verifiedTwoSummary['open'] === 16
    && $verifiedTwoSummary['completion'] === 11 && $verifiedTwoSummary['blocking'] === 16
    && $verifiedTwoSummary['by_stage']['dvt']['verified'] === 2);
$freshDvtReadiness = $finalSeedEngine->finalItemReadiness('1', 'dvt');
tp_check('DVT 清单就绪度（4 项阻断 60 分）', $freshDvtReadiness['ready'] === false
    && $freshDvtReadiness['required'] === 4 && $freshDvtReadiness['verified'] === 0
    && $freshDvtReadiness['open'] === 4 && count($freshDvtReadiness['blockers']) === 4
    && $freshDvtReadiness['warnings'] === [] && $freshDvtReadiness['score'] === 60);
tp_check('PVT / MP 清单就绪度分数', $finalSeedEngine->finalItemReadiness('1', 'pvt')['score'] === 20
    && $finalSeedEngine->finalItemReadiness('1', 'mp')['score'] === 40
    && count($finalSeedEngine->finalItemReadiness('1', 'pvt')['blockers']) === 8
    && count($finalSeedEngine->finalItemReadiness('1', 'mp')['blockers']) === 6);
$allDvtVerifiedEngine = rp_verify_final_items($finalSeedEngine, '1', $finalSeedEngine->finalItems('1', 'dvt'));
$dvtReady = $allDvtVerifiedEngine->finalItemReadiness('1', 'dvt');
tp_check('DVT 全部 verified 后就绪', $dvtReady['ready'] === true && $dvtReady['verified'] === 4
    && $dvtReady['open'] === 0 && $dvtReady['blockers'] === [] && $dvtReady['score'] === 100);
$waivedMeEngine = $finalSeedEngine->withFinalItemStatus('1', $meDesignId, 'waived', 'PM', '', '客户同意豁免');
$waivedReadiness = $waivedMeEngine->finalItemReadiness('1', 'dvt');
tp_check('Final Item 豁免计入 warning 与分数', $waivedReadiness['ready'] === false
    && count($waivedReadiness['blockers']) === 3 && count($waivedReadiness['warnings']) === 1
    && str_contains($waivedReadiness['warnings'][0], '豁免') && $waivedReadiness['score'] === 65);
tp_check('Final Item 就绪度非法阶段拒绝', tp_throws(static fn (): array => $finalSeedEngine->finalItemReadiness('1', 'evt'), InvalidArgumentException::class, '非法 Final Item 阶段'));

// ⑮ 阶段门 Final Item 强制 -----------------------------------------------------
echo '⑮ 阶段门 Final Item 强制（DVT/PVT/MP）' . PHP_EOL;
$dvtGateOptions = [
    'ready' => true,
    'seed_final_items' => true,
    'program' => ['current_phase' => 'dvt'],
    'phase_status' => ['rfi' => 'approved', 'rfq' => 'approved', 'ko' => 'approved', 'evt' => 'approved', 'dvt' => 'gate_review'],
    'signoffs' => ['dvt' => ['qa' => true, 'dqa' => true]],
];
$dvtGateEngine = new RndProgramEngine(rp_build('1', 'laptop', $dvtGateOptions), $now);
$dvtGate = $dvtGateEngine->gateReadiness('1', 'dvt');
tp_check('DVT 门禁追加 4 项 Final Item 阻断（60 分）', $dvtGate['ready'] === false
    && count($dvtGate['blockers']) === 4
    && str_contains(implode('|', $dvtGate['blockers']), 'Final Item')
    && $dvtGate['score'] === 60);
$dvtGateReady = rp_verify_final_items($dvtGateEngine, '1', $dvtGateEngine->finalItems('1', 'dvt'))->gateReadiness('1', 'dvt');
tp_check('DVT Final Item 闭环后门禁就绪', $dvtGateReady['ready'] === true
    && $dvtGateReady['blockers'] === [] && $dvtGateReady['score'] === 100);
$dvtWaivedOptions = $dvtGateOptions;
$dvtWaivedOptions['final_item_status'] = [$meDesignId => 'waived'];
$dvtWaivedOptions['final_item_note'] = [$meDesignId => '客户同意豁免'];
$dvtWaivedGate = (new RndProgramEngine(rp_build('1', 'laptop', $dvtWaivedOptions), $now))->gateReadiness('1', 'dvt');
tp_check('DVT 门禁 waived 计 warning', $dvtWaivedGate['ready'] === false
    && count($dvtWaivedGate['blockers']) === 3 && count($dvtWaivedGate['warnings']) === 1
    && str_contains($dvtWaivedGate['warnings'][0], '豁免') && $dvtWaivedGate['score'] === 65);
$pvtGateOptions = [
    'ready' => true,
    'seed_final_items' => true,
    'program' => ['current_phase' => 'pvt'],
    'phase_status' => ['rfi' => 'approved', 'rfq' => 'approved', 'ko' => 'approved', 'evt' => 'approved', 'dvt' => 'approved', 'pvt' => 'gate_review'],
    'signoffs' => ['pvt' => ['qa' => true, 'dqa' => true]],
];
$pvtGate = (new RndProgramEngine(rp_build('1', 'laptop', $pvtGateOptions), $now))->gateReadiness('1', 'pvt');
tp_check('PVT 门禁追加 8 项 Final Item 阻断（20 分）', $pvtGate['ready'] === false
    && count($pvtGate['blockers']) === 8 && $pvtGate['score'] === 20);
$mpGateOptions = [
    'ready' => true,
    'seed_final_items' => true,
    'program' => ['current_phase' => 'mp'],
    'phase_status' => ['rfi' => 'approved', 'rfq' => 'approved', 'ko' => 'approved', 'evt' => 'approved',
        'dvt' => 'approved', 'pvt' => 'approved', 'mvt' => 'approved', 'mp' => 'gate_review'],
    'signoffs' => ['mp' => ['qa' => true, 'dqa' => true, 'ca' => true]],
];
$mpGateEngine = new RndProgramEngine(rp_build('1', 'laptop', $mpGateOptions), $now);
$mpGate = $mpGateEngine->gateReadiness('1', 'mp');
tp_check('MP 门禁追加 6 项 Final Item 阻断（40 分）', $mpGate['ready'] === false
    && count($mpGate['blockers']) === 6 && $mpGate['score'] === 40);
$mpGateReady = rp_verify_final_items($mpGateEngine, '1', $mpGateEngine->finalItems('1', 'mp'))->gateReadiness('1', 'mp');
tp_check('MP Final Item 闭环后门禁就绪', $mpGateReady['ready'] === true && $mpGateReady['score'] === 100);
$evtGateWithFinalItems = (new RndProgramEngine(rp_build('1', 'laptop', [
    'ready' => true,
    'seed_final_items' => true,
    'program' => ['current_phase' => 'evt'],
    'phase_status' => ['rfi' => 'approved', 'rfq' => 'approved', 'ko' => 'approved', 'evt' => 'gate_review'],
    'signoffs' => ['evt' => ['qa' => true, 'dqa' => true]],
]), $now))->gateReadiness('1', 'evt');
tp_check('非 Final Item 阶段规则不受影响（EVT 就绪）', $evtGateWithFinalItems['ready'] === true
    && $evtGateWithFinalItems['score'] === 100);

$dvtDecisionOptions = $dvtGateOptions;
$dvtDecisionOptions['phase_status']['dvt'] = 'not_started';
$dvtDecisionEngine = new RndProgramEngine(rp_build('1', 'laptop', $dvtDecisionOptions), $now);
$dvtSubmitted = $dvtDecisionEngine->withPhaseSubmit('1', 'dvt');
tp_check('Final Item 未闭环时禁止批准 DVT 门禁', tp_throws(
    static fn (): RndProgramEngine => $dvtSubmitted->withPhaseDecision('1', 'dvt', 'approved', ['qa' => true, 'dqa' => true], '评审组'),
    InvalidArgumentException::class,
    '阶段门未就绪'
));
tp_check('Final Item 未闭环时仍可驳回 DVT 门禁', $dvtSubmitted
    ->withPhaseDecision('1', 'dvt', 'rejected', ['qa' => true, 'dqa' => true], '评审组', '清单未闭环')
    ->phase('1', 'dvt')['status'] === 'rejected');
$dvtApproved = rp_verify_final_items($dvtSubmitted, '1', $dvtSubmitted->finalItems('1', 'dvt'))
    ->withPhaseDecision('1', 'dvt', 'approved', ['qa' => true, 'dqa' => true], '评审组', '清单闭环');
tp_check('Final Item 闭环后可批准 DVT 门禁并推进', $dvtApproved->phase('1', 'dvt')['status'] === 'approved'
    && $dvtApproved->program('1')['current_phase'] === 'pvt');

// ⑯ Final Item 状态机 / 证据 / 不可变 -------------------------------------------
echo '⑯ Final Item 状态机 / 证据 / 不可变' . PHP_EOL;
$fiStateEngine = new RndProgramEngine(rp_build('1', 'laptop', ['seed_final_items' => true]), $now);
$feId = rp_final_item_id('1', 'laptop', 'dvt', 'EE design');
$stepInProgress = $fiStateEngine->withFinalItemStatus('1', $feId, 'in_progress', '李工');
tp_check('Final Item not_started→in_progress 且原实例不变', $stepInProgress->finalItem('1', $feId)['status'] === 'in_progress'
    && $stepInProgress->finalItem('1', $feId)['owner'] === '李工'
    && $fiStateEngine->finalItem('1', $feId)['status'] === 'not_started');
tp_check('Final Item 事件写入（final_item/actor/now）', count($stepInProgress->timeline()) === 1
    && $stepInProgress->timeline()[0]['entity_type'] === 'final_item'
    && $stepInProgress->timeline()[0]['entity_id'] === $feId
    && $stepInProgress->timeline()[0]['action'] === 'in_progress'
    && $stepInProgress->timeline()[0]['actor'] === '李工'
    && $stepInProgress->timeline()[0]['created_at'] === $now);
tp_check('Final Item 跨状态迁移拒绝（not_started→verified）', tp_throws(
    static fn (): RndProgramEngine => $fiStateEngine->withFinalItemStatus('1', $feId, 'verified', 'QA', 'EV-1'),
    InvalidArgumentException::class,
    '状态迁移非法'
));
$stepReady = $stepInProgress->withFinalItemStatus('1', $feId, 'ready', '李工');
tp_check('Final Item 回退迁移拒绝（ready→in_progress）', tp_throws(
    static fn (): RndProgramEngine => $stepReady->withFinalItemStatus('1', $feId, 'in_progress', '李工'),
    InvalidArgumentException::class,
    '状态迁移非法'
));
tp_check('verified 缺少 evidence 拒绝', tp_throws(
    static fn (): RndProgramEngine => $stepReady->withFinalItemStatus('1', $feId, 'verified', 'QA'),
    InvalidArgumentException::class,
    '证据'
));
$stepVerified = $stepReady->withFinalItemStatus('1', $feId, 'verified', 'QA', 'BOM-MP-v1.2');
tp_check('verified 记录证据与验证时间', $stepVerified->finalItem('1', $feId)['status'] === 'verified'
    && $stepVerified->finalItem('1', $feId)['evidence_ref'] === 'BOM-MP-v1.2'
    && $stepVerified->finalItem('1', $feId)['verified_at'] === $now);
tp_check('verified 终态不可再迁移', tp_throws(
    static fn (): RndProgramEngine => $stepVerified->withFinalItemStatus('1', $feId, 'waived', 'PM', '', '豁免'),
    InvalidArgumentException::class,
    '状态迁移非法'
));
$feWaiveId = rp_final_item_id('1', 'laptop', 'dvt', 'Layout design');
$waiveStarted = $fiStateEngine->withFinalItemStatus('1', $feWaiveId, 'in_progress', 'PM');
tp_check('waived 缺少豁免说明拒绝', tp_throws(
    static fn (): RndProgramEngine => $waiveStarted->withFinalItemStatus('1', $feWaiveId, 'waived', 'PM'),
    InvalidArgumentException::class,
    '豁免'
));
$waivedItemEngine = $waiveStarted->withFinalItemStatus('1', $feWaiveId, 'waived', 'PM', '', '客户书面同意');
tp_check('未终态可 waived 且记录说明', $waivedItemEngine->finalItem('1', $feWaiveId)['status'] === 'waived'
    && $waivedItemEngine->finalItem('1', $feWaiveId)['note'] === '客户书面同意');
tp_check('非法 Final Item 状态拒绝', tp_throws(static fn (): RndProgramEngine => $fiStateEngine->withFinalItemStatus('1', $feId, 'done'), InvalidArgumentException::class, '非法 Final Item 状态'));
tp_check('未知 Final Item 更新拒绝', tp_throws(static fn (): RndProgramEngine => $fiStateEngine->withFinalItemStatus('1', 'FI404', 'in_progress'), InvalidArgumentException::class, 'Final Item 不存在'));
tp_check('未知程序 Final Item 更新拒绝', tp_throws(static fn (): RndProgramEngine => $fiStateEngine->withFinalItemStatus('404', $feId, 'in_progress'), InvalidArgumentException::class, '程序不存在'));
tp_check('Final Item 状态更新事件累计', count($stepVerified->timeline()) === 3 && count($waivedItemEngine->timeline()) === 2);

// ⑰ Final Item 度量 / 驾驶舱 / 健康度 -------------------------------------------
echo '⑰ Final Item 度量 / 驾驶舱 / 健康度' . PHP_EOL;
tp_check('无 Final Item 时度量为 0', $metrics['final_items_total'] === 0
    && $metrics['final_items_verified'] === 0 && $metrics['final_items_open'] === 0
    && $metrics['final_items_blocking'] === 0 && $metrics['final_items_overdue'] === 0);
$fiMetricProgramOne = rp_build('1', 'laptop', [
    'seed_final_items' => true,
    'program' => ['current_phase' => 'dvt'],
    'phase_status' => ['rfi' => 'approved', 'rfq' => 'approved', 'ko' => 'approved', 'evt' => 'approved', 'dvt' => 'gate_review'],
    'signoffs' => ['dvt' => ['qa' => true, 'dqa' => true]],
    'final_item_status' => [
        rp_final_item_id('1', 'laptop', 'dvt', 'ME design') => 'verified',
        rp_final_item_id('1', 'laptop', 'dvt', 'Power design') => 'verified',
        rp_final_item_id('1', 'laptop', 'dvt', 'EE design') => 'waived',
    ],
    'final_item_due' => [rp_final_item_id('1', 'laptop', 'dvt', 'Layout design') => '2026-01-01'],
    'final_item_note' => [rp_final_item_id('1', 'laptop', 'dvt', 'EE design') => '客户同意豁免'],
]);
$fiMetricsSnapshot = rp_merge(
    $fiMetricProgramOne,
    rp_build('2', 'phone'),
    rp_build('3', 'automotive', ['seed_final_items' => true]),
    rp_build('4', 'appliance', ['seed_final_items' => true])
);
$fiMetricsEngine = new RndProgramEngine($fiMetricsSnapshot, $now);
$fiMetrics = $fiMetricsEngine->metrics();
$fiExpected = ['verified' => 0, 'open' => 0, 'waived' => 0, 'overdue' => 0, 'blocking' => 0];
foreach ($fiMetricsSnapshot['final_items'] as $fiRow) {
    if ($fiRow['status'] === 'verified') {
        $fiExpected['verified']++;
        continue;
    }
    if ($fiRow['status'] === 'waived') {
        $fiExpected['waived']++;
        continue;
    }
    $fiExpected['open']++;
    if ($fiRow['is_block_gate']) {
        $fiExpected['blocking']++;
    }
    if ($fiRow['due_date'] !== null && strtotime($fiRow['due_date'] . ' 23:59:59') < strtotime($now)) {
        $fiExpected['overdue']++;
    }
}
tp_check('Final Item 度量计数', $fiMetrics['final_items_total'] === 51
    && $fiMetrics['final_items_total'] === count($fiMetricsSnapshot['final_items'])
    && $fiMetrics['final_items_verified'] === $fiExpected['verified']
    && $fiMetrics['final_items_verified'] === 2
    && $fiMetrics['final_items_waived'] === $fiExpected['waived']
    && $fiMetrics['final_items_open'] === $fiExpected['open']
    && $fiMetrics['final_items_blocking'] === $fiExpected['blocking']
    && $fiMetrics['final_items_overdue'] === $fiExpected['overdue']
    && $fiMetrics['final_items_overdue'] === 1);
tp_check('Final Item 度量按行业过滤', $fiMetricsEngine->metrics('laptop')['final_items_total'] === 18
    && $fiMetricsEngine->metrics('laptop')['final_items_verified'] === 2
    && $fiMetricsEngine->metrics('phone')['final_items_total'] === 0);
$fiDashboard = $fiMetricsEngine->dashboard();
$fiRiskTypes = array_column($fiDashboard['risks'], 'type');
tp_check('驾驶舱风险 Final Item 类型', in_array('final_item_blocked', $fiRiskTypes, true)
    && in_array('final_item_overdue', $fiRiskTypes, true));
tp_check('驾驶舱顶层 Final Item KPI', $fiDashboard['final_items_total'] === 51
    && $fiDashboard['final_items_verified'] === 2
    && $fiDashboard['final_items_open'] === 48
    && $fiDashboard['final_items_overdue'] === 1
    && $fiDashboard['final_items_blocking'] === 48
    && $fiDashboard['final_items_blocking_current'] === 1
    && $fiDashboard['final_items'] === [
        'total' => 51, 'verified' => 2, 'open' => 48, 'waived' => 1,
        'overdue' => 1, 'blocking' => 48, 'blocking_current' => 1, 'completion' => 4,
    ]);
$fiRiskValid = false;
foreach ($fiDashboard['risks'] as $fiRisk) {
    if ($fiRisk['type'] === 'final_item_blocked' && (string) $fiRisk['program_id'] === '1') {
        $fiRiskValid = str_contains((string) $fiRisk['message'], 'Final Design Item');
    }
}
tp_check('驾驶舱 Final Item 风险字段完整', $fiRiskValid);
$fiGateQueueProgram = null;
foreach ($fiDashboard['gate_queue'] as $queueRow) {
    if ((string) $queueRow['program_id'] === '1') {
        $fiGateQueueProgram = $queueRow;
    }
}
tp_check('门禁队列计入 Final Item 阻断', $fiGateQueueProgram !== null
    && $fiGateQueueProgram['ready'] === false
    && $fiGateQueueProgram['blockers'] === count($fiMetricsEngine->gateReadiness('1', 'dvt')['blockers'])
    && $fiGateQueueProgram['blockers'] >= 1);
$fiFinalSeedEngine = new RndProgramEngine(rp_build('1', 'laptop', [
    'seed_final_items' => true,
    'program' => ['current_phase' => 'dvt'],
]), $now);
$fiSeedHealth = $fiFinalSeedEngine->programHealth('1');
tp_check('健康度仅对当前阶段 Final Item 阻断项扣分（DVT 4 项 -20）', $fiSeedHealth['score'] === 80
    && $fiSeedHealth['level'] === 'healthy'
    && str_contains(implode('|', $fiSeedHealth['reasons']), 'Final Item'));
$fiFutureHealth = (new RndProgramEngine(rp_build('1', 'laptop', [
    'seed_final_items' => true,
]), $now))->programHealth('1');
tp_check('未来阶段 Final Item 不扣健康度（RFI 当前阶段）', $fiFutureHealth['score'] === 100
    && !str_contains(implode('|', $fiFutureHealth['reasons']), 'Final Item'));
$fiClampHealth = (new RndProgramEngine(rp_build('1', 'laptop', [
    'seed_final_items' => true,
    'program' => ['pm_owner' => '', 'current_phase' => 'dvt'],
]), $now))->programHealth('1');
tp_check('健康度扣分叠加（Final Item + 无 PM = 70 watch）', $fiClampHealth['score'] === 70 && $fiClampHealth['level'] === 'watch');
$fiAllClosedEngine = rp_verify_final_items($fiFinalSeedEngine, '1', $fiFinalSeedEngine->finalItems('1'));
tp_check('Final Item 全部闭环后健康度 100', $fiAllClosedEngine->programHealth('1')['score'] === 100);

// ⑱ Final Item 构造校验 --------------------------------------------------------
echo '⑱ Final Item 构造校验' . PHP_EOL;
$fiBaseSnapshot = rp_build('1', 'laptop', ['seed_final_items' => true]);
$firstFinalRow = $fiBaseSnapshot['final_items'][0];
tp_check('重复 Final Item id 拒绝', tp_throws(static fn (): RndProgramEngine => new RndProgramEngine(
    rp_append_row($fiBaseSnapshot, 'final_items', $firstFinalRow),
    $now
), InvalidArgumentException::class, '重复'));
tp_check('非法 Final Item 阶段拒绝', tp_throws(static fn (): RndProgramEngine => new RndProgramEngine(
    rp_patch_row($fiBaseSnapshot, 'final_items', 0, ['stage' => 'evt']),
    $now
), InvalidArgumentException::class, '非法 Final Item 阶段'));
tp_check('非法 Final Item 类型拒绝', tp_throws(static fn (): RndProgramEngine => new RndProgramEngine(
    rp_patch_row($fiBaseSnapshot, 'final_items', 0, ['item_type' => 'x']),
    $now
), InvalidArgumentException::class, '类型非法'));
tp_check('非法 Final Item 职能拒绝', tp_throws(static fn (): RndProgramEngine => new RndProgramEngine(
    rp_patch_row($fiBaseSnapshot, 'final_items', 0, ['owner_discipline' => 'zz']),
    $now
), InvalidArgumentException::class, '非法职能'));
tp_check('非法 Final Item 状态拒绝', tp_throws(static fn (): RndProgramEngine => new RndProgramEngine(
    rp_patch_row($fiBaseSnapshot, 'final_items', 0, ['status' => 'done']),
    $now
), InvalidArgumentException::class, '状态非法'));
tp_check('Final Item 引用不存在程序拒绝', tp_throws(static fn (): RndProgramEngine => new RndProgramEngine(
    rp_patch_row($fiBaseSnapshot, 'final_items', 0, ['program_id' => '404']),
    $now
), InvalidArgumentException::class, '程序不存在'));
tp_check('非法 Final Item 证据类型拒绝', tp_throws(static fn (): RndProgramEngine => new RndProgramEngine(
    rp_patch_row($fiBaseSnapshot, 'final_items', 0, ['evidence_type' => 'photo']),
    $now
), InvalidArgumentException::class, '证据类型非法'));
tp_check('Final Item 日期格式非法拒绝', tp_throws(static fn (): RndProgramEngine => new RndProgramEngine(
    rp_patch_row($fiBaseSnapshot, 'final_items', 0, ['due_date' => '2026/01/01']),
    $now
), InvalidArgumentException::class, '日期格式非法'));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
