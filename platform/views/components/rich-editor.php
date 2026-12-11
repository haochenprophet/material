<?php
declare(strict_types=1);
/** 通用富文本编辑器：颜色/字体/列表/链接/图片/视频/声音/文件。 */
$richName = (string) ($richName ?? 'content');
$richValue = (string) ($richValue ?? '');
$richPlaceholder = (string) ($richPlaceholder ?? '');
$richRows = max(2, (int) ($richRows ?? 3));
$richIssueId = (int) ($richIssueId ?? 0);
$richFieldKey = (string) ($richFieldKey ?? '');
$richDisabled = (bool) ($richDisabled ?? false);
$richCompact = (bool) ($richCompact ?? false);
$richNoUpload = (bool) ($richNoUpload ?? false);
$richUploadUrl = (string) ($richUploadUrl ?? Cui::url('/issues/media/upload'));
$richTaskKey = (string) ($richTaskKey ?? '');
$richOwnerType = (string) ($richOwnerType ?? '');
$richOwnerId = (string) ($richOwnerId ?? '');
$richId = 'rich_' . substr(hash('sha256', $richName . ':' . $richFieldKey), 0, 10);
$richInitial = RichText::html($richValue);
?>
<div class="rich-editor<?= $richDisabled ? ' is-disabled' : '' ?><?= $richCompact ? ' is-compact' : '' ?>" data-rich-editor data-issue-id="<?= $richIssueId ?>" data-field-key="<?= CuiHtml::e($richFieldKey) ?>" data-task-key="<?= CuiHtml::e($richTaskKey) ?>" data-owner-type="<?= CuiHtml::e($richOwnerType) ?>" data-owner-id="<?= CuiHtml::e($richOwnerId) ?>" data-upload-url="<?= CuiHtml::e($richUploadUrl) ?>" data-csrf="<?= CuiHtml::e(Cui::csrf()) ?>" data-max-text="4000">
  <?php if (!$richDisabled): ?>
  <div class="rich-toolbar" role="toolbar" aria-label="富文本工具栏">
    <button type="button" class="rich-btn" data-rich-cmd="bold" title="加粗" aria-label="加粗"><b>B</b></button>
    <button type="button" class="rich-btn" data-rich-cmd="italic" title="斜体" aria-label="斜体"><i>I</i></button>
    <button type="button" class="rich-btn" data-rich-cmd="underline" title="下划线" aria-label="下划线"><u>U</u></button>
    <button type="button" class="rich-btn" data-rich-cmd="strikeThrough" title="删除线" aria-label="删除线"><s>S</s></button>
    <span class="rich-sep" aria-hidden="true"></span>
    <button type="button" class="rich-btn" data-rich-cmd="insertUnorderedList" title="无序列表" aria-label="无序列表">•</button>
    <button type="button" class="rich-btn" data-rich-cmd="insertOrderedList" title="有序列表" aria-label="有序列表">1.</button>
    <button type="button" class="rich-btn" data-rich-cmd="formatBlock" data-rich-value="blockquote" title="引用" aria-label="引用">引用</button>
    <span class="rich-sep" aria-hidden="true"></span>
    <label class="rich-select-label"><span class="sr-only">字体</span>
      <select class="rich-select" data-rich-font aria-label="字体">
        <option value="">字体</option>
        <option value="Arial">Arial</option>
        <option value="Georgia">Georgia</option>
        <option value="Courier New">Courier</option>
        <option value="Microsoft YaHei">微软雅黑</option>
        <option value="PingFang SC">苹方</option>
        <option value="SimSun">宋体</option>
      </select>
    </label>
    <label class="rich-select-label"><span class="sr-only">字号</span>
      <select class="rich-select" data-rich-size aria-label="字号">
        <option value="">字号</option>
        <option value="2">小</option>
        <option value="3">正常</option>
        <option value="5">大</option>
        <option value="6">特大</option>
      </select>
    </label>
    <label class="rich-color-label" title="文字颜色"><span class="sr-only">文字颜色</span><input type="color" value="#1d1d1f" data-rich-color aria-label="文字颜色"></label>
    <button type="button" class="rich-btn" data-rich-command="removeFormat" title="清除格式" aria-label="清除格式">清除</button>
    <span class="rich-sep" aria-hidden="true"></span>
    <button type="button" class="rich-btn" data-rich-link title="插入超级链接" aria-label="插入超级链接">链接</button>
    <?php if (!$richNoUpload): ?>
    <label class="rich-upload-btn" title="插入资源">
      <span>资源</span>
      <input type="file" class="sr-only" data-rich-upload accept="image/jpeg,image/png,image/gif,image/webp,video/mp4,video/webm,audio/mpeg,audio/wav,audio/mp4,audio/ogg,audio/aac,audio/webm,application/pdf,application/zip,.docx,.xlsx,.txt,.csv">
    </label>
    <?php endif; ?>
  </div>
  <?php endif; ?>
  <div class="rich-canvas" contenteditable="<?= $richDisabled ? 'false' : 'true' ?>" role="textbox" aria-multiline="true" aria-label="<?= CuiHtml::e($richPlaceholder !== '' ? $richPlaceholder : '富文本内容') ?>" data-rich-canvas data-placeholder="<?= CuiHtml::e($richPlaceholder) ?>" style="min-height:<?= $richCompact ? 34 : 22 * $richRows + 18 ?>px"><?= $richInitial ?></div>
  <textarea class="sr-only" name="<?= CuiHtml::e($richName) ?>" data-rich-input maxlength="20000"><?= CuiHtml::e($richValue) ?></textarea>
  <div class="rich-status" data-rich-status aria-live="polite"></div>
</div>
