<?php
declare(strict_types=1);
/**
 * 生成生产 robots.txt（默认写出，--stdout 只打印）。
 *   SITE_URL=https://material.example.com php platform/bin/render-robots.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
$base = rtrim((string) (getenv('SITE_URL') ?: getenv('APP_BASE_URL') ?: 'https://material.example.com'), '/');
if (preg_match('#^https?://#i', $base) !== 1) {
    fwrite(STDERR, "SITE_URL 必须是 http(s) 绝对地址\n");
    exit(1);
}
$content = "User-agent: *\n"
    . "Allow: /\n"
    . "Disallow: /admin/\n"
    . "Disallow: /api/\n"
    . "Sitemap: " . $base . "/sitemap-index.xml\n";
if (in_array('--stdout', $argv, true)) {
    echo $content;
    exit(0);
}
$path = dirname(__DIR__) . '/public/robots.txt';
if (file_put_contents($path, $content, LOCK_EX) === false) {
    fwrite(STDERR, "无法写入 {$path}\n");
    exit(1);
}
echo 'written: ' . $path . ' · sitemap=' . $base . '/sitemap-index.xml' . PHP_EOL;
