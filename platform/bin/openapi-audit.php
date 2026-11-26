<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * OpenAPI 契约审计（只读）：
 * 1. 文档 → 实现：openapi.json 的每个路径必须能在「API 类 routes() 路由表」或 app/Api.php 的
 *    路由分支中找到实现依据；
 * 2. 实现 → 文档：API 类 routes() 列出的每个路径必须在 openapi.json 中声明（防止漏文档）。
 * 只读：不写文件、不改数据库、无删除动作。
 */
$json = json_decode((string) file_get_contents(PLATFORM_PATH . '/api/openapi.json'), true);
if (!is_array($json)) { echo json_encode(['ok' => false, 'error' => 'openapi.json 非法 JSON'], JSON_UNESCAPED_UNICODE) . PHP_EOL; exit(1); }
$api = (string) file_get_contents(PLATFORM_PATH . '/app/Api.php');

/** @var array<int,string> $declared 路由表里声明的路径（含 {param} 模板） */
$declared = [];
foreach ([
    'ReleasePipelineApi',
    'RollbackDrillApi',
    'PurchaseRequirementApi',
    'RfqQuoteApi',
    'ContractApi',
    'OrderLifecycleApi',
    'PaymentApi',
    'SettlementPlanApi',
    'AfterSalesCaseApi',
    'CreditAccountApi',
    'TradeRiskApi',
    'MultiWarehouseApi',
] as $class) {
    if (!class_exists($class) || !method_exists($class, 'routes')) {
        continue;
    }
    foreach ($class::routes() as $route) {
        $path = (string) ($route['path'] ?? '');
        if ($path !== '') {
            $declared[$path] = $class;
        }
    }
}
$documented = array_map('strval', array_keys((array) ($json['paths'] ?? [])));

$missing = [];
foreach ($documented as $path) {
    if ($path === '/api/v1/health') { continue; }
    if (isset($declared[$path])) { continue; }
    $base = (string) preg_replace('/\{[^}]+\}/', '', $path);
    $base = (string) preg_replace('#//+#', '/', $base);
    $prefix = substr($base, 0, (int) strrpos($base, '/')) . '/';
    if (!str_contains($api, "'" . $base . "'") && !str_contains($api, $base) && !str_contains($api, $prefix)) {
        $missing[] = $path;
    }
}
$undocumented = [];
foreach (array_keys($declared) as $path) {
    if (!in_array($path, $documented, true)) {
        $undocumented[] = $path;
    }
}

$out = [
    'ok' => $missing === [] && $undocumented === [],
    'version' => $json['info']['version'] ?? '',
    'paths' => count($documented),
    'route_table_paths' => count($declared),
    'missing' => $missing,
    'undocumented' => $undocumented,
    'notes' => 'read-only OpenAPI/documentation audit; route tables + Api.php branches; no mutation/delete',
];
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
exit($out['ok'] ? 0 : 1);
