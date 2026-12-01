<?php
declare(strict_types=1);

/**
 * 自定义头像存储回归：上传、读取、恢复身份头像、非法文件拒绝。
 * 使用临时目录，不写 main storage / 不写数据库。
 */

if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
$check = static function (string $label, bool $ok, string $detail = '') use (&$pass, &$fail): void {
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? ' (' . $detail . ')' : '') . PHP_EOL; }
};

$base = STORAGE_PATH . '/tmp-avatar-test-' . bin2hex(random_bytes(4));
$public = $base . '/public';
$meta = $base . '/meta';
@mkdir($public, 0775, true);
@mkdir($meta, 0775, true);
$cleanup = static function () use ($base): void {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $file) { $file->isDir() ? @rmdir($file->getPathname()) : @unlink($file->getPathname()); }
    @rmdir($base);
};

try {
    $service = new AvatarService($public, $meta, '/uploads/avatars');
    $user = ['id' => null, 'account' => 'buyer@demo', 'name' => '李采购', 'role' => 'buyer'];
    $key = $service->keyForUser($user);
    $check('用户头像 key 稳定', $key === $service->keyForUser($user) && preg_match('/^[a-f0-9]{32}$/', $key) === 1);
    $check('未上传时使用身份头像', $service->current($user) === null);

    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Y9Zl1sAAAAASUVORK5CYII=');
    $tmp = $base . '/avatar.png';
    file_put_contents($tmp, $png);
    $saved = $service->saveUpload(['name' => 'avatar.png', 'type' => 'image/png', 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => strlen($png)], $user);
    $check('自定义头像可保存并读取', $saved['custom'] === true && str_contains($saved['url'], $key) && is_file($public . '/' . $key . '/' . basename((string) parse_url($saved['url'], PHP_URL_PATH))));
    $check('头像文件为图片', (new finfo(FILEINFO_MIME_TYPE))->file($public . '/' . $key . '/' . basename((string) parse_url($saved['url'], PHP_URL_PATH))) === 'image/png');

    $service->useRoleAvatar($user);
    $check('可恢复平台身份头像', $service->current($user) === null);

    $bad = $base . '/bad.txt';
    file_put_contents($bad, 'not an image');
    $rejected = false;
    try {
        $service->saveUpload(['name' => 'bad.txt', 'type' => 'text/plain', 'tmp_name' => $bad, 'error' => UPLOAD_ERR_OK, 'size' => 11], $user);
    } catch (Throwable $e) {
        $rejected = true;
    }
    $check('非图片文件被拒绝', $rejected);

    $tooLarge = false;
    try {
        $service->saveUpload(['name' => 'avatar.png', 'type' => 'image/png', 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => AvatarService::MAX_BYTES + 1], $user);
    } catch (Throwable $e) {
        $tooLarge = true;
    }
    $check('超过 3MB 被拒绝', $tooLarge);
} finally {
    $cleanup();
}

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
