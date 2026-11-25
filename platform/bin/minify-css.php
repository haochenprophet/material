<?php
declare(strict_types=1);
/**
 * 从 app.source.css 生成可发布的 app.css（保留源码可读性）。
 * 用法：php platform/bin/minify-css.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$dir = PLATFORM_PATH . '/public/assets/css';
$src = $dir . '/app.source.css';
$out = $dir . '/app.css';
if (!is_file($src)) { fwrite(STDERR, "缺少 app.source.css\n"); exit(2); }
$css = (string) file_get_contents($src);
$css = (string) preg_replace('!/\*.*?\*/!s', '', $css);
$css = (string) preg_replace('/\s+/', ' ', $css);
$css = str_replace([' {', '{ ', ' }', '; ', ' :', ': ', ';}', ', ', ' >', '> ', ' +', '+ ', ' ~', '~ '], ['{', '{', '}', ';', ':', ':', '}', ',', '>', '>', '+', '+', '~', '~'], $css);
$css = trim($css);
file_put_contents($out, $css);
echo 'source: ' . strlen((string) file_get_contents($src)) . ' bytes' . PHP_EOL;
echo 'output: ' . strlen($css) . ' bytes' . PHP_EOL;
