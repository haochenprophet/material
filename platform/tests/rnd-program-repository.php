<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function rpr_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}
function rpr_throws(callable $fn, string $class): bool
{
    try {
        $fn();
    } catch (Throwable $e) {
        return $e instanceof $class;
    }
    return false;
}
/** @param array<int,array<string,mixed>> $rows @return array<string,mixed> */
function rpr_find(array $rows, string $key, mixed $value): array
{
    foreach ($rows as $row) {
        if ((string) ($row[$key] ?? '') === (string) $value) { return $row; }
    }
    return [];
}
/** 与 database/128_rnd_enterprise.sql + 129_rnd_final_item.sql 字段一致的 SQLite 内存 schema + 集成最小表。 */
function rpr_create_schema(PDO $pdo, bool $constrainedPhase = false, bool $constrainedFinalItem = false): void
{
    $phaseCheck = $constrainedPhase ? ", CHECK (phase <> 'eol')" : '';
    $finalItemCheck = $constrainedFinalItem ? ", CHECK (stage <> 'mp')" : '';
    $pdo->exec("CREATE TABLE sc_rnd_program (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        program_no TEXT NOT NULL UNIQUE,
        name TEXT NOT NULL DEFAULT '',
        industry TEXT NOT NULL DEFAULT '',
        product_type TEXT NOT NULL DEFAULT '',
        customer TEXT NOT NULL DEFAULT '',
        pm_owner TEXT NOT NULL DEFAULT '',
        status TEXT NOT NULL DEFAULT 'active',
        current_phase TEXT NOT NULL DEFAULT 'rfi',
        health_score INTEGER NOT NULL DEFAULT 0,
        start_date TEXT NULL,
        target_date TEXT NULL,
        budget_cents INTEGER NOT NULL DEFAULT 0,
        spent_cents INTEGER NOT NULL DEFAULT 0,
        project_id INTEGER NULL,
        description TEXT NOT NULL DEFAULT '',
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL
    )");
    $pdo->exec("CREATE TABLE sc_rnd_program_phase (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        program_id INTEGER NOT NULL,
        phase TEXT NOT NULL,
        seq INTEGER NOT NULL DEFAULT 0,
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
        UNIQUE(program_id, phase){$phaseCheck}
    )");
    $pdo->exec("CREATE TABLE sc_rnd_program_discipline (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        program_id INTEGER NOT NULL,
        phase TEXT NOT NULL,
        discipline TEXT NOT NULL,
        status TEXT NOT NULL DEFAULT 'not_started',
        owner TEXT NOT NULL DEFAULT '',
        progress INTEGER NOT NULL DEFAULT 0,
        note TEXT NOT NULL DEFAULT '',
        updated_at TEXT NOT NULL,
        UNIQUE(program_id, phase, discipline)
    )");
    $pdo->exec("CREATE TABLE sc_rnd_deliverable (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        program_id INTEGER NOT NULL,
        phase TEXT NOT NULL,
        discipline TEXT NOT NULL,
        name TEXT NOT NULL DEFAULT '',
        doc_type TEXT NOT NULL DEFAULT 'doc',
        is_required INTEGER NOT NULL DEFAULT 0,
        status TEXT NOT NULL DEFAULT 'draft',
        owner TEXT NOT NULL DEFAULT '',
        due_date TEXT NULL,
        version TEXT NOT NULL DEFAULT 'v1',
        file_ref TEXT NOT NULL DEFAULT '',
        note TEXT NOT NULL DEFAULT '',
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL
    )");
    $pdo->exec("CREATE TABLE sc_rnd_program_review (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        program_id INTEGER NOT NULL,
        phase TEXT NOT NULL,
        status TEXT NOT NULL DEFAULT 'pending',
        reviewer TEXT NOT NULL DEFAULT '',
        qa_signoff INTEGER NOT NULL DEFAULT 0,
        dqa_signoff INTEGER NOT NULL DEFAULT 0,
        ca_signoff INTEGER NOT NULL DEFAULT 0,
        decision_note TEXT NOT NULL DEFAULT '',
        decided_at TEXT NULL,
        created_at TEXT NOT NULL,
        UNIQUE(program_id, phase)
    )");
    $pdo->exec("CREATE TABLE sc_rnd_program_event (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        program_id INTEGER NOT NULL DEFAULT 0,
        entity_type TEXT NOT NULL DEFAULT 'program',
        entity_id INTEGER NOT NULL DEFAULT 0,
        actor TEXT NOT NULL DEFAULT '',
        action TEXT NOT NULL DEFAULT '',
        message TEXT NOT NULL DEFAULT '',
        created_at TEXT NOT NULL
    )");
    $pdo->exec("CREATE TABLE sc_rnd_final_item (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        program_id INTEGER NOT NULL,
        stage TEXT NOT NULL,
        item_no INTEGER NOT NULL,
        name TEXT NOT NULL DEFAULT '',
        item_type TEXT NOT NULL DEFAULT '',
        owner_discipline TEXT NOT NULL DEFAULT '',
        artifact TEXT NOT NULL DEFAULT '',
        goal TEXT NOT NULL DEFAULT '',
        is_block_gate INTEGER NOT NULL DEFAULT 1,
        status TEXT NOT NULL DEFAULT 'not_started',
        owner TEXT NOT NULL DEFAULT '',
        evidence_ref TEXT NOT NULL DEFAULT '',
        evidence_type TEXT NOT NULL DEFAULT '',
        due_date TEXT NULL,
        verified_at TEXT NULL,
        note TEXT NOT NULL DEFAULT '',
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL,
        UNIQUE(program_id, stage, item_no){$finalItemCheck}
    )");
    // 集成服务使用的最小既有业务表（只读聚合）。
    $pdo->exec('CREATE TABLE sc_material (id INTEGER PRIMARY KEY AUTOINCREMENT)');
    $pdo->exec('CREATE TABLE sc_bom (id INTEGER PRIMARY KEY AUTOINCREMENT, project_id INTEGER NOT NULL)');
    $pdo->exec('CREATE TABLE sc_bom_line (id INTEGER PRIMARY KEY AUTOINCREMENT, bom_id INTEGER NOT NULL)');
    $pdo->exec('CREATE TABLE sc_demand (id INTEGER PRIMARY KEY AUTOINCREMENT, project_id INTEGER NOT NULL)');
    $pdo->exec('CREATE TABLE sc_contract (id INTEGER PRIMARY KEY AUTOINCREMENT, project_id INTEGER NOT NULL)');
    $pdo->exec('CREATE TABLE sc_project (id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT, name TEXT, status TEXT)');
    $pdo->exec("CREATE TABLE sc_task (id INTEGER PRIMARY KEY AUTOINCREMENT, project_id INTEGER NULL, status TEXT NOT NULL DEFAULT 'todo')");
    $pdo->exec("CREATE TABLE sc_issue (id INTEGER PRIMARY KEY AUTOINCREMENT, state TEXT NOT NULL DEFAULT 'open')");
}
function rpr_table_count(PDO $pdo, string $table): int
{
    $allowed = ['sc_rnd_program', 'sc_rnd_program_phase', 'sc_rnd_program_discipline', 'sc_rnd_deliverable', 'sc_rnd_program_review', 'sc_rnd_program_event', 'sc_rnd_final_item'];
    if (!in_array($table, $allowed, true)) { return -1; }
    return (int) $pdo->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn();
}
function rpr_seed_integration(PDO $pdo): void
{
    $pdo->exec('INSERT INTO sc_material (id) VALUES (1),(2),(3)');
    $pdo->exec('INSERT INTO sc_project (id,code,name,status) VALUES (101,"PRJ-101","网关项目","active"),(202,"PRJ-202","汽车项目","active")');
    $pdo->exec('INSERT INTO sc_bom (id,project_id) VALUES (1,101),(2,202)');
    $pdo->exec('INSERT INTO sc_bom_line (id,bom_id) VALUES (1,1),(2,1),(3,1),(4,2),(5,2)');
    $pdo->exec('INSERT INTO sc_demand (id,project_id) VALUES (1,101),(2,101),(3,202),(4,202)');
    $pdo->exec('INSERT INTO sc_contract (id,project_id) VALUES (1,101),(2,202)');
    $pdo->exec("INSERT INTO sc_task (id,project_id,status) VALUES (1,101,'todo'),(2,101,'done'),(3,202,'doing'),(4,202,'cancelled')");
    $pdo->exec("INSERT INTO sc_issue (id,state) VALUES (1,'open'),(2,'open'),(3,'closed')");
}

