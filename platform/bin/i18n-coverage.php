<?php
declare(strict_types=1);

/**
 * 多语言覆盖验收（100% 目标）。
 *
 * 以真实 HTTP 身份遍历路由表，抓取英文渲染结果，统计仍然出现的中文，
 * 输出"残留短语清单"，用于翻译补全与回归验收。
 *
 * 用法（platform/ 目录下，需先启动服务）：
 *   php -S 127.0.0.1:8091 -t public public/router.php
 *   php bin/i18n-coverage.php --base=http://127.0.0.1:8091 --lang=en-US
 *   php bin/i18n-coverage.php --out=/tmp/residual.txt --top=200
 *
 * 退出码 1 表示仍有中文残留（可用于 CI 门禁）。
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

$base = rtrim($opt('--base', 'http://127.0.0.1:8091'), '/');
$lang = $opt('--lang', (string) I18n::config()['fallback']);
$outFile = $opt('--out', '');
$top = (int) $opt('--top', '120');
$account = $opt('--account', 'admin@demo');
$password = $opt('--password', 'demo123');
$brand = $opt('--brand', '格物致知');

// ---------------------------------------------------------------- 路由枚举
$routerFile = APP_PATH . '/Router.php';
$routes = [];
if (is_file($routerFile)) {
    $src = (string) file_get_contents($routerFile);
    if (preg_match_all("~'([^']+)'\\s*=>\\s*\\[\\s*'view'\\s*=>\\s*'([^']+)'~", $src, $m, PREG_SET_ORDER)) {
        foreach ($m as $row) {
            $routes[$row[1]] = $row[2];
        }
    }
}
if ($routes === []) {
    fwrite(STDERR, "未能从 Router.php 解析路由\n");
    exit(2);
}

/** 把 {slug}/{id} 这类占位符替换成示例值 */
function fill_placeholders(string $path): string
{
    $map = [
        '{slug}' => 'resistor',
        '{id}' => '1',
        '{no}' => 'SO-20261124-0081',
        '{key}' => 'demo',
        '{code}' => 'QC-20261124-018',
    ];
    return strtr($path, $map);
}

// ---------------------------------------------------------------- HTTP 会话
$jar = tempnam(sys_get_temp_dir(), 'gwzjar');
$http = static function (string $method, string $url, ?string $body = null) use ($jar): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 3,
        CURLOPT_TIMEOUT        => 25,
        CURLOPT_COOKIEJAR      => $jar,
        CURLOPT_COOKIEFILE     => $jar,
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_USERAGENT      => 'gwz-i18n-coverage/1.0',
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }
    $html = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$code, $html];
};

// 登录（拿 CSRF）
[$code, $loginHtml] = $http('GET', $base . '/login');
$csrf = '';
if (preg_match('/name="_csrf" value="([^"]+)"/', $loginHtml, $mm)) {
    $csrf = $mm[1];
} elseif (preg_match('/name="csrf-token" content="([^"]+)"/', $loginHtml, $mm)) {
    $csrf = $mm[1];
}
if ($csrf !== '') {
    $http('POST', $base . '/login', http_build_query([
        'account' => $account,
        'password' => $password,
        '_csrf' => $csrf,
    ]));
}

// ---------------------------------------------------------------- 抓取统计
$phrases = [];
$routeStats = [];
$totalCjk = 0;
$totalAllowed = 0;
$okRoutes = 0;

foreach ($routes as $path => $view) {
    $url = $base . fill_placeholders($path) . (str_contains($path, '?') ? '&' : '?') . 'lang=' . rawurlencode($lang);
    [$code, $html] = $http('GET', $url);
    if ($code !== 200 || $html === '') {
        $routeStats[$path] = ['code' => $code, 'cjk' => 0, 'skipped' => true];
        continue;
    }
    // 去掉脚本/样式/注释，只统计可见文本
    $text = preg_replace('~<script[\s\S]*?</script>|<style[\s\S]*?</style>|<!--[\s\S]*?-->~i', ' ', $html) ?? $html;

    // 白名单区域（不计入"未翻译"）：
    //   1. 语言菜单：各语言用母语显示（简体中文 / 日本語 / 한국어）是正确 UX；
    //   2. 品牌名：格物致知 保留中文（英文名 Gewu Zhizhi 出现在描述里）。
    $text = preg_replace('~<details[^>]*class="[^"]*lang-switch[^"]*"[\s\S]*?</details>~i', ' ', $text) ?? $text;
    $text = preg_replace('~<details[^>]*class="[^"]*side-lang[^"]*"[\s\S]*?</details>~i', ' ', $text) ?? $text;
    $allowedCjk = 0;
    if ($brand !== '') {
        $allowedCjk += preg_match_all('/[\x{4e00}-\x{9fff}]/u', $brand) * substr_count($text, $brand);
        $text = str_replace($brand, ' ', $text);
    }

    $text = strip_tags($text);
    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

    $cjk = preg_match_all('/[\x{4e00}-\x{9fff}]/u', $text);
    $cjk = $cjk === false ? 0 : $cjk;
    $totalCjk += $cjk;
    $totalAllowed += $allowedCjk;
    $okRoutes++;
    $routeStats[$path] = ['code' => $code, 'cjk' => $cjk, 'skipped' => false];

    if (preg_match_all('/[\x{4e00}-\x{9fff}][\x{4e00}-\x{9fff}0-9A-Za-z%·\-\s，。、：；！？（）《》]{0,40}/u', $text, $pm)) {
        foreach ($pm[0] as $raw) {
            $p = trim(preg_replace('/\s+/u', ' ', $raw) ?? $raw);
            if ($p === '' || mb_strlen($p, 'UTF-8') < 2) {
                continue;
            }
            $phrases[$p] = ($phrases[$p] ?? 0) + 1;
        }
    }
}

@unlink($jar);
arsort($phrases);

printf("路由总数        : %d\n", count($routes));
printf("成功抓取        : %d（HTTP 200）\n", $okRoutes);
printf("中文白名单字符  : %d（品牌名 + 语言菜单母语名）\n", $totalAllowed);
printf("中文残留字符    : %d\n", $totalCjk);
printf("残留短语（去重）: %d\n", count($phrases));

$lines = [];
$lines[] = 'CJK chars: ' . $totalCjk . ' / phrases: ' . count($phrases);
$lines[] = '';
foreach (array_slice($phrases, 0, $top, true) as $p => $n) {
    $lines[] = $n . "\t" . $p;
}
if ($outFile !== '') {
    file_put_contents($outFile, implode("\n", $lines));
    echo "清单已写入: {$outFile}\n";
}

echo "\nTop " . min($top, count($phrases)) . " 残留:\n";
foreach (array_slice($phrases, 0, min($top, 60), true) as $p => $n) {
    printf("  %4d  %s\n", $n, $p);
}

exit($totalCjk === 0 ? 0 : 1);
