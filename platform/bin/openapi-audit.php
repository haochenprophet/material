<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$json = json_decode((string) file_get_contents(PLATFORM_PATH . '/api/openapi.json'), true);
if (!is_array($json)) { echo json_encode(['ok' => false, 'error' => 'openapi.json 非法 JSON'], JSON_UNESCAPED_UNICODE) . PHP_EOL; exit(1); }
$api = (string) file_get_contents(PLATFORM_PATH . '/app/Api.php');
$missing = [];
foreach (array_keys((array) ($json['paths'] ?? [])) as $path) {
    $base = (string) preg_replace('/\{[^}]+\}/', '', (string) $path);
    $base = (string) preg_replace('#//+#', '/', $base);
    if ($path === '/api/v1/health') { continue; }
    $prefix = substr($base, 0, (int) strrpos($base, '/')) . '/';
    if (!str_contains($api, "'" . $base . "'") && !str_contains($api, $base) && !str_contains($api, $prefix)) { $missing[] = $path; }
}
$out = ['ok' => $missing === [], 'version' => $json['info']['version'] ?? '', 'paths' => count((array) ($json['paths'] ?? [])), 'missing' => $missing, 'notes' => 'read-only OpenAPI/documentation audit; no mutation/delete'];
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
exit($out['ok'] ? 0 : 1);
