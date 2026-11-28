<?php
declare(strict_types=1);

/**
 * 物料规格书面板（详情页）：
 * - 文件中心已上传规格书优先（查看/下载跳 /files/view、/files/download）；
 * - 兼容历史 material_attachment / datasheet_url；
 * - 没有已上传规格书时提供系统实时生成版，并明确提示「暂无已上传规格书」。
 *
 * 预期变量：$datasheet（MaterialDatasheet::panelData 结果）、$dsPageUrl、$dsDownloadUrl。
 */
$uploaded = is_array($datasheet['uploaded'] ?? null) ? $datasheet['uploaded'] : [];
$legacy = is_array($datasheet['legacy'] ?? null) ? $datasheet['legacy'] : [];
$external = (string) ($datasheet['external'] ?? '');
$hasUploaded = (bool) ($datasheet['has_uploaded'] ?? false);
$generated = (bool) ($datasheet['generated'] ?? true);
$compat = (bool) ($datasheet['compat'] ?? false);
$statusLabel = $hasUploaded ? '已上传规格书' : ($compat ? '历史资料兼容' : '暂无已上传规格书');
$statusBadge = $hasUploaded ? CuiBadge::render($statusLabel, 'ok') : ($compat ? CuiBadge::render($statusLabel, 'warn') : CuiBadge::render($statusLabel, ''));

echo '<section class="service-panel" id="spec-sheet">';
echo '<div class="section-head"><h3>规格书</h3><span>' . $statusBadge . ' · 文件中心优先</span></div>';
echo '<div class="buy-actions" style="margin:0 0 10px">'
    . CuiButton::render(['label' => '查看规格书', 'variant' => 'primary', 'icon' => 'file', 'href' => $dsPageUrl, 'data' => ['spec-sheet' => 'view']])
    . CuiButton::render(['label' => '下载规格书', 'icon' => 'upload', 'href' => $dsDownloadUrl, 'data' => ['spec-sheet' => 'download']])
    . '</div>';

if ($hasUploaded) {
    $rows = [];
    $specSheetReturn = '/p/' . (int) ($datasheet['listing_id'] ?? 0) . '#spec-sheet';
    foreach ($uploaded as $file) {
        $fileKey = (string) ($file['file_key'] ?? '');
        $name = (string) ($file['name'] ?? '规格书');
        $viewLink = '<a class="btn btn-sm" href="' . CuiHtml::e(Cui::url('/files/view?key=' . rawurlencode($fileKey) . '&return=' . rawurlencode($specSheetReturn))) . '" aria-label="文件中心预览：' . CuiHtml::e($name) . '">文件中心预览</a>';
        $downloadLink = '<a class="btn btn-sm" href="' . CuiHtml::e(Cui::url('/files/download?key=' . rawurlencode($fileKey))) . '" aria-label="下载规格书：' . CuiHtml::e($name) . '">下载</a>';
        $rows[] = [
            CuiHtml::e($name),
            CuiHtml::e((string) ($file['mime'] ?? '')),
            FilePolicy::formatBytes((int) ($file['size'] ?? 0)),
            (string) ($file['source'] ?? '') === 'listing' ? '提报关联' : '物料关联',
            $viewLink . ' ' . $downloadLink,
        ];
    }
    echo CuiTable::render(['规格书文件', '类型', '大小', '关联', '文件中心'], $rows, ['class' => 'static-table']);
    echo '<p class="hint">已上传规格书优先：上方「查看/下载规格书」会打开文件中心（/files/view、/files/download）；文件中心同样支持在线预览与下载审计。</p>';
} else {
    echo '<div class="alert alert-info" role="status">暂无已上传规格书。</div>';
    if ($generated) {
        echo '<p class="hint">已提供系统实时生成版：仅依据物料数据库已有字段渲染，缺失字段标注「未提供」，不推断、不补造、不外部抓取。可点击「查看规格书」在线查看或「下载规格书」导出 HTML 文件。</p>';
    }
}

if ($legacy !== [] || $external !== '') {
    echo '<div class="section-head" style="margin-top:12px"><h3 style="font-size:12.5px">历史资料兼容</h3><span>只读 · 保留不删除</span></div>';
    $rows = [];
    foreach ($legacy as $attachment) {
        $name = (string) ($attachment['name'] ?? '历史规格书');
        $kind = (bool) ($attachment['external'] ?? false) ? '外部链接' : '历史附件';
        $note = (bool) ($attachment['inline'] ?? false) ? '可在线查看' : '仅下载（HTML/Office/ZIP 不在浏览器内联执行）';
        $size = (int) ($attachment['size'] ?? 0);
        $rows[] = [CuiHtml::e($name), CuiHtml::e($kind), CuiHtml::e($note), $size > 0 ? FilePolicy::formatBytes($size) : '—'];
    }
    if ($external !== '') {
        $rows[] = [
            '<a href="' . CuiHtml::e($external) . '" target="_blank" rel="noopener noreferrer nofollow ugc" aria-label="外部数据手册（新标签打开）">' . CuiHtml::e(mb_strimwidth($external, 0, 80, '…')) . '</a>',
            '外部链接',
            '仅跳转，内容由第三方提供',
            '—',
        ];
    }
    echo CuiTable::render(['资料', '来源', '说明', '大小'], $rows, ['class' => 'static-table']);
}
echo '</section>';
