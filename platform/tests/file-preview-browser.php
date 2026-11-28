<?php
declare(strict_types=1);

/**
 * 文件预览「关闭预览」浏览器回归测试（真实 Chrome + puppeteer-core）。
 *
 * 背景：预览页关闭脚本曾是无 CSP nonce 的内联 <script>，被 CSP 整体拦截导致按钮/Esc 无效；
 * 且旧逻辑 400ms 后强制跳 /files，无法回到「进入预览前的画面」。
 *
 * 本测试自建隔离 SQLite + 独立文件存储 + PHP 内置服务器，再用真实浏览器验证：
 * 1) 关闭按钮真实可点（脚本在 CSP 下可执行）；2) 返回到来源列表并恢复滚动位置；
 * 3) Esc 可关闭；4) return 参数被服务端白名单校验（外站/自引用被忽略）；
 * 5) 直接打开无来源时兜底 /files。
 *
 * 依赖 node + puppeteer-core + Chrome；缺依赖时 SKIP（exit 0），不阻塞无条件环境。
 * 用法：php platform/tests/file-preview-browser.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function pv_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}
function pv_skip(string $reason): void
{
    echo 'SKIP：' . $reason . PHP_EOL;
    exit(0);
}

echo '文件预览关闭浏览器 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) { pv_skip('pdo_sqlite 不可用'); }
if (!function_exists('proc_open')) { pv_skip('proc_open 不可用'); }

$nodeVersion = '';
exec('node -v 2>&1', $nodeVersionLines, $nodeExit);
$nodeVersion = trim(implode('', $nodeVersionLines));
if ($nodeExit !== 0 || $nodeVersion === '') { pv_skip('node 不可用'); }

$platform = dirname(__DIR__);
$qaTools = $platform . '/storage/qa-tools';
$puppeteerCore = $qaTools . '/node_modules/puppeteer-core';
if (!is_dir($puppeteerCore)) { pv_skip('puppeteer-core 未安装（storage/qa-tools）'); }
$mjs = __DIR__ . '/file-preview-browser.mjs';
if (!is_file($mjs)) { pv_skip('浏览器测试脚本缺失'); }

$candidates = array_filter([
    getenv('CHROME_PATH') ?: '',
    (string) getenv('ProgramFiles') . '/Google/Chrome/Application/chrome.exe',
    (string) getenv('ProgramFiles(x86)') . '/Google/Chrome/Application/chrome.exe',
    (string) getenv('LOCALAPPDATA') . '/Google/Chrome/Application/chrome.exe',
    (string) getenv('ProgramFiles(x86)') . '/Microsoft/Edge/Application/msedge.exe',
    (string) getenv('ProgramFiles') . '/Microsoft/Edge/Application/msedge.exe',
]);
$chrome = '';
foreach ($candidates as $candidate) {
    if ($candidate !== '' && is_file($candidate)) { $chrome = $candidate; break; }
}
if ($chrome === '') { pv_skip('未找到 Chrome/Edge 可执行文件'); }

$e2eDir = $platform . '/storage/e2e';
if (!is_dir($e2eDir) && !mkdir($e2eDir, 0775, true) && !is_dir($e2eDir)) { pv_skip('无法创建 storage/e2e'); }
$runId = bin2hex(random_bytes(4));
$dbPath = $e2eDir . '/pv-' . $runId . '.sqlite';
$filesRoot = $e2eDir . '/pv-' . $runId . '-files';
$logPath = $e2eDir . '/pv-' . $runId . '.log';
$proc = null;
$pdo = null;

function pv_unlink(string $path): void
{
    for ($i = 0; $i < 10; $i++) {
        if (!file_exists($path) || @unlink($path)) { return; }
        usleep(100000);
    }
}

function pv_cleanup(): void
{
    $proc = $GLOBALS['proc'] ?? null;
    if (is_resource($proc)) {
        @proc_terminate($proc);
        for ($i = 0; $i < 50; $i++) {
            $status = @proc_get_status($proc);
            if (!is_array($status) || empty($status['running'])) { break; }
            usleep(60000);
        }
        @proc_close($proc);
        $GLOBALS['proc'] = null;
    }
    $GLOBALS['stmt'] = null;
    $GLOBALS['pdo'] = null;
    gc_collect_cycles();
    $dbPath = (string) ($GLOBALS['dbPath'] ?? '');
    if ($dbPath !== '') {
        foreach (['', '-journal', '-wal', '-shm'] as $suffix) { pv_unlink($dbPath . $suffix); }
    }
    $log = (string) ($GLOBALS['logPath'] ?? '');
    if ($log !== '') { pv_unlink($log); }
    $root = (string) ($GLOBALS['filesRoot'] ?? '');
    if ($root !== '' && is_dir($root)) {
        $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) {
            if ($item->isDir()) { @rmdir($item->getPathname()); } else { @unlink($item->getPathname()); }
        }
        @rmdir($root);
    }
}
register_shutdown_function('pv_cleanup');

$serverLog = $logPath;
$proc = null;
$pdo = null;
$base = '';
try {
    /* 1. 隔离数据库 + 30 个 PDF（用于列表滚动位置断言） */
    $pdo = new PDO('sqlite:' . $dbPath, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT => 10,
    ]);
    $pdo->exec('CREATE TABLE user (id INTEGER PRIMARY KEY AUTOINCREMENT,email TEXT,phone TEXT,display_name TEXT,password_hash TEXT,status TEXT DEFAULT \'active\',deleted_at TEXT NULL)');
    $pdo->exec('CREATE TABLE role (id INTEGER PRIMARY KEY,code TEXT)');
    $pdo->exec('CREATE TABLE org_member (id INTEGER PRIMARY KEY AUTOINCREMENT,user_id INTEGER,role_id INTEGER,org_id INTEGER,status TEXT DEFAULT \'active\')');
    $pdo->exec('CREATE TABLE sc_file (id INTEGER PRIMARY KEY AUTOINCREMENT,file_key TEXT UNIQUE,owner_user_id INTEGER,enterprise_id INTEGER,original_name TEXT,stored_path TEXT,mime_type TEXT,size_bytes INTEGER,sha256 TEXT,category TEXT,visibility TEXT,status TEXT DEFAULT \'active\',version INTEGER DEFAULT 1,download_count INTEGER DEFAULT 0,created_at TEXT DEFAULT CURRENT_TIMESTAMP,updated_at TEXT DEFAULT CURRENT_TIMESTAMP)');
    $pdo->exec('CREATE TABLE sc_file_version (id INTEGER PRIMARY KEY AUTOINCREMENT,file_id INTEGER,version INTEGER,stored_path TEXT,size_bytes INTEGER,sha256 TEXT,created_by INTEGER,created_at TEXT DEFAULT CURRENT_TIMESTAMP,UNIQUE(file_id,version))');
    $pdo->exec("INSERT INTO role (id,code) VALUES (1,'buyer_admin')");
    $pdf = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";
    $sha = hash('sha256', $pdf);
    $storedPath = substr($sha, 0, 2) . '/' . substr($sha, 2, 2) . '/' . $sha;
    $pdfDir = $filesRoot . '/' . substr($sha, 0, 2) . '/' . substr($sha, 2, 2);
    if (!is_dir($pdfDir) && !mkdir($pdfDir, 0775, true) && !is_dir($pdfDir)) { throw new RuntimeException('无法创建测试存储目录'); }
    file_put_contents($filesRoot . '/' . $storedPath, $pdf);
    $hash = password_hash('pv-test-pass', PASSWORD_BCRYPT);
    $pdo->prepare("INSERT INTO user (email,display_name,password_hash,status) VALUES ('alice@pv.test','Alice 采购',?,'active')")->execute([$hash]);
    $uid = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO org_member (user_id,role_id,org_id,status) VALUES (?,1,10,'active')")->execute([$uid]);
    $insert = $pdo->prepare("INSERT INTO sc_file (file_key,owner_user_id,original_name,stored_path,mime_type,size_bytes,sha256,category,visibility,status) VALUES (?,?,?,?,'application/pdf',?,?,'material','public','active')");
    $firstKey = '';
    for ($i = 1; $i <= 30; $i++) {
        $fileKey = bin2hex(random_bytes(16));
        if ($i === 1) { $firstKey = $fileKey; }
        $insert->execute([$fileKey, $uid, sprintf('spec-%02d.pdf', $i), $storedPath, strlen($pdf), $sha]);
        $fileId = (int) $pdo->lastInsertId();
        $pdo->prepare('INSERT INTO sc_file_version (file_id,version,stored_path,size_bytes,sha256,created_by) VALUES (?,1,?,?,?,?)')->execute([$fileId, $storedPath, strlen($pdf), $sha, $uid]);
    }
    /* 轻量 CSV 预览页：return 白名单用例使用，避免 PDF 插件进程抖动影响导航断言。 */
    $csv = "part_no,qty\nPV-001,10\nPV-002,20\n";
    $csvSha = hash('sha256', $csv);
    $csvStored = substr($csvSha, 0, 2) . '/' . substr($csvSha, 2, 2) . '/' . $csvSha;
    $csvDir = $filesRoot . '/' . substr($csvSha, 0, 2) . '/' . substr($csvSha, 2, 2);
    if (!is_dir($csvDir) && !mkdir($csvDir, 0775, true) && !is_dir($csvDir)) { throw new RuntimeException('无法创建测试 CSV 存储目录'); }
    file_put_contents($filesRoot . '/' . $csvStored, $csv);
    $textKey = bin2hex(random_bytes(16));
    $pdo->prepare("INSERT INTO sc_file (file_key,owner_user_id,original_name,stored_path,mime_type,size_bytes,sha256,category,visibility,status) VALUES (?,?,?,?,'text/csv',?,?,'material','public','active')")
        ->execute([$textKey, $uid, 'return-check.csv', $csvStored, strlen($csv), $csvSha]);
    $textFileId = (int) $pdo->lastInsertId();
    $pdo->prepare('INSERT INTO sc_file_version (file_id,version,stored_path,size_bytes,sha256,created_by) VALUES (?,1,?,?,?,?)')->execute([$textFileId, $csvStored, strlen($csv), $csvSha, $uid]);

    /* 2. 内置服务器（隔离 DB + 隔离文件根） */
    $sock = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    $port = 0;
    if ($sock !== false) {
        $name = stream_socket_get_name($sock, false);
        fclose($sock);
        if (is_string($name)) { $port = (int) substr($name, (int) strrpos($name, ':') + 1); }
    }
    if ($port < 1) { $port = random_int(20000, 40000); }
    $base = 'http://127.0.0.1:' . $port;
    $publicDir = $platform . '/public';
    $env = getenv();
    $env['DB_DSN'] = 'sqlite:' . $dbPath;
    $env['DB_USER'] = 'e2e';
    $env['DB_PASS'] = '';
    $env['AUTH_SOURCE'] = 'db';
    $env['FILES_STORAGE_PATH'] = $filesRoot;
    $env['APP_DEBUG'] = '0';
    $cmd = [PHP_BINARY, '-d', 'upload_max_filesize=50M', '-d', 'post_max_size=60M', '-S', '127.0.0.1:' . $port, '-t', $publicDir, $publicDir . '/router.php'];
    $descriptors = [0 => ['file', 'NUL', 'r'], 1 => ['file', $serverLog, 'a'], 2 => ['file', $serverLog, 'a']];
    $proc = @proc_open($cmd, $descriptors, $pipes, $platform, $env);
    if (!is_resource($proc)) { pv_skip('内置服务器无法启动'); }
    $ready = false;
    for ($i = 0; $i < 100; $i++) {
        $ctx = stream_context_create(['http' => ['timeout' => 1, 'ignore_errors' => true]]);
        $health = @file_get_contents($base . '/health', false, $ctx);
        if (is_string($health)) {
            $healthData = json_decode($health, true);
            if (is_array($healthData) && (string) ($healthData['status'] ?? '') === 'ok') { $ready = true; break; }
        }
        usleep(100000);
    }
    if (!$ready) {
        $tail = is_file($serverLog) ? implode('', array_slice(file($serverLog) ?: [], -6)) : '';
        pv_skip('内置服务器未就绪' . ($tail !== '' ? '：' . trim($tail) : ''));
    }

    /* 3. 真实浏览器用例（node + puppeteer-core） */
    putenv('BASE_URL=' . $base);
    putenv('FILE_KEY=' . $firstKey);
    putenv('TEXT_FILE_KEY=' . $textKey);
    putenv('PUPPETEER_CORE=' . $puppeteerCore);
    putenv('CHROME_PATH=' . $chrome);
    $output = [];
    $exitCode = 0;
    exec('node ' . escapeshellarg($mjs) . ' 2>&1', $output, $exitCode);
    foreach ($output as $line) { echo $line . PHP_EOL; }
    $pass += substr_count(implode("\n", $output), '  PASS  ');
    $fail += substr_count(implode("\n", $output), '  FAIL  ');
    if ($exitCode !== 0 && $fail === 0) {
        pv_check('浏览器测试进程正常退出', false, 'exit=' . $exitCode);
    }
} catch (Throwable $e) {
    pv_check('浏览器测试执行异常', false, $e->getMessage());
} finally {
    pv_cleanup();
}

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
