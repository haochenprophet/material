<?php
declare(strict_types=1);

/**
 * 身份头像组件回归：七类主体均可渲染、顶栏接入、渐变 ID 唯一、无外链图片。
 */

if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
$check = static function (string $label, bool $ok, string $detail = '') use (&$pass, &$fail): void {
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? ' (' . $detail . ')' : '') . PHP_EOL; }
};

$roles = ['buyer', 'seller', 'merchant', 'enterprise', 'registered', 'individual', 'legal'];
$all = '';
foreach ($roles as $role) {
    $html = CuiRoleAvatar::render(['role' => $role, 'size' => 'md']);
    $all .= $html;
    $check('身份头像可渲染：' . $role, str_contains($html, 'role-avatar--' . $role) && str_contains($html, '<svg') && str_contains($html, 'aria-label='));
}
$check('七类身份无外链图片', !str_contains($all, '<img') && !str_contains($all, 'http'));
$check('渐变 ID 不重复', preg_match_all('/id="(ra-grad-[^"]+)"/', $all, $m) === count($roles) && count(array_unique($m[1])) === count($roles));
$check('尺寸档位可用', str_contains(CuiRoleAvatar::render(['role' => 'buyer', 'size' => 'xl']), 'role-avatar--xl'));
$check('RBAC 角色映射', CuiRoleAvatar::roleForUser('buyer') === 'buyer' && CuiRoleAvatar::roleForUser('seller') === 'seller' && CuiRoleAvatar::roleForUser('admin') === 'enterprise' && CuiRoleAvatar::roleForUser('unknown') === 'registered');

$_SESSION['auth_user'] = ['id' => 7, 'account' => 'buyer@demo', 'name' => '李采购', 'role' => 'buyer'];
$header = CuiHeader::render();
$check('顶栏使用买家身份头像', str_contains($header, 'role-avatar--buyer') && str_contains($header, 'avatar--role'));
unset($_SESSION['auth_user']);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
