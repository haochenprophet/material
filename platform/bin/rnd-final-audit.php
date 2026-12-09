<?php
declare(strict_types=1);
/** 只读：260 收尾审计摘要（manifest/需求/F3/关键哈希）。 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';
$json = in_array('--json', $argv ?? [], true);
$write = in_array('--write', $argv ?? [], true);
$manifest = json_decode((string) file_get_contents(PLATFORM_PATH . '/manifest.json'), true);
$manifestFiles = is_array($manifest['files'] ?? null) ? count($manifest['files']) : 0;
$trace = (string) file_get_contents(PLATFORM_PATH . '/docs/TRACEABILITY.md');
preg_match_all('/REQ-EXC-(\d+)/', $trace, $reqMatches);
$requirements = array_values(array_unique(array_map('intval', $reqMatches[1] ?? [])));
sort($requirements);
$f3 = RndF3Signoff::state();
$f3Decisions = RndF3Signoff::decisions();
$hashes = [
    'router' => hash_file('sha256', PLATFORM_PATH . '/app/Router.php'),
    'engine' => hash_file('sha256', PLATFORM_PATH . '/app/Data/RndExcellenceEngine.php'),
    'healthcheck' => hash_file('sha256', PLATFORM_PATH . '/bin/rnd-excellence-healthcheck.php'),
];
$result = [
    'ok' => true,
    'generated_at' => date('c'),
    'version' => defined('APP_VERSION') ? APP_VERSION : '',
    'manifest_files' => $manifestFiles,
    'requirements' => count($requirements),
    'requirements_continuous' => $requirements === range(1, max(1, count($requirements))),
    'f3' => $f3,
    'f3_decisions' => $f3Decisions,
    'ready_for_close' => $f3['signed'] === true && $requirements !== [] && $requirements === range(1, count($requirements)),
    'hashes' => $hashes,
];
if ($write) {
    $path = STORAGE_PATH . '/rnd-final-audit-' . date('Ymd-His') . '.json';
    file_put_contents($path, json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL);
    if (!$json) { echo 'written: ' . basename($path) . PHP_EOL; }
}
if ($json) {
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
} else {
    echo 'version=' . $result['version'] . ' manifest=' . $manifestFiles . ' requirements=' . $result['requirements'] . PHP_EOL;
    echo 'f3_signed=' . ($f3['signed'] ? '1' : '0') . ' pending=' . $f3['pending'] . ' approved=' . $f3['approved'] . PHP_EOL;
    echo 'ready_for_close=' . ($result['ready_for_close'] ? '1' : '0') . PHP_EOL;
}
exit(0);
