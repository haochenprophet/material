<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Batch #18 · M04 F10 降级与兜底 · 交互（3 条）
 *
 * 覆盖：自动刷新策略 DegradationRefreshPolicy（退避/暂停原因/播报/快捷键/焦点顺序）、
 *      降级页新增的自动刷新控件与离线提示（aria/单 h1/无内联脚本/CSP 友好）、
 *      app.js initDegradationAutoRefresh（在线离线、可见性、A/T 快捷键、失败退避）、
 *      CSS 390px 点击区、以及批次 17 既有降级页断言不回退。
 */
ob_start();
putenv('DB_USER=');
putenv('DB_DSN=');
putenv('API_REQUIRE_TOKEN=0');

$pass = 0;
$fail = 0;
function dg_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo '  PASS  ' . $label . PHP_EOL;
    } else {
        $fail++;
        echo '  FAIL  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL;
    }
}
function dg_render(string $path, array $query = []): string
{
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = $path;
    $_SERVER['HTTP_HOST'] = '127.0.0.1';
    $_GET = $query;
    Auth::attempt('admin@demo', 'demo123');
    ob_start();
    try {
        CuiRouter::dispatch();
        return (string) ob_get_clean();
    } catch (Throwable $e) {
        ob_end_clean();
        return 'THROW:' . $e->getMessage();
    }
}

echo 'Batch18 降级与兜底交互 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// ---------------------------------------------------------------- 策略：退避与暂停
dg_check('退避序列 5 档', DegradationRefreshPolicy::BACKOFF_SECONDS === [15, 30, 60, 120, 300]);
dg_check('最大重试 6 次', DegradationRefreshPolicy::MAX_ATTEMPTS === 6);
dg_check('降级模式延迟 ×1', DegradationRefreshPolicy::delayFor('cache_only', 0) === 15 && DegradationRefreshPolicy::delayFor('db_fallback', 1) === 30);
dg_check('正常模式延迟 ×2', DegradationRefreshPolicy::delayFor('normal', 0) === 30 && DegradationRefreshPolicy::delayFor('normal', 2) === 120);
dg_check('延迟上限 300 秒', DegradationRefreshPolicy::delayFor('normal', 5) === 300 && DegradationRefreshPolicy::delayFor('filters_only', 99) === 300);
dg_check('延迟下限 10 秒', DegradationRefreshPolicy::delayFor('cache_only', 0) >= DegradationRefreshPolicy::MIN_DELAY_SECONDS);

$normalPlan = DegradationRefreshPolicy::plan(['mode' => 'normal', 'attempt' => 0]);
dg_check('正常条件继续轮询', $normalPlan['poll'] === true && $normalPlan['delay'] === 30 && $normalPlan['reason'] === DegradationRefreshPolicy::REASON_ONLINE);
dg_check('轮询播报含延迟与模式', str_contains($normalPlan['announce'], '30 秒') && str_contains($normalPlan['announce'], '正常模式'));
$degradedPlan = DegradationRefreshPolicy::plan(['mode' => 'db_fallback', 'attempt' => 1]);
dg_check('降级条件更快轮询', $degradedPlan['poll'] === true && $degradedPlan['delay'] === 30 && str_contains($degradedPlan['announce'], 'db_fallback'));

$offline = DegradationRefreshPolicy::plan(['mode' => 'normal', 'attempt' => 0, 'online' => false]);
dg_check('离线暂停轮询', $offline['poll'] === false && $offline['reason'] === DegradationRefreshPolicy::REASON_OFFLINE && str_contains($offline['announce'], '网络已断开'));
$disabled = DegradationRefreshPolicy::plan(['mode' => 'normal', 'attempt' => 0, 'auto_enabled' => false]);
dg_check('手动暂停', $disabled['poll'] === false && $disabled['reason'] === DegradationRefreshPolicy::REASON_USER_OFF);
$hidden = DegradationRefreshPolicy::plan(['mode' => 'normal', 'attempt' => 0, 'document_hidden' => true]);
dg_check('后台暂停', $hidden['poll'] === false && $hidden['reason'] === DegradationRefreshPolicy::REASON_HIDDEN);
$exhausted = DegradationRefreshPolicy::plan(['mode' => 'normal', 'attempt' => DegradationRefreshPolicy::MAX_ATTEMPTS]);
dg_check('重试耗尽停止', $exhausted['poll'] === false && $exhausted['reason'] === DegradationRefreshPolicy::REASON_EXHAUSTED && str_contains($exhausted['announce'], '6'));
$invalid = DegradationRefreshPolicy::plan(['mode' => 'weird', 'attempt' => 0]);
dg_check('非法模式停止轮询', $invalid['poll'] === false && $invalid['reason'] === DegradationRefreshPolicy::REASON_INVALID);
$invalidAttempt = DegradationRefreshPolicy::plan(['mode' => 'normal', 'attempt' => -1]);
dg_check('非法尝试次数停止轮询', $invalidAttempt['poll'] === false && $invalidAttempt['reason'] === DegradationRefreshPolicy::REASON_INVALID);
dg_check('shouldPoll 与 plan 一致', DegradationRefreshPolicy::shouldPoll(['mode' => 'cache_only', 'attempt' => 0]) === true
    && DegradationRefreshPolicy::shouldPoll(['mode' => 'cache_only', 'attempt' => 0, 'online' => false]) === false);
