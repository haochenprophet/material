<?php
declare(strict_types=1);
/** Issue detail: description, timeline, public/internal notes, assignment, SLA and links. */
$uid = Auth::check() ? (int) (Auth::id() ?? 0) : 0;
$role = Auth::role();
$repo = Database::configured() ? new PdoIssueRepository(Database::pdo()) : null;
$issue = $repo !== null ? $repo->find((int) ($id ?? 0)) : null;
if ($issue === null || $repo === null || !$repo->canView($issue, $uid, $role)) {
    CuiPage::notFound('问题不存在或无权访问');
    return;
}
$isAdmin = $role === 'admin';
$descriptionMedia = [];
if (Database::configured()) {
    try {
        $canSeeInternal = $role === 'admin' || (int) ($issue['reporter_user_id'] ?? 0) === $uid || (int) ($issue['assignee_user_id'] ?? 0) === $uid;
        $descriptionMedia = (new PdoIssueMediaRepository(Database::pdo()))->forIssue((int) $issue['id'], $canSeeInternal);
    } catch (Throwable $e) {
        AppLog::warning(__FILE__, $e);
    }
}
$returnFrom = (string) ($_GET['from'] ?? '');
$traceReturnHref = '';
$rawReturn = trim((string) ($_GET['return'] ?? ''));
if ($rawReturn !== '') {
    $safeReturn = Cui::safeInternalPath($rawReturn);
    if ($safeReturn !== '' && str_starts_with($safeReturn, '/issues/') && !str_starts_with($safeReturn, '//')) {
        $traceReturnHref = $safeReturn;
    }
}
$fromTrace = $traceReturnHref !== '';
if (!$fromTrace && $returnFrom === 'trace') { $traceReturnHref = '/issues/trace'; $fromTrace = true; }
if (!$fromTrace && $returnFrom === 'overview') { $traceReturnHref = '/issues/overview'; $fromTrace = true; }
$returnLabel = $returnFrom === 'overview' ? '← 返回全部问题一览' : '← 返回追踪表';
try { $repo->ensureTraceSeed((int) $issue['id'], $uid); } catch (Throwable $e) { AppLog::warning(__FILE__, $e); }
$workspace = $repo->tracking((int) $issue['id']);
$notes = $workspace['notes'];
$events = $workspace['events'];
$links = $workspace['links'];
$w5h2 = $workspace['w5h2'];
$traces = $workspace['traces'];
$traceSummary = $workspace['trace_summary'];
$watchers = $repo->isWatcher((int) $issue['id'], $uid);
$users = $repo->users();
$userNames = [];
foreach ($users as $u) { $userNames[(int) $u['id']] = (string) ($u['display_name'] !== '' ? $u['display_name'] : $u['email']); }
$notice = Cui::flash('issue_notice');
$error = Cui::flash('issue_error');
$sourceHref = '';
$sourceLabels = ['web' => '站内提交', 'support' => '客户服务', 'comment' => '评论', 'message' => '消息', 'order' => '订单异常', 'qc' => '质检', 'bom' => 'BOM/项目', 'api' => 'API/系统'];
$sourceLabel = $sourceLabels[(string) $issue['source_channel']] ?? (string) $issue['source_channel'];
if ((string) $issue['source_ref_type'] === 'ticket' && (int) $issue['source_ref_id'] > 0) { $sourceHref = '/support?t=' . (int) $issue['source_ref_id']; $sourceLabel = '服务工单 #' . (int) $issue['source_ref_id']; }
elseif ((string) $issue['source_ref_type'] === 'message' && (int) $issue['source_ref_id'] > 0) { $sourceHref = '/messages?c=' . (int) $issue['source_ref_id']; $sourceLabel = '消息会话 #' . (int) $issue['source_ref_id']; }
elseif ((string) $issue['source_ref_id'] !== '') { $sourceLabel .= ' / ' . (string) $issue['source_ref_id']; }
$eventLabels = ['created' => '创建问题', 'assigned' => '分派问题', 'status_changed' => '状态变更', 'priority_changed' => '优先级调整', 'note_added' => '新增回复', 'link_added' => '关联问题', 'reopened' => '重新打开', '5w2h_updated' => '更新 5W2H', 'verified' => '验证登记', 'closure_forced' => '强制关闭', 'duplicate_linked' => '标记重复', 'trace_saved' => '更新 Trace', 'trace_seeded' => '自动生成追踪项'];
echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '问题中心', 'href' => '/issues'], ['label' => (string) $issue['issue_no']]]);
require_once PLATFORM_PATH . '/views/components/issue-tabs.php';
require PLATFORM_PATH . '/views/components/issue-subnav.php';
echo CuiPageHeader::render([
    'title' => (string) $issue['title'],
    'subtitle' => (string) $issue['issue_no'] . ' · ' . $issue['type_label'] . ' · ' . $issue['scope_label'] . ' · 创建于 ' . (string) $issue['created_at'],
    'actions' => array_merge(
        $fromTrace ? [CuiButton::render(['label' => $returnLabel, 'href' => $traceReturnHref, 'variant' => 'primary'])] : [],
        [
            CuiButton::render(['label' => '追踪与闭环', 'href' => '/issues/' . (int) $issue['id'] . '/track', 'variant' => $fromTrace ? '' : 'primary']),
            CuiButton::render(['label' => '问题追踪', 'href' => '/issues/' . (int) $issue['id'] . '/trace']),
            CuiButton::render(['label' => '返回问题中心', 'href' => '/issues']),
            CuiButton::render(['label' => $watchers ? '取消关注' : '关注问题', 'href' => '#watch']),
        ]
    ),
]);
if ($notice !== null) { echo '<div class="alert alert-ok" role="status">' . CuiHtml::e($notice) . '</div>'; }
if ($error !== null) { echo '<div class="alert alert-error" role="alert">' . CuiHtml::e($error) . '</div>'; }
?>
<section class="issue-detail-grid">
  <main class="issue-detail-main">
    <div class="service-panel">
      <div class="issue-detail-badges">
        <?= CuiBadge::render((string) $issue['status_label'], $issue['state'] === 'closed' ? 'ok' : ((string) $issue['status_code'] === 'triage' ? 'warn' : 'blue')) ?>
        <?= CuiBadge::render((string) $issue['priority_label'], $issue['priority'] === 'urgent' || $issue['priority'] === 'high' ? 'danger' : 'warn') ?>
        <?= CuiBadge::render((string) $issue['severity_label'], $issue['severity'] === 'S1' ? 'danger' : 'warn') ?>
        <?php if ($issue['sla_state'] === 'breached'): ?><span class="issue-sla is-breached">SLA 超时</span><?php elseif ($issue['sla_state'] === 'at_risk'): ?><span class="issue-sla is-risk">即将超时</span><?php endif; ?>
      </div>
      <div class="comment-body issue-description"><?= RichText::html((string) $issue['description']) ?></div>
      <?php if ($descriptionMedia !== []): $issueMedia = $descriptionMedia; require PLATFORM_PATH . '/views/components/issue-media-gallery.php'; endif; ?>
      <div class="issue-source">
        <span>来源：<?= CuiHtml::e($sourceLabel) ?></span>
        <?php if ($sourceHref !== ''): ?><a href="<?= Cui::url($sourceHref) ?>">打开来源</a><?php endif; ?>
        <?php if (($issue['labels'] ?? []) !== []): ?><span class="issue-labels"><?php foreach ($issue['labels'] as $label): ?><i><?= CuiHtml::e((string) $label) ?></i><?php endforeach; ?></span><?php endif; ?>
      </div>
    </div>

    <?php
    $w5h2Comp = Issue5W2H::completeness($w5h2);
    $w5h2Closure = Issue5W2H::closureGate($w5h2);
    ?>
    <div class="service-panel issue-w5h2-summary">
      <div class="section-head issue-w5h2-head">
        <h2>5W2H 画像</h2>
        <span>完整度 <?= (int) $w5h2Comp['score'] ?>% · 闭环质量 <?= (int) $w5h2['closure_quality'] ?>%</span>
        <div class="issue-w5h2-head-actions">
          <a class="btn btn-sm btn-primary" href="<?= Cui::url('/issues/' . (int) $issue['id'] . '/track') ?>">补齐</a>
          <a class="btn btn-sm" href="<?= Cui::url('/issues/' . (int) $issue['id'] . '/trace') ?>">追踪</a>
          <a class="btn btn-sm" href="<?= Cui::url('/issues/' . (int) $issue['id'] . '/track#closure-four') ?>">闭环</a>
        </div>
      </div>
      <div class="issue-progress" role="img" aria-label="<?= te('issue.w5h2_completeness', ['p' => (int) $w5h2Comp['score']]) ?>"><span style="width:<?= max(0, min(100, (int) $w5h2Comp['score'])) ?>%"></span></div>
      <?php if ($w5h2Comp['missing_labels'] !== []): ?>
        <p class="issue-gate is-missing">待补齐：<?= CuiHtml::e(implode('、', $w5h2Comp['missing_labels'])) ?></p>
      <?php elseif (!$w5h2Closure['ok']): ?>
        <p class="issue-gate is-missing">七维已齐；闭环还缺：<?= CuiHtml::e(implode('、', $w5h2Closure['missing'])) ?></p>
      <?php else: ?>
        <p class="issue-gate is-ok">七维与闭环四要素齐全，可提交验证并关闭。</p>
      <?php endif; ?>
      <details class="issue-w5h2-view">
        <summary><b>查看 5W2H 画像</b><em>展开完整七维与闭环信息</em></summary>
        <?php $w = $w5h2; require PLATFORM_PATH . '/views/components/issue-5w2h-view.php'; ?>
      </details>
    </div>

    <?php
    $traceActive = max(0, (int) $traceSummary['total'] - (int) $traceSummary['voided']);
    $traceRate = $traceActive > 0 ? (int) round((int) $traceSummary['done'] / $traceActive * 100) : 0;
    $traceHasSeed = false;
    foreach ($traces as $traceRow) {
        if ((string) ($traceRow['remark'] ?? '') === '由问题提报自动生成') { $traceHasSeed = true; break; }
    }
    ?>
    <div class="service-panel issue-trace-summary">
      <div class="section-head"><h2>问题 Trace</h2><span>完成 <?= (int) $traceSummary['done'] ?>/<?= $traceActive ?> · 关键 <?= (int) $traceSummary['key'] ?> · 阻塞 <?= (int) $traceSummary['blocked'] ?><?= !empty($traceSummary['last_updated_at']) ? ' · 最近更新 ' . CuiHtml::e((string) $traceSummary['last_updated_at']) : '' ?></span></div>
      <div class="issue-progress" role="img" aria-label="<?= te('issue.trace_rate', ['p' => (int) $traceRate]) ?>"><span style="width:<?= max(0, min(100, $traceRate)) ?>%"></span></div>
      <?php if ($traces === []): ?>
        <p class="hint">还没有 Trace 行。用 Action / 决策 / 风险 / 证据把处理过程拆成可追踪的行。</p>
      <?php else: ?>
        <?php if ($traceHasSeed): ?><p class="hint">首条追踪项由问题提报自动生成；可继续添加处理动作、决策、风险与证据。</p><?php endif; ?>
        <div class="issue-trace-mini">
          <?php foreach (array_slice($traces, 0, 5) as $trace): ?>
            <div class="issue-trace-mini-row<?= !empty($trace['voided_at']) ? ' is-void' : '' ?>">
              <span class="trace-mini-status"><?= CuiHtml::e(PdoIssueRepository::TRACE_STATUSES[(string) $trace['status']] ?? (string) $trace['status']) ?></span>
              <b><?= CuiHtml::e((string) $trace['what_item']) ?></b>
              <span><?= CuiHtml::e((string) ($trace['who_leading'] ?? '—')) ?></span>
              <span><?= CuiHtml::e((string) ($trace['when_target'] ?? '—')) ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <div class="filter-actions">
        <a class="btn btn-sm" href="<?= Cui::url('/issues/' . (int) $issue['id'] . '/trace') ?>">打开 Trace 表格</a>
      </div>
    </div>

    <div class="service-panel" id="issue-timeline">
      <div class="section-head"><h2>处理时间线</h2><span><?= count($notes) + count($events) ?> 条记录</span></div>
      <div class="issue-timeline">
        <?php foreach ($notes as $note): ?>
          <article class="issue-note <?= $note['note_type'] === 'internal' ? 'is-internal' : '' ?>">
            <div class="issue-note-head"><b><?= CuiHtml::e($userNames[(int) $note['user_id']] ?? ('用户 #' . (int) $note['user_id'])) ?></b><time><?= CuiHtml::e((string) $note['created_at']) ?></time><?php if ($note['note_type'] === 'internal'): ?><span class="issue-internal-badge">内部备注</span><?php endif; ?></div>
            <div class="comment-body"><?= RichText::html((string) $note['body']) ?></div>
          </article>
        <?php endforeach; ?>
        <?php if ($events !== []): ?>
          <details class="issue-events" open><summary>系统变更历史（<?= count($events) ?>）</summary>
            <?php
            $issueTimelineEvents = array_map([TimelineEvent::class, 'fromLifecycle'], $events);
            echo CuiTimeline::render($issueTimelineEvents, ['label' => '问题系统变更时间线', 'order' => 'asc', 'density' => 'compact']);
            ?>
          </details>
        <?php endif; ?>
      </div>
      <?php if ((string) $issue['state'] === 'closed'): ?>
        <div class="alert alert-warn">该问题已关闭；如需继续处理，请管理员先重新打开。</div>
      <?php else: ?>
        <form method="post" action="<?= Cui::url('/issues') ?>" class="issue-note-form">
          <?= Cui::csrfField() ?><input type="hidden" name="action" value="note"><input type="hidden" name="issue_id" value="<?= (int) $issue['id'] ?>">
          <span class="sr-only">回复内容</span>
          <?php
          $richName = 'body';
          $richValue = '';
          $richPlaceholder = '补充处理过程、证据、结果；可插入图片、声音、视频、文件或链接；内部备注不会展示给客户。';
          $richRows = 4;
          $richIssueId = (int) $issue['id'];
          $richFieldKey = 'note_body';
          $richDisabled = false;
          require PLATFORM_PATH . '/views/components/rich-editor.php';
          ?>
          <div class="issue-note-actions">
            <?php if ($isAdmin): ?><label class="check-line"><input type="checkbox" name="note_type" value="internal"> 内部备注（仅平台可见）</label><?php endif; ?>
            <button class="btn btn-primary" type="submit">发布回复</button>
          </div>
        </form>
      <?php endif; ?>
    </div>

    <?php if ($links !== []): ?>
      <div class="service-panel"><div class="section-head"><h2>关联问题</h2><span><?= count($links) ?> 条</span></div><div class="issue-links">
        <?php foreach ($links as $link): ?><a href="<?= Cui::url('/issues/' . (int) $link['linked_issue_id']) ?>"><b><?= CuiHtml::e((string) $link['issue_no']) ?></b><span><?= CuiHtml::e((string) $link['title']) ?></span><em><?= CuiHtml::e((string) $link['relation']) ?></em></a><?php endforeach; ?>
      </div></div>
    <?php endif; ?>
  </main>

  <aside class="issue-detail-side">
    <div class="service-panel">
      <div class="section-head"><h2>处理信息</h2><span><?= $isAdmin ? '可管理' : '只读' ?></span></div>
      <dl class="issue-facts">
        <dt>处理人</dt><dd><?= $issue['assignee_user_id'] ? CuiHtml::e($userNames[(int) $issue['assignee_user_id']] ?? ('用户 #' . (int) $issue['assignee_user_id'])) : '未分派' ?></dd>
        <dt>队列</dt><dd><?= CuiHtml::e((string) $issue['queue_code']) ?></dd>
        <dt>SLA 截止</dt><dd class="<?= $issue['sla_state'] === 'breached' ? 'is-breached' : '' ?>"><?= CuiHtml::e((string) ($issue['sla_due_at'] ?? '—')) ?></dd>
        <dt>首次响应</dt><dd><?= CuiHtml::e((string) ($issue['first_response_at'] ?? '—')) ?></dd>
        <dt>关闭时间</dt><dd><?= CuiHtml::e((string) ($issue['closed_at'] ?? '—')) ?></dd>
        <dt>重新打开</dt><dd><?= (int) $issue['reopen_count'] ?> 次</dd>
        <dt>5W2H 完整度</dt><dd><?= (int) $w5h2['completeness'] ?>%（<a href="<?= Cui::url('/issues/' . (int) $issue['id'] . '/track') ?>">查看 / 补齐</a>）</dd>
        <dt>问题 Trace</dt><dd>完成 <?= (int) $traceSummary['done'] ?>/<?= max(0, (int) $traceSummary['total'] - (int) $traceSummary['voided']) ?>（<a href="<?= Cui::url('/issues/' . (int) $issue['id'] . '/trace') ?>">查看 / 编辑</a>）</dd>
        <dt>闭环质量</dt><dd><?= (int) $w5h2['closure_quality'] ?>%</dd>
        <dt>关注者</dt><dd><?= $watchers ? '已关注' : '未关注' ?></dd>
      </dl>
    </div>

    <?php if ($isAdmin): ?>
      <div class="service-panel">
        <div class="section-head"><h2>状态</h2><span>状态流转受服务端校验</span></div>
        <form method="post" action="<?= Cui::url('/issues') ?>" class="issue-side-form"><?= Cui::csrfField() ?><input type="hidden" name="action" value="status"><input type="hidden" name="issue_id" value="<?= (int) $issue['id'] ?>">
          <select class="input" name="status_code"><?php foreach (PdoIssueRepository::STATUSES as $code => $meta): ?><option value="<?= CuiHtml::e($code) ?>"<?= $code === (string) $issue['status_code'] ? ' selected' : '' ?>><?= CuiHtml::e((string) $meta[0]) ?></option><?php endforeach; ?></select>
          <input class="input" name="note" placeholder="变更说明（可选）">
          <label class="check-line"><input type="checkbox" name="force" value="1"> 强制关闭（5W2H 不完整时记录审计）</label>
          <button class="btn btn-primary" type="submit">更新状态</button>
          <p class="hint">进入「已解决」前需在<a href="<?= Cui::url('/issues/' . (int) $issue['id'] . '/track') ?>">追踪与闭环</a>补齐 5W2H 与闭环四要素。</p>
        </form>
      </div>
      <div class="service-panel">
        <div class="section-head"><h2>分派</h2><span>分派后自动生成待办</span></div>
        <form method="post" action="<?= Cui::url('/issues') ?>" class="issue-side-form"><?= Cui::csrfField() ?><input type="hidden" name="action" value="assign"><input type="hidden" name="issue_id" value="<?= (int) $issue['id'] ?>">
          <select class="input" name="assignee_user_id"><option value="">选择处理人</option><?php foreach ($users as $u): ?><option value="<?= (int) $u['id'] ?>"<?= (int) $u['id'] === (int) $issue['assignee_user_id'] ? ' selected' : '' ?>><?= CuiHtml::e((string) $u['display_name']) ?></option><?php endforeach; ?></select>
          <button class="btn btn-primary" type="submit">分派</button>
        </form>
      </div>
      <div class="service-panel">
        <div class="section-head"><h2>优先级 / 严重度</h2><span>重新计算 SLA</span></div>
        <form method="post" action="<?= Cui::url('/issues') ?>" class="issue-side-form"><?= Cui::csrfField() ?><input type="hidden" name="action" value="priority"><input type="hidden" name="issue_id" value="<?= (int) $issue['id'] ?>">
          <select class="input" name="priority"><?php foreach (PdoIssueRepository::PRIORITIES as $k => $v): ?><option value="<?= CuiHtml::e($k) ?>"<?= $k === (string) $issue['priority'] ? ' selected' : '' ?>><?= CuiHtml::e($v) ?></option><?php endforeach; ?></select>
          <select class="input" name="severity"><?php foreach (PdoIssueRepository::SEVERITIES as $k => $v): ?><option value="<?= CuiHtml::e($k) ?>"<?= $k === (string) $issue['severity'] ? ' selected' : '' ?>><?= CuiHtml::e($v) ?></option><?php endforeach; ?></select>
          <button class="btn btn-primary" type="submit">保存</button>
        </form>
      </div>
      <div class="service-panel">
        <div class="section-head"><h2>关联问题</h2><span>related / blocks / duplicate</span></div>
        <form method="post" action="<?= Cui::url('/issues') ?>" class="issue-side-form"><?= Cui::csrfField() ?><input type="hidden" name="action" value="link"><input type="hidden" name="issue_id" value="<?= (int) $issue['id'] ?>">
          <input class="input" name="linked_issue_id" type="number" min="1" placeholder="关联问题 ID">
          <select class="input" name="relation"><option value="related">相关</option><option value="blocks">阻塞</option><option value="blocked_by">被阻塞</option><option value="duplicate">重复</option></select>
          <button class="btn" type="submit">添加关联</button>
        </form>
      </div>
    <?php endif; ?>
    <div class="service-panel" id="watch">
      <div class="section-head"><h2>关注</h2><span>关注后接收该问题更新</span></div>
      <form method="post" action="<?= Cui::url('/issues') ?>"><?= Cui::csrfField() ?><input type="hidden" name="action" value="watch"><input type="hidden" name="issue_id" value="<?= (int) $issue['id'] ?>"><button class="btn <?= $watchers ? '' : 'btn-primary' ?>" type="submit"><?= $watchers ? '取消关注' : '关注问题' ?></button></form>
    </div>
  </aside>
</section>
<script src="<?= CuiHtml::e(Cui::asset('js/rich-editor.js')) ?>" defer></script>
