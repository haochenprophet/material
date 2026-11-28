<?php
declare(strict_types=1);
/**
 * 逐文件 PHP 静态审计：不执行被审代码、不写业务库。
 * 输出 storage/audit/php-audit.json + 控制台摘要，供逐文件优化循环排队。
 * 用法：php platform/bin/php-audit.php [--top=30] [--include-tests]
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$opts = getopt('', ['top::', 'include-tests']);
$top = max(1, min(200, (int) ($opts['top'] ?? 30)));
$includeTests = isset($opts['include-tests']);
$root = PLATFORM_PATH;
$roots = ['app', 'views', 'framework', 'public', 'config'];
if ($includeTests) { $roots[] = 'tests'; $roots[] = 'bin'; }

$files = [];
foreach ($roots as $rel) {
    $dir = $root . '/' . $rel;
    if (!is_dir($dir)) { continue; }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if (!$f->isFile() || strtolower($f->getExtension()) !== 'php') { continue; }
        $path = $f->getPathname();
        if (str_contains($path, '/storage/') || str_contains($path, '/vendor/')) { continue; }
        $files[] = $path;
    }
}
sort($files);

$patterns = [
    'eval' => '/\beval\s*\(/i',
    'shell' => '/\b(shell_exec|exec|system|passthru|popen|proc_open)\s*\(/i',
    'unserialize' => '/\bunserialize\s*\(/i',
    'extract' => '/\bextract\s*\(/i',
    'request_superglobal' => '/\$_REQUEST\b/',
    'md5' => '/\bmd5\s*\(/i',
    'variable_include' => '/\b(include|require)(_once)?\s*\(?\s*\$/i',
    'header_injection' => '/\bheader\s*\(\s*[\'"]Location:\s*[^\'"]*\$[A-Za-z_]/i',
    'sql_interpolation' => '/\b(?:SELECT|INSERT|UPDATE|DELETE|WHERE|ORDER\s+BY)\b[^;\'"\n]{0,160}\$[A-Za-z_]/i',
    'raw_echo' => '/\becho\s+\$[A-Za-z_]/',
    'direct_superglobal' => '/\$_(GET|POST|COOKIE|FILES|SERVER)\b/',
    'hardcoded_secret' => '/(password|passwd|secret|api[_-]?key|token)\s*=\s*[\'"][^\'"]{8,}[\'"]/i',
];

$rows = [];
$totals = ['files' => 0, 'lines' => 0, 'bytes' => 0, 'functions' => 0, 'high' => 0, 'medium' => 0];
foreach ($files as $path) {
    $code = (string) file_get_contents($path);
    $rel = ltrim(str_replace($root, '', $path), '/\\');
    $tokens = token_get_all($code);
    $depth = 0; $pending = null; $funcs = []; $maxFunc = 0; $maxName = ''; $maxLine = 0; $functionCount = 0;
    $count = count($tokens);
    for ($i = 0; $i < $count; $i++) {
        $t = $tokens[$i];
        if (is_array($t)) {
            if ($t[0] === T_FUNCTION) { $pending = ['name' => '', 'line' => (int) $t[2]]; }
            if ($pending !== null && $pending['name'] === '' && $t[0] === T_STRING) { $pending['name'] = (string) $t[1]; }
        } elseif ($t === '{') {
            $depth++;
            if ($pending !== null) { $pending['depth'] = $depth; $pending['start'] = (int) $pending['line']; $funcs[] = $pending; $functionCount++; $pending = null; }
        } elseif ($t === '}') {
            if ($funcs !== [] && (int) end($funcs)['depth'] === $depth) {
                $fn = array_pop($funcs);
                $line = 0;
                if (is_array(end($tokens))) { $line = (int) end($tokens)[2]; }
                // token line at close brace: scan back to nearest token with line
                for ($j = $i; $j >= 0; $j--) { if (is_array($tokens[$j]) && isset($tokens[$j][2])) { $line = (int) $tokens[$j][2]; break; } }
                $len = max(1, $line - (int) $fn['start'] + 1);
                if ($len > $maxFunc) { $maxFunc = $len; $maxName = (string) $fn['name']; $maxLine = (int) $fn['start']; }
            }
            $depth--;
        }
    }
    $hits = [];
    foreach ($patterns as $name => $re) {
        $n = preg_match_all($re, $code);
        if ($n > 0) { $hits[$name] = $n; }
    }
    $high = 0;
    foreach (['eval', 'shell', 'unserialize', 'variable_include', 'header_injection', 'sql_interpolation', 'hardcoded_secret'] as $k) { $high += $hits[$k] ?? 0; }
    $medium = 0;
    foreach (['extract', 'request_superglobal', 'md5', 'raw_echo', 'direct_superglobal'] as $k) { $medium += $hits[$k] ?? 0; }
    $totals['files']++; $totals['lines'] += substr_count($code, "\n") + 1; $totals['bytes'] += strlen($code);
    $totals['functions'] += $functionCount; $totals['high'] += $high; $totals['medium'] += $medium;
    $rows[] = ['file' => $rel, 'lines' => substr_count($code, "\n") + 1, 'bytes' => strlen($code), 'max_function_lines' => $maxFunc, 'max_function' => $maxName, 'max_function_line' => $maxLine, 'high' => $high, 'medium' => $medium, 'hits' => $hits];
}

usort($rows, static fn(array $a, array $b): int => ($b['high'] <=> $a['high']) ?: ($b['medium'] <=> $a['medium']) ?: ($b['max_function_lines'] <=> $a['max_function_lines']) ?: ($b['lines'] <=> $a['lines']));
$outDir = $root . '/storage/audit';
if (!is_dir($outDir)) { mkdir($outDir, 0775, true); }
$report = ['generated_at' => date('c'), 'roots' => $roots, 'totals' => $totals, 'rows' => $rows];
file_put_contents($outDir . '/php-audit.json', json_encode($report, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);

echo 'PHP audit · ' . date('Y-m-d H:i:s') . PHP_EOL;
echo 'files=' . $totals['files'] . ' lines=' . $totals['lines'] . ' functions=' . $totals['functions'] . ' high=' . $totals['high'] . ' medium=' . $totals['medium'] . PHP_EOL;
echo str_repeat('-', 110) . PHP_EOL;
printf("%-58s %7s %5s %5s %6s %6s\n", 'file', 'lines', 'high', 'med', 'maxFn', 'fnLine');
foreach (array_slice($rows, 0, $top) as $r) {
    printf("%-58s %7d %5d %5d %6d %6d\n", mb_strimwidth($r['file'], 0, 57, '…'), $r['lines'], $r['high'], $r['medium'], $r['max_function_lines'], $r['max_function_line']);
}
echo 'report: storage/audit/php-audit.json' . PHP_EOL;
