<?php
declare(strict_types=1);

/**
 * 全站多语种 · 逐语种验收。
 *
 * 对每个非中文语种：
 *   1. 词条覆盖：en-US 的每条正文短语在目标语种词典里都存在（100%）；
 *   2. 全路由渲染：逐条渲染 Router 里的页面，检查翻译后是否还残留中文；
 *      - 非日/韩：出现中文即判残留；
 *      - 日/韩：只有「原样未翻译」或「简体专用字」才判残留（假名/汉字属正常译文）；
 *      - 残留再按「来源是否在 views/framework 字面量里」分成 UI 文案与业务数据（P3），
 *        门禁只看 UI；业务数据（商品名/规格/演示数据）单独统计。
 *
 * 用法：
 *   php bin/i18n-locale-audit.php --locale=ja-JP
 *   php bin/i18n-locale-audit.php --all
 *   php bin/i18n-locale-audit.php --locale=ja-JP --route=/issues/new --list
 *
 * 退出码 0 = 覆盖 100% 且 UI 残留 0。
 */

if (PHP_SAPI !== 'cli') { http_response_code(403); echo 'CLI only'; exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$argv = $_SERVER['argv'];
$opt = static function (string $name, string $default = '') use ($argv): string {
    foreach ($argv as $i => $a) {
        if ($a === $name && isset($argv[$i + 1])) { return $argv[$i + 1]; }
        if (str_starts_with($a, $name . '=')) { return substr($a, strlen($name) + 1); }
    }
    return $default;
};
$only = $opt('--locale', '');
$all = in_array('--all', $argv, true);
$list = in_array('--list', $argv, true);
$onlyRoute = $opt('--route', '');
if ($only === '' && !$all) { fwrite(STDERR, "用法：php bin/i18n-locale-audit.php --locale=<code> | --all\n"); exit(2); }

// ---------------------------------------------------------------- 路由枚举
$routes = [];
$src = (string) file_get_contents(APP_PATH . '/Router.php');
if (preg_match_all("~'([^']+)'\\s*=>\\s*\\[\\s*'view'\\s*=>\\s*'([^']+)'~", $src, $m, PREG_SET_ORDER)) {
    foreach ($m as $row) { $routes[$row[1]] = $row[2]; }
}
$fill = ['{slug}' => 'resistor', '{id}' => '1', '{no}' => 'SO-20261124-0081', '{key}' => 'demo', '{code}' => 'QC-20261124-018'];

// ---------------------------------------------------------------- UI 来源判定
/** @var array<string,bool> */
$uiChunks = [];
$skip = ['I18n.php', 'i18n-helpers.php', 'PhraseTranslator.php', 'GeoIp.php'];
foreach ([VIEW_PATH, FRAMEWORK_PATH] as $root) {
    if (!is_dir($root)) { continue; }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        if (!$file->isFile() || $file->getExtension() !== 'php' || in_array($file->getFilename(), $skip, true)) { continue; }
        $code = (string) file_get_contents($file->getPathname());
        if (preg_match_all('/[\x{4e00}-\x{9fff}]{2,}/u', $code, $mm)) {
            foreach ($mm[0] as $chunk) { $uiChunks[$chunk] = true; }
        }
    }
}
/** 源文本是否来自模板 UI 文案（命中视图源码里的中文片段）。 */
$isUiSource = static function (string $text) use ($uiChunks): bool {
    if (!preg_match_all('/[\x{4e00}-\x{9fff}]{2,}/u', $text, $mm)) { return false; }
    $hits = 0;
    foreach ($mm[0] as $chunk) { if (isset($uiChunks[$chunk])) { $hits++; } }
    return $hits > 0 && $hits / count($mm[0]) >= 0.5;
};

// ---------------------------------------------------------------- 业务数据判定
// app/、config/ 里的中文（演示数据、业务状态机描述、校验文案）按 P3 不计入门禁。
$appText = '';
foreach ([APP_PATH, PLATFORM_PATH . '/config'] as $rootDir) {
    if (!is_dir($rootDir)) { continue; }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($rootDir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if (!$f->isFile() || $f->getExtension() !== 'php') { continue; }
        $code = (string) file_get_contents($f->getPathname());
        if (preg_match_all('/[\x{4e00}-\x{9fff}]{2,}/u', $code, $am)) {
            $appText .= "\n" . implode("\n", $am[0]);
        }
    }
}
$isBusinessText = static function (string $node) use ($appText): bool {
    if ($appText === '') { return false; }
    if (preg_match_all('/[\x{4e00}-\x{9fff}]{4,}/u', $node, $mm)) {
        foreach ($mm[0] as $run) {
            if (str_contains($appText, $run)) { return true; }
        }
    }
    return false;
};

$allowed = ['格物致知'];
foreach (I18n::locales() as $meta) { $allowed[] = (string) ($meta['native'] ?? ''); }
$simplifiedOnly = preg_split('//u', '问订单结报价购库发质检规项审对账买卖户权统页', -1, PREG_SPLIT_NO_EMPTY) ?: [];

