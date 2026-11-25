<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function fuw_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '上传安全接线 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$src=(string)file_get_contents(PLATFORM_PATH.'/app/Storage/LocalFileStorage.php');
fuw_check('LocalFileStorage 使用 UploadSecurityEngine',str_contains($src,'new UploadSecurityEngine'));
fuw_check('校验文件名',$src!==''&&str_contains($src,'safe_name'));
fuw_check('校验 magic',$src!==''&&str_contains($src,'$head'));
fuw_check('校验 MIME',$src!==''&&str_contains($src,'$validated'));
fuw_check('引擎存在',is_file(PLATFORM_PATH.'/app/Data/UploadSecurityEngine.php'));
fuw_check('测试存在',is_file(PLATFORM_PATH.'/tests/upload-security.php'));
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);
