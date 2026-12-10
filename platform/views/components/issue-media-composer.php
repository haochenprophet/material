<?php
declare(strict_types=1);
/** 问题多媒体描述编辑器：文字正文之外的图片、视频、音频、文件、超链接。 */
$mediaAdmin = Auth::role() === 'admin';
$mediaEmbedded = $mediaEmbedded ?? false;
$mediaAccept = 'image/jpeg,image/png,image/gif,image/webp,video/mp4,video/webm,audio/mpeg,audio/wav,audio/mp4,audio/ogg,audio/aac,audio/webm,.pdf,.zip,.docx,.xlsx,.txt,.csv';
?>
<section class="issue-media-composer<?= $mediaEmbedded ? ' is-embedded' : '' ?>"<?= $mediaEmbedded ? ' aria-label="' . CuiHtml::e(te('issue.media_summary')) . '"' : ' aria-labelledby="issue-media-title"' ?>>
  <?php if (!$mediaEmbedded): ?>
  <div class="issue-media-head">
    <div>
      <h3 id="issue-media-title"><?= te('issue.media_summary') ?></h3>
      <p>除文字外，可附加图片、视频、声音、文件或超级链接；最多 9 个文件 + 5 个链接。</p>
    </div>
    <span class="issue-media-badge">可选</span>
  </div>
  <?php endif; ?>

  <div class="issue-media-drop" data-media-drop>
    <input id="issue-media-files" class="sr-only" type="file" name="media_files[]" multiple accept="<?= CuiHtml::e($mediaAccept) ?>" data-media-files>
    <label for="issue-media-files" class="issue-media-drop-label">
      <span class="issue-media-drop-icon" aria-hidden="true">＋</span>
      <b>添加图片 / 视频 / 声音 / 文件</b>
      <small>点击选择或拖入；图片 ≤8MB、声音 ≤25MB、视频 ≤50MB、文件 ≤20MB，合计 ≤100MB</small>
    </label>
  </div>
  <div class="issue-media-selected" data-media-selected aria-live="polite"></div>

  <div class="issue-media-tools">
    <button type="button" class="btn btn-sm issue-media-record" data-media-record aria-pressed="false">● 录制声音</button>
    <span class="issue-media-record-state" data-media-record-state>可直接上传音频，或现场录音</span>
  </div>

  <fieldset class="issue-media-links">
    <legend>超级链接</legend>
    <div data-media-links>
      <div class="issue-media-link-row">
        <input class="input" type="url" name="media_link_url[]" inputmode="url" placeholder="https://..." aria-label="超级链接 URL">
        <input class="input" type="text" name="media_link_title[]" maxlength="120" placeholder="链接标题（可选）" aria-label="超级链接标题">
        <button type="button" class="btn btn-sm issue-media-link-remove" data-media-link-remove aria-label="移除链接">×</button>
      </div>
    </div>
    <button type="button" class="btn btn-sm" data-media-add-link>＋ 添加链接</button>
    <p class="issue-media-help">仅接受 http(s) 链接；最多 5 个。</p>
  </fieldset>

  <?php if ($mediaAdmin): ?>
    <label class="field issue-media-visibility"><span>可见范围</span>
      <select class="input" name="media_visibility">
        <option value="public">公开（问题参与方可见）</option>
        <option value="internal">内部（仅平台处理方可见）</option>
      </select>
    </label>
  <?php endif; ?>
  <p class="issue-media-error" data-media-error role="alert" hidden></p>
</section>
<script src="<?= CuiHtml::e(Cui::asset('js/issue-media.js')) ?>" defer></script>
