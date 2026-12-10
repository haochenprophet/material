<?php
declare(strict_types=1);

/** 问题多媒体描述：存储规则、链接规范化、仓储与 UI 契约。 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
$check = static function (string $label, bool $ok, string $detail = '') use (&$pass, &$fail): void {
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? ' (' . $detail . ')' : '') . PHP_EOL; }
};

$check('音频/视频/文件扩展白名单', in_array('mp3', IssueMediaStorage::supportedExtensions(), true) && in_array('wav', IssueMediaStorage::supportedExtensions(), true) && in_array('m4a', IssueMediaStorage::supportedExtensions(), true) && in_array('webm', IssueMediaStorage::supportedExtensions(), true) && in_array('pdf', IssueMediaStorage::supportedExtensions(), true));
$check('音频文件类型归类', IssueMediaStorage::ruleForFile('voice.mp3')['type'] === 'audio' && IssueMediaStorage::ruleForFile('voice.webm', 'audio/webm')['type'] === 'audio');
$check('非法扩展拒绝', (static function (): bool { try { IssueMediaStorage::ruleForFile('evil.php'); return false; } catch (Throwable) { return true; } })());

$tmp = tempnam(sys_get_temp_dir(), 'issue_media_');
file_put_contents($tmp, "ID3\x04\x00\x00\x00\x00\x00\x00" . str_repeat('x', 256));
try {
    $meta = (new IssueMediaStorage())->validatePath($tmp, 'voice.mp3', filesize($tmp));
    $check('音频魔数/大小校验', $meta['type'] === 'audio' && $meta['ext'] === 'mp3' && $meta['title'] === 'voice.mp3' && $meta['mime'] === 'audio/mpeg');
} catch (Throwable $e) {
    $check('音频魔数/大小校验', false, $e->getMessage());
} finally {
    @unlink($tmp);
}

$service = new IssueMediaService(new IssueMediaStorage());
$links = $service->links(['https://example.com/a?x=1', ''], ['证据 A', '']);
$check('超级链接规范化', count($links) === 1 && $links[0]['media_type'] === 'link' && $links[0]['title'] === '证据 A');
$check('非法超级链接拒绝', (static function () use ($service): bool { try { $service->links(['javascript:alert(1)']); return false; } catch (Throwable) { return true; } })());
$check('链接数量上限', (static function () use ($service): bool { try { $service->links(array_fill(0, 6, 'https://example.com')); return false; } catch (Throwable) { return true; } })());

$pdo = new PDO('sqlite::memory:');
$pdo->exec('CREATE TABLE sc_issue (id INTEGER PRIMARY KEY AUTOINCREMENT, updated_at TEXT)');
$pdo->exec("INSERT INTO sc_issue (id) VALUES (1)");
$pdo->exec('CREATE TABLE sc_issue_media (id INTEGER PRIMARY KEY AUTOINCREMENT,issue_id INTEGER,scope TEXT DEFAULT \'description\',field_key TEXT NULL,note_id INTEGER NULL,uploader_user_id INTEGER,media_type TEXT,storage_key TEXT,external_url TEXT,title TEXT,mime TEXT,size_bytes INTEGER,sha256 TEXT,visibility TEXT,sort_order INTEGER,created_at TEXT)');
$repo = new PdoIssueMediaRepository($pdo);
$repo->add(1, 7, ['media_type' => 'link', 'external_url' => 'https://example.com/a', 'title' => '证据 A'], 'public', 0);
$repo->add(1, 7, ['media_type' => 'audio', 'storage_key' => '2026/12/abcdefabcdefabcdefabcdef.mp3', 'title' => '声音', 'mime' => 'audio/mpeg', 'size' => 100], 'internal', 1);
$repo->add(1, 7, ['media_type' => 'image', 'storage_key' => '2026/12/1234567890abcdef12345678.png', 'title' => '字段图片', 'mime' => 'image/png', 'size' => 100], 'public', 0, 'field', 'what_issue');
$all = $repo->forIssue(1, true);
$public = $repo->forIssue(1, false);
$field = $repo->forField(1, 'what_issue', true);
$check('多媒体仓储写入/排序', count($all) === 2 && $all[0]['media_type'] === 'link' && $all[1]['media_type'] === 'audio');
$check('富文本字段资源隔离', count($field) === 1 && $field[0]['title'] === '字段图片');
$check('内部可见性过滤', count($public) === 1 && $public[0]['media_type'] === 'link');
$check('多媒体读取', ($repo->find((int) $all[1]['id'])['title'] ?? '') === '声音');

$new = (string) file_get_contents(PLATFORM_PATH . '/views/pages/issue-new.php');
$composer = (string) file_get_contents(PLATFORM_PATH . '/views/components/issue-media-composer.php');
$gallery = (string) file_get_contents(PLATFORM_PATH . '/views/components/issue-media-gallery.php');
$router = (string) file_get_contents(PLATFORM_PATH . '/app/Router.php');
$check('创建表单支持多媒体', str_contains($new, 'enctype="multipart/form-data"') && str_contains($new, 'issue-media-composer.php'));
$descPos = strpos($new, '$renderNewRich(\'description\'');
if ($descPos === false) { $descPos = strpos($new, 'name="description"'); }
$detailsPos = strpos($new, 'class="issue-media-details"');
$typePos = strpos($new, 'name="issue_type"');
$check('多媒体描述位于问题描述与问题类型之间且默认收起', $descPos !== false && $detailsPos !== false && $typePos !== false && $descPos < $detailsPos && $detailsPos < $typePos && str_contains($new, '<details class="issue-media-details">'));
$check('多媒体编辑器覆盖音频/视频/文件/链接', str_contains($composer, 'media_files[]') && str_contains($composer, 'audio/mpeg') && str_contains($composer, 'media_link_url[]') && str_contains($composer, 'issue-media.js'));
$check('详情页展示多媒体', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/issue-detail.php'), 'issue-media-gallery.php') && str_contains($gallery, 'audio controls') && str_contains($gallery, 'is-link'));
$check('鉴权媒体下发路由', str_contains($router, '#^/issues/media/(\\d+)$#') && str_contains($router, 'IssueMediaStorage'));
$migration = (string) file_get_contents(PLATFORM_PATH . '/database/147_issue_media.sql');
$check('数据库迁移 additive', str_contains($migration, 'CREATE TABLE IF NOT EXISTS sc_issue_media') && preg_match('/\b(DROP|DELETE|TRUNCATE)\b/i', $migration) !== 1);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
