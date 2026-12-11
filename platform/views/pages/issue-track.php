<?php
declare(strict_types=1);
/** 问题追踪与闭环：5W2H 画像、SLA 风险、验证结果与闭环门禁。 */
$uid = Auth::check() ? (int) (Auth::id() ?? 0) : 0;
$role = Auth::role();
$repo = Database::configured() ? new PdoIssueRepository(Database::pdo()) : null;
$issue = $repo !== null ? $repo->find((int) ($id ?? 0)) : null;
if ($issue === null || $repo === null || !$repo->canView($issue, $uid, $role)) {
    CuiPage::notFound('问题不存在或无权访问');
    return;
}
$w = $repo->w5h2((int) $issue['id']);
$stage = Issue5W2H::stage($issue, $w);
$tracking = Issue5W2H::tracking($issue, $w);
$comp = Issue5W2H::completeness($w);
$closure = Issue5W2H::closureQuality($w);
$gate = Issue5W2H::closureGate($w);
$slaInfo = $repo->slaInfo((int) $issue['id']);
$csat = $repo->csatForIssue((int) $issue['id']);
$traceSummary = $repo->traceSummary((int) $issue['id']);
$participants = $repo->participants((int) $issue['id']);
$attachments = $repo->attachments((int) $issue['id']);
$isAdmin = $role === 'admin';
$canEditAttachments = $isAdmin || (int) $issue['reporter_user_id'] === $uid || (int) $issue['assignee_user_id'] === $uid || Auth::can('issue.create');
$canManageParticipants = $isAdmin || (int) $issue['reporter_user_id'] === $uid || (int) $issue['assignee_user_id'] === $uid;
$users = $repo->users();
$userNames = [];
foreach ($users as $u) { $userNames[(int) $u['id']] = (string) ($u['display_name'] !== '' ? $u['display_name'] : $u['email']); }
$notice = Cui::flash('issue_notice');
$error = Cui::flash('issue_error');
$fieldMeta = [
    'what_issue' => ['What · 问题是什么', 'textarea', '现象、错误码、与期望的差距'],
    'why_reason' => ['Why · 为什么发生 / 为什么重要', 'textarea', '直接原因、业务影响、不处理后果'],
    'who_reporter' => ['Who · 谁提报', 'text', '提报人/角色'],
    'who_impact' => ['Who · 谁受影响', 'textarea', '客户、订单、批次、项目'],
    'who_owner' => ['Who · 谁负责', 'text', '处理负责人'],
    'when_occurred' => ['When · 何时发生', 'datetime', ''],
    'when_detected' => ['When · 何时发现', 'datetime', ''],
    'when_expect' => ['When · 期望何时解决', 'datetime', ''],
    'where_scene' => ['Where · 发生环节', 'text', '下单、支付、发货、质检、装配…'],
    'where_object_type' => ['Where · 对象类型', 'text', 'order / batch / sku / project / contract'],
    'where_object_id' => ['Where · 对象编号', 'text', '订单号、批次号、物料号…'],
    'how_repro' => ['How · 如何复现', 'textarea', '步骤、前置条件、频率'],
    'how_action' => ['How · 如何处理', 'textarea', '处理方案、责任人、时间点'],
    'how_verify' => ['How · 如何验证', 'textarea', '验证口径、样本、通过标准'],
    'how_much_scope' => ['How much · 影响范围', 'text', '客户数、订单数、产线…'],
    'how_much_qty' => ['How much · 影响数量', 'number', ''],
    'how_much_amount' => ['How much · 影响金额（元）', 'number', ''],
    'how_much_hours' => ['How much · 已投入 / 预计工时', 'number', ''],
];
$renderTrackRich = static function (string $name, string $value, string $hint = '', int $rows = 3, bool $compact = false) use ($issue): void {
    $richName = $name;
    $richValue = $value;
    $richPlaceholder = $hint;
    $richRows = $rows;
    $richCompact = $compact;
    $richIssueId = (int) $issue['id'];
    $richFieldKey = $name;
    $richDisabled = (string) $issue['state'] === 'closed';
    require PLATFORM_PATH . '/views/components/rich-editor.php';
};
$shortFieldLabel = static function (string $label): string {
    return trim((string) preg_replace('/^(What|Why|Who|When|Where|How much|How)\s*·\s*/u', '', $label));
};
echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '问题中心', 'href' => '/issues'], ['label' => (string) $issue['issue_no'], 'href' => '/issues/' . (int) $issue['id']], ['label' => '追踪与闭环']]);
require_once PLATFORM_PATH . '/views/components/issue-tabs.php';
require PLATFORM_PATH . '/views/components/issue-subnav.php';
$statusMenuHtml = '';
if ($isAdmin && (string) $issue['state'] === 'open') {
    $statusOptions = '';
    foreach (PdoIssueRepository::STATUSES as $code => $meta) {
        $statusOptions .= '<option value="' . CuiHtml::e($code) . '"' . ($code === (string) $issue['status_code'] ? ' selected' : '') . '>' . CuiHtml::e((string) $meta[0]) . '</option>';
    }
    $slaAction = !empty($slaInfo['paused_at']) ? 'resume_sla' : 'pause_sla';
    $slaLabel = !empty($slaInfo['paused_at']) ? '恢复 SLA' : '暂停 SLA';
    $slaPlaceholder = !empty($slaInfo['paused_at']) ? '恢复原因' : '暂停原因（等待客户/物流/质检）';
    $statusMenuHtml = '<details class="page-action-menu">'
        . '<summary class="btn">更新状态</summary>'
        . '<div class="page-action-menu-panel">'
        . '<div class="page-action-menu-head"><b>更新状态</b><span>当前：' . CuiHtml::e((string) $issue['status_label']) . '</span></div>'
        . '<form method="post" action="' . Cui::url('/issues') . '" class="page-action-form">' . Cui::csrfField() . '<input type="hidden" name="action" value="status"><input type="hidden" name="issue_id" value="' . (int) $issue['id'] . '">'
        . '<select class="input" name="status_code" aria-label="目标状态">' . $statusOptions . '</select><button class="btn btn-primary btn-sm" type="submit">更新状态</button></form>'
        . '<div class="page-action-sep"></div>'
        . '<form method="post" action="' . Cui::url('/issues') . '" class="page-action-form">' . Cui::csrfField() . '<input type="hidden" name="action" value="' . $slaAction . '"><input type="hidden" name="issue_id" value="' . (int) $issue['id'] . '">'
        . '<input class="input" name="reason" placeholder="' . CuiHtml::e($slaPlaceholder) . '"><button class="btn btn-sm" type="submit">' . $slaLabel . '</button></form>'
        . '</div></details>';
}
echo CuiPageHeader::render([
    'title' => (string) $issue['title'],
    'subtitle' => (string) $issue['issue_no'] . ' · ' . $issue['type_label'] . ' · ' . $issue['scope_label'] . ' · ' . $stage['label'],
    'actions' => [
        CuiButton::render(['label' => '问题详情', 'href' => '/issues/' . (int) $issue['id']]),
        $statusMenuHtml,
        CuiButton::render(['label' => '问题追踪', 'href' => '/issues/' . (int) $issue['id'] . '/trace']),
        CuiButton::render(['label' => '问题看板', 'href' => '/issues/board']),
        CuiButton::render(['label' => '问题报告', 'href' => '/issues/report']),
    ],
]);
if ($notice !== null) { echo '<div class="alert alert-ok" role="status">' . CuiHtml::e($notice) . '</div>'; }
if ($error !== null) { echo '<div class="alert alert-error" role="alert">' . CuiHtml::e($error) . '</div>'; }
?>
<div class="issue-track-page">
<section class="service-panel issue-track-summary">
  <div class="section-head"><h2>5W2H 追踪</h2><span>当前阶段：<?= CuiHtml::e($stage['label']) ?><?= $stage['gate_ok'] ? ' · 门禁通过' : ' · 门禁未通过' ?></span></div>
  <div class="issue-track-metrics">
    <div><b><?= (int) $comp['score'] ?>%</b><span>5W2H 完整度</span></div>
    <div><b><?= (int) $closure['score'] ?>%</b><span>闭环质量</span></div>
    <div><b><?= (int) $tracking['risk'] ?></b><span>风险分（<?= CuiHtml::e($tracking['risk_label']) ?>）</span></div>
    <div><b class="<?= $tracking['sla_state'] === 'breached' ? 'is-breached' : '' ?>"><?= $tracking['sla_remaining_hours'] === null ? '—' : CuiHtml::e((string) $tracking['sla_remaining_hours']) . 'h' ?></b><span>SLA 剩余</span></div>
  </div>
  <dl class="issue-facts issue-facts-inline">
    <div><dt>状态</dt><dd><?= CuiHtml::e((string) $issue['status_label']) ?></dd></div>
    <div><dt>SLA</dt><dd><?= CuiHtml::e((string) ($issue['sla_due_at'] ?? '—')) ?></dd></div>
    <div><dt>处理人</dt><dd><?= $issue['assignee_user_id'] ? CuiHtml::e($userNames[(int) $issue['assignee_user_id']] ?? ('用户 #' . (int) $issue['assignee_user_id'])) : '未分派' ?></dd></div>
    <div><dt>验证结果</dt><dd><?= CuiHtml::e(Issue5W2H::VERIFY_RESULTS[(string) $w['verify_result']] ?? (string) $w['verify_result']) ?></dd></div>
    <div><dt>问题 Trace</dt><dd>完成 <?= (int) $traceSummary['done'] ?>/<?= max(0, (int) $traceSummary['total'] - (int) $traceSummary['voided']) ?> · <a href="<?= Cui::url('/issues/' . (int) $issue['id'] . '/trace') ?>">查看 / 编辑</a></dd></div>
    <?php if ($csat !== null && !empty($csat['token']) && (string) $issue['state'] === 'closed'): ?><div><dt>满意度</dt><dd><a href="<?= Cui::url('/issues/csat?token=' . urlencode((string) $csat['token'])) ?>">邀请评价 / 查看结果</a></dd></div><?php endif; ?>
  </dl>
  <div class="issue-track-nextline">
    <div class="issue-next"><b>下一步：</b><?= CuiHtml::e($stage['next_action']) ?></div>
    <?php if ($stage['missing'] !== []): ?><div class="issue-gate-missing">待补齐：<?= CuiHtml::e(implode('、', $stage['missing'])) ?></div><?php endif; ?>
  </div>
