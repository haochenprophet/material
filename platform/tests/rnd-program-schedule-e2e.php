<?php
declare(strict_types=1);
/**
 * R&D 计划日期 → 页面 KPI 的 DB 模式 E2E（backdated 程序）。
 * 目标：证明“新建程序有计划日期后，延期/健康/逾期不再恒 0”。
 */
putenv('AUTH_SOURCE=demo');
$dbFile = __DIR__ . '/../storage/tmp-rnd-program-schedule-' . getmypid() . '-' . bin2hex(random_bytes(4)) . '.sqlite';
putenv('DB_DSN=sqlite:' . $dbFile);
putenv('DB_USER=schedule');
putenv('DB_PASS=schedule');
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function rse_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}
function rse_render(string $path): array
{
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = $path;
    $_GET = [];
    $_POST = [];
    ob_start();
    $fatal = '';
    try { CuiRouter::dispatch(); } catch (Throwable $e) { $fatal = $e->getMessage(); }
    return ['html' => (string) ob_get_clean(), 'code' => http_response_code(), 'fatal' => $fatal];
}
function rse_kpi(string $html, string $label): string
{
    return preg_match('~<b>([^<]*)</b><span>' . preg_quote($label, '~') . '</span>~', $html, $m) === 1 ? trim($m[1]) : '';
}

