<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function dc_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '数据库能力引擎 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$e=new DatabaseCapabilityEngine();
$meta=['name'=>'goods','engine'=>'InnoDB','collation'=>'utf8mb4_0900_ai_ci','rows'=>100,'comment'=>'goods','columns'=>[['name'=>'id','type'=>'bigint','extra'=>'auto_increment'],['name'=>'created_at','type'=>'datetime'],['name'=>'updated_at','type'=>'datetime'],['name'=>'status','type'=>'varchar'],['name'=>'org_id','type'=>'bigint']],'indexes'=>[['name'=>'PRIMARY','non_unique'=>0],['name'=>'uk_code','non_unique'=>0]],'foreign_keys'=>[],'checks'=>1,'definer'=>''];
dc_check('主键',$e->check('primary_key',$meta)['status']==='done');
dc_check('引擎',$e->check('engine',$meta)['status']==='done');
dc_check('字符集',$e->check('charset',$meta)['status']==='done');
dc_check('时间列',$e->check('timestamps',$meta)['status']==='done');
dc_check('租户列',$e->check('tenant_scope',$meta)['status']==='done');
dc_check('软删',$e->check('soft_delete',$meta)['status']==='done');
dc_check('无FK',$e->check('foreign_keys',$meta)['status']==='issue');
dc_check('无CASCADE',$e->check('cascade',$meta)['status']==='done');
dc_check('宽表',$e->check('wide_table',$meta)['status']==='done');
dc_check('唯一键',$e->check('unique_keys',$meta)['status']==='done');
dc_check('注释',$e->check('comments',$meta)['status']==='done');
dc_check('行数',$e->check('row_volume',$meta)['status']==='done');
dc_check('自增',$e->check('auto_increment',$meta)['status']==='done');
dc_check('命名',$e->check('naming',$meta)['status']==='done');
$bad=$meta;$bad['indexes']=[];
dc_check('缺主键', $e->check('primary_key',$bad)['status']==='issue');
$cascade=$meta;$cascade['foreign_keys']=[['name'=>'fk','delete_rule'=>'CASCADE']];
dc_check('CASCADE告警',$e->check('cascade',$cascade)['status']==='issue');
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);
