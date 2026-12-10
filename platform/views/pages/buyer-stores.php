<?php
declare(strict_types=1);

/** 买家关注店铺列表；取消关注复用店铺关注路由。 */
$userId = Auth::hasDatabaseIdentity() ? (int) Auth::id() : 0;
$stores = [];
$service = Database::configured() ? new StoreManagementService(Database::pdo()) : null;
if ($service !== null && $userId > 0) {
    $stores = $service->followedStores($userId);
}
$notice = Cui::flash('shop_notice');
echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '买家中心', 'href' => '/account'], ['label' => '关注']]);
echo CuiPageHeader::render([
    'title' => '关注',
    'actions' => [CuiButton::render(['label' => '店铺', 'icon' => 'box', 'href' => '/shops']), CuiButton::render(['label' => '买家中心', 'icon' => 'user', 'href' => '/account'])],
]);
if ($notice !== null) { echo '<div class="alert alert-ok">' . CuiHtml::e($notice) . '</div>'; }
if (!Auth::check()) {
    echo '<div class="alert alert-warn">登录后可查看关注的店铺。</div>';
} elseif (!Auth::hasDatabaseIdentity()) {
    echo '<div class="alert alert-warn">当前为演示账号，关注店铺需要绑定数据库账号后才能使用。</div>';
} elseif ($stores === []) {
    echo CuiEmpty::render('关注', '店铺', CuiButton::render(['label' => '店铺', 'variant' => 'primary', 'href' => '/shops']));
} else {
    echo '<div class="shop-list">';
    foreach ($stores as $store) {
        echo '<article class="shop-card"><div class="shop-card-head"><div><span class="cat-kicker">' . CuiHtml::e((string) ($store['grade'] ?? 'NA')) . ' · ' . (int) ($store['score'] ?? 0) . '</span><h3>' . CuiHtml::e((string) $store['name']) . '</h3></div>';
        if ((string) ($store['logo'] ?? '') !== '') { echo '<img src="' . CuiHtml::e((string) $store['logo']) . '" alt="" style="width:42px;height:42px;border-radius:10px;object-fit:cover">'; }
        echo '</div><p class="muted small">/shop/' . CuiHtml::e((string) $store['slug']) . ' · ★ ' . number_format((float) ($store['rating'] ?? 0), 1) . '</p><div class="shop-actions">' . CuiButton::render(['label' => '店铺', 'href' => '/shop/' . rawurlencode((string) $store['slug'])]) . '<form method="post" action="' . Cui::url('/shop/' . rawurlencode((string) $store['slug']) . '/follow') . '" style="display:inline">' . Cui::csrfField() . '<input type="hidden" name="return" value="/buyer/stores"><button class="btn btn-sm" type="submit">取消</button></form></div></article>';
    }
    echo '</div>';
}
