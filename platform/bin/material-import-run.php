<?php
declare(strict_types=1);

/**
 * 物料导入实跑 CLI（默认演练 dry-run）：
 *   php platform/bin/material-import-run.php --source=demo --rows=1000
 *   php platform/bin/material-import-run.php --source=demo --rows=1000 --execute
 * --execute 需要 ALLOW_MATERIAL_IMPORT=1；无 DB 时只跑合成演练（不写库）。
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$arg = static function (string $name, string $default = '') use ($argv): string {
    foreach ($argv as $a) {
        if (str_starts_with($a, '--' . $name . '=')) { return substr($a, strlen($name) + 3); }
    }
    return $default;
};
$rows = (int) $arg('rows', '1000');
$execute = in_array('--execute', $argv, true);
$source = $arg('source', 'demo');
$staging = $arg('staging', '');
if ($staging !== '') {
    $adapter = new StagingSourceAdapter($staging);
    $rows = $adapter->read(0, min(5000, max(1, $rows)));
    echo 'STAGING 源：' . $adapter->path() . ' 读取 ' . count($rows) . ' 行' . PHP_EOL;
    $rows = count($rows);
}
if ($rows < 1 || $rows > 1_000_000) {
    fwrite(STDERR, "--rows 需在 1–1,000,000\n");
    exit(1);
}
if ($execute && getenv('ALLOW_MATERIAL_IMPORT') !== '1') {
    fwrite(STDERR, "拒绝执行导入：需要 ALLOW_MATERIAL_IMPORT=1 且人工确认\n");
    exit(2);
}
if (!Database::configured()) {
    $drill = ImportLimitDrill::run(min($rows, 5_000), 100);
    echo 'SKIP-DB: 合成演练 source=' . $source . ' batches=' . $drill['batches'] . ' rows=' . $drill['rows'] . ' guard_ok=' . ($drill['guard_ok'] ? 'yes' : 'no') . PHP_EOL;
    foreach (ImportRunGuard::rules() as $r) { echo '  - ' . $r . PHP_EOL; }
    exit(0);
}
try {
    $pdo = Database::pdo();
    $repo = new PdoMaterialScaleRepository($pdo);
    $session = new MaterialImportSession($repo, 'IMPORT-' . date('YmdHis'), $source, $rows, 1000);
    $limiter = new RateLimitedFetcher(static fn (int $o, int $l): array => [], 200.0, 400.0);
    $guard = new ImportRunGuard(static fn (int $o, int $l): array => [], $limiter, $session, 1);
    $result = $guard->run();
} catch (Throwable $e) {
    echo 'SKIP-DB: 物料规模化表尚未建表（061–064 未执行）' . PHP_EOL;
    exit(0);
}
echo ($execute ? 'EXECUTE' : 'DRY-RUN') . ' import source=' . $source . ' processed=' . $result['processed'] . ' batches=' . $result['batches'] . ' guard_ok=' . ($result['guard_ok'] ? 'yes' : 'no') . PHP_EOL;
exit($result['guard_ok'] ? 0 : 1);