</section>

<section class="service-panel">
  <div class="section-head"><h2>5W2H 问题画像</h2><span>七维完整度 <?= (int) $comp['score'] ?>% · 7 个维度逐行展开，每个 W / H 独占一行 · 长文本字段占满整行并提供格式工具</span><?php if ((string) $issue['state'] === 'open'): ?><button class="btn btn-primary btn-sm" type="submit" form="issue5w2hForm">保存 5W2H</button><?php endif; ?></div>
  <form method="post" action="<?= Cui::url('/issues') ?>" id="issue5w2hForm" class="issue-5w2h-form<?= (string) $issue['state'] === 'closed' ? ' is-readonly' : '' ?>">
    <?= Cui::csrfField() ?><input type="hidden" name="action" value="save_5w2h"><input type="hidden" name="issue_id" value="<?= (int) $issue['id'] ?>">
    <div class="issue-5w2h-grid">
      <?php foreach (Issue5W2H::DIMENSIONS as $dimKey => $dim): ?>
        <fieldset class="issue-dim" data-dim="<?= CuiHtml::e((string) $dimKey) ?>">
          <legend><?= CuiHtml::e((string) $dim['label']) ?><em><?= CuiHtml::e((string) $dim['hint']) ?></em></legend>
          <?php foreach ($dim['fields'] as $field): if (!isset($fieldMeta[$field])) { continue; } [$label, $kind, $hint] = $fieldMeta[$field]; $value = (string) ($w[$field] ?? ''); ?>
            <?php $wideField = $kind === 'textarea' || $kind === 'text'; ?>
            <label class="field<?= $wideField ? ' field-wide' : '' ?><?= $kind === 'text' ? ' field-rich-short' : '' ?>"><span><?= CuiHtml::e($shortFieldLabel($label)) ?></span>
              <?php if ($kind === 'textarea'): ?><?php $renderTrackRich($field, $value, $hint, 3); ?>
              <?php elseif ($kind === 'text'): ?><?php $renderTrackRich($field, $value, $hint, 2); ?>
              <?php elseif ($kind === 'datetime'): $dt = $value !== '' ? date('Y-m-d\TH:i', strtotime($value) ?: time()) : ''; ?><input class="input" type="datetime-local" name="<?= CuiHtml::e($field) ?>" value="<?= CuiHtml::e($dt) ?>">
              <?php elseif ($kind === 'number'): ?><input class="input" type="number" step="0.01" min="0" name="<?= CuiHtml::e($field) ?>" value="<?= CuiHtml::e($value) ?>">
              <?php else: ?><?php $renderTrackRich($field, $value, $hint, 1, true); ?><?php endif; ?>
            </label>
          <?php endforeach; ?>
        </fieldset>
      <?php endforeach; ?>
    </div>
    <div class="section-head section-head-sub"><h2>闭环四要素</h2><span>根因 / 纠正 / 预防 / 验证；按 1 → 4 顺序完成</span></div>
    <div class="closure-four" id="closure-four">
      <article class="closure-step">
        <div class="closure-step-head"><span class="closure-step-no">1</span><div><h3>根因分析</h3><p>为什么会发生，证据是什么</p></div></div>
        <?php $renderTrackRich('root_cause', (string) ($w['root_cause'] ?? ''), '根因分析，可插入图片、声音、视频、文件或链接', 3); ?>
      </article>
      <article class="closure-step">
        <div class="closure-step-head"><span class="closure-step-no">2</span><div><h3>纠正措施</h3><p>已经做了什么，证据在哪里</p></div></div>
        <?php $renderTrackRich('corrective_action', (string) ($w['corrective_action'] ?? ''), '纠正措施与证据', 3); ?>
      </article>
      <article class="closure-step">
        <div class="closure-step-head"><span class="closure-step-no">3</span><div><h3>预防措施</h3><p>如何防止再次发生，责任人是谁</p></div></div>
        <?php $renderTrackRich('preventive_action', (string) ($w['preventive_action'] ?? ''), '预防措施与责任人', 3); ?>
      </article>
      <article class="closure-step">
        <div class="closure-step-head"><span class="closure-step-no">4</span><div><h3>验证结果</h3><p>验证结论、样本、截图或报告</p></div></div>
        <div class="closure-step-verify">
          <label class="field"><span>验证结论</span><select class="input" name="verify_result"><?php foreach (Issue5W2H::VERIFY_RESULTS as $code => $label): ?><option value="<?= CuiHtml::e($code) ?>"<?= $code === (string) $w['verify_result'] ? ' selected' : '' ?>><?= CuiHtml::e($label) ?></option><?php endforeach; ?></select></label>
          <label class="field"><span>验证说明</span><?php $renderTrackRich('verify_note', (string) ($w['verify_note'] ?? ''), '验证口径、样本、截图或报告', 3); ?></label>
        </div>
      </article>
      <article class="closure-step closure-step-extra">
        <div class="closure-step-head"><span class="closure-step-no closure-step-no-extra">+</span><div><h3>闭环备注</h3><p>关闭依据、后续跟进</p></div></div>
        <?php $renderTrackRich('closure_note', (string) ($w['closure_note'] ?? ''), '关闭依据、后续跟进', 2); ?>
      </article>
    </div>    <div class="filter-actions">
      <?php if ((string) $issue['state'] === 'open'): ?>
        <button class="btn btn-primary" type="submit">保存 5W2H</button>
      <?php else: ?>
        <span class="hint">问题已闭环，5W2H 画像只读留档；如需修改请先重新打开。</span>
      <?php endif; ?>
      <a class="btn" href="<?= Cui::url('/issues/' . (int) $issue['id']) ?>">返回详情</a>
    </div>
  </form>
