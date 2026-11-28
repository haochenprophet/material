<?php
declare(strict_types=1);

/**
 * 文件预览页：文本/CSV 服务端渲染；图片/PDF 通过 /files/raw 内联。
 * 所有文件内容都按纯文本转义输出，绝不作为 HTML 渲染。
 */
$notice = Cui::flash('file_notice');
$error = Cui::flash('file_error');
$name = (string) ($fileInfo['original_name'] ?? '文件');
$size = (int) ($fileInfo['size_bytes'] ?? 0);
$version = (int) ($fileInfo['version'] ?? 1);
$mime = (string) ($fileInfo['mime_type'] ?? '');
$category = FilePolicy::categoryLabel((string) ($fileInfo['category'] ?? 'general'));
$visibility = FilePolicy::visibilityLabel((string) ($fileInfo['visibility'] ?? 'private'));
$createdAt = (string) ($fileInfo['created_at'] ?? '');
$updatedAt = (string) ($fileInfo['updated_at'] ?? '');
$typeLabel = match ($kind) {
    'image' => '图片',
    'pdf' => 'PDF',
    'csv' => 'CSV 表格',
    'text' => '纯文本',
    'markup' => 'HTML 源文件',
    default => '其他 / 二进制',
};

$actions = [];
$actions[] = '<button type="button" class="btn btn-secondary" id="preview-close" data-preview-close data-fallback="' . CuiHtml::e(Cui::url('/files')) . '" aria-label="关闭预览并返回">✕ 关闭预览</button>';
if ($trashed) {
    $actions[] = CuiButton::render(['label' => '文件管理', 'href' => '/files']);
} else {
    if ($editUrl !== '') {
        $actions[] = CuiButton::render(['label' => '在线编辑', 'variant' => 'primary', 'href' => $editUrl, 'icon' => 'settings']);
    }
    $actions[] = CuiButton::render(['label' => '下载', 'href' => $downloadUrl, 'icon' => 'upload']);
    $actions[] = CuiButton::render(['label' => '文件管理', 'href' => '/files']);
}

echo CuiBreadcrumb::render([
    ['label' => '首页', 'href' => '/'],
    ['label' => '文件管理', 'href' => '/files'],
    ['label' => mb_strlen($name) > 24 ? mb_substr($name, 0, 24) . '…' : $name],
]);
echo CuiPageHeader::render([
    'title' => $name,
    'subtitle' => $typeLabel . ' · ' . FilePolicy::formatBytes($size) . ' · v' . $version . ' · ' . $category . ' · ' . $visibility,
    'actions' => $actions,
]);
if ($notice !== null) { echo '<div class="alert alert-ok" role="status">' . CuiHtml::e($notice) . '</div>'; }
if ($error !== null) { echo '<div class="alert alert-error" role="alert">' . CuiHtml::e($error) . '</div>'; }
if ($trashed) {
    echo '<div class="alert alert-info" role="status">该文件在回收站中，仅可查看；恢复后才可下载与编辑。</div>';
}
if ($viaShare) {
    echo '<div class="alert alert-info" role="status">你正在通过分享链接查看该文件；分享链接仅授予查看/下载权限。</div>';
}
if ($kind !== 'text' && $kind !== 'csv' && $kind !== 'image' && $kind !== 'pdf' && $kind !== 'markup') {
    echo '<div class="notice" role="status">该类型（' . CuiHtml::e($mime !== '' ? $mime : '未知') . '）不支持在线预览，请下载后用本地应用打开。</div>';
}
if ($previewError !== null) {
    echo '<div class="alert alert-error" role="alert">' . CuiHtml::e($previewError) . '</div>';
}

