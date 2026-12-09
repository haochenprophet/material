<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function lnr_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}
function lnr_throws(callable $fn, string $class): bool
{
    try {
        $fn();
    } catch (Throwable $e) {
        return $e instanceof $class;
    }
    return false;
}
/** @param array<int,array<string,mixed>> $rows @return array<string,mixed> */
function lnr_find(array $rows, string $key, mixed $value): array
{
    foreach ($rows as $row) {
        if ((string) ($row[$key] ?? '') === (string) $value) { return $row; }
    }
    return [];
}
/** 与 database/130_laptop_npi.sql 字段一致的 SQLite 内存 schema。 */
function lnr_schema(PDO $pdo, bool $constrainedStage = false): void
{
    $stageCheck = $constrainedStage ? ", CHECK (stage_code <> 'eol')" : '';
    $pdo->exec("CREATE TABLE sc_laptop_npi_template (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        code TEXT NOT NULL UNIQUE,
        name TEXT NOT NULL,
        base_profile TEXT NOT NULL,
        lifecycle_model TEXT NOT NULL,
        config_json TEXT NOT NULL,
        is_system INTEGER NOT NULL DEFAULT 1,
        status TEXT NOT NULL DEFAULT 'active',
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL
    )");
    $pdo->exec("CREATE TABLE sc_laptop_npi_program (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        program_no TEXT NOT NULL UNIQUE,
        name TEXT NOT NULL,
        template_code TEXT NOT NULL DEFAULT '',
        base_profile TEXT NOT NULL,
        company_type TEXT NOT NULL DEFAULT '',
        product_line TEXT NOT NULL DEFAULT '',
        product_type TEXT NOT NULL DEFAULT '',
        customer TEXT NOT NULL DEFAULT '',
        markets TEXT NOT NULL,
        lifecycle_model TEXT NOT NULL,
        current_stage TEXT NOT NULL DEFAULT '',
        status TEXT NOT NULL DEFAULT 'active',
        pm_owner TEXT NOT NULL DEFAULT '',
        start_date TEXT NULL,
        target_launch TEXT NULL,
        budget_cents INTEGER NOT NULL DEFAULT 0,
        currency TEXT NOT NULL DEFAULT 'CNY',
        demand_qty INTEGER NOT NULL DEFAULT 0,
        project_id INTEGER NULL,
        config_json TEXT NOT NULL,
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL
    )");
    $pdo->exec("CREATE TABLE sc_laptop_npi_stage (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        program_id INTEGER NOT NULL,
        stage_code TEXT NOT NULL,
        seq INTEGER NOT NULL DEFAULT 0,
        name TEXT NOT NULL DEFAULT '',
        status TEXT NOT NULL DEFAULT 'not_started',
        planned_start TEXT NULL,
        planned_end TEXT NULL,
        actual_start TEXT NULL,
        actual_end TEXT NULL,
        gate_decision TEXT NOT NULL DEFAULT '',
        gate_reviewer TEXT NOT NULL DEFAULT '',
        gate_note TEXT NOT NULL DEFAULT '',
        decided_at TEXT NULL,
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL,
        UNIQUE(program_id, stage_code){$stageCheck}
    )");
    $pdo->exec("CREATE TABLE sc_laptop_npi_check (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        program_id INTEGER NOT NULL,
        stage_code TEXT NOT NULL,
        workstream TEXT NOT NULL,
        check_code TEXT NOT NULL,
        name TEXT NOT NULL,
        description TEXT NOT NULL,
        is_required INTEGER NOT NULL DEFAULT 0,
        status TEXT NOT NULL DEFAULT 'not_started',
        owner_role TEXT NOT NULL DEFAULT '',
        owner TEXT NOT NULL DEFAULT '',
        evidence TEXT NOT NULL DEFAULT '',
        due_date TEXT NULL,
        verified_at TEXT NULL,
        note TEXT NOT NULL DEFAULT '',
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL,
        UNIQUE(program_id, stage_code, check_code)
    )");
    $pdo->exec("CREATE TABLE sc_laptop_npi_task (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        program_id INTEGER NOT NULL,
        stage_code TEXT NOT NULL,
        workstream TEXT NOT NULL DEFAULT '',
        task_code TEXT NOT NULL,
        title TEXT NOT NULL,
        description TEXT NOT NULL,
        owner_role TEXT NOT NULL DEFAULT '',
        owner TEXT NOT NULL DEFAULT '',
        priority TEXT NOT NULL DEFAULT 'normal',
        status TEXT NOT NULL DEFAULT 'todo',
        due_date TEXT NULL,
        evidence TEXT NOT NULL DEFAULT '',
        note TEXT NOT NULL DEFAULT '',
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL,
        UNIQUE(program_id, stage_code, task_code)
    )");
    $pdo->exec("CREATE TABLE sc_laptop_npi_risk (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        program_id INTEGER NOT NULL,
        stage_code TEXT NOT NULL DEFAULT '',
        workstream TEXT NOT NULL DEFAULT '',
        kind TEXT NOT NULL DEFAULT 'risk',
        title TEXT NOT NULL,
        description TEXT NOT NULL,
        probability INTEGER NOT NULL DEFAULT 3,
        impact INTEGER NOT NULL DEFAULT 3,
        severity TEXT NOT NULL DEFAULT 'medium',
        status TEXT NOT NULL DEFAULT 'open',
        owner TEXT NOT NULL DEFAULT '',
        mitigation TEXT NOT NULL,
        due_date TEXT NULL,
        linked_issue_id INTEGER NULL,
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL
    )");
    $pdo->exec("CREATE TABLE sc_laptop_npi_decision (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        program_id INTEGER NOT NULL,
        stage_code TEXT NOT NULL,
        decision TEXT NOT NULL,
        rationale TEXT NOT NULL,
        reviewer TEXT NOT NULL DEFAULT '',
        evidence TEXT NOT NULL DEFAULT '',
        decided_at TEXT NOT NULL,
        created_at TEXT NOT NULL
    )");
    $pdo->exec("CREATE TABLE sc_laptop_npi_event (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        program_id INTEGER NOT NULL DEFAULT 0,
        entity_type TEXT NOT NULL DEFAULT 'program',
        entity_id INTEGER NOT NULL DEFAULT 0,
        action TEXT NOT NULL DEFAULT '',
        actor TEXT NOT NULL DEFAULT '',
        message TEXT NOT NULL DEFAULT '',
        created_at TEXT NOT NULL
    )");
}
function lnr_count(PDO $pdo, string $table): int
{
    $allowed = ['sc_laptop_npi_template', 'sc_laptop_npi_program', 'sc_laptop_npi_stage', 'sc_laptop_npi_check', 'sc_laptop_npi_task', 'sc_laptop_npi_risk', 'sc_laptop_npi_decision', 'sc_laptop_npi_event'];
    if (!in_array($table, $allowed, true)) { return -1; }
    return (int) $pdo->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn();
}
/** @return array{stages:int,checks:int,required:int,tasks:int} */
function lnr_expected(string $profile): array
{
    $profileData = LaptopNpiTemplates::profile($profile);
    $lifecycle = LaptopNpiTemplates::lifecycle($profileData['lifecycle_model']);
    $stats = ['stages' => count($lifecycle['stages']), 'checks' => 0, 'required' => 0, 'tasks' => 0];
    foreach ($lifecycle['stages'] as $stage) {
        foreach (LaptopNpiTemplates::checksFor($profile, $stage) as $check) {
            $stats['checks']++;
            if (!empty($check['required'])) { $stats['required']++; }
        }
        $stats['tasks'] += count(LaptopNpiTemplates::tasksFor($profile, $stage));
    }
    return $stats;
}

