<?php
declare(strict_types=1);

/**
 * 查询理解层测试（纯内存，无数据库）。
 * 用法：php material/platform/tests/search-query-parser.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass = 0;
$fail = 0;
function sqp_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo '  PASS  ' . $label . PHP_EOL;
    } else {
        $fail++;
        echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL;
    }
}
echo '搜索查询理解 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

$p = new SearchQueryParser();

$parsed = $p->parse('  ＴＥ－１７０３６４ 连接器  ');
sqp_check('全角转半角/小写', str_contains($parsed['normalized'], 'te') && !str_contains($parsed['normalized'], 'Ｔ'), $parsed['normalized']);
sqp_check('型号 token 保留', in_array('te-170364', $parsed['tokens'], true) || in_array('170364', $parsed['tokens'], true), implode(',', $parsed['tokens']));
sqp_check('中文 bigram', in_array('连接', $parsed['tokens'], true) && in_array('接器', $parsed['tokens'], true), implode(',', $parsed['tokens']));
sqp_check('非空查询', $parsed['empty'] === false);
sqp_check('短查询标记', $p->parse('电')['short'] === true && $p->parse('连接器')['short'] === false && $p->parse('')[ 'empty'] === true);

$boolean = $p->booleanQuery('连接器 +电阻 -芯片 "贴片 电容"');
sqp_check('布尔式去除操作符', !str_contains($boolean, '+') && !str_contains($boolean, '-'), $boolean);
sqp_check('布尔式含 token', str_contains($boolean, '连接器'), $boolean);

sqp_check('LIKE 转义 %', str_contains($p->likePattern('100%'), '\\%'), $p->likePattern('100%'));
sqp_check('LIKE 转义 _', str_contains($p->likePattern('a_b'), '\\_'), $p->likePattern('a_b'));
sqp_check('前缀模式', str_ends_with($p->prefixPattern('te'), '%'));

$typos = $p->typoVariants('capacitr', ['capacitor', 'resistor', 'connector']);
sqp_check('拼写候选', in_array('capacitor', $typos, true), implode(',', $typos));
sqp_check('短词不纠错', $p->typoVariants('cap', ['capacitor']) === []);

$highlight = $p->highlight('<script>alert(1)</script> 连接器', ['连接器']);
sqp_check('高亮转义 XSS', !str_contains($highlight, '<script>') && str_contains($highlight, '<mark>'));
sqp_check('摘要包含检索词', str_contains($p->snippet('这是一个 4Pin 直插连接器，支持现货', ['连接器']), '连接器'));

$quoted = $p->parse('"贴片 电容" 连接器');
sqp_check('短语解析', in_array('贴片 电容', $quoted['phrases'], true), implode(',', $quoted['phrases']));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
