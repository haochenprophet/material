<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$planner = new ArchivePlanner(Database::pdo());
$cutoff = (string) ($argv[1] ?? date('Y-m-d', strtotime('-365 days')));
echo json_encode($planner->planAll($cutoff, 365), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
echo 'NOTE: 只生成归档/分区计划，不执行删除；执行 DELETE 必须人工确认。' . PHP_EOL;