echo '研发管理 v2 程序仓储 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
rpr_create_schema($pdo);
$repo = new PdoRndProgramRepository($pdo);

// ---------- createProgram：种入 9 阶段 + 职能矩阵 + 交付物 ----------
$p1 = $repo->createProgram([
    'name' => '智能网关笔记本 NPI',
    'industry' => 'laptop',
    'product_type' => 'notebook',
    'customer' => '格物客户',
    'pm_owner' => '陈工',
    'start_date' => '2026-10-01',
    'target_date' => '2027-06-30',
    'budget_cents' => 200000000,
    'spent_cents' => 1000000,
    'project_id' => 101,
    'description' => '笔记本平台首代产品。',
]);
$program = $repo->findProgram($p1);
rpr_check('创建程序返回自增 ID', $p1 > 0 && $program !== null);
rpr_check('程序单号符合 RDP2-Ymd-XXXXX', preg_match('/^RDP2-\d{8}-[0-9A-F]{5}$/', (string) ($program['program_no'] ?? '')) === 1);
rpr_check('程序基础字段落库', ($program['industry'] ?? '') === 'laptop' && ($program['product_type'] ?? '') === 'notebook'
    && ($program['status'] ?? '') === 'active' && ($program['current_phase'] ?? '') === 'rfi'
    && (int) ($program['project_id'] ?? 0) === 101 && (int) ($program['health_score'] ?? -1) === 0);
rpr_check('程序预算/已用落库', (int) ($program['budget_cents'] ?? 0) === 200000000 && (int) ($program['spent_cents'] ?? 0) === 1000000);

$phases = $repo->phases($p1);
rpr_check('种入 9 条阶段并按 seq 排序', count($phases) === 9 && array_column($phases, 'phase') === RndIndustryTemplates::PHASES);
rpr_check('首阶段 in_progress、其余 not_started', ($phases[0]['status'] ?? '') === 'in_progress'
    && count(array_filter($phases, static fn (array $row): bool => $row['phase'] !== 'rfi' && $row['status'] !== 'not_started')) === 0);
rpr_check('阶段计划日期覆盖起止且单调', ($phases[0]['planned_start'] ?? '') === '2026-10-01'
    && ($phases[8]['planned_end'] ?? '') === '2027-06-30'
    && count(array_filter($phases, static fn (array $row): bool => ($row['planned_start'] ?? '') === '' || ($row['planned_end'] ?? '') === '')) === 0
    && ($phases[1]['planned_start'] ?? '') >= ($phases[0]['planned_end'] ?? ''));
