<?php
declare(strict_types=1);

/**
 * UI 中文残留门禁（CLI，无需起 HTTP 服务）。
 *
 * 与 bin/i18n-coverage.php 的区别：
 *   - coverage 统计"英文页里所有中文"，包含业务/演示数据（P3），无法当作 UI 门禁；
 *   - 本工具用 PhraseTranslator 的调试残留（翻译后仍含中文的文本节点）作为口径，
 *     并用 views/framework 字面量做"来源判定"：残留中文片段能在模板源码里找到 → UI 文案；
 *     找不到 → 业务数据（商品名/公司名/演示数据，按 P3 不翻译）。
 *
 * 用法：
 *   php bin/i18n-residual.php                  # 汇总 + UI 残留清单（退出码 1 = 仍有残留）
 *   php bin/i18n-residual.php --business       # 附带业务数据残留（只展示，不计入退出码）
 *   php bin/i18n-residual.php --json=out.json  # 导出机器可读清单
 *   php bin/i18n-residual.php --route=/demands # 只看一条路由
 *
 * 依赖：AUTH_SOURCE=demo 的演示账号（与 bin/verify.php 相同），不写数据库。
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo 'CLI only';
    exit(1);
}

require dirname(__DIR__) . '/app/bootstrap.php';

$argv = $_SERVER['argv'];
$opt = static function (string $name, string $default = '') use ($argv): string {
    foreach ($argv as $i => $a) {
        if ($a === $name && isset($argv[$i + 1])) {
            return $argv[$i + 1];
        }
        if (str_starts_with($a, $name . '=')) {
            return substr($a, strlen($name) + 1);
        }
    }
    return $default;
};
$showBusiness = in_array('--business', $argv, true);
$jsonOut = $opt('--json', '');
$onlyRoute = $opt('--route', '');
$lang = $opt('--lang', (string) I18n::config()['fallback']);

// ---------------------------------------------------------------- 路由枚举
$routes = [];
$src = (string) file_get_contents(APP_PATH . '/Router.php');
if (preg_match_all("~'([^']+)'\\s*=>\\s*\\[\\s*'view'\\s*=>\\s*'([^']+)'~", $src, $m, PREG_SET_ORDER)) {
    foreach ($m as $row) {
        $routes[$row[1]] = $row[2];
    }
}
if ($routes === []) {
    fwrite(STDERR, "未能从 Router.php 解析路由\n");
    exit(2);
}
$fill = ['{slug}' => 'resistor', '{id}' => '1', '{no}' => 'SO-20261124-0081', '{key}' => 'demo', '{code}' => 'QC-20261124-018'];

// ---------------------------------------------------------------- UI 来源判定
/** @return array<string,bool> */
$uiChunks = [];
$uiNodes = [];
$skip = ['I18n.php', 'i18n-helpers.php', 'PhraseTranslator.php', 'GeoIp.php'];
foreach ([VIEW_PATH, FRAMEWORK_PATH] as $root) {
    if (!is_dir($root)) {
        continue;
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        if (!$file->isFile() || $file->getExtension() !== 'php' || in_array($file->getFilename(), $skip, true)) {
            continue;
        }
        $code = (string) file_get_contents($file->getPathname());
        if (preg_match_all('/[\x{4e00}-\x{9fff}]{2,}/u', $code, $mm)) {
            foreach ($mm[0] as $chunk) {
                $uiChunks[$chunk] = true;
            }
            // 完整文本节点：用于精确判定（标签切分 + 空白归一）
            foreach (preg_split('~(<[^>]+>)~u', $code, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [] as $segIndex => $part) {
                if ($segIndex % 2 === 1) {
                    continue;
                }
                $nodeText = trim(preg_replace('/\s+/u', ' ', html_entity_decode($part, ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? $part);
                if ($nodeText !== '' && mb_strlen($nodeText, 'UTF-8') <= 200) {
                    $uiNodes[$nodeText] = true;
                }
            }
        }
    }
}

// ---------------------------------------------------------------- 业务数据判定
// app/ 与 config/ 里的中文（演示数据、业务状态机描述、校验文案）属"内容/数据"，
// 不是模板 UI 文案；命中则归入 P3，不计入门禁。
$appText = '';
foreach ([APP_PATH, PLATFORM_PATH . '/config'] as $rootDir) {
    if (!is_dir($rootDir)) {
        continue;
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($rootDir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if (!$f->isFile() || $f->getExtension() !== 'php') {
            continue;
        }
        $code = (string) file_get_contents($f->getPathname());
        if (preg_match_all('/[\x{4e00}-\x{9fff}]{2,}/u', $code, $am)) {
            $appText .= "\n" . implode("\n", $am[0]);
        }
    }
}
$isBusinessText = static function (string $node) use ($appText): bool {
    if ($appText === '') {
        return false;
    }
    if (preg_match_all('/[\x{4e00}-\x{9fff}]{4,}/u', $node, $mm)) {
        foreach ($mm[0] as $run) {
            if (str_contains($appText, $run)) {
                return true;
            }
        }
    }
    return false;
};

// ---------------------------------------------------------------- 逐路由渲染
error_reporting(E_ALL & ~E_WARNING & ~E_NOTICE & ~E_DEPRECATED);

// 品牌名与语言母语名白名单（属正确保留，不算 UI 残留）
$allowed = ['格物致知' => true];
foreach (I18n::locales() as $meta) {
    $allowed[(string) ($meta['native'] ?? '')] = true;
}

putenv('AUTH_SOURCE=demo');
Auth::logout();
Auth::attempt('admin@demo', 'demo123');
I18n::reset($lang);
PhraseTranslator::debugResidual(true);

$ui = [];
$business = [];
$byView = [];
$routesRun = 0;
$routesSkipped = [];
foreach ($routes as $path => $view) {
    if ($onlyRoute !== '' && $onlyRoute !== $path) {
        continue;
    }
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
        $routesSkipped[$path] = $e->getMessage();
        continue;
    }
    (string) ob_get_clean();
    $routesRun++;
    foreach (PhraseTranslator::residuals() as $text => $rendered) {
        $text = (string) $text;
        $count = 1;
        $renderedCheck = (string) $rendered;
        foreach ($allowed as $allowText => $_) {
            if ($allowText !== '') { $renderedCheck = str_replace($allowText, '', $renderedCheck); }
        }
        if (preg_match('/[\x{4e00}-\x{9fff}]/u', $renderedCheck) !== 1) {
            continue;
        }
        foreach ($allowed as $allowText => $_) {
            if ($allowText !== '') { $text = str_replace($allowText, '', $text); }
        }
        $text = trim($text);
        if ($text === '' || preg_match('/[\x{4e00}-\x{9fff}]/u', $text) !== 1) {
            continue;
        }
        $normalized = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
        $chunks = [];
        if (preg_match_all('/[\x{4e00}-\x{9fff}]{2,}/u', $normalized, $mm)) {
            $chunks = $mm[0];
        }
        $hits = 0;
        foreach ($chunks as $chunk) {
            if (isset($uiChunks[$chunk])) {
                $hits++;
            }
        }
        $isUi = !$isBusinessText($normalized)
            && (isset($uiNodes[$normalized]) || ($chunks !== [] && $hits / count($chunks) >= 0.5));
        if ($isUi) {
            $ui[$text] = ($ui[$text] ?? 0) + (int) $count;
            $byView[$view][$text] = ($byView[$view][$text] ?? 0) + (int) $count;
        } else {
            $business[$text] = ($business[$text] ?? 0) + (int) $count;
        }
    }
}
PhraseTranslator::debugResidual(false);

// ---------------------------------------------------------------- 输出
arsort($ui);
arsort($business);
$payload = [
    'lang' => $lang,
    'routes_run' => $routesRun,
    'routes_skipped' => $routesSkipped,
    'ui_total' => count($ui),
    'business_total' => count($business),
    'ui' => $ui,
    'business' => $business,
    'by_view' => $byView,
];
if ($jsonOut !== '') {
    file_put_contents($jsonOut, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n");
}

echo "语言: {$lang}   渲染路由: {$routesRun}   跳过: " . count($routesSkipped) . "\n";
echo str_repeat('-', 64) . "\n";
printf("UI 中文残留（需翻译）: %d 条\n", count($ui));
printf("业务/演示数据残留（P3）: %d 条\n", count($business));
echo str_repeat('-', 64) . "\n";
$i = 0;
foreach ($ui as $text => $count) {
    if ($i++ >= 200) {
        echo "… 其余 " . (count($ui) - 200) . " 条（--json 导出完整清单）\n";
        break;
    }
    printf("%3d  %s\n", $count, $text);
}
if ($showBusiness && $business !== []) {
    echo "\n业务数据残留（样例，不计入退出码）：\n";
    $j = 0;
    foreach ($business as $text => $count) {
        if ($j++ >= 40) {
            break;
        }
        printf("%3d  %s\n", $count, $text);
    }
}
if ($jsonOut !== '') {
    echo "\n清单已写入: {$jsonOut}\n";
}
exit($ui === [] ? 0 : 1);
