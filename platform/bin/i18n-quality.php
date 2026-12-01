<?php
declare(strict_types=1);

/**
 * 翻译质量审计。
 *
 * 只看可判定的错误，不靠感觉：
 *   1. 译文仍含中文（语言母语名白名单除外）
 *   2. 键与值完全相同（漏翻）
 *   3. 首尾空格异常（长度 ≥4 的条目；单字粘合词按设计带空格）
 *   4. 连续空格
 *   5. 长键配极短值（错位/截断）
 *   6. 同一译文被 ≥4 个不同键复用
 *   7. 术语一致性（同一中文概念出现多种英文写法）
 *
 * 用法：
 *   php bin/i18n-quality.php           # 汇总
 *   php bin/i18n-quality.php --list    # 列出问题条目
 *   php bin/i18n-quality.php --lang=en-US
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo 'CLI only';
    exit(1);
}

require dirname(__DIR__) . '/app/bootstrap.php';

$args = array_slice($_SERVER['argv'], 1);
$list = in_array('--list', $args, true);
$lang = '';
foreach ($args as $a) {
    if (str_starts_with($a, '--lang=')) {
        $lang = substr($a, 7);
    }
}
$lang = $lang !== '' ? $lang : (string) I18n::config()['fallback'];

$dict = I18n::loadPhrases($lang);
if ($dict === []) {
    fwrite(STDERR, "no phrases for {$lang}\n");
    exit(2);
}

/** 语言母语名：这些译文必须保持原语言 */
$endonyms = [];
foreach (I18n::locales() as $meta) {
    $endonyms[(string) $meta['native']] = true;
}

/** 以这些字开头/结尾的中文，是要拼进句子的粘合片段，允许带空格 */
$glueEdge = ['后', '与', '到', '在', '的', '时', '内', '为', '以', '即', '并', '或', '及', '和', '再', '会', '由', '从', '每', '把'];

$issues = [];

foreach ($dict as $zh => $en) {
    $zh = (string) $zh;
    $en = (string) $en;
    if ($en === '' || isset($endonyms[$en])) {
        continue;
    }
    $id = "'{$zh}' => '{$en}'";

    if (preg_match('/[\x{4e00}-\x{9fff}]/u', $en) === 1) {
        $issues['chinese'][] = $id;
    }
    // 纯 ASCII 键（API Token / BOM / RFQ 等专有名词）允许与译文相同。
    if ($zh === $en && preg_match('/[\x{4e00}-\x{9fff}]/u', $zh) === 1) {
        $issues['identity'][] = $id;
    }
    if (str_contains($en, '  ')) {
        $issues['dblspace'][] = $id;
    }

    $zhLen = mb_strlen($zh, 'UTF-8');
    $enLen = mb_strlen($en, 'UTF-8');
    if ($zhLen >= 8 && $enLen <= 4) {
        $issues['short'][] = $id;
    }

    $first = mb_substr($zh, 0, 1, 'UTF-8');
    $last = mb_substr($zh, -1, 1, 'UTF-8');
    $isGlue = in_array($first, $glueEdge, true) || in_array($last, $glueEdge, true) || $zhLen <= 3;
    if (!$isGlue) {
        $kLead = strlen($zh) - strlen(ltrim($zh, ' '));
        $vLead = strlen($en) - strlen(ltrim($en, ' '));
        $kTrail = strlen($zh) - strlen(rtrim($zh, ' '));
        $vTrail = strlen($en) - strlen(rtrim($en, ' '));
        if (($vLead > 0) !== ($kLead > 0) || ($vTrail > 0) !== ($kTrail > 0)) {
            $issues['space'][] = $id;
        }
    }
}

// 同值多键
$byValue = [];
foreach ($dict as $zh => $en) {
    if (isset($endonyms[(string) $en])) {
        continue;
    }
    $byValue[(string) $en][] = (string) $zh;
}
foreach ($byValue as $en => $keys) {
    if (count($keys) >= 4) {
        $issues['reuse'][] = trim($en) . '  ← ' . implode(' / ', array_slice($keys, 0, 6)) . (count($keys) > 6 ? ' …' : '');
    }
}

// 术语一致性（只查未定稿的通用术语）
$glossary = [
    '询价' => ['rfq', 'inquiry', 'enquiry'],
    '佣金' => ['commission'],
    '授标' => ['award'],
    '物料' => ['material', 'part'],
    '账期' => ['payment terms', 'credit terms'],
    '履约' => ['fulfillment', 'fulfilment'],
    '质检' => ['qc', 'quality check', 'inspection'],
];
foreach ($dict as $zh => $en) {
    $zh = (string) $zh;
    $lower = mb_strtolower((string) $en);
        // "part number / part no." 是「料号」的固定译法，不属于「物料」术语混用。
        $scoped = preg_replace('/part\s*(?:number|no\.?|#)/u', ' ', $lower) ?? $lower;
        // 表名/字段名（sc_inspection 等）不是术语用词，先剔除再查。
        $scoped = preg_replace('/\b[a-z][a-z0-9]*(?:_[a-z0-9]+)+\b/u', ' ', $scoped) ?? $scoped;
    foreach ($glossary as $cnTerm => $allowed) {
        if (!str_contains($zh, $cnTerm)) {
            continue;
        }
        foreach ($allowed as $idx => $variant) {
            if ($idx === 0 || !str_contains($scoped, $variant)) {
                continue;
            }
            $issues['glossary'][] = "{$cnTerm} 用了 '{$variant}'（首选 '{$allowed[0]}'）：{$zh} => {$en}";
        }
    }
}

$labels = [    'chinese'  => '译文仍含中文',
    'identity' => '键值相同（漏翻）',
    'dblspace' => '连续空格',
    'short'    => '长键配极短值',
    'space'    => '首尾空格不一致',
    'reuse'    => '同值多键（≥4）',
    'glossary' => '术语不一致',
];

echo "语言: {$lang}   词条: " . count($dict) . "\n";
echo str_repeat('-', 64) . "\n";
$total = 0;
foreach ($labels as $k => $label) {
    $n = isset($issues[$k]) ? count($issues[$k]) : 0;
    if (!in_array($k, ['reuse', 'space'], true)) {
        $total += $n;
    }
    printf("%-18s %4d\n", $label, $n);
    if ($list && $n > 0) {
        foreach (array_slice($issues[$k], 0, 40) as $row) {
            echo '    ', $row, "\n";
        }
        if ($n > 40) {
            echo '    … 其余 ' . ($n - 40) . " 条\n";
        }
    }
}
echo str_repeat('-', 64) . "\n";
echo "阻断项合计（不含同值多键/粘合空格）: {$total}\n";
// 各语种 UI 词典完整度（缺键会静默回退英文，属于"混合语言"体验，需可见）
$master = I18n::loadPhrases('');
$uiMaster = [];
foreach (I18n::codes() as $code) {
    $uiMaster[$code] = array_keys(I18n::uiDict($code));
}
$baseKeys = $uiMaster[(string) I18n::config()['default']] ?? [];
if ($baseKeys !== []) {
    echo "\nUI 词典完整度（以源语言 " . count($baseKeys) . " 键为基准）\n";
    echo str_repeat('-', 64) . "\n";
    foreach ($uiMaster as $code => $keys) {
        $missing = count($baseKeys) - count(array_intersect($baseKeys, $keys));
        printf("%-8s %4d 键  缺 %3d  %s\n", $code, count($keys), $missing, $missing > 0 ? '← 回退英文' : '');
    }
}
exit($total === 0 ? 0 : 1);