$planSpanDays = (int) round((strtotime('2027-06-30') - strtotime('2026-10-01')) / 86400);
$expectedRfqStart = date('Y-m-d', strtotime('2026-10-01 +' . (int) round($planSpanDays * 18 / 420) . ' days'));
rpr_check('阶段计划按模板权重分摊', ($phases[1]['planned_start'] ?? '') === $expectedRfqStart);
$disciplines = $repo->disciplines($p1);
rpr_check('种入 87 条阶段×职能', count($disciplines) === 87);
$koDisciplines = $repo->disciplines($p1, 'ko');
rpr_check('KO 阶段 16 职能齐备', count($koDisciplines) === 16 && count(array_filter($koDisciplines, static fn (array $r): bool => $r['status'] !== 'not_started')) === 0);
rpr_check('仅模板参与职能种入（MP 仅 4 行）', count($repo->disciplines($p1, 'mp')) === 4);
$deliverables = $repo->deliverables($p1);
rpr_check('种入笔记本电脑交付物 79 条', count($deliverables) === 79);
rpr_check('required 交付物 59 条', count(array_filter($deliverables, static fn (array $r): bool => (int) $r['is_required'] === 1)) === 59);
rpr_check('交付物默认 draft / v1', count(array_filter($deliverables, static fn (array $r): bool => $r['status'] === 'draft' && $r['version'] === 'v1')) === 79);
rpr_check('交付物截止日期已生成', count(array_filter($deliverables, static fn (array $r): bool => ($r['due_date'] ?? '') !== '')) === 79);
$dvtDeliverable = rpr_find($deliverables, 'phase', 'dvt');
$dvtPhase = rpr_find($phases, 'phase', 'dvt');
rpr_check('交付物截止=所属阶段结束', ($dvtDeliverable['due_date'] ?? '') !== '' && ($dvtDeliverable['due_date'] ?? '') === ($dvtPhase['planned_end'] ?? ''));
rpr_check('交付物按阶段/职能筛选', count($repo->deliverables($p1, 'dvt')) === 17 && count($repo->deliverables($p1, 'dvt', 'ee')) === 2);
$template = RndIndustryTemplates::template('laptop');
$templateOk = true;
foreach ($template['phases'] as $meta) {
    $phase = (string) $meta['phase'];
    $rows = $repo->deliverables($p1, $phase);
    $expectedRequired = count(array_filter($template['deliverables'][$phase], static fn (array $d): bool => !empty($d['required'])));
    $actualRequired = count(array_filter($rows, static fn (array $r): bool => (int) $r['is_required'] === 1));
    if (count($rows) !== count($template['deliverables'][$phase]) || $expectedRequired !== $actualRequired
        || count($repo->disciplines($p1, $phase)) !== count($meta['disciplines'])) {
        $templateOk = false;
        break;
    }
}
rpr_check('阶段/职能/交付物与模板逐阶段一致', $templateOk);
$reviews = $repo->reviews($p1);
rpr_check('种入 9 条 pending 门禁评审', count($reviews) === 9 && count(array_filter($reviews, static fn (array $r): bool => $r['status'] === 'pending')) === 9);
$initialEvents = $repo->events($p1);
rpr_check('创建事件 1 条（中文消息）', count($initialEvents) === 1 && ($initialEvents[0]['action'] ?? '') === 'created'
    && str_contains((string) ($initialEvents[0]['message'] ?? ''), '智能网关笔记本 NPI'));

// ---------- ODM Final Design Item：种入 ----------
$finalItems = $repo->finalItems($p1);
rpr_check('种入笔记本电脑 Final Item 18 条', count($finalItems) === 18);
rpr_check('Final Item 截止日期已生成', count(array_filter($finalItems, static fn (array $r): bool => ($r['due_date'] ?? '') !== '')) === 18);
$finalStageCounts = ['dvt' => 0, 'pvt' => 0, 'mp' => 0];
$finalNoList = [];
$finalOwnerMap = [];
$finalTypeMap = [];
$finalEvidenceMap = [];
foreach ($finalItems as $row) {
    $rowStage = (string) ($row['stage'] ?? '');
    $finalStageCounts[$rowStage] = ($finalStageCounts[$rowStage] ?? 0) + 1;
    $finalNoList[] = (int) ($row['item_no'] ?? 0);
    $finalOwnerMap[(int) ($row['item_no'] ?? 0)] = (string) ($row['owner_discipline'] ?? '');
    $finalTypeMap[(int) ($row['item_no'] ?? 0)] = (string) ($row['item_type'] ?? '');
    $finalEvidenceMap[(int) ($row['item_no'] ?? 0)] = (string) ($row['evidence_type'] ?? '');
}
sort($finalNoList);
rpr_check('Final Item 阶段分布 DVT4 / PVT8 / MP6', $finalStageCounts === ['dvt' => 4, 'pvt' => 8, 'mp' => 6]);
$fromRepo = new ReflectionMethod(RndProgramPageData::class, 'fromRepository');
$fromRepo->setAccessible(true);
$plannedSnapshot = $fromRepo->invoke(null, $repo, $repo->programs());
$lateEngine = new RndProgramEngine($plannedSnapshot, '2027-06-30 10:00:00');
$lateMetrics = $lateEngine->metrics();
$lateHealth = $lateEngine->programHealth((string) $p1);
rpr_check('计划接线后延期指标非 0', ($lateMetrics['delayed'] ?? 0) > 0 && ($lateHealth['score'] ?? 100) < 100);
$freshEngine = new RndProgramEngine($plannedSnapshot, '2026-10-01 10:00:00');
$freshMetrics = $freshEngine->metrics();
$freshHealth = $freshEngine->programHealth((string) $p1);
rpr_check('项目开始时延期/健康度负控', ($freshMetrics['delayed'] ?? -1) === 0 && ($freshHealth['score'] ?? 0) === 100);
rpr_check('Final Item NO. 1-18 连续唯一', $finalNoList === range(1, 18));
rpr_check('Final Item 职能映射抽样', $finalOwnerMap[1] === 'me' && $finalOwnerMap[2] === 'power' && $finalOwnerMap[3] === 'ee'
    && $finalOwnerMap[4] === 'layout' && $finalOwnerMap[9] === 'bios' && $finalOwnerMap[10] === 'driver'
    && $finalOwnerMap[13] === 'me' && $finalOwnerMap[17] === 'ft' && $finalOwnerMap[18] === 'ca');
rpr_check('Final Item 类型映射抽样', $finalTypeMap[1] === 'design' && $finalTypeMap[5] === 'policy'
    && $finalTypeMap[8] === 'firmware' && $finalTypeMap[11] === 'os' && $finalTypeMap[12] === 'app'
    && $finalTypeMap[13] === 'bom' && $finalTypeMap[17] === 'ft' && $finalTypeMap[18] === 'cert');
rpr_check('Final Item 证据类型按条目类型推导', $finalEvidenceMap[1] === 'file' && $finalEvidenceMap[8] === 'version'
    && $finalEvidenceMap[13] === 'bom' && $finalEvidenceMap[17] === 'report' && $finalEvidenceMap[18] === 'cert');
rpr_check('Final Item 初始 not_started / 无证据 / 全部阻断', count(array_filter($finalItems, static fn (array $r): bool =>
    $r['status'] === 'not_started' && $r['evidence_ref'] === '' && $r['verified_at'] === null && (int) $r['is_block_gate'] === 1)) === 18);
