<?php
declare(strict_types=1);
/** Universal interaction bar: like / favorite / comment / share. */
$interactionType = strtolower(trim((string) ($interactionType ?? '')));
$interactionId = trim((string) ($interactionId ?? ''));
$interactionReturn = (string) ($interactionReturn ?? ($_SERVER['REQUEST_URI'] ?? '/'));
if (!str_starts_with($interactionReturn, '/') || str_starts_with($interactionReturn, '//')) { $interactionReturn = '/'; }
if ($interactionType === '' || $interactionId === '' || !isset(EntityInteractionService::TYPES[$interactionType])) { return; }
$interactionUserId = Auth::check() ? (int) (Auth::id() ?? 0) : 0;
$interactionState = null;
$interactionError = '';
if (Database::configured()) {
    try { $interactionState = (new EntityInteractionService(Database::pdo()))->state($interactionType, $interactionId, $interactionUserId); }
    catch (Throwable $e) { $interactionError = UserError::message($e, '数据读取失败'); }
} else {
    $interactionError = '数据库未配置';
}
$counts = $interactionState['counts'] ?? ['like' => 0, 'favorite' => 0, 'comment' => 0, 'share' => 0];
$viewer = $interactionState['viewer'] ?? ['like' => false, 'favorite' => false];
$loginNext = Cui::url('/login?next=' . rawurlencode($interactionReturn));
$shareUrl = Cui::flash('interaction_share');
$uid = preg_replace('/[^a-zA-Z0-9_-]/', '', $interactionType . '-' . $interactionId);
$uid = substr((string) $uid, 0, 48);
$renderButton = static function (string $action, string $label, string $glyph, bool $active, int $count) use ($interactionType, $interactionId, $interactionReturn, $interactionUserId, $loginNext, $uid): string {
    $classes = 'interaction-btn' . ($active ? ' is-active' : '');
    $body = '<span class="interaction-glyph" aria-hidden="true">' . $glyph . '</span><span class="interaction-label">' . CuiHtml::e($label) . '</span><b class="interaction-count">' . $count . '</b>';
    if ($interactionUserId < 1) {
        return '<a class="' . $classes . '" href="' . CuiHtml::e($loginNext) . '" title="登录后' . CuiHtml::e($label) . '">' . $body . '</a>';
    }
    return '<form method="post" action="' . Cui::url('/interactions/toggle') . '" class="interaction-form">' . Cui::csrfField()
        . '<input type="hidden" name="action" value="' . CuiHtml::e($action) . '"><input type="hidden" name="active" value="' . ($active ? '0' : '1') . '"><input type="hidden" name="entity_type" value="' . CuiHtml::e($interactionType) . '"><input type="hidden" name="entity_id" value="' . CuiHtml::e($interactionId) . '"><input type="hidden" name="return" value="' . CuiHtml::e($interactionReturn) . '">'
        . '<button type="submit" class="' . $classes . '" aria-pressed="' . ($active ? 'true' : 'false') . '" aria-label="' . CuiHtml::e($label . '，当前 ' . $count . ' 次') . '">' . $body . '</button></form>';
};
echo '<section class="interaction-bar" id="interactions-' . CuiHtml::e($uid) . '" aria-label="互动">';
echo '<div class="interaction-main">';
echo $renderButton('like', '点赞', '♡', (bool) $viewer['like'], (int) $counts['like']);
echo $renderButton('favorite', '收藏', '☆', (bool) $viewer['favorite'], (int) $counts['favorite']);
echo '<a class="interaction-btn" href="' . CuiHtml::e(Cui::url('/comments?entity_type=' . rawurlencode($interactionType) . '&entity_id=' . rawurlencode($interactionId))) . '"><span class="interaction-glyph" aria-hidden="true">💬</span><span class="interaction-label">评论</span><b class="interaction-count">' . (int) $counts['comment'] . '</b></a>';
if ($interactionUserId > 0) {
    echo '<form method="post" action="' . Cui::url('/interactions/share') . '" class="interaction-form">' . Cui::csrfField()
        . '<input type="hidden" name="entity_type" value="' . CuiHtml::e($interactionType) . '"><input type="hidden" name="entity_id" value="' . CuiHtml::e($interactionId) . '"><input type="hidden" name="channel" value="link"><input type="hidden" name="return" value="' . CuiHtml::e($interactionReturn) . '">'
        . '<button type="submit" class="interaction-btn" aria-label="转发，当前 ' . (int) $counts['share'] . ' 次"><span class="interaction-glyph" aria-hidden="true">↗</span><span class="interaction-label">转发</span><b class="interaction-count">' . (int) $counts['share'] . '</b></button></form>';
} else {
    echo '<a class="interaction-btn" href="' . CuiHtml::e($loginNext) . '"><span class="interaction-glyph" aria-hidden="true">↗</span><span class="interaction-label">转发</span><b class="interaction-count">' . (int) $counts['share'] . '</b></a>';
}
echo '</div>';
if ($interactionError !== '') {
    echo '<p class="interaction-note">互动暂不可用：' . CuiHtml::e($interactionError) . '</p>';
}
if ($shareUrl !== null) {
    echo '<div class="interaction-share"><label for="share-' . CuiHtml::e($uid) . '">分享链接</label><input id="share-' . CuiHtml::e($uid) . '" class="input" readonly value="' . CuiHtml::e($shareUrl) . '"><button type="button" class="btn btn-sm" data-copy-share="' . CuiHtml::e($uid) . '">复制</button></div>';
}
echo '</section>';
?>
<?php if ($shareUrl !== null): ?>
<script nonce="<?= CuiHtml::e(Cui::cspNonce()) ?>">
(function(){var b=document.querySelector('[data-copy-share="<?= CuiHtml::e($uid) ?>"]');var i=document.getElementById('share-<?= CuiHtml::e($uid) ?>');if(!b||!i)return;b.addEventListener('click',function(){var t=i.value;var done=function(){b.textContent='已复制';setTimeout(function(){b.textContent='复制';},1500);};if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(t).then(done,function(){i.select();document.execCommand('copy');done();});}else{i.select();document.execCommand('copy');done();}});})();
</script>
<?php endif; ?>
