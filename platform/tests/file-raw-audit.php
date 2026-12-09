<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function fra_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}
$router = (string) file_get_contents(PLATFORM_PATH . '/app/Router.php');
fra_check('raw 下载写 sc_file_download', str_contains($router, '$repo->logDownload((int) ($file[\'id\']')
    && str_contains($router, "AppLog::info('file.raw'"));
fra_check('仅 attachment 计下载', str_contains($router, 'if (!$inline)') && str_contains($router, '$inline = FilePolicy::isInlineMime'));
fra_check('raw 审计含 user/share/inline', str_contains($router, "'user_id' => \$userId")
    && str_contains($router, "'share_id' => isset(\$access['share_id'])")
    && str_contains($router, "'inline' => \$inline"));

echo PHP_EOL . 'file-raw-audit 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
