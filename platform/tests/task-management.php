<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function tp_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '任务计划 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$planner=new TaskPlanner();
$tasks=[['id'=>1,'title'=>'A','status'=>'done','priority'=>'high','impact'=>8,'confidence'=>0.9,'effort'=>2,'estimate_hours'=>8,'due_date'=>'2026-12-01'],['id'=>2,'title'=>'B','status'=>'todo','priority'=>'normal','impact'=>5,'confidence'=>0.8,'effort'=>3,'estimate_hours'=>12,'due_date'=>'2026-11-30'],['id'=>3,'title'=>'C','status'=>'todo','priority'=>'urgent','impact'=>9,'confidence'=>0.9,'effort'=>4,'estimate_hours'=>6]];
$ranked=$planner->rank($tasks);tp_check('优先级排序',count($ranked)===3&&$ranked[0]['score']>=$ranked[1]['score']&&$ranked[1]['score']>=$ranked[2]['score']);
$deps=[[2,1],[3,1]];
[$order,$cycles]=$planner->topological([1,2,3],$deps);tp_check('拓扑排序',$order[0]===1&&count($order)===3&&$cycles===[]);
$cp=$planner->criticalPath($tasks,$deps);tp_check('关键路径',$cp['hours']===20.0&&$cp['path'][0]===1);
$blocked=$planner->blocked($tasks,$deps);tp_check('阻塞检测',in_array(2,$blocked,true)===false);
$bad=false;try{[$cycleOrder,$cycleEdges]=$planner->topological([1,2],[[1,2],[2,1]]);$bad=$cycleEdges!==[];}catch(Throwable){$bad=true;}tp_check('循环依赖识别',$bad);
$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE sc_task (id INTEGER PRIMARY KEY AUTOINCREMENT,task_no TEXT UNIQUE,title TEXT,description TEXT,role TEXT,owner_user_id INTEGER,enterprise_id INTEGER,project_id INTEGER,parent_id INTEGER,priority TEXT,status TEXT DEFAULT 'todo',progress INTEGER DEFAULT 0,start_date TEXT,due_date TEXT,estimate_hours REAL,actual_hours REAL,created_at TEXT,updated_at TEXT)");
$pdo->exec("CREATE TABLE sc_task_dependency (id INTEGER PRIMARY KEY AUTOINCREMENT,task_id INTEGER,depends_on_id INTEGER,created_at TEXT,UNIQUE(task_id,depends_on_id))");
$pdo->exec("CREATE TABLE sc_task_log (id INTEGER PRIMARY KEY AUTOINCREMENT,task_id INTEGER,user_id INTEGER,action TEXT,note TEXT,created_at TEXT)");
$repo=new PdoTaskRepository($pdo);
$t1=$repo->create('buyer',1,10,1,'需求评审','评审物料需求','high','2026-12-01',8);
$t2=$repo->create('seller',2,20,1,'报价','提交报价','urgent','2026-11-30',4);
$t3=$repo->create('buyer',3,30,2,'项目2任务','项目2','normal',null,2);
tp_check('创建任务',$t1>0&&$t2>$t1);
tp_check('任务列表',count($repo->list('buyer'))===2);
$repo->update($t1,'doing',40,1,'开始');
tp_check('更新状态',$repo->list('buyer')[0]['status']==='doing'&&(int)$repo->list('buyer')[0]['progress']===40);
$repo->addDependency($t2,$t1);tp_check('添加依赖',count($repo->dependencyMap())===1);
$depDetails=$repo->dependencyDetails();
tp_check('依赖详情含标题/状态',($depDetails[$t2][0]['id']??0)===$t1 && ($depDetails[$t2][0]['status']??'')==='doing');
tp_check('未完成依赖查询',count($repo->incompleteDependencies($t2))===1 && ($repo->incompleteDependencies($t2)[0]['id']??0)===$t1
    && $repo->incompleteDependencies($t1)===[]);
$bad2=false;try{$repo->addDependency($t1,$t2);}catch(RuntimeException){$bad2=true;}tp_check('循环依赖拒绝',$bad2);
$dupDep=false;try{$repo->addDependency($t2,$t1);}catch(RuntimeException){$dupDep=true;}tp_check('重复依赖拒绝',$dupDep);
tp_check('任务汇总',$repo->summary()['doing']===1&&$repo->summary()['todo']===2);
tp_check('项目过滤列表',count($repo->list('',null,'',1))===2 && count($repo->list('',null,'',2))===1 && $repo->list('',null,'',999)===[]);
tp_check('项目过滤汇总',$repo->summary(1)['doing']===1 && $repo->summary(1)['todo']===1 && $repo->summary(2)['todo']===1);
$pdo->exec('UPDATE sc_task SET owner_user_id=NULL WHERE id=' . (int) $t3);
tp_check('overdue filter', count($repo->list('',null,'',null,'overdue'))===2);
tp_check('today filter', count($repo->list('',null,'',null,'today'))===0);
tp_check('unowned filter', count($repo->list('',null,'',null,'unowned'))===1 && (int)$repo->list('',null,'',null,'unowned')[0]['id']===$t3);
$bad3=false;try{$repo->update(999,'done',100);}catch(RuntimeException){$bad3=true;}tp_check('不存在拒绝',$bad3);
tp_check('非法优先级拒绝',(function()use($repo){try{$repo->create('buyer',1,null,null,'x','','bad');}catch(InvalidArgumentException){return true;}return false;})());
$doneBlocked=false;try{$repo->update($t2,'done',100);}catch(InvalidArgumentException){$doneBlocked=true;}
tp_check('repository blocks done with incomplete dependency',$doneBlocked && $repo->list('seller')[0]['status']!=='done');
$repo->update($t1,'done',100);
$repo->update($t2,'done',100);
tp_check('repository allows done after dependency completes',$repo->list('seller')[0]['status']==='done');
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

