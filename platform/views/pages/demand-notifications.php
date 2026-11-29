<?php
declare(strict_types=1);
/** @var array<string,mixed> $model */
$model = $model ?? ['notifications' => [], 'unread' => 0, 'viewer' => Auth::user()];
$viewer = $model['viewer'] ?? null;
$e = static fn (mixed $value): string => CuiHtml::e((string) $value);
$notice = Cui::flash('demand_notice');
$error = Cui::flash('demand_error');
echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '需求中心', 'href' => '/demands'], ['label' => '通知']]);
echo CuiPageHeader::render([
    'title' => '需求通知',
    'subtitle' => '审核、承接、报价、保证金、合同、议价和截止提醒集中在这里。',
    'actions' => [CuiButton::render(['label' => '返回需求中心', 'icon' => 'back', 'href' => '/demands'])],
]);
if ($notice !== null && $notice !== '') { echo '<div class="alert alert-ok" role="status">' . $e($notice) . '</div>'; }
if ($error !== null && $error !== '') { echo '<div class="alert alert-error" role="alert">' . $e($error) . '</div>'; }
if ($viewer === null) {
    echo CuiEmpty::render('请先登录', '登录后可查看审核、报价、保证金和合同通知。');
} else {
    echo '<div class="service-panel"><div class="section-head"><h2>通知列表</h2><span>未读 ' . (int) $model['unread'] . ' 条</span></div>';
    if ((int) $model['unread'] > 0) {
        echo '<form method="post" action="' . Cui::url('/demands/notifications/read-all') . '" class="demand-inline-form">' . Cui::csrfField()
            . CuiButton::render(['label' => '全部标为已读', 'type' => 'submit']) . '</form>';
    }
    if (($model['notifications'] ?? []) === []) {
        echo CuiEmpty::render('暂无通知', '需求审核、承接、报价等动作会产生通知。');
    } else {
        echo '<ul class="demand-notice-list">';
        foreach ($model['notifications'] as $item) {
            $unread = (string) $item['status'] === 'unread';
            echo '<li class="demand-notice-item' . ($unread ? ' is-unread' : '') . '">';
            echo '<div><b>' . $e($item['title']) . '</b><p>' . $e($item['message']) . '</p><small>' . $e($item['created_at']) . ' · ' . $e($item['notice_type']) . '</small></div>';
            echo '<div class="demand-notice-actions">';
            if ((string) $item['link'] !== '') { echo '<a class="link" href="' . $e($item['link']) . '">打开</a>'; }
            if ($unread) {
                echo '<form method="post" action="' . Cui::url('/demands/notifications/read') . '">' . Cui::csrfField()
                    . '<input type="hidden" name="id" value="' . (int) $item['id'] . '">'
                    . CuiButton::render(['label' => '标为已读', 'type' => 'submit']) . '</form>';
            }
            echo '</div></li>';
        }
        echo '</ul>';
    }
    echo '</div>';
}