rpr_check('Final Item artifact / goal 均非空', count(array_filter($finalItems, static fn (array $r): bool =>
    trim((string) $r['artifact']) !== '' && trim((string) $r['goal']) !== '')) === 18);
rpr_check('Final Item 按阶段筛选', count($repo->finalItems($p1, 'dvt')) === 4
    && count($repo->finalItems($p1, 'pvt')) === 8 && count($repo->finalItems($p1, 'mp')) === 6);
rpr_check('Final Item 非 ODM 阶段返回空', $repo->finalItems($p1, 'evt') === []);
rpr_check('Final Item 非法阶段拒绝', rpr_throws(static fn () => $repo->finalItems($p1, 'xxx'), InvalidArgumentException::class));
$finalFirstRow = rpr_find($finalItems, 'item_no', 1);
$finalFirstId = (int) ($finalFirstRow['id'] ?? 0);
rpr_check('findFinalItem 读取与不存在返回 null', $finalFirstId > 0
    && (int) ($repo->findFinalItem($p1, $finalFirstId)['item_no'] ?? 0) === 1 && $repo->findFinalItem($p1, 99999) === null);

// ---------- 第二个程序：行业缺省 / 列表 / 筛选 / summary ----------
$p2 = $repo->createProgram(['name' => '汽车电子域控', 'industry' => 'automotive']);
$p2Phases = $repo->phases($p2);
rpr_check('缺省日期程序仍生成计划日期', count(array_filter($p2Phases, static fn (array $r): bool => ($r['planned_start'] ?? '') !== '' && ($r['planned_end'] ?? '') !== '')) === count($p2Phases));
rpr_check('产品形态缺省取行业首项', ($repo->findProgram($p2)['product_type'] ?? '') === 'adas_controller');
$autoDeliverables = $repo->deliverables($p2);
rpr_check('汽车电子交付物 80 条 / required 61 条', count($autoDeliverables) === 80
    && count(array_filter($autoDeliverables, static fn (array $r): bool => (int) $r['is_required'] === 1)) === 61);
$autoFinalItems = $repo->finalItems($p2);
$autoFinalStages = ['dvt' => 0, 'pvt' => 0, 'mp' => 0];
foreach ($autoFinalItems as $row) {
    $autoFinalStages[(string) ($row['stage'] ?? '')] = ($autoFinalStages[(string) ($row['stage'] ?? '')] ?? 0) + 1;
}
rpr_check('汽车电子 Final Item 18 条（5/7/6）', count($autoFinalItems) === 18
    && $autoFinalStages === ['dvt' => 5, 'pvt' => 7, 'mp' => 6]);
rpr_check('跨程序 findFinalItem 返回 null', $repo->findFinalItem($p2, $finalFirstId) === null);
rpr_check('程序列表按 ID 倒序', count($repo->programs()) === 2 && (int) ($repo->programs()[0]['id'] ?? 0) === $p2 && (int) ($repo->programs()[1]['id'] ?? 0) === $p1);
rpr_check('按行业筛选程序', count($repo->programs('laptop')) === 1 && count($repo->programs('automotive')) === 1 && count($repo->programs('phone')) === 0);
rpr_check('findProgram 不存在返回 null', $repo->findProgram(99999) === null);

$summary = $repo->summary();
rpr_check('summary 程序状态计数', $summary['programs'] === 2 && $summary['active'] === 2 && $summary['paused'] === 0 && $summary['closed'] === 0);
rpr_check('summary 行业分布 4 键', $summary['by_industry'] === ['laptop' => 1, 'phone' => 0, 'automotive' => 1, 'appliance' => 0]);
rpr_check('summary 阶段分布 9 键（rfi=2）', count($summary['phase_distribution']) === 9
    && $summary['phase_distribution']['rfi'] === 2 && $summary['phase_distribution']['evt'] === 0);
rpr_check('summary 交付物计数', $summary['deliverables'] === 159 && $summary['required_deliverables'] === 120);
rpr_check('summary 门禁/评审队列计数', $summary['gate_review'] === 0 && $summary['pending_reviews'] === 18 && $summary['eol'] === 0);

// ---------- 非法输入 ----------
rpr_check('空名称拒绝', rpr_throws(static fn () => $repo->createProgram(['industry' => 'laptop']), InvalidArgumentException::class));
rpr_check('非法行业拒绝', rpr_throws(static fn () => $repo->createProgram(['name' => 'x', 'industry' => 'unknown']), InvalidArgumentException::class));
rpr_check('非法产品形态拒绝', rpr_throws(static fn () => $repo->createProgram(['name' => 'x', 'industry' => 'laptop', 'product_type' => 'smartphone']), InvalidArgumentException::class));
rpr_check('目标日期早于开始日期拒绝', rpr_throws(static fn () => $repo->createProgram(['name' => 'x', 'industry' => 'laptop', 'start_date' => '2027-01-01', 'target_date' => '2026-01-01']), InvalidArgumentException::class));
rpr_check('非法日期格式拒绝', rpr_throws(static fn () => $repo->createProgram(['name' => 'x', 'industry' => 'laptop', 'start_date' => '2026/01/01']), InvalidArgumentException::class));
rpr_check('负预算拒绝', rpr_throws(static fn () => $repo->createProgram(['name' => 'x', 'industry' => 'laptop', 'budget_cents' => -1]), InvalidArgumentException::class));

// ---------- 交付物 / 职能更新 ----------
$requiredRfi = array_values(array_filter($repo->deliverables($p1, 'rfi'), static fn (array $r): bool => (int) $r['is_required'] === 1));
$deliverableId = (int) $requiredRfi[0]['id'];
$repo->updateDeliverable($p1, $deliverableId, 'approved', '张工', '评审通过');
$deliverable = $repo->findDeliverable($p1, $deliverableId);
$latest = $repo->events($p1)[0] ?? [];
rpr_check('交付物状态更新落库', ($deliverable['status'] ?? '') === 'approved' && ($deliverable['owner'] ?? '') === '张工' && ($deliverable['note'] ?? '') === '评审通过');
rpr_check('交付物事件写入', ($latest['entity_type'] ?? '') === 'deliverable' && ($latest['action'] ?? '') === 'approved' && (int) ($latest['entity_id'] ?? 0) === $deliverableId);
rpr_check('非法交付物状态拒绝', rpr_throws(static fn () => $repo->updateDeliverable($p1, $deliverableId, 'done'), InvalidArgumentException::class));
rpr_check('交付物不存在抛 RuntimeException', rpr_throws(static fn () => $repo->updateDeliverable($p1, 99999, 'approved'), RuntimeException::class));
rpr_check('跨程序更新交付物拒绝', rpr_throws(static fn () => $repo->updateDeliverable($p2, $deliverableId, 'approved'), RuntimeException::class));

