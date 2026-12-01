<?php
declare(strict_types=1);

/**
 * 身份头像：平台七类主体的轻量 SVG 头像图标。
 *
 * 设计参考抖音「我 → 编辑资料 → 头像」的圆形头像 / 渐变身份识别思路：
 * - 始终圆形，保证列表、评论、顶栏一致；
 * - 不同身份使用不同渐变与主体图形，远看可区分、近看有细节；
 * - 纯内联 SVG，不依赖外部图片、字体或第三方图标库；
 * - 提供 xs / sm / md / lg / xl 五档，适配顶栏、评论、选择器和展示页。
 */
final class CuiRoleAvatar
{
    /** @var array<string, string> */
    private const LABELS = [
        'buyer'      => '买家',
        'seller'     => '卖家',
        'merchant'   => '商家',
        'enterprise' => '企业',
        'registered' => '注册用户',
        'individual' => '个人',
        'legal'      => '法人',
    ];

    /** @var array<string, string> */
    private const LABELS_EN = [
        'buyer'      => 'Buyer',
        'seller'     => 'Seller',
        'merchant'   => 'Merchant',
        'enterprise' => 'Enterprise',
        'registered' => 'Registered user',
        'individual' => 'Individual',
        'legal'      => 'Legal person',
    ];

    /** @var array<string, array{0:string,1:string}> */
    private const GRADIENTS = [
        'buyer'      => ['#1d4ed8', '#38bdf8'],
        'seller'     => ['#ea580c', '#fbbf24'],
        'merchant'   => ['#0f766e', '#2dd4bf'],
        'enterprise' => ['#4338ca', '#8b5cf6'],
        'registered' => ['#475569', '#94a3b8'],
        'individual' => ['#be185d', '#fb7185'],
        'legal'      => ['#6d28d9', '#c084fc'],
    ];

    /** @var array<string, string> 24x24 线性图标，居中缩放到 64x64 画布。 */
    private const ICONS = [
        'buyer'      => '<path d="M6 8h12l-1.1 11H7.1L6 8z"/><path d="M9 8V6.2A3 3 0 0 1 15 6.2V8"/><path d="M9.5 12.5h5"/>',
        'seller'     => '<path d="M4.2 10l1.9-5h11.8l1.9 5"/><path d="M5.2 10v9.2h13.6V10"/><path d="M8.7 19.2v-4.8h6.6v4.8"/><path d="M4.2 10h15.6"/>',
        'merchant'   => '<path d="M5.2 9.2h13.6v10H5.2z"/><path d="M3.4 9.2L6.2 4.8h11.6l2.8 4.4"/><path d="M9 19.2v-4h6v4"/><path d="M8.3 6.6v2M15.7 6.6v2"/>',
        'enterprise' => '<path d="M6.4 20V6.2h11.2V20"/><path d="M4 20h16"/><path d="M9.2 9.2h2M12.8 9.2h2M9.2 12.8h2M12.8 12.8h2"/><path d="M10 20v-3.6h4V20"/>',
        'registered' => '<circle cx="12" cy="8" r="3.2"/><path d="M5 20c0-3.7 3.1-5.5 7-5.5 1.5 0 2.9.3 4 .9"/><path d="M15.8 17.3l1.5 1.5 2.7-3"/>',
        'individual' => '<circle cx="12" cy="8" r="3.5"/><path d="M5 20c0-3.7 3.1-5.5 7-5.5s7 1.8 7 5.5"/><path d="M18.8 6.2l.5 1.3 1.3.5-1.3.5-.5 1.3-.5-1.3-1.3-.5 1.3-.5.5-1.3z" fill="#fff" stroke="none"/>',
        'legal'      => '<path d="M12 4.2v15.2"/><path d="M8 19.4h8"/><path d="M5 8.2h14"/><path d="M5 8.2l-2 5h4l-2-5zM19 8.2l-2 5h4l-2-5z"/><path d="M9.6 4.2h4.8"/>',
    ];

    /** @var array<int, string> */
    private const SIZES = ['xs', 'sm', 'md', 'lg', 'xl'];

    private static int $seq = 0;

    public static function label(string $role): string
    {
        $role = self::normalize($role);
        $locale = I18n::locale();
        if (!in_array($locale, ['zh-CN', 'ja-JP', 'ko-KR'], true)) {
            return self::LABELS_EN[$role];
        }
        return self::LABELS[$role];
    }

    /** 把 RBAC 角色映射到身份头像；管理员使用企业头像，质检/财务使用注册用户头像。 */
    public static function roleForUser(string $role): string
    {
        return match (strtolower(trim($role))) {
            'buyer' => 'buyer',
            'seller' => 'seller',
            'merchant' => 'merchant',
            'enterprise' => 'enterprise',
            'legal' => 'legal',
            'individual' => 'individual',
            'admin' => 'enterprise',
            'qc', 'finance' => 'registered',
            default => 'registered',
        };
    }

    /**
     * @param array{role?:string,size?:string,title?:string,label?:string,class?:string} $o
     */
    public static function render(array $o = []): string
    {
        $role = self::normalize((string) ($o['role'] ?? 'registered'));
        $size = strtolower((string) ($o['size'] ?? 'md'));
        if (!in_array($size, self::SIZES, true)) {
            $size = 'md';
        }
        $label = trim((string) ($o['label'] ?? '')) !== '' ? (string) $o['label'] : self::label($role);
        $title = trim((string) ($o['title'] ?? '')) !== '' ? (string) $o['title'] : $label;
        $extraClass = trim((string) ($o['class'] ?? ''));
        [$from, $to] = self::GRADIENTS[$role];
        $id = 'ra-grad-' . (++self::$seq);
        $path = self::ICONS[$role];

        $class = trim('role-avatar role-avatar--' . $role . ' role-avatar--' . $size . ' ' . $extraClass);
        return '<span class="' . CuiHtml::e($class) . '" data-role="' . CuiHtml::e($role) . '" role="img" aria-label="' . CuiHtml::e($title) . '" title="' . CuiHtml::e($title) . '">'
            . '<svg viewBox="0 0 64 64" aria-hidden="true" focusable="false">'
            . '<defs><linearGradient id="' . $id . '" x1="6" y1="4" x2="58" y2="61" gradientUnits="userSpaceOnUse">'
            . '<stop offset="0" stop-color="' . CuiHtml::e($from) . '"/><stop offset="1" stop-color="' . CuiHtml::e($to) . '"/>'
            . '</linearGradient></defs>'
            . '<circle cx="32" cy="32" r="30" fill="url(#' . $id . ')"/>'
            . '<circle cx="32" cy="32" r="30" fill="none" stroke="rgba(255,255,255,.55)" stroke-width="1.6"/>'
            . '<circle cx="32" cy="32" r="25.5" fill="rgba(255,255,255,.10)"/>'
            . '<g fill="none" stroke="#fff" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" transform="translate(15.2 14.6) scale(1.4)">' . $path . '</g>'
            . '<circle cx="50" cy="50" r="7.2" fill="#fff" opacity=".96"/>'
            . '<path d="M46.8 50.1l2 2 4.1-4.4" fill="none" stroke="' . CuiHtml::e($from) . '" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/>'
            . '</svg></span>';
    }

    private static function normalize(string $role): string
    {
        $role = strtolower(trim($role));
        return isset(self::LABELS[$role]) ? $role : 'registered';
    }
}