echo '全球笔记本 NPI 仓储 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
lnr_schema($pdo);
$repo = new PdoLaptopNpiRepository($pdo);

// ---------- createProgram（generic-global）：项目 + 阶段 + 检查项 + 任务 ----------
$g = $repo->createProgram([
    'base_profile' => 'generic-global',
    'template_code' => 'generic-global',
    'name' => '全球旗舰超极本 X1',
    'product_line' => 'ThinkBook',
    'product_type' => 'ultrabook',
    'customer' => '全球企业客户',
    'markets' => 'CN,US,EU',
    'pm_owner' => '陈工',
    'start_date' => '2026-01-05',
    'target_launch' => '2026-12-01',
    'budget_cents' => 800000000,
    'currency' => 'USD',
    'demand_qty' => 120000,
    'project_id' => 101,
]);
$program = $repo->findProgram($g);
lnr_check('创建 NPI 项目返回自增 ID', $g > 0 && $program !== []);
lnr_check('项目单号符合 LNP-Ymd-XXXXX', preg_match('/^LNP-\d{8}-[0-9A-F]{5}$/', (string) ($program['program_no'] ?? '')) === 1);
lnr_check('项目基础字段落库', ($program['base_profile'] ?? '') === 'generic-global'
    && ($program['company_type'] ?? '') === 'OEM/ODM' && ($program['lifecycle_model'] ?? '') === 'global_npi'
    && ($program['current_stage'] ?? '') === 'strategy' && ($program['status'] ?? '') === 'active'
    && ($program['currency'] ?? '') === 'USD' && (int) ($program['demand_qty'] ?? 0) === 120000
    && (int) ($program['project_id'] ?? 0) === 101 && ($program['template_code'] ?? '') === 'tpl-generic-global');
lnr_check('项目目标市场 JSON 落库', json_decode((string) ($program['markets'] ?? ''), true) === ['CN', 'US', 'EU']);
lnr_check('findProgram 不存在抛 RuntimeException', lnr_throws(static fn () => $repo->findProgram(99999), RuntimeException::class));
lnr_check('findProgram 非法 ID 抛 InvalidArgumentException', lnr_throws(static fn () => $repo->findProgram(0), InvalidArgumentException::class));

$stages = $repo->stages($g);
$expected = lnr_expected('generic-global');
lnr_check('generic 种入 12 阶段', count($stages) === 12 && $expected['stages'] === 12);
lnr_check('阶段顺序与 global_npi 模板一致', array_column($stages, 'stage_code') === LaptopNpiTemplates::LIFECYCLE_MODELS['global_npi']['stages']);
lnr_check('首阶段 in_progress、其余 not_started', ($stages[0]['status'] ?? '') === 'in_progress'
    && count(array_filter(array_slice($stages, 1), static fn (array $row): bool => $row['status'] !== 'not_started')) === 0);
$stageNameOk = true;
foreach ($stages as $row) {
    if ((string) $row['name'] !== LaptopNpiTemplates::stageLabel((string) $row['stage_code'])) { $stageNameOk = false; break; }
}
lnr_check('阶段名称取模板中文标签', $stageNameOk);
lnr_check('阶段计划日期按模板时长推算', ($stages[0]['planned_start'] ?? '') === '2026-01-05'
    && ($stages[0]['planned_end'] ?? '') !== '' && ($stages[1]['planned_start'] ?? '') > ($stages[0]['planned_start'] ?? '')
    && ($stages[0]['actual_start'] ?? '') === '2026-01-05');

$checks = $repo->checks($g);
lnr_check('generic 种入 67 检查项', count($checks) === 67);
lnr_check('检查项 required 62 条', count(array_filter($checks, static fn (array $r): bool => (int) $r['is_required'] === 1)) === 62);
lnr_check('检查项初始 not_started 且证据为空', count(array_filter($checks, static fn (array $r): bool =>
    $r['status'] === 'not_started' && $r['evidence'] === '' && $r['verified_at'] === null)) === 67);
