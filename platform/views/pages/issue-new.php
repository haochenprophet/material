<?php
declare(strict_types=1);
/** 提报问题：5W2H 结构化表单（分区卡片 + 实时完整度 + 相似问题提示）。 */
$uid = Auth::check() ? (int) (Auth::id() ?? 0) : 0;
$role = Auth::role();
$notice = Cui::flash('issue_notice');
$error = Cui::flash('issue_error');
$prefillTitle = trim((string) ($_GET['title'] ?? ''));
$prefillDescription = trim((string) ($_GET['description'] ?? ''));
// 预填值是 input value / textarea 文本，正文翻译层不会处理（表单值不能被翻），
// 所以按当前语言在这里还原；英文页打开中文旧链接时也不会留中文。
$lookupTitle = $prefillTitle;
$lookupDescription = $prefillDescription;
$prefillTitle = IssuePrefill::localizeTitle($prefillTitle);
$prefillDescription = IssuePrefill::localizeDescription($prefillDescription);
$prefillType = trim((string) ($_GET['type'] ?? 'customer'));
$prefillScope = trim((string) ($_GET['scope'] ?? $role));
$prefillSource = trim((string) ($_GET['source_channel'] ?? 'web'));
$prefillRefId = trim((string) ($_GET['source_ref_id'] ?? ''));
$prefillPriority = trim((string) ($_GET['priority'] ?? 'normal'));
$prefillSeverity = trim((string) ($_GET['severity'] ?? 'S3'));
$similar = [];
if (Database::configured() && $lookupTitle !== '') {
    // 查重仍用链接里的原文：演示库里的历史问题多为中文标题，翻成英文反而匹配不到。
    try { $similar = (new PdoIssueRepository(Database::pdo()))->similar($lookupTitle, $lookupDescription); } catch (Throwable $e) { AppLog::warning(__FILE__, $e); }
}
$sourceOptions = ['web' => '站内提交', 'support' => '客户服务', 'comment' => '评论', 'message' => '消息', 'order' => '订单异常', 'qc' => '质检', 'bom' => 'BOM/项目', 'api' => 'API/系统'];
$dimMeta = [
    'what' => ['What', '问题是什么', true],
    'why' => ['Why', '为什么发生 / 为什么重要', false],
    'who' => ['Who', '谁提报 / 谁受影响 / 谁负责', true],
    'when' => ['When', '何时发生 / 何时发现', true],
    'where' => ['Where', '发生环节与对象', false],
    'how' => ['How', '如何复现 / 处理 / 验证', false],
    'how_much' => ['How much', '影响范围 / 数量 / 金额 / 工时', false],
];
$dimTotal = count($dimMeta);
$renderNewRich = static function (string $name, string $value, string $placeholder, int $rows = 3) : void {
    $richName = $name;
    $richValue = $value;
    $richPlaceholder = $placeholder;
    $richRows = $rows;
    $richIssueId = 0;
    $richFieldKey = '';
    $richDisabled = false;
    $richNoUpload = true;
    require PLATFORM_PATH . '/views/components/rich-editor.php';
};
echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '问题中心', 'href' => '/issues'], ['label' => '提报问题']]);
require_once PLATFORM_PATH . '/views/components/issue-tabs.php';
echo CuiPageHeader::render([
    'title' => '提报问题',
    'subtitle' => '用 5W2H 把问题说清楚：What / Why / Who / When / Where / How / How much。信息越完整，分诊越快、SLA 越准。',
    'actions' => [
        CuiButton::render(['label' => '返回问题中心', 'href' => '/issues']),
        CuiButton::render(['label' => '问题看板', 'href' => '/issues/board']),
    ],
]);
if ($notice !== null) { echo '<div class="alert alert-ok" role="status">' . CuiHtml::e($notice) . '</div>'; }
if ($error !== null) { echo '<div class="alert alert-error" role="alert">' . CuiHtml::e($error) . '</div>'; }
if ($uid < 1) {
    echo '<section class="service-panel"><p class="hint">请先登录后提报问题。<a href="' . Cui::url('/login?next=/issues/new') . '">去登录</a></p></section>';
    return;
}
?>
<div class="issue-new-layout">
  <main class="issue-new-main">
    <form method="post" action="<?= Cui::url('/issues') ?>" class="issue-create-form issue-new-form" id="issueNewForm" enctype="multipart/form-data">
      <?= Cui::csrfField() ?>
      <input type="hidden" name="action" value="create">
      <input type="hidden" name="client_token" value="<?= bin2hex(random_bytes(16)) ?>">

      <section class="issue-form-card" aria-labelledby="issue-sec-basic">
        <div class="issue-form-card-head">
          <span class="issue-step-no" aria-hidden="true">1</span>
          <div><h2 id="issue-sec-basic">问题事实</h2><p>先写清楚发生了什么。标题建议带对象编号与现象，方便分诊和查重。</p></div>
          <em>必填 2 项</em>
        </div>
        <div class="form2">
          <label class="field field-wide"><span>标题 <b class="issue-req">必填</b><small class="issue-field-tip">一句话说清问题，建议含订单/批次/物料号</small></span>
            <input class="input" name="title" required maxlength="200" value="<?= CuiHtml::e($prefillTitle) ?>" placeholder="例如：订单 SO-20261124-0081 发货延迟 3 天" aria-describedby="titleCounter">
            <small class="issue-field-meta" id="titleCounter"><span id="titleCount">0</span>/200 字</small>
          </label>
          <label class="field field-wide"><span>问题描述 <b class="issue-req">必填</b><small class="issue-field-tip">现象、错误码、期望结果；可附截图文字说明</small></span>
            <?php $renderNewRich('description', $prefillDescription, '发生了什么、影响范围、期望处理方式；可附订单号/批次号/物料号。', 5); ?>
            <small class="issue-field-meta"><span id="descriptionCount">0</span>/20000 字</small>
          </label>
          <div class="field field-wide issue-media-field">
            <details class="issue-media-details">
              <summary class="issue-media-summary">
                <span class="issue-media-summary-plus" aria-hidden="true"></span>
                <span class="issue-media-summary-copy">
                  <b><?= te('issue.media_summary') ?></b>
                  <small><?= te('issue.media_summary_hint') ?></small>
                </span>
                <span class="issue-media-summary-action" aria-hidden="true"><span class="issue-media-summary-when-closed">展开</span><span class="issue-media-summary-when-open">收起</span></span>
              </summary>
              <div class="issue-media-details-body">
                <?php $mediaEmbedded = true; require PLATFORM_PATH . '/views/components/issue-media-composer.php'; ?>
              </div>
            </details>
          </div>
          <label class="field"><span>问题类型</span><select class="input" name="issue_type"><?php foreach (PdoIssueRepository::TYPES as $k => $v): ?><option value="<?= CuiHtml::e($k) ?>"<?= $k === $prefillType ? ' selected' : '' ?>><?= CuiHtml::e($v) ?></option><?php endforeach; ?></select></label>
          <label class="field"><span>提报角色</span><select class="input" name="scope_type"><?php foreach (PdoIssueRepository::SCOPES as $k => $v): ?><option value="<?= CuiHtml::e($k) ?>"<?= $k === $prefillScope ? ' selected' : '' ?>><?= CuiHtml::e($v) ?></option><?php endforeach; ?></select></label>
        </div>
      </section>
      <section class="issue-form-card" aria-labelledby="issue-sec-5w2h">
        <div class="issue-form-card-head">
          <span class="issue-step-no" aria-hidden="true">2</span>
          <div><h2 id="issue-sec-5w2h">5W2H 问题画像</h2><p>至少补齐 What / Who / When 才能进入分诊；其余维度可在处理过程中补充。右侧会实时计算完整度。</p></div>
          <em id="issueDimCount"><?= CuiHtml::e(t('issue.progress.dimensions', ['done' => 0, 'total' => $dimTotal])) ?></em>
        </div>
        <div class="issue-5w2h-grid issue-new-dims">
          <fieldset class="issue-dim is-required" data-dim="what">
            <legend><b>What</b><span>问题是什么</span><b class="issue-req">进入分诊必填</b></legend>
            <label class="field"><span>问题现象</span>
              <?php $renderNewRich('what_issue', '', '错误信息、页面入口、期望结果与实际结果', 3); ?>
              <small class="issue-field-tip">例：支付回调成功但订单仍显示待支付，错误码 PAY-502。</small>
            </label>
          </fieldset>
          <fieldset class="issue-dim" data-dim="why">
            <legend><b>Why</b><span>为什么发生 / 为什么重要</span><b class="issue-opt">选填</b></legend>
            <label class="field"><span>原因与影响</span>
              <?php $renderNewRich('why_reason', '', '初步判断的直接原因；不处理会带来什么业务后果', 3); ?>
              <small class="issue-field-tip">例：供应商延迟发货；影响 3 家客户履约考核。</small>
            </label>
          </fieldset>
          <fieldset class="issue-dim is-required" data-dim="who">
            <legend><b>Who</b><span>谁提报 / 谁受影响 / 谁负责</span><b class="issue-req">进入分诊必填</b></legend>
            <label class="field"><span>谁受影响 <b class="issue-req">必填</b></span>
              <?php $renderNewRich('who_impact', '', '受影响客户、订单、批次、项目或产线', 3); ?>
            </label>
            <div class="issue-field-row">
              <label class="field"><span>谁提报</span><input class="input" name="who_reporter" maxlength="200" placeholder="提报人 / 角色"></label>
              <label class="field"><span>建议负责人</span><input class="input" name="who_owner" maxlength="200" placeholder="可选，分派时确认"></label>
            </div>
          </fieldset>
          <fieldset class="issue-dim is-required" data-dim="when">
            <legend><b>When</b><span>何时发生 / 何时发现</span><b class="issue-req">进入分诊必填</b></legend>
            <div class="issue-field-row">
              <label class="field"><span>何时发生 <b class="issue-req">必填</b></span><input class="input" type="datetime-local" name="when_occurred"></label>
              <label class="field"><span>何时发现</span><input class="input" type="datetime-local" name="when_detected"></label>
              <label class="field"><span>期望解决</span><input class="input" type="datetime-local" name="when_expect"></label>
            </div>
          </fieldset>
          <fieldset class="issue-dim" data-dim="where">
            <legend><b>Where</b><span>发生环节与对象</span><b class="issue-opt">建议填写</b></legend>
            <div class="issue-field-row">
              <label class="field"><span>发生环节</span><input class="input" name="where_scene" maxlength="200" placeholder="下单/支付/发货/质检/装配/结算"></label>
              <label class="field"><span>对象类型</span><input class="input" name="where_object_type" maxlength="32" placeholder="order / batch / sku / project"></label>
              <label class="field"><span>对象编号</span><input class="input" name="where_object_id" maxlength="80" placeholder="订单号 / 批次号 / 物料号"></label>
            </div>
          </fieldset>
          <fieldset class="issue-dim" data-dim="how">
            <legend><b>How</b><span>如何复现 / 处理 / 验证</span><b class="issue-opt">建议填写</b></legend>
            <label class="field"><span>如何复现</span><?php $renderNewRich('how_repro', '', '步骤 1 / 2 / 3；必现还是偶发', 3); ?></label>
            <label class="field"><span>如何处理</span><?php $renderNewRich('how_action', '', '处置方案、责任人、时间点', 3); ?></label>
            <label class="field"><span>如何验证</span><?php $renderNewRich('how_verify', '', '验证口径、样本、通过标准', 3); ?></label>
          </fieldset>
          <fieldset class="issue-dim" data-dim="how_much">
            <legend><b>How much</b><span>影响范围 / 数量 / 金额 / 工时</span><b class="issue-opt">建议填写</b></legend>
            <label class="field"><span>影响范围</span><input class="input" name="how_much_scope" maxlength="500" placeholder="客户数、订单数、产线、金额区间"></label>
            <div class="issue-field-row">
              <label class="field"><span>影响数量</span><input class="input" type="number" step="0.01" min="0" name="how_much_qty" placeholder="0"></label>
              <label class="field"><span>影响金额（元）</span><input class="input" type="number" step="0.01" min="0" name="how_much_amount" placeholder="0.00"></label>
              <label class="field"><span>工时（小时）</span><input class="input" type="number" step="0.01" min="0" name="how_much_hours" placeholder="0.0"></label>
            </div>
          </fieldset>
        </div>
      </section>

      <section class="issue-form-card" aria-labelledby="issue-sec-impact">
        <div class="issue-form-card-head">
          <span class="issue-step-no" aria-hidden="true">3</span>
          <div><h2 id="issue-sec-impact">影响与关联</h2><p>优先级与严重度共同决定 SLA；关联对象编号会进入追踪时间线。</p></div>
          <em>可选</em>
        </div>
        <div class="form2">
          <label class="field"><span>优先级 <small class="issue-field-tip">urgent 2h / high 8h / normal 24h / low 72h</small></span><select class="input" name="priority"><?php foreach (PdoIssueRepository::PRIORITIES as $k => $v): ?><option value="<?= CuiHtml::e($k) ?>"<?= $k === $prefillPriority ? ' selected' : '' ?>><?= CuiHtml::e($v) ?></option><?php endforeach; ?></select></label>
          <label class="field"><span>严重度 <small class="issue-field-tip">S1 2h / S2 8h / S3 24h / S4 72h</small></span><select class="input" name="severity"><?php foreach (PdoIssueRepository::SEVERITIES as $k => $v): ?><option value="<?= CuiHtml::e($k) ?>"<?= $k === $prefillSeverity ? ' selected' : '' ?>><?= CuiHtml::e($v) ?></option><?php endforeach; ?></select></label>
          <label class="field"><span>来源渠道</span><select class="input" name="source_channel"><?php foreach ($sourceOptions as $k => $v): ?><option value="<?= CuiHtml::e($k) ?>"<?= $k === $prefillSource ? ' selected' : '' ?>><?= CuiHtml::e($v) ?></option><?php endforeach; ?></select></label>
          <label class="field"><span>关联对象编号</span><input class="input" name="source_ref_id" value="<?= CuiHtml::e($prefillRefId) ?>" placeholder="订单号 / 工单号 / 批次号"></label>
          <label class="field"><span>联系方式</span><input class="input" name="reporter_contact" maxlength="191" placeholder="邮箱或电话，便于回访（可选）"></label>
          <label class="field"><span>标签</span><input class="input" name="labels" maxlength="200" placeholder="逗号分隔，如：交付,物流,华东仓"></label>
        </div>
      </section>

      <div class="issue-form-submitbar">
        <p class="hint">提交后自动生成问题号，SLA 从提交开始计算；5W2H 可先提交、后补齐，闭环前必须补全。</p>
        <div class="issue-form-submit-actions">
          <?= CuiButton::render(['label' => '提交问题', 'variant' => 'primary', 'type' => 'submit']) ?>
          <a class="btn" href="<?= Cui::url('/issues') ?>">取消</a>
        </div>
      </div>
    </form>
  </main>

  <aside class="issue-new-side" aria-label="提报辅助信息">
    <div class="issue-side-card issue-new-progress-card">
      <div class="issue-side-card-head"><h3>5W2H 完整度</h3><span id="issueNewProgressText"><?= CuiHtml::e('0% · ' . t('issue.progress.summary', ['done' => 0, 'total' => $dimTotal])) ?></span></div>
      <div class="issue-progress" role="progressbar" aria-labelledby="issueNewProgressText" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" id="issueNewProgressBar"><span id="issueNewProgress" style="width:0%"></span></div>
      <ul class="issue-dim-checklist">
        <?php foreach ($dimMeta as $key => [$en, $cn, $required]): ?>
          <li data-dim="<?= CuiHtml::e($key) ?>"><i aria-hidden="true"></i><b><?= CuiHtml::e($en) ?></b><span><?= CuiHtml::e($cn) ?></span><?php if ($required): ?><em>分诊必需</em><?php endif; ?></li>
        <?php endforeach; ?>
      </ul>
    </div>

    <?php if ($similar !== []): ?>
      <div class="issue-side-card">
        <div class="issue-side-card-head"><h3>可能重复的问题</h3><span><?= count($similar) ?> 条</span></div>
        <div class="issue-similar-list">
          <?php foreach ($similar as $s): ?>
            <a href="<?= Cui::url('/issues/' . (int) $s['id']) ?>">
              <b><?= CuiHtml::e((string) $s['issue_no']) ?></b>
              <span><?= CuiHtml::e((string) $s['title']) ?></span>
              <em><?= CuiHtml::e((string) $s['status_code']) ?></em>
            </a>
          <?php endforeach; ?>
        </div>
        <p class="hint">若已有同类问题，建议直接在原问题下补充信息；确定新问题再提交。</p>
      </div>
    <?php endif; ?>

    <div class="issue-side-card">
      <div class="issue-side-card-head"><h3>提报检查</h3></div>
      <ul class="issue-check-list">
        <li>标题含对象编号与现象，避免"有问题"</li>
        <li>描述写清期望结果与实际结果</li>
        <li>5W2H 至少补齐 What / Who / When</li>
        <li>先查相似问题，避免重复提报</li>
        <li>不要粘贴密码、密钥、完整身份证号</li>
      </ul>
    </div>

    <div class="issue-side-card">
      <div class="issue-side-card-head"><h3>SLA 规则</h3></div>
      <dl class="issue-sla-rules">
        <dt>紧急</dt><dd>2 小时</dd>
        <dt>高</dt><dd>8 小时</dd>
        <dt>普通</dt><dd>24 小时</dd>
        <dt>低</dt><dd>72 小时</dd>
      </dl>
      <p class="hint">SLA 取优先级与严重度中较短的时间；分派、首次响应、闭环都会留痕。</p>
    </div>
  </aside>
