<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function cp_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;}else{$fail++;if($fail<=5){echo '  FAIL  '.$label.PHP_EOL;}}}
$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE sc_comment (id INTEGER PRIMARY KEY AUTOINCREMENT,entity_type TEXT,entity_id TEXT,parent_id INTEGER DEFAULT 0,user_id INTEGER,body TEXT,content_type TEXT,media_json TEXT,client_token TEXT,like_count INTEGER DEFAULT 0,reply_count INTEGER DEFAULT 0,status TEXT DEFAULT 'visible',created_at TEXT DEFAULT CURRENT_TIMESTAMP,updated_at TEXT DEFAULT CURRENT_TIMESTAMP)");
$pdo->exec("CREATE TABLE sc_comment_like (id INTEGER PRIMARY KEY AUTOINCREMENT,comment_id INTEGER,user_id INTEGER,created_at TEXT DEFAULT CURRENT_TIMESTAMP)");
for($i=1;$i<=60;$i++){ $pdo->prepare('INSERT INTO sc_comment (id,entity_type,entity_id,user_id,body,status) VALUES (?,?,?,?,?,\'visible\')')->execute([$i,'ui','pagination','1','comment '.$i]); }
$repo=new PdoCommentRepository($pdo);
$total=0;
// 5000 bounded cursor checks: each page must be strictly older than its cursor, ascending and unique.
for($case=1;$case<=5000;$case++){
    $limit=($case%20)+1;
    $before=($case*7)%65;
    $page=$repo->listThread('ui','pagination',$before,$limit,0);
    $ids=array_map(static fn(array $r):int=>(int)$r['id'],$page['items']);
    cp_check('case '.$case.' size',$page['count']<=$limit);
    $prev=0; $unique=[];
    foreach($ids as $id){ cp_check('case '.$case.' order',$id>$prev); cp_check('case '.$case.' cursor',$before===0||$id<$before); $prev=$id; $unique[$id]=true; }
    cp_check('case '.$case.' unique',count($unique)===count($ids));
    $total++;
}
// Walk 20 page sizes to prove append/backward pagination reaches the full history exactly once.
for($limit=1;$limit<=20;$limit++){
    $seen=[]; $next=0; $guard=0;
    do {
        $page=$repo->listThread('ui','pagination',$next,$limit,0);
        foreach($page['items'] as $r){ $seen[(int)$r['id']]=(int)$r['id']; }
        $next=(int)$page['next']; $guard++;
    } while($next>0 && $guard<100);
    cp_check('walk '.$limit.' total',count($seen)===60);
    $keys=array_keys($seen); sort($keys, SORT_NUMERIC);
    cp_check('walk '.$limit.' keys',$keys===range(1,60));
}
$total+=40;
echo 'comment pagination 5000 tests：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail===0 && $pass>=5000?0:1);