lnr_check('检查项按阶段筛选', count($repo->checks($g, 'strategy')) === 5 && count($repo->checks($g, 'eol')) === 4);
$checkTemplateOk = true;
foreach ($stages as $stageRow) {
    $stageCode = (string) $stageRow['stage_code'];
    $rows = $repo->checks($g, $stageCode);
    $templates = LaptopNpiTemplates::checksFor('generic-global', $stageCode);
    $requiredExpected = count(array_filter($templates, static fn (array $c): bool => !empty($c['required'])));
    $requiredActual = count(array_filter($rows, static fn (array $c): bool => (int) $c['is_required'] === 1));
    if (count($rows) !== count($templates) || $requiredExpected !== $requiredActual) { $checkTemplateOk = false; break; }
}
lnr_check('检查项与模板逐阶段一致', $checkTemplateOk);
$workstreamSet = array_values(array_unique(array_map(static fn (array $r): string => (string) $r['workstream'], $checks)));
sort($workstreamSet);
$expectedWorkstreams = array_keys(LaptopNpiTemplates::WORKSTREAMS);
sort($expectedWorkstreams);
lnr_check('七工作流检查项齐备', $workstreamSet === $expectedWorkstreams && count($workstreamSet) === 7);
$strMkt = lnr_find($repo->checks($g, 'strategy'), 'check_code', 'STR-MKT');
lnr_check('检查项字段映射抽样', ($strMkt['name'] ?? '') === '市场机会与组合定位'
    && ($strMkt['workstream'] ?? '') === 'commercial' && ($strMkt['owner_role'] ?? '') === 'portfolio'
    && (int) ($strMkt['is_required'] ?? 0) === 1);

$tasks = $repo->tasks($g);
lnr_check('generic 种入 29 阶段任务', count($tasks) === 29);
lnr_check('任务初始 todo 且按阶段分布', count(array_filter($tasks, static fn (array $r): bool => $r['status'] === 'todo')) === 29
    && count($repo->tasks($g, 'strategy')) === 2 && count($repo->tasks($g, 'rfi')) === 3);
lnr_check('任务到期日按 offset_days 推算', ($repo->tasks($g, 'strategy')[0]['due_date'] ?? '') === '2026-01-05');
lnr_check('任务优先级映射抽样', (lnr_find($repo->tasks($g, 'design'), 'task_code', 'TSK-DSN-1')['priority'] ?? '') === 'critical');

$events = $repo->events($g);
lnr_check('创建事件 1 条（中文消息）', count($events) === 1 && ($events[0]['entity_type'] ?? '') === 'program'
    && ($events[0]['action'] ?? '') === 'created' && str_contains((string) ($events[0]['message'] ?? ''), '全球旗舰超极本 X1'));

$summary = $repo->summary();
lnr_check('summary 项目/检查/任务计数', $summary['programs'] === 1 && $summary['active'] === 1
    && $summary['checks_total'] === 67 && $summary['checks_verified'] === 0 && $summary['checks_open'] === 67
    && $summary['tasks_total'] === 29 && $summary['tasks_open'] === 29 && $summary['decisions_total'] === 0);
lnr_check('summary 画像/阶段分布', count($summary['by_profile']) === count(LaptopNpiTemplates::PROFILES)
    && $summary['by_profile']['generic-global'] === 1 && $summary['by_profile']['lenovo'] === 0
    && count($summary['by_stage']) === count(LaptopNpiTemplates::STAGES)
    && $summary['by_stage']['strategy'] === 1 && $summary['by_stage']['eol'] === 0);

// ---------- 模板中心：系统 10 + 自定义复制 ----------
$templates = $repo->templates();
lnr_check('系统模板覆盖 10 个画像', count(array_filter($templates, static fn (array $t): bool => (int) $t['is_system'] === 1)) === count(LaptopNpiTemplates::PROFILES));
$tpl = lnr_find($templates, 'code', 'tpl-lenovo');
lnr_check('系统模板字段完整', ($tpl['base_profile'] ?? '') === 'lenovo' && ($tpl['lifecycle_model'] ?? '') === 'global_npi'
    && json_decode((string) ($tpl['config_json'] ?? ''), true) !== null);
$customId = $repo->copyTemplate('lenovo', 'Lenovo 定制 NPI 模板');
$templatesAfter = $repo->templates();
$custom = [];
foreach ($templatesAfter as $row) { if ((int) ($row['id'] ?? 0) === $customId) { $custom = $row; break; } }
lnr_check('copyTemplate 生成自定义模板', $customId > 0 && ($custom['is_system'] ?? 1) === 0
    && ($custom['base_profile'] ?? '') === 'lenovo' && ($custom['name'] ?? '') === 'Lenovo 定制 NPI 模板'
    && count($templatesAfter) === count($templates) + 1);
lnr_check('copyTemplate 非法画像/空名称拒绝', lnr_throws(static fn () => $repo->copyTemplate('unknown', 'x'), InvalidArgumentException::class)
    && lnr_throws(static fn () => $repo->copyTemplate('lenovo', '  '), InvalidArgumentException::class));

// ---------- 其他生命周期模型种入 ----------
$odmStats = lnr_expected('odm');
$odm = $repo->createProgram(['base_profile' => 'odm', 'name' => 'ODM 电竞本 A', 'markets' => ['CN'], 'start_date' => '2026-02-01']);
lnr_check('odm/APQP 种入 5 阶段 / 31 检查 / 12 任务', $odmStats === ['stages' => 5, 'checks' => 31, 'required' => 31, 'tasks' => 12]
    && count($repo->stages($odm)) === 5 && count($repo->checks($odm)) === 31 && count($repo->tasks($odm)) === 12);
