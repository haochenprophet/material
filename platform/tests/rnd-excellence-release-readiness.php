<?php
declare(strict_types=1);
/**
 * 研发产品卓越层 · 发布就绪一致性测试。
 *
 * 校验：VERSION/RELEASE 一致、发布就绪报告版本/章节/文件 SHA 与实际一致、
 * 关键文档版本不滞后、需求追踪编号完整、迁移/工具存在且 SQL 无破坏语句。
 * 只读文件，不连接数据库。
 */
$root = dirname(__DIR__);
$pass = 0;
$fail = 0;
function rr_check(string $label, bool $ok, string $detail = ''): void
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
$read = static fn (string $path): string => is_file($path) ? (string) file_get_contents($path) : '';
$version = trim($read($root . '/VERSION'));
$release = trim($read($root . '/RELEASE'));
rr_check('VERSION/RELEASE 存在且格式一致', preg_match('/^\d+\.\d+\.\d+$/', $version) === 1 && $release === 'git-ai-test-v' . $version, $version . ' / ' . $release);

$readiness = $read($root . '/docs/RND-EXCELLENCE-RELEASE-READINESS.md');
rr_check('发布就绪报告存在且版本一致', $readiness !== '' && str_contains($readiness, 'v' . $version));
foreach (['## 4. 上线步骤', '## 5. 回滚', '## 6. 风险接受', '## 7. 签署', 'DBA', 'healthcheck', '132_rnd_program_project_unique.sql'] as $needle) {
    rr_check('发布就绪包含：' . $needle, str_contains($readiness, $needle));
}
// 报告中的 SHA 列表必须与文件实际 SHA-256 前缀一致。
preg_match_all('/\| `([^`]+)` \| `([0-9a-f]{16})` \|/', $readiness, $m, PREG_SET_ORDER);
rr_check('发布就绪 SHA 表非空', count($m) >= 8, 'entries=' . count($m));
foreach ($m as $row) {
    $relative = (string) $row[1];
    $expected = (string) $row[2];
    $path = $root . '/' . ltrim($relative, '/');
    $actual = is_file($path) ? substr(hash_file('sha256', $path), 0, 16) : '';
    rr_check('SHA 一致：' . $relative, $actual === $expected, $actual);
}
// 关键文档版本不滞后（v3.66+）。
$versionDocs = [
    'docs/JOBS-RND-SYSTEM-SUMMARY.md' => 'v' . $version,
    'docs/JOBS-RND-ACCEPTANCE-CHECKLIST.md' => 'v' . $version,
    'docs/JOBS-PRINCIPLES-TRACEABILITY.md' => 'v' . $version,
    'docs/RND-EXCELLENCE-OPERATIONS.md' => 'v' . $version,
    'docs/RND-EXCELLENCE-TEST-MATRIX.md' => 'v' . $version,
];
foreach ($versionDocs as $doc => $needle) {
    rr_check('文档版本：' . $doc, str_contains($read($root . '/' . $doc), $needle));
}
// 需求追踪编号完整。
$trace = $read($root . '/docs/TRACEABILITY.md');
$missing = [];
for ($i = 1; $i <= 32; $i++) {
    $code = 'REQ-EXC-' . str_pad((string) $i, 3, '0', STR_PAD_LEFT);
    if (!str_contains($trace, $code)) {
        $missing[] = $code;
    }
}
rr_check('需求追踪 REQ-EXC-001..032 完整', $missing === [], implode(',', $missing));
// 迁移/工具存在；SQL 不允许删除类语句（132 的 ALTER ADD UNIQUE 允许）。
foreach (['database/131_rnd_excellence.sql', 'database/132_rnd_program_project_unique.sql', 'bin/rnd-excellence-upgrade-dri.php', 'bin/rnd-excellence-healthcheck.php'] as $file) {
    rr_check('文件存在：' . $file, is_file($root . '/' . $file));
}
$ddl = $read($root . '/database/131_rnd_excellence.sql') . "\n" . $read($root . '/database/132_rnd_program_project_unique.sql');
$ddlSql = implode("\n", array_filter(explode("\n", $ddl), static fn (string $line): bool => !str_starts_with(ltrim($line), '--')));
rr_check('迁移无 DELETE/TRUNCATE/DROP/FOREIGN KEY', preg_match('/\b(DELETE|TRUNCATE|DROP|FOREIGN\s+KEY|ON\s+DELETE)\b/i', $ddlSql) === 0);
// manifest 至少包含核心文件。
$manifest = $read($root . '/manifest.json');
rr_check('manifest 存在且包含 131/健康检查', $manifest !== '' && str_contains($manifest, '131_rnd_excellence.sql') && str_contains($manifest, 'rnd-excellence-healthcheck.php'));

echo PHP_EOL . 'rnd-excellence-release-readiness 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
