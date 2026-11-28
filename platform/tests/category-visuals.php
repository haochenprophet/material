<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * 品类视觉唯一性测试：
 *  - 24 类图标/颜色/代码两两不同，且图标都在 sprite 中；
 *  - 首页「按规格找料」每张卡都带独立图标，规格 chip 是**真正的链接**（可直达已筛选结果）；
 *  - 中枢宫格与按规格找料使用同一套视觉，避免用户点错。
 */
$pass = 0;
$fail = 0;
function cv_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}

echo '品类视觉 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

$cats = MaterialCategory::all();
cv_check('品类数 24', count($cats) === 24, (string) count($cats));

$icons = [];
$colors = [];
$codes = [];
$missing = [];
foreach (array_keys($cats) as $key) {
    $v = MaterialCategory::visual((string) $key);
    $icons[(string) $v['icon']][] = $key;
    $colors[strtolower((string) $v['color'])][] = $key;
    $codes[(string) $v['code']][] = $key;
    if (!CuiIcon::exists((string) $v['icon'])) {
        $missing[] = $key . ':' . $v['icon'];
    }
}
cv_check('24 个图标互不相同', count($icons) === 24, (string) count($icons));
cv_check('24 个颜色互不相同', count($colors) === 24, (string) count($colors));
cv_check('24 个代码互不相同', count($codes) === 24, (string) count($codes));
cv_check('图标均存在 sprite 中', $missing === [], implode(',', $missing));

$render = static function (string $path): string {
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = $path;
    $_SERVER['HTTP_HOST'] = '127.0.0.1';
    $_GET = [];
    ob_start();
    try {
        CuiRouter::dispatch();
    } catch (Throwable) {
        ob_end_clean();
        return '';
    }
    return (string) ob_get_clean();
};

$home = $render('/');
cv_check('首页渲染成功', strlen($home) > 5000, (string) strlen($home));

$cardCount = preg_match_all('/class="spec-quick-card"/', $home);
cv_check('按规格找料 24 张卡', $cardCount === 24, (string) $cardCount);

$iconCount = preg_match_all('/class="spec-quick-icon"/', $home);
cv_check('每张卡都有图标', $iconCount === 24, (string) $iconCount);

$linkedChips = preg_match_all('/<a class="spec-quick-chip"[^>]*href="[^"]*category\/[^"]*f%5B[^"]*"/', $home);
cv_check('规格 chip 是可点链接（带 f 参数）', $linkedChips >= 20, (string) $linkedChips);
cv_check('不再有假 chip（span）', strpos($home, '<span class="spec-quick-chip"') === false);

$catColors = [];
if (preg_match_all('/style="--cat:(#[0-9a-fA-F]{6})/', $home, $m) > 0) {
    $catColors = array_values(array_unique(array_map('strtolower', $m[1])));
}
cv_check('首页出现 24 种品类色', count($catColors) === 24, (string) count($catColors));

$codeCount = preg_match_all('/class="spec-quick-code"/', $home);
cv_check('每张卡都有唯一代码徽标', $codeCount === 24, (string) $codeCount);

$catPage = $render('/category/resistor');
cv_check('品类页渲染成功', strlen($catPage) > 5000, (string) strlen($catPage));
$visual = MaterialCategory::visual('resistor');
cv_check('品类页 hero 使用统一视觉色', strpos($catPage, '--cat:' . $visual['color']) !== false);

echo PHP_EOL . '结果：' . $pass . ' 通过 / ' . $fail . ' 失败' . PHP_EOL;
exit($fail === 0 ? 0 : 1);
