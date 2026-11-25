<?php
declare(strict_types=1);

/**
 * 条件式 GitHub 推送：能连接就 push，不能连接就 SKIP，不阻塞队列。
 * 用法：php platform/bin/push-if-available.php
 * 可选：PUSH_REMOTE=origin PUSH_BRANCHES="ai ai-test"
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$repo = dirname(PLATFORM_PATH);
$remote = getenv('PUSH_REMOTE') ?: 'origin';
$branches = preg_split('/\s+/', trim((string) (getenv('PUSH_BRANCHES') ?: 'ai ai-test'))) ?: ['ai', 'ai-test'];
$branches = array_values(array_filter($branches, static fn (string $s): bool => preg_match('/^[a-z0-9._-]+$/i', $s) === 1));

echo 'remote: ' . $remote . PHP_EOL;
echo 'branches: ' . implode(' ', $branches) . PHP_EOL;

$reachable = false;
if (function_exists('curl_init')) {
    $ch = curl_init('https://github.com');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_NOBODY => true]);
    curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    $reachable = $code >= 200 && $code < 400;
    echo 'github_http: ' . $code . PHP_EOL;
}
if (!$reachable) {
    echo 'SKIP: GitHub 不可达，未执行 push（本地 commit/tag 保留）' . PHP_EOL;
    exit(0);
}

putenv('GIT_TERMINAL_PROMPT=0');
$cmd = 'git -C ' . escapeshellarg($repo) . ' push ' . escapeshellarg($remote) . ' ' . implode(' ', array_map('escapeshellarg', $branches)) . ' --tags 2>&1';
$out = [];
$code = 0;
exec($cmd, $out, $code);
echo implode(PHP_EOL, $out) . PHP_EOL;
if ($code !== 0) {
    echo 'FAIL: 连接可达但 push 失败，退出码 ' . $code . PHP_EOL;
    exit($code);
}
echo 'PUSHED' . PHP_EOL;
exit(0);
