<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function rp_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}
function rp_throws(callable $fn, string $class): bool
{
    try {
        $fn();
    } catch (Throwable $e) {
        return $e instanceof $class;
    }
    return false;
}
/** @param array<int,array<string,mixed>> $rows @return array<string,mixed> */
function rp_row(array $rows, int $id): array
{
    foreach ($rows as $row) {
        if ((int) ($row['id'] ?? 0) === $id) { return $row; }
    }
    return [];
}
/** 与 database/127_rnd_management.sql 字段一致的 SQLite 内存表。 */
function rp_create_schema(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE sc_rnd_project (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        project_no TEXT NOT NULL UNIQUE,
        name TEXT NOT NULL DEFAULT '',
        project_type TEXT NOT NULL DEFAULT '',
        stage TEXT NOT NULL DEFAULT 'concept',
        status TEXT NOT NULL DEFAULT 'active',
        owner TEXT NOT NULL DEFAULT '',
        start_date TEXT NULL,
        target_date TEXT NULL,
        budget_cents INTEGER NOT NULL DEFAULT 0,
        spent_cents INTEGER NOT NULL DEFAULT 0,
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL
    )");
    $pdo->exec("CREATE TABLE sc_rnd_requirement (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        req_no TEXT NOT NULL UNIQUE,
        project_id INTEGER NOT NULL,
        title TEXT NOT NULL DEFAULT '',
        description TEXT NOT NULL DEFAULT '',
        priority TEXT NOT NULL DEFAULT 'p2',
        status TEXT NOT NULL DEFAULT 'draft',
        owner TEXT NOT NULL DEFAULT '',
        acceptance_criteria TEXT NOT NULL DEFAULT '',
        estimate_points REAL NOT NULL DEFAULT 0,
        iteration_id INTEGER NULL,
        release_id INTEGER NULL,
        due_date TEXT NULL,
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL
    )");
    $pdo->exec("CREATE TABLE sc_rnd_defect (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        defect_no TEXT NOT NULL UNIQUE,
        project_id INTEGER NOT NULL,
        requirement_id INTEGER NULL,
        title TEXT NOT NULL DEFAULT '',
        description TEXT NOT NULL DEFAULT '',
        severity TEXT NOT NULL DEFAULT 'major',
        status TEXT NOT NULL DEFAULT 'open',
        owner TEXT NOT NULL DEFAULT '',
        found_in_release TEXT NOT NULL DEFAULT '',
        root_cause TEXT NOT NULL DEFAULT '',
        resolved_in_release TEXT NULL,
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL
    )");
    $pdo->exec("CREATE TABLE sc_rnd_iteration (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        iteration_no TEXT NOT NULL UNIQUE,
        project_id INTEGER NOT NULL,
        name TEXT NOT NULL DEFAULT '',
        goal TEXT NOT NULL DEFAULT '',
        status TEXT NOT NULL DEFAULT 'planned',
        capacity_points REAL NOT NULL DEFAULT 0,
        planned_points REAL NOT NULL DEFAULT 0,
        start_date TEXT NULL,
        end_date TEXT NULL,
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL
    )");
    $pdo->exec("CREATE TABLE sc_rnd_release (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        release_no TEXT NOT NULL UNIQUE,
        project_id INTEGER NOT NULL,
        version TEXT NOT NULL DEFAULT '',
        name TEXT NOT NULL DEFAULT '',
        status TEXT NOT NULL DEFAULT 'draft',
        gate TEXT NOT NULL DEFAULT 'validation',
        planned_date TEXT NULL,
        released_at TEXT NULL,
        notes TEXT NOT NULL DEFAULT '',
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL
    )");
    $pdo->exec("CREATE TABLE sc_rnd_gate_review (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        project_id INTEGER NOT NULL,
        gate TEXT NOT NULL,
        status TEXT NOT NULL DEFAULT 'pending',
        reviewer TEXT NOT NULL DEFAULT '',
        decision_note TEXT NOT NULL DEFAULT '',
        decided_at TEXT NULL,
        created_at TEXT NOT NULL,
        UNIQUE(project_id, gate)
    )");
    $pdo->exec("CREATE TABLE sc_rnd_event (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        project_id INTEGER NOT NULL DEFAULT 0,
        entity_type TEXT NOT NULL DEFAULT 'project',
        entity_id INTEGER NOT NULL DEFAULT 0,
        actor TEXT NOT NULL DEFAULT '',
        action TEXT NOT NULL DEFAULT '',
        message TEXT NOT NULL DEFAULT '',
        created_at TEXT NOT NULL
    )");
}