</section>

<?php if ($canEditAttachments || $canManageParticipants): ?><div class="issue-track-lower"><?php endif; ?>
<?php if ($canEditAttachments): ?>
<section class="service-panel">
  <div class="section-head"><h2>附件与证据</h2><span>图片、视频、PDF、文档；公开/内部可见</span></div>
  <?php if ($attachments === []): ?><p class="hint">还没有附件。</p><?php endif; ?>
  <div class="issue-attachments">
    <?php foreach ($attachments as $attachment): ?>
      <?php if ((string) $attachment['kind'] === 'image'): ?><a class="issue-attachment is-image" href="<?= CuiHtml::e((string) $attachment['url']) ?>" target="_blank" rel="noopener"><img src="<?= CuiHtml::e((string) $attachment['url']) ?>" alt="<?= CuiHtml::e((string) $attachment['original_name']) ?>" loading="lazy"></a>
      <?php else: ?><a class="issue-attachment" href="<?= CuiHtml::e((string) $attachment['url']) ?>" target="_blank" rel="noopener"><?= CuiHtml::e((string) $attachment['original_name']) ?><small><?= CuiHtml::e((string) $attachment['visibility']) ?> · <?= (int) $attachment['size_bytes'] ?> B</small></a><?php endif; ?>
    <?php endforeach; ?>
  </div>
  <?php if (Auth::can('issue.create') || (string) $issue['state'] === 'open'): ?>
  <form method="post" action="<?= Cui::url('/issues') ?>" enctype="multipart/form-data" class="issue-side-form issue-upload-form">
    <?= Cui::csrfField() ?><input type="hidden" name="action" value="upload_attachment"><input type="hidden" name="issue_id" value="<?= (int) $issue['id'] ?>">
    <input class="input" type="file" name="attachment" required accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm,application/pdf,application/zip,.docx,.xlsx,.txt,.csv">
    <select class="input" name="visibility"><option value="public">公开（参与方可见）</option><option value="internal">内部</option></select>
    <button class="btn btn-sm btn-primary" type="submit">上传附件</button>
  </form>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($canManageParticipants): ?>
