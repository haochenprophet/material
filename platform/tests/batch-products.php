<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/** Wave Batches：DDL 评审稿安全检查 + 文档/测试/设计批次产物存在性 验收。 */
$pass = 0;
$fail = 0;
function bg_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}
echo 'Batch 产物验收 · v' . APP_VERSION . PHP_EOL . PHP_EOL;

$files = glob(PLATFORM_PATH . '/database/review/M*/*.sql') ?: [];
bg_check('DDL 评审稿数量 100', count($files) === 100);
$unsafe = 0;
foreach ($files as $f) {
    $c = (string) file_get_contents($f);
    $scan = preg_replace('/^--.*$/m', '', $c) ?? $c;
    if (preg_match('/\b(DROP|TRUNCATE|DELETE)\b/i', $scan)) { $unsafe++; }
}
bg_check('DDL 评审稿无删除语句', $unsafe === 0);
$sample = (string) file_get_contents($files[0] ?? PLATFORM_PATH . '/database/review/INDEX.md');
bg_check('评审稿标注未执行', str_contains($sample, 'NOT EXECUTED'));
bg_check('评审索引 additive', str_contains($sample, 'ADD INDEX'));

$docs = glob(PLATFORM_PATH . '/docs/SCALE-FEATURE-DOCS/M*/*.md') ?: [];
bg_check('功能文档 100 篇', count($docs) === 100);
$designs = glob(PLATFORM_PATH . '/docs/SCALE-DESIGN/M*/*.md') ?: [];
bg_check('设计说明 100 篇', count($designs) === 100);
$obs = glob(PLATFORM_PATH . '/docs/OBSERVABILITY/*.md') ?: [];
bg_check('可观测规格 10 模块', count(array_filter($obs, static fn (string $f): bool => basename($f) !== 'INDEX.md')) === 10);
$tests = glob(PLATFORM_PATH . '/tests/scale-features/M*_*.php') ?: [];
bg_check('功能冒烟测试 100 个', count($tests) === 100);

$out = [];
$code = 0;
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(PLATFORM_PATH . '/bin/run-feature-tests.php') . ' --json 2>&1', $out, $code);
$r = json_decode(implode("\n", $out), true);
bg_check('冒烟测试全通过', $code === 0 && ($r['passed'] ?? 0) === 100 && ($r['failed'] ?? 1) === 0);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
