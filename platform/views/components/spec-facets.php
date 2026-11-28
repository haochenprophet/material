<?php
declare(strict_types=1);

/**
 * 规格快筛面板（品类页 / 搜索结果页复用）。
 *
 * 约定变量：
 * - array  $facet        MaterialFacetIndex::build() 结果
 * - string $slug         品类 key
 * - array  $meta         品类配置（MaterialCategory::find）
 * - string $role         engineer|buyer|quality
 * - string $specq        规格直达输入
 * - array  $specQuery    MaterialFacetIndex::fromQuery() 结果
 * - callable $facetUrl   fn(array $selected, array $extra = []): string
 */
$facet = $facet ?? ['groups' => [], 'selected' => [], 'total' => 0, 'matched' => 0, 'zero' => null, 'role' => 'engineer'];
$slug = (string) ($slug ?? '');
$meta = is_array($meta ?? null) ? $meta : [];
$role = (string) ($role ?? 'engineer');
$specq = (string) ($specq ?? '');
$specQuery = is_array($specQuery ?? null) ? $specQuery : ['matched' => [], 'unmatched' => [], 'selected' => []];
$facetUrl = $facetUrl ?? static fn (array $sel, array $extra = []): string => '/category/' . rawurlencode($slug) . MaterialFacetSource::query($sel, $extra);
$roles = MaterialFacetSchema::roles();
$selected = is_array($facet['selected'] ?? null) ? $facet['selected'] : [];
$activeCount = 0;
foreach ($selected as $ids) {
    $activeCount += count((array) $ids);
}
$matched = (int) ($facet['matched'] ?? 0);
$total = (int) ($facet['total'] ?? 0);
$whoLabel = ['engineer' => '工程师', 'buyer' => '采购', 'quality' => '质检', 'warehouse' => '仓库', 'seller' => '卖家', 'boss' => '老板', 'finance' => '财务'];
/* 训练得到的策略：首屏 chips 数量、单组可见项数 */
$visibleLimit = class_exists('MaterialFacetPolicy') ? MaterialFacetPolicy::visible() : 6;
$chipLimit = class_exists('MaterialFacetPolicy') ? MaterialFacetPolicy::chips() : 0;
$queryEnabled = class_exists('MaterialFacetPolicy') ? MaterialFacetPolicy::queryEnabled() : true;
$quickChips = [];
if ($chipLimit > 0) {
    foreach ($facet['groups'] as $g) {
        if ((string) ($g['group'] ?? 'spec') !== 'spec' || (array) $g['options'] === []) {
            continue;
        }
        foreach ((array) $g['options'] as $o) {
            if ((int) $o['count'] > 0 && empty($o['selected'])) {
                $quickChips[] = [
                    'group' => (string) $g['key'],
                    'label' => (string) $g['label'],
                    'id' => (string) $o['id'],
                    'text' => (string) $o['label'],
                    'count' => (int) $o['count'],
                ];
                break;
            }
        }
        if (count($quickChips) >= $chipLimit) {
            break;
        }
    }
}
?>
<section class="spec-facets" aria-label="规格快筛">
  <header class="sf-head">
    <div class="sf-title">
      <h2>规格快筛</h2>
      <p class="sf-sub"><?= CuiHtml::e((string) ($meta['tagline'] ?? '按规格收窄候选，减少来回询价')) ?></p>
    </div>
    <div class="sf-stat" aria-live="polite">
      <b><?= number_format($matched) ?></b><span>/ <?= number_format($total) ?></span>
      <em><?= Database::configured() ? '条在售报价' : '条旧库样本' ?></em>
    </div>
  </header>

  <div class="sf-roles" role="tablist" aria-label="按角色重排筛选项">
    <?php foreach ($roles as $rk => $r): ?>
      <a class="sf-role<?= $rk === $role ? ' is-on' : '' ?>" role="tab" aria-selected="<?= $rk === $role ? 'true' : 'false' ?>"
         title="<?= CuiHtml::e((string) $r['hint']) ?>"
         href="<?= CuiHtml::e($facetUrl($selected, ['role' => $rk, 'specq' => $specq])) ?>">
        <?= CuiHtml::e((string) $r['label']) ?>
      </a>
    <?php endforeach; ?>
    <span class="sf-role-hint"><?= CuiHtml::e((string) ($roles[$role]['hint'] ?? '')) ?></span>
  </div>

  <?php if ($quickChips !== []): ?>
    <div class="sf-quick" aria-label="高频规格一键直达">
      <span class="sf-quick-label">一键规格</span>
      <?php foreach ($quickChips as $qc): ?>
        <a class="sf-quick-chip"
           href="<?= CuiHtml::e($facetUrl(MaterialFacetIndex::toggled($selected, $qc['group'], $qc['id']), ['role' => $role, 'specq' => ''])) ?>">
          <span><?= CuiHtml::e($qc['label']) ?></span><b><?= CuiHtml::e($qc['text']) ?></b><em><?= (int) $qc['count'] ?></em>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <?php if ($queryEnabled): ?>
  <form class="sf-fast" method="get" action="<?= CuiHtml::e('/category/' . rawurlencode($slug)) ?>" role="search">
    <input type="hidden" name="role" value="<?= CuiHtml::e($role) ?>">
    <?php if (($meta['subs'] ?? []) !== [] && (string) ($_GET['sub'] ?? '') !== ''): ?>
      <input type="hidden" name="sub" value="<?= CuiHtml::e((string) $_GET['sub']) ?>">
    <?php endif; ?>
    <label class="sf-fast-label" for="specq">规格直达</label>
    <input class="input sf-fast-input" id="specq" name="specq" type="search" value="<?= CuiHtml::e($specq) ?>"
           placeholder="输入 0402 10k 1% 25v / SOT-23 / 2.54mm，直接定位"
           autocomplete="off" spellcheck="false">
    <?= CuiButton::render(['label' => '定位', 'type' => 'submit', 'variant' => 'primary']) ?>
    <a class="sf-fast-help" href="<?= CuiHtml::e(Cui::url('/service')) ?>">怎么用</a>
  </form>
  <?php endif; ?>
  <?php if ($specQuery['matched'] !== [] || $specQuery['unmatched'] !== []): ?>
    <div class="sf-parse" role="status">
      <?php if ($specQuery['matched'] !== []): ?>
        <span class="sf-parse-ok">已识别：<?= CuiHtml::e(implode('、', $specQuery['matched'])) ?></span>
      <?php endif; ?>
      <?php if ($specQuery['unmatched'] !== []): ?>
        <span class="sf-parse-bad">未识别：<?= CuiHtml::e(implode('、', $specQuery['unmatched'])) ?>（试试 0402 / 10k / 1% / 25v / SOT-23）</span>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <?php if ($activeCount > 0): ?>
    <div class="sf-active" aria-label="已选条件">
      <span class="sf-active-label">已选 <?= $activeCount ?> 项</span>
      <?php foreach ($facet['groups'] as $g): ?>
        <?php foreach ((array) $g['options'] as $opt): ?>
          <?php if (empty($opt['selected'])) { continue; } ?>
          <a class="sf-chip" href="<?= CuiHtml::e($facetUrl(MaterialFacetIndex::toggled($selected, (string) $g['key'], (string) $opt['id']), ['role' => $role, 'specq' => ''])) ?>">
            <span><?= CuiHtml::e((string) $g['label']) ?></span><?= CuiHtml::e((string) $opt['label']) ?>
            <i aria-hidden="true">×</i>
          </a>
        <?php endforeach; ?>
      <?php endforeach; ?>
      <a class="sf-clear" href="<?= CuiHtml::e($facetUrl([], ['role' => $role])) ?>">全部清除</a>
    </div>
  <?php endif; ?>

  <?php if (($facet['zero']['hint'] ?? '') !== ''): ?>
    <div class="sf-zero" role="alert">
      <b>没有匹配的规格组合</b>
      <p><?= CuiHtml::e((string) $facet['zero']['hint']) ?></p>
      <?php $sk = (string) ($facet['zero']['suggest']['key'] ?? ''); ?>
      <?php if ($sk !== ''): ?>
        <a class="btn btn-sm" href="<?= CuiHtml::e($facetUrl(MaterialFacetIndex::withoutGroup($selected, $sk), ['role' => $role, 'specq' => ''])) ?>">
          放宽「<?= CuiHtml::e((string) $facet['zero']['suggest']['label']) ?>」</a>
      <?php endif; ?>
      <a class="btn btn-sm btn-ghost" href="<?= CuiHtml::e($facetUrl([], ['role' => $role])) ?>">清空重选</a>
    </div>
  <?php endif; ?>

  <div class="sf-groups">
    <?php foreach ($facet['groups'] as $gi => $g): ?>
      <?php
      $opts = (array) $g['options'];
      $isLong = count($opts) > $visibleLimit;
      $show = $isLong ? array_slice($opts, 0, $visibleLimit) : $opts;
      $hide = $isLong ? array_slice($opts, $visibleLimit) : [];
      ?>
      <div class="sf-group" data-group="<?= CuiHtml::e((string) $g['key']) ?>" data-kind="<?= CuiHtml::e((string) $g['group']) ?>">
        <div class="sf-group-head">
          <h3><?= CuiHtml::e((string) $g['label']) ?></h3>
          <?php $who = array_values(array_intersect(array_map(static fn ($w): string => (string) $whoLabel[$w] ?? '', (array) $g['who']), ['工程师', '采购', '质检', '仓库', '卖家', '老板', '财务'])); ?>
          <?php if ($who !== []): ?><span class="sf-who" title="最关心该项的角色"><?= CuiHtml::e(implode('·', array_slice($who, 0, 2))) ?>关心</span><?php endif; ?>
          <?php if ((string) ($g['mode'] ?? '') === 'bucket'): ?><span class="sf-mode">区间</span><?php endif; ?>
        </div>
        <?php if ((string) ($g['hint'] ?? '') !== ''): ?><p class="sf-group-hint"><?= CuiHtml::e((string) $g['hint']) ?></p><?php endif; ?>
        <?php if ($opts === [] && (string) ($g['empty_note'] ?? '') !== ''): ?>
          <p class="sf-group-hint sf-empty-note"><?= CuiHtml::e((string) $g['empty_note']) ?></p>
        <?php endif; ?>
        <div class="sf-opts">
          <?php foreach ($show as $opt): ?>
            <?php $isOn = !empty($opt['selected']); ?>
            <a class="sf-opt<?= $isOn ? ' is-on' : '' ?><?= (int) $opt['count'] === 0 ? ' is-zero' : '' ?>"
               aria-pressed="<?= $isOn ? 'true' : 'false' ?>"
               href="<?= CuiHtml::e($facetUrl(MaterialFacetIndex::toggled($selected, (string) $g['key'], (string) $opt['id']), ['role' => $role, 'specq' => ''])) ?>">
              <span><?= CuiHtml::e((string) $opt['label']) ?></span>
              <b><?= (int) $opt['count'] ?></b>
            </a>
          <?php endforeach; ?>
        </div>
        <?php if ($hide !== []): ?>
          <details class="sf-more">
            <summary>更多 <?= count($hide) ?> 项</summary>
            <div class="sf-opts">
              <?php foreach ($hide as $opt): ?>
                <?php $isOn = !empty($opt['selected']); ?>
                <a class="sf-opt<?= $isOn ? ' is-on' : '' ?><?= (int) $opt['count'] === 0 ? ' is-zero' : '' ?>"
                   aria-pressed="<?= $isOn ? 'true' : 'false' ?>"
                   href="<?= CuiHtml::e($facetUrl(MaterialFacetIndex::toggled($selected, (string) $g['key'], (string) $opt['id']), ['role' => $role, 'specq' => ''])) ?>">
                  <span><?= CuiHtml::e((string) $opt['label']) ?></span>
                  <b><?= (int) $opt['count'] ?></b>
                </a>
              <?php endforeach; ?>
            </div>
          </details>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>

  <?php if (!empty($facet['capped'])): ?>
    <p class="sf-note">规格统计基于该品类最近 <?= number_format(MaterialFacetIndex::MAX_ROWS) ?> 条报价，更大规模下建议改用预聚合索引。</p>
  <?php endif; ?>
  <?php if (class_exists('MaterialFacetPolicy') && MaterialFacetPolicy::meta() !== []): ?>
    <p class="sf-note">筛选项顺序与一键规格由离线模拟搜索生成（<?= CuiHtml::e(MaterialFacetPolicy::summary()) ?>），不读取个人隐私数据。</p>
  <?php endif; ?>
</section>
