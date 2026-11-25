<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$opts = getopt('', ['url::', 'requests::', 'concurrency::', 'timeout::']);
$url = (string) ($opts['url'] ?? 'http://127.0.0.1:8095/api/v1/health');
$requests = max(1, min(10000, (int) ($opts['requests'] ?? 100)));
$concurrency = max(1, min(100, (int) ($opts['concurrency'] ?? 10)));
$timeout = max(1, min(30, (int) ($opts['timeout'] ?? 5)));

if (!function_exists('curl_multi_init')) {
    echo json_encode(['ok' => false, 'error' => 'curl extension required'], JSON_UNESCAPED_UNICODE) . PHP_EOL;
    exit(2);
}
if (!str_starts_with($url, 'http://') && !str_starts_with($url, 'https://')) {
    echo json_encode(['ok' => false, 'error' => 'only HTTP(S) GET'], JSON_UNESCAPED_UNICODE) . PHP_EOL;
    exit(2);
}

$start = microtime(true);
$mh = curl_multi_init();
$handles = [];
$launched = 0; $completed = 0; $errors = 0; $latencies = [];
$add = static function () use (&$handles, &$launched, $mh, $url, $timeout): void {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => $timeout, CURLOPT_HEADER => false, CURLOPT_USERAGENT => 'wuge-load-test/1.0']);
    curl_multi_add_handle($mh, $ch);
    $handles[spl_object_id($ch)] = $ch;
    $launched++;
};
for ($i = 0; $i < min($concurrency, $requests); $i++) { $add(); }
do {
    do { $status = curl_multi_exec($mh, $active); } while ($status === CURLM_CALL_MULTI_PERFORM);
    while ($info = curl_multi_info_read($mh)) {
        $ch = $info['handle'];
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $time = (float) curl_getinfo($ch, CURLINFO_TOTAL_TIME);
        $latencies[] = $time;
        if ($info['result'] !== CURLE_OK || $code >= 500) { $errors++; }
        curl_multi_remove_handle($mh, $ch);
        unset($handles[spl_object_id($ch)]);
        $completed++;
        if ($launched < $requests) { $add(); }
    }
    if ($active > 0) { curl_multi_select($mh, 0.2); }
} while ($active > 0 || $handles !== []);

$elapsed = max(0.001, microtime(true) - $start);
sort($latencies);
$pct = static function (float $p) use ($latencies): float { return $latencies === [] ? 0.0 : round($latencies[min(count($latencies) - 1, (int) floor($p * count($latencies)))] * 1000, 2); };
$out = [
    'url' => $url, 'requests' => $requests, 'concurrency' => $concurrency, 'completed' => $completed, 'errors' => $errors,
    'elapsed_seconds' => round($elapsed, 3), 'throughput_rps' => round($completed / $elapsed, 2),
    'latency_ms' => ['p50' => $pct(0.5), 'p95' => $pct(0.95), 'p99' => $pct(0.99), 'max' => $latencies === [] ? 0.0 : round(end($latencies) * 1000, 2)],
    'notes' => 'local GET baseline only; not a 10k production concurrency proof',
];
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
exit($errors === 0 ? 0 : 1);
