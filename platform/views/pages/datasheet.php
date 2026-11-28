<?php
declare(strict_types=1);

/**
 * 系统实时生成的物料规格书（可查看/可打印/可下载 HTML）。
 * 只渲染数据库已有字段；缺失字段显示「未提供」，不做推断或补造。
 *
 * 预期变量：$material、$context、$fieldRows、$title、$generatedAt、$downloadUrl、$materialUrl、
 *           $hasUploaded、$uploadedCount、$datasheetStatus。
 */
$title = (string) ($title ?? MaterialDatasheet::displayTitle($material ?? [], $context ?? []));
$generatedAt = (string) ($generatedAt ?? date('Y-m-d H:i:s'));
$hasUploaded = (bool) ($hasUploaded ?? false);
$uploadedCount = (int) ($uploadedCount ?? 0);
$rows = [];
foreach ((array) ($fieldRows ?? []) as $row) {
    $value = (bool) ($row['provided'] ?? false)
        ? CuiHtml::e((string) ($row['value'] ?? ''))
        : '<span class="muted">' . CuiHtml::e((string) ($row['value'] ?? MaterialDatasheet::MISSING)) . '</span>';
    $rows[] = [CuiHtml::e((string) ($row['label'] ?? '')), $value];
}

echo CuiBreadcrumb::render([
    ['label' => '首页', 'href' => '/'],
    ['label' => '品类寻料', 'href' => '/search'],
    ['label' => mb_strlen($title) > 24 ? mb_substr($title, 0, 24) . '…' : $title, 'href' => $materialUrl],
    ['label' => '规格书'],
]);
echo CuiPageHeader::render([
    'title' => $title . ' · 规格书',
    'subtitle' => '系统实时生成 · 依据物料数据库已有字段 · 生成时间 ' . $generatedAt,
    'actions' => [
        CuiButton::render(['label' => '下载 HTML', 'icon' => 'upload', 'href' => $downloadUrl, 'data' => ['spec-sheet' => 'download-generated']]),
        CuiButton::render(['label' => '打印 / 另存 PDF', 'type' => 'button', 'data' => ['action' => 'print-datasheet']]),
        CuiButton::render(['label' => '返回物料', 'href' => $materialUrl]),
    ],
]);

if ($hasUploaded) {
    echo '<div class="alert alert-ok" role="status">已有 ' . $uploadedCount . ' 份文件中心上传的规格书，优先使用上传文件；本页为系统生成的补充版本。</div>';
} else {
    echo '<div class="alert alert-info" role="status">暂无已上传规格书。本页为系统根据物料数据库字段实时生成的可查看/可下载规格书。</div>';
}
if (!empty($context['demo'])) {
    echo '<div class="alert alert-info" role="status">当前为演示数据（DEMO_MODE），仅用于功能演示，不代表真实物料参数。</div>';
}

echo '<section class="service-panel"><div class="section-head"><h3>规格参数</h3><span>' . count($rows) . ' 个字段 · 缺失标注「未提供」</span></div>';
echo CuiTable::render(['字段', '值'], $rows, ['class' => 'static-table', 'caption' => '数据来源：平台物料数据库；未提供字段未做推断或补造。']);
echo '</section>';

echo '<section class="service-panel"><div class="section-head"><h3>生成说明</h3><span>可审计 · 不伪造</span></div>';
echo '<ul class="hint">';
echo '<li>生成器：<code>' . CuiHtml::e(MaterialDatasheet::GENERATOR) . '</code>；仅读取物料数据库已有字段，缺失字段统一显示「未提供」。</li>';
echo '<li>不推断、不补造、不外部抓取；如需权威参数，请供应商上传正式规格书（文件中心优先展示）。</li>';
echo '<li>卖家可在「提报物料」页随提报上传规格书；物料详情页也可上传并关联（角色=规格书）。</li>';
echo '<li>下载文件为独立 HTML（<code>Content-Disposition: attachment</code>），可用浏览器打开或打印为 PDF。</li>';
echo '</ul></section>';

$nonce = Cui::cspNonce();
?>
<style>
@media print {
  .app-header, .app-sidebar, .bottom-nav, .app-footer, .page-actions, .crumb, .alert { display: none !important; }
  .app-main { padding: 0 !important; max-width: none !important; }
  .service-panel { border: 0; padding: 0; }
  .data-table th { width: 180px; }
}
</style>
<script nonce="<?= CuiHtml::e($nonce) ?>">
(function () {
  var btn = document.querySelector('[data-action="print-datasheet"]');
  if (btn) { btn.addEventListener('click', function () { window.print(); }); }
})();
</script>
