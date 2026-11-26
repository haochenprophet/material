<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function seo_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo 'SEO tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$layout = file_get_contents(PLATFORM_PATH . '/framework/CuiLayout.php');
seo_check('canonical', str_contains($layout, 'rel="canonical"'));
seo_check('OG meta', str_contains($layout, 'og:title') && str_contains($layout, 'og:description'));
seo_check('Twitter meta', str_contains($layout, 'twitter:card'));
seo_check('robots 文件', is_file(PLATFORM_PATH . '/public/robots.txt') && str_contains((string) file_get_contents(PLATFORM_PATH . '/public/robots.txt'), 'Sitemap:'));
seo_check('robots 不写 localhost', !str_contains((string) file_get_contents(PLATFORM_PATH . '/public/robots.txt'), '127.0.0.1'));
seo_check('robots 指向 sitemap index', str_contains((string) file_get_contents(PLATFORM_PATH . '/public/robots.txt'), 'sitemap-index.xml'));
$router = (string) file_get_contents(PLATFORM_PATH . '/app/Router.php');
seo_check('sitemap 路由', str_contains($router, '/sitemap.xml'));
seo_check('企业 sitemap', str_contains($router, '/enterprises/sitemap.xml'));
$cats = MaterialCategory::slugs();
seo_check('品类 URL 可枚举', count($cats) > 10);
seo_check('页面单一标题', str_contains($layout, '<title>'));
seo_check('移动 viewport', str_contains($layout, 'viewport-fit=cover'));
seo_check('结构化数据存在', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/enterprise-detail.php'), 'application/ld+json'));
seo_check('首页 Organization 结构化数据', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/home.php'), "'@type' => 'Organization'"));
seo_check('企业 Organization logo', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/enterprise-detail.php'), "\$jsonLd['logo']"));
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);
