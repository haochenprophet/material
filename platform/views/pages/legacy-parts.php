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
    $rows[] = [
        '<code>' . CuiHtml::e((string) $p['part_number']) . '</code>',
        $highlight((string) $p['component_name'], $q),
        $highlight((string) $p['description'], $q),
        CuiHtml::e((string) $p['package_type']),
        CuiHtml::e((string) $p['value']),
        CuiHtml::e(MaterialCategory::subName($meta, (string) $p['subcategory_key'])),
        '<a class="link" href="' . Cui::url('/search?q=' . rawurlencode((string) $p['part_number'])) . '">找在售</a> '
        . '<a class="link" href="' . Cui::url('/demands?tab=publish&q=' . rawurlencode((string) $p['part_number'])) . '">发布需求</a>',
    ];
}
if ($rows === []) { echo CuiEmpty::render('没有匹配的旧库料号', '换关键词或子类。'); }
else { echo CuiCard::render('<div class="table-wrap">' . CuiTable::render(['料号', '名称', '描述', '封装', '参数', '子类', '下一步'], $rows) . '</div>'); }
if ($total > $per) {
    $pages = (int) ceil($total / $per);
    echo '<nav class="cat-pager">';
    if ($page > 1) { echo '<a href="' . Cui::url($base . $qs(['page' => $page - 1])) . '">← 上一页</a>'; }
    for ($i = 1; $i <= min($pages, 8); $i++) { echo '<a class="' . ($i === $page ? 'active' : '') . '" href="' . Cui::url($base . $qs(['page' => $i])) . '">' . $i . '</a>'; }
    if ($page < $pages) { echo '<a href="' . Cui::url($base . $qs(['page' => $page + 1])) . '">下一页 →</a>'; }
    echo '</nav>';
}
