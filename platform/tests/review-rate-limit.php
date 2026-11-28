<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass = 0;
$fail = 0;
function rrl_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}
echo 'Review rate limit tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE material_review (id INTEGER PRIMARY KEY AUTOINCREMENT, reviewer_key TEXT, created_at TEXT)');
$now = date('Y-m-d H:i:s');
$old = date('Y-m-d H:i:s', time() - 7200);
$stmt = $pdo->prepare('INSERT INTO material_review (reviewer_key,created_at) VALUES (?,?)');
$stmt->execute(['k1', $now]);
$stmt->execute(['k1', $now]);
$stmt->execute(['k1', $old]);
$repo = new PdoReviewRepository($pdo);
rrl_check('近 60 分钟计数', $repo->recentCount('k1', 60) === 2);
rrl_check('其他 reviewer 为 0', $repo->recentCount('k2', 60) === 0);
rrl_check('分钟参数夹紧', $repo->recentCount('k1', 0) === $repo->recentCount('k1', 1));
echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
