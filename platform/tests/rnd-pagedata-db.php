<?php
declare(strict_types=1);
/**
 * PageData 数据库路径集成测试（inline SQLite；唯一临时库，进程内顺序执行）。
 * 覆盖：source/硬件行/审计行/重复提示/财务趋势/周报。
 */
$dbPath = dirname(__DIR__) . '/storage/tmp-pagedata-' . getmypid() . '.sqlite';
@unlink($dbPath);
putenv('DB_DSN=sqlite:' . $dbPath);
putenv('DB_USER=test');
putenv('DB_PASS=');
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function pdt_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo "  PASS  {$label}\n";
    } else {
        $fail++;
        echo "  FAIL  {$label}" . ($detail !== '' ? ' — ' . $detail : '') . "\n";
    }
}
$pdo = new PDO('sqlite:' . $dbPath);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE sc_rnd_function_item (id INTEGER PRIMARY KEY AUTOINCREMENT, program_id INTEGER NOT NULL, function_key TEXT NOT NULL, title TEXT NOT NULL, status TEXT NOT NULL DEFAULT 'planned', critical INTEGER NOT NULL DEFAULT 0, deliverable TEXT NOT NULL DEFAULT '', owner TEXT NOT NULL DEFAULT '', evidence TEXT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)");
$pdo->exec("CREATE TABLE sc_rnd_concept_feature (id INTEGER PRIMARY KEY AUTOINCREMENT, program_id INTEGER NOT NULL, name TEXT NOT NULL, function_key TEXT NOT NULL, status TEXT NOT NULL DEFAULT 'defined', critical INTEGER NOT NULL DEFAULT 0, evidence TEXT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)");
$pdo->exec("CREATE TABLE sc_rnd_finance_snapshot (id INTEGER PRIMARY KEY AUTOINCREMENT, program_id INTEGER NOT NULL, budget REAL NOT NULL DEFAULT 0, committed REAL NOT NULL DEFAULT 0, spent REAL NOT NULL DEFAULT 0, forecast REAL NOT NULL DEFAULT 0, unit_cost REAL NOT NULL DEFAULT 0, price REAL NOT NULL DEFAULT 0, volume INTEGER NOT NULL DEFAULT 0, note TEXT NOT NULL DEFAULT '', captured_by TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL)");
$pdo->exec("CREATE TABLE sc_rnd_excellence_assessment (id INTEGER PRIMARY KEY AUTOINCREMENT, program_id INTEGER NOT NULL UNIQUE, vision_json TEXT, team_json TEXT, craft_json TEXT, demo_json TEXT, ship_json TEXT, review_json TEXT, secrecy TEXT, redlines_json TEXT, claims_json TEXT, dri_json TEXT, hardware_json TEXT, updated_by TEXT, created_at TEXT, updated_at TEXT)");
$pdo->exec("CREATE TABLE sc_rnd_excellence_event (id INTEGER PRIMARY KEY AUTOINCREMENT, program_id INTEGER NOT NULL DEFAULT 0, entity_type TEXT NOT NULL DEFAULT '', entity_id INTEGER NOT NULL DEFAULT 0, action TEXT NOT NULL DEFAULT '', actor TEXT NOT NULL DEFAULT '', payload_json TEXT NOT NULL, prev_hash TEXT NOT NULL DEFAULT '', row_hash TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL)");

