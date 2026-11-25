<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$ids=array_slice($argv,1);if($ids===[]){fwrite(STDERR,"用法：php platform/bin/autonomy-mark.php AUT-001 ...\n");exit(2);}
$path=PLATFORM_PATH.'/docs/AUTONOMOUS-TASK-BACKLOG.md';$text=(string)file_get_contents($path);$marked=0;
foreach($ids as $id){if(!preg_match('/^AUT-\d{3,4}$/',$id))continue;$p='/^(\|\s*'.preg_quote($id,'/').'\s*\|[^|]*\|[^|]*\|[^|]*\|[^|]*\|[^|]*\|)\s*PENDING\s*(\|)/m';$new=(string)preg_replace($p,'$1 DONE $2',$text);if($new!==$text){$marked++;$text=$new;}}
preg_match_all('/^\|\s*AUT-\d{3,4}\s*\|[^|]*\|[^|]*\|[^|]*\|[^|]*\|[^|]*\|\s*(DONE|PENDING)\s*\|/m',$text,$m);$done=count(array_filter($m[1]??[],fn($s)=>$s==='DONE'));$pending=count(array_filter($m[1]??[],fn($s)=>$s==='PENDING'));
file_put_contents($path,$text);echo "marked={$marked} done={$done} pending={$pending}".PHP_EOL;
