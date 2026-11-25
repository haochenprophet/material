<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$patterns = [
    'DELETE' => '/\bDELETE\s+FROM\b/i',
    'TRUNCATE' => '/\bTRUNCATE\s+TABLE\b/i',
    'DROP' => '/\bDROP\s+(TABLE|DATABASE|VIEW|INDEX|EVENT)\b/i',
    'ALTER_DROP' => '/\bALTER\s+TABLE\b[^;]*\bDROP\b/i',
    'CASCADE' => '/\bON\s+DELETE\s+CASCADE\b/i',
];
$hits = [];
$files = array_merge(glob(PLATFORM_PATH . '/database/*.sql') ?: [], glob(PLATFORM_PATH . '/database/generated/*/*.sql') ?: []);
foreach ($files as $file) {
    $lines = file($file, FILE_IGNORE_NEW_LINES) ?: [];
    foreach ($lines as $i => $line) {
        foreach ($patterns as $name => $re) {
            if (preg_match($re, $line) === 1) {
                $hits[] = ['file' => str_replace(PLATFORM_PATH . '/', '', $file), 'line' => $i + 1, 'type' => $name, 'sql' => trim($line)];
            }
        }
    }
}
$policy = is_file(PLATFORM_PATH . '/docs/DATABASE-DELETE-POLICY.md');
$out = [
    'generated_at' => date('c'), 'version' => APP_VERSION,
    'files_scanned' => count($files), 'hits' => $hits, 'hit_count' => count($hits),
    'policy_exists' => $policy,
    'status' => $hits === [] ? 'pass' : 'review_required',
    'requires_human_confirmation' => true,
    'notes' => 'read-only governance audit; destructive SQL must be human-approved; no mutation/delete executed',
];
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
exit(0);
