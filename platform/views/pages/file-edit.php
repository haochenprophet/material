<?php
declare(strict_types=1);

/**
 * 在线文本编辑器（TXT / CSV）：等宽字体 + 行号 + Tab 缩进 + Ctrl+S + 未保存提醒。
 * 无第三方依赖；禁用 JS 时表单仍可直接提交（textarea + 保存按钮）。
 */
$name = (string) ($fileInfo['original_name'] ?? '文件');
$size = (int) ($fileInfo['size_bytes'] ?? 0);
$version = (int) ($fileInfo['version'] ?? 1);
$charCount = mb_strlen($content);
$lineCount = $content === '' ? 1 : substr_count($content, "\n") + 1;
$editorId = 'file-editor-content';

echo CuiBreadcrumb::render([
    ['label' => '首页', 'href' => '/'],
    ['label' => '文件管理', 'href' => '/files'],
    ['label' => mb_strlen($name) > 20 ? mb_substr($name, 0, 20) . '…' : $name, 'href' => $viewUrl],
    ['label' => '编辑'],
]);
echo CuiPageHeader::render([
    'title' => '编辑：' . $name,
    'subtitle' => $language . ' · ' . FilePolicy::formatBytes($size) . ' · v' . $version . ' · 保存后生成新版本',
    'actions' => [
        CuiButton::render(['label' => '预览', 'href' => $viewUrl]),
        CuiButton::render(['label' => '下载', 'href' => $downloadUrl]),
        CuiButton::render(['label' => '文件管理', 'href' => '/files']),
    ],
]);
if ($notice !== null) { echo '<div class="alert alert-ok" role="status">' . CuiHtml::e($notice) . '</div>'; }
if ($error !== null) { echo '<div class="alert alert-error" role="alert">' . CuiHtml::e($error) . '</div>'; }

if ($blocked !== null) {
    echo '<section class="service-panel"><div class="alert alert-error" role="alert">' . CuiHtml::e($blocked) . '</div>';
    echo '<p class="hint"><a href="' . CuiHtml::e($viewUrl) . '">返回预览</a> · <a href="' . Cui::url('/files') . '">文件管理</a></p></section>';
    return;
}

echo '<section class="service-panel">';
echo '<div class="section-head"><h3>在线编辑</h3><span id="editor-status" role="status" aria-live="polite">已就绪</span></div>';
echo '<form method="post" action="' . Cui::url('/files/edit') . '" id="file-editor-form">' . Cui::csrfField();
echo '<input type="hidden" name="file_key" value="' . CuiHtml::e((string) $fileInfo['file_key']) . '">';
echo '<input type="hidden" name="base_sha256" value="' . CuiHtml::e($baseSha) . '">';
echo '<div class="row" style="gap:8px;flex-wrap:wrap;margin-bottom:8px">';
echo CuiButton::render(['label' => '保存', 'variant' => 'primary', 'type' => 'submit', 'icon' => 'check']);
echo '<a class="btn btn-ghost" href="' . CuiHtml::e($viewUrl) . '">取消</a>';
echo '<span class="hint" style="margin:0 0 0 auto">快捷键：Ctrl / ⌘ + S 保存 · Tab 缩进两空格</span>';
echo '</div>';
echo '<div id="file-editor-shell" style="display:flex;border:1px solid #334155;border-radius:10px;overflow:hidden;background:#0f172a">';
echo '<pre id="file-editor-gutter" aria-hidden="true" style="margin:0;padding:12px 8px;background:#0b1220;color:#64748b;font:12px/1.6 ui-monospace,SFMono-Regular,Consolas,monospace;text-align:right;user-select:none;overflow:hidden;max-height:64vh"></pre>';
echo '<textarea id="' . $editorId . '" name="content" class="input" spellcheck="false" wrap="off" aria-describedby="editor-help" aria-label="文件内容" style="flex:1;min-height:64vh;max-height:64vh;margin:0;border:0;border-radius:0;background:#0f172a;color:#e2e8f0;font:12px/1.6 ui-monospace,SFMono-Regular,Consolas,monospace;padding:12px;resize:none;overflow:auto;white-space:pre">' . CuiHtml::e($content) . '</textarea>';
echo '</div>';
echo '<p id="editor-help" class="hint">当前 ' . $lineCount . ' 行 / ' . $charCount . ' 字符（保存上限 ' . FilePolicy::formatBytes($maxBytes) . '）。保存不会覆盖历史版本；若文件已被其他会话修改，会提示刷新以避免覆盖。</p>';
echo '<noscript><div class="alert alert-info">当前浏览器未启用 JavaScript：可直接点击“保存”提交，行号、快捷键与未保存提醒不可用。</div></noscript>';
echo '</form></section>';

