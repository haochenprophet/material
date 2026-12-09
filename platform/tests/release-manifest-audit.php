<?php
declare(strict_types=1);
/**
 * 发布清单完整性审计：新增测试/组件/迁移是否进入 verify 清单与 manifest。
 */
$root = dirname(__DIR__);
$pass = 0;
$fail = 0;
function rma_check(string $label, bool $ok, string $detail = ''): void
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
$manifestPath = $root . '/manifest.json';
$manifest = is_file($manifestPath) ? json_decode((string) file_get_contents($manifestPath), true) : null;
rma_check('manifest.json 可解析', is_array($manifest) && isset($manifest['files']) && is_array($manifest['files']));
$files = is_array($manifest['files'] ?? null) ? $manifest['files'] : [];
rma_check('manifest 文件数 ≥ 2300', count($files) >= 2300, (string) count($files));
$expected = [
    'tests/rnd-gate-preview.php',
    'tests/rnd-pagedata-db.php',
    'tests/rnd-weekly-report-contract.php',
    'tests/support/router_slice.php',
    'views/components/npi-stage-evidence-focus.php',
    'views/components/rnd-portfolio-pulse.php',
    'docs/RND-PROGRAM-ROADMAP.md',
    'database/135_rnd_excellence_hardware.sql',
];
$missing = [];
foreach ($expected as $rel) {
    if (!isset($files[$rel])) {
        $missing[] = $rel;
    }
}
rma_check('关键新文件已冻结进 manifest', $missing === [], implode(',', $missing));
$badHash = [];
foreach ($expected as $rel) {
    if (isset($files[$rel]) && preg_match('/^[0-9a-f]{64}$/', (string) ($files[$rel]['sha256'] ?? '')) !== 1) {
        $badHash[] = $rel;
    }
}
rma_check('manifest 记录 64 位 sha256', $badHash === [], implode(',', $badHash));

$coverage = [];
foreach (['tests', 'views/components', 'database', 'docs'] as $dir) {
    $base = $root . '/' . $dir;
    if (!is_dir($base)) {
        continue;
    }
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $fileInfo) {
        if (!$fileInfo->isFile()) {
            continue;
        }
        $rel = str_replace('\\', '/', substr($fileInfo->getPathname(), strlen($root) + 1));
        if (!isset($files[$rel])) {
            $coverage[] = $rel;
        }
    }
}
rma_check('tests/components/database/docs 全部冻结进 manifest', $coverage === [], implode(',', array_slice($coverage, 0, 8)));
$release = trim((string) @file_get_contents($root . '/RELEASE'));
rma_check('RELEASE 标识存在', $release !== '' && str_starts_with($release, 'git-ai-test-'), $release);
rma_check('manifest 自身与 RELEASE 未冻结为普通文件', !isset($files['manifest.json']) && !isset($files['RELEASE']));

echo PHP_EOL . 'release-manifest-audit 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
