<?php
declare(strict_types=1);

/**
 * 全语种词条覆盖门禁。
 *
 * 验收口径（对应 docs/I18N-VIEWS-PLAN.md 的「每个语种下全部页面都切换成功」）：
 *   1. en-US 的每条正文短语（2841 条）在 11 个非简体语种词典里都存在
 *      （10 个机翻语种 + 繁體中文）；
 *   2. 13 个语种的 UI 词典都以 zh-CN 为基准补齐（136 键）；
 *   3. 非日/韩/繁中语种的译文不含中文（品牌名与语言母语名除外）；
 *      繁體中文额外检查不残留简体专用字。
 *
 * 这是快速门禁；全路由渲染验收见 `php bin/i18n-locale-audit.php --all`。
 */

if (PHP_SAPI !== 'cli') { http_response_code(403); echo 'CLI only'; exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
$check = static function (string $label, bool $ok, string $detail = '') use (&$pass, &$fail): void {
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
};

echo '全语种词条覆盖门禁 · v' . APP_VERSION . PHP_EOL . PHP_EOL;

$en = I18n::loadPhrases('en-US');
$uiZh = array_keys(I18n::uiDict('zh-CN'));
$endonyms = [];
foreach (I18n::locales() as $meta) { $endonyms[(string) ($meta['native'] ?? '')] = true; }

$targets = [];
foreach (I18n::codes() as $code) {
    if ($code === 'zh-CN' || $code === 'en-US') { continue; }
    $targets[] = $code;
}
$expected = count(I18n::codes()) - 2;
$check('目标语种数量 = ' . $expected, count($targets) === $expected, (string) count($targets));
$simplifiedOnly = preg_split('//u', '问订单结报价购库发质检规项审对账买卖户权统页', -1, PREG_SPLIT_NO_EMPTY) ?: [];

foreach ($targets as $code) {
    $dict = I18n::loadPhrases($code);
    $missing = array_diff(array_keys($en), array_keys($dict));
    $check($code . ' 正文覆盖 100%', $missing === [], count($missing) . ' missing: ' . implode(' / ', array_slice(array_keys($missing), 0, 3)));
    $uiMissing = array_diff($uiZh, array_keys(I18n::uiDict($code)));
    $check($code . ' UI 键完整', $uiMissing === [], count($uiMissing) . ' missing: ' . implode(', ', array_slice($uiMissing, 0, 3)));

    if ($code === 'zh-TW') {
        // 繁體中文：只检查是否残留简体专用字。
        $bad = [];
        foreach ($dict as $zh => $translated) {
            $value = (string) $translated;
            foreach ($simplifiedOnly as $ch) {
                if (str_contains($value, $ch)) { $bad[] = $zh . ' => ' . $translated; break; }
            }
        }
        $check($code . ' 无简体字残留', $bad === [], implode('; ', array_slice($bad, 0, 2)));
        continue;
    }
    if (in_array($code, ['ja-JP', 'ko-KR'], true)) { continue; }
    $bad = [];
    foreach ($dict as $zh => $translated) {
        $value = (string) $translated;
        $value = str_replace('格物致知', '', $value);
        foreach ($endonyms as $name => $_) {
            if ($name !== '') { $value = str_replace($name, '', $value); }
        }
        if (preg_match('/[\x{4e00}-\x{9fff}]/u', $value) === 1) {
            $bad[] = $zh . ' => ' . $translated;
        }
    }
    $check($code . ' 译文不含中文', $bad === [], implode('; ', array_slice($bad, 0, 2)));
}

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