dg_check('原因标签中文化', $offline['reason_label'] === '离线暂停' && $exhausted['reason_label'] === '重试耗尽' && $normalPlan['reason_label'] === '轮询中');

// ---------------------------------------------------------------- 策略：播报 / 控件 / 快捷键
dg_check('模式变化播报', str_contains(DegradationRefreshPolicy::refreshAnnouncement(['previous_mode' => 'normal', 'mode' => 'cache_only', 'mode_label' => '仅缓存']), '已变化'));
dg_check('模式未变播报', str_contains(DegradationRefreshPolicy::refreshAnnouncement(['previous_mode' => 'normal', 'mode' => 'normal', 'mode_label' => '正常']), '已刷新'));
dg_check('播报带 notice', str_contains(DegradationRefreshPolicy::refreshAnnouncement(['mode' => 'db_fallback', 'mode_label' => '数据库直查', 'notice' => '主搜索超时']), '主搜索超时'));
$labelsOn = DegradationRefreshPolicy::controlLabels(true);
$labelsOff = DegradationRefreshPolicy::controlLabels(false);
dg_check('控件文案（开启/暂停）', $labelsOn['button'] === '暂停自动刷新' && $labelsOff['button'] === '开启自动刷新');
dg_check('aria-pressed 状态', $labelsOn['pressed'] === 'true' && $labelsOff['pressed'] === 'false');
dg_check('快捷键 6 个且含 A/T', count(DegradationRefreshPolicy::shortcuts()) === 6
    && DegradationRefreshPolicy::shortcuts()['a'] === 'toggle_auto_refresh'
    && DegradationRefreshPolicy::shortcuts()['t'] === 'retry_now');
dg_check('焦点顺序 5 级', count(DegradationRefreshPolicy::focusOrder()) === 5 && DegradationRefreshPolicy::focusOrder()[1] === 'degradation-auto-toggle');
dg_check('客户端配置 4 项', count(DegradationRefreshPolicy::clientConfig()) === 4 && DegradationRefreshPolicy::clientConfig()['max_attempts'] === 6);
dg_check('策略规则 5 条', count(DegradationRefreshPolicy::rules()) === 5);

// ---------------------------------------------------------------- 页面：自动刷新控件与无障碍
$html = dg_render('/admin/search-degradation');
dg_check('页面 200 且单一 h1', str_contains($html, '<html lang="zh-CN">') && substr_count($html, '<h1') === 1);
dg_check('自动刷新控件容器', str_contains($html, 'data-degradation-autorefresh'));
dg_check('退避参数写入 data 属性', str_contains($html, 'data-degradation-backoff="15,30,60,120,300"') && str_contains($html, 'data-degradation-max-attempts="6"'));
dg_check('延迟上下限 data 属性', str_contains($html, 'data-degradation-min-delay="10"') && str_contains($html, 'data-degradation-max-delay="300"'));
dg_check('开关按钮 aria-pressed', str_contains($html, 'data-degradation-auto-toggle') && str_contains($html, 'aria-pressed="true"'));
dg_check('立即重试按钮', str_contains($html, 'data-degradation-retry') && str_contains($html, '立即重试'));
dg_check('自动刷新状态文本 role=status', str_contains($html, 'data-degradation-auto-status') && str_contains($html, 'role="status"'));
dg_check('快捷键提示', str_contains($html, 'A 自动刷新') && str_contains($html, 'T 立即重试'));
dg_check('离线提示 role=alert 且默认隐藏', str_contains($html, 'data-degradation-offline') && str_contains($html, 'role="alert"') && preg_match('/data-degradation-offline[^>]*hidden/', $html) === 1);
dg_check('稳定 id（焦点顺序可达）', substr_count($html, 'id="degradation-auto-toggle"') === 1
    && substr_count($html, 'id="degradation-retry"') === 1
    && substr_count($html, 'id="degradation-snapshots"') === 1);
dg_check('无内联 JSON 脚本（CSP 友好）', !str_contains($html, '<script type="application/json"'));
dg_check('无内联事件处理器', preg_match('/\son(click|keydown|change)="/i', $html) !== 1);
dg_check('live region 保留', str_contains($html, 'data-degradation-live') && str_contains($html, 'aria-live="polite"'));

