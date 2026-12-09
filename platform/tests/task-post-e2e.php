<?php
declare(strict_types=1);
/**
 * /tasks POST 项目关联/权限/回跳 SQLite E2E。
 */
putenv('AUTH_SOURCE=demo');
$dbFile = __DIR__ . '/../storage/tmp-task-post-' . getmypid() . '-' . bin2hex(random_bytes(4)) . '.sqlite';
putenv('DB_DSN=sqlite:' . $dbFile);
putenv('DB_USER=tasktest');
putenv('DB_PASS=tasktest');
require dirname(__DIR__) . '/app/bootstrap.php';
ob_start();

$pass = 0;
$fail = 0;
function tpe_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}
function tpe_render(string $path, string $method = 'GET', array $post = []): array
{
    $_SERVER['REQUEST_METHOD'] = $method;
    $_SERVER['REQUEST_URI'] = $path;
    $_GET = [];
    if ($method === 'GET' && str_contains($path, '?')) {
        parse_str((string) parse_url($path, PHP_URL_QUERY), $_GET);
    }
    $_POST = $post;
    ob_start();
    http_response_code(200);
    $fatal = '';
    try { CuiRouter::dispatch(); } catch (Throwable $e) { $fatal = $e->getMessage(); }
    return ['html' => (string) ob_get_clean(), 'code' => http_response_code(), 'fatal' => $fatal];
}

$dbPdoProperty = null;
try {
    $pdo = new PDO('sqlite:' . $dbFile);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('CREATE TABLE sc_project (id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT, name TEXT, status TEXT DEFAULT \'active\')');
    $pdo->exec('CREATE TABLE sc_task (id INTEGER PRIMARY KEY AUTOINCREMENT,task_no TEXT UNIQUE,title TEXT,description TEXT,role TEXT,owner_user_id INTEGER,enterprise_id INTEGER,project_id INTEGER,parent_id INTEGER,priority TEXT,status TEXT DEFAULT \'todo\',progress INTEGER DEFAULT 0,start_date TEXT,due_date TEXT,estimate_hours REAL,actual_hours REAL,created_at TEXT,updated_at TEXT)');
    $pdo->exec('CREATE TABLE sc_task_dependency (id INTEGER PRIMARY KEY AUTOINCREMENT,task_id INTEGER,depends_on_id INTEGER,created_at TEXT,UNIQUE(task_id,depends_on_id))');
    $pdo->exec('CREATE TABLE sc_task_log (id INTEGER PRIMARY KEY AUTOINCREMENT,task_id INTEGER,user_id INTEGER,action TEXT,note TEXT,created_at TEXT)');
    $pdo->exec("INSERT INTO sc_project (code,name) VALUES ('P1','Project One')");
    $dbPdoProperty = new ReflectionProperty(Database::class, 'pdo');
    $dbPdoProperty->setAccessible(true);
    $dbPdoProperty->setValue(null, $pdo);
    Auth::attempt('admin@demo', 'demo123');

    $valid = tpe_render('/tasks', 'POST', [
        '_csrf' => Cui::csrf(), 'action' => 'create', 'role' => 'buyer', 'project_id' => '1',
        'title' => '关联项目任务', 'description' => 'E2E', 'priority' => 'high', 'due_date' => '2027-01-01',
        'estimate_hours' => '4', 'return' => '/tasks?project_id=1',
    ]);
    $row = $pdo->query('SELECT project_id,title FROM sc_task ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    tpe_check('有效项目创建任务落库 project_id', $valid['fatal'] === '' && $valid['code'] === 302 && is_array($row) && (int) $row['project_id'] === 1 && (string) $row['title'] === '关联项目任务');
    tpe_check('创建成功 flash', (string) Cui::flash('task_notice') === '任务已创建');

    $countBefore = (int) $pdo->query('SELECT COUNT(*) FROM sc_task')->fetchColumn();
    $unknown = tpe_render('/tasks', 'POST', [
        '_csrf' => Cui::csrf(), 'action' => 'create', 'role' => 'buyer', 'project_id' => '999',
        'title' => '未知项目任务', 'priority' => 'normal', 'estimate_hours' => '1', 'return' => '/tasks',
    ]);
    $countAfter = (int) $pdo->query('SELECT COUNT(*) FROM sc_task')->fetchColumn();
    tpe_check('未知项目拒绝且不落库', $unknown['fatal'] === '' && $unknown['code'] === 302 && $countAfter === $countBefore
        && str_contains((string) Cui::flash('task_error'), '关联项目不存在'));

    $taskId = (int) $pdo->query('SELECT id FROM sc_task ORDER BY id DESC LIMIT 1')->fetchColumn();
    $updated = tpe_render('/tasks', 'POST', [
        '_csrf' => Cui::csrf(), 'action' => 'update', 'task_id' => (string) $taskId, 'status' => 'done',
        'progress' => '100', 'project_id' => '999', 'return' => '/tasks?project_id=1',
    ]);
    $status = (string) $pdo->query('SELECT status FROM sc_task WHERE id=' . $taskId)->fetchColumn();
    $projectAfter = (int) $pdo->query('SELECT project_id FROM sc_task WHERE id=' . $taskId)->fetchColumn();
    tpe_check('更新任务不受无效 project_id 影响', $updated['fatal'] === '' && $updated['code'] === 302 && $status === 'done' && $projectAfter === 1);

    $countBeforeBad = (int) $pdo->query('SELECT COUNT(*) FROM sc_task')->fetchColumn();
    $badCsrf = tpe_render('/tasks', 'POST', ['action' => 'create', 'title' => 'x']);
    $countAfterBad = (int) $pdo->query('SELECT COUNT(*) FROM sc_task')->fetchColumn();
    tpe_check('缺 CSRF 拒绝且不落库', $badCsrf['fatal'] === '' && $badCsrf['code'] === 403 && $countAfterBad === $countBeforeBad);

    $filtered = tpe_render('/tasks?project_id=1');
    tpe_check('项目过滤页面 200 且保留筛选上下文', $filtered['fatal'] === '' && $filtered['code'] === 200
        && str_contains($filtered['html'], 'name="return" value="/tasks?project_id=1"')
        && str_contains($filtered['html'], '<option value="1" selected>'));
} finally {
    if ($dbPdoProperty instanceof ReflectionProperty) {
        $dbPdoProperty->setValue(null, null);
    }
    $pdo = null;
    gc_collect_cycles();
    @unlink($dbFile);
}
echo PHP_EOL . 'task-post-e2e 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
ob_end_flush();
exit($fail === 0 ? 0 : 1);
