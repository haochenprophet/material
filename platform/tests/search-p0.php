<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass = 0; $fail = 0;
function p0_check(string $label, bool $ok): void { global $pass, $fail; if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; } else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; } }
echo 'Search P0 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

p0_check('搜索页 noindex,follow', CuiLayout::robotsForPath('/search') === 'noindex,follow');
p0_check('后台 noindex,nofollow', CuiLayout::robotsForPath('/admin/orders') === 'noindex,nofollow');
p0_check('库存/供应链控制台 noindex', CuiLayout::robotsForPath('/inventory') === 'noindex,nofollow' && CuiLayout::robotsForPath('/supply-chain') === 'noindex,nofollow');
p0_check('登录型业务页 noindex', CuiLayout::robotsForPath('/customers') === 'noindex,nofollow' && CuiLayout::robotsForPath('/suppliers') === 'noindex,nofollow' && CuiLayout::robotsForPath('/support') === 'noindex,nofollow');
p0_check('工作台 noindex', CuiLayout::robotsForPath('/workbench') === 'noindex,nofollow');
p0_check('物料主数据/架构页 noindex', CuiLayout::robotsForPath('/materials') === 'noindex,nofollow' && CuiLayout::robotsForPath('/scale') === 'noindex,nofollow');
p0_check('首页可索引', CuiLayout::robotsForPath('/') === 'index,follow');
p0_check('商品详情可索引', CuiLayout::robotsForPath('/p/p14') === 'index,follow');

$layout = (string) file_get_contents(PLATFORM_PATH . '/framework/CuiLayout.php');
p0_check('布局支持 robots 选项', str_contains($layout, "o['robots']"));
$detail = (string) file_get_contents(PLATFORM_PATH . '/views/pages/detail.php');
p0_check('商品 Product JSON-LD', str_contains($detail, "'@type' => 'Product'"));
p0_check('商品 Offer JSON-LD', str_contains($detail, "'@type' => 'Offer'"));
p0_check('商品 BreadcrumbList', str_contains($detail, "'@type' => 'BreadcrumbList'"));
$oldHost = $_SERVER['HTTP_HOST'] ?? null;
$_SERVER['HTTP_HOST'] = 'example.test';
p0_check('canonical 绝对 URL', Cui::absoluteUrl('/search') === 'http://example.test/search');
$_SERVER['HTTP_HOST'] = 'evil.test"><script>';
p0_check('Host 头注入拒绝', Cui::absoluteUrl('/search') === '/search');
p0_check('站内跳转反斜杠拒绝', Cui::safeInternalPath('/\\evil.test') === '/' && Cui::safeInternalPath('//evil.test') === '/' && Cui::safeInternalPath('/search?q=1') === '/search?q=1');
$_SERVER['HTTP_HOST'] = 'example.test';
if ($oldHost === null) { unset($_SERVER['HTTP_HOST']); } else { $_SERVER['HTTP_HOST'] = $oldHost; }
p0_check('商品 JSON-LD 使用绝对 URL', str_contains($detail, "Cui::absoluteUrl('/p/p'"));
p0_check('商品成色映射', str_contains($detail, "'new' => 'NewCondition'") && str_contains($detail, "'refurb' => 'RefurbishedCondition'"));
p0_check('商品图 schema', str_contains($detail, "\$productJsonLd['image']"));
p0_check('商品评分 schema', str_contains($detail, "\$productJsonLd['aggregateRating']"));
p0_check('价格有效期 schema', str_contains($detail, "\$productJsonLd['offers']['priceValidUntil']"));
p0_check('面包屑绝对 URL', str_contains($detail, "Cui::absoluteUrl((string) \$crumb['href'])"));
$category = (string) file_get_contents(PLATFORM_PATH . '/views/pages/category.php');
$enterprise = (string) file_get_contents(PLATFORM_PATH . '/views/pages/enterprise-detail.php');
p0_check('品类 schema 绝对 URL', str_contains($category, "Cui::absoluteUrl('/category/'"));
p0_check('品类 ItemList 元素', str_contains($category, "'itemListElement' => \$itemList"));
p0_check('企业 schema 绝对 URL', str_contains($enterprise, "Cui::absoluteUrl('/enterprises/'"));
$router = (string) file_get_contents(PLATFORM_PATH . '/app/Router.php');
p0_check('品类分页 canonical', str_contains($router, "\$canonicalPath .= '?page=' . \$page"));
p0_check('品类筛选 noindex', str_contains($router, "\$route['layout']['robots'] = 'noindex,follow'"));
$sitemapBuilder = (string) file_get_contents(PLATFORM_PATH . '/app/Data/SitemapBuilder.php');
p0_check('sitemap 不含 /search', !str_contains($sitemapBuilder, "'/search'"));
p0_check('sitemap 不含私有 /tasks', !str_contains($sitemapBuilder, "'/tasks'"));
p0_check('sitemap 商品 SQL', str_contains($sitemapBuilder, "status='listed'") && str_contains($sitemapBuilder, "'/p/p'"));
p0_check('sitemap lastmod', str_contains($sitemapBuilder, '<lastmod>'));
p0_check('sitemap 单一主路由', substr_count($router, "if (\$path === '/sitemap.xml')") === 1);
p0_check('sitemap 缓存头', str_contains($router, 'Cache-Control: public, max-age=3600'));

$parser = new SearchQueryParser();
$pkg = $parser->tokens('0603');
p0_check('封装别名 0603→1608', in_array('0603', $pkg, true) && in_array('1608', $pkg, true));
$unit = $parser->tokens('10Ω');
p0_check('单位 10Ω→10/ohm', in_array('10', $unit, true) && in_array('ohm', $unit, true));
$cap = $parser->tokens('1μF');
p0_check('电容单位 1μF→uf', in_array('1', $cap, true) && in_array('uf', $cap, true));
$brand = $parser->tokens('村田');
p0_check('品牌别名 村田→murata', in_array('村田', $brand, true) && in_array('murata', $brand, true));
$mpn = $parser->tokens('TE-170364-1');
p0_check('型号整串保留', in_array('te-170364-1', $mpn, true));

$engine = new SearchRankingEngine($parser);
$engine->indexDocs('exact', [
    ['id' => 'a', 'title' => '通用连接器', 'body' => '连接器 4pin', 'tags' => ['连接器'], 'meta' => ['part_number' => 'TE-170364-1']],
    ['id' => 'b', 'title' => 'TE 连接器', 'body' => 'TE 连接器 4pin', 'tags' => ['连接器'], 'meta' => ['part_number' => 'TE-000001']],
]);
$ranked = $engine->search('exact', 'TE-170364-1', [], 5);
p0_check('精确 MPN 置顶', isset($ranked[0]) && $ranked[0]['id'] === 'a');
p0_check('Router 商品不存在 404', str_contains($router, "CuiPage::notFound('物料不存在')"));

$queue = dirname(__DIR__) . '/storage/search-code-tasks-200.csv';
$rows = is_file($queue) ? array_map(static fn(string $line): array => str_getcsv($line, ',', '"', ''), file($queue, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES)) : [];
$data = array_slice($rows, 1);
$ids = array_column($data, 0);
p0_check('200 条任务队列', count($data) === 200 && count(array_unique($ids)) === 200);
p0_check('任务文档存在', is_file(PLATFORM_PATH . '/docs/SEARCH-CODE-TASKS-200.md'));
$domains = array_unique(array_column($data, 1));
p0_check('10 个任务域', count($domains) === 10);
p0_check('优先级合法', array_diff(array_unique(array_column($data, 4)), ['P0', 'P1', 'P2']) === []);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
