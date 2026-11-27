<?php
declare(strict_types=1);
/** SLA 升级扫描：默认 dry-run；--apply 才写升级等级与事件。 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$apply = in_array('--apply', $argv ?? [], true);
if (!Database::configured()) { echo "SKIP-DB\n"; exit(0); }
$repo = new PdoIssueRepository(Database::pdo());
$rows = $repo->sweepSla($apply);
echo ($apply ? 'APPLY' : 'DRY-RUN') . ' candidates=' . count($rows) . PHP_EOL;
foreach ($rows as $row) { echo '  ' . $row['issue_no'] . ' → L' . $row['level'] . PHP_EOL; }
exit(0);
