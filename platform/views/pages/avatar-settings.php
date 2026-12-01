<?php
declare(strict_types=1);

if (!Auth::check()) {
    header('Location: ' . Cui::url('/login?next=' . rawurlencode('/account/avatar')));
    return;
}
$user = Auth::user();
$roleKey = CuiRoleAvatar::roleForUser(Auth::role());
$roleLabel = CuiRoleAvatar::label($roleKey);
$avatar = null;
try {
    $avatar = (new AvatarService())->current($user);
} catch (Throwable $e) {
    AppLog::warning(__FILE__, $e);
}
$notice = Cui::flash('avatar_notice');
$error = Cui::flash('avatar_error');

echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '买家中心', 'href' => '/account'], ['label' => '更换头像']]);
echo CuiPageHeader::render([
    'title' => '更换头像',
    'subtitle' => '上传自己喜欢的图片，圆形裁切后用于顶栏、账户页和评论身份。也可以恢复为平台身份头像。',
    'actions' => [CuiButton::render(['label' => '返回账户', 'icon' => 'back', 'href' => '/account'])],
]);
if (is_string($notice) && $notice !== '') { echo '<div class="alert alert-ok">' . CuiHtml::e($notice) . '</div>'; }
if (is_string($error) && $error !== '') { echo '<div class="alert alert-error">' . CuiHtml::e($error) . '</div>'; }

echo '<div class="avatar-settings-grid">';
echo '<section class="avatar-settings-main">';
echo '<div class="avatar-settings-preview">';
echo '<div id="avatarLivePreview">';
echo is_array($avatar)
    ? '<span class="user-avatar user-avatar--xl"><img src="' . CuiHtml::e((string) $avatar['url']) . '" alt="当前头像" id="avatarCurrentImage"></span>'
    : CuiRoleAvatar::render(['role' => $roleKey, 'size' => 'xl', 'label' => $roleLabel, 'title' => (string) $user['name']]);
echo '</div>';
echo '<div class="avatar-settings-copy"><b>' . CuiHtml::e((string) $user['name']) . '</b><span>' . CuiHtml::e($roleLabel) . ' · ' . CuiHtml::e((string) ($user['account'] ?? '')) . '</span><small>' . (is_array($avatar) ? '当前使用自定义头像' : '当前使用平台身份头像') . '</small></div>';
echo '</div>';

echo '<form method="post" action="' . Cui::url('/account/avatar') . '" enctype="multipart/form-data" class="avatar-upload-form">';
echo Cui::csrfField();
echo '<input type="hidden" name="action" value="upload">';
echo '<input id="avatar-file-input" type="file" name="avatar" accept="image/jpeg,image/png,image/webp,image/gif" required aria-label="选择头像图片">';
echo CuiButton::render(['label' => '上传头像', 'variant' => 'primary', 'type' => 'submit', 'icon' => 'upload']);
echo '<span class="hint">支持 JPG / PNG / WebP / GIF，最大 2MB；上传后按圆形裁切显示。</span>';
echo '</form>';
if (is_array($avatar)) {
    echo '<div class="avatar-settings-actions"><form method="post" action="' . Cui::url('/account/avatar') . '">' . Cui::csrfField()
        . '<input type="hidden" name="action" value="use_role">'
        . CuiButton::render(['label' => '恢复平台身份头像', 'type' => 'submit'])
        . '</form></div>';
}
echo '</section>';

echo '<aside class="avatar-settings-aside">';
echo '<h3>头像建议</h3>';
echo '<p>像抖音、微信、GitHub 一样，头像会出现在顶栏、账户页和评论身份中。建议使用正面、主体清晰、背景干净的方形图片，系统会自动圆形裁切。</p>';
echo '<ul><li>JPG / PNG / WebP / GIF</li><li>最大 2MB</li><li>自动圆形裁切</li><li>可随时恢复身份头像</li></ul>';
echo '<p style="margin-top:10px">当前身份：' . CuiRoleAvatar::render(['role' => $roleKey, 'size' => 'xs', 'label' => $roleLabel]) . ' ' . CuiHtml::e($roleLabel) . '</p>';
echo '</aside>';
echo '</div>';

echo '<script nonce="' . CuiHtml::e(Cui::cspNonce()) . '">';
echo "(function(){var input=document.getElementById('avatar-file-input');if(!input)return;input.addEventListener('change',function(){var f=this.files&&this.files[0];if(!f)return;var box=document.getElementById('avatarLivePreview');if(!box)return;var url=URL.createObjectURL(f);box.innerHTML='<span class=\"user-avatar user-avatar--xl\"><img src=\"'+url+'\" alt=\"头像预览\"></span>';});})();";
echo '</script>';
