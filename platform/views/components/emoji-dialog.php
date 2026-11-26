<?php
declare(strict_types=1);
/** One shared emoji dialog for the main composer and every reply composer. */
?>
<dialog class="comment-emoji-dialog" id="comment-emoji-dialog" role="dialog" aria-modal="true" aria-labelledby="comment-emoji-title">
  <div class="comment-emoji-head">
    <b id="comment-emoji-title">表情</b>
    <span>共 <?= EmojiCatalog::count() ?> 个 · 点击插入光标位置</span>
    <button type="button" class="comment-emoji-close" data-emoji-close aria-label="关闭表情面板">×</button>
  </div>
  <label class="sr-only" for="comment-emoji-search">搜索表情</label>
  <input id="comment-emoji-search" class="input comment-emoji-search" type="search" placeholder="搜索：价格、物流、质量、感谢…" autocomplete="off" data-emoji-search>
  <div class="comment-emoji-recent" data-emoji-recent hidden>
    <p class="comment-emoji-category">最近使用</p>
    <div class="comment-emoji-grid" data-emoji-recent-grid></div>
  </div>
  <div class="comment-emoji-tabs" role="tablist" aria-label="表情分类">
    <button type="button" class="comment-emoji-tab is-active" role="tab" aria-selected="true" data-emoji-tab="all">全部</button>
    <?php foreach (EmojiCatalog::categories() as $emojiKey => $emojiCategory): ?>
      <button type="button" class="comment-emoji-tab" role="tab" aria-selected="false" data-emoji-tab="<?= CuiHtml::e($emojiKey) ?>"><?= CuiHtml::e($emojiCategory['label']) ?></button>
    <?php endforeach; ?>
  </div>
  <div class="comment-emoji-groups" data-emoji-groups>
    <?php foreach (EmojiCatalog::categories() as $emojiKey => $emojiCategory): ?>
      <div class="comment-emoji-group" data-emoji-group="<?= CuiHtml::e($emojiKey) ?>">
        <p class="comment-emoji-category"><?= CuiHtml::e($emojiCategory['icon'] . ' ' . $emojiCategory['label']) ?></p>
        <div class="comment-emoji-grid">
          <?php foreach ($emojiCategory['items'] as $emoji): ?>
            <button type="button" class="comment-emoji" data-emoji="<?= CuiHtml::e($emoji['emoji']) ?>" data-label="<?= CuiHtml::e($emoji['label']) ?>" data-keywords="<?= CuiHtml::e($emoji['keywords']) ?>" aria-label="插入<?= CuiHtml::e($emoji['label']) ?>"><?= CuiHtml::e($emoji['emoji']) ?></button>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endforeach; ?>
    <p class="comment-emoji-none" data-emoji-none hidden>没有匹配的表情，试试「价格」「物流」「质量」。</p>
  </div>
</dialog>