$repo->updateDiscipline($p1, 'rfi', 'pm', 'review', '李工');
$pmCell = rpr_find($repo->disciplines($p1, 'rfi'), 'discipline', 'pm');
$latest = $repo->events($p1)[0] ?? [];
rpr_check('职能状态更新落库', ($pmCell['status'] ?? '') === 'review' && ($pmCell['owner'] ?? '') === '李工');
rpr_check('职能事件写入', ($latest['entity_type'] ?? '') === 'discipline' && ($latest['action'] ?? '') === 'review');
rpr_check('非法职能拒绝', rpr_throws(static fn () => $repo->updateDiscipline($p1, 'rfi', 'xxx', 'review'), InvalidArgumentException::class));
rpr_check('职能记录不存在抛 RuntimeException', rpr_throws(static fn () => $repo->updateDiscipline($p1, 'eol', 'id', 'review'), RuntimeException::class));
rpr_check('非法职能状态拒绝', rpr_throws(static fn () => $repo->updateDiscipline($p1, 'rfi', 'pm', 'done'), InvalidArgumentException::class));

// ---------- ODM Final Design Item：更新 / 证据校验 / 摘要 ----------
$finalById = [];
foreach ($repo->finalItems($p1) as $row) {
    $finalById[(int) $row['item_no']] = $row;
}
$fiNo1 = (int) $finalById[1]['id'];
$fiNo2 = (int) $finalById[2]['id'];
$fiNo3 = (int) $finalById[3]['id'];
$fiNo4 = (int) $finalById[4]['id'];
$repo->updateFinalItem($p1, $fiNo1, 'in_progress', '张工');
$row = $repo->findFinalItem($p1, $fiNo1);
$latest = $repo->events($p1)[0] ?? [];
rpr_check('Final Item 状态/负责人更新落库', ($row['status'] ?? '') === 'in_progress' && ($row['owner'] ?? '') === '张工'
    && array_key_exists('verified_at', $row) && $row['verified_at'] === null);
rpr_check('Final Item 更新事件写入', ($latest['entity_type'] ?? '') === 'final_item' && ($latest['action'] ?? '') === 'in_progress'
    && (int) ($latest['entity_id'] ?? 0) === $fiNo1 && ($latest['actor'] ?? '') === '张工'
    && str_contains((string) ($latest['message'] ?? ''), 'ME design'));
$repo->updateFinalItem($p1, $fiNo1, 'verified', '张工', 'ME-ABCD-v2.0');
$row = $repo->findFinalItem($p1, $fiNo1);
rpr_check('Final Item verified 必填证据并写 verified_at', ($row['status'] ?? '') === 'verified'
    && ($row['evidence_ref'] ?? '') === 'ME-ABCD-v2.0' && !empty($row['verified_at']));
rpr_check('verified 缺证据拒绝', rpr_throws(static fn () => $repo->updateFinalItem($p1, $fiNo2, 'verified'), InvalidArgumentException::class));
rpr_check('waived 缺豁免说明拒绝', rpr_throws(static fn () => $repo->updateFinalItem($p1, $fiNo3, 'waived', '李工', '忽略'), InvalidArgumentException::class));
$repo->updateFinalItem($p1, $fiNo3, 'waived', '李工', '', '设计变更，随下代澄清');
$row = $repo->findFinalItem($p1, $fiNo3);
rpr_check('Final Item waived 记录豁免说明', ($row['status'] ?? '') === 'waived' && ($row['note'] ?? '') === '设计变更，随下代澄清');
$repo->updateFinalItem($p1, $fiNo4, 'verified', '', 'LAYOUT-v9');
$repo->updateFinalItem($p1, $fiNo4, 'in_progress');
$row = $repo->findFinalItem($p1, $fiNo4);
rpr_check('回退非终态清除 verified_at 且保留证据', ($row['status'] ?? '') === 'in_progress'
    && array_key_exists('verified_at', $row) && $row['verified_at'] === null && ($row['evidence_ref'] ?? '') === 'LAYOUT-v9');
rpr_check('Final Item 非法状态拒绝', rpr_throws(static fn () => $repo->updateFinalItem($p1, $fiNo2, 'done'), InvalidArgumentException::class));
rpr_check('Final Item 不存在抛 RuntimeException', rpr_throws(static fn () => $repo->updateFinalItem($p1, 99999, 'in_progress'), RuntimeException::class));
rpr_check('跨程序更新 Final Item 拒绝', rpr_throws(static fn () => $repo->updateFinalItem($p2, $fiNo1, 'in_progress'), RuntimeException::class));
$finalSummary = $repo->finalItemSummary($p1);
rpr_check('Final Item summary 计数与完成率', $finalSummary['total'] === 18 && $finalSummary['verified'] === 1
    && $finalSummary['waived'] === 1 && $finalSummary['open'] === 16 && $finalSummary['completion'] === 6
    && $finalSummary['blocking'] === 16 && $finalSummary['overdue'] === 0);
rpr_check('Final Item summary 阶段/职能分布', $finalSummary['by_stage']['dvt'] === ['total' => 4, 'verified' => 1, 'open' => 2, 'waived' => 1, 'blocking' => 2]
    && $finalSummary['by_stage']['pvt']['total'] === 8 && $finalSummary['by_stage']['mp']['total'] === 6
    && $finalSummary['by_discipline']['me'] === ['total' => 4, 'verified' => 1, 'open' => 3, 'waived' => 0]
    && $finalSummary['by_discipline']['layout'] === ['total' => 1, 'verified' => 0, 'open' => 1, 'waived' => 0]
    && count($finalSummary['by_discipline']) === 16);
