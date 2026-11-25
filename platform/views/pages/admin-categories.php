<?php
declare(strict_types=1);
$base = MaterialCategory::base();
$settings = MaterialCategory::settings();
$ok = Cui::flash('category_admin_result');
$err = Cui::flash('category_admin_error');
echo CuiBreadcrumb::render([['label' => '运营后台', 'href' => '/admin/orders'], ['label' => '品类管理']]);
echo CuiPageHeader::render(['title' => '品类管理', 'subtitle' => '启停首页品类入口、调整排序；设置保存在 storage/category-settings.json。']);
if ($ok !== null) { echo '<div class="alert alert-ok">' . CuiHtml::e($ok) . '</div>'; }
if ($err !== null) { echo '<div class="alert alert-error">' . CuiHtml::e($err) . '</div>'; }
echo '<form method="post" action="' . Cui::url('/admin/categories/save') . '">' . Cui::csrfField();
echo '<div class="card"><div class="section-head"><h3>13 个品类</h3><span>取消勾选后首页/搜索/API 不再展示</span></div>';
echo '<div class="category-admin-list">';
foreach ($base as $key => $c) {
    $s = $settings[$key] ?? ['enabled' => true, 'sort' => 99];
    echo '<div class="category-admin-row">';
    echo '<label class="category-admin-check"><input type="checkbox" name="enabled[]" value="' . CuiHtml::e($key) . '"' . ($s['enabled'] ? ' checked' : '') . '><span class="cat-hub-icon" style="--cat:' . CuiHtml::e($c['color']) . ';--cat-soft:' . CuiHtml::e($c['soft']) . '">' . Cui::icon((string) $c['icon']) . '</span><div><b>' . CuiHtml::e((string) $c['name']) . '</b><span>' . CuiHtml::e((string) $c['en']) . ' · ' . number_format((int) $c['count']) . ' 样本</span></div></label>';
    echo '<label class="category-admin-sort">排序 <input class="input" type="number" min="0" max="999" name="sort[' . CuiHtml::e($key) . ']" value="' . (int) $s['sort'] . '"></label>';
    echo '<a class="link" href="' . Cui::url('/category/' . rawurlencode((string) $key)) . '" target="_blank" rel="noopener">预览 →</a>';
    echo '</div>';
}
echo '</div></div>';
echo '<div class="row" style="margin-top:10px">' . CuiButton::render(['label' => '保存设置', 'variant' => 'primary', 'type' => 'submit']) . '<a class="link" href="' . Cui::url('/') . '">查看首页</a></div>';
echo '</form>';
