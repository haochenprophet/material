<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$planner = new DataTierPlanner(Database::pdo());
echo json_encode($planner->classifyAll(date('Y-m-d H:i:s')), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
