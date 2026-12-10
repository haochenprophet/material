<?php
declare(strict_types=1);
/** 通用富文本资源：鉴权记录、白名单与路由契约。 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0; $fail = 0;
$check = static function (string $label, bool $ok, string $detail = '') use (&$pass, &$fail): void {
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? ' (' . $detail . ')' : '') . PHP_EOL; }
};

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sc_rich_resource (id INTEGER PRIMARY KEY AUTOINCREMENT,owner_type TEXT,owner_id TEXT,uploader_user_id INTEGER,media_type TEXT,storage_key TEXT,title TEXT,mime TEXT,size_bytes INTEGER,sha256 TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP)');
$repo = new PdoRichResourceRepository($pdo);
$stored = ['media_type' => 'audio', 'storage_key' => '2026/12/abcdefabcdefabcdefabcdef.mp3', 'title' => '现场录音', 'mime' => 'audio/mpeg', 'size' => 1200, 'sha256' => str_repeat('a', 64)];
$id = $repo->add('task', 'issue:3', 7, $stored);
$row = $repo->find($id);
$check('资源写入/读取', is_array($row) && $row['owner_type'] === 'task' && $row['title'] === '现场录音' && (int) $row['size_bytes'] === 1200);
$check('资源 URL 白名单', str_contains(RichText::sanitize('<img src="/resources/' . $id . '">'), '/resources/' . $id));
$check('资源 URL 非法 ID 拒绝', !str_contains(RichText::sanitize('<img src="/resources/abc">'), '<img'));
try { $repo->add('unknown', 'x', 1, $stored); $check('非法归属拒绝', false); } catch (Throwable) { $check('非法归属拒绝', true); }
try { $repo->add('task', 'issue:3', 1, ['media_type' => 'audio', 'storage_key' => '../x.mp3', 'title' => 'x', 'mime' => 'audio/mpeg', 'size' => 1, 'sha256' => str_repeat('a', 64)]); $check('非法存储键拒绝', false); } catch (Throwable) { $check('非法存储键拒绝', true); }

$router = (string) file_get_contents(PLATFORM_PATH . '/app/Router.php');
$rich = (string) file_get_contents(PLATFORM_PATH . '/app/Data/RichText.php');
$check('鉴权路由存在', str_contains($router, "#^/resources/(\\d+)$#") && str_contains($router, 'PdoRichResourceRepository') && str_contains($router, "'task'") && str_contains($router, "'conversation'"));
$check('任务/消息使用私有资源', str_contains($router, "storage/rich-resource") && !str_contains($router, "CommentMediaStorage(PUBLIC_PATH . '/uploads/messages'"));
$check('任务 Trace 附件私有化', str_contains($router, "PdoRichResourceRepository(Database::pdo()))->add('task'") && !str_contains($router, "CommentMediaStorage(PUBLIC_PATH . '/uploads/tasks'"));
$check('旧上传鉴权垫片', str_contains($router, '/uploads/(tasks|messages)/') && str_contains((string) file_get_contents(PLATFORM_PATH . '/public/router.php'), 'uploads/(tasks|messages)') && str_contains((string) file_get_contents(PLATFORM_PATH . '/deploy/nginx-material.conf'), 'location ^~ /uploads/tasks/'));
$check('消息轮询返回安全 HTML', str_contains($router, "'body_html'") && str_contains($router, "'status'") && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/messages.php'), 'm.body_html'));
$check('会话活跃成员校验', method_exists(PdoMessagingRepository::class, 'isActiveMember') && str_contains($router, 'isActiveMember'));
$check('富文本资源白名单', str_contains($rich, '/resources/'));
$check('迁移 additive', str_contains((string) file_get_contents(PLATFORM_PATH . '/database/149_rich_resource.sql'), 'CREATE TABLE IF NOT EXISTS sc_rich_resource') && !preg_match('/\b(DROP|DELETE|TRUNCATE)\b/i', (string) file_get_contents(PLATFORM_PATH . '/database/149_rich_resource.sql')));
$plain = (string) file_get_contents(PLATFORM_PATH . '/database/150_rich_text_plain.sql');
$search = (string) file_get_contents(PLATFORM_PATH . '/app/Domain/UniversalSearchService.php');
$check('plain-text 物化列', str_contains($plain, 'description_plain') && str_contains($plain, 'search_plain') && str_contains($plain, 'body_plain') && !preg_match('/\b(DROP|DELETE|TRUNCATE)\b/i', $plain));
$check('搜索使用纯文本列', str_contains($search, 'i.description_plain') && str_contains($search, 'w.search_plain') && str_contains($search, 'n.body_plain') && str_contains($search, 'body_plain'));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
