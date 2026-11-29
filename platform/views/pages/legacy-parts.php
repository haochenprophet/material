<?php
declare(strict_types=1);
/** @var string $slug */
$slug = (string) ($slug ?? '');
$meta = MaterialCategory::find($slug);
if ($meta === null) {
    http_response_code(404);
    echo CuiPageHeader::render(['title' => '品类不存在']);
    return;
}
$sub = (string) ($_GET['sub'] ?? '');
$q = trim((string) ($_GET['q'] ?? ''));
$page = max(1, (int) ($_GET['page'] ?? 1));
$per = 50;
$total = 0;
$subs = [];
$parts = [];
if (Database::configured()) {
    $repo = new PdoLegacyPartRepository(Database::pdo());
    $total = $repo->count($slug, $sub, $q);
    $pages = max(1, (int) ceil($total / $per));
    if ($page > $pages) { $page = $pages; }
    $parts = $repo->search($slug, $sub, $q, $per, ($page - 1) * $per);
    $subs = $repo->subCounts($slug);
}
$lifecycle = [];
$inventory = [];
if (Database::configured() && $parts !== []) {
    try { $lifecycle = (new LegacyPartLifecycleService(Database::pdo()))->mapFor(array_map(static fn (array $p): string => (string) $p['part_number'], $parts)); } catch (Throwable) {}
    try { $inventory = (new LegacyPartInventoryService(Database::pdo()))->mapFor(array_map(static fn (array $p): string => (string) $p['part_number'], $parts)); } catch (Throwable) {}
}
$lifecycleStats = ['eol' => 0, 'nrnd' => 0, 'replacement' => 0];
foreach ($lifecycle as $lcRow) {
    $st = (string) ($lcRow['lifecycle_status'] ?? 'unknown');
    if ($st === 'eol') { $lifecycleStats['eol']++; } elseif ($st === 'nrnd') { $lifecycleStats['nrnd']++; }
    if ((string) ($lcRow['replacement_part_no'] ?? '') !== '') { $lifecycleStats['replacement']++; }
}
$base = '/category/' . rawurlencode($slug) . '/parts';
$qs = static function (array $o = []) use ($sub, $q, $page): string {
    $v = array_filter(['sub' => $sub, 'q' => $q], static fn ($x): bool => $x !== '');
    foreach ($o as $k => $x) { if ($x === '' || $x === null) { unset($v[$k]); } else { $v[$k] = $x; } }
    if ((int) ($o['page'] ?? 1) > 1) { $v['page'] = (int) $o['page']; } else { unset($v['page']); }
    return $v === [] ? '' : '?' . http_build_query($v);
};
echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => $meta['name'], 'href' => '/category/' . rawurlencode($slug)], ['label' => '旧库样本']]);
echo CuiPageHeader::render([
    'title' => $meta['name'] . ' · 旧库样本',
    'subtitle' => 'Greatwall CIS 原始数据 · 25,267 条有效料号；按料号/名称/描述/参数检索。',
    'actions' => [CuiButton::render(['label' => '返回品类页', 'href' => '/category/' . rawurlencode($slug)])],
]);
$lifecycleNotice = Cui::flash('legacy_lifecycle_notice');
$lifecycleError = Cui::flash('legacy_lifecycle_error');
if ($lifecycleNotice !== null && $lifecycleNotice !== '') { echo '<div class="alert alert-ok">' . CuiHtml::e($lifecycleNotice) . '</div>'; }
if ($lifecycleError !== null && $lifecycleError !== '') { echo '<div class="alert alert-error">' . CuiHtml::e($lifecycleError) . '</div>'; }
if (Auth::can('admin.view')) {
    echo '<form method="post" action="' . Cui::url('/admin/legacy-lifecycle/save') . '" class="cat-filter" style="margin-bottom:12px">' . Cui::csrfField();
    echo '<div class="filter-group"><label>料号</label><input class="input" name="part_number" required placeholder="MPN"></div>';
    echo '<div class="filter-group"><label>生命周期</label><select class="input" name="lifecycle_status"><option value="active">在产</option><option value="nrnd">不推荐新设计</option><option value="eol">停产</option><option value="unknown">未登记</option></select></div>';
    echo '<div class="filter-group"><label>替代料号</label><input class="input" name="replacement_part_no" placeholder="可选"></div>';
    echo '<div class="filter-group"><label>备注</label><input class="input" name="note" placeholder="来源/停产日期"></div>';
    echo '<div class="filter-actions">' . CuiButton::render(['label' => '保存生命周期', 'type' => 'submit']) . '</div></form>';
    echo '<form method="post" action="' . Cui::url('/admin/legacy-lifecycle/import') . '" style="margin-bottom:12px">' . Cui::csrfField() . '<input type="hidden" name="slug" value="' . CuiHtml::e($slug) . '">'
        . '<div class="filter-group"><label>CSV 批量导入（part_number,status,replacement,note）</label><textarea class="input" name="csv" rows="4" placeholder="LM358DR,eol,LM358DR-G4,原厂停产"></textarea></div>'
        . '<div class="filter-actions">' . CuiButton::render(['label' => '导入生命周期', 'type' => 'submit']) . '</div></form>';
}

