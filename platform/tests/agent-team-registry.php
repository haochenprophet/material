<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function at_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
$root=dirname(__DIR__,3);
$path=$root.'/material/platform/config/agent-team.json';
$team=is_file($path)?json_decode((string)file_get_contents($path),true):null;
echo 'Agent Team registry tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
at_check('registry exists',is_array($team));
at_check('schema',($team['schema']??0)===1);
$agents=$team['agents']??[];
at_check('30 agents',is_array($agents)&&count($agents)===30);
$names=array_column($agents,'name');
at_check('unique names',count($names)===count(array_unique($names)));
at_check('auto load',($team['auto_load']??false)===true&&($team['launch_policy']['root_only']??false)===true);
$okCapsules=true;$okPrompts=true;$okModel=true;
foreach($agents as $a){$c=$root.'/'.(string)($a['capsule']??'');if(!is_file($c)){$okCapsules=false;}if(trim((string)($a['spawn_prompt']??''))===''){$okPrompts=false;}if(($a['model']['provider']??'')!=='deepseek-account'){$okModel=false;}}
at_check('all capsules', $okCapsules);
at_check('all prompts', $okPrompts);
at_check('model route', $okModel);
at_check('CLI exists',is_file($root.'/material/platform/bin/agent-team-boot.php'));
exec('php ' . escapeshellarg($root.'/material/platform/bin/agent-team-boot.php') . ' --validate 2>&1',$out,$code);
at_check('CLI validate', $code===0);
at_check('CLI output',str_contains(implode("\n",$out),'"ok": true'));
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);
