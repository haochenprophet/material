<?php
declare(strict_types=1);

/**
 * 全站搜索无结果时提供「返回上一页」入口。
 *
 * 覆盖：无 Referer 回首页；同源 Referer 回来源页（含 query）；外站 Referer 忽略，回首页。
 */

if (PHP_SAPI !== 'cli') { http_response_code(403); echo 'CLI only'; exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
$check = static function (string $label, bool $ok, string $detail = '') use (&$pass, &$fail): void {
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
};

function search_back_render(string $path): string
{
    Auth::logout();
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = $path;
    $_GET = [];
    $query = (string) parse_url($path, PHP_URL_QUERY);
    if ($query !== '') { parse_str($query, $_GET); }
    ob_start();
    CuiRouter::dispatch();
    return (string) ob_get_clean();
}

function search_back_href(string $html): string
{
    if (preg_match('/<a[^>]+class="btn btn-primary"[^>]+href="([^"]+)"[^>]*>\s*返回上一页/s', $html, $m) !== 1) { return ''; }
    return html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

echo '全站搜索-无结果返回入口 · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$_SERVER['HTTP_HOST'] = '127.0.0.1:8095';
$path = '/search/all?scope=issues&q=ZZZ_NO_MATCH_9f3c';

unset($_SERVER['HTTP_REFERER']);
$html = search_back_render($path);
$check('无结果页显示返回按钮', str_contains($html, '返回上一页') && (str_contains($html, '没有找到匹配结果') || str_contains($html, '搜索暂不可用')));
$check('无 Referer 回首页', search_back_href($html) === '/', search_back_href($html));

$_SERVER['HTTP_REFERER'] = 'http://127.0.0.1:8095/demands?x=1';
$html = search_back_render($path);
$check('同源 Referer 回来源页', search_back_href($html) === '/demands?x=1', search_back_href($html));

$_SERVER['HTTP_REFERER'] = 'https://evil.example/phish';
$html = search_back_render($path);
$check('外站 Referer 忽略', search_back_href($html) === '/', search_back_href($html));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
