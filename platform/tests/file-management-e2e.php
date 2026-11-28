<?php
declare(strict_types=1);

/**
 * 文件管理 HTTP E2E（真实上传/下载/权限/回收站/分享/预览/在线编辑）。
 *
 * 自包含：临时 SQLite 库 + FILES_STORAGE_PATH 隔离目录 + PHP 内置服务器，
 * 不触碰业务数据库、不写入 storage/files、不执行任何数据库删除。
 * 退出码 0 = 通过或环境不支持（SKIP）；1 = 真实失败。
 *
 * 用法：php platform/tests/file-management-e2e.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function fm_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}
function fm_skip(string $reason): void
{
    echo 'SKIP：' . $reason . PHP_EOL;
    exit(0);
}

echo '文件管理 HTTP E2E · v' . APP_VERSION . PHP_EOL . PHP_EOL;

if (!function_exists('proc_open')) { fm_skip('proc_open 不可用'); }
if (!extension_loaded('curl')) { fm_skip('curl 扩展不可用'); }
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) { fm_skip('pdo_sqlite 不可用'); }

$platform = dirname(__DIR__);
$publicDir = $platform . '/public';
$e2eDir = $platform . '/storage/e2e';
if (!is_dir($e2eDir) && !mkdir($e2eDir, 0775, true) && !is_dir($e2eDir)) { fm_skip('无法创建 storage/e2e'); }
$runId = bin2hex(random_bytes(4));
$dbPath = $e2eDir . '/fm-' . $runId . '.sqlite';
$filesRoot = $e2eDir . '/fm-' . $runId . '-files';
$serverLog = $e2eDir . '/fm-' . $runId . '.log';
$jarPrefix = $e2eDir . '/fm-' . $runId . '-cookies-';
$uploadPath = $e2eDir . '/fm-' . $runId . '-spec.csv';
$proc = null;
$pdo = null;
register_shutdown_function('fm_cleanup');

/** 删除文件（Windows 上子进程退出后可能有短暂占用，重试几次）。 */
function fm_unlink(string $path): void
{
    for ($i = 0; $i < 10; $i++) {
        if (!file_exists($path) || @unlink($path)) { return; }
        usleep(100000);
    }
}

/** 清理本次运行创建的全部临时资源；可重复执行。 */
function fm_cleanup(): void
{
    $proc = $GLOBALS['proc'] ?? null;
    if (is_resource($proc)) {
        @proc_terminate($proc);
        // Windows 上进程终止是异步的：等子进程退出后再删临时库，避免文件占用。
        for ($i = 0; $i < 50; $i++) {
            $status = @proc_get_status($proc);
            if (!is_array($status) || empty($status['running'])) { break; }
            usleep(60000);
        }
        @proc_close($proc);
        $GLOBALS['proc'] = null;
    }
    $GLOBALS['stmt'] = null; // PDOStatement 持有 PDO 引用，必须先释放才能删 SQLite 文件
    $GLOBALS['pdo'] = null;
    gc_collect_cycles();
    $jarPrefix = (string) ($GLOBALS['jarPrefix'] ?? '');
    foreach ($jarPrefix !== '' ? (glob($jarPrefix . '*.txt') ?: []) : [] as $jar) { fm_unlink($jar); }
    $dbPath = (string) ($GLOBALS['dbPath'] ?? '');
    if ($dbPath !== '') {
        foreach (['', '-journal', '-wal', '-shm'] as $suffix) { fm_unlink($dbPath . $suffix); }
    }
    foreach (['serverLog', 'uploadPath'] as $key) {
        $path = (string) ($GLOBALS[$key] ?? '');
        if ($path !== '') { fm_unlink($path); }
    }
    $e2eDir = (string) ($GLOBALS['e2eDir'] ?? '');
    $runId = (string) ($GLOBALS['runId'] ?? '');
    if ($e2eDir !== '' && $runId !== '') {
        foreach (['-tenant.csv', '-evil.php', '-spec.pdf', '-preview.png', '-seller-spec.pdf'] as $suffix) {
            fm_unlink($e2eDir . '/fm-' . $runId . $suffix);
        }
    }
    $filesRoot = (string) ($GLOBALS['filesRoot'] ?? '');
    if ($filesRoot !== '') { fm_rmdir($filesRoot); }
    $legacyDir = (string) ($GLOBALS['legacyDir'] ?? '');
    if ($legacyDir !== '') { fm_rmdir($legacyDir); }
}

/** 内部测试临时目录清理（只删本次运行自建文件，不触碰业务数据）。 */
function fm_rmdir(string $dir): void
{
    if (!is_dir($dir)) { return; }
    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($items as $item) {
        if ($item->isDir()) { @rmdir($item->getPathname()); } else { @unlink($item->getPathname()); }
    }
    @rmdir($dir);
}

/** @return array{status:int,body:string,headers:string} */
function fm_http(string $method, string $url, array|string|null $fields = null, ?string $jar = null, bool $follow = true): array
{
    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => $follow,
        CURLOPT_MAXREDIRS => 5,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 30,
    ];
    if ($jar !== null) {
        $opts[CURLOPT_COOKIEJAR] = $jar;
        $opts[CURLOPT_COOKIEFILE] = $jar;
    }
    if ($method === 'POST') { $opts[CURLOPT_POST] = true; }
    if (is_string($fields)) {
        $opts[CURLOPT_POSTFIELDS] = $fields;
        // 只有 JSON 字符串显式声明 Content-Type；表单串交给 curl 默认的 urlencoded。
        $trimmed = ltrim($fields);
        if (str_starts_with($trimmed, '{') || str_starts_with($trimmed, '[')) {
            $opts[CURLOPT_HTTPHEADER] = ['Content-Type: application/json'];
        }
    } elseif (is_array($fields)) {
        // 数组交给 curl 编码：含 CURLFile → multipart，否则同样 multipart（PHP 可正确解析 $_POST）。
        $opts[CURLOPT_POSTFIELDS] = $fields;
    }
    curl_setopt_array($ch, $opts);
    $raw = curl_exec($ch);
    if (!is_string($raw)) { $raw = ''; }
    $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['status' => $status, 'headers' => substr($raw, 0, $headerSize), 'body' => substr($raw, $headerSize)];
}

function fm_csrf(string $html): string
{
    return preg_match('/name="_csrf" value="([^"]+)"/', $html, $m) === 1 ? $m[1] : '';
}

/** 打开页面并取 CSRF token（无 token 返回空串）。 */
function fm_page_csrf(string $base, string $path, string $jar): string
{
    return fm_csrf(fm_http('GET', $base . $path, null, $jar)['body']);
}

function fm_login(string $base, string $account, string $password, string $jar): array
{
    $page = fm_http('GET', $base . '/login', null, $jar);
    $token = fm_csrf($page['body']);
    if ($token === '') { return ['status' => 0, 'body' => '', 'headers' => '']; }
    return fm_http('POST', $base . '/login', http_build_query([
        '_csrf' => $token,
        'account' => $account,
        'password' => $password,
        'next' => '/files',
    ]), $jar);
}