$now = '2026-12-08 12:00:00';
$pdo->exec("INSERT INTO sc_rnd_function_item (program_id,function_key,title,status,critical,deliverable,owner,evidence,created_at,updated_at) VALUES (1,'thermal','热设计评审','done',1,'热仿真','张工','RPT-1','$now','$now')");
$pdo->exec("INSERT INTO sc_rnd_function_item (program_id,function_key,title,status,critical,deliverable,owner,evidence,created_at,updated_at) VALUES (1,'thermal','热设计评审','in_progress',0,'','李工','','$now','$now')");
$pdo->exec("INSERT INTO sc_rnd_concept_feature (program_id,name,function_key,status,critical,evidence,created_at,updated_at) VALUES (1,'18h 续航','battery','validated',1,'lab','$now','$now')");
$pdo->exec("INSERT INTO sc_rnd_concept_feature (program_id,name,function_key,status,critical,evidence,created_at,updated_at) VALUES (1,'18h 续航','battery','defined',0,'','$now','$now')");
$pdo->exec("INSERT INTO sc_rnd_finance_snapshot (program_id,budget,committed,spent,forecast,unit_cost,price,volume,note,captured_by,created_at) VALUES (1,1000,800,500,900,600,1000,1000,'Q3','BP','2026-12-01 10:00:00')");
$pdo->exec("INSERT INTO sc_rnd_finance_snapshot (program_id,budget,committed,spent,forecast,unit_cost,price,volume,note,captured_by,created_at) VALUES (1,1200,900,600,1100,610,1000,1000,'Q4','BP','2026-12-08 10:00:00')");
$pdo->exec("INSERT INTO sc_rnd_finance_snapshot (program_id,budget,committed,spent,forecast,unit_cost,price,volume,note,captured_by,created_at) VALUES (2,300,100,100,250,500,900,500,'Q4','BP','2026-12-08 11:00:00')");
$hardware = json_encode([
    'tradeoffs' => [['decision' => '电池不可换', 'option_a' => '可换', 'option_b' => '一体', 'impact' => '厚度 -1mm', 'dropped' => '可换', 'cost_delta' => -5]],
    'prototype_rounds' => 3,
    'thermal' => ['validated' => true, 'max_surface_c' => 43],
    'battery' => ['validated' => true, 'wh' => 70, 'hours' => 12],
    'new_sku' => false,
    'serviceability' => ['decision' => 'sealed', 'reason' => '一体优先'],
    'sustained_load' => ['load_minutes' => 45, 'max_surface_c' => 43, 'battery_hours' => 6, 'throttled' => false],
    'repair_evidence' => ['disassembly_steps' => 8, 'key_parts_reachable' => true, 'tools' => ['PH0'], 'fasteners_standard' => true],
]);
$pdo->exec("INSERT INTO sc_rnd_excellence_assessment (program_id,vision_json,team_json,craft_json,demo_json,ship_json,review_json,secrecy,redlines_json,claims_json,dri_json,hardware_json,updated_by,created_at,updated_at) VALUES (1,'{}','{}','{}','{}','{}','{}','internal','[]','[]','{}'," . $pdo->quote($hardware) . ",'QA','$now','$now')");
$events = [
    ['assessment', 0, 'hardware_saved', ['gates_passed' => 6, 'blockers' => 0]],
    ['function_item', 1, 'item_status_changed', ['item_id' => 1, 'from' => 'planned', 'to' => 'done']],
    ['concept_feature', 2, 'feature_status_changed', ['feature_id' => 2, 'from' => 'defined', 'to' => 'validated']],
    ['program', 9, 'npi_gate_decision', ['npi_program_id' => 9, 'decision' => 'approved', 'stage' => 'dvt']],
];
foreach ($events as [$entityType, $entityId, $action, $payload]) {
    $stmt = $pdo->prepare('INSERT INTO sc_rnd_excellence_event (program_id,entity_type,entity_id,action,actor,payload_json,prev_hash,row_hash,created_at) VALUES (?,?,?,?,?,?,?,?,?)');
    $stmt->execute([1, $entityType, $entityId, $action, 'QA', json_encode($payload), '', '', $now]);
}

$data = RndFunctionMatrixPageData::data();
pdt_check('DB 路径 source=database', $data['source'] === 'database' && $data['persisted'] === true);
pdt_check('硬件行 1 条且 ready', count($data['hardware_rows']) === 1 && $data['hardware_rows'][0]['ready'] === true);
pdt_check('硬件行含服务寿命字段', array_key_exists('spare_parts_years', $data['hardware_rows'][0]) && ($data['hardware_rows'][0]['spare_parts_years'] ?? -1) === 0);
pdt_check('硬件行含电池可更换字段', array_key_exists('battery_replaceable_by_user', $data['hardware_rows'][0]) && $data['hardware_rows'][0]['battery_replaceable_by_user'] === null);
pdt_check('硬件审计 1 条', count($data['hardware_audit_rows']) === 1 && $data['hardware_audit_rows'][0]['gates_passed'] === 6);
pdt_check('事项审计 1 条', count($data['item_audit_rows']) === 1 && $data['item_audit_rows'][0]['to'] === 'done');
pdt_check('特性审计 1 条', count($data['feature_audit_rows']) === 1 && $data['feature_audit_rows'][0]['to'] === 'validated');
pdt_check('重复事项分组 1', count($data['duplicate_items']) === 1 && $data['duplicate_items'][0]['duplicate_count'] === 2);
pdt_check('重复特性分组 1', count($data['duplicate_features']) === 1 && $data['duplicate_features'][0]['duplicate_count'] === 2);
pdt_check('财务趋势 2 程序', count($data['finance_trends']) === 2);
$trend1 = $data['finance_trends'][0];
pdt_check('程序1 趋势 up', $trend1['direction'] === 'up' && $trend1['forecast_delta'] === 200.0 && $trend1['points'] === 2);
pdt_check('程序1 一致性诊断 ok', ($trend1['consistency']['ok'] ?? false) === true);
pdt_check('财务缺口键存在', array_key_exists('finance_gaps', $data) && is_array($data['finance_gaps']));
pdt_check('items/features 全量可读', count($data['items']) === 2 && count($data['features']) === 2);
$weekly = RndFunctionMatrixPageData::weeklyReport();
pdt_check('周报含 NPI 决策 1 条', count($weekly['npi_decisions']) === 1 && $weekly['npi_decisions'][0]['decision'] === 'approved');
pdt_check('周报含硬件失败键为空', $weekly['hardware_failed_keys'] === [] && $weekly['hardware_ready'] === 1);
$actions = RndFunctionMatrixPageData::nextActions();
pdt_check('下一步行动非空且只读', $actions !== [] && count($actions) <= 5);
$filtered1 = RndFunctionMatrixPageData::data(1);
pdt_check('程序1 过滤 items/features', $filtered1['filter_program_id'] === 1 && count($filtered1['items']) === 2 && count($filtered1['features']) === 2);
pdt_check('程序1 过滤硬件/重复/趋势', count($filtered1['hardware_rows']) === 1 && count($filtered1['duplicate_items']) === 1 && count($filtered1['finance_trends']) === 1, json_encode(['hw' => count($filtered1['hardware_rows']), 'dup' => count($filtered1['duplicate_items']), 'trend' => count($filtered1['finance_trends'])]));
$filtered2 = RndFunctionMatrixPageData::data(2);
pdt_check('程序2 过滤空事项/空硬件', $filtered2['filter_program_id'] === 2 && $filtered2['items'] === [] && $filtered2['hardware_rows'] === []);
pdt_check('程序2 仅有自身财务', count($filtered2['finance_rows']) === 1 && (int) $filtered2['finance_rows'][0]['program_id'] === 2, json_encode($filtered2['finance_rows']));
pdt_check('程序过滤后周报仍为全量', count(RndFunctionMatrixPageData::weeklyReport()['npi_decisions']) === 1);
$featureActions = RndFunctionMatrixPageData::featureActions();
pdt_check('DB 概念证据动作含 defined 缺证据', in_array('add_evidence', array_column($featureActions, 'action'), true));
RndFunctionMatrixPageData::clearDataCache();
$cacheFirst = RndFunctionMatrixPageData::data();
$cacheSecond = RndFunctionMatrixPageData::data();
pdt_check('请求内缓存返回同一结果', $cacheFirst === $cacheSecond && $cacheFirst['source'] === 'database');
$restrictedVisibility = ['finance' => true, 'enforce_secrecy' => true, 'audit' => false, 'program_ids' => [2]];
$restricted = RndFunctionMatrixPageData::data(null, $restrictedVisibility);
pdt_check('可见性 2：items/features/重复为空', $restricted['items'] === [] && $restricted['features'] === []
    && $restricted['duplicate_items'] === [] && $restricted['duplicate_features'] === []);