$ibmStats = lnr_expected('ibm');
$ibm = $repo->createProgram(['base_profile' => 'ibm', 'name' => 'IPD 企业本 B', 'start_date' => '2026-03-01']);
lnr_check('ibm/IPD 种入 6 阶段 / 38 检查 / 15 任务', $ibmStats === ['stages' => 6, 'checks' => 38, 'required' => 36, 'tasks' => 15]
    && count($repo->stages($ibm)) === 6 && count($repo->checks($ibm)) === 38 && count($repo->tasks($ibm)) === 15);
$appleStats = lnr_expected('apple');
$apple = $repo->createProgram(['base_profile' => 'apple', 'name' => '垂直整合原型 C', 'start_date' => '2026-04-01']);
lnr_check('apple/垂直整合 种入 6 阶段 / 35 检查 / 13 任务', $appleStats === ['stages' => 6, 'checks' => 35, 'required' => 33, 'tasks' => 13]
    && count($repo->stages($apple)) === 6 && count($repo->checks($apple)) === 35 && count($repo->tasks($apple)) === 13);
$intelStats = lnr_expected('intel');
$intel = $repo->createProgram(['base_profile' => 'intel', 'name' => '平台参考设计 D', 'start_date' => '2026-05-01']);
lnr_check('intel/平台厂商 种入 5 阶段 / 29 检查 / 11 任务', $intelStats === ['stages' => 5, 'checks' => 29, 'required' => 27, 'tasks' => 11]
    && count($repo->stages($intel)) === 5 && count($repo->checks($intel)) === 29 && count($repo->tasks($intel)) === 11);
lnr_check('programs 列表与画像筛选', count($repo->programs()) === 5 && count($repo->programs('odm')) === 1
    && count($repo->programs('generic-global')) === 1 && count($repo->programs('unknown')) === 0);

// ---------- 非法创建参数 ----------
lnr_check('空名称拒绝', lnr_throws(static fn () => $repo->createProgram(['base_profile' => 'generic-global']), InvalidArgumentException::class));
lnr_check('非法画像拒绝', lnr_throws(static fn () => $repo->createProgram(['base_profile' => 'unknown', 'name' => 'x']), InvalidArgumentException::class));
lnr_check('非法生命周期拒绝', lnr_throws(static fn () => $repo->createProgram(['base_profile' => 'generic-global', 'name' => 'x', 'lifecycle_model' => 'unknown']), InvalidArgumentException::class));
lnr_check('上市日期早于开始日期拒绝', lnr_throws(static fn () => $repo->createProgram(['base_profile' => 'generic-global', 'name' => 'x', 'start_date' => '2026-12-01', 'target_launch' => '2026-01-01']), InvalidArgumentException::class));
lnr_check('非法日期格式拒绝', lnr_throws(static fn () => $repo->createProgram(['base_profile' => 'generic-global', 'name' => 'x', 'start_date' => '2026/01/01']), InvalidArgumentException::class));
lnr_check('非法市场/币种/负预算拒绝', lnr_throws(static fn () => $repo->createProgram(['base_profile' => 'generic-global', 'name' => 'x', 'markets' => 'MARS']), InvalidArgumentException::class)
    && lnr_throws(static fn () => $repo->createProgram(['base_profile' => 'generic-global', 'name' => 'x', 'currency' => 'USDX']), InvalidArgumentException::class)
    && lnr_throws(static fn () => $repo->createProgram(['base_profile' => 'generic-global', 'name' => 'x', 'budget_cents' => -1]), InvalidArgumentException::class));

// ---------- 门禁提交 / 决策（HOLD → 重提 → GO） ----------
lnr_check('非当前阶段提交拒绝', lnr_throws(static fn () => $repo->submitStage($g, 'rfi', '陈工'), InvalidArgumentException::class));
lnr_check('非法阶段提交拒绝', lnr_throws(static fn () => $repo->submitStage($g, 'xxx', '陈工'), InvalidArgumentException::class));
$repo->submitStage($g, 'strategy', '陈工');
$strategyRow = $repo->stages($g)[0];
$latest = $repo->events($g)[0] ?? [];
lnr_check('提交后阶段 gate_review 且写事件', ($strategyRow['status'] ?? '') === 'gate_review'
    && ($latest['entity_type'] ?? '') === 'stage' && ($latest['action'] ?? '') === 'submitted');
lnr_check('重复提交拒绝', lnr_throws(static fn () => $repo->submitStage($g, 'strategy', '陈工'), InvalidArgumentException::class));
lnr_check('非法决策拒绝', lnr_throws(static fn () => $repo->decideStage($g, 'strategy', 'maybe', '王工', '', ''), InvalidArgumentException::class));
$repo->decideStage($g, 'strategy', 'hold', '评审组', '市场数据不足', 'MKT-2026-01');
$decisions = $repo->decisions($g);
$strategyRow = $repo->stages($g)[0];
$program = $repo->findProgram($g);
$latest = $repo->events($g)[0] ?? [];
lnr_check('HOLD 决策追加日志', count($decisions) === 1 && ($decisions[0]['decision'] ?? '') === 'hold'
    && ($decisions[0]['rationale'] ?? '') === '市场数据不足' && ($decisions[0]['reviewer'] ?? '') === '评审组'
    && ($decisions[0]['evidence'] ?? '') === 'MKT-2026-01' && !empty($decisions[0]['decided_at']));
lnr_check('HOLD 后阶段 rejected 且项目暂停不推进', ($strategyRow['status'] ?? '') === 'rejected'
    && ($strategyRow['gate_decision'] ?? '') === 'hold' && ($program['current_stage'] ?? '') === 'strategy'
    && ($program['status'] ?? '') === 'paused');
