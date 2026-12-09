<?php
declare(strict_types=1);
/**
 * 产物摘要一致性测试：docs/RND-EXCELLENCE-ARTIFACT-DIGEST.md 中的完整 SHA-256
 * 必须与当前工作区文件一致；摘要至少覆盖 8 个关键文件；不得包含 manifest（避免自引用）。
 */
$root = dirname(__DIR__);
$pass = 0;
$fail = 0;
function ad_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo "  PASS  {$label}\n";
    } else {
        $fail++;
        echo "  FAIL  {$label}" . ($detail !== '' ? ' — ' . $detail : '') . "\n";
    }
}
$digestPath = $root . '/docs/RND-EXCELLENCE-ARTIFACT-DIGEST.md';
$digest = is_file($digestPath) ? (string) file_get_contents($digestPath) : '';
$version = trim((string) @file_get_contents($root . '/VERSION'));
ad_check('摘要文件存在', $digest !== '');
ad_check('摘要含 v' . $version, str_contains($digest, 'v' . $version));
ad_check('摘要不含 manifest（避免自引用）', !str_contains($digest, '`manifest.json` | `'));
preg_match_all('/\| `([^`]+)` \| `([0-9a-f]{64})` \|/', $digest, $m, PREG_SET_ORDER);
ad_check('摘要条目 ≥ 8', count($m) >= 8, 'entries=' . count($m));
foreach ($m as $row) {
    $path = $root . '/' . ltrim((string) $row[1], '/');
    $actual = is_file($path) ? hash_file('sha256', $path) : '';
    ad_check('SHA-256 一致：' . $row[1], $actual !== '' && hash_equals((string) $row[2], $actual), $actual === '' ? 'missing' : substr($actual, 0, 16));
}
echo PHP_EOL . 'rnd-excellence-artifact-digest 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