$dvtFinalSummary = $repo->finalItemSummary($p1, 'dvt');
rpr_check('Final Item summary 阶段过滤', $dvtFinalSummary['total'] === 4 && $dvtFinalSummary['verified'] === 1
    && $dvtFinalSummary['waived'] === 1 && $dvtFinalSummary['blocking'] === 2 && $dvtFinalSummary['completion'] === 25);
rpr_check('Final Item summary 空阶段/非法阶段', $repo->finalItemSummary($p1, 'evt')['total'] === 0
    && rpr_throws(static fn () => $repo->finalItemSummary($p1, 'xxx'), InvalidArgumentException::class));

// ---------- 门禁：提交 / 通过（事务） ----------
rpr_check('非当前阶段提交拒绝', rpr_throws(static fn () => $repo->submitPhase($p1, 'rfq'), InvalidArgumentException::class));
rpr_check('程序不存在抛 RuntimeException', rpr_throws(static fn () => $repo->submitPhase(99999, 'rfi'), RuntimeException::class));
rpr_check('非法阶段拒绝', rpr_throws(static fn () => $repo->submitPhase($p1, 'xxx'), InvalidArgumentException::class));
$repo->submitPhase($p1, 'rfi', '陈工');
rpr_check('提交后阶段 gate_review', ($repo->findPhase($p1, 'rfi')['status'] ?? '') === 'gate_review');
rpr_check('提交后评审保持 pending', (rpr_find($repo->reviews($p1), 'phase', 'rfi')['status'] ?? '') === 'pending');
$latest = $repo->events($p1)[0] ?? [];
rpr_check('提交事件写入', ($latest['action'] ?? '') === 'submitted' && ($latest['entity_type'] ?? '') === 'phase');
rpr_check('重复提交拒绝', rpr_throws(static fn () => $repo->submitPhase($p1, 'rfi'), InvalidArgumentException::class));
rpr_check('未提交阶段决策拒绝', rpr_throws(static fn () => $repo->decideGate($p1, 'ko', 'approved', [], '王工'), InvalidArgumentException::class));
rpr_check('非法决策拒绝', rpr_throws(static fn () => $repo->decideGate($p1, 'rfi', 'maybe', [], '王工'), InvalidArgumentException::class));

$repo->decideGate($p1, 'rfi', 'approved', ['qa' => true, 'dqa' => 1, 'ca' => '0'], '王工', 'RFI 通过');
$rfiReview = rpr_find($repo->reviews($p1), 'phase', 'rfi');
$rfiPhase = $repo->findPhase($p1, 'rfi');
$program = $repo->findProgram($p1);
$latest = $repo->events($p1)[0] ?? [];
rpr_check('门禁通过更新评审/签核', ($rfiReview['status'] ?? '') === 'approved' && ($rfiReview['reviewer'] ?? '') === '王工'
    && (int) ($rfiReview['qa_signoff'] ?? 0) === 1 && (int) ($rfiReview['dqa_signoff'] ?? 0) === 1
    && (int) ($rfiReview['ca_signoff'] ?? 0) === 0 && !empty($rfiReview['decided_at']));
rpr_check('门禁通过更新阶段', ($rfiPhase['status'] ?? '') === 'approved' && ($rfiPhase['gate_decision'] ?? '') === 'approved'
    && ($rfiPhase['gate_reviewer'] ?? '') === '王工' && !empty($rfiPhase['actual_end']));
rpr_check('门禁通过推进程序当前阶段', ($program['current_phase'] ?? '') === 'rfq');
rpr_check('下一阶段自动 in_progress', ($repo->findPhase($p1, 'rfq')['status'] ?? '') === 'in_progress');
rpr_check('门禁事件写入', ($latest['entity_type'] ?? '') === 'phase' && ($latest['action'] ?? '') === 'approved');

// ---------- 门禁：驳回 / 重提 / 全流程推进到 EOL ----------
$repo->submitPhase($p2, 'rfi', '赵工');
$repo->decideGate($p2, 'rfi', 'rejected', ['qa' => true, 'dqa' => false, 'ca' => false], '评审组', '交付物缺失');
$rejectedReview = rpr_find($repo->reviews($p2), 'phase', 'rfi');
rpr_check('驳回后评审 rejected/签核保留', ($rejectedReview['status'] ?? '') === 'rejected'
    && (int) ($rejectedReview['qa_signoff'] ?? 0) === 1 && (int) ($rejectedReview['dqa_signoff'] ?? 0) === 0);
rpr_check('驳回后阶段 rejected 且程序不推进', ($repo->findPhase($p2, 'rfi')['status'] ?? '') === 'rejected'
    && ($repo->findProgram($p2)['current_phase'] ?? '') === 'rfi');
$repo->submitPhase($p2, 'rfi', '赵工');
rpr_check('驳回后可重新提交且评审重置 pending', ($repo->findPhase($p2, 'rfi')['status'] ?? '') === 'gate_review'
    && (rpr_find($repo->reviews($p2), 'phase', 'rfi')['status'] ?? '') === 'pending');
$repo->decideGate($p2, 'rfi', 'approved', ['qa' => true, 'dqa' => true, 'ca' => true], '评审组', '');
rpr_check('重提通过后推进到 RFQ', ($repo->findProgram($p2)['current_phase'] ?? '') === 'rfq');