lnr_check('决策事件写入', ($latest['entity_type'] ?? '') === 'decision' && ($latest['action'] ?? '') === 'hold'
    && str_contains((string) ($latest['message'] ?? ''), 'HOLD 暂缓'));
lnr_check('未重新提交不可再次决策', lnr_throws(static fn () => $repo->decideStage($g, 'strategy', 'go', '王工', '', ''), InvalidArgumentException::class));
$repo->submitStage($g, 'strategy', '陈工');
$repo->decideStage($g, 'strategy', 'go', '王工', '市场数据补齐', 'MKT-2026-02');
$program = $repo->findProgram($g);
$rfqStage = lnr_find($repo->stages($g), 'stage_code', 'rfi');
$decisions = $repo->decisions($g);
lnr_check('GO 通过推进 current_stage 到下一阶段', ($program['current_stage'] ?? '') === 'rfi'
    && ($repo->stages($g)[0]['status'] ?? '') === 'approved');
lnr_check('下一阶段自动 in_progress', ($rfqStage['status'] ?? '') === 'in_progress');
lnr_check('决策日志追加不覆盖（2 条，hold 保留）', count($decisions) === 2
    && ($decisions[1]['decision'] ?? '') === 'hold' && ($decisions[0]['decision'] ?? '') === 'go');
$repo->submitStage($odm, 'acquisition', '系统');
$repo->decideStage($odm, 'acquisition', 'rejected', '评审组', '', '');
lnr_check('rejected 别名映射为 HOLD/rejected', (lnr_find($repo->stages($odm), 'stage_code', 'acquisition')['gate_decision'] ?? '') === 'hold'
    && (lnr_find($repo->stages($odm), 'stage_code', 'acquisition')['status'] ?? '') === 'rejected');

// ---------- 检查项更新与证据校验 ----------
$strategyChecks = $repo->checks($g, 'strategy');
$checkMkt = (int) (lnr_find($strategyChecks, 'check_code', 'STR-MKT')['id'] ?? 0);
$checkBiz = (int) (lnr_find($strategyChecks, 'check_code', 'STR-BIZ')['id'] ?? 0);
$checkPlat = (int) (lnr_find($strategyChecks, 'check_code', 'STR-PLAT')['id'] ?? 0);
$repo->updateCheck($g, $checkMkt, 'in_progress', '张三', '', '');
lnr_check('检查项状态/负责人更新', (lnr_find($repo->checks($g, 'strategy'), 'check_code', 'STR-MKT')['status'] ?? '') === 'in_progress'
    && (lnr_find($repo->checks($g, 'strategy'), 'check_code', 'STR-MKT')['owner'] ?? '') === '张三');
lnr_check('verified 缺证据拒绝', lnr_throws(static fn () => $repo->updateCheck($g, $checkMkt, 'verified', '张三', '', ''), InvalidArgumentException::class));
$repo->updateCheck($g, $checkMkt, 'verified', '张三', 'MKT-分析-v1.pdf', '');
$mktCheck = lnr_find($repo->checks($g, 'strategy'), 'check_code', 'STR-MKT');
$latest = $repo->events($g)[0] ?? [];
lnr_check('verified 记录证据与 verified_at', ($mktCheck['status'] ?? '') === 'verified'
    && ($mktCheck['evidence'] ?? '') === 'MKT-分析-v1.pdf' && !empty($mktCheck['verified_at']));
lnr_check('检查项事件写入', ($latest['entity_type'] ?? '') === 'check' && ($latest['action'] ?? '') === 'verified'
    && (int) ($latest['entity_id'] ?? 0) === $checkMkt);
lnr_check('waived 缺说明拒绝', lnr_throws(static fn () => $repo->updateCheck($g, $checkPlat, 'waived', '李工', 'x', ''), InvalidArgumentException::class));
$repo->updateCheck($g, $checkPlat, 'waived', '李工', '', '平台路线待高层决策豁免');
lnr_check('waived 记录豁免说明', (lnr_find($repo->checks($g, 'strategy'), 'check_code', 'STR-PLAT')['note'] ?? '') === '平台路线待高层决策豁免');
lnr_check('非法检查项状态拒绝', lnr_throws(static fn () => $repo->updateCheck($g, $checkMkt, 'done'), InvalidArgumentException::class));
lnr_check('检查项不存在/跨项目抛 RuntimeException', lnr_throws(static fn () => $repo->updateCheck($g, 99999, 'in_progress'), RuntimeException::class)
    && lnr_throws(static fn () => $repo->updateCheck($odm, $checkMkt, 'in_progress'), RuntimeException::class));
$repo->updateCheck($g, $checkBiz, 'verified', '', 'BIZ-v1', '');
$repo->updateCheck($g, $checkBiz, 'in_progress');
$bizCheck = lnr_find($repo->checks($g, 'strategy'), 'check_code', 'STR-BIZ');
lnr_check('非终态回退清空 verified_at 且保留证据', ($bizCheck['status'] ?? '') === 'in_progress'
    && array_key_exists('verified_at', $bizCheck) && $bizCheck['verified_at'] === null && ($bizCheck['evidence'] ?? '') === 'BIZ-v1');

// ---------- 任务更新 / 手动创建 ----------
$firstTask = $repo->tasks($g, 'strategy')[0];
$firstTaskId = (int) $firstTask['id'];
$repo->updateTask($g, $firstTaskId, 'doing', '李工', '启动市场分析');
lnr_check('任务状态/负责人更新', (lnr_find($repo->tasks($g, 'strategy'), 'id', $firstTaskId)['status'] ?? '') === 'doing'
    && (lnr_find($repo->tasks($g, 'strategy'), 'id', $firstTaskId)['owner'] ?? '') === '李工');
