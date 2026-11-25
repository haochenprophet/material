<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$src = (string) file_get_contents(PLATFORM_PATH . '/app/Router.php');
$routes = [];
if (preg_match_all("/if \(\\\$path === '([^']+)' \\&\\& \\\$method === 'POST'\)/", $src, $m, PREG_OFFSET_CAPTURE)) {
    foreach ($m[1] as $i => $hit) {
        $offset = $m[0][$i][1];
        $block = substr($src, $offset, 1600);
        $routes[] = ['path' => $hit[0], 'csrf' => str_contains($block, 'hash_equals(Cui::csrf()'), 'auth' => str_contains($block, 'Auth::check()')];
    }
}
$missing = array_values(array_filter($routes, static fn(array $r): bool => !$r['csrf'] && !str_starts_with($r['path'], '/api/')));
$out = [
    'generated_at' => date('c'), 'version' => APP_VERSION,
    'post_routes' => count($routes), 'csrf_guarded' => count($routes) - count($missing),
    'missing' => $missing,
    'status' => $missing === [] ? 'pass' : 'warn',
    'notes' => 'read-only CSRF audit; no mutation/delete',
];
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
exit($missing === [] ? 0 : 1);
