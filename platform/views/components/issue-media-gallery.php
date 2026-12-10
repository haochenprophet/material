<?php
declare(strict_types=1);
/** 问题描述多媒体展示：图片、视频、声音、文件、超链接。 */
$mediaItems = is_array($issueMedia ?? null) ? $issueMedia : [];
if ($mediaItems === []) { return; }
$mediaCount = count($mediaItems);
?>
<section class="issue-media-gallery" aria-labelledby="issue-media-gallery-title" data-issue-media>
  <div class="issue-media-gallery-head">
    <h2 id="issue-media-gallery-title">多媒体描述 <span><?= $mediaCount ?> 项</span></h2>
    <p>问题提交时附带的图片、声音、视频、文件和链接。</p>
  </div>
  <div class="issue-media-gallery-grid">
    <?php foreach ($mediaItems as $item): ?>
      <?php
        $type = (string) ($item['media_type'] ?? 'file');
        $title = (string) ($item['title'] ?? '媒体');
        $mime = (string) ($item['mime'] ?? '');
        $size = (int) ($item['size_bytes'] ?? 0);
        $internal = (string) ($item['visibility'] ?? 'public') === 'internal';
        $url = (string) ($item['external_url'] ?? '');
        if ($url === '' && (string) ($item['storage_key'] ?? '') !== '') { $url = Cui::url('/issues/media/' . (int) $item['id']); }
        if ($url === '') { continue; }
        $sizeText = $size >= 1048576 ? round($size / 1048576, 1) . ' MB' : ($size >= 1024 ? round($size / 1024) . ' KB' : $size . ' B');
      ?>
      <?php if ($type === 'image'): ?>
        <a class="issue-media-card is-image" href="<?= CuiHtml::e($url) ?>" target="_blank" rel="noopener noreferrer" aria-label="查看图片 <?= CuiHtml::e($title) ?>">
          <img src="<?= CuiHtml::e($url) ?>" alt="<?= CuiHtml::e($title) ?>" loading="lazy">
          <span class="issue-media-card-label"><?= CuiHtml::e($title) ?><?php if ($internal): ?> · 内部<?php endif; ?></span>
        </a>
      <?php elseif ($type === 'video'): ?>
        <figure class="issue-media-card is-video">
          <video controls preload="metadata" src="<?= CuiHtml::e($url) ?>"></video>
          <figcaption><?= CuiHtml::e($title) ?><?php if ($internal): ?> · 内部<?php endif; ?></figcaption>
        </figure>
      <?php elseif ($type === 'audio'): ?>
        <figure class="issue-media-card is-audio">
          <span class="issue-media-audio-icon" aria-hidden="true">♪</span>
          <figcaption><b><?= CuiHtml::e($title) ?></b><small><?= CuiHtml::e($sizeText) ?><?php if ($internal): ?> · 内部<?php endif; ?></small></figcaption>
          <audio controls preload="metadata" src="<?= CuiHtml::e($url) ?>"></audio>
        </figure>
      <?php elseif ($type === 'link'): ?>
        <a class="issue-media-card is-link" href="<?= CuiHtml::e($url) ?>" target="_blank" rel="nofollow ugc noopener noreferrer">
          <span class="issue-media-link-mark" aria-hidden="true">↗</span>
          <span class="issue-media-link-meta"><b><?= CuiHtml::e($title) ?></b><small><?= CuiHtml::e((string) (parse_url($url, PHP_URL_HOST) ?: $url)) ?></small></span>
        </a>
      <?php else: ?>
        <a class="issue-media-card is-file" href="<?= CuiHtml::e($url) ?>" download="<?= CuiHtml::e($title) ?>" target="_blank" rel="noopener noreferrer">
          <span class="issue-media-file-icon" aria-hidden="true">▤</span>
          <span class="issue-media-file-meta"><b><?= CuiHtml::e($title) ?></b><small><?= CuiHtml::e($sizeText) ?><?php if ($internal): ?> · 内部<?php endif; ?></small></span>
        </a>
      <?php endif; ?>
    <?php endforeach; ?>
  </div>
</section>