function fm_upload(string $base, string $jar, string $path, string $mime, string $fileName, string $category, string $visibility): array
{
    $page = fm_http('GET', $base . '/files', null, $jar);
    $token = fm_csrf($page['body']);
    return fm_http('POST', $base . '/files', [
        '_csrf' => $token,
        'action' => 'upload',
        'category' => $category,
        'visibility' => $visibility,
        'file' => new CURLFile($path, $mime, $fileName),
    ], $jar);
}

function fm_action(string $base, string $jar, string $action, string $fileKey): array
{
    $page = fm_http('GET', $base . '/files', null, $jar);
    $token = fm_csrf($page['body']);
    return fm_http('POST', $base . '/files', http_build_query([
        '_csrf' => $token,
        'action' => $action,
        'file_key' => $fileKey,
    ]), $jar);
}

/**
 * multipart 表单提交（自动取页面 CSRF；可覆盖以测试 CSRF 失败）。
 * @param array<string,string> $files name => [本地路径, MIME, 文件名]
 */
function fm_post_multipart(string $base, string $path, string $jar, array $fields, array $files = [], ?string $csrfOverride = null, ?string $pagePath = null): array
{
    if ($csrfOverride === null) {
        $fields['_csrf'] = fm_page_csrf($base, $pagePath ?? $path, $jar);
    } else {
        $fields['_csrf'] = $csrfOverride;
    }
    foreach ($files as $name => $spec) {
        $fields[$name] = new CURLFile($spec[0], $spec[1], $spec[2]);
    }
    return fm_http('POST', $base . $path, $fields, $jar);
}

