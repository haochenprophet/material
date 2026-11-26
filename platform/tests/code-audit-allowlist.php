<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function ca_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo 'Code audit allowlist tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$file=PLATFORM_PATH.'/config/code-audit-allowlist.php';
ca_check('allowlist 存在',is_file($file));
$list=is_file($file)?(array)require $file:[];
ca_check('非空',count($list)>=10);
ca_check('CLI exec 白名单',isset($list['bin/git-release.php']['DANGEROUS_FUNCTION'],$list['bin/snapshot.php']['DANGEROUS_FUNCTION']));
ca_check('受控 extract 白名单',isset($list['framework/CuiPage.php']['DANGEROUS_FUNCTION']));
ca_check('动态 SQL 白名单',isset($list['app/Data/ArchivePlanner.php']['SQL_INTERPOLATION'],$list['app/Repository/PdoLegacyPartRepository.php']['SQL_INTERPOLATION']));
$allReason=true;foreach($list as $file=>$codes){if(!is_array($codes)||$codes===[]){$allReason=false;continue;}foreach($codes as $code=>$reason){if($reason===''){$allReason=false;}}}
ca_check('每个白名单都有原因',$allReason);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);
