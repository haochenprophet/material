<?php
declare(strict_types=1);

/**
 * 全量 PHP 语法门禁：
 * - 每个 .php 文件都能被 PHP 解析（TOKEN_PARSE）；
 * - 禁止在 inline HTML 中出现字面量 ?>（会把 PHP 结束标记打印到页面）。
 */

if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }

$root = dirname(__DIR__);
$checked = 0;
$syntaxErrors = [];
$literalCloseTags = [];

$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
);
foreach ($iterator as $file) {
    if (!$file->isFile() || $file->getExtension() !== 'php') {
        continue;
    }
    $path = $file->getPathname();
    $checked++;
    $source = (string) file_get_contents($path);
    try {
        $tokens = token_get_all($source, TOKEN_PARSE);
    } catch (ParseError $e) {
        $syntaxErrors[] = $path . ': ' . $e->getMessage();
        continue;
    }
    $line = 1;
    foreach ($tokens as $token) {
        $text = is_array($token) ? $token[1] : $token;
        $kind = is_array($token) ? $token[0] : null;
        if ($kind === T_INLINE_HTML && str_contains($text, '?>')) {
            $literalCloseTags[] = $path . ':' . $line;
        }
        $line += substr_count($text, "\n");
    }
}

$pass = 0;
$fail = 0;
$check = static function (string $label, bool $ok) use (&$pass, &$fail): void {
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
};

$check('PHP 文件可解析：' . $checked . ' 个', $syntaxErrors === []);
$check('inline HTML 无字面量 ?>', $literalCloseTags === []);

if ($syntaxErrors !== []) {
    foreach (array_slice($syntaxErrors, 0, 20) as $error) { echo '    ' . $error . PHP_EOL; }
}
if ($literalCloseTags !== []) {
    foreach (array_slice($literalCloseTags, 0, 20) as $hit) { echo '    ' . $hit . PHP_EOL; }
}

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
