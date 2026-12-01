<?php
declare(strict_types=1);

/**
 * 全站多语种机器翻译 · 任务包生成。
 *
 * 背景：正文短语目前只有 en-US 词典；其它语种按设计回退英文，所以切到日语等
 * 语言时正文仍是英文。本脚本把「待翻译正文 + 缺失 UI 键」拆成小批 JSONL 任务包，
 * 交给翻译引擎/子 Agent 并行翻译，结果由 i18n-translate-merge.php 合并。
 *
 * 用法（platform/ 目录下）：
 *   php bin/i18n-translate-prepare.php [--chunk=150]
 *
 * 产物（storage/ 已 gitignore）：
 *   storage/i18n/translate/source/body-XX.jsonl     {"k": 中文, "en": 英文参考}
 *   storage/i18n/translate/source/ui-<locale>.jsonl {"key": 键, "zh": 中文, "en": 英文}
 *   storage/i18n/translate/manifest.json
 * 约定输出：
 *   storage/i18n/translate/out/<locale>/body-XX.jsonl {"k": 中文, "t": 译文}
 *   storage/i18n/translate/out/<locale>/ui.jsonl      {"key": 键, "t": 译文}
 */

if (PHP_SAPI !== 'cli') { http_response_code(403); echo 'CLI only'; exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$chunkSize = 150;
foreach ($_SERVER['argv'] as $i => $arg) {
    if ($arg === '--chunk' && isset($_SERVER['argv'][$i + 1])) {
        $chunkSize = max(50, (int) $_SERVER['argv'][$i + 1]);
    } elseif (str_starts_with($arg, '--chunk=')) {
        $chunkSize = max(50, (int) substr($arg, 8));
    }
}

$root = STORAGE_PATH . '/i18n/translate';
$srcDir = $root . '/source';
if (!is_dir($srcDir) && !mkdir($srcDir, 0777, true) && !is_dir($srcDir)) {
    fwrite(STDERR, "无法创建目录：{$srcDir}\n");
    exit(2);
}

// ---------------------------------------------------------------- 正文短语任务
$dict = I18n::loadPhrases('en-US');
$keys = array_keys($dict);
sort($keys, SORT_STRING);
$chunks = array_chunk($keys, $chunkSize);
$bodyIndex = [];
foreach ($chunks as $i => $chunk) {
    $name = sprintf('body-%02d.jsonl', $i + 1);
    $fh = fopen($srcDir . '/' . $name, 'wb');
    if ($fh === false) { fwrite(STDERR, "无法写入 {$name}\n"); exit(2); }
    foreach ($chunk as $k) {
        fwrite($fh, json_encode(['k' => (string) $k, 'en' => (string) $dict[$k]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
    }
    fclose($fh);
    $bodyIndex[] = ['file' => $name, 'count' => count($chunk)];
}

// ---------------------------------------------------------------- UI 缺键任务
$zh = I18n::uiDict('zh-CN');
$en = I18n::uiDict('en-US');
$uiIndex = [];
foreach (I18n::codes() as $code) {
    if ($code === 'zh-CN') { continue; }
    $cur = I18n::uiDict($code);
    $missing = array_values(array_diff(array_keys($zh), array_keys($cur)));
    sort($missing, SORT_STRING);
    $name = 'ui-' . $code . '.jsonl';
    $fh = fopen($srcDir . '/' . $name, 'wb');
    if ($fh === false) { fwrite(STDERR, "无法写入 {$name}\n"); exit(2); }
    foreach ($missing as $key) {
        fwrite($fh, json_encode([
            'key' => (string) $key,
            'zh' => (string) $zh[$key],
            'en' => (string) ($en[$key] ?? $zh[$key]),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
    }
    fclose($fh);
    $uiIndex[$code] = ['file' => $name, 'count' => count($missing)];
}

$manifest = [
    'created_at' => date('c'),
    'chunk_size' => $chunkSize,
    'body_keys' => count($keys),
    'body_chunks' => $bodyIndex,
    'ui' => $uiIndex,
];
file_put_contents($root . '/manifest.json', json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);

printf("正文短语：%d 条 → %d 个任务包（每包 ≤%d）\n", count($keys), count($chunks), $chunkSize);
foreach ($uiIndex as $code => $meta) {
    printf("UI 缺键：%-6s %3d 条\n", $code, $meta['count']);
}
echo "任务包目录：" . $srcDir . PHP_EOL;