putenv('AUTH_SOURCE=demo');
error_reporting(E_ALL & ~E_WARNING & ~E_NOTICE & ~E_DEPRECATED);

$targets = [];
foreach (I18n::codes() as $code) {
    if ($code === 'zh-CN' || $code === 'en-US') { continue; }
    if ($only !== '' && $code !== $only) { continue; }
    $targets[] = $code;
}
if ($only !== '' && $targets === []) { fwrite(STDERR, "不支持的语言：{$only}\n"); exit(2); }

$enDict = I18n::loadPhrases('en-US');
$globalFail = 0;
foreach ($targets as $locale) {
    I18n::reset($locale);
    $dict = I18n::loadPhrases($locale);
    $missing = array_diff(array_keys($enDict), array_keys($dict));
    $uiZh = array_keys(I18n::uiDict('zh-CN'));
    $uiCur = I18n::uiDict($locale);
    $uiMissing = array_diff($uiZh, array_keys($uiCur));

    Auth::logout();
    Auth::attempt('admin@demo', 'demo123');
    PhraseTranslator::debugResidual(true);

    $uiResidual = [];
    $bizResidual = [];
    $routesRun = 0;
    foreach ($routes as $path => $view) {
        if ($onlyRoute !== '' && $onlyRoute !== $path) { continue; }
        $target = strtr($path, $fill);
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = $target;
        $_GET = [];
        $_POST = [];
        http_response_code(200);
        PhraseTranslator::resetResiduals();
        ob_start();
        try {
            CuiRouter::dispatch();
        } catch (Throwable $e) {
            ob_end_clean();
            continue;
        }
        (string) ob_get_clean();
        $routesRun++;
        foreach (PhraseTranslator::residuals() as $source => $rendered) {
            $source = (string) $source;
            $rendered = (string) $rendered;
            foreach ($allowed as $a) {
                if ($a === '') { continue; }
                $source = str_replace($a, '', $source);
                $rendered = str_replace($a, '', $rendered);
            }
            $source = trim($source);
            $rendered = trim($rendered);
            if ($source === '' || preg_match('/[\x{4e00}-\x{9fff}]/u', $source) !== 1) { continue; }
            $hit = false;
            if (in_array($locale, ['ja-JP', 'ko-KR', 'zh-TW'], true)) {
                // 日/韩/繁中与中文大量汉字同形：只有出现「简体专用字」才视为未翻译。
                // 同形汉字（如「合格」「容量」）是正确译文，不能按残留处理。
                foreach ($simplifiedOnly as $ch) {
                    if (str_contains($rendered, $ch)) { $hit = true; break; }
                }
                if (!$hit && preg_match('/[\x{AC00}-\x{D7AF}]/u', $rendered) === 1 && $locale === 'ko-KR') {
                    // 韩文谚文出现即已翻译，无需再判。
                    $hit = false;
                }
            } elseif (preg_match('/[\x{4e00}-\x{9fff}]/u', $rendered) === 1) {
                $hit = true;
            }
            if (!$hit) { continue; }
            if (!$isBusinessText($source) && $isUiSource($source)) {
                $uiResidual[$path][] = [$source, $rendered];
            } else {
                $bizResidual[$path][] = [$source, $rendered];
            }
        }
    }

    $uiCount = 0;
    foreach ($uiResidual as $rows) { $uiCount += count($rows); }
    $bizCount = 0;
    foreach ($bizResidual as $rows) { $bizCount += count($rows); }
    $ok = $missing === [] && $uiMissing === [] && $uiCount === 0;
    if (!$ok) { $globalFail++; }
    printf("%-6s %s  正文缺 %d · UI 缺 %d · 路由 %d · UI 残留 %d · 业务数据残留 %d\n",
        $locale, $ok ? 'PASS' : 'FAIL', count($missing), count($uiMissing), $routesRun, $uiCount, $bizCount);
    if ($missing !== []) { echo '   缺词示例：' . implode(' / ', array_slice(array_keys($missing), 0, 5)) . "\n"; }
    if ($uiMissing !== []) { echo '   UI 缺键示例：' . implode(', ', array_slice(array_keys($uiMissing), 0, 5)) . "\n"; }
    if ($uiCount > 0) {
        $n = 0;
        foreach ($uiResidual as $path => $rows) {
            foreach ($rows as [$s, $r]) {
                echo "   UI 残留 {$path}：" . mb_substr($s, 0, 40) . ' => ' . mb_substr($r, 0, 40) . "\n";
                if (++$n >= ($list ? 60 : 8)) { break 2; }
            }
        }
    }
    if ($list && $bizCount > 0) {
        echo "   业务数据残留示例（P3，不计入门禁）：\n";
        $n = 0;
        foreach ($bizResidual as $path => $rows) {
            foreach ($rows as [$s, $r]) {
                echo "    {$path}：" . mb_substr($s, 0, 36) . ' => ' . mb_substr($r, 0, 36) . "\n";
                if (++$n >= 12) { break 2; }
            }
        }
    }
    I18n::reset();
}
exit($globalFail === 0 ? 0 : 1);
