<?php
declare(strict_types=1);
/** 评论媒体渲染：图片 / 视频 / 文件 / 链接。 */
$mediaItems = is_array($media ?? null) ? $media : [];
if ($mediaItems !== []):
?>
<div class="comment-media">
  <?php foreach ($mediaItems as $m): ?>
    <?php
      $kind = (string) ($m['type'] ?? '');
      $url = (string) ($m['url'] ?? '');
      $local = str_starts_with($url, '/uploads/comments/');
      $remote = filter_var($url, FILTER_VALIDATE_URL) !== false && preg_match('#^https?://#i', $url) === 1;
      if (!$local && !$remote) { continue; }
      $name = (string) ($m['name'] ?? '');
      $size = (int) ($m['size'] ?? 0);
      $sizeText = $size >= 1048576 ? round($size / 1048576, 1) . ' MB' : ($size >= 1024 ? round($size / 1024) . ' KB' : $size . ' B');
      $host = $remote ? (string) (parse_url($url, PHP_URL_HOST) ?: '链接') : '';
    ?>
    <?php if ($kind === 'image'): ?>
      <a class="comment-media-item" href="<?= CuiHtml::e($url) ?>" target="_blank" rel="noopener noreferrer"><img src="<?= CuiHtml::e($url) ?>" alt="<?= CuiHtml::e($name !== '' ? $name : '评论图片') ?>" loading="lazy"></a>
    <?php elseif ($kind === 'video'): ?>
      <video class="comment-video" controls preload="metadata" src="<?= CuiHtml::e($url) ?>"></video>
    <?php elseif ($kind === 'file'): ?>
      <a class="comment-file" href="<?= CuiHtml::e($url) ?>" download="<?= CuiHtml::e($name !== '' ? $name : '附件') ?>" target="_blank" rel="noopener noreferrer">
        <span class="comment-file-icon" aria-hidden="true">📎</span>
        <span class="comment-file-meta"><b><?= CuiHtml::e($name !== '' ? $name : '附件') ?></b><small><?= CuiHtml::e($sizeText) ?></small></span>
        <span class="comment-file-action">下载</span>
      </a>
    <?php elseif ($kind === 'link'): ?>
      <a class="comment-link-card" href="<?= CuiHtml::e($url) ?>" target="_blank" rel="nofollow ugc noopener noreferrer">
        <span class="comment-link-icon" aria-hidden="true">🔗</span>
        <span class="comment-link-meta"><b><?= CuiHtml::e($name !== '' ? $name : $host) ?></b><small><?= CuiHtml::e($url) ?></small></span>
      </a>
    <?php endif; ?>
  <?php endforeach; ?>
</div>
<?php endif; ?>