echo '研发管理仓储 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
rp_create_schema($pdo);
$repo = new PdoRndRepository($pdo);

// --- 项目 ---
$p1 = $repo->createProject([
    'name' => '智能网关 NPI',
    'project_type' => 'npi',
    'stage' => 'development',
    'owner' => '陈工',
    'start_date' => '2026-10-01',
    'target_date' => '2027-01-31',
    'budget_cents' => 200000000,
    'spent_cents' => 120000000,
]);
$p2 = $repo->createProject(['name' => '边缘计算平台 IPD', 'project_type' => 'ipd', 'owner' => '李工']);
$p1Row = $repo->findProject($p1);
$p2Row = $repo->findProject($p2);
rp_check('创建项目返回自增 ID', $p1 > 0 && $p2 > $p1);
rp_check('项目单号符合 RDP-Ymd-XXXXX', $p1Row !== null && preg_match('/^RDP-\d{8}-[0-9A-F]{5}$/', (string) $p1Row['project_no']) === 1);
rp_check('项目默认阶段/状态', $p2Row !== null && $p2Row['stage'] === 'concept' && $p2Row['status'] === 'active');
rp_check('项目列表按 ID 倒序', count($repo->projects()) === 2 && (int) $repo->projects()[0]['id'] === $p2);
rp_check('按 ID 查找项目与不存在返回 null', $repo->findProject($p1) !== null && $repo->findProject(99999) === null);

// --- 需求 ---
$r1 = $repo->createRequirement([
    'project_id' => $p1,
    'title' => '网关固件 OTA 升级',
    'priority' => 'p0',
    'estimate_points' => 8,
    'due_date' => date('Y-m-d', strtotime('-3 days')),
    'acceptance_criteria' => '升级成功率 ≥ 99.5%',
]);
$r2 = $repo->createRequirement(['project_id' => $p1, 'title' => '多协议南向接入', 'priority' => 'p1']);
$r3 = $repo->createRequirement(['project_id' => $p2, 'title' => '边缘任务调度器']);
rp_check('创建需求返回自增 ID', $r1 > 0 && $r2 > $r1 && $r3 > $r2);
$r1Row = rp_row($repo->requirements($p1), $r1);
$r3Row = rp_row($repo->requirements(), $r3);
rp_check('需求单号/优先级/估算点落库', preg_match('/^REQ-\d{8}-[0-9A-F]{5}$/', (string) ($r1Row['req_no'] ?? '')) === 1
    && ($r1Row['priority'] ?? '') === 'p0' && (float) ($r1Row['estimate_points'] ?? -1) === 8.0);
rp_check('需求默认值（p2/draft）', ($r3Row['priority'] ?? '') === 'p2' && ($r3Row['status'] ?? '') === 'draft');
rp_check('需求列表与项目筛选', count($repo->requirements()) === 3
    && count($repo->requirements($p1)) === 2 && count($repo->requirements($p2)) === 1);
rp_check('需求状态筛选', count($repo->requirements($p1, 'draft')) === 2 && count($repo->requirements($p1, 'released')) === 0);

