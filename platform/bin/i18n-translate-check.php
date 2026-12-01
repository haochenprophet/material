<?php
declare(strict_types=1);

/**
 * 全站多语种机器翻译 · 任务包校验。
 *
 * 校验某个语种的输出是否与任务包一一对应：
 *   - 每行必须是合法 JSON，字段齐全（body: k/t，ui: key/t）；
 *   - 键集合与任务包完全一致（不缺、不多、不重复）；
 *   - 译文非空，且占位符（{n}/{name}/{p} 等）与英文参考一致。
 *
 * 用法：
 *   php bin/i18n-translate-check.php --locale=ja-JP
 *   php bin/i18n-translate-check.php --locale=ja-JP --list   # 列出问题条目
 *
 * 退出码 0 = 通过。翻译 Agent 用它自检，合并脚本也复用它。
 */

if (PHP_SAPI !== 'cli') { http_response_code(403); echo 'CLI only'; exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$argv = $_SERVER['argv'];
$locale = '';
$list = in_array('--list', $argv, true);
foreach ($argv as $i => $arg) {
    if ($arg === '--locale' && isset($argv[$i + 1])) {
        $locale = (string) $argv[$i + 1];
    } elseif (str_starts_with($arg, '--locale=')) {
        $locale = substr($arg, 9);
    }
}
if ($locale === '' || !I18n::isSupported($locale)) {
    fwrite(STDERR, "用法：php bin/i18n-translate-check.php --locale=<code> [--list]\n");
    exit(2);
}

$root = STORAGE_PATH . '/i18n/translate';
$outDir = $root . '/out/' . $locale;
$problems = [];
$stats = ['checked' => 0, 'files' => 0];

/** @return list<array<string,mixed>> */
function read_jsonl(string $file, array $need, array &$problems): array
{
    $rows = [];
    if (!is_file($file)) {
        $problems[] = "缺少文件：{$file}";
        return $rows;
    }
    $lineNo = 0;
    foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        $lineNo++;
        $line = trim($line);
        if ($line === '') { continue; }
        $row = json_decode($line, true);
        if (!is_array($row)) {
            $problems[] = "{$file}:{$lineNo} 不是合法 JSON";
            continue;
        }
        foreach ($need as $field) {
            if (!isset($row[$field]) || !is_string($row[$field])) {
                $problems[] = "{$file}:{$lineNo} 缺少字段 {$field}";
                continue 2;
            }
        }
        $rows[] = $row;
    }
    return $rows;
}

/** @return array<string,int> 占位符集合 */
function placeholders(string $text): array
{
    preg_match_all('/\{[A-Za-z_][A-Za-z0-9_]*\}/', $text, $m);
    $set = [];
    foreach ($m[0] as $ph) { $set[$ph] = ($set[$ph] ?? 0) + 1; }
    ksort($set);
    return $set;
}

// ---------------------------------------------------------------- 正文
$manifest = is_file($root . '/manifest.json') ? json_decode((string) file_get_contents($root . '/manifest.json'), true) : null;
$chunks = is_array($manifest) ? (array) ($manifest['body_chunks'] ?? []) : [];
if ($chunks === []) {
    fwrite(STDERR, "缺少任务包 manifest，请先运行 bin/i18n-translate-prepare.php\n");
    exit(2);
}
foreach ($chunks as $chunk) {
    $name = (string) ($chunk['file'] ?? '');
    if ($name === '') { continue; }
    $srcFile = $root . '/source/' . $name;
    $outFile = $outDir . '/body-' . substr($name, 5);
    $src = read_jsonl($srcFile, ['k', 'en'], $problems);
    $out = read_jsonl($outFile, ['k', 't'], $problems);
    $stats['files']++;
    $byKey = [];
    foreach ($out as $row) {
        $k = (string) $row['k'];
        if (isset($byKey[$k])) { $problems[] = "{$outFile} 重复键：{$k}"; continue; }
        $byKey[$k] = (string) $row['t'];
    }
    foreach ($src as $row) {
        $k = (string) ($row['k'] ?? '');
        $en = (string) ($row['en'] ?? '');
        if ($k === '') { continue; }
        $stats['checked']++;
        if (!isset($byKey[$k])) {
            $problems[] = "{$outFile} 缺少键：{$k}";
            continue;
        }
        $t = $byKey[$k];
        if (trim($t) === '') { $problems[] = "{$outFile} 空译文：{$k}"; continue; }
        if (str_contains($t, "\n") || str_contains($t, "\r")) { $problems[] = "{$outFile} 译文含换行：{$k}"; }
        $phSrc = placeholders($en);
        $phDst = placeholders($t);
        if ($phSrc !== $phDst) {
            $problems[] = "{$outFile} 占位符不一致：" . $k . ' [' . implode(' ', array_keys($phSrc)) . '] => [' . implode(' ', array_keys($phDst)) . ']';
        }
    }
    $extra = array_diff(array_keys($byKey), array_map(static fn ($r) => (string) $r['k'], $src));
    foreach ($extra as $k) { $problems[] = "{$outFile} 多余键：{$k}"; }
}

// ---------------------------------------------------------------- UI
$uiSrcFile = $root . '/source/ui-' . $locale . '.jsonl';
if (is_file($uiSrcFile)) {
    $src = read_jsonl($uiSrcFile, ['key', 'zh', 'en'], $problems);
    $out = read_jsonl($outDir . '/ui.jsonl', ['key', 't'], $problems);
    $byKey = [];
    foreach ($out as $row) {
        $k = (string) $row['key'];
        if (isset($byKey[$k])) { $problems[] = "ui.jsonl 重复键：{$k}"; continue; }
        $byKey[$k] = (string) $row['t'];
    }
    foreach ($src as $row) {
        $k = (string) ($row['key'] ?? '');
        $stats['checked']++;
        if (!isset($byKey[$k])) { $problems[] = "ui.jsonl 缺少键：{$k}"; continue; }
        $t = $byKey[$k];
        if (trim($t) === '') { $problems[] = "ui.jsonl 空译文：{$k}"; continue; }
        $phSrc = placeholders((string) ($row['en'] ?? ''));
        $phDst = placeholders($t);
        if ($phSrc !== $phDst) {
            $problems[] = "ui.jsonl 占位符不一致：{$k}";
        }
    }
}

echo "语言：{$locale} · 文件：" . $stats['files'] . " · 条目：" . $stats['checked'] . PHP_EOL;
if ($problems === []) {
    echo 'PASS：任务包与译文一一对应，占位符一致' . PHP_EOL;
    exit(0);
}
echo 'FAIL：' . count($problems) . ' 项问题' . PHP_EOL;
foreach (array_slice($problems, 0, $list ? 200 : 10) as $p) { echo '  - ' . $p . PHP_EOL; }
if (!$list && count($problems) > 10) { echo '  …（加 --list 查看全部）' . PHP_EOL; }
exit(1);