echo '<section class="service-panel"><div class="section-head"><h3>编辑器说明</h3><span>服务端版本化保存</span></div>';
echo '<ul class="hint">';
echo '<li>保存后内容按 SHA-256 内容寻址写入磁盘，并追加一条 <code>sc_file_version</code> 版本记录；旧版本保留、不覆盖、不物理删除。</li>';
echo '<li>并发控制：提交时携带打开页面时的哈希基线，若文件已被其他会话修改则拒绝保存并提示刷新。</li>';
echo '<li>权限：仅文件所有者可编辑；分享链接与同企业/公开可见均为只读。</li>';
echo '<li>Office/PDF 富文本编辑未启用，生产可接入 OnlyOffice / Collabora Online（WPS 兼容），见 <code>docs/FILE-ONLINE-EDIT.md</code>。</li>';
echo '</ul></section>';

$nonce = Cui::cspNonce();
?>
<script nonce="<?= CuiHtml::e($nonce) ?>">
(function () {
  var form = document.getElementById('file-editor-form');
  var area = document.getElementById('<?= $editorId ?>');
  if (!form || !area) { return; }
  var gutter = document.getElementById('file-editor-gutter');
  var status = document.getElementById('editor-status');
  var dirty = false;
  var MAX_GUTTER_LINES = 5000;

  function renderGutter() {
    if (!gutter) { return; }
    var lines = area.value.split('\n').length;
    var out = [];
    var limit = Math.min(lines, MAX_GUTTER_LINES);
    for (var i = 1; i <= limit; i++) { out.push(i); }
    if (lines > MAX_GUTTER_LINES) { out.push('…'); }
    gutter.textContent = out.join('\n');
    gutter.scrollTop = area.scrollTop;
  }
  function markDirty() {
    if (!dirty) {
      dirty = true;
      if (status) { status.textContent = '有未保存修改'; }
    }
  }
  function updateStatus() {
    var lines = area.value.split('\n').length;
    if (dirty && status) { status.textContent = '有未保存修改 · ' + lines + ' 行'; }
  }
  area.addEventListener('input', function () { markDirty(); renderGutter(); updateStatus(); });
  area.addEventListener('scroll', function () { if (gutter) { gutter.scrollTop = area.scrollTop; } });
  area.addEventListener('keydown', function (event) {
    if (event.key === 'Tab' && !event.ctrlKey && !event.metaKey && !event.altKey) {
      event.preventDefault();
      var start = area.selectionStart;
      var end = area.selectionEnd;
      area.value = area.value.slice(0, start) + '  ' + area.value.slice(end);
      area.selectionStart = area.selectionEnd = start + 2;
      area.dispatchEvent(new Event('input'));
      return;
    }
    if ((event.ctrlKey || event.metaKey) && (event.key === 's' || event.key === 'S')) {
      event.preventDefault();
      form.submit();
    }
  });
  form.addEventListener('submit', function () { dirty = false; });
  window.addEventListener('beforeunload', function (event) {
    if (!dirty) { return; }
    event.preventDefault();
    event.returnValue = '';
  });
  renderGutter();
})();
</script>