// --- 缺陷 ---
$d1 = $repo->createDefect([
    'project_id' => $p1,
    'requirement_id' => $r1,
    'title' => 'OTA 断点续传偶发失败',
    'severity' => 'blocker',
    'found_in_release' => 'v1.0.0-rc2',
]);
$d2 = $repo->createDefect(['project_id' => $p1, 'title' => '诊断隧道会话超时不生效', 'severity' => 'critical']);
$d3 = $repo->createDefect(['project_id' => $p2, 'title' => 'Web 控制台文案错别字', 'severity' => 'minor', 'status' => 'closed']);
rp_check('创建缺陷返回自增 ID', $d1 > 0 && $d2 > $d1 && $d3 > $d2);
$d1Row = rp_row($repo->defects($p1), $d1);
rp_check('缺陷单号/严重级落库', preg_match('/^DEF-\d{8}-[0-9A-F]{5}$/', (string) ($d1Row['defect_no'] ?? '')) === 1
    && ($d1Row['severity'] ?? '') === 'blocker' && (int) ($d1Row['requirement_id'] ?? 0) === $r1);
rp_check('缺陷列表与筛选', count($repo->defects()) === 3 && count($repo->defects($p1)) === 2
    && count($repo->defects($p1, 'open')) === 2 && count($repo->defects($p2, 'closed')) === 1);

// --- 迭代 ---
$i1 = $repo->createIteration([
    'project_id' => $p1,
    'name' => 'Sprint 7 · 远程诊断',
    'goal' => '远程诊断与 OTA 主链路。',
    'capacity_points' => 40,
    'planned_points' => 21,
    'start_date' => '2026-11-15',
    'end_date' => '2026-12-12',
]);
rp_check('创建迭代返回自增 ID', $i1 > 0);
$i1Row = rp_row($repo->iterations($p1), $i1);
rp_check('迭代单号与容量落库', preg_match('/^ITR-\d{8}-[0-9A-F]{5}$/', (string) ($i1Row['iteration_no'] ?? '')) === 1
    && (float) ($i1Row['capacity_points'] ?? -1) === 40.0 && ($i1Row['status'] ?? '') === 'planned');

// --- 发布 ---
$rel1 = $repo->createRelease([
    'project_id' => $p1,
    'version' => 'v1.0.0',
    'name' => '网关首发',
    'gate' => 'validation',
    'planned_date' => '2027-01-15',
]);
rp_check('创建发布返回自增 ID', $rel1 > 0);
$rel1Row = rp_row($repo->releases($p1), $rel1);
rp_check('发布单号与列表', preg_match('/^REL-\d{8}-[0-9A-F]{5}$/', (string) ($rel1Row['release_no'] ?? '')) === 1
    && count($repo->releases()) === 1 && ($rel1Row['status'] ?? '') === 'draft');

// --- 引用完整性（写前校验同项目，防止孤儿/跨项目脏数据让引擎整域回退） ---
$r4 = $repo->createRequirement(['project_id' => $p1, 'title' => '关联迭代需求', 'iteration_id' => $i1]);
rp_check('需求可关联同项目迭代', $r4 > 0);
rp_check('跨项目迭代引用拒绝', rp_throws(fn () => $repo->createRequirement(['project_id' => $p2, 'title' => 'x', 'iteration_id' => $i1]), RuntimeException::class));
rp_check('不存在发布引用拒绝', rp_throws(fn () => $repo->createRequirement(['project_id' => $p1, 'title' => 'x', 'release_id' => 99999]), RuntimeException::class));
rp_check('缺陷引用跨项目需求拒绝', rp_throws(fn () => $repo->createDefect(['project_id' => $p1, 'title' => 'x', 'requirement_id' => $r3]), RuntimeException::class));

