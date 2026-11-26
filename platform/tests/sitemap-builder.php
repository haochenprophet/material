<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function sm_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo 'SitemapBuilder tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$xml=SitemapBuilder::xml(['/','/category/resistor'],['/'=>'2026-11-20 10:00:00']);
sm_check('XML 头',str_starts_with($xml,'<?xml version="1.0"'));
sm_check('urlset 命名空间',str_contains($xml,'http://www.sitemaps.org/schemas/sitemap/0.9'));
sm_check('静态 URL',str_contains($xml,'<loc>/</loc>'));
sm_check('lastmod',str_contains($xml,'<lastmod>'));
sm_check('闭合标签',str_ends_with($xml,'</urlset>'));
$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE listing (id INTEGER PRIMARY KEY, status TEXT, deleted_at TEXT, updated_at TEXT, expires_at TEXT)');
$pdo->exec("INSERT INTO listing VALUES (1,'listed',NULL,'2026-11-20 10:00:00',NULL),(2,'paused',NULL,'2026-11-20 10:00:00',NULL),(3,'listed',NULL,'2026-11-21 10:00:00','2020-01-01 00:00:00'),(4,'listed',NULL,'2026-11-22 10:00:00','2030-01-01 00:00:00')");
$pdo->exec('CREATE TABLE sc_enterprise (id INTEGER PRIMARY KEY, status TEXT, updated_at TEXT)');
$pdo->exec("INSERT INTO sc_enterprise VALUES (1,'active','2026-11-20 10:00:00'),(2,'paused','2026-11-20 10:00:00'),(3,'active','2026-11-21 10:00:00')");
$product=SitemapBuilder::productSitemap($pdo);
sm_check('商品 URL 存在',str_contains($product,'<loc>/p/p1</loc>'));
sm_check('排除 paused',!str_contains($product,'/p/p2</loc>'));
sm_check('排除过期 listing',!str_contains($product,'/p/p3</loc>') && str_contains($product,'/p/p4</loc>'));
sm_check('商品 lastmod',str_contains($product,'<lastmod>'));
$enterprises=SitemapBuilder::enterpriseSitemap($pdo);
sm_check('企业 sitemap 全量',str_contains($enterprises,'/enterprises/1')&&str_contains($enterprises,'/enterprises/3')&&!str_contains($enterprises,'/enterprises/2'));
$pages=SitemapBuilder::pageSitemap();
sm_check('页面 sitemap 含品类',str_contains($pages,'<urlset')&&substr_count($pages,'/category/')===24);
$chunk=SitemapBuilder::productChunk($pdo,1,1);
sm_check('商品分片分页',str_contains($chunk,'/p/p1')&&!str_contains($chunk,'/p/p4'));
$index=SitemapBuilder::sitemapIndex($pdo);
sm_check('sitemap index',str_contains($index,'<sitemapindex')&&str_contains($index,'/sitemaps/pages.xml')&&str_contains($index,'/sitemaps/products-1.xml'));
$noDb=SitemapBuilder::productSitemap(null);
sm_check('无数据库仍返回静态 sitemap',str_contains($noDb,'<urlset') && !str_contains($noDb,'/p/p1'));
sm_check('不收录 noindex 的 /tasks',!str_contains($noDb,'<loc>/tasks</loc>'));
sm_check('不收录私有库存/供应链页',!str_contains($noDb,'<loc>/inventory</loc>') && !str_contains($noDb,'<loc>/supply-chain</loc>'));
sm_check('不收录登录型业务页',!str_contains($noDb,'<loc>/suppliers</loc>') && !str_contains($noDb,'<loc>/support</loc>'));
sm_check('包含公开企业名录/无障碍',str_contains($noDb,'<loc>/enterprises</loc>') && str_contains($noDb,'<loc>/accessibility</loc>'));
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);
