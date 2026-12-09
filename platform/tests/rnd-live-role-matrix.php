<?php
declare(strict_types=1);
/** 8091 角色×页面/导出 live 矩阵（默认 SKIP）。 */
if (getenv('RND_LIVE_HTTP') !== '1') {
    echo 'SKIP: set RND_LIVE_HTTP=1 to run role matrix' . PHP_EOL;
    exit(0);
}
$base = rtrim((string) (getenv('RND_BASE_URL') ?: 'http://127.0.0.1:8091'), '/');
$pass = 0;
$fail = 0;
function rlm_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}
$http = static function (string $url, string $cookiefile, ?string $post = null): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 10, CURLOPT_COOKIEFILE => $cookiefile, CURLOPT_COOKIEJAR => $cookiefile]);
    if ($post !== null) { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, $post); }
    $body = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return ['code' => $code, 'body' => $body];
};
try {
    if ($http($base . '/health', sys_get_temp_dir() . '/rlm-health.cookie')['code'] !== 200) {
        echo 'SKIP: 8091 unavailable' . PHP_EOL;
        exit(0);
    }
    $roles = ['admin', 'finance', 'rd', 'npi', 'buyer'];
    $cookies = [];
    foreach ($roles as $role) {
        $cookies[$role] = sys_get_temp_dir() . '/rlm-' . $role . '-' . getmypid() . '.cookie';
        @unlink($cookies[$role]);
        $login = $http($base . '/login', $cookies[$role]);
        preg_match('/name="_csrf" value="([^"]+)"/', $login['body'], $m);
        if (!isset($m[1])) { rlm_check($role . ' 登录页 CSRF', false); continue; }
        $http($base . '/login', $cookies[$role], http_build_query(['_csrf' => $m[1], 'next' => '/rnd', 'account' => $role . '@demo', 'password' => 'demo123']));
    }
    $expect = [
        '/rnd' => ['admin' => 200, 'finance' => 403, 'rd' => 200, 'npi' => 200, 'buyer' => 403],
        '/rnd/finance' => ['admin' => 200, 'finance' => 200, 'rd' => 403, 'npi' => 403, 'buyer' => 403],
        '/rnd/programs/export.csv?purpose=role-matrix' => ['admin' => 200, 'finance' => 403, 'rd' => 200, 'npi' => 200, 'buyer' => 403],
        '/rnd/disciplines/report' => ['admin' => 200, 'finance' => 403, 'rd' => 403, 'npi' => 403, 'buyer' => 403],
    ];
    foreach ($expect as $path => $roleExpected) {
        foreach ($roleExpected as $role => $code) {
            $actual = $http($base . $path, $cookies[$role])['code'];
            rlm_check($role . ' ' . $path . ' -> ' . $code, $actual === $code, 'got=' . $actual);
        }
    }
} finally {
    foreach (glob(sys_get_temp_dir() . '/rlm-*.cookie') ?: [] as $file) { @unlink($file); }
}
echo PHP_EOL . 'rnd-live-role-matrix 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
