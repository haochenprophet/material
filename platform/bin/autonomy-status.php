<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$path = PLATFORM_PATH . '/docs/AUTONOMOUS-TASK-BACKLOG.md';
$text = (string) file_get_contents($path);
preg_match_all('/^\|\s*AUT-\d{3,4}\s*\|[^|]*\|[^|]*\|[^|]*\|[^|]*\|[^|]*\|\s*(DONE|PENDING|SKIPPED|BLOCKED)\s*\|/m',$text,$m);
$done=0;$pending=0;$skipped=0;$next='none';
foreach($m[1]??[] as $s){if($s==='DONE')$done++;elseif($s==='SKIPPED')$skipped++;else $pending++;}
if(preg_match('/^\|\s*(AUT-\d{3,4})\s*\|[^|]*\|[^|]*\|[^|]*\|[^|]*\|[^|]*\|\s*PENDING\s*\|/m',$text,$mm))$next=$mm[1];
echo 'autonomy backlog total: '.($done+$pending+$skipped).PHP_EOL;
echo "DONE: {$done}  SKIPPED: {$skipped}  PENDING: {$pending}".PHP_EOL;
echo "next: {$next}".PHP_EOL;