<section class="service-panel">
  <div class="section-head"><h2>问题参与方</h2><span>协作角色只做软移除；处理人/提报人可管理</span></div>
  <?php if ($participants === []): ?><p class="hint">还没有额外参与方。</p><?php endif; ?>
  <div class="issue-participants">
    <?php foreach ($participants as $participant): ?>
      <span class="chip"><?= CuiHtml::e($userNames[(int) $participant['user_id']] ?? ('用户 #' . (int) $participant['user_id'])) ?> · <?= CuiHtml::e((string) $participant['participant_role']) ?>
        <form method="post" action="<?= Cui::url('/issues') ?>" class="issue-inline-form"><?= Cui::csrfField() ?><input type="hidden" name="action" value="participant_remove"><input type="hidden" name="issue_id" value="<?= (int) $issue['id'] ?>"><input type="hidden" name="participant_user_id" value="<?= (int) $participant['user_id'] ?>"><button class="link-button" type="submit" aria-label="暂停参与方">×</button></form>
      </span>
    <?php endforeach; ?>
  </div>
  <form method="post" action="<?= Cui::url('/issues') ?>" class="issue-side-form issue-participant-form">
    <?= Cui::csrfField() ?><input type="hidden" name="action" value="participant_add"><input type="hidden" name="issue_id" value="<?= (int) $issue['id'] ?>">
    <select class="input" name="participant_user_id" required><option value="">选择成员</option><?php foreach ($users as $u): ?><option value="<?= (int) $u['id'] ?>"><?= CuiHtml::e((string) ($u['display_name'] !== '' ? $u['display_name'] : $u['email'])) ?></option><?php endforeach; ?></select>
    <select class="input" name="participant_role"><option value="follower">跟进人</option><option value="approver">审批人</option><option value="requester">需求方</option><option value="stakeholder">干系人</option></select>
    <button class="btn btn-sm" type="submit">添加参与方</button>
  </form>
