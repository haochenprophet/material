<?php
declare(strict_types=1);
$flash = Cui::flash('register');
$error = Cui::flash('register_error');
$user = Auth::user();
$next = Cui::safeInternalPath((string) ($_GET['next'] ?? '/'));
if (!str_starts_with($next, '/') || str_starts_with($next, '//')) { $next = '/'; }

echo '<div class="auth-card">';
echo '<div class="auth-brand"><em></em>' . CuiHtml::e(APP_NAME) . '</div>';
echo '<h1>注册账号</h1>';
if ($user !== null) {
    echo '<p class="muted">当前已登录：' . CuiHtml::e($user['name']) . ' · ' . CuiHtml::e(Rbac::label($user['role'])) . '</p>';
    echo '<div class="row" style="margin:12px 0">' . CuiButton::render(['label' => '进入平台', 'variant' => 'primary', 'href' => '/']) . CuiButton::render(['label' => '退出', 'href' => '/logout']) . '</div>';
    echo '</div>';
    return;
}
echo '<p class="muted">一个账号，买卖双向：注册后既可以采购物料，也可以发布供给、报价成交。商家认证与交易权限按平台流程逐步开通。</p>';
if ($flash !== null) { echo '<div class="alert alert-ok">' . CuiHtml::e($flash) . '</div>'; }
if ($error !== null) { echo '<div class="alert alert-error">' . CuiHtml::e($error) . '</div>'; }
if (!Database::configured()) {
    echo '<div class="alert alert-warn">当前未配置数据库，账号注册暂不可用；请使用演示账号体验交易流程。</div>';
    echo '<p class="auth-links"><a href="' . Cui::url('/login') . '">返回登录</a></p></div>';
    return;
}
echo '<form method="post" action="' . Cui::url('/register') . '">';
echo Cui::csrfField();
echo '<input type="hidden" name="next" value="' . CuiHtml::e($next) . '">';
echo CuiField::render(['label' => '姓名 / 联系人', 'name' => 'display_name', 'type' => 'text', 'placeholder' => '例如：李工', 'required' => true]);
echo CuiField::render(['label' => '邮箱或手机号', 'name' => 'account', 'type' => 'text', 'placeholder' => '用于登录与交易通知', 'required' => true]);
echo CuiField::render(['label' => '密码', 'name' => 'password', 'type' => 'password', 'placeholder' => '至少 8 位', 'required' => true]);
echo CuiField::render(['label' => '确认密码', 'name' => 'password_confirm', 'type' => 'password', 'placeholder' => '再次输入密码', 'required' => true]);
echo CuiButton::render(['label' => '注册并进入平台', 'variant' => 'primary', 'block' => true, 'type' => 'submit']);
echo '</form>';
echo '<p class="auth-links"><a href="' . Cui::url('/login') . '">已有账号，去登录</a> · <a href="' . Cui::url('/merchant') . '">商家入驻</a></p>';
echo '<p class="muted" style="font-size:10.5px;line-height:1.7">注册即表示同意平台交易规则；买家可卖、卖家可买，角色不是固定职能，平台以最快达成交易为目标。</p>';
echo '</div>';