$base = '';
try {
    /* 1. 隔离测试库：user/role/org_member 供 DB 登录，sc_* 为文件域表（仅测试临时库）。 */
    $pdo = new PDO('sqlite:' . $dbPath, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT => 10,
    ]);
    $pdo->exec('CREATE TABLE user (id INTEGER PRIMARY KEY AUTOINCREMENT,email TEXT,phone TEXT,display_name TEXT,password_hash TEXT,status TEXT DEFAULT \'active\',deleted_at TEXT NULL)');
    $pdo->exec('CREATE TABLE role (id INTEGER PRIMARY KEY,code TEXT)');
    $pdo->exec('CREATE TABLE org_member (id INTEGER PRIMARY KEY AUTOINCREMENT,user_id INTEGER,role_id INTEGER,org_id INTEGER,status TEXT DEFAULT \'active\')');
    $pdo->exec('CREATE TABLE store (id INTEGER PRIMARY KEY,org_id INTEGER,name TEXT,slug TEXT,grade TEXT DEFAULT \'A\',rating REAL DEFAULT 4.8,status TEXT DEFAULT \'active\')');
    $pdo->exec('CREATE TABLE sc_enterprise_member (id INTEGER PRIMARY KEY AUTOINCREMENT,enterprise_id INTEGER,user_id INTEGER,member_role TEXT DEFAULT \'owner\',status TEXT DEFAULT \'active\')');
    $pdo->exec('CREATE TABLE sc_file (id INTEGER PRIMARY KEY AUTOINCREMENT,file_key TEXT UNIQUE,owner_user_id INTEGER,enterprise_id INTEGER,original_name TEXT,stored_path TEXT,mime_type TEXT,size_bytes INTEGER,sha256 TEXT,category TEXT,visibility TEXT,status TEXT DEFAULT \'active\',version INTEGER DEFAULT 1,download_count INTEGER DEFAULT 0,created_at TEXT DEFAULT CURRENT_TIMESTAMP,updated_at TEXT DEFAULT CURRENT_TIMESTAMP)');
    $pdo->exec('CREATE TABLE sc_file_version (id INTEGER PRIMARY KEY AUTOINCREMENT,file_id INTEGER,version INTEGER,stored_path TEXT,size_bytes INTEGER,sha256 TEXT,created_by INTEGER,created_at TEXT DEFAULT CURRENT_TIMESTAMP,UNIQUE(file_id,version))');
    $pdo->exec('CREATE TABLE sc_file_share (id INTEGER PRIMARY KEY AUTOINCREMENT,file_id INTEGER,token TEXT UNIQUE,created_by INTEGER,expires_at TEXT,download_count INTEGER DEFAULT 0,created_at TEXT DEFAULT CURRENT_TIMESTAMP)');
    $pdo->exec('CREATE TABLE sc_file_download (id INTEGER PRIMARY KEY AUTOINCREMENT,file_id INTEGER,user_id INTEGER,ip TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP)');
    $pdo->exec('CREATE TABLE sc_file_object_link (id INTEGER PRIMARY KEY AUTOINCREMENT,file_id INTEGER,object_type TEXT,object_id TEXT,object_label TEXT,object_url TEXT,link_role TEXT,is_primary INTEGER DEFAULT 0,sort INTEGER DEFAULT 0,created_by INTEGER,created_at TEXT DEFAULT CURRENT_TIMESTAMP,updated_at TEXT DEFAULT CURRENT_TIMESTAMP,unlinked_at TEXT NULL,UNIQUE(file_id,object_type,object_id,link_role))');
    /* 提报物料 + 规格书路由所需的最小列集（仅测试临时库）。 */
    $pdo->exec('CREATE TABLE material (id INTEGER PRIMARY KEY AUTOINCREMENT,uuid TEXT,code TEXT,part_number TEXT,name TEXT,description TEXT,category_id INTEGER DEFAULT 11,uom_id INTEGER DEFAULT 1,brand_id INTEGER DEFAULT 1,manufacturer_id INTEGER DEFAULT 1,package_id INTEGER DEFAULT 1,lifecycle_status TEXT DEFAULT \'active\',datasheet_status TEXT DEFAULT \'unknown\',datasheet_url TEXT,rohs TEXT DEFAULT \'unknown\',reach TEXT DEFAULT \'unknown\',weight_g REAL,dimensions TEXT,attributes_summary TEXT,created_by INTEGER,created_at TEXT DEFAULT CURRENT_TIMESTAMP,updated_at TEXT DEFAULT CURRENT_TIMESTAMP,deleted_at TEXT NULL)');
    $pdo->exec('CREATE TABLE listing (id INTEGER PRIMARY KEY AUTOINCREMENT,uuid TEXT,store_id INTEGER,material_id INTEGER,category_id INTEGER,title TEXT,description TEXT,item_condition TEXT,grade TEXT,qc_status TEXT,status TEXT,price_mode TEXT,price REAL,currency TEXT,quantity REAL,moq REAL,uom_id INTEGER,warehouse_id INTEGER,location_id INTEGER,lead_time_days INTEGER,warranty_days INTEGER,expires_at TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP,deleted_at TEXT NULL)');
    $pdo->exec('CREATE TABLE listing_tier_price (id INTEGER PRIMARY KEY AUTOINCREMENT,listing_id INTEGER,min_qty REAL,max_qty REAL,price REAL,currency TEXT)');
    $pdo->exec('CREATE TABLE listing_review (id INTEGER PRIMARY KEY AUTOINCREMENT,listing_id INTEGER,reviewer_id INTEGER,action TEXT,reason TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP)');
    $pdo->exec('CREATE TABLE audit_log (id INTEGER PRIMARY KEY AUTOINCREMENT,actor_id INTEGER,actor_type TEXT,action TEXT,object_type TEXT,object_id TEXT,after_json TEXT,request_id TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP)');
    $pdo->exec('CREATE TABLE idempotency_key (id INTEGER PRIMARY KEY AUTOINCREMENT,key TEXT,scope TEXT,response TEXT,expires_at TEXT)');
    $pdo->exec('CREATE TABLE material_attachment (id INTEGER PRIMARY KEY AUTOINCREMENT,material_id INTEGER,type TEXT,path TEXT,mime TEXT,size INTEGER,sha256 TEXT,is_primary INTEGER DEFAULT 0,sort INTEGER DEFAULT 0,created_at TEXT DEFAULT CURRENT_TIMESTAMP,deleted_at TEXT NULL)');
    $pdo->exec("INSERT INTO role (id,code) VALUES (1,'buyer_admin')");
    $pdo->exec("INSERT INTO role (id,code) VALUES (2,'seller_admin')");
    $pdo->exec("INSERT INTO store (id,org_id,name,slug,grade,rating,status) VALUES (6,60,'E2E 卖家店','e2e-shop','A',4.8,'active')");
    $hash = password_hash('fm-test-pass', PASSWORD_BCRYPT);
    $users = [
        ['alice@fm.test', 'Alice 采购', 100, 1, 10],
        ['bob@fm.test', 'Bob 采购', 100, 1, 10],
        ['carol@fm.test', 'Carol 采购', 200, 1, 20],
        ['dave@fm.test', 'Dave 卖家', 100, 2, 60],
    ];
    $ids = [];
    foreach ($users as $u) {
        $stmt = $pdo->prepare('INSERT INTO user (email,display_name,password_hash,status) VALUES (?,?,?,\'active\')');
        $stmt->execute([$u[0], $u[1], $hash]);
        $uid = (int) $pdo->lastInsertId();
        $pdo->prepare('INSERT INTO org_member (user_id,role_id,org_id,status) VALUES (?,?,?,\'active\')')->execute([$uid, $u[3], $u[4]]);
        $pdo->prepare('INSERT INTO sc_enterprise_member (enterprise_id,user_id,member_role,status) VALUES (?,?,\'owner\',\'active\')')->execute([$u[2], $uid]);
        $ids[$u[0]] = $uid;
    }

    /* 2. 启动隔离服务器（临时库 + 隔离文件根目录）。 */
    $sock = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    $port = 0;
    if ($sock !== false) {
        $name = stream_socket_get_name($sock, false);
        fclose($sock);
        if (is_string($name)) { $port = (int) substr($name, (int) strrpos($name, ':') + 1); }
    }
    if ($port < 1) { $port = random_int(20000, 40000); }
    $base = 'http://127.0.0.1:' . $port;
    $env = getenv();
    $env['DB_DSN'] = 'sqlite:' . $dbPath;
    $env['DB_USER'] = 'e2e';
    $env['DB_PASS'] = '';
    $env['AUTH_SOURCE'] = 'db';
    $env['FILES_STORAGE_PATH'] = $filesRoot;
    $env['APP_DEBUG'] = '0';
    $cmd = [PHP_BINARY, '-d', 'upload_max_filesize=50M', '-d', 'post_max_size=60M', '-d', 'max_file_uploads=20', '-S', '127.0.0.1:' . $port, '-t', $publicDir, $publicDir . '/router.php'];
    $descriptors = [0 => ['file', 'NUL', 'r'], 1 => ['file', $serverLog, 'a'], 2 => ['file', $serverLog, 'a']];
    $proc = @proc_open($cmd, $descriptors, $pipes, $platform, $env);
    if (!is_resource($proc)) { fm_skip('内置服务器无法启动'); }
    $ready = false;
    for ($i = 0; $i < 100; $i++) {
        $probe = @fm_http('GET', $base . '/health', null, null, false);
        if ($probe['status'] === 200) { $ready = true; break; }
        usleep(100000);
    }
    if (!$ready) {
        $tail = is_file($serverLog) ? implode('', array_slice(file($serverLog) ?: [], -10)) : '';
        fm_skip('内置服务器未就绪' . ($tail !== '' ? '：' . trim($tail) : ''));
    }
    echo '服务：' . $base . '（临时 SQLite + 隔离 storage 根）' . PHP_EOL . PHP_EOL;

    $aliceJar = $jarPrefix . 'alice.txt';
    $bobJar = $jarPrefix . 'bob.txt';
    $carolJar = $jarPrefix . 'carol.txt';
    $daveJar = $jarPrefix . 'dave.txt';
    $anonJar = $jarPrefix . 'anon.txt';

    /* 3. 登录 + 页面基本能力 */
    $login = fm_login($base, 'alice@fm.test', 'fm-test-pass', $aliceJar);
    fm_check('数据库账号登录并进入文件页', $login['status'] === 200 && str_contains($login['body'], '文件管理'));
    $page = fm_http('GET', $base . '/files', null, $aliceJar);
    fm_check('页面含上传/我的文件/共享给我/回收站', str_contains($page['body'], '上传文件') && str_contains($page['body'], '我的文件') && str_contains($page['body'], '共享给我') && str_contains($page['body'], '回收站'));
    fm_check('上传表单可访问性（label/accept）', str_contains($page['body'], 'for="file-upload-input"') && str_contains($page['body'], 'accept=".jpg'));
    fm_check('配额与软删除说明', str_contains($page['body'], '配额') && str_contains($page['body'], '不提供物理删除'));

    /* 4. 真实 multipart 上传（CSV 白名单） */
    $content = "mpn,qty\nFM-E2E-001,10\nFM-E2E-002,20\n";
    file_put_contents($uploadPath, $content);
    $sha = hash('sha256', $content);
    $upload = fm_upload($base, $aliceJar, $uploadPath, 'text/csv', 'spec-e2e.csv', 'docs', 'private');
    fm_check('上传成功提示', $upload['status'] === 200 && str_contains($upload['body'], '文件上传成功'), 'status=' . $upload['status']);
    $row = $pdo->query('SELECT * FROM sc_file ORDER BY id DESC LIMIT 1')->fetch();
    fm_check('元数据落库', is_array($row) && (string) $row['sha256'] === $sha && (int) $row['size_bytes'] === strlen($content));
    fm_check('内容寻址路径一致', is_array($row) && (string) $row['stored_path'] === substr($sha, 0, 2) . '/' . substr($sha, 2, 2) . '/' . $sha);
    $fileKey = is_array($row) ? (string) $row['file_key'] : '';
    $fileId = is_array($row) ? (int) $row['id'] : 0;
    $storedFile = $filesRoot . '/' . substr($sha, 0, 2) . '/' . substr($sha, 2, 2) . '/' . $sha;
    fm_check('文件落盘到隔离存储根', is_file($storedFile) && (string) file_get_contents($storedFile) === $content);
    fm_check('文件出现在我的文件', str_contains($upload['body'], 'spec-e2e.csv') && str_contains($upload['body'], '我的文件'));
    fm_check('分类与可见性落库', is_array($row) && (string) $row['category'] === 'docs' && (string) $row['visibility'] === 'private');

    /* 5. 秒传去重 */
    $dup = fm_upload($base, $aliceJar, $uploadPath, 'text/csv', 'spec-e2e-again.csv', 'docs', 'private');
    fm_check('同内容秒传提示', str_contains($dup['body'], '秒传'));
    fm_check('秒传不新增行', (int) $pdo->query('SELECT COUNT(*) FROM sc_file WHERE owner_user_id=' . (int) $ids['alice@fm.test'])->fetchColumn() === 1);

    /* 6. 下载：鉴权、响应头、审计 */
    $download = fm_http('GET', $base . '/files/download?key=' . rawurlencode($fileKey), null, $aliceJar);
    fm_check('所有者下载 200 且内容一致', $download['status'] === 200 && $download['body'] === $content);
    fm_check('下载强制 attachment + filename*', str_contains($download['headers'], 'Content-Disposition: attachment') && str_contains($download['headers'], "filename*=UTF-8''spec-e2e.csv"));
    fm_check('下载禁止缓存/索引', str_contains($download['headers'], 'Cache-Control: private, no-store') && str_contains($download['headers'], 'X-Robots-Tag: noindex'));
    fm_check('下载写入审计', (int) $pdo->query('SELECT COUNT(*) FROM sc_file_download WHERE file_id=' . $fileId)->fetchColumn() === 1);
    $anonDownload = fm_http('GET', $base . '/files/download?key=' . rawurlencode($fileKey), null, $anonJar);
    fm_check('未登录按 key 下载被拒绝', $anonDownload['status'] === 401);
    $missing = fm_http('GET', $base . '/files/download?key=nonexistent', null, $aliceJar);
    fm_check('不存在的 key 返回 404', $missing['status'] === 404);

    /* 7. 租户可见性：同企业可见、跨企业不可见、私有不共享 */
    $bobLogin = fm_login($base, 'bob@fm.test', 'fm-test-pass', $bobJar);
    fm_check('Bob 登录', $bobLogin['status'] === 200);
    fm_check('私有文件不出现在他人共享列表', !str_contains($bobLogin['body'], 'spec-e2e.csv'));
    $tenantContent = "mpn,qty\nFM-TENANT-1,5\n";
    $tenantFile = $e2eDir . '/fm-' . $runId . '-tenant.csv';
    file_put_contents($tenantFile, $tenantContent);
    $tenantUpload = fm_upload($base, $aliceJar, $tenantFile, 'text/csv', 'tenant-e2e.csv', 'docs', 'tenant');
    fm_check('同企业可见上传成功', str_contains($tenantUpload['body'], '文件上传成功'));
    $tenantRow = $pdo->query('SELECT * FROM sc_file ORDER BY id DESC LIMIT 1')->fetch();
    fm_check('tenant 文件记录企业归属', is_array($tenantRow) && (int) $tenantRow['enterprise_id'] === 100);
    $tenantKey = is_array($tenantRow) ? (string) $tenantRow['file_key'] : '';
    $bobPage = fm_http('GET', $base . '/files', null, $bobJar);
    fm_check('同企业成员在共享给我看到', str_contains($bobPage['body'], 'tenant-e2e.csv'));
    $bobDownload = fm_http('GET', $base . '/files/download?key=' . rawurlencode($tenantKey), null, $bobJar);
    fm_check('同企业成员可下载', $bobDownload['status'] === 200 && $bobDownload['body'] === $tenantContent);
    $carolLogin = fm_login($base, 'carol@fm.test', 'fm-test-pass', $carolJar);
    fm_check('跨企业成员看不到 tenant 文件', !str_contains($carolLogin['body'], 'tenant-e2e.csv'));
    $carolDownload = fm_http('GET', $base . '/files/download?key=' . rawurlencode($tenantKey), null, $carolJar);
    fm_check('跨企业下载被拒绝', $carolDownload['status'] === 404);

    /* 8. 非所有者不能分享/删除他人文件 */
    $bobShare = fm_action($base, $bobJar, 'share', $fileKey);
    fm_check('非所有者分享被拒绝', str_contains($bobShare['body'], '文件不存在或无权限') && (int) $pdo->query('SELECT COUNT(*) FROM sc_file_share WHERE file_id=' . $fileId)->fetchColumn() === 0);
    $bobTrash = fm_action($base, $bobJar, 'trash', $fileKey);
    $statusAfterBob = (string) $pdo->query('SELECT status FROM sc_file WHERE id=' . $fileId)->fetchColumn();
    fm_check('非所有者删除被拒绝且状态不变', str_contains($bobTrash['body'], '文件不存在或无权限') && $statusAfterBob === 'active');

    /* 9. 分享链接：匿名可下载、计数、撤销 */
    $shareResp = fm_action($base, $aliceJar, 'share', $fileKey);
    fm_check('所有者分享成功', str_contains($shareResp['body'], '分享链接'));
    $token = '';
    if (preg_match('/files\/download\?token=([a-f0-9]{32})/', $shareResp['body'], $m) === 1) { $token = $m[1]; }
    fm_check('分享令牌格式正确', $token !== '');
    $shareAnon = fm_http('GET', $base . '/files/download?token=' . rawurlencode($token), null, $anonJar);
    fm_check('匿名凭令牌可下载', $shareAnon['status'] === 200 && $shareAnon['body'] === $content);
    $shareRow = $pdo->query('SELECT * FROM sc_file_share WHERE token=' . $pdo->quote($token))->fetch();
    fm_check('分享下载计数', is_array($shareRow) && (int) $shareRow['download_count'] === 1);
    fm_check('匿名下载审计 user_id 为空', (int) $pdo->query('SELECT COUNT(*) FROM sc_file_download WHERE file_id=' . $fileId . ' AND user_id IS NULL')->fetchColumn() === 1);
    $unshare = fm_action($base, $aliceJar, 'unshare', $fileKey);
    fm_check('撤销分享成功', str_contains($unshare['body'], '已撤销'));
    $shareAfterRevoke = fm_http('GET', $base . '/files/download?token=' . rawurlencode($token), null, $anonJar);
    fm_check('撤销后令牌失效', $shareAfterRevoke['status'] === 404);

    /* 10. 回收站：软删除、不可下载、可只读预览、恢复 */
    $trash = fm_action($base, $aliceJar, 'trash', $fileKey);
    fm_check('移入回收站提示', str_contains($trash['body'], '已移入回收站'));
    fm_check('回收站列表出现文件', str_contains($trash['body'], 'spec-e2e.csv') && str_contains($trash['body'], '恢复'));
    fm_check('软删除只改状态', (string) $pdo->query('SELECT status FROM sc_file WHERE id=' . $fileId)->fetchColumn() === 'trashed');
    fm_check('回收站文件仍在磁盘', is_file($storedFile));
    $trashedDownload = fm_http('GET', $base . '/files/download?key=' . rawurlencode($fileKey), null, $aliceJar);
    fm_check('回收站文件不可下载', $trashedDownload['status'] === 404);
    $trashedView = fm_http('GET', $base . '/files/view?key=' . rawurlencode($fileKey), null, $aliceJar);
    fm_check('回收站文件可只读预览', $trashedView['status'] === 200 && str_contains($trashedView['body'], '仅可查看'));
    $trashedRaw = fm_http('GET', $base . '/files/raw?key=' . rawurlencode($fileKey), null, $aliceJar);
    fm_check('回收站 raw 不可访问', $trashedRaw['status'] === 404);
    $restore = fm_action($base, $aliceJar, 'restore', $fileKey);
    fm_check('恢复成功', str_contains($restore['body'], '已从回收站恢复'));
    fm_check('恢复后状态 active', (string) $pdo->query('SELECT status FROM sc_file WHERE id=' . $fileId)->fetchColumn() === 'active');
    $restoredDownload = fm_http('GET', $base . '/files/download?key=' . rawurlencode($fileKey), null, $aliceJar);
    fm_check('恢复后可再次下载', $restoredDownload['status'] === 200);

    /* 11. 上传安全与 CSRF */
    $badFile = $e2eDir . '/fm-' . $runId . '-evil.php';
    file_put_contents($badFile, '<?php echo "pwn";');
    $badUpload = fm_upload($base, $aliceJar, $badFile, 'text/x-php', 'evil.php', 'general', 'private');
    fm_check('非白名单扩展名拒绝', str_contains($badUpload['body'], '扩展名不允许') && !file_exists($filesRoot . '/' . hash('sha256', '<?php echo "pwn";')));
    $csrfPost = fm_http('POST', $base . '/files', http_build_query(['_csrf' => 'bad-token', 'action' => 'upload']), $aliceJar, false);
    fm_check('CSRF 校验失败返回 403', $csrfPost['status'] === 403);
    fm_check('非法可见性被拒绝', str_contains(fm_upload($base, $aliceJar, $uploadPath, 'text/csv', 'x.csv', 'docs', 'world')['body'], '可见性非法'));

    /* 12. 文件名超链接 + 预览页 + 原始内容 */
    $listPage = fm_http('GET', $base . '/files', null, $aliceJar);
    fm_check('文件名渲染为预览链接', preg_match('#<a href="/files/view\?key=[a-f0-9]{32}[^"]*"[^>]*>spec-e2e\.csv</a>#', $listPage['body']) === 1);
    fm_check('列表预览链接携带 return 参数', str_contains($listPage['body'], '&return=%2Ffiles'));
    $viewUrl = '/files/view?key=' . rawurlencode($fileKey);
    $viewPage = fm_http('GET', $base . $viewUrl, null, $aliceJar);
    fm_check('预览页可访问', $viewPage['status'] === 200 && str_contains($viewPage['body'], '预览'));
    fm_check('预览页渲染 CSV 内容', str_contains($viewPage['body'], 'FM-E2E-001') && str_contains($viewPage['body'], '<table'));
    fm_check('预览页含版本历史与在线编辑入口', str_contains($viewPage['body'], '版本历史') && str_contains($viewPage['body'], '在线编辑'));
    fm_check('预览页单一 h1', substr_count($viewPage['body'], '<h1') === 1);
    fm_check('预览页加载 CSP 安全关闭脚本', str_contains($viewPage['body'], '/assets/js/file-preview.js') && !preg_match('#<script(?![^>]*\bsrc=)(?![^>]*\bnonce=)[^>]*>#', $viewPage['body']));
    fm_check('关闭按钮带服务端 return', str_contains($viewPage['body'], 'data-preview-close') && str_contains($viewPage['body'], 'data-return="/files"'));
    $evilReturn = fm_http('GET', $base . '/files/view?key=' . rawurlencode($fileKey) . '&return=' . rawurlencode('https://evil.example/x'), null, $aliceJar);
    $evilDetail = '';
    if (preg_match_all('/.{0,100}evil\.example.{0,100}/s', $evilReturn['body'], $evilMatches) > 0) { $evilDetail = implode(' | ', array_slice($evilMatches[0], 0, 2)); }
    fm_check('外站 return 被服务端拒绝', str_contains($evilReturn['body'], 'data-return="/files"') && !str_contains($evilReturn['body'], 'evil.example'), $evilDetail);
    $selfReturn = fm_http('GET', $base . '/files/view?key=' . rawurlencode($fileKey) . '&return=' . rawurlencode('/files/view?key=x'), null, $aliceJar);
    fm_check('自引用 return 被服务端拒绝', str_contains($selfReturn['body'], 'data-return="/files"'));
    $customReturn = fm_http('GET', $base . '/files/view?key=' . rawurlencode($fileKey) . '&return=' . rawurlencode('/files?pv=1'), null, $aliceJar);
    fm_check('显式 return 透传到关闭按钮', str_contains($customReturn['body'], 'data-return="/files?pv=1"'));
    $rawResp = fm_http('GET', $base . '/files/raw?key=' . rawurlencode($fileKey), null, $aliceJar);
    fm_check('raw 内联返回原文', $rawResp['status'] === 200 && $rawResp['body'] === $content && str_contains($rawResp['headers'], 'Content-Disposition: inline'));
    $anonView = fm_http('GET', $base . $viewUrl, null, $anonJar, false);
    fm_check('未登录预览跳登录', $anonView['status'] === 302 && str_contains($anonView['headers'], '/login?next='));

    /* 13. 在线编辑：页面、保存、新版本、并发冲突、权限 */
    $editPath = '/files/edit?key=' . rawurlencode($fileKey);
    $editPage = fm_http('GET', $base . $editPath, null, $aliceJar);
    $editCsrf = fm_csrf($editPage['body']);
    fm_check('编辑页可访问', $editPage['status'] === 200 && str_contains($editPage['body'], 'name="content"') && str_contains($editPage['body'], 'name="base_sha256"'), 'status=' . $editPage['status'] . ' csrf=' . (strlen($editCsrf) > 0 ? 'y' : 'n') . ' head=' . mb_substr(strip_tags($editPage['body']), 0, 80));
    fm_check('编辑页含行号/Ctrl+S 脚本', str_contains($editPage['body'], 'file-editor-gutter') && str_contains($editPage['body'], 'Ctrl') && str_contains($editPage['body'], 'nonce='), 'gutter=' . (str_contains($editPage['body'], 'file-editor-gutter') ? 'y' : 'n'));
    fm_check('编辑页基线为当前哈希', str_contains($editPage['body'], 'name="base_sha256" value="' . $sha . '"'), 'sha=' . substr($sha, 0, 8));
    $contentV2 = "mpn,qty\nFM-E2E-001,11\nFM-E2E-003,30\n";
    $save = fm_http('POST', $base . '/files/edit', http_build_query([
        '_csrf' => $editCsrf,
        'file_key' => $fileKey,
        'base_sha256' => $sha,
        'content' => $contentV2,
    ]), $aliceJar);
    fm_check('保存成功并提示版本', str_contains($save['body'], '已保存为 v2'));
    $rowV2 = $pdo->query('SELECT * FROM sc_file WHERE file_key=' . $pdo->quote($fileKey))->fetch();
    $shaV2 = hash('sha256', $contentV2);
    $storedV2 = $filesRoot . '/' . substr($shaV2, 0, 2) . '/' . substr($shaV2, 2, 2) . '/' . $shaV2;
    fm_check('版本号与哈希更新', is_array($rowV2) && (int) $rowV2['version'] === 2 && (string) $rowV2['sha256'] === $shaV2 && (int) $rowV2['size_bytes'] === strlen($contentV2));
    fm_check('新内容按哈希落盘', is_file($storedV2) && (string) file_get_contents($storedV2) === $contentV2);
    fm_check('旧版本内容保留不删', is_file($storedFile) && (string) file_get_contents($storedFile) === $content);
    fm_check('版本记录追加', (int) $pdo->query('SELECT COUNT(*) FROM sc_file_version WHERE file_id=' . $fileId)->fetchColumn() === 2);
    $viewV2 = fm_http('GET', $base . $viewUrl, null, $aliceJar);
    fm_check('预览显示新内容', str_contains($viewV2['body'], 'FM-E2E-003'));
    $staleSave = fm_http('POST', $base . '/files/edit', http_build_query([
        '_csrf' => fm_page_csrf($base, $editPath, $aliceJar),
        'file_key' => $fileKey,
        'base_sha256' => $sha,
        'content' => "x,y\n1,2\n",
    ]), $aliceJar);
    fm_check('陈旧基线拒绝覆盖', str_contains($staleSave['body'], '文件已被修改，请刷新后重试'));
    $rowStale = $pdo->query('SELECT * FROM sc_file WHERE file_key=' . $pdo->quote($fileKey))->fetch();
    fm_check('冲突保存不改库', is_array($rowStale) && (int) $rowStale['version'] === 2 && (string) $rowStale['sha256'] === $shaV2);
    fm_check('空内容拒绝保存', str_contains(fm_http('POST', $base . '/files/edit', http_build_query([
        '_csrf' => fm_page_csrf($base, $editPath, $aliceJar),
        'file_key' => $fileKey,
        'base_sha256' => $shaV2,
        'content' => '',
    ]), $aliceJar)['body'], '内容不能为空'));
    $tenantEditPath = '/files/edit?key=' . rawurlencode($tenantKey);
    $bobEdit = fm_http('GET', $base . $tenantEditPath, null, $bobJar);
    fm_check('非所有者编辑页只读提示', $bobEdit['status'] === 200 && str_contains($bobEdit['body'], '只有文件所有者可以在线编辑'));
    $bobSave = fm_http('POST', $base . '/files/edit', http_build_query([
        '_csrf' => fm_page_csrf($base, '/files', $bobJar),
        'file_key' => $tenantKey,
        'base_sha256' => (string) $pdo->query('SELECT sha256 FROM sc_file WHERE file_key=' . $pdo->quote($tenantKey))->fetchColumn(),
        'content' => "hacked\n",
    ]), $bobJar);
    fm_check('非所有者保存被拒绝', str_contains($bobSave['body'], '文件不存在或无权限'), 'status=' . $bobSave['status']);
    $tenantVersion = (int) $pdo->query('SELECT version FROM sc_file WHERE file_key=' . $pdo->quote($tenantKey))->fetchColumn();
    fm_check('非所有者未产生新版本', $tenantVersion === 1);

    /* 14. 二进制文件：PDF / 图片只读预览，不可在线编辑 */
    $pdfBytes = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";
    $pdfPath = $e2eDir . '/fm-' . $runId . '-spec.pdf';
    file_put_contents($pdfPath, $pdfBytes);
    $pdfUp = fm_upload($base, $aliceJar, $pdfPath, 'application/pdf', 'spec-e2e.pdf', 'docs', 'private');
    fm_check('PDF 上传成功', str_contains($pdfUp['body'], '文件上传成功'));
    $pdfRow = $pdo->query('SELECT * FROM sc_file WHERE original_name=' . $pdo->quote('spec-e2e.pdf'))->fetch();
    $pdfKey = is_array($pdfRow) ? (string) $pdfRow['file_key'] : '';
    $pdfView = fm_http('GET', $base . '/files/view?key=' . rawurlencode($pdfKey), null, $aliceJar);
    fm_check('PDF 预览页内嵌 iframe', str_contains($pdfView['body'], '<iframe') && str_contains($pdfView['body'], '/files/raw?key='));
    $pdfRaw = fm_http('GET', $base . '/files/raw?key=' . rawurlencode($pdfKey), null, $aliceJar);
    fm_check('PDF raw 内联正确', $pdfRaw['status'] === 200 && $pdfRaw['body'] === $pdfBytes && str_contains($pdfRaw['headers'], 'Content-Type: application/pdf'));
    $pdfEdit = fm_http('GET', $base . '/files/edit?key=' . rawurlencode($pdfKey), null, $aliceJar);
    fm_check('PDF 不可在线编辑', str_contains($pdfEdit['body'], '该文件类型不支持在线编辑'));

    $pngBytes = (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', true);
    $pngPath = $e2eDir . '/fm-' . $runId . '-preview.png';
    file_put_contents($pngPath, $pngBytes);
    $pngUp = fm_upload($base, $aliceJar, $pngPath, 'image/png', 'preview-e2e.png', 'image', 'private');
    fm_check('图片上传成功', str_contains($pngUp['body'], '文件上传成功'));
    $pngRow = $pdo->query('SELECT * FROM sc_file WHERE original_name=' . $pdo->quote('preview-e2e.png'))->fetch();
    $pngKey = is_array($pngRow) ? (string) $pngRow['file_key'] : '';
    $pngView = fm_http('GET', $base . '/files/view?key=' . rawurlencode($pngKey), null, $aliceJar);
    fm_check('图片预览页渲染 img', str_contains($pngView['body'], '<img src="/files/raw?key=') && str_contains($pngView['body'], 'alt="文件预览：preview-e2e.png"'), 'status=' . $pngView['status'] . ' pngkey=' . substr($pngKey, 0, 8));
    $pngRaw = fm_http('GET', $base . '/files/raw?key=' . rawurlencode($pngKey), null, $aliceJar);
    fm_check('图片 raw 字节一致', $pngRaw['status'] === 200 && $pngRaw['body'] === $pngBytes && str_contains($pngRaw['headers'], 'Content-Type: image/png'));

    /* 15. 分享令牌：可预览、可下载，不可编辑 */
    $share2 = fm_action($base, $aliceJar, 'share', $fileKey);
    $token2 = preg_match('/files\/download\?token=([a-f0-9]{32})/', $share2['body'], $m2) === 1 ? $m2[1] : '';
    $shareView = fm_http('GET', $base . '/files/view?token=' . rawurlencode($token2), null, $anonJar);
    fm_check('分享令牌可匿名预览', $shareView['status'] === 200 && str_contains($shareView['body'], '通过分享链接查看'));
    fm_check('分享预览无编辑入口', !str_contains($shareView['body'], '/files/edit?key='));
    $shareRaw = fm_http('GET', $base . '/files/raw?token=' . rawurlencode($token2), null, $anonJar);
    fm_check('分享令牌可匿名 raw 预览', $shareRaw['status'] === 200 && str_contains($shareRaw['headers'], 'Content-Disposition: inline'));
    $shareEdit = fm_http('GET', $base . '/files/edit?key=' . rawurlencode($fileKey), null, $anonJar, false);
    fm_check('匿名无法进入编辑页', $shareEdit['status'] === 302);

    /* 16. 页面提示与入口 */
    $finalPage = fm_http('GET', $base . '/files', null, $aliceJar);
    fm_check('数据库账号不显示演示提示', !str_contains($finalPage['body'], '文件空间未启用'));
    fm_check('页面包含安全说明', str_contains($finalPage['body'], '分享链接仅所有者可创建') && str_contains($finalPage['body'], 'FilePolicy'));
    fm_check('列表含编辑入口', str_contains($finalPage['body'], '/files/edit?key='));

    /* 17. 提报物料：规格书上传 + 关联（权限/CSRF/文件中心） */
    $daveLogin = fm_login($base, 'dave@fm.test', 'fm-test-pass', $daveJar);
    fm_check('卖家登录', $daveLogin['status'] === 200);
    $sellerForm = fm_http('GET', $base . '/seller/listings/new', null, $daveJar);
    fm_check('提报表单可访问', $sellerForm['status'] === 200 && str_contains($sellerForm['body'], '提报物料'));
    fm_check('提报表单含规格书上传字段', str_contains($sellerForm['body'], 'name="datasheet"') && str_contains($sellerForm['body'], 'enctype="multipart/form-data"') && str_contains($sellerForm['body'], '规格书'));
    $sellerPdfPath = $e2eDir . '/fm-' . $runId . '-seller-spec.pdf';
    $sellerPdf = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";
    file_put_contents($sellerPdfPath, $sellerPdf);
    $tokenForm = fm_csrf($sellerForm['body']);
    $tokenFresh = fm_page_csrf($base, '/seller/listings/new', $daveJar);
    fm_check('提报表单 CSRF 会话一致', $tokenForm !== '' && $tokenForm === $tokenFresh, 'form=' . substr($tokenForm, 0, 8) . ' fresh=' . substr($tokenFresh, 0, 8));
    $submit = fm_post_multipart($base, '/seller/listings', $daveJar, [
        'idempotency_key' => 'e2e-ds-' . bin2hex(random_bytes(6)),
        'part_number' => 'FM-DS-001',
        'title' => 'FM 规格书测试物料',
        'qty' => '10',
        'price' => '18.50',
        'moq' => '1',
        'spec' => '4Pin · 2.54mm',
    ], ['datasheet' => [$sellerPdfPath, 'application/pdf', 'fm-ds.pdf']], null, '/seller/listings/new');
    fm_check('带规格书提报成功', str_contains($submit['body'], '已提交审核') && str_contains($submit['body'], '规格书已上传并关联'), preg_match('/alert alert-error[^>]*>(.*?)<\//s', $submit['body'], $em) === 1 ? trim(strip_tags($em[1])) : mb_substr(strip_tags($submit['body']), 0, 160));
    $listingId = preg_match('/listing id=(\d+)/', $submit['body'], $lm) === 1 ? (int) $lm[1] : 0;
    fm_check('提报返回 listing id', $listingId > 0);
    $listingRow = $pdo->query('SELECT * FROM listing WHERE id=' . $listingId)->fetch();
    fm_check('listing 落库待审核', is_array($listingRow) && (string) $listingRow['status'] === 'pending_review' && (int) $listingRow['store_id'] === 6);
    $materialRow = $pdo->query('SELECT * FROM material WHERE part_number=' . $pdo->quote('FM-DS-001'))->fetch();
    $materialId = is_array($materialRow) ? (int) $materialRow['id'] : 0;
    fm_check('material 落库', $materialId > 0);
    $sellFile = $pdo->query('SELECT * FROM sc_file WHERE owner_user_id=' . (int) $ids['dave@fm.test'] . ' ORDER BY id DESC LIMIT 1')->fetch();
    fm_check('规格书入库 category=material/public', is_array($sellFile) && (string) $sellFile['category'] === 'material' && (string) $sellFile['visibility'] === 'public' && (string) $sellFile['original_name'] === 'fm-ds.pdf');
    $sellFileId = is_array($sellFile) ? (int) $sellFile['id'] : 0;
    $sellKey = is_array($sellFile) ? (string) $sellFile['file_key'] : '';
    $links = $sellFileId > 0 ? $pdo->query('SELECT object_type,object_id,link_role FROM sc_file_object_link WHERE file_id=' . $sellFileId)->fetchAll() : [];
    $linkMap = [];
    foreach ($links as $l) { $linkMap[(string) $l['object_type'] . ':' . (string) $l['object_id']] = (string) $l['link_role']; }
    fm_check('规格书关联 material role=datasheet', ($linkMap['material:' . $materialId] ?? '') === 'datasheet');
    fm_check('规格书关联 listing role=datasheet', ($linkMap['listing:' . $listingId] ?? '') === 'datasheet');
    fm_check('规格书内容寻址落盘', is_array($sellFile) && is_file($filesRoot . '/' . (string) $sellFile['stored_path']) && (int) $pdo->query('SELECT COUNT(*) FROM sc_file_version WHERE file_id=' . $sellFileId)->fetchColumn() >= 1);

    /* 18. 物料规格书入口：文件中心优先；待审 listing 仅店主可见 */
    $dsPath = '/p/' . $listingId . '/datasheet';
    $dsOwnerView = fm_http('GET', $base . $dsPath, null, $daveJar, false);
    fm_check('店主查看规格书跳文件中心预览', $dsOwnerView['status'] === 302 && str_contains($dsOwnerView['headers'], '/files/view?key=' . $sellKey) && str_contains($dsOwnerView['headers'], 'return='), 'status=' . $dsOwnerView['status']);
    $dsOwnerDownload = fm_http('GET', $base . $dsPath . '?download=1', null, $daveJar, false);
    fm_check('店主下载规格书跳文件中心下载', $dsOwnerDownload['status'] === 302 && str_contains($dsOwnerDownload['headers'], '/files/download?key=' . $sellKey));
    $dsOther = fm_http('GET', $base . $dsPath, null, $bobJar, false);
    fm_check('待审 listing 规格书对他人不可见', $dsOther['status'] === 404);
    $pdo->prepare("UPDATE listing SET status='listed' WHERE id=?")->execute([$listingId]);
    $dsAnon = fm_http('GET', $base . $dsPath, null, $anonJar, false);
    fm_check('listed 后匿名预览跳文件中心', $dsAnon['status'] === 302 && str_contains($dsAnon['headers'], '/files/view?key=' . $sellKey) && str_contains($dsAnon['headers'], 'return='));
    $dsAnonDownload = fm_http('GET', $base . $dsPath . '?download=1', null, $anonJar, false);
    fm_check('listed 后匿名下载跳文件中心', $dsAnonDownload['status'] === 302 && str_contains($dsAnonDownload['headers'], '/files/download?key=' . $sellKey));
    $dsFileView = fm_http('GET', $base . '/files/view?key=' . rawurlencode($sellKey), null, $daveJar);
    fm_check('规格书文件可在线预览', $dsFileView['status'] === 200 && str_contains($dsFileView['body'], 'fm-ds.pdf') && str_contains($dsFileView['body'], '<iframe'), 'status=' . $dsFileView['status']);
    $dsAnonPreview = fm_http('GET', $base . '/files/view?key=' . rawurlencode($sellKey) . '&return=' . rawurlencode('/p/' . $listingId . '#spec-sheet'), null, $anonJar);
    fm_check('匿名可预览已上架公开规格书', $dsAnonPreview['status'] === 200 && str_contains($dsAnonPreview['body'], 'fm-ds.pdf') && str_contains($dsAnonPreview['body'], '<iframe'), 'status=' . $dsAnonPreview['status']);
    $dsAnonDirect = fm_http('GET', $base . '/files/view?key=' . rawurlencode($sellKey), null, $anonJar);
    fm_check('匿名预览关闭回关联物料', $dsAnonDirect['status'] === 200 && str_contains($dsAnonDirect['body'], 'data-return="/p/' . $listingId . '#spec-sheet"') && str_contains($dsAnonDirect['body'], '/assets/js/file-preview.js'), 'status=' . $dsAnonDirect['status']);
    $dsAnonRaw = fm_http('GET', $base . '/files/raw?key=' . rawurlencode($sellKey), null, $anonJar);
    fm_check('匿名可内联读取公开规格书', $dsAnonRaw['status'] === 200 && str_contains($dsAnonRaw['headers'], 'inline'));
    $dsAnonDownloadFile = fm_http('GET', $base . '/files/download?key=' . rawurlencode($sellKey), null, $anonJar);
    fm_check('匿名可下载公开规格书', $dsAnonDownloadFile['status'] === 200 && str_contains($dsAnonDownloadFile['headers'], 'attachment'));

    /* 18b. 历史 material_attachment：逐份预览/下载（不迁移、不删除） */
    $legacyDir = $publicDir . '/uploads/fm-legacy-' . $runId;
    if (!is_dir($legacyDir)) { mkdir($legacyDir, 0775, true); }
    $GLOBALS['legacyDir'] = $legacyDir;
    $legacyPdfPath = $legacyDir . '/legacy-spec.pdf';
    file_put_contents($legacyPdfPath, "%PDF-1.4\n% legacy datasheet\n");
    $legacyInsert = $pdo->prepare("INSERT INTO material_attachment (material_id,type,path,mime,size,is_primary,sort) VALUES (?,?,?,?,?,1,0)");
    $legacyInsert->execute([$materialId, 'datasheet', '/uploads/fm-legacy-' . $runId . '/legacy-spec.pdf', 'application/pdf', (int) filesize($legacyPdfPath)]);
    $legacyAttachId = (int) $pdo->lastInsertId();
    $legacyPreview = fm_http('GET', $base . '/p/' . $listingId . '/datasheet?attachment=' . $legacyAttachId . '&return=' . rawurlencode('/p/' . $listingId . '#spec-sheet'), null, $anonJar);
    fm_check('历史规格书可逐份预览', $legacyPreview['status'] === 200 && str_contains($legacyPreview['body'], 'legacy-spec.pdf') && str_contains($legacyPreview['body'], 'data-preview-close') && str_contains($legacyPreview['body'], '<iframe'), 'status=' . $legacyPreview['status']);
    fm_check('历史规格书预览可返回物料', str_contains($legacyPreview['body'], 'data-return="/p/' . $listingId . '#spec-sheet"') && str_contains($legacyPreview['body'], '/assets/js/file-preview.js'));
    $legacyRaw = fm_http('GET', $base . '/p/' . $listingId . '/datasheet?attachment=' . $legacyAttachId . '&raw=1', null, $anonJar);
    fm_check('历史规格书可内联读取', $legacyRaw['status'] === 200 && str_contains($legacyRaw['headers'], 'inline'));
    $legacyDownload = fm_http('GET', $base . '/p/' . $listingId . '/datasheet?attachment=' . $legacyAttachId . '&download=1', null, $anonJar);
    fm_check('历史规格书可单独下载', $legacyDownload['status'] === 200 && str_contains($legacyDownload['headers'], 'attachment'));

    /* 19. 无已上传规格书：实时生成可查看/可下载（不造假） */
    $submit2 = fm_post_multipart($base, '/seller/listings', $daveJar, [
        'idempotency_key' => 'e2e-ds2-' . bin2hex(random_bytes(6)),
        'part_number' => 'FM-DS-002',
        'title' => 'FM 无规格书物料',
        'qty' => '5',
        'price' => '3.20',
        'moq' => '1',
        'spec' => '0402 · 100nF',
    ], [], null, '/seller/listings/new');
    fm_check('无规格书提报成功', str_contains($submit2['body'], '已提交审核') && !str_contains($submit2['body'], '规格书已上传'));
    $listingId2 = preg_match('/listing id=(\d+)/', $submit2['body'], $lm2) === 1 ? (int) $lm2[1] : 0;
    $genPath = '/p/' . $listingId2 . '/datasheet';
    $genView = fm_http('GET', $base . $genPath, null, $daveJar);
    fm_check('无规格书提供生成版查看', $genView['status'] === 200 && str_contains($genView['body'], '暂无已上传规格书') && str_contains($genView['body'], '未提供') && str_contains($genView['body'], '系统实时生成'));
    fm_check('生成版页面单一 h1', substr_count($genView['body'], '<h1') === 1);
    fm_check('生成版含下载/打印入口', str_contains($genView['body'], 'download=1') && str_contains($genView['body'], 'print-datasheet'));
    $genDownload = fm_http('GET', $base . $genPath . '?download=1', null, $daveJar);
    fm_check('生成版可下载 HTML', $genDownload['status'] === 200 && str_contains($genDownload['headers'], 'Content-Disposition: attachment') && str_contains($genDownload['headers'], 'filename*=UTF-8') && str_contains($genDownload['body'], '<!doctype html'));
    fm_check('生成版内容不伪造', str_contains($genDownload['body'], '未提供') && str_contains($genDownload['body'], '不做推断') && str_contains($genDownload['body'], 'FM-DS-002'));

    /* 20. 权限与 CSRF 防护 */
    $matCount = (int) $pdo->query('SELECT COUNT(*) FROM material')->fetchColumn();
    $badCsrf = fm_post_multipart($base, '/seller/listings', $daveJar, ['part_number' => 'FM-DS-X', 'title' => 'x', 'qty' => '1', 'price' => '1'], [], 'bad-token', '/seller/listings/new');
    fm_check('提报 CSRF 失败拒绝', str_contains($badCsrf['body'], 'CSRF 校验失败') && (int) $pdo->query('SELECT COUNT(*) FROM material')->fetchColumn() === $matCount);
    $bobSubmit = fm_post_multipart($base, '/seller/listings', $bobJar, ['part_number' => 'FM-DS-Y', 'title' => 'y', 'qty' => '1', 'price' => '1'], [], null, '/seller/listings/new');
    fm_check('买家无提报权限', !str_contains($bobSubmit['body'], '已提交审核') && (int) $pdo->query('SELECT COUNT(*) FROM material')->fetchColumn() === $matCount);
    $badUpload = fm_post_multipart($base, '/seller/listings', $daveJar, ['part_number' => 'FM-DS-Z', 'title' => 'z', 'qty' => '1', 'price' => '1'], ['datasheet' => [$badFile, 'text/x-php', 'evil.php']], null, '/seller/listings/new');
    fm_check('规格书类型校验拒绝且不产生物料', str_contains($badUpload['body'], '提交失败') && (int) $pdo->query('SELECT COUNT(*) FROM material')->fetchColumn() === $matCount);

} catch (Throwable $e) {
    fm_check('E2E 执行异常', false, $e->getMessage());
} finally {
    fm_cleanup();
}

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
