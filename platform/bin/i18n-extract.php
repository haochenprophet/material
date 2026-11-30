<?php
declare(strict_types=1);

/**
 * 正文文案抽取器。
 *
 * 扫描 views/ framework/ 下的 PHP 文件，把"会原样进入 HTML 的中文字面量"抽成
 * 可翻译的短语目录（catalog），供正文翻译层与人工翻译共同使用。
 *
 * 用法（在 platform/ 目录下）：
 *   php bin/i18n-extract.php                 # 统计 + 覆盖率
 *   php bin/i18n-extract.php --csv out.csv   # 导出待翻译工作表（中文原文 + 出现次数 + 文件）
 *   php bin/i18n-extract.php --top 50        # 只看最高频的 50 条
 *   php bin/i18n-extract.php --lang en-US    # 附带某语种已翻译覆盖率
 *
 * 判定规则（宁可漏，不可错）：
 *   - 只看单/双引号字符串字面量中出现的中文；
 *   - 含 $ 插值的双引号串跳过（运行时拼接，strtr 无法匹配，需要改成 t() 调用）；
 *   - SQL / 正则 / 类名 / 文件路径 / 日志格式跳过（不能翻译，翻了会坏）；
 *   - 统一 trim + 折叠空白，去掉首尾标点，作为短语 key。
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo 'CLI only';
    exit(1);
}

require dirname(__DIR__) . '/app/bootstrap.php';

$argv = $_SERVER['argv'];
$opts = array_slice($argv, 1);
$has = static fn (string $f): bool => in_array($f, $opts, true);
$val = static function (string $f) use ($opts): ?string {
    $i = array_search($f, $opts, true);
    return ($i !== false && isset($opts[$i + 1])) ? $opts[$i + 1] : null;
};

$roots = [VIEW_PATH, FRAMEWORK_PATH];
$skipFiles = ['I18n.php', 'i18n-helpers.php', 'PhraseTranslator.php', 'GeoIp.php'];

// SQL / 路径 / 日志 / 正则等"不能翻译"的特征
$rejectPatterns = [
    '/\b(SELECT|INSERT|UPDATE|DELETE|CREATE|ALTER|DROP|TRUNCATE|JOIN|WHERE|VALUES|GROUP BY|ORDER BY)\b/i',
    '/^\s*[\/\\\\]/',                     // 以 / 或 \ 开头：路径
    '/\.(php|css|js|json|png|jpg|svg|ico|md|sql|log)\b/i',
    '/^[a-z0-9_.:\-]+$/i',                // 纯 ASCII 标识符
    '/[{}<>|^~`]/',                       // 模板/正则痕迹
];

/** @return array<int,string> */
function scan_files(array $roots, array $skipFiles): array
{
    $out = [];
    foreach ($roots as $root) {
        if (!is_dir($root)) {
            continue;
        }
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            if (in_array($file->getFilename(), $skipFiles, true)) {
                continue;
            }
            $out[] = $file->getPathname();
        }
    }
    sort($out);
    return $out;
}

/**
 * 抽取一个文件里的候选中文字面量。
 *
 * @return array<int,array{phrase:string,file:string,dynamic:bool}>
 */
function extract_literals(string $code, string $file): array
{
    $rows = [];
    $len = strlen($code);
    $i = 0;
    while ($i < $len) {
        $ch = $code[$i];
        if ($ch !== "'" && $ch !== '"') {
            $i++;
            continue;
        }
        $quote = $ch;
        $j = $i + 1;
        $buf = '';
        $closed = false;
        while ($j < $len) {
            $c = $code[$j];
            if ($c === '\\' && $j + 1 < $len) {
                $buf .= $code[$j + 1];
                $j += 2;
                continue;
            }
            if ($c === $quote) {
                $closed = true;
                break;
            }
            $buf .= $c;
            $j++;
        }
        $i = $closed ? $j + 1 : $len;
        if (!$closed || preg_match('/[\x{4e00}-\x{9fff}]/u', $buf) !== 1) {
            continue;
        }
        $dynamic = ($quote === '"' && str_contains($buf, '$'));
        $rows[] = ['raw' => $buf, 'file' => $file, 'dynamic' => $dynamic];
    }
    return $rows;
}

/**
 * 把一段字面量切成可翻译短语：以"中文连续段"为核心，允许携带紧邻的
 * 数字/字母/百分号/常见标点（如 "BOM 配单"、"T+1 结算"、"24 小时"）。
 *
 * @return array<int,string>
 */