// --- 需求迁移与事件 ---
$repo->transitionRequirement($r1, 'review', 7, '进入需求评审');
$r1Row = rp_row($repo->requirements($p1), $r1);
rp_check('需求合法迁移改变状态', ($r1Row['status'] ?? '') === 'review');
$reviewEvent = null;
foreach ($repo->events($p1) as $event) {
    if (($event['entity_type'] ?? '') === 'requirement' && (int) ($event['entity_id'] ?? 0) === $r1 && ($event['action'] ?? '') === 'review') {
        $reviewEvent = $event;
        break;
    }
}
rp_check('迁移写入事件（中文消息/操作者）', $reviewEvent !== null
    && str_contains((string) $reviewEvent['message'], '草稿')
    && str_contains((string) $reviewEvent['message'], '评审中')
    && (string) $reviewEvent['actor'] === '7');
rp_check('事件归属所属项目', $reviewEvent !== null && (int) $reviewEvent['project_id'] === $p1);
rp_check('非法需求迁移抛 InvalidArgumentException', rp_throws(fn () => $repo->transitionRequirement($r2, 'in_dev'), InvalidArgumentException::class));
rp_check('未知目标状态抛 InvalidArgumentException', rp_throws(fn () => $repo->transitionRequirement($r2, 'done'), InvalidArgumentException::class));
rp_check('需求不存在抛 RuntimeException', rp_throws(fn () => $repo->transitionRequirement(99999, 'review'), RuntimeException::class));

// --- 缺陷/迭代/发布迁移 ---
$repo->transitionDefect($d1, 'triage', 8, '进入分诊');
$repo->transitionDefect($d1, 'fixing', 8, '转入修复');
rp_check('缺陷合法迁移', (rp_row($repo->defects($p1), $d1)['status'] ?? '') === 'fixing');
rp_check('非法缺陷迁移抛 InvalidArgumentException', rp_throws(fn () => $repo->transitionDefect($d1, 'closed'), InvalidArgumentException::class));

$repo->transitionIteration($i1, 'active');
rp_check('迭代合法迁移', (rp_row($repo->iterations(), $i1)['status'] ?? '') === 'active');
rp_check('非法迭代迁移抛 InvalidArgumentException', rp_throws(fn () => $repo->transitionIteration($i1, 'planned'), InvalidArgumentException::class));
rp_check('迭代不存在抛 RuntimeException', rp_throws(fn () => $repo->transitionIteration(99999, 'active'), RuntimeException::class));

$repo->transitionRelease($rel1, 'testing');
rp_check('发布合法迁移', (rp_row($repo->releases(), $rel1)['status'] ?? '') === 'testing');
rp_check('非法发布迁移抛 InvalidArgumentException', rp_throws(fn () => $repo->transitionRelease($rel1, 'released'), InvalidArgumentException::class));
$repo->transitionRelease($rel1, 'approved');
$repo->transitionRelease($rel1, 'released');
$rel1Row = rp_row($repo->releases(), $rel1);
rp_check('发布 released 写入 released_at', ($rel1Row['status'] ?? '') === 'released' && !empty($rel1Row['released_at']));
rp_check('发布不存在抛 RuntimeException', rp_throws(fn () => $repo->transitionRelease(99999, 'testing'), RuntimeException::class));

// --- 阶段门评审 upsert ---
$gateFirst = $repo->reviewGate($p1, 'concept', 'approved', '王工', '立项通过');
$gateSecond = $repo->reviewGate($p1, 'concept', 'rejected', '李工', '复评驳回');
$reviews = $repo->gateReviews($p1);
rp_check('同项目同阶段门 upsert 不重复', $gateFirst === $gateSecond && count($reviews) === 1);
rp_check('阶段门复审覆盖结论与评审人', ($reviews[0]['status'] ?? '') === 'rejected'
    && ($reviews[0]['reviewer'] ?? '') === '李工' && !empty($reviews[0]['decided_at']));
rp_check('非法阶段门抛 InvalidArgumentException', rp_throws(fn () => $repo->reviewGate($p1, 'unknown', 'approved', '王工'), InvalidArgumentException::class));
rp_check('非法评审结论抛 InvalidArgumentException', rp_throws(fn () => $repo->reviewGate($p1, 'plan', 'maybe', '王工'), InvalidArgumentException::class));
rp_check('评审项目不存在抛 RuntimeException', rp_throws(fn () => $repo->reviewGate(99999, 'plan', 'approved', '王工'), RuntimeException::class));