</section>
<?php endif; ?>
<?php if ($canEditAttachments || $canManageParticipants): ?></div><?php endif; ?>

<?php if ($isAdmin): ?>
<section class="service-panel">
  <div class="section-head"><h2>验证与闭环</h2><span>验证通过后才能正常关闭；管理员可强制关闭并留痕</span></div>
  <div class="verify-close-stack">
    <form method="post" action="<?= Cui::url('/issues') ?>" class="issue-side-form verify-close-card">
      <?= Cui::csrfField() ?><input type="hidden" name="action" value="verify"><input type="hidden" name="issue_id" value="<?= (int) $issue['id'] ?>">
      <div class="verify-close-head"><h3>登记验证结果</h3><p>先选择验证结论，再填写验证口径、样本与证据</p></div>
      <label class="field verify-close-field"><span>验证结论</span><select class="input" name="verify_result"><option value="passed">验证通过</option><option value="failed">验证未通过</option></select></label>
      <label class="field verify-close-field"><span>验证说明</span><?php $renderTrackRich('verify_note', '', '验证口径、样本、截图或报告', 3); ?></label>
      <button class="btn btn-primary" type="submit">登记验证</button>
    </form>
    <form method="post" action="<?= Cui::url('/issues') ?>" class="issue-side-form verify-close-card">
      <?= Cui::csrfField() ?><input type="hidden" name="action" value="close_5w2h"><input type="hidden" name="issue_id" value="<?= (int) $issue['id'] ?>">
      <div class="verify-close-head"><h3>闭环备注</h3><p>记录关闭依据、后续跟进，以及是否强制关闭</p></div>
      <label class="field verify-close-field"><span>备注内容</span><?php $renderTrackRich('closure_note', '', '关闭依据、后续跟进', 3); ?></label>
      <label class="check-line"><input type="checkbox" name="force" value="1"> 门禁未通过时强制关闭（留痕）</label>
      <button class="btn btn-primary" type="submit">闭环问题</button>
      <p class="hint">当前闭环质量 <?= (int) $closure['score'] ?>%；<?= $gate['ok'] ? '门禁已通过' : '门禁未通过：' . CuiHtml::e(implode('、', $gate['missing'])) ?></p>
    </form>
  </div>
</section>
<?php endif; ?>
</div>
<script src="<?= CuiHtml::e(Cui::asset('js/rich-editor.js')) ?>" defer></script>
