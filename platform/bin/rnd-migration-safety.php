<?php
declare(strict_types=1);
/** 只读：R&D 迁移 SQL 安全扫描（禁止删除/破坏性语句），供 MySQL 窗口前预检。 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';

$json = in_array('--json', $argv ?? [], true);
$all = in_array('--all', $argv ?? [], true);
$patterns = [
    '/\bDELETE\b/i',
    '/\bTRUNCATE\b/i',
    '/\bDROP\s+(TABLE|DATABASE|VIEW|INDEX|EVENT)\b/i',
    '/ALTER\s+TABLE\s+[^\s]+\s+DROP\b/i',
    '/\bON\s+DELETE\s+CASCADE\b/i',
];
$files = glob(PLATFORM_PATH . '/database/*.sql') ?: [];
$files = array_values(array_filter($files, static function (string $file) use ($all): bool {
    if ($all) {
        return true;
    }
    return preg_match('~/(12[89]|13[0-9])_.*\.sql$~', str_replace('\\', '/', $file)) === 1;
}));
sort($files);
$results = [];
$failed = 0;
foreach ($files as $file) {
    $sql = (string) file_get_contents($file);
    $stripped = preg_replace('~/\*.*?\*/|--[^\n]*~s', '', $sql) ?? $sql;
    $hits = [];
    foreach ($patterns as $pattern) {
        if (preg_match_all($pattern, $stripped, $m) > 0) {
            $hits = array_merge($hits, array_values(array_unique($m[0])));
        }
    }
    $statements = substr_count($stripped, ';');
    $ok = $hits === [];
    if (!$ok) {
        $failed++;
    }
    $results[] = ['file' => basename($file), 'ok' => $ok, 'statements' => $statements, 'hits' => array_values(array_unique($hits))];
}
$result = ['ok' => $failed === 0, 'files' => count($results), 'failed' => $failed, 'results' => $results];
if ($json) {
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
} else {
    foreach ($results as $row) {
        echo ($row['ok'] ? 'PASS ' : 'FAIL ') . $row['file'] . ' statements=' . $row['statements']
            . ($row['hits'] !== [] ? ' hits=' . implode(',', $row['hits']) : '') . PHP_EOL;
    }
    echo 'files=' . count($results) . ' failed=' . $failed . PHP_EOL;
}
exit($failed === 0 ? 0 : 1);
