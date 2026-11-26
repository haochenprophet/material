<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$root = PLATFORM_PATH;
$files = function (string $dir, string $ext = '.php'): array {
    $out = [];
    if (!is_dir($dir)) { return $out; }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) { if ($f->isFile() && str_ends_with($f->getFilename(), $ext)) { $out[] = $f->getPathname(); } }
    sort($out);
    return $out;
};
$appFiles = $files($root . '/app');
$classes = [];
foreach ($appFiles as $f) {
    $src = (string) file_get_contents($f);
    if (preg_match_all('/\bclass\s+([A-Za-z_][A-Za-z0-9_]*)/', $src, $m)) { foreach ($m[1] as $c) { $classes[$c] = str_replace($root . '/', '', $f); } }
}
$pages = array_map(fn($f) => basename($f, '.php'), $files($root . '/views/pages'));
$router = (string) file_get_contents($root . '/app/Router.php');
preg_match_all("/'([^']+)'\s*=>\s*\['view'\s*=>\s*'([^']+)'/", $router, $rm, PREG_SET_ORDER);
$routes = [];
foreach ($rm as $r) { $routes[$r[1]] = $r[2]; }
$missingViews = [];
foreach ($routes as $path => $view) { if (!is_file($root . '/views/pages/' . $view . '.php')) { $missingViews[$path] = $view; } }
$tests = array_map(fn($f) => basename($f, '.php'), $files($root . '/tests'));
$migrations = array_map(fn($f) => basename($f), $files($root . '/database', '.sql'));
$docs = array_map(fn($f) => basename($f), $files($root . '/docs', '.md'));
$todos = 0;
foreach (array_merge($appFiles, $files($root . '/views'), $files($root . '/bin')) as $f) { $todos += preg_match_all('/\b(TODO|FIXME)\b/', (string) file_get_contents($f)); }
$db = ['objects' => 0, 'tables' => 0, 'views' => 0, 'indexes' => 0];
if (Database::configured()) {
    try {
        $pdo = Database::pdo();
        $db['objects'] = (int) $pdo->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()')->fetchColumn();
        $db['views'] = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.views WHERE table_schema=DATABASE()")->fetchColumn();
        $db['tables'] = $db['objects'] - $db['views'];
        $db['indexes'] = (int) $pdo->query('SELECT COUNT(DISTINCT table_name,index_name) FROM information_schema.statistics WHERE table_schema=DATABASE()')->fetchColumn();
    } catch (Throwable $e) {
        AppLog::warning(__FILE__, $e);
    }
}
$report = [
    'generated_at' => date('c'),
    'version' => APP_VERSION,
    'code' => ['php_files' => count($appFiles), 'classes' => count($classes), 'pages' => count($pages), 'routes' => count($routes), 'tests' => count($tests), 'migrations' => count($migrations), 'docs' => count($docs), 'todo_fixme' => $todos],
    'database' => $db,
    'missing_views' => $missingViews,
    'largest_files' => (function () use ($appFiles) {
        $s = []; foreach ($appFiles as $f) { $s[basename($f)] = filesize($f); } arsort($s); return array_slice($s, 0, 10, true);
    })(),
    'sample' => ['classes' => array_slice(array_keys($classes), 0, 10), 'routes' => array_slice(array_keys($routes), 0, 10)],
];
$json = json_encode($report, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
if (in_array('--json', $argv, true)) { echo $json . PHP_EOL; exit(0); }
$lines = [
    '# 全系统审计快照', '', '生成时间：' . $report['generated_at'], '', '## 代码', '',
    '| 项 | 数量 |', '|---|---:|',
    '| PHP 文件（app） | ' . $report['code']['php_files'] . ' |',
    '| 类 | ' . $report['code']['classes'] . ' |',
    '| 页面 | ' . $report['code']['pages'] . ' |',
    '| 路由 | ' . $report['code']['routes'] . ' |',
    '| 测试 | ' . $report['code']['tests'] . ' |',
    '| 迁移 | ' . $report['code']['migrations'] . ' |',
    '| 文档 | ' . $report['code']['docs'] . ' |',
    '| TODO/FIXME | ' . $report['code']['todo_fixme'] . ' |', '',
    '## 数据库', '', '```text', '对象：' . $db['objects'] . '（表 ' . $db['tables'] . ' / 视图 ' . $db['views'] . '）', '索引：' . $db['indexes'], '```', '',
    '## 路由缺页面', '', $missingViews === [] ? '无' : implode(PHP_EOL, array_map(fn($k, $v) => '- `' . $k . '` → `' . $v . '`', array_keys($missingViews), $missingViews)), '',
    '## 最大文件', '', '| 文件 | 字节 |', '|---|---:|',
];
foreach ($report['largest_files'] as $f => $size) { $lines[] = '| ' . $f . ' | ' . $size . ' |'; }
$lines[] = '';
$lines[] = '## 说明';
$lines[] = '';
$lines[] = '- 本报告由 `platform/bin/system-audit.php` 只读生成。';
$lines[] = '- 路由统计来自 Router 的 view 映射；不含 API/动态路由。';
$lines[] = '- 数据库查询只读 information_schema，不修改数据。';
file_put_contents($root . '/docs/SYSTEM-AUDIT.md', implode(PHP_EOL, $lines) . PHP_EOL);
@mkdir($root . '/storage/audit', 0775, true);
file_put_contents($root . '/storage/audit/system-audit.json', $json . PHP_EOL);
echo 'audit_written docs/SYSTEM-AUDIT.md' . PHP_EOL;
echo $json . PHP_EOL;
