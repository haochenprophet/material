<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$router = (string) file_get_contents(PLATFORM_PATH . '/app/Router.php');
$checks = [];
$checks[] = ['name' => 'auth_checks', 'value' => substr_count($router, 'Auth::check()'), 'status' => 'info'];
$checks[] = ['name' => 'csrf_checks', 'value' => substr_count($router, 'hash_equals(Cui::csrf()'), 'status' => 'info'];
$checks[] = ['name' => 'post_routes', 'value' => preg_match_all("/\\\$method === 'POST'/", $router), 'status' => 'info'];

$sensitive = ['/analytics', '/finance', '/leads', '/customers', '/enterprise/materials', '/enterprise/followup'];
$findings = [];
foreach ($sensitive as $path) {
    $page = match ($path) {
        '/analytics' => 'analytics', '/finance' => 'finance', '/leads' => 'leads', '/customers' => 'customers',
        '/enterprise/materials' => 'enterprise-materials', '/enterprise/followup' => 'enterprise-followup', default => '',
    };
    $file = PLATFORM_PATH . '/views/pages/' . $page . '.php';
    $src = is_file($file) ? (string) file_get_contents($file) : '';
    $guarded = str_contains($src, 'Auth::check()');
    $findings[] = ['path' => $path, 'auth_guard' => $guarded, 'status' => $guarded ? 'pass' : 'warn'];
    if (!$guarded) { $checks[] = ['name' => 'unguarded_page', 'value' => $path, 'status' => 'warn']; }
}
$warn = count(array_filter($checks, static fn(array $c): bool => $c['status'] === 'warn'));
$out = ['generated_at' => date('c'), 'version' => APP_VERSION, 'checks' => $checks, 'sensitive_routes' => $findings, 'warnings' => $warn, 'notes' => 'read-only permission audit; no mutation/delete'];
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
