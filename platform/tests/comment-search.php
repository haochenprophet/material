<?php
declare(strict_types=1);

/**
 * 评论搜索 + 统计（SQLite）。
 *
 * 覆盖：正文关键词、用户 ID 数字搜索、隐藏/其它对象隔离、空关键词与通配符不误匹配、
 * 回复结果带父评论摘要，以及统计口径（总数/主评论/回复/参与用户/点赞）。
 */

if (PHP_SAPI !== 'cli') { http_response_code(403); echo 'CLI only'; exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
$check = static function (string $label, bool $ok, string $detail = '') use (&$pass, &$fail): void {
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
};

echo '评论搜索与统计 · v' . APP_VERSION . PHP_EOL . PHP_EOL;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE sc_comment (id INTEGER PRIMARY KEY AUTOINCREMENT, entity_type TEXT, entity_id TEXT, parent_id INTEGER DEFAULT 0, user_id INTEGER, body TEXT, content_type TEXT DEFAULT 'text', media_json TEXT, like_count INTEGER DEFAULT 0, reply_count INTEGER DEFAULT 0, status TEXT, created_at TEXT)");
$pdo->exec("CREATE TABLE sc_comment_like (id INTEGER PRIMARY KEY AUTOINCREMENT, comment_id INTEGER, user_id INTEGER, created_at TEXT)");
$insert = $pdo->prepare('INSERT INTO sc_comment (id,entity_type,entity_id,parent_id,user_id,body,like_count,status,created_at) VALUES (?,?,?,?,?,?,?,?,?)');
$insert->execute([1, 'buyer', '2', 0, 1, '交期太长，包装破损', 2, 'visible', '2026-12-01 10:00:00']);
$insert->execute([2, 'buyer', '2', 1, 2, '同意，交期需要 3 天', 1, 'visible', '2026-12-01 10:05:00']);
$insert->execute([3, 'buyer', '2', 0, 1, '包装很好', 0, 'visible', '2026-12-01 10:10:00']);
$insert->execute([4, 'buyer', '2', 0, 2, '交期（已隐藏）', 0, 'hidden', '2026-12-01 10:15:00']);
$insert->execute([5, 'material', '9', 0, 2, '交期（别的对象）', 0, 'visible', '2026-12-01 10:20:00']);
$insert->execute([6, 'buyer', '2', 0, 3, '没有关键词', 0, 'visible', '2026-12-01 10:25:00']);
$insert->execute([7, 'buyer', '2', 1, 3, '补充：交期可接受', 0, 'visible', '2026-12-01 10:30:00']);

$repo = new PdoCommentRepository($pdo);
$stats = $repo->stats('buyer', '2');
$check('统计-总数', $stats['total'] === 5, json_encode($stats));
$check('统计-主评论/回复', $stats['roots'] === 3 && $stats['replies'] === 2, json_encode($stats));
$check('统计-参与用户', $stats['users'] === 3, json_encode($stats));
$check('统计-点赞', $stats['likes'] === 3, json_encode($stats));
$check('统计-空对象', $repo->stats('buyer', '404')['total'] === 0);

$r = $repo->search('buyer', '2', '交期', 50, 0);
$check('搜索-命中正文', $r['count'] === 3 && count($r['items']) === 3, json_encode(['count' => $r['count']]));
$check('搜索-回复带父摘要', (static function (array $items): bool {
    foreach ($items as $it) {
        if ((int) $it['id'] === 2) { return (int) $it['parent_id'] === 1 && str_contains((string) $it['parent_body'], '交期太长'); }
    }
    return false;
})($r['items']));
$check('搜索-排除隐藏/其它对象', !in_array(4, array_column($r['items'], 'id'), true) && !in_array(5, array_column($r['items'], 'id'), true));

$byUser = $repo->search('buyer', '2', '2', 50, 0);
$check('搜索-数字按用户 ID', $byUser['count'] === 1 && (int) $byUser['items'][0]['user_id'] === 2);

$empty = $repo->search('buyer', '2', '不存在', 50, 0);
$check('搜索-无结果', $empty['count'] === 0 && $empty['items'] === []);
$check('搜索-空关键词', $repo->search('buyer', '2', '  ', 50, 0)['count'] === 0);
$check('搜索-通配符不扩大匹配', $repo->search('buyer', '2', '%', 50, 0)['count'] === 0 && $repo->search('buyer', '2', '_', 50, 0)['count'] === 0);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
