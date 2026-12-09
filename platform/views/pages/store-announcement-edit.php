<?php
declare(strict_types=1);

/** 编辑店铺公告；归属校验通过服务层完成。 */
$storeId = MerchantContext::storeId();
$store = null;
$announcement = null;
$service = null;
if (Database::configured() && $storeId !== null) {
    $service = new StoreManagementService(Database::pdo());
    $store = $service->find($storeId);
    $id = (int) ($_GET['id'] ?? 0);
    $announcement = $service->announcement($storeId, $id);
}
if ($store === null || $announcement === null) {
    header('Location: ' . Cui::url('/seller/store'));
    return;
}
$error = Cui::flash('store_error');
echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '卖家工作台', 'href' => '/seller'], ['label' => '店铺管理', 'href' => '/seller/store'], ['label' => '编辑公告']]);
echo CuiPageHeader::render([
    'title' => '编辑公告',
    'actions' => [CuiButton::render(['label' => '返回店铺管理', 'icon' => 'back', 'href' => '/seller/store'])],
]);
if ($error !== null) { echo '<div class="alert alert-error">' . CuiHtml::e($error) . '</div>'; }
$form = '<form method="post" action="' . Cui::url('/seller/store/announcement/update') . '">' . Cui::csrfField();
$form .= '<input type="hidden" name="announcement_id" value="' . (int) $announcement['id'] . '">';
$form .= CuiField::render(['label' => '公告标题', 'name' => 'title', 'value' => (string) $announcement['title'], 'required' => true]);
$form .= CuiField::render(['label' => '公告内容', 'name' => 'body', 'type' => 'textarea', 'rows' => 5, 'value' => (string) $announcement['body']]);
$form .= '<div class="store-form-actions">' . CuiButton::render(['label' => '保存公告', 'variant' => 'primary', 'type' => 'submit']) . '<span class="muted small">状态：' . CuiHtml::e((string) $announcement['status']) . '</span></div></form>';
echo CuiCard::render(CuiCard::header('公告内容', '#' . (int) $announcement['id']) . $form);
