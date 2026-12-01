<?php
declare(strict_types=1);

/**
 * UI 中文残留门禁。
 *
 * 口径：以 bin/i18n-residual.php 为准——CLI 渲染全部路由（en-US），
 * 统计"翻译后仍含中文、且中文能在 views/framework 源码里找到"的 UI 文本节点。
 * 业务/演示数据（商品名、公司名、演示文案）按 P3 不翻译，单独统计，不计入失败。
 *
 * 这是 views/pages 多语言迁移的验收门禁（见 docs/I18N-VIEWS-PLAN.md）。
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo 'CLI only';
    exit(1);
}

require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
$check = static function (string $label, bool $ok, string $detail = '') use (&$pass, &$fail): void {
    if ($ok) {
        $pass++;
        echo '  PASS  ' . $label . PHP_EOL;
    } else {
        $fail++;
        echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL;
    }
};

echo 'UI 中文残留门禁 · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$script = PLATFORM_PATH . '/bin/i18n-residual.php';
$check('门禁脚本存在', is_file($script));

$out = [];
$code = 1;
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' 2>&1', $out, $code);
$text = implode("\n", $out);
$uiCount = preg_match('/UI 中文残留（需翻译）:\s*(\d+)\s*条/u', $text, $m) === 1 ? (int) $m[1] : -1;
$bizCount = preg_match('/业务\/演示数据残留（P3）:\s*(\d+)\s*条/u', $text, $m2) === 1 ? (int) $m2[1] : -1;
$routes = preg_match('/渲染路由:\s*(\d+)/u', $text, $m3) === 1 ? (int) $m3[1] : 0;

$check('门禁脚本可运行', $uiCount >= 0, $text !== '' ? mb_substr($text, 0, 200) : 'no output');
$check('覆盖路由数 ≥ 100', $routes >= 100, 'routes=' . $routes);
$check('UI 中文残留 = 0', $uiCount === 0 && $code === 0, 'ui=' . $uiCount . ' exit=' . $code . "\n" . mb_substr($text, 0, 800));
$check('业务数据残留单独统计（P3）', $bizCount >= 0, 'business=' . $bizCount);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