foreach (['rfq', 'ko', 'evt', 'dvt', 'pvt', 'mvt', 'mp'] as $phase) {
    $repo->submitPhase($p2, $phase, '系统');
    $repo->decideGate($p2, $phase, 'approved', ['qa' => true, 'dqa' => true, 'ca' => true], '王工', '');
}
$program = $repo->findProgram($p2);
rpr_check('MP 通过后停留 MP 阶段', ($program['current_phase'] ?? '') === 'mp' && ($program['status'] ?? '') === 'active');
rpr_check('MP 通过后 EOL 尚未开始', ($repo->findPhase($p2, 'eol')['status'] ?? '') === 'not_started');
$repo->submitPhase($p2, 'eol', '系统');
rpr_check('EOL 可在 MP 后提交门禁', ($repo->findPhase($p2, 'eol')['status'] ?? '') === 'gate_review');
$repo->decideGate($p2, 'eol', 'approved', ['qa' => true, 'dqa' => true, 'ca' => true], '王工', 'EOL 关闭');
$program = $repo->findProgram($p2);
rpr_check('EOL 通过后程序关闭', ($program['status'] ?? '') === 'closed' && ($program['current_phase'] ?? '') === 'eol');
rpr_check('EOL 阶段 approved', ($repo->findPhase($p2, 'eol')['status'] ?? '') === 'approved');
rpr_check('程序关闭后禁止提交/决策', rpr_throws(static fn () => $repo->submitPhase($p2, 'rfq'), InvalidArgumentException::class)
    && rpr_throws(static fn () => $repo->decideGate($p2, 'eol', 'approved', [], '王工'), InvalidArgumentException::class));

$summary = $repo->summary();
rpr_check('summary 关闭/EOL/门禁队列', $summary['closed'] === 1 && $summary['eol'] === 1 && $summary['gate_review'] === 0
    && $summary['phase_distribution']['eol'] === 1 && $summary['phase_distribution']['rfq'] === 1);
rpr_check('summary 已批准交付物计数', $summary['approved_deliverables'] === 1 && $summary['pending_reviews'] === 8);
$laptopSummary = $repo->summary('laptop');
rpr_check('summary 按行业过滤', $laptopSummary['programs'] === 1 && $laptopSummary['closed'] === 0
    && $laptopSummary['by_industry']['laptop'] === 1 && $laptopSummary['by_industry']['automotive'] === 0
    && $laptopSummary['deliverables'] === 79 && $laptopSummary['required_deliverables'] === 59);

$events = $repo->events($p2);
$eventsScoped = true;
foreach ($events as $event) {
    if ((int) ($event['program_id'] ?? 0) !== $p2) { $eventsScoped = false; break; }
}
rpr_check('程序事件倒序返回', count($events) > 5 && (int) $events[0]['id'] >= (int) $events[count($events) - 1]['id']);
rpr_check('程序事件 limit 生效', count($repo->events($p2, 3)) === 3);
rpr_check('程序事件仅所属程序', $eventsScoped);
rpr_check('findPhase 不存在返回 null', $repo->findPhase($p1, 'xxx') === null);

// ---------- 场景：项目关联 0 归一 / 家电模板（独立内存库） ----------
$miniPdo = new PDO('sqlite::memory:');
$miniPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
rpr_create_schema($miniPdo);
$miniRepo = new PdoRndProgramRepository($miniPdo);
$miniId = $miniRepo->createProgram(['name' => '家电样机', 'industry' => 'appliance', 'project_id' => 0]);
$miniProgram = $miniRepo->findProgram($miniId);
rpr_check('project_id=0 归一为 NULL', array_key_exists('project_id', $miniProgram) && $miniProgram['project_id'] === null);
$miniAppliance = $miniRepo->deliverables($miniId);
rpr_check('家电交付物 77 条 / required 58 条', count($miniAppliance) === 77
    && count(array_filter($miniAppliance, static fn (array $r): bool => (int) $r['is_required'] === 1)) === 58);
$miniFinalItems = $miniRepo->finalItems($miniId);
$miniFinalStages = ['dvt' => 0, 'pvt' => 0, 'mp' => 0];
foreach ($miniFinalItems as $row) {
    $miniFinalStages[(string) ($row['stage'] ?? '')] = ($miniFinalStages[(string) ($row['stage'] ?? '')] ?? 0) + 1;
}
rpr_check('家电 Final Item 15 条（4/5/6）', count($miniFinalItems) === 15 && $miniFinalStages === ['dvt' => 4, 'pvt' => 5, 'mp' => 6]);

// ---------- 事务回滚：种入中途失败不留残留 ----------
$txPdo = new PDO('sqlite::memory:');
$txPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
rpr_create_schema($txPdo, true);
$txRepo = new PdoRndProgramRepository($txPdo);
$rollbackThrew = false;
try {
    $txRepo->createProgram(['name' => '回滚测试', 'industry' => 'laptop']);
} catch (Throwable) {
    $rollbackThrew = true;
}
rpr_check('createProgram 事务失败回滚无残留', $rollbackThrew
    && rpr_table_count($txPdo, 'sc_rnd_program') === 0
    && rpr_table_count($txPdo, 'sc_rnd_program_phase') === 0
    && rpr_table_count($txPdo, 'sc_rnd_program_event') === 0);

$txFinalPdo = new PDO('sqlite::memory:');
$txFinalPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
rpr_create_schema($txFinalPdo, false, true);
$txFinalRepo = new PdoRndProgramRepository($txFinalPdo);
$finalRollbackThrew = false;
try {
    $txFinalRepo->createProgram(['name' => 'Final Item 回滚测试', 'industry' => 'laptop']);
} catch (Throwable) {
    $finalRollbackThrew = true;
}
rpr_check('createProgram Final Item 种入失败整体回滚', $finalRollbackThrew
    && rpr_table_count($txFinalPdo, 'sc_rnd_program') === 0
    && rpr_table_count($txFinalPdo, 'sc_rnd_final_item') === 0
    && rpr_table_count($txFinalPdo, 'sc_rnd_deliverable') === 0
    && rpr_table_count($txFinalPdo, 'sc_rnd_program_phase') === 0);