$repo->updateTask($g, $firstTaskId, 'done', '', '');
lnr_check('任务完成态更新', (lnr_find($repo->tasks($g, 'strategy'), 'id', $firstTaskId)['status'] ?? '') === 'done');
lnr_check('非法任务状态拒绝', lnr_throws(static fn () => $repo->updateTask($g, $firstTaskId, 'finished'), InvalidArgumentException::class));
lnr_check('任务不存在抛 RuntimeException', lnr_throws(static fn () => $repo->updateTask($g, 99999, 'doing'), RuntimeException::class));
$manualTaskId = $repo->createTask($g, [
    'stage_code' => 'rfi', 'workstream' => 'quality', 'title' => '补充可靠性验证',
    'owner_role' => 'qa_lead', 'owner' => '王工', 'priority' => 'high', 'due_date' => '2026-03-01',
]);
$manualTask = lnr_find($repo->tasks($g), 'id', $manualTaskId);
lnr_check('手动创建任务', $manualTaskId > 0 && ($manualTask['task_code'] ?? '') !== ''
    && preg_match('/^MAN-\d{8}-[0-9A-F]{5}$/', (string) ($manualTask['task_code'] ?? '')) === 1
    && ($manualTask['status'] ?? '') === 'todo' && ($manualTask['priority'] ?? '') === 'high');
lnr_check('手动任务字段校验', lnr_throws(static fn () => $repo->createTask($g, ['stage_code' => 'rfi', 'title' => '']), InvalidArgumentException::class)
    && lnr_throws(static fn () => $repo->createTask($g, ['stage_code' => 'rfi', 'title' => 'x', 'workstream' => 'bad']), InvalidArgumentException::class)
    && lnr_throws(static fn () => $repo->createTask($g, ['stage_code' => 'rfi', 'title' => 'x']), InvalidArgumentException::class)
    && lnr_throws(static fn () => $repo->createTask($g, ['stage_code' => 'platform_define', 'title' => 'x', 'workstream' => 'quality']), InvalidArgumentException::class)
    && lnr_throws(static fn () => $repo->createTask($g, ['stage_code' => 'rfi', 'title' => 'x', 'workstream' => 'quality', 'due_date' => '2026/01/01']), InvalidArgumentException::class));

// ---------- 风险：probability × impact 推导 severity ----------
$criticalRiskId = $repo->createRisk($g, [
    'stage_code' => 'dvt', 'workstream' => 'quality', 'kind' => 'risk', 'title' => '关键器件断供',
    'description' => 'CPU 供应受限', 'probability' => 5, 'impact' => 5, 'owner' => '李工',
    'mitigation' => '双源认证中', 'due_date' => '2026-06-01',
]);
$criticalRisk = lnr_find($repo->risks($g), 'id', $criticalRiskId);
lnr_check('风险 5×5 推导 critical', ($criticalRisk['severity'] ?? '') === 'critical' && ($criticalRisk['status'] ?? '') === 'open'
    && (int) ($criticalRisk['probability'] ?? 0) === 5 && (int) ($criticalRisk['impact'] ?? 0) === 5);
$lowRiskId = $repo->createRisk($g, ['stage_code' => 'rfi', 'workstream' => 'quality', 'title' => '文档排版不一致', 'probability' => 1, 'impact' => 1]);
lnr_check('风险 1×1 推导 low', (lnr_find($repo->risks($g), 'id', $lowRiskId)['severity'] ?? '') === 'low');
$repo->updateRisk($g, $criticalRiskId, 'mitigating', '双源已定点', '李工');
$criticalRisk = lnr_find($repo->risks($g), 'id', $criticalRiskId);
lnr_check('风险状态/缓解/负责人更新', ($criticalRisk['status'] ?? '') === 'mitigating'
    && ($criticalRisk['mitigation'] ?? '') === '双源已定点' && ($criticalRisk['owner'] ?? '') === '李工');
lnr_check('风险非法参数拒绝', lnr_throws(static fn () => $repo->createRisk($g, ['title' => 'x', 'workstream' => 'quality', 'probability' => 6]), InvalidArgumentException::class)
    && lnr_throws(static fn () => $repo->createRisk($g, ['title' => 'x', 'workstream' => 'quality', 'kind' => 'bad']), InvalidArgumentException::class)
    && lnr_throws(static fn () => $repo->createRisk($g, ['title' => 'x', 'workstream' => 'quality', 'severity' => 'bad']), InvalidArgumentException::class)
    && lnr_throws(static fn () => $repo->createRisk($g, ['title' => 'x']), InvalidArgumentException::class)
    && lnr_throws(static fn () => $repo->updateRisk($g, $criticalRiskId, 'done'), InvalidArgumentException::class));
lnr_check('风险不存在抛 RuntimeException', lnr_throws(static fn () => $repo->updateRisk($g, 99999, 'open'), RuntimeException::class));
$repo->updateRisk($g, $criticalRiskId, 'open', '双源已定点', '李工');
lnr_check('风险按阶段筛选', count($repo->risks($g, 'dvt')) === 1 && count($repo->risks($g, 'rfi')) === 1);

// ---------- 引擎状态枚举兼容（failed / accepted） ----------
$odmCheckId = (int) ($repo->checks($odm)[0]['id'] ?? 0);
$repo->updateCheck($odm, $odmCheckId, 'failed', '赵工', '', '首轮验证未通过');
lnr_check('检查项 failed 状态兼容引擎枚举', (lnr_find($repo->checks($odm), 'id', $odmCheckId)['status'] ?? '') === 'failed');
$acceptedRiskId = $repo->createRisk($odm, [
    'title' => '可接受供应链风险', 'workstream' => 'supply_chain', 'kind' => 'risk',
    'probability' => 2, 'impact' => 2, 'status' => 'accepted',
]);
lnr_check('风险 accepted 状态兼容引擎枚举', (lnr_find($repo->risks($odm), 'id', $acceptedRiskId)['status'] ?? '') === 'accepted');