pdt_check('可见性 2：财务仅 program 2', count($restricted['finance_rows']) === 1
    && (int) $restricted['finance_rows'][0]['program_id'] === 2 && $restricted['finance_trends'] !== []
    && (int) $restricted['finance_trends'][0]['program_id'] === 2);
pdt_check('可见性 2：审计为空', $restricted['item_audit_rows'] === [] && $restricted['feature_audit_rows'] === []
    && $restricted['hardware_audit_rows'] === []);
pdt_check('可见性 2：次级区块不泄漏 program 1', RndFunctionMatrixPageData::featureActions(null, $restrictedVisibility) === []
    && !str_contains(json_encode([RndFunctionMatrixPageData::functionFocus(null, $restrictedVisibility), RndFunctionMatrixPageData::ownerSuggestions(null, $restrictedVisibility)], JSON_UNESCAPED_UNICODE), '张工'));
$restrictedImpact = RndFunctionMatrixPageData::changeImpact(1, 'item', 1, 'done', $restrictedVisibility);
pdt_check('可见性 2：impact 不读 program 1', isset($restrictedImpact['error'])
    || (float) ($restrictedImpact['before']['score'] ?? 0) === 0.0, json_encode($restrictedImpact));
$auditHidden = RndFunctionMatrixPageData::data(1, ['finance' => true, 'enforce_secrecy' => true, 'audit' => false, 'program_ids' => [1]]);
pdt_check('audit=false 清空 item/feature 审计', $auditHidden['item_audit_rows'] === [] && $auditHidden['feature_audit_rows'] === []);
$pdo->exec("INSERT INTO sc_rnd_function_item (program_id,function_key,title,status,critical,deliverable,owner,evidence,created_at,updated_at) VALUES (2,'software','缓存新增项','planned',0,'','','','$now','$now')");
pdt_check('缓存命中不立即刷新', count(RndFunctionMatrixPageData::data()['items']) === 2);
RndFunctionMatrixPageData::clearDataCache();
pdt_check('清缓存后读到新数据', count(RndFunctionMatrixPageData::data()['items']) === 3);
$pdo->exec("INSERT INTO sc_rnd_concept_feature (program_id,name,function_key,status,critical,evidence,created_at,updated_at) VALUES (1,'轻量化设计','mechanical','defined',0,'lab','$now','$now')");
$impactFeatureId = (int) $pdo->lastInsertId();
RndFunctionMatrixPageData::clearDataCache();
$impact = RndFunctionMatrixPageData::changeImpact(null, 'feature', $impactFeatureId, 'validated');
pdt_check('DB 影响分析：特性 validated 提升', ($impact['allowed'] ?? false) === true && ($impact['delta']['validated'] ?? 0) === 1, json_encode($impact));
pdt_check('DB 影响分析：未知 id 返回错误', isset(RndFunctionMatrixPageData::changeImpact(null, 'item', 999, 'done')['error']));

@unlink($dbPath);
echo PHP_EOL . 'rnd-pagedata-db 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
