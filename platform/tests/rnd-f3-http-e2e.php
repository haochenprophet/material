<?php
declare(strict_types=1);
/**
 * F3 own HTTP 端到端（SQLite 夹具 + 临时 PHP server）。
 * 默认 SKIP；设置 RND_HTTP_E2E=1 才运行。不连 MySQL、不写业务库。
 */
if (getenv('RND_HTTP_E2E') !== '1') {
    echo 'SKIP: set RND_HTTP_E2E=1 to run F3 HTTP e2e' . PHP_EOL;
    exit(0);
}
$dbPath = dirname(__DIR__) . '/storage/tmp-f3-http-' . getmypid() . '.sqlite';
$logPath = dirname(__DIR__) . '/storage/tmp-f3-http-' . getmypid() . '.log';
@unlink($dbPath);
@unlink($logPath);
$port = 8098;
$pdo = new PDO('sqlite:' . $dbPath);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$now = '2026-12-09 12:00:00';
$pdo->exec('CREATE TABLE user (id INTEGER PRIMARY KEY, email TEXT, phone TEXT, display_name TEXT, password_hash TEXT, status TEXT, deleted_at TEXT)');
$pdo->exec('CREATE TABLE role (id INTEGER PRIMARY KEY, code TEXT)');
$pdo->exec('CREATE TABLE org_member (user_id INTEGER, role_id INTEGER, status TEXT)');
$hash = password_hash('demo123', PASSWORD_BCRYPT);
$pdo->prepare('INSERT INTO user VALUES (7,?,?,?,?,?,NULL)')->execute(['rd.e2e@example.com', '', 'RD E2E', $hash, 'active']);
$pdo->exec("INSERT INTO role VALUES (1,'rd')");
$pdo->exec("INSERT INTO org_member VALUES (7,1,'active')");
$pdo->exec('CREATE TABLE sc_rnd_function_item (id INTEGER PRIMARY KEY, program_id INTEGER, function_key TEXT, title TEXT, status TEXT, critical INTEGER, deliverable TEXT, owner TEXT, evidence TEXT, created_at TEXT, updated_at TEXT)');
$pdo->exec('CREATE TABLE sc_rnd_concept_feature (id INTEGER PRIMARY KEY, program_id INTEGER, name TEXT, function_key TEXT, status TEXT, critical INTEGER, evidence TEXT, created_at TEXT, updated_at TEXT)');
$pdo->exec('CREATE TABLE sc_rnd_finance_snapshot (id INTEGER PRIMARY KEY, program_id INTEGER, budget REAL, committed REAL, spent REAL, forecast REAL, unit_cost REAL, price REAL, volume INTEGER, note TEXT, captured_by TEXT, created_at TEXT)');
$pdo->exec('CREATE TABLE sc_rnd_program_member (id INTEGER PRIMARY KEY, program_id INTEGER, user_id INTEGER, member_role TEXT, created_at TEXT)');
$pdo->exec("INSERT INTO sc_rnd_function_item VALUES (1,1,'thermal','Program1 secret item','done',1,'d','','','$now','$now')");
$pdo->exec("INSERT INTO sc_rnd_function_item VALUES (2,2,'thermal','Program2 own item','done',1,'d','','','$now','$now')");
$pdo->exec("INSERT INTO sc_rnd_concept_feature VALUES (1,1,'Program1 secret feature','battery','defined',0,'','$now','$now')");
$pdo->exec("INSERT INTO sc_rnd_concept_feature VALUES (2,2,'Program2 own feature','battery','defined',0,'','$now','$now')");
$pdo->exec("INSERT INTO sc_rnd_finance_snapshot VALUES (1,1,1000,0,10,1000,1,2,10,'p1','BP','$now')");
$pdo->exec("INSERT INTO sc_rnd_finance_snapshot VALUES (2,2,2000,0,20,2000,1,2,10,'p2','BP','$now')");
$pdo->exec("INSERT INTO sc_rnd_program_member VALUES (1,2,7,'member','$now')");