// ---------- 独立签核记录（G2） ----------
$pdo->prepare("UPDATE sc_rnd_program_phase SET status='gate_review' WHERE program_id=? AND phase='ko'")->execute([$p1]);
$repo->recordSignoff($p1, 'ko', 'dqa', 'dqa_lead');
$signoffAccounts = $repo->signoffAccounts($p1, 'ko');
$dqaFlag = (int) $pdo->query("SELECT dqa_signoff FROM sc_rnd_program_review WHERE program_id={$p1} AND phase='ko'")->fetchColumn();
rpr_check('签核落库并返回账号', ($signoffAccounts['dqa'] ?? '') === 'dqa_lead' && $dqaFlag === 1);
$repo->recordSignoff($p1, 'ko', 'dqa', 'dqa_lead_2');
rpr_check('同角色取最新签核账号', ($repo->signoffAccounts($p1, 'ko')['dqa'] ?? '') === 'dqa_lead_2');
rpr_check('该阶段不需要的角色拒绝', rpr_throws(static fn () => $repo->recordSignoff($p1, 'ko', 'qa', 'qa_x'), InvalidArgumentException::class));
$pdo->prepare("UPDATE sc_rnd_program_phase SET status='in_progress' WHERE program_id=? AND phase='ko'")->execute([$p1]);
rpr_check('非 gate_review 阶段拒绝签核', rpr_throws(static fn () => $repo->recordSignoff($p1, 'ko', 'dqa', 'x'), InvalidArgumentException::class));

// ---------- R&D 决策事务回调（G4） ----------
$pdo->prepare("UPDATE sc_rnd_program_phase SET status='gate_review' WHERE program_id=? AND phase='ko'")->execute([$p1]);
$rndRollbackThrown = false;
try {
    $repo->decideGate($p1, 'ko', 'rejected', ['qa' => false, 'dqa' => true, 'ca' => false], '评审组', 'E2E', static function (int $reviewId): void {
        throw new RuntimeException('audit failed');
    });
} catch (RuntimeException) {
    $rndRollbackThrown = true;
}
$rndReviewStatus = (string) $pdo->query("SELECT status FROM sc_rnd_program_review WHERE program_id={$p1} AND phase='ko'")->fetchColumn();
$rndPhaseStatus = (string) $pdo->query("SELECT status FROM sc_rnd_program_phase WHERE program_id={$p1} AND phase='ko'")->fetchColumn();
rpr_check('R&D 决策回调异常整事务回滚', $rndRollbackThrown && $rndReviewStatus !== 'rejected' && $rndPhaseStatus === 'gate_review');
$rndCapturedReviewId = 0;
$repo->decideGate($p1, 'ko', 'rejected', ['qa' => false, 'dqa' => true, 'ca' => false], '评审组', 'E2E', static function (int $reviewId) use (&$rndCapturedReviewId): void {
    $rndCapturedReviewId = $reviewId;
});
rpr_check('R&D 成功回调收到 review_id 且决策落库', $rndCapturedReviewId > 0
    && (string) $pdo->query("SELECT status FROM sc_rnd_program_review WHERE program_id={$p1} AND phase='ko'")->fetchColumn() === 'rejected');

// ---------- strict 审计表缺失：R&D 决策整事务回滚 ----------
$rndMissingPdo = new PDO('sqlite::memory:');
$rndMissingPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
rpr_create_schema($rndMissingPdo);
$rndMissingRepo = new PdoRndProgramRepository($rndMissingPdo);
$rndMissingProgram = $rndMissingRepo->createProgram(['name' => '严格审计缺表 R&D', 'industry' => 'laptop']);
$rndMissingPdo->prepare("UPDATE sc_rnd_program_phase SET status='gate_review' WHERE program_id=? AND phase='ko'")->execute([$rndMissingProgram]);
$rndMissingThrown = false;
try {
    $rndMissingRepo->decideGate($rndMissingProgram, 'ko', 'rejected', ['qa' => false, 'dqa' => true, 'ca' => false], '评审组', 'E2E', static function () use ($rndMissingPdo, $rndMissingProgram): void {
        (new PdoRndExcellenceRepository($rndMissingPdo))->appendEvent($rndMissingProgram, 'program', $rndMissingProgram, 'rnd_gate_decision', 'QA', ['decision' => 'rejected'], true);
    });
} catch (RuntimeException) {
    $rndMissingThrown = true;
}
$rndMissingReview = (string) $rndMissingPdo->query("SELECT status FROM sc_rnd_program_review WHERE program_id={$rndMissingProgram} AND phase='ko'")->fetchColumn();
$rndMissingPhase = (string) $rndMissingPdo->query("SELECT status FROM sc_rnd_program_phase WHERE program_id={$rndMissingProgram} AND phase='ko'")->fetchColumn();
rpr_check('strict 审计表缺失 → R&D 决策回滚且阶段不变', $rndMissingThrown && $rndMissingReview !== 'rejected' && $rndMissingPhase === 'gate_review');

// ---------- 集成服务：只读聚合 ----------
rpr_seed_integration($pdo);
$integration = new RndIntegrationService($pdo);
$overview = $integration->overview();
rpr_check('集成总览计数', $overview === [
    'materials' => 3, 'boms' => 2, 'demands' => 4, 'contracts' => 2, 'projects' => 2,
    'tasks' => 4, 'tasks_open' => 2, 'issues' => 3, 'issues_open' => 2,
]);
$projectFusion = $integration->forProject(101);
rpr_check('集成项目明细计数', $projectFusion['project'] !== null && (int) $projectFusion['project']['id'] === 101
    && $projectFusion['bom_count'] === 1 && $projectFusion['bom_line_count'] === 3
    && $projectFusion['demand_count'] === 2 && $projectFusion['contract_count'] === 1
    && $projectFusion['task_total'] === 2 && $projectFusion['task_open'] === 1
    && $projectFusion['issue_total'] === 3 && $projectFusion['issue_open'] === 2);
$noneFusion = $integration->forProject(null);
rpr_check('集成无项目入参返回空计数', $noneFusion['project'] === null && array_sum(array_diff_key($noneFusion, ['project' => true])) === 0);
$missingFusion = $integration->forProject(999);
rpr_check('集成项目不存在返回空关联', $missingFusion['project'] === null && $missingFusion['bom_count'] === 0 && $missingFusion['task_total'] === 0);

$brokenPdo = new PDO('sqlite::memory:');
$brokenPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$broken = new RndIntegrationService($brokenPdo);
$brokenOverview = $broken->overview();
rpr_check('集成异常降级为 0 不抛出', array_sum($brokenOverview) === 0 && count($brokenOverview) === 9);
$brokenProject = $broken->forProject(1);
rpr_check('集成异常 forProject 降级', $brokenProject['project'] === null && $brokenProject['bom_count'] === 0 && $brokenProject['issue_total'] === 0);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
