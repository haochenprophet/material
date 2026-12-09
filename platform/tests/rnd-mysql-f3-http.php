<?php
declare(strict_types=1);
/**
 * MySQL 版 F3 own HTTP smoke（默认 SKIP；需 RND_MYSQL_HTTP_E2E=1）。
 * 使用专门测试账号/成员/夹具；结束后软禁用账号与成员，不删除任何行。
 */
if (getenv('RND_MYSQL_HTTP_E2E') !== '1') {
    echo 'SKIP: set RND_MYSQL_HTTP_E2E=1 (and DB env) to run MySQL F3 HTTP e2e' . PHP_EOL;
    exit(0);
}
$dsn = (string) (getenv('DB_DSN') ?: '');
$user = (string) (getenv('DB_USER') ?: '');
$password = (string) (getenv('DB_PASS') ?: '');
if ($dsn === '' || $user === '' || !str_contains($dsn, 'mysql:')) {
    echo 'SKIP: MySQL DB env not configured' . PHP_EOL;
    exit(0);
}
$pdo = new PDO($dsn, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$uid = 9101;
$roleId = 91;
$programOwn = 9102;
$programSecret = 9103;
$email = 'rd.mysql.e2e@test.local';
$now = date('Y-m-d H:i:s');
$pass = 0;
$fail = 0;
function mfh_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}
$port = 8094;
$log = dirname(__DIR__) . '/storage/tmp-mysql-f3-' . getmypid() . '.log';
$cookie = dirname(__DIR__) . '/storage/tmp-mysql-f3-' . getmypid() . '.cookies';
@unlink($log);
@unlink($cookie);
try {
    $pdo->beginTransaction();
    $role = $pdo->prepare('SELECT id FROM role WHERE code=? LIMIT 1');
    $role->execute(['rd']);
    $foundRole = $role->fetchColumn();
    if ($foundRole === false) {
        $pdo->prepare('INSERT INTO role (id,code,name,scope) VALUES (?,?,?,?)')->execute([$roleId, 'rd', 'R&D', 'org']);
    } else {
        $roleId = (int) $foundRole;
    }
    $existing = $pdo->prepare('SELECT id FROM `user` WHERE email=? LIMIT 1');
    $existing->execute([$email]);
    $foundUser = $existing->fetchColumn();
    if ($foundUser === false) {
        $pdo->prepare('INSERT INTO `user` (id,uuid,email,password_hash,display_name,status) VALUES (?,UUID(),?,?,?,?)')
            ->execute([$uid, $email, password_hash('demo123', PASSWORD_BCRYPT), 'MySQL RD E2E', 'active']);
    } else {
        $uid = (int) $foundUser;
        $pdo->prepare("UPDATE `user` SET status='active', password_hash=? WHERE id=?")->execute([password_hash('demo123', PASSWORD_BCRYPT), $uid]);
    }
    $om = $pdo->prepare('SELECT 1 FROM org_member WHERE user_id=? AND role_id=? LIMIT 1');
    $om->execute([$uid, $roleId]);
    if ($om->fetchColumn() === false) {
        $pdo->prepare("INSERT INTO org_member (org_id,user_id,role_id,status) VALUES (1,?,?,'active')")->execute([$uid, $roleId]);
    }
    $member = $pdo->prepare('SELECT id FROM sc_rnd_program_member WHERE program_id=? AND user_id=? LIMIT 1');
    $member->execute([$programOwn, $uid]);
    if ($member->fetchColumn() === false) {
        $pdo->prepare('INSERT INTO sc_rnd_program_member (program_id,user_id,member_role,created_at) VALUES (?,?,?,?)')
            ->execute([$programOwn, $uid, 'member', $now]);
    } else {
        $pdo->prepare("UPDATE sc_rnd_program_member SET member_role='member' WHERE program_id=? AND user_id=?")->execute([$programOwn, $uid]);
    }
    $item = $pdo->prepare('SELECT id FROM sc_rnd_function_item WHERE title=? LIMIT 1');
    $item->execute(['MySQL own item']);
    if ($item->fetchColumn() === false) {
        $pdo->prepare("INSERT INTO sc_rnd_function_item (program_id,function_key,title,status,critical,deliverable,owner,evidence,created_at,updated_at) VALUES (?,'thermal','MySQL own item','done',1,'d','','','$now','$now')")->execute([$programOwn]);
        $pdo->prepare("INSERT INTO sc_rnd_function_item (program_id,function_key,title,status,critical,deliverable,owner,evidence,created_at,updated_at) VALUES (?,'thermal','MySQL secret item','done',1,'d','','','$now','$now')")->execute([$programSecret]);
        $pdo->prepare("INSERT INTO sc_rnd_concept_feature (program_id,name,function_key,status,critical,evidence,created_at,updated_at) VALUES (?,'MySQL own feature','battery','defined',0,'','$now','$now')")->execute([$programOwn]);
        $pdo->prepare("INSERT INTO sc_rnd_finance_snapshot (program_id,budget,committed,spent,forecast,unit_cost,price,volume,note,captured_by,created_at) VALUES (?,2000,0,20,2000,1,2,10,'mysql','BP','$now')")->execute([$programOwn]);
    }
    $pdo->commit();

    $envKeys = ['DB_DSN', 'DB_USER', 'DB_PASS', 'AUTH_SOURCE', 'RND_GATE_STRICT'];
    $oldEnv = [];
    foreach ($envKeys as $key) { $oldEnv[$key] = getenv($key); }
    putenv('DB_DSN=' . $dsn);
    putenv('DB_USER=' . $user);
    putenv('DB_PASS=' . $password);
    putenv('AUTH_SOURCE=db');
    putenv('RND_GATE_STRICT=0');
    $descriptors = [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']];
    $cmd = escapeshellarg(PHP_BINARY) . ' -S 127.0.0.1:' . $port
        . ' -t ' . escapeshellarg(dirname(__DIR__) . '/public')
        . ' ' . escapeshellarg(dirname(__DIR__) . '/public/router.php');
    $proc = proc_open($cmd, $descriptors, $pipes);
    $http = static function (string $url, ?string $post = null) use ($cookie): array {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 10, CURLOPT_COOKIEFILE => $cookie, CURLOPT_COOKIEJAR => $cookie]);
        if ($post !== null) { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, $post); }
        $body = (string) curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        return ['code' => $code, 'body' => $body];
    };
    $ready = false;
    for ($i = 0; $i < 50; $i++) {
        usleep(200000);
        if ($http('http://127.0.0.1:' . $port . '/health')['code'] === 200) { $ready = true; break; }
    }
    mfh_check('MySQL 临时 server 启动', $ready);
    if ($ready) {
        $login = $http('http://127.0.0.1:' . $port . '/login');
        preg_match('/name="_csrf" value="([^"]+)"/', $login['body'], $m);
        mfh_check('登录页 CSRF', isset($m[1]));
        if (isset($m[1])) {
            $http('http://127.0.0.1:' . $port . '/login', http_build_query(['_csrf' => $m[1], 'next' => '/rnd/disciplines', 'account' => $email, 'password' => 'demo123']));
        }
        $page = $http('http://127.0.0.1:' . $port . '/rnd/disciplines');
        mfh_check('rd MySQL 登录后页面 200', $page['code'] === 200, 'code=' . $page['code']);
        mfh_check('own item/feature 显示', str_contains($page['body'], 'MySQL own item') && str_contains($page['body'], 'MySQL own feature'));
        mfh_check('secret item 不泄漏', !str_contains($page['body'], 'MySQL secret item'));
        mfh_check('own 财务显示', str_contains($page['body'], '2,000.00') || str_contains($page['body'], '2000.00'));
    }
    if (is_resource($proc)) {
        $status = proc_get_status($proc);
        $pid = (int) ($status['pid'] ?? 0);
        if ($pid > 0 && PHP_OS_FAMILY === 'Windows') { exec('taskkill /F /T /PID ' . $pid . ' 2>NUL'); }
        proc_terminate($proc);
        proc_close($proc);
    }
    foreach ($oldEnv as $key => $value) { putenv($value === false ? $key : $key . '=' . $value); }
} finally {
    try {
        $pdo->prepare("UPDATE sc_rnd_program_member SET member_role='revoked' WHERE program_id=? AND user_id=?")->execute([$programOwn, $uid]);
        $pdo->prepare("UPDATE `user` SET status='disabled' WHERE email=?")->execute([$email]);
    } catch (Throwable) {
        // soft cleanup best-effort
    }
    @unlink($log);
    @unlink($cookie);
}
echo PHP_EOL . 'rnd-mysql-f3-http 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