if ($lifecycleStats['eol'] > 0 || $lifecycleStats['nrnd'] > 0 || $lifecycleStats['replacement'] > 0) {
    echo '<div class="callout warn"><b>当前页生命周期：</b>停产 ' . (int) $lifecycleStats['eol'] . ' 条 · 不推荐新设计 ' . (int) $lifecycleStats['nrnd'] . ' 条 · 已登记替代 ' . (int) $lifecycleStats['replacement'] . ' 条。停产料优先用替代料号找在售。</div>';
}

$recommendFor = trim((string) ($_GET['recommend'] ?? ''));
$recommendations = [];
if (Database::configured() && $recommendFor !== '') {
    try { $recommendations = (new LegacyPartAlternativeService(Database::pdo()))->recommend($recommendFor, 5); } catch (Throwable) {}
}
if ($recommendFor !== '') {
    $feedbackStats = Database::configured() ? (new LegacyAlternativeFeedbackService(Database::pdo()))->stats($recommendFor) : ['useful' => 0, 'useless' => 0];
    echo '<div class="service-panel"><div class="section-head"><h3>替代候选：' . CuiHtml::e($recommendFor) . '</h3><span>同品类/子类 · 反馈 ' . (int) $feedbackStats['useful'] . ' 有用 / ' . (int) $feedbackStats['useless'] . ' 无用' . (Auth::can('admin.view') ? ' · <a class="link" href="' . Cui::url('/admin/legacy-alternatives') . '">反馈看板</a>' : '') . '</span></div>';
    if ($recommendations === []) { echo '<p class="hint">暂无同子类候选；可发布需求由平台匹配。</p>'; }
    else {
        $rRows = [];
        foreach ($recommendations as $r) {
            $rRows[] = [CuiHtml::e((string) $r['part_number']), CuiHtml::e((string) $r['component_name']), CuiHtml::e((string) $r['package_type']), CuiHtml::e((string) $r['value']), (int) ($r['match_score'] ?? 0) . ' · ' . CuiHtml::e((string) ($r['match_reason'] ?? '')), '<a class="link" href="' . Cui::url('/search?q=' . rawurlencode((string) $r['part_number'])) . '">找在售</a>'
                . '<form method="post" action="' . Cui::url('/legacy-alternative/feedback') . '" style="display:inline">' . Cui::csrfField()
                . '<input type="hidden" name="source_part" value="' . CuiHtml::e($recommendFor) . '"><input type="hidden" name="candidate_part" value="' . CuiHtml::e((string) $r['part_number']) . '"><input type="hidden" name="slug" value="' . CuiHtml::e($slug) . '">'
                . '<button class="btn btn-sm" type="submit" name="useful" value="1">有用</button> <button class="btn btn-sm" type="submit" name="useful" value="0">无用</button></form>'];
        }
        echo CuiTable::render(['料号', '名称', '封装', '参数', '匹配', '动作'], $rRows);
    }
    echo '</div>';
}