$oldEnv = [];
foreach (['DB_DSN', 'DB_USER', 'DB_PASS', 'AUTH_SOURCE', 'RND_GATE_STRICT'] as $key) {
    $oldEnv[$key] = getenv($key);
}
putenv('DB_DSN=sqlite:' . $dbPath);
putenv('DB_USER=test');
putenv('DB_PASS=');
putenv('AUTH_SOURCE=db');
putenv('RND_GATE_STRICT=0');
$descriptors = [0 => ['pipe', 'r'], 1 => ['file', $logPath, 'a'], 2 => ['file', $logPath, 'a']];
$cmd = escapeshellarg(PHP_BINARY) . ' -S 127.0.0.1:' . $port
    . ' -t ' . escapeshellarg(dirname(__DIR__) . '/public')
    . ' ' . escapeshellarg(dirname(__DIR__) . '/public/router.php');
$proc = proc_open($cmd, $descriptors, $pipes);
$pass = 0;
$fail = 0;
function f3h_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}
$cookieFile = dirname(__DIR__) . '/storage/tmp-f3-http-' . getmypid() . '.cookies';
@unlink($cookieFile);
$http = static function (string $url, ?string $post = null, string $cookieFile = '') : array {
    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 8,
    ];
    if ($cookieFile !== '') {
        $opts[CURLOPT_COOKIEFILE] = $cookieFile;
        $opts[CURLOPT_COOKIEJAR] = $cookieFile;
    }
    curl_setopt_array($ch, $opts);
    if ($post !== null) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $post);
    }
    $body = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return ['code' => $code, 'body' => $body];
};
try {
    $ready = false;
    for ($i = 0; $i < 40; $i++) {
        usleep(200000);
        if ($http('http://127.0.0.1:' . $port . '/health')['code'] === 200) {
            $ready = true;
            break;
        }
    }
    f3h_check('临时 server 启动', $ready);
    if ($ready) {
        $login = $http('http://127.0.0.1:' . $port . '/login', null, $cookieFile);
        preg_match('/name="_csrf" value="([^"]+)"/', $login['body'], $m);
        f3h_check('登录页含 CSRF', isset($m[1]));
        if (isset($m[1])) {
            $post = http_build_query(['_csrf' => $m[1], 'next' => '/rnd/disciplines', 'account' => 'rd.e2e@example.com', 'password' => 'demo123']);
            $http('http://127.0.0.1:' . $port . '/login', $post, $cookieFile);
        }
        $page = $http('http://127.0.0.1:' . $port . '/rnd/disciplines', null, $cookieFile);
        f3h_check('rd 访问矩阵页 200', $page['code'] === 200, 'code=' . $page['code']);
        f3h_check('own 显示 program 2 事项/特性', str_contains($page['body'], 'Program2 own item')
            && str_contains($page['body'], 'Program2 own feature'));
        f3h_check('不泄漏 program 1', !str_contains($page['body'], 'Program1 secret item')
            && !str_contains($page['body'], 'Program1 secret feature'));
        f3h_check('own 财务仅 program 2', str_contains($page['body'], '2,000.00') || str_contains($page['body'], '2000.00'));
    }
} finally {
    if (is_resource($proc)) {
        $status = proc_get_status($proc);
        $pid = (int) ($status['pid'] ?? 0);
        if ($pid > 0 && PHP_OS_FAMILY === 'Windows') {
            exec('taskkill /F /T /PID ' . $pid . ' 2>NUL');
        }
        proc_terminate($proc);
        proc_close($proc);
    }
    foreach ($oldEnv as $key => $value) {
        putenv($value === false ? $key : $key . '=' . $value);
    }
    @unlink($dbPath);
    @unlink($logPath);
    @unlink($cookieFile);
}
echo PHP_EOL . 'rnd-f3-http-e2e 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
