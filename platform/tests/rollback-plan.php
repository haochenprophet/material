<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function rb_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '灰度/回滚计划 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$script = PLATFORM_PATH . '/bin/rollback-plan.php';
rb_check('回滚脚本存在', is_file($script));
$out = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' 2>&1');
$plan = json_decode((string) $out, true);
rb_check('输出 JSON', is_array($plan));
rb_check('只读不执行', ($plan['executed'] ?? true) === false && ($plan['requires_human_confirmation'] ?? false) === true);
rb_check('包含当前版本', isset($plan['version']));
rb_check('包含回滚目标字段', array_key_exists('previous_tag', $plan));
rb_check('回滚步骤', isset($plan['rollback_steps']) && count($plan['rollback_steps']) >= 5);
rb_check('命令预览', isset($plan['commands_preview']) && count($plan['commands_preview']) >= 2);
rb_check('不包含危险执行', !str_contains((string) $out, 'DROP DATABASE'));
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);