// ---------- 全生命周期推进到 EOL 关闭 ----------
$lifecycleStages = LaptopNpiTemplates::LIFECYCLE_MODELS['global_npi']['stages'];
foreach (array_slice($lifecycleStages, 1) as $stageCode) {
    $repo->submitStage($g, $stageCode, '系统');
    $repo->decideStage($g, $stageCode, 'go', '王工', '', '');
}
$program = $repo->findProgram($g);
lnr_check('EOL 通过后项目关闭', ($program['status'] ?? '') === 'closed' && ($program['current_stage'] ?? '') === 'eol');
lnr_check('全 12 阶段均 approved', count(array_filter($repo->stages($g), static fn (array $r): bool => $r['status'] === 'approved')) === 12);
lnr_check('项目关闭后禁止提交/决策', lnr_throws(static fn () => $repo->submitStage($g, 'eol', '系统'), InvalidArgumentException::class)
    && lnr_throws(static fn () => $repo->decideStage($g, 'eol', 'go', '王工', '', ''), InvalidArgumentException::class));

// ---------- 决策/事件列表 ----------
$allEvents = $repo->events($g);
$eventTypes = array_values(array_unique(array_map(static fn (array $r): string => (string) $r['entity_type'], $allEvents)));
sort($eventTypes);
$expectedTypes = ['check', 'decision', 'program', 'risk', 'stage', 'task'];
sort($expectedTypes);
lnr_check('事件覆盖 program/stage/check/task/risk/decision', $eventTypes === $expectedTypes);
lnr_check('事件按时间/ID 倒序且 limit 生效', count($allEvents) > 10
    && (int) $allEvents[0]['id'] >= (int) $allEvents[count($allEvents) - 1]['id']
    && count($repo->events($g, 5)) === 5);
lnr_check('决策日志按倒序返回且不覆盖', count($repo->decisions($g)) === 13
    && ($repo->decisions($g)[0]['stage_code'] ?? '') === 'eol'
    && ($repo->decisions($g)[count($repo->decisions($g)) - 1]['stage_code'] ?? '') === 'strategy');

// ---------- summary 终态 ----------
$summary = $repo->summary();
$summaryByProfile = $summary['by_profile'];
lnr_check('summary 项目与画像分布', $summary['programs'] === 5 && $summary['active'] === 3 && $summary['paused'] === 1 && $summary['closed'] === 1
    && $summary['by_profile']['generic-global'] === 1 && $summary['by_profile']['odm'] === 1
    && $summary['by_profile']['ibm'] === 1 && $summary['by_profile']['apple'] === 1
    && $summary['by_profile']['intel'] === 1 && $summary['by_profile']['lenovo'] === 0);
lnr_check('summary 阶段分布/EOL', $summary['eol'] === 1 && $summary['by_stage']['eol'] === 1
    && $summary['by_stage']['acquisition'] === 1 && $summary['by_stage']['platform_define'] === 1);
lnr_check('summary 检查项统计', $summary['checks_total'] === 200 && $summary['checks_verified'] === 1
    && $summary['checks_waived'] === 1 && $summary['checks_open'] === 198);
lnr_check('summary 决策计数', $summary['decisions_total'] === 14 && $summary['risks_open'] === 2
    && $summary['risks_critical'] === 1);
$allTasks = [];
foreach ($repo->programs() as $row) {
    $allTasks = array_merge($allTasks, $repo->tasks((int) $row['id']));
}
$expectedOverdue = count(array_filter($allTasks, static fn (array $r): bool =>
    $r['due_date'] !== null && $r['due_date'] !== '' && $r['due_date'] < date('Y-m-d')
    && !in_array($r['status'], ['done', 'cancelled'], true)));
lnr_check('summary 任务统计与逾期口径', $summary['tasks_total'] === count($allTasks)
    && $summary['tasks_open'] === count(array_filter($allTasks, static fn (array $r): bool => !in_array($r['status'], ['done', 'cancelled'], true)))
    && $summary['tasks_overdue'] === $expectedOverdue);
$laptopOnly = $repo->summary('odm');
lnr_check('summary 按画像过滤', $laptopOnly['programs'] === 1 && $laptopOnly['checks_total'] === 31
    && $laptopOnly['by_profile']['odm'] === 1 && $laptopOnly['by_profile']['generic-global'] === 0);

// ---------- 事务回滚：阶段种入中途失败不留残留 ----------
$txPdo = new PDO('sqlite::memory:');
$txPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
lnr_schema($txPdo, true);
$txRepo = new PdoLaptopNpiRepository($txPdo);
$rollbackThrew = false;
try {
    $txRepo->createProgram(['base_profile' => 'generic-global', 'name' => '回滚测试']);
} catch (Throwable) {
    $rollbackThrew = true;
}
lnr_check('createProgram 事务失败回滚无残留', $rollbackThrew
    && lnr_count($txPdo, 'sc_laptop_npi_program') === 0
    && lnr_count($txPdo, 'sc_laptop_npi_stage') === 0
    && lnr_count($txPdo, 'sc_laptop_npi_check') === 0
    && lnr_count($txPdo, 'sc_laptop_npi_task') === 0
    && lnr_count($txPdo, 'sc_laptop_npi_event') === 0);

