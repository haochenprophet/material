<?php
/** 只读 5W2H 画像：默认折叠在问题详情页，展开后查看完整七维与闭环信息。 */
if (!isset($w) || !is_array($w)) { return; }

$w5h2ViewMeta = [
    'what_issue' => ['问题是什么', 'textarea', '现象、错误码、与期望的差距'],
    'why_reason' => ['为什么发生 / 为什么重要', 'textarea', '直接原因、业务影响、不处理后果'],
    'who_reporter' => ['谁提报', 'text', '提报人/角色'],
    'who_impact' => ['谁受影响', 'textarea', '客户、订单、批次、项目'],
    'who_owner' => ['谁负责', 'text', '处理负责人'],
    'when_occurred' => ['何时发生', 'datetime', ''],
    'when_detected' => ['何时发现', 'datetime', ''],
    'when_expect' => ['期望何时解决', 'datetime', ''],
    'where_scene' => ['发生环节', 'text', '下单、支付、发货、质检、装配…'],
    'where_object_type' => ['对象类型', 'text', 'order / batch / sku / project / contract'],
    'where_object_id' => ['对象编号', 'text', '订单号、批次号、物料号…'],
    'how_repro' => ['如何复现', 'textarea', '步骤、前置条件、频率'],
    'how_action' => ['如何处理', 'textarea', '处理方案、责任人、时间点'],
    'how_verify' => ['如何验证', 'textarea', '验证口径、样本、通过标准'],
    'how_much_scope' => ['影响范围', 'text', '客户数、订单数、产线…'],
    'how_much_qty' => ['影响数量', 'number', ''],
    'how_much_amount' => ['影响金额（元）', 'number', ''],
    'how_much_hours' => ['已投入 / 预计工时', 'number', ''],
];

$w5h2ViewValue = static function (string $field, string $kind) use ($w): string {
    $value = trim((string) ($w[$field] ?? ''));
    if ($value === '') { return '<span class="w5h2-view-empty">未填写</span>'; }
    if ($kind === 'datetime') {
        $ts = strtotime($value);
        return '<span>' . CuiHtml::e($ts !== false ? date('Y-m-d H:i', $ts) : $value) . '</span>';
    }
    if ($kind === 'number') {
        return '<span>' . CuiHtml::e($value) . '</span>';
    }
    if ($kind === 'textarea' || $kind === 'text') {
        return '<div class="w5h2-view-rich">' . RichText::html($value) . '</div>';
    }
    return '<span>' . CuiHtml::e($value) . '</span>';
};

$w5h2ViewShort = static function (string $label): string {
    return trim((string) preg_replace('/^(What|Why|Who|When|Where|How much|How)\s*·\s*/u', '', $label));
};

$w5h2ViewClosure = [
    ['no' => '1', 'title' => '根因分析', 'hint' => '为什么会发生，证据是什么', 'field' => 'root_cause', 'kind' => 'textarea'],
    ['no' => '2', 'title' => '纠正措施', 'hint' => '已经做了什么，证据在哪里', 'field' => 'corrective_action', 'kind' => 'textarea'],
    ['no' => '3', 'title' => '预防措施', 'hint' => '如何防止再次发生，责任人是谁', 'field' => 'preventive_action', 'kind' => 'textarea'],
];
?>
<div class="issue-w5h2-view-body">
  <div class="w5h2-view-dims">
    <?php foreach (Issue5W2H::DIMENSIONS as $dimKey => $dim): ?>
      <section class="w5h2-view-dim" data-dim="<?= CuiHtml::e((string) $dimKey) ?>">
        <header class="w5h2-view-dim-head">
          <h3><?= CuiHtml::e((string) $dim['label']) ?></h3>
          <span><?= CuiHtml::e((string) $dim['hint']) ?></span>
        </header>
        <div class="w5h2-view-fields">
          <?php foreach ((array) $dim['fields'] as $field): if (!isset($w5h2ViewMeta[$field])) { continue; } [$label, $kind, $hint] = $w5h2ViewMeta[$field]; ?>
            <div class="w5h2-view-field<?= $kind === 'textarea' ? ' is-wide' : '' ?>">
              <span class="w5h2-view-label"><?= CuiHtml::e($w5h2ViewShort($label)) ?></span>
              <div class="w5h2-view-value"><?= $w5h2ViewValue($field, $kind) ?></div>
            </div>
          <?php endforeach; ?>
        </div>
      </section>
    <?php endforeach; ?>
  </div>

  <section class="w5h2-view-closure">
    <div class="w5h2-view-closure-head"><h3>闭环四要素</h3><span>根因 / 纠正 / 预防 / 验证</span></div>
    <div class="w5h2-view-closure-list">
      <?php foreach ($w5h2ViewClosure as $step): ?>
        <article class="w5h2-view-step">
          <span class="w5h2-view-step-no"><?= CuiHtml::e($step['no']) ?></span>
          <div class="w5h2-view-step-main">
            <div class="w5h2-view-step-head"><h4><?= CuiHtml::e($step['title']) ?></h4><span><?= CuiHtml::e($step['hint']) ?></span></div>
            <div class="w5h2-view-value"><?= $w5h2ViewValue($step['field'], $step['kind']) ?></div>
          </div>
        </article>
      <?php endforeach; ?>
      <article class="w5h2-view-step">
        <span class="w5h2-view-step-no">4</span>
        <div class="w5h2-view-step-main">
          <div class="w5h2-view-step-head"><h4>验证结果</h4><span>验证结论、样本、截图或报告</span></div>
          <div class="w5h2-view-verify-result"><span class="w5h2-view-label">验证结论</span><b><?= CuiHtml::e(Issue5W2H::VERIFY_RESULTS[(string) ($w['verify_result'] ?? 'pending')] ?? (string) ($w['verify_result'] ?? '')) ?></b></div>
          <div class="w5h2-view-field"><span class="w5h2-view-label">验证说明</span><div class="w5h2-view-value"><?= $w5h2ViewValue('verify_note', 'textarea') ?></div></div>
        </div>
      </article>
      <article class="w5h2-view-step w5h2-view-step-extra">
        <span class="w5h2-view-step-no">+</span>
        <div class="w5h2-view-step-main">
          <div class="w5h2-view-step-head"><h4>闭环备注</h4><span>关闭依据、后续跟进</span></div>
          <div class="w5h2-view-value"><?= $w5h2ViewValue('closure_note', 'textarea') ?></div>
        </div>
      </article>
    </div>
  </section>
</div>