/* 预览主体 */
echo '<section class="service-panel" id="file-preview"><div class="section-head"><h3>预览</h3><span>' . CuiHtml::e($typeLabel) . (in_array($kind, ['text', 'csv', 'markup'], true) ? ' · 只读' : '') . '</span></div>';
if ($kind === 'image') {
    echo '<figure style="margin:0">';
    echo '<img src="' . CuiHtml::e($rawUrl) . '" alt="文件预览：' . CuiHtml::e($name) . '" style="max-width:100%;max-height:70vh;height:auto;border-radius:10px;border:1px solid #e5e5ea;background:#f8fafc">';
    echo '<figcaption class="hint">图片以原始尺寸等比缩放展示；点击 <a href="' . CuiHtml::e($rawUrl) . '" target="_blank" rel="noopener noreferrer">在新标签打开原图</a>。</figcaption>';
    echo '</figure>';
} elseif ($kind === 'pdf') {
    echo '<p class="hint">PDF 使用浏览器内置阅读器预览；若浏览器不支持内嵌，请 <a href="' . CuiHtml::e($rawUrl) . '" target="_blank" rel="noopener noreferrer">在新标签打开</a> 或下载。</p>';
    echo '<div style="position:sticky;top:8px;z-index:5;display:flex;justify-content:flex-end;margin-bottom:8px"><button type="button" class="btn btn-secondary" data-preview-close data-fallback="' . CuiHtml::e(Cui::url('/files')) . '" aria-label="关闭预览并返回">✕ 关闭预览</button></div>';
    echo '<iframe src="' . CuiHtml::e($rawUrl) . '" title="PDF 预览：' . CuiHtml::e($name) . '" style="width:100%;min-height:70vh;border:1px solid #e5e5ea;border-radius:10px;background:#fff"></iframe>';
} elseif ($kind === 'csv' && $csvPreview !== null) {
    $rows = [];
    foreach ($csvPreview['rows'] as $cells) {
        $rows[] = array_map(static fn (mixed $cell): string => CuiHtml::e((string) $cell), $cells);
    }
    $headers = [];
    foreach ($csvPreview['header'] as $index => $headerCell) {
        $headers[] = $headerCell !== '' ? $headerCell : '列 ' . ($index + 1);
    }
    if ($headers === []) { $headers = ['（空表）']; }
    echo CuiTable::render($headers, $rows, ['caption' => 'CSV 预览（前 ' . count($rows) . ' 行）']);
    if ($csvPreview['truncated']) {
        echo '<p class="hint">内容较大，仅展示前 ' . FilePreview::MAX_CSV_ROWS . ' 行、前 ' . FilePreview::MAX_CSV_COLS . ' 列；完整内容请下载文件或在线编辑。</p>';
    }
} elseif ($kind === 'text' && $textPreview !== null) {
    echo '<pre aria-label="文件内容" style="margin:0;padding:14px;background:#0f172a;color:#e2e8f0;border-radius:10px;overflow:auto;max-height:70vh;font:12px/1.7 ui-monospace,SFMono-Regular,Consolas,monospace;white-space:pre-wrap;word-break:break-word">' . CuiHtml::e((string) $textPreview['text']) . '</pre>';
    echo '<p class="hint">' . (int) $textPreview['lines'] . ' 行 · ' . CuiHtml::e($textPreview['encoding']) . ($textPreview['truncated'] ? ' · 内容超限已截断' : '') . ' · 只读预览</p>';
} elseif ($kind === 'markup' && $textPreview !== null) {
    echo '<pre aria-label="HTML 源文件内容（转义）" style="margin:0;padding:14px;background:#0f172a;color:#e2e8f0;border-radius:10px;overflow:auto;max-height:70vh;font:12px/1.7 ui-monospace,SFMono-Regular,Consolas,monospace;white-space:pre-wrap;word-break:break-word">' . CuiHtml::e((string) $textPreview['text']) . '</pre>';
    echo '<p class="hint">HTML 源文件仅转义展示，浏览器不会执行；如需查看排版效果请下载后用本地应用打开。' . (int) $textPreview['lines'] . ' 行' . ($textPreview['truncated'] ? ' · 内容超限已截断' : '') . '</p>';
} elseif ($kind === 'csv' && $previewError === null) {
    echo '<p class="hint">CSV 内容为空或无法解析。</p>';
} else {
    echo '<div class="notice" role="status">无可显示的在线预览内容。可点击右上角“下载”获取原文件。</div>';
}
echo '</section>';

/* 元数据 */
$metaRows = [
    ['文件大小', CuiHtml::e(FilePolicy::formatBytes($size))],
    ['MIME 类型', CuiHtml::e($mime !== '' ? $mime : '—')],
    ['分类', CuiHtml::e($category)],
    ['可见性', CuiHtml::e($visibility)],
    ['当前版本', 'v' . $version],
    ['下载次数', (string) (int) ($fileInfo['download_count'] ?? 0)],
    ['SHA-256', '<code style="font-size:10.5px;word-break:break-all">' . CuiHtml::e((string) ($fileInfo['sha256'] ?? '')) . '</code>'],
    ['创建时间', CuiHtml::e($createdAt !== '' ? $createdAt : '—')],
    ['更新时间', CuiHtml::e($updatedAt !== '' ? $updatedAt : '—')],
];
echo '<section class="service-panel"><div class="section-head"><h3>元数据</h3><span>内容寻址存储</span></div><div class="kv">';
foreach ($metaRows as $row) {
    echo '<b>' . CuiHtml::e($row[0]) . '</b><span>' . $row[1] . '</span>';
}
echo '</div></section>';