</div>
<script nonce="<?= CuiHtml::e(Cui::cspNonce()) ?>">
var ISSUE_FORM_I18N = <?= json_encode([
    'summary' => t('issue.progress.summary'),
    'dimensions' => t('issue.progress.dimensions'),
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
(function () {
  var form = document.getElementById('issueNewForm');
  if (!form) { return; }
  var dimensions = [
    { key: 'what', fields: ['what_issue'] },
    { key: 'why', fields: ['why_reason'] },
    { key: 'who', fields: ['who_impact'] },
    { key: 'when', fields: ['when_occurred'] },
    { key: 'where', fields: ['where_scene'] },
    { key: 'how', fields: ['how_repro'] },
    { key: 'how_much', fields: ['how_much_scope', 'how_much_qty', 'how_much_amount', 'how_much_hours'] }
  ];
  function fill(template, done, total) {
    return String(template || '').replace(/\{done\}/g, String(done)).replace(/\{total\}/g, String(total));
  }
  function value(name) {
    var el = form.querySelector('[name="' + name + '"]');
    return el ? String(el.value || '').trim() : '';
  }
  function hasAny(fields) {
    for (var i = 0; i < fields.length; i++) { if (value(fields[i]) !== '') { return true; } }
    return false;
  }
  function update() {
    var done = 0;
    dimensions.forEach(function (dim) {
      var filled = hasAny(dim.fields);
      if (filled) { done++; }
      var nodes = document.querySelectorAll('[data-dim="' + dim.key + '"]');
      for (var i = 0; i < nodes.length; i++) { nodes[i].classList.toggle('is-filled', filled); }
    });
    var pct = Math.round((done / dimensions.length) * 100);
    var bar = document.getElementById('issueNewProgress');
    var wrap = document.getElementById('issueNewProgressBar');
    var text = document.getElementById('issueNewProgressText');
    if (bar) { bar.style.width = pct + '%'; }
    if (wrap) { wrap.setAttribute('aria-valuenow', String(pct)); }
    if (text) { text.textContent = pct + '% · ' + fill(ISSUE_FORM_I18N.summary, done, dimensions.length); }
    var count = document.getElementById('issueDimCount');
    if (count) { count.textContent = fill(ISSUE_FORM_I18N.dimensions, done, dimensions.length); }
  }
  function counter(name, target) {
    var el = form.querySelector('[name="' + name + '"]');
    var out = document.getElementById(target);
    if (!el || !out) { return; }
    function refresh() { out.textContent = String(el.value.length); }
    el.addEventListener('input', refresh);
    refresh();
  }
  form.addEventListener('input', update);
  form.addEventListener('change', update);
  counter('title', 'titleCount');
  counter('description', 'descriptionCount');
  update();
})();
</script>
<script src="<?= CuiHtml::e(Cui::asset('js/rich-editor.js')) ?>" defer></script>