try {
    $pdo = new PDO('sqlite:' . $dbFile);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    // 复用程序仓储测试的 sc_rnd_* schema（与迁移字段保持一致）。
    $src = (string) file_get_contents(PLATFORM_PATH . '/tests/rnd-program-repository.php');
    preg_match_all('/\$pdo->exec\("(CREATE TABLE.*?)"\);/s', $src, $m);
    foreach ($m[1] as $ddl) {
        if (!str_starts_with($ddl, 'CREATE TABLE sc_rnd_')) { continue; }
        $pdo->exec(preg_replace('/\{\$\w+\}/', '', $ddl));
    }
    // 页面/融合服务需要的最小既有业务表。
    foreach (['sc_material', 'sc_bom', 'sc_bom_line', 'sc_demand', 'sc_contract', 'sc_project', 'sc_task', 'sc_issue'] as $t) {
        $pdo->exec("CREATE TABLE {$t} (id INTEGER PRIMARY KEY AUTOINCREMENT)");
    }
    $pdo->exec('ALTER TABLE sc_bom ADD COLUMN project_id INTEGER');
    $pdo->exec('ALTER TABLE sc_bom_line ADD COLUMN bom_id INTEGER');
    $pdo->exec('ALTER TABLE sc_demand ADD COLUMN project_id INTEGER');
    $pdo->exec('ALTER TABLE sc_contract ADD COLUMN project_id INTEGER');
    $pdo->exec('ALTER TABLE sc_project ADD COLUMN name TEXT');
    $pdo->exec('ALTER TABLE sc_task ADD COLUMN project_id INTEGER');
    $pdo->exec('ALTER TABLE sc_task ADD COLUMN status TEXT');
    $pdo->exec('ALTER TABLE sc_issue ADD COLUMN state TEXT');
    $pdo->exec('ALTER TABLE sc_issue ADD COLUMN source_ref_type TEXT');
    $pdo->exec('ALTER TABLE sc_issue ADD COLUMN source_ref_id TEXT');
    $pdo->exec('CREATE TABLE sc_rnd_excellence_assessment (id INTEGER PRIMARY KEY AUTOINCREMENT, program_id INTEGER NOT NULL UNIQUE, vision_json TEXT, team_json TEXT, craft_json TEXT, demo_json TEXT, ship_json TEXT, review_json TEXT, secrecy TEXT, redlines_json TEXT, claims_json TEXT, dri_json TEXT, hardware_json TEXT, updated_by TEXT, created_at TEXT, updated_at TEXT)');
    $pdo->exec('CREATE TABLE sc_rnd_excellence_event (id INTEGER PRIMARY KEY AUTOINCREMENT, program_id INTEGER NOT NULL DEFAULT 0, entity_type TEXT NOT NULL DEFAULT \'\', entity_id INTEGER NOT NULL DEFAULT 0, action TEXT NOT NULL DEFAULT \'\', actor TEXT NOT NULL DEFAULT \'\', payload_json TEXT NOT NULL, created_at TEXT NOT NULL, prev_hash TEXT NOT NULL DEFAULT \'\', row_hash TEXT NOT NULL DEFAULT \'\')');
    $dbPdoProperty = new ReflectionProperty(Database::class, 'pdo');
    $dbPdoProperty->setAccessible(true);
    $dbPdoProperty->setValue(null, $pdo);

    $today = new DateTimeImmutable('today');
    $repo = new PdoRndProgramRepository($pdo);
    $freshId = $repo->createProgram([
        'name' => 'Fresh Schedule E2E', 'industry' => 'laptop', 'product_type' => 'notebook',
        'customer' => 'E2E', 'pm_owner' => 'PM-E2E',
        'start_date' => $today->modify('+30 days')->format('Y-m-d'),
        'target_date' => $today->modify('+400 days')->format('Y-m-d'),
    ]);
    $freshLoaded = RndProgramPageData::engine();
    $freshMetrics = $freshLoaded['engine']->metrics();
    $freshHealth = $freshLoaded['engine']->programHealth((string) $freshId);
    $freshFinal = $freshLoaded['engine']->finalItemSummary((string) $freshId);
    rse_check('fresh 程序延期/健康/逾期负控', ($freshLoaded['source'] ?? '') === 'database'
        && ($freshMetrics['delayed'] ?? -1) === 0 && ($freshHealth['score'] ?? 0) === 100
        && ($freshFinal['overdue'] ?? -1) === 0);
    Auth::attempt('admin@demo', 'demo123');
    $freshPage = rse_render('/rnd');
    rse_check('fresh 页面 KPI 负控', rse_kpi($freshPage['html'], '延期阶段') === '0'
        && rse_kpi($freshPage['html'], '平均健康分') === '100');
    $freshFinalPage = rse_render('/rnd/final-items');
    rse_check('fresh Final Item 逾期 KPI=0', rse_kpi($freshFinalPage['html'], '逾期') === '0');

    $start = $today->modify('-500 days')->format('Y-m-d');
    $target = $today->modify('-100 days')->format('Y-m-d');
    $programId = $repo->createProgram([
        'name' => 'Backdated Schedule E2E', 'industry' => 'laptop', 'product_type' => 'notebook',
        'customer' => 'E2E', 'pm_owner' => 'PM-E2E', 'start_date' => $start, 'target_date' => $target,
    ]);
    $phases = $repo->phases($programId);
    rse_check('backdated 程序阶段计划日期完整', count($phases) === 9 && count(array_filter($phases, static fn (array $r): bool => ($r['planned_start'] ?? '') !== '' && ($r['planned_end'] ?? '') !== '')) === 9);
    rse_check('backdated 程序末阶段在目标日结束', ($phases[8]['planned_end'] ?? '') === $target);

    $loaded = RndProgramPageData::engine();
    rse_check('DB 模式页面数据 source=database', ($loaded['source'] ?? '') === 'database');
    $metrics = $loaded['engine']->metrics();
    $detailEngine = $loaded['engine']->programHealth((string) $programId);
    rse_check('引擎延期/健康度非 0（backdated）', ($metrics['delayed'] ?? 0) > 0 && ($detailEngine['score'] ?? 100) < 100);

    Auth::attempt('admin@demo', 'demo123');
    $rndPage = rse_render('/rnd');
    $delayKpi = rse_kpi($rndPage['html'], '延期阶段');
    $healthKpi = rse_kpi($rndPage['html'], '平均健康分');
    rse_check('/rnd 渲染无致命错误', $rndPage['fatal'] === '' && $rndPage['html'] !== '', 'fatal=' . $rndPage['fatal']);
    rse_check('/rnd 延期阶段 KPI 非 0', $delayKpi !== '' && $delayKpi !== '0', $delayKpi);
    rse_check('/rnd 平均健康分 < 100', $healthKpi !== '' && (int) $healthKpi < 100, $healthKpi);
    $expectedAverage = (int) round((float) ($loaded['engine']->metrics()['avg_health'] ?? 0));
    rse_check('/rnd 平均健康分包含 0 分程序（与引擎同口径）', $healthKpi !== '' && (int) $healthKpi === $expectedAverage, $healthKpi . '/' . $expectedAverage);

    $detailPage = rse_render('/rnd/programs/' . $programId);
    rse_check('程序详情显示延期/健康扣分', $detailPage['fatal'] === '' && str_contains($detailPage['html'], '存在延期阶段')
        && str_contains($detailPage['html'], 'Backdated Schedule E2E'));

    $finalPage = rse_render('/rnd/final-items');
    $overdueKpi = rse_kpi($finalPage['html'], '逾期');
    rse_check('/rnd/final-items 逾期 KPI 非 0', $finalPage['fatal'] === '' && $overdueKpi !== '' && (int) $overdueKpi > 0, $overdueKpi);
    $rndViewSrc = (string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd.php');
    rse_check('行业均值不排除真实 0 分程序', !str_contains($rndViewSrc, "health_score'] > 0"));
} finally {
    if (isset($dbPdoProperty) && $dbPdoProperty instanceof ReflectionProperty) {
        $dbPdoProperty->setValue(null, null);
    }
    $pdo = null;
    gc_collect_cycles();
    @unlink($dbFile);
}
echo PHP_EOL . 'rnd-program-schedule-e2e 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