echo '<form class="filter-bar" method="get" action="' . Cui::url($base) . '">';
echo '<input type="hidden" name="sub" value="' . CuiHtml::e($sub) . '">';
echo '<input class="input" type="search" name="q" value="' . CuiHtml::e($q) . '" placeholder="料号 / 名称 / 描述 / 参数" aria-label="搜索旧库样本">';
echo CuiButton::render(['label' => '搜索', 'variant' => 'primary', 'type' => 'submit']);
echo '<a class="link" href="' . Cui::url($base) . '">重置</a></form>';
echo '<div class="cat-chips" style="margin-bottom:8px"><a class="cat-chip ' . ($sub === '' ? 'active' : '') . '" href="' . Cui::url($base . $qs(['sub' => ''])) . '">全部 <em>' . array_sum($subs) . '</em></a>';
foreach ($meta['subs'] as $sk => $sn) {
    if (!isset($subs[$sk])) { continue; }
    echo '<a class="cat-chip ' . ($sub === $sk ? 'active' : '') . '" href="' . Cui::url($base . $qs(['sub' => $sk])) . '">' . CuiHtml::e($sn) . ' <em>' . $subs[$sk] . '</em></a>';
}
echo '</div>';
echo '<div class="cat-result-head"><span>共 <b>' . number_format($total) . '</b> 条旧库料号' . ($total > $per ? ' · 第 ' . $page . ' 页' : '') . '</span><span class="tiny">原始 CIS 数据，无价格/库存；价格请回到品类页看演示报价</span></div>';
$highlight = static function (string $text, string $needle): string {
    $escaped = CuiHtml::e($text);
    $n = CuiHtml::e($needle);
    return $n === '' ? $escaped : str_ireplace($n, '<mark>' . $n . '</mark>', $escaped);
};
$rows = [];
foreach ($parts as $p) {
    $partNo = (string) $p['part_number'];
    $lc = $lifecycle[$partNo] ?? null;
    $lcLabel = LegacyPartLifecycleService::label((string) ($lc['lifecycle_status'] ?? 'unknown'));
    $replacement = (string) ($lc['replacement_part_no'] ?? '');
    $stock = $inventory[$partNo] ?? null;
    $stockText = $stock !== null ? number_format((float) $stock['qty'], 0) . ' / ' . (int) $stock['lots'] . ' 批' : '—';
    $disposition = '';
    if ($stock !== null && (string) ($lc['lifecycle_status'] ?? '') === 'eol') { $disposition = $stockText . '<br><span class="tiny">优先消耗库存</span>'; }
    else { $disposition = $stockText; }
    $rows[] = [
        '<code>' . CuiHtml::e($partNo) . '</code>',
        $highlight((string) $p['component_name'], $q),
        $highlight((string) $p['description'], $q),
        CuiHtml::e((string) $p['package_type']),
        CuiHtml::e((string) $p['value']),
        CuiHtml::e(MaterialCategory::subName($meta, (string) $p['subcategory_key'])),
        CuiHtml::e($lcLabel) . ($replacement !== '' ? '<br><a class="link" href="' . Cui::url('/search?q=' . rawurlencode($replacement)) . '">替代 ' . CuiHtml::e($replacement) . '</a>' : ''),
        $disposition,
        '<a class="link" href="' . Cui::url('/search?q=' . rawurlencode($partNo)) . '">找在售</a> '
        . '<a class="link" href="' . Cui::url('/demands?tab=publish&q=' . rawurlencode($partNo)) . '">发布需求</a> '
        . '<a class="link" href="' . Cui::url($base . $qs(['recommend' => $partNo])) . '">推荐替代</a>',
    ];
}
if ($rows === []) { echo CuiEmpty::render('没有匹配的旧库料号', '换关键词或子类。'); }
else { echo CuiCard::render('<div class="table-wrap">' . CuiTable::render(['料号', '名称', '描述', '封装', '参数', '子类', '生命周期', '库存/处置', '下一步'], $rows) . '</div>'); }
if ($total > $per) {
    $pages = (int) ceil($total / $per);
    echo '<nav class="cat-pager">';
    if ($page > 1) { echo '<a href="' . Cui::url($base . $qs(['page' => $page - 1])) . '">← 上一页</a>'; }
    for ($i = 1; $i <= min($pages, 8); $i++) { echo '<a class="' . ($i === $page ? 'active' : '') . '" href="' . Cui::url($base . $qs(['page' => $i])) . '">' . $i . '</a>'; }
    if ($page < $pages) { echo '<a href="' . Cui::url($base . $qs(['page' => $page + 1])) . '">下一页 →</a>'; }
    echo '</nav>';
}