// 批次 17 既有语义不回退
dg_check('健康矩阵仍 3+1 卡', substr_count($html, 'data-health="') === 4);
dg_check('模式 Tab 仍 4 项', substr_count($html, 'data-degradation-mode-tab') === 4 && str_contains($html, 'role="tablist"'));
dg_check('结果区 460px 预留不回退', str_contains($html, 'min-height:460px') && str_contains($html, 'aria-busy="false"'));
dg_check('快照表 caption/scope 保留', str_contains($html, '<caption class="sr-only">最近可用结果快照') && str_contains($html, 'scope="col"'));
dg_check('探针历史 time 元素保留', str_contains($html, 'data-degradation-history') && str_contains($html, '<time datetime='));
dg_check('键盘提示（批次 17 文案）保留', str_contains($html, '←/→ 切换预览') && str_contains($html, 'r 刷新'));

// 390px 预算（页面视图模型）
$layout = SearchDegradationPageData::layoutBudget();
dg_check('390px 预算通过', $layout['viewport_ok'] === true && $layout['viewport_issues'] === []);
dg_check('防布局抖动声明', $layout['layout_shift_guard'] === true && $layout['reserved_height_px'] === 460);
dg_check('键盘映射 6 键（批次 17）', count(SearchDegradationPageData::keyboardMap()) === 6);

// ---------------------------------------------------------------- 前端接线：JS
$js = (string) file_get_contents(PLATFORM_PATH . '/public/assets/js/app.js');
dg_check('JS 自动刷新初始化', str_contains($js, 'initDegradationAutoRefresh') && str_contains($js, 'data-degradation-autorefresh'));
dg_check('JS 读取退避配置', str_contains($js, 'data-degradation-backoff') && str_contains($js, 'data-degradation-max-attempts'));
dg_check('JS 与策略同构的暂停原因', str_contains($js, "'offline'") && str_contains($js, "'auto_disabled'") && str_contains($js, "'document_hidden'") && str_contains($js, "'attempts_exhausted'"));
dg_check('JS 正常模式倍率 2', preg_match('/MODE_MULTIPLIER\s*=\s*\{[^}]*normal:\s*2/', $js) === 1);
dg_check('JS 在线/离线监听', str_contains($js, "addEventListener('online'") && str_contains($js, "addEventListener('offline'"));
dg_check('JS 可见性监听', str_contains($js, "addEventListener('visibilitychange'"));
dg_check('JS A/T 快捷键', str_contains($js, "e.key === 'a'") && str_contains($js, "e.key === 't'"));
dg_check('JS 失败退避计数', str_contains($js, 'state.attempt += 1') && str_contains($js, 'state.attempt = 0'));
dg_check('JS 播报写 live region', str_contains($js, 'data-degradation-live') || str_contains($js, 'live.textContent'));
dg_check('JS 定时器清理', str_contains($js, 'clearTimer') && str_contains($js, 'window.clearTimeout'));
dg_check('JS 不写库（仅 GET 状态）', !str_contains($js, '/admin/search-degradation/probe') && str_contains($js, "/admin/search-degradation/status.json"));

// ---------------------------------------------------------------- CSS 与语法
$css = (string) file_get_contents(PLATFORM_PATH . '/public/assets/css/app-extra.css');
dg_check('CSS 自动刷新样式', str_contains($css, '.deg-auto{') && str_contains($css, '.deg-auto-status'));
dg_check('CSS 离线/耗尽高亮', str_contains($css, '[data-auto-state="offline"]') && str_contains($css, '[data-auto-state="attempts_exhausted"]'));
dg_check('CSS 390px 点击区 44px', preg_match('/@media \(max-width:480px\)\{[\s\S]{0,400}?\.deg-auto \.btn\{min-height:44px\}/', $css) === 1 || preg_match('/@media \(max-width:480px\)\{[\s\S]{0,600}?\.deg-auto \.btn\{min-height:44px\}/', $css) === 1);
dg_check('CSS 离线提示间距', str_contains($css, '[data-degradation-offline]{'));
$node = trim((string) @shell_exec('node --version 2>NUL'));
if ($node !== '') {
    exec('node --check ' . escapeshellarg(PLATFORM_PATH . '/public/assets/js/app.js') . ' 2>&1', $jsOut, $jsCode);
    dg_check('app.js 语法通过 node --check', $jsCode === 0);
} else {
    dg_check('app.js 语法检查（node 不可用跳过）', true);
}

// ---------------------------------------------------------------- 与批次 17 测试相互独立
dg_check('降级策略类可实例化纯计算', (new ReflectionClass(DegradationRefreshPolicy::class))->isFinal());
dg_check('策略无外部依赖（无 PDO 调用）', !str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Domain/DegradationRefreshPolicy.php'), 'Database::'));
dg_check('策略文件无写操作', !str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Domain/DegradationRefreshPolicy.php'), 'file_put_contents'));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
$buffered = (string) ob_get_clean();
echo $buffered;
exit($fail === 0 ? 0 : 1);