// --- 非法输入 ---
rp_check('空标题拒绝', rp_throws(fn () => $repo->createRequirement(['project_id' => $p1, 'title' => '   ']), InvalidArgumentException::class));
rp_check('非法严重级拒绝', rp_throws(fn () => $repo->createDefect(['project_id' => $p1, 'title' => 'x', 'severity' => 'fatal']), InvalidArgumentException::class));
rp_check('非法项目类型拒绝', rp_throws(fn () => $repo->createProject(['name' => 'x', 'project_type' => 'unknown']), InvalidArgumentException::class));
rp_check('负估算点拒绝', rp_throws(fn () => $repo->createRequirement(['project_id' => $p1, 'title' => 'x', 'estimate_points' => -1]), InvalidArgumentException::class));
rp_check('非法日期格式拒绝', rp_throws(fn () => $repo->createProject(['name' => 'x', 'project_type' => 'npi', 'start_date' => '2026/01/01']), InvalidArgumentException::class));
rp_check('空发布版本拒绝', rp_throws(fn () => $repo->createRelease(['project_id' => $p1, 'version' => '', 'gate' => 'launch']), InvalidArgumentException::class));
rp_check('负迭代容量拒绝', rp_throws(fn () => $repo->createIteration(['project_id' => $p1, 'name' => 'x', 'capacity_points' => -1]), InvalidArgumentException::class));
rp_check('引用不存在项目抛 RuntimeException', rp_throws(fn () => $repo->createRequirement(['project_id' => 99999, 'title' => 'x']), RuntimeException::class));

// --- 事件列表 ---
$allEvents = $repo->events();
rp_check('事件按 created_at/id 倒序', count($allEvents) >= 10 && (int) $allEvents[0]['id'] >= (int) $allEvents[count($allEvents) - 1]['id']);
rp_check('事件 limit 生效', count($repo->events(null, 5)) === 5);
$p1Events = $repo->events($p1, 10);
$eventsScoped = true;
foreach ($p1Events as $event) {
    if ((int) $event['project_id'] !== $p1) { $eventsScoped = false; break; }
}
rp_check('事件按项目筛选', count($p1Events) === 10 && $eventsScoped);

// --- 度量汇总 ---
$repo->reviewGate($p1, 'validation', 'approved', '王工', '发布评审通过');
$summary = $repo->summary();
rp_check('summary 项目计数', $summary['projects'] === 2 && $summary['active_projects'] === 2);
rp_check('summary 需求计数', $summary['requirements'] === 4 && $summary['released_requirements'] === 0);
rp_check('summary WIP 计入在研需求与在处理缺陷', $summary['wip'] === 1);
rp_check('summary 缺陷计数', $summary['open_defects'] === 2 && $summary['blocker_defects'] === 1 && $summary['critical_defects'] === 1);
rp_check('summary 发布计数', $summary['release_total'] === 1 && $summary['release_ready'] === 1);
rp_check('summary 逾期需求计数', $summary['overdue_requirements'] === 1);
$summaryKeys = ['projects', 'active_projects', 'requirements', 'released_requirements', 'open_defects', 'blocker_defects', 'critical_defects', 'wip', 'release_total', 'release_ready', 'overdue_requirements'];
rp_check('summary 返回 11 个约定键', count($summary) === 11 && array_diff($summaryKeys, array_keys($summary)) === []);

$emptyPdo = new PDO('sqlite::memory:');
$emptyPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
rp_create_schema($emptyPdo);
$emptySummary = (new PdoRndRepository($emptyPdo))->summary();
$allZero = true;
foreach ($emptySummary as $value) {
    if ($value !== 0) { $allZero = false; break; }
}
rp_check('空库 summary 全为 0', $allZero && count($emptySummary) === 11);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