if (($links ?? []) !== []) {
    echo '<section class="service-panel"><div class="section-head"><h3>关联对象</h3><span>' . count($links) . ' 个 · 文件与业务数据双向关联</span></div>';
    $linkRows = [];
    foreach ($links as $link) {
        $url = trim((string) ($link['object_url'] ?? ''));
        $label = (string) ($link['object_label'] ?? '');
        if ($label === '') { $label = FileLinkPolicy::objectLabel((string) ($link['object_type'] ?? '')) . ' ' . (string) ($link['object_id'] ?? ''); }
        $linkRows[] = [
            FileLinkPolicy::objectLabel((string) ($link['object_type'] ?? '')),
            $url !== '' ? '<a href="' . CuiHtml::e(Cui::url($url)) . '">' . CuiHtml::e($label) . '</a>' : CuiHtml::e($label),
            CuiHtml::e(FileLinkPolicy::roleLabel((string) ($link['link_role'] ?? 'attachment'))),
            (string) (int) ($link['is_primary'] ?? 0) === '1' ? '主文件' : '',
            $isOwner ? '<form method="post" action="' . Cui::url('/files/unlink') . '" style="display:inline">' . Cui::csrfField()
                . '<input type="hidden" name="file_key" value="' . CuiHtml::e((string) ($fileInfo['file_key'] ?? '')) . '">'
                . '<input type="hidden" name="object_type" value="' . CuiHtml::e((string) ($link['object_type'] ?? '')) . '">'
                . '<input type="hidden" name="object_id" value="' . CuiHtml::e((string) ($link['object_id'] ?? '')) . '">'
                . '<button class="btn btn-sm" type="submit">撤销关联</button></form>' : '—',
        ];
    }
    echo CuiTable::render(['对象类型', '对象', '用途', '标记', '操作'], $linkRows, ['class' => 'static-table']);
    echo '</section>';
}

/* 版本历史（仅所有者可见） */
if ($isOwner) {
    echo '<section class="service-panel"><div class="section-head"><h3>版本历史</h3><span>' . count($versions) . ' 个版本 · 保留不删除</span></div>';
    if ($versions === []) {
        echo '<p class="hint">暂无版本记录。</p>';
    } else {
        $rows = [];
        foreach ($versions as $v) {
            $rows[] = [
                'v' . (int) $v['version'] . ((int) $v['version'] === $version ? ' <span class="badge badge-ok">当前</span>' : ''),
                FilePolicy::formatBytes((int) $v['size_bytes']),
                '<code style="font-size:10.5px">' . CuiHtml::e(FilePreview::shortSha((string) $v['sha256'])) . '</code>',
                CuiHtml::e((string) ($v['created_at'] ?? '')),
            ];
        }
        echo CuiTable::render(['版本', '大小', 'SHA-256', '保存时间'], $rows);
    }
    echo '<p class="hint">在线编辑保存会追加新版本；旧版本内容仍按哈希保存在存储中，不覆盖、不物理删除。</p>';
    echo '</section>';
}

echo '<section class="service-panel"><div class="section-head"><h3>在线编辑说明</h3><span>参考 VSCode / WPS 的在线编辑能力</span></div>';
echo '<ul class="hint">';
echo '<li><b>已支持</b>：TXT / CSV 纯文本在线编辑（等宽字体、行号、Tab 缩进、Ctrl+S 保存、未保存提醒），保存后自动生成新版本并做并发冲突检测。</li>';
echo '<li><b>PDF / 图片</b>：浏览器内只读预览，不支持在线编辑。</li>';
echo '<li><b>Office（docx/xlsx）</b>：服务端不做 OOXML 富文本编辑；生产建议接入 OnlyOffice / Collabora Online（或 WPS 开放平台）实现多人协同与版式保真，见 <code>docs/FILE-ONLINE-EDIT.md</code>。</li>';
echo '<li>权限：只有文件所有者可以编辑；分享链接、同企业可见、公开可见均为只读。</li>';
echo '</ul></section>';
?>
<script>
(function () {
  var closing = false;
  function closePreview() {
    if (closing) { return; }
    closing = true;
    var fallback = '/files';
    var trigger = document.querySelector('[data-preview-close]');
    if (trigger && trigger.getAttribute('data-fallback')) { fallback = trigger.getAttribute('data-fallback'); }
    var ref = '';
    try { ref = document.referrer || ''; } catch (e) { ref = ''; }
    var sameOrigin = ref !== '' && ref.indexOf(window.location.origin) === 0;
    if (sameOrigin && window.history.length > 1) {
      window.history.back();
      window.setTimeout(function () { window.location.href = fallback; }, 400);
    } else {
      window.location.href = fallback;
    }
  }
  document.querySelectorAll('[data-preview-close]').forEach(function (btn) {
    btn.addEventListener('click', closePreview);
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') { closePreview(); }
  });
})();
</script>
