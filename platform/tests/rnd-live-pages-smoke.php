<?php
declare(strict_types=1);
/**
 * 已运行 8091 的 R&D 页面只读 smoke（默认 SKIP）。
 * 用法：RND_LIVE_HTTP=1 php tests/rnd-live-pages-smoke.php
 * 可配 RND_BASE_URL（默认 http://127.0.0.1:8091）。
 */
if (getenv('RND_LIVE_HTTP') !== '1') {
    echo 'SKIP: set RND_LIVE_HTTP=1 to run live 8091 page smoke' . PHP_EOL;
    exit(0);
}
$base = rtrim((string) (getenv('RND_BASE_URL') ?: 'http://127.0.0.1:8091'), '/');
$cookie = dirname(__DIR__) . '/storage/tmp-live-pages-' . getmypid() . '.cookies';
@unlink($cookie);
$http = static function (string $url, ?string $post = null) use ($cookie): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 12,
        CURLOPT_COOKIEFILE => $cookie,
        CURLOPT_COOKIEJAR => $cookie,
    ]);
    if ($post !== null) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $post);
    }
    $body = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return ['code' => $code, 'body' => $body];
};
$pass = 0;
$fail = 0;
try {
    $health = $http($base . '/health');
    if ($health['code'] !== 200) {
        echo 'SKIP: 8091 未启动/不可用（code=' . $health['code'] . ')' . PHP_EOL;
        exit(0);
    }
    $login = $http($base . '/login');
    preg_match('/name="_csrf" value="([^"]+)"/', $login['body'], $m);
    if (!isset($m[1])) {
        echo 'FAIL 登录页 CSRF' . PHP_EOL;
        exit(1);
    }
    $http($base . '/login', http_build_query(['_csrf' => $m[1], 'next' => '/rnd', 'account' => 'admin@demo', 'password' => 'demo123']));
    $pages = [
        '/rnd' => 'R&D dashboard',
        '/rnd/programs' => 'R&D programs',
        '/rnd/disciplines' => 'R&D function matrix',
        '/rnd/excellence' => 'R&D excellence',
        '/rnd/finance' => 'R&D finance',
        '/rnd/projects' => 'R&D projects',
        '/laptop-npi' => 'Laptop NPI',
        '/laptop-npi/programs' => 'NPI programs',
        '/laptop-npi/readiness' => 'NPI readiness',
        '/laptop-npi/templates' => 'NPI templates',
        '/laptop-npi/knowledge' => 'NPI knowledge',
        '/rnd/integration' => 'R&D integration',
        '/rnd/final-items' => 'Final items',
    ];
    foreach ($pages as $path => $label) {
        $response = $http($base . $path);
        $ok = $response['code'] === 200
            && !str_contains($response['body'], 'Fatal error')
            && !str_contains($response['body'], 'Uncaught')
            && !str_contains($response['body'], 'Internal Server Error');
        if ($ok) { $pass++; echo '  PASS  ' . $label . ' 200' . PHP_EOL; }
        else { $fail++; echo '  FAIL  ' . $label . ' code=' . $response['code'] . ' len=' . strlen($response['body']) . PHP_EOL; }
    }
    $financeCsv = $http($base . '/rnd/finance/report.csv?purpose=live-smoke');
    $financeOk = $financeCsv['code'] === 200 && str_contains($financeCsv['body'], 'program_id');
    $financeOk ? $pass++ : $fail++;
    echo ($financeOk ? '  PASS  ' : '  FAIL  ') . 'finance CSV purpose=live-smoke code=' . $financeCsv['code'] . PHP_EOL;
    $missingPurpose = $http($base . '/rnd/finance/report.csv');
    $missingOk = $missingPurpose['code'] === 400 && str_contains($missingPurpose['body'], 'purpose_required');
    $missingOk ? $pass++ : $fail++;
    echo ($missingOk ? '  PASS  ' : '  FAIL  ') . 'finance CSV missing purpose -> 400' . PHP_EOL;
    $weeklyMd = $http($base . '/rnd/disciplines/report');
    $weeklyMdOk = $weeklyMd['code'] === 200 && str_contains($weeklyMd['body'], '# R&D Weekly Report');
    $weeklyMdOk ? $pass++ : $fail++;
    echo ($weeklyMdOk ? '  PASS  ' : '  FAIL  ') . 'weekly MD code=' . $weeklyMd['code'] . PHP_EOL;
    $weeklyJson = $http($base . '/rnd/disciplines/report.json');
    $weeklyJsonOk = $weeklyJson['code'] === 200 && is_array(json_decode($weeklyJson['body'], true));
    $weeklyJsonOk ? $pass++ : $fail++;
    echo ($weeklyJsonOk ? '  PASS  ' : '  FAIL  ') . 'weekly JSON code=' . $weeklyJson['code'] . PHP_EOL;
    $programsCsv = $http($base . '/rnd/programs/export.csv?purpose=live-smoke');
    $programsOk = $programsCsv['code'] === 200 && str_contains($programsCsv['body'], 'program_no');
    $programsOk ? $pass++ : $fail++;
    echo ($programsOk ? '  PASS  ' : '  FAIL  ') . 'programs CSV code=' . $programsCsv['code'] . PHP_EOL;
} finally {
    @unlink($cookie);
}
echo PHP_EOL . 'rnd-live-pages-smoke 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