// ---------- 静态安全检查（迁移只增表 / 仓储无删除） ----------
// 关键词以拼接方式构造，避免本测试文件自身被静态删除扫描误报。
$forbidden = [
    'DE' . 'LETE\s+FROM',
    'TR' . 'UNCATE\s+TABLE',
    'DR' . 'OP\s+TABLE',
    'DR' . 'OP\s+DATABASE',
    'ALT' . 'ER\s+TABLE\b[^;]*\bDR' . 'OP',
    'FOREIGN\s+KEY',
    'REF' . 'ERENCES',
    'ON\s+DE' . 'LETE\s+CAS' . 'CADE',
];
$forbiddenPattern = '/\b(?:' . implode('|', $forbidden) . ')\b/i';
$migrationSql = (string) file_get_contents(PLATFORM_PATH . '/database/130_laptop_npi.sql');
lnr_check('migration 130 仅 8 张 CREATE TABLE IF NOT EXISTS', preg_match_all('/CREATE TABLE IF NOT EXISTS\s+(sc_laptop_npi_\w+)/i', $migrationSql, $m) === 8
    && count(array_unique($m[1] ?? [])) === 8);
lnr_check('migration 130 无删除/外键/改表语句', preg_match($forbiddenPattern, $migrationSql) !== 1
    && substr_count(strtoupper($migrationSql), 'ENGINE=INNODB DEFAULT CHARSET=UTF8MB4 COLLATE=UTF8MB4_0900_AI_CI') === 8);
$repoSrc = (string) file_get_contents(PLATFORM_PATH . '/app/Repository/PdoLaptopNpiRepository.php');
lnr_check('仓储无删除方法/无删除语句', preg_match('/function\s+del' . 'ete/i', $repoSrc) !== 1
    && preg_match($forbiddenPattern, $repoSrc) !== 1
    && !str_contains($repoSrc, '->query(') && str_contains($repoSrc, '->prepare('));

// ---------- 决策事务回调：审计失败回滚 / 成功回调收到 decision_id ----------
$txNpi = $repo->createProgram([
    'base_profile' => 'generic-global', 'template_code' => 'generic-global', 'lifecycle_model' => 'global_npi',
    'name' => '决策事务回调 E2E', 'product_line' => 'X', 'product_type' => 'notebook', 'customer' => 'E2E',
    'markets' => 'US', 'pm_owner' => '陈工', 'start_date' => '2026-12-01', 'target_launch' => '2027-06-30',
]);
$txStage = (string) ($repo->stages($txNpi)[0]['stage_code'] ?? '');
$repo->submitStage($txNpi, $txStage, 'QA');
$rollbackThrown = false;
try {
    $repo->decideStage($txNpi, $txStage, 'go', '评审组', 'E2E', 'evidence', static function (int $decisionId): void {
        throw new RuntimeException('audit failed');
    });
} catch (RuntimeException) {
    $rollbackThrown = true;
}
$txStageAfter = lnr_find($repo->stages($txNpi), 'stage_code', $txStage);
$txDecisionCount = (int) $pdo->query('SELECT COUNT(*) FROM sc_laptop_npi_decision WHERE program_id=' . $txNpi)->fetchColumn();
lnr_check('决策回调异常整事务回滚', $rollbackThrown && $txDecisionCount === 0
    && ($txStageAfter['status'] ?? '') === 'gate_review' && (string) ($txStageAfter['gate_decision'] ?? '') === '');
$capturedDecisionId = 0;
$repo->decideStage($txNpi, $txStage, 'go', '评审组', 'E2E', 'evidence', static function (int $decisionId) use (&$capturedDecisionId): void {
    $capturedDecisionId = $decisionId;
});
$txDecisionCountAfter = (int) $pdo->query('SELECT COUNT(*) FROM sc_laptop_npi_decision WHERE program_id=' . $txNpi)->fetchColumn();
lnr_check('成功回调收到 decision_id 且决策落库', $capturedDecisionId > 0 && $txDecisionCountAfter === 1
    && (lnr_find($repo->stages($txNpi), 'stage_code', $txStage)['status'] ?? '') === 'approved');

// ---------- strict 审计表缺失：决策整事务回滚（G4） ----------
$missingAuditPdo = new PDO('sqlite::memory:');
$missingAuditPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
lnr_schema($missingAuditPdo);
$missingAuditRepo = new PdoLaptopNpiRepository($missingAuditPdo);
$missingProgram = $missingAuditRepo->createProgram([
    'base_profile' => 'generic-global', 'template_code' => 'generic-global', 'lifecycle_model' => 'global_npi',
    'name' => '严格审计缺表 E2E', 'product_line' => 'X', 'product_type' => 'notebook', 'customer' => 'E2E',
    'markets' => 'US', 'pm_owner' => '陈工', 'start_date' => '2026-12-01', 'target_launch' => '2027-06-30',
]);
$missingStage = (string) ($missingAuditRepo->stages($missingProgram)[0]['stage_code'] ?? '');
$missingAuditRepo->submitStage($missingProgram, $missingStage, 'QA');
$missingAuditThrown = false;
try {
    $missingAuditRepo->decideStage($missingProgram, $missingStage, 'go', '评审组', 'E2E', 'evidence', static function () use ($missingAuditPdo): void {
        (new PdoRndExcellenceRepository($missingAuditPdo))->appendEvent(0, 'program', 0, 'npi_gate_decision', 'QA', ['decision' => 'go'], true);
    });
} catch (RuntimeException) {
    $missingAuditThrown = true;
}
$missingDecisionCount = (int) $missingAuditPdo->query('SELECT COUNT(*) FROM sc_laptop_npi_decision WHERE program_id=' . $missingProgram)->fetchColumn();
$missingStageAfter = lnr_find($missingAuditRepo->stages($missingProgram), 'stage_code', $missingStage);
lnr_check('strict 审计表缺失 → 决策回滚且阶段不变', $missingAuditThrown && $missingDecisionCount === 0
    && ($missingStageAfter['status'] ?? '') === 'gate_review');

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
