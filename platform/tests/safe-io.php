<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function io_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo 'SafeIo tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$dir=sys_get_temp_dir().'/dsh-safeio-'.bin2hex(random_bytes(4));
io_check('mkdir',SafeIo::mkdir($dir));
$file=$dir.'/a.txt';
io_check('write',SafeIo::write($file,'hello'));
io_check('read',SafeIo::read($file)==='hello');
io_check('atomic write',SafeIo::writeAtomic($file,'world')&&SafeIo::read($file)==='world');
io_check('missing read',SafeIo::read($dir.'/missing.txt')===null);
io_check('unlink',SafeIo::unlink($file)&&!is_file($file));
io_check('unlink missing idempotent',SafeIo::unlink($file));
foreach(glob($dir.'/*')?:[] as $f){@unlink($f);}@rmdir($dir);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);
