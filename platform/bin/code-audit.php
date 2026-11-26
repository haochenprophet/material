<?php
declare(strict_types=1);
/**
 * 只读代码审计扫描器。输出 JSON/Markdown，不修改代码、不连接数据库。
 * php platform/bin/code-audit.php [--json]
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
$root = dirname(__DIR__);
$dirs = [$root . '/app', $root . '/framework', $root . '/views', $root . '/bin'];
$files = [];
foreach ($dirs as $dir) {
    if (!is_dir($dir)) { continue; }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if ($f->isFile() && $f->getExtension() === 'php') { $files[] = $f->getPathname(); }
    }
}
sort($files);
$findings = [];
$classes = [];
$stats = ['files' => count($files), 'lint_ok' => 0, 'lint_fail' => 0, 'strict_types' => 0, 'no_strict_types' => 0,
    'empty_catches' => 0, 'error_suppression' => 0, 'sql_interpolation' => 0, 'md5_sha1' => 0,
    'dangerous_functions' => 0, 'todo' => 0, 'large_files' => 0];
$add = static function (string $severity, string $code, string $file, int $line, string $message, string $suggestion) use (&$findings): void {
    $findings[] = compact('severity', 'code', 'file', 'line', 'message', 'suggestion');
};
foreach ($files as $file) {
    $src = (string) file_get_contents($file);
    $rel = str_replace('\\', '/', substr($file, strlen($root) + 1));
    $lint = [];
    $code = 0;
    exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($file) . ' 2>&1', $lint, $code);
    if ($code === 0) { $stats['lint_ok']++; } else { $stats['lint_fail']++; $add('critical', 'PHP_LINT', $rel, 0, implode(' ', $lint), '修复语法错误'); }
    if (str_contains($src, 'declare(strict_types=1)')) { $stats['strict_types']++; } else { $stats['no_strict_types']++; }
    if (preg_match_all('/catch\s*\(\s*(Throwable|Exception|PDOException)\s*\)\s*\{\s*\}/', $src, $m, PREG_OFFSET_CAPTURE)) {
        $stats['empty_catches'] += count($m[0]);
        foreach ($m[0] as $hit) { $line = substr_count(substr($src, 0, $hit[1]), "\n") + 1; $add('medium', 'EMPTY_CATCH', $rel, $line, '空 catch 吞掉异常', '至少记录日志或只在明确的降级分支吞掉'); }
    }
    if (preg_match_all('/@(file_get_contents|file_put_contents|unlink|rename|mkdir|fopen|include|require|fwrite)\s*\(/', $src, $m, PREG_OFFSET_CAPTURE)) {
        $stats['error_suppression'] += count($m[0]);
        foreach (array_slice($m[0], 0, 3) as $hit) { $line = substr_count(substr($src, 0, $hit[1]), "\n") + 1; $add('low', 'ERROR_SUPPRESSION', $rel, $line, '使用 @ 抑制 I/O 错误', '改为显式错误处理/日志，避免隐藏故障'); }
    }
    if (preg_match_all('/(?:query|exec|prepare)\s*\(\s*["\'][^"\']*\$[a-zA-Z_]/', $src, $m, PREG_OFFSET_CAPTURE)) {
        $stats['sql_interpolation'] += count($m[0]);
        foreach (array_slice($m[0], 0, 3) as $hit) { $line = substr_count(substr($src, 0, $hit[1]), "\n") + 1; $add('high', 'SQL_INTERPOLATION', $rel, $line, 'SQL 字符串含变量插值', '确认变量来自白名单/整型；动态表列必须白名单，值使用参数绑定'); }
    }
    if (preg_match_all('/\b(md5|sha1)\s*\(/', $src, $m)) { $stats['md5_sha1'] += count($m[0]); }
    if (preg_match_all('/\b(eval|shell_exec|passthru|popen|proc_open|system|unserialize|extract)\s*\(/', $src, $m, PREG_OFFSET_CAPTURE)) {
        $stats['dangerous_functions'] += count($m[0]);
        foreach ($m[0] as $hit) { $line = substr_count(substr($src, 0, $hit[1]), "\n") + 1; $add('critical', 'DANGEROUS_FUNCTION', $rel, $line, '危险函数调用', '确认输入不可控；优先移除/替换'); }
    }
    if (preg_match_all('/\b(TODO|FIXME|HACK)\b/', $src, $m)) { $stats['todo'] += count($m[0]); }
    if (strlen($src) > 100000) { $stats['large_files']++; $add('low', 'LARGE_FILE', $rel, 0, '文件超过 100KB（' . strlen($src) . ' bytes）', '拆分职责，降低审查/合并风险'); }
    if (preg_match_all('/^\s*(?:final\s+)?class\s+([A-Za-z_][A-Za-z0-9_]*)/m', $src, $m)) {
        foreach ($m[1] as $c) { $classes[$c][] = $rel; }
    }
}
foreach ($classes as $class => $where) {
    if (count($where) > 1) {
        foreach ($where as $rel) { $add('high', 'DUPLICATE_CLASS', $rel, 0, '类名重复：' . $class, '确认自动加载顺序，避免 redeclare/覆盖'); }
    }
}
usort($findings, static fn(array $a, array $b): int => ['critical' => 0, 'high' => 1, 'medium' => 2, 'low' => 3][$a['severity']] <=> ['critical' => 0, 'high' => 1, 'medium' => 2, 'low' => 3][$b['severity']] ?: strcmp($a['file'], $b['file']));
$allowlistFile = $root . '/config/code-audit-allowlist.php';
$allowlist = is_file($allowlistFile) ? (array) require $allowlistFile : [];
$strict = in_array('--strict', $argv, true);
$accepted = 0;
if (!$strict && $allowlist !== []) {
    foreach ($findings as &$finding) {
        $reason = $allowlist[$finding['file']][$finding['code']] ?? null;
        if (is_string($reason) && $reason !== '') {
            $finding['severity'] = 'accepted';
            $finding['allow_reason'] = $reason;
            $accepted++;
        }
    }
    unset($finding);
}
$report = ['generated_at' => date('c'), 'version' => trim((string) file_get_contents($root . '/VERSION')), 'stats' => $stats + ['accepted' => $accepted], 'findings' => $findings];
$outDir = $root . '/storage/audit';
if (!is_dir($outDir)) { @mkdir($outDir, 0775, true); }
file_put_contents($outDir . '/code-audit-latest.json', json_encode($report, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL);
if (in_array('--json', $argv, true)) { echo json_encode($report, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL; exit(0); }
$blocking = array_filter($findings, static fn(array $f): bool => in_array($f['severity'], ['critical', 'high'], true));
echo 'code audit · files=' . $stats['files'] . ' lint_fail=' . $stats['lint_fail'] . ' findings=' . count($findings) . ' accepted=' . $accepted . PHP_EOL;
foreach (['critical', 'high', 'medium', 'low', 'accepted'] as $sev) {
    $count = count(array_filter($findings, static fn(array $f): bool => $f['severity'] === $sev));
    echo '  ' . $sev . '=' . $count . PHP_EOL;
}
foreach (array_slice($findings, 0, 20) as $f) {
    echo '[' . $f['severity'] . '] ' . $f['code'] . ' ' . $f['file'] . ':' . $f['line'] . ' · ' . $f['message'] . PHP_EOL;
}
echo 'report: ' . $outDir . '/code-audit-latest.json' . PHP_EOL;
if (in_array('--gate', $argv, true) && $blocking !== []) {
    fwrite(STDERR, 'GATE FAILED: unresolved critical/high=' . count($blocking) . PHP_EOL);
    exit(1);
}
exit($stats['lint_fail'] === 0 ? 0 : 1);
