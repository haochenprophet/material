<?php
declare(strict_types=1);

/** 店铺物料：上架/暂停、查看审核与库存状态。 */
$storeId = MerchantContext::storeId();
$store = null;
$service = null;
if (Database::configured() && $storeId !== null) {
    $service = new StoreManagementService(Database::pdo());
    $store = $service->find($storeId);
}
if ($store === null) {
    header('Location: ' . Cui::url('/seller/kyc'));
    return;
}
$items = $service->listings($storeId, 100);
$notice = Cui::flash('store_notice');
$error = Cui::flash('store_error');
$labels = ['listed' => '已上架', 'paused' => '已暂停', 'pending_review' => '待审核', 'rejected' => '已驳回', 'draft' => '草稿'];
$kind = ['listed' => 'ok', 'paused' => 'warn', 'pending_review' => 'warn', 'rejected' => 'warn', 'draft' => ''];
echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '卖家工作台', 'href' => '/seller'], ['label' => '店铺管理', 'href' => '/seller/store'], ['label' => '店铺物料']]);
echo CuiPageHeader::render([
    'title' => '店铺物料',
    'subtitle' => '管理本店已上架/暂停物料；审核与提报仍走原有流程，库存走店铺库存页。',
    'actions' => [CuiButton::render(['label' => '提报物料', 'icon' => 'upload', 'href' => '/seller/listings/new']), CuiButton::render(['label' => '店铺库存', 'icon' => 'box', 'href' => '/seller/store/inventory']), CuiButton::render(['label' => '返回店铺管理', 'icon' => 'back', 'href' => '/seller/store'])],
]);
if ($notice !== null) { echo '<div class="alert alert-ok">' . CuiHtml::e($notice) . '</div>'; }
if ($error !== null) { echo '<div class="alert alert-error">' . CuiHtml::e($error) . '</div>'; }
if ($items === []) {
    echo CuiEmpty::render('暂无店铺物料', '提报并上架后可以在这里暂停或恢复。', CuiButton::render(['label' => '去提报', 'href' => '/seller/listings/new']));
} else {
    $rows = [];
    foreach ($items as $item) {
        $status = (string) ($item['status'] ?? '');
        $action = '';
        if ($status === 'listed') {
            $action = '<form method="post" action="' . Cui::url('/seller/store/listing-status') . '" style="display:inline">' . Cui::csrfField() . '<input type="hidden" name="listing_id" value="' . (int) $item['id'] . '"><input type="hidden" name="status" value="paused"><button class="btn btn-sm" type="submit">暂停</button></form>';
        } elseif ($status === 'paused') {
            $action = '<form method="post" action="' . Cui::url('/seller/store/listing-status') . '" style="display:inline">' . Cui::csrfField() . '<input type="hidden" name="listing_id" value="' . (int) $item['id'] . '"><input type="hidden" name="status" value="listed"><button class="btn btn-sm" type="submit">恢复上架</button></form>';
        }
        $rows[] = [
            '<input type="checkbox" form="storeBatch" name="listing_ids[]" value="' . (int) $item['id'] . '">',
            '<code>' . CuiHtml::e((string) ($item['part_number'] ?? '')) . '</code>',
            CuiHtml::e((string) ($item['title'] ?? '')),
            ((string) ($item['price_mode'] ?? '') === 'fixed')
                ? '<form method="post" action="' . Cui::url('/seller/store/listing-price') . '" style="display:flex;gap:4px;align-items:center">' . Cui::csrfField() . '<input type="hidden" name="listing_id" value="' . (int) $item['id'] . '"><input class="input" type="number" min="0.01" step="0.01" name="price" value="' . number_format((float) ($item['price'] ?? 0), 2, '.', '') . '" style="width:100px"><button class="btn btn-sm" type="submit">改价</button></form>'
                : '¥' . number_format((float) ($item['price'] ?? 0), 2) . ' <span class="small muted">阶梯价</span>',
            number_format((float) ($item['quantity'] ?? 0), 0),
            CuiBadge::render($labels[$status] ?? $status, $kind[$status] ?? ''),
            $action,
        ];
    }
    echo '<form id="storeBatch" method="post" action="' . Cui::url('/seller/store/listing-batch') . '">' . Cui::csrfField();
    echo '<div class="filter-bar" style="margin:0 0 6px">' . CuiButton::render(['label' => '全选', 'type' => 'button', 'attrs' => ['onclick' => 'document.querySelectorAll(\'input[name="listing_ids[]"]\').forEach(c=>c.checked=true)']]) . '<select class="input" name="status"><option value="paused">暂停选中</option><option value="listed">恢复选中</option></select><button class="btn btn-primary" type="submit">批量执行</button><span class="small muted">单次最多 100 个；只处理本店已上架/已暂停物料</span></div></form>';
    echo '<div class="table-wrap">' . CuiTable::render(['选择', 'MPN', '物料', '价格', '库存', '状态', '操作'], $rows) . '</div>';
}
echo '<p class="hint">暂停只改变 listing.status，不删除数据；恢复上架前会校验有效期。买家端只展示 listed 物料。</p>';
