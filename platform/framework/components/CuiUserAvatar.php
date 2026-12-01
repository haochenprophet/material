<?php
declare(strict_types=1);

/** 用户头像：优先自定义图片，否则回退到七类身份图标。 */
final class CuiUserAvatar
{
    /** @param array{id?:int|string|null,account?:string,name?:string,role?:string} $user */
    public static function render(array $user, string $size = 'sm', string $title = ''): string
    {
        $size = in_array($size, ['xs', 'sm', 'md', 'lg', 'xl'], true) ? $size : 'sm';
        $role = CuiRoleAvatar::roleForUser((string) ($user['role'] ?? 'registered'));
        $title = $title !== '' ? $title : (string) ($user['name'] ?? CuiRoleAvatar::label($role));
        try {
            $custom = (new AvatarService())->current($user);
        } catch (Throwable $e) {
            $custom = null;
        }
        if (is_array($custom)) {
            return '<span class="user-avatar user-avatar--' . $size . '">'
                . '<img src="' . CuiHtml::e((string) $custom['url']) . '" alt="' . CuiHtml::e($title) . '" loading="lazy" decoding="async"></span>';
        }
        return CuiRoleAvatar::render(['role' => $role, 'size' => $size, 'title' => $title]);
    }
}
