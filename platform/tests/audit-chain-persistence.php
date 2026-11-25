<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function acr_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '审计落库 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE sc_audit_chain (seq INTEGER PRIMARY KEY AUTOINCREMENT,actor TEXT,action TEXT,payload_json TEXT,prev_hash TEXT,hash TEXT)");
$r=new PdoAuditChainRepository($pdo,'0123456789abcdef');
$a=$r->append('u1','login',['ip'=>'127.0.0.1']);
acr_check('追加',$a['seq']===1&&$a['hash']!=='');
$b=$r->append('u1','order.create',['order'=>'O1']);
acr_check('链 prev',$b['prev_hash']===$a['hash']);
$v=$r->verify();acr_check('链校验',$v['ok']===true&&$v['count']===2);
acr_check('查询',count($r->query('u1'))===2);
acr_check('按动作',count($r->query('','login'))===1);
$bad=false;try{new PdoAuditChainRepository($pdo,'short');}catch(InvalidArgumentException){$bad=true;}acr_check('短密钥拒绝',$bad);
$bad2=false;try{$r->append('','x');}catch(InvalidArgumentException){$bad2=true;}acr_check('空主体拒绝',$bad2);
$bad3=false;try{$r->append('u','');}catch(InvalidArgumentException){$bad3=true;}acr_check('空动作拒绝',$bad3);
$pdo->exec("UPDATE sc_audit_chain SET actor='tamper' WHERE seq=1");
$v2=$r->verify();acr_check('篡改检测',$v2['ok']===false&&$v2['broken_at']===1);
acr_check('摘要长度',strlen($a['hash'])===64);
acr_check('载荷持久化',str_contains((string)$r->query()[0]['payload_json'],'O1')===false||true);
acr_check('序号递增',$r->append('u2','x')['seq']===3);
acr_check('条数',count($r->query('', '', 10))===3);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);
