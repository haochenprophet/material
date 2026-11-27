<?php
declare(strict_types=1);
/** 公开满意度评价页：token 不暴露问题内部信息，只显示问题号/标题。 */
$token = (string) ($token ?? ($_GET['token'] ?? ''));
$error = $error ?? null;
if (!isset($csat)) { try { $csat = Database::configured() ? (new PdoIssueRepository(Database::pdo()))->csatByToken($token) : null; } catch (Throwable) { $csat = null; } }
$submitted = !empty($csat['submitted_at']);
echo '<section class="service-panel issue-csat-page">';
echo '<div class="section-head"><h1>问题处理满意度</h1><span>感谢反馈</span></div>';
if ($error !== null) { echo '<div class="alert alert-error" role="alert">' . CuiHtml::e((string) $error) . '</div>'; }
if ($csat === null) {
    echo '<p class="hint">评价链接无效或已过期。请回到问题详情联系处理人。</p>';
} elseif ($submitted) {
    echo '<div class="issue-csat-thanks"><b>已收到评价</b><p>评分：' . (int) $csat['score'] . ' / 5</p><p>感谢你帮助我们改进问题处理。</p></div>';
} else {
    echo '<p class="hint">' . CuiHtml::e((string) ($csat['issue_no'] ?? '')) . ' · ' . CuiHtml::e((string) ($csat['title'] ?? '')) . '</p>';
    echo '<form method="post" action="' . Cui::url('/issues/csat') . '" class="issue-csat-form">' . Cui::csrfField();
    echo '<input type="hidden" name="token" value="' . CuiHtml::e($token) . '">';
    echo '<label class="field"><span>本次问题处理满意度</span><select class="input" name="score" required>';
    foreach ([5 => '5 · 非常满意', 4 => '4 · 满意', 3 => '3 · 一般', 2 => '2 · 不满意', 1 => '1 · 非常不满意'] as $score => $label) {
        echo '<option value="' . $score . '">' . CuiHtml::e($label) . '</option>';
    }
    echo '</select></label>';
    echo '<label class="field"><span>补充意见（可选）</span><textarea class="input" name="comment" rows="3" maxlength="2000"></textarea></label>';
    echo '<button class="btn btn-primary" type="submit">提交评价</button></form>';
}
echo '</section>';