function split_phrases(string $raw): array
{
    $out = [];
    $re = '/[\x{4e00}-\x{9fff}][\x{4e00}-\x{9fff}0-9A-Za-z%＋+．.\-—·、，。：；！？（）《》\x{201C}\x{201D}\x{2018}\x{2019}\s]*/u';
    if (preg_match_all($re, $raw, $m) !== false) {
        foreach ($m[0] as $piece) {
            $p = trim($piece);
            // 去掉首尾的空白与纯标点
            $p = preg_replace('/^[\s、，。：；·]+|[\s、，。：；·]+$/u', '', $p) ?? $p;
            $p = preg_replace('/\s+/u', ' ', $p) ?? $p;
            if ($p === '' || mb_strlen($p, 'UTF-8') < 2) {
                continue;
            }
            $out[] = $p;
        }
    }
    return $out;
}

$files = scan_files($roots, $skipFiles);
$counts = [];       // phrase => occurrences
$where = [];        // phrase => [file]
$dynamicHits = [];  // 含插值、需要改 t() 的片段

foreach ($files as $file) {
    $code = (string) file_get_contents($file);
    foreach (extract_literals($code, $file) as $row) {
        $rel = str_replace(PLATFORM_PATH . DIRECTORY_SEPARATOR, '', $row['file']);
        if ($row['dynamic']) {
            foreach (split_phrases($row['raw']) as $p) {
                $dynamicHits[$rel][] = $p;
            }
            continue;
        }
        foreach (split_phrases($row['raw']) as $p) {
            if (!isset($counts[$p])) {
                $counts[$p] = 0;
                $where[$p] = [];
            }
            $counts[$p]++;
            if (count($where[$p]) < 3) {
                $where[$p][] = $rel;
            }
        }
    }
}

// 过滤"不能翻译"的短语
$clean = [];
foreach ($counts as $phrase => $n) {
    $bad = false;
    foreach ($rejectPatterns as $re) {
        if (preg_match($re, $phrase) === 1) {
            $bad = true;
            break;
        }
    }
    if (!$bad) {
        $clean[$phrase] = $n;
    }
}
arsort($clean);

$top = (int) ($val('--top') ?? 0);
if ($top > 0) {
    $clean = array_slice($clean, 0, $top, true);
}

$totalChars = 0;
foreach ($clean as $p => $n) {
    $totalChars += mb_strlen($p, 'UTF-8');
}

// 已翻译覆盖率（若指定语种）
$lang = $val('--lang');
$translated = 0;
$missing = [];
if ($lang !== null) {
    $dict = I18n::loadPhrases($lang);
    foreach ($clean as $p => $n) {
        if (isset($dict[$p]) && $dict[$p] !== '') {
            $translated++;
        } elseif (count($missing) < 40) {
            $missing[] = $p;
        }
    }
}

$csv = $val('--csv');
if ($csv !== null) {
    $fh = fopen($csv, 'wb');
    if ($fh === false) {
        fwrite(STDERR, "cannot write {$csv}\n");
        exit(1);
    }
    fputcsv($fh, ['phrase', 'occurrences', 'files', 'en-US'], ',', '"', '');
    $en = I18n::loadPhrases('en-US');
    foreach ($clean as $p => $n) {
        fputcsv($fh, [$p, $n, implode(' | ', $where[$p] ?? []), $en[$p] ?? ''], ',', '"', '');
    }
    fclose($fh);
    echo "worksheet: {$csv}\n";
}

printf("扫描文件        : %d\n", count($files));
printf("不同短语        : %d（含中文 %d 字符）\n", count($clean), $totalChars);
printf("出现总次数      : %d\n", array_sum($clean));
printf("含变量需改 t()  : %d 个文件\n", count($dynamicHits));
if ($lang !== null) {
    printf("已翻译(%s)   : %d / %d（%.1f%%）\n", $lang, $translated, count($clean), count($clean) ? $translated * 100 / count($clean) : 0);
    if ($missing !== []) {
        echo "未翻译示例: " . implode(' / ', $missing) . "\n";
    }
}
echo "\n短语清单:\n";
$limit = $top > 0 ? min($top, 2000) : 20;
$i = 0;
foreach ($clean as $p => $n) {
    if (++$i > $limit) {
        break;
    }
    printf("  %4d  %s\n", $n, $p);
}
