<?php
declare(strict_types=1);
$cats = MaterialCategory::all();
$rows = [];
$fixture = json_decode((string) file_get_contents(PLATFORM_PATH . '/database/fixtures/category-samples.json'), true);
$fixtureCounts = [];
foreach ($fixture['categories'] ?? [] as $k => $c) { $fixtureCounts[$k] = count($c['samples'] ?? []); }
if (Database::configured()) {
    $pdo = Database::pdo();
    $stmt = $pdo->query("SELECT category_key, COUNT(*) materials, COUNT(DISTINCT code) codes, COUNT(DISTINCT part_number) pns, SUM(CASE WHEN attributes_summary IS NULL OR JSON_UNQUOTE(JSON_EXTRACT(attributes_summary,'$.sample'))<>'true' THEN 1 ELSE 0 END) unsourced FROM material WHERE category_key IS NOT NULL AND deleted_at IS NULL GROUP BY category_key");
    $m = [];
    foreach ($stmt->fetchAll() ?: [] as $r) { $m[$r['category_key']] = $r; }
    $l = [];
    foreach ($pdo->query("SELECT m.category_key, COUNT(*) c FROM listing l JOIN material m ON m.id=l.material_id WHERE m.category_key IS NOT NULL AND l.deleted_at IS NULL GROUP BY m.category_key")->fetchAll() ?: [] as $r) {
        $l[$r['category_key']] = (int) $r['c'];
    }
    foreach ($cats as $key => $c) {
        $x = $m[$key] ?? [];
        $materials = (int) ($x['materials'] ?? 0); $unsourced = (int) ($x['unsourced'] ?? 0); $listings = (int) ($l[$key] ?? 0);
        $impact = $materials === 0 ? '无物料-搜索缺失' : ($listings === 0 ? '不可报价' : ($unsourced > 0 ? '参数缺失' : '正常'));
        $rows[] = [
            $c['name'], $materials, (int) ($x['codes'] ?? 0),
            (int) ($x['pns'] ?? 0), $unsourced, $listings,
            $impact,
            $fixtureCounts[$key] ?? 0,
        ];
    }
}
echo CuiBreadcrumb::render([['label' => '运营后台', 'href' => '/admin/orders'], ['label' => '品类数据质量']]);
echo CuiPageHeader::render(['title' => '品类数据质量', 'subtitle' => 'code/料号重复、sample 标记、报价覆盖与 fixture 对账。']);
echo '<div class="alert alert-ok">数据源：<code>hardware.sql</code> 25,270 行 / 13 类；演示报价 104 条；价格为演示参考。</div>';
$affected = 0; foreach ($rows as $row) { if (($row[6] ?? '') !== '正常') { $affected++; } }
if ($affected > 0) { echo '<div class="callout warn"><b>客户影响：</b>' . $affected . ' 个品类存在搜索缺失/不可报价/参数缺失，优先补物料与参数。</div>'; }
echo CuiTable::render(['品类', '材料', '唯一 code', '唯一料号', '未标 sample', '在售 listing', '客户影响', 'fixture'], $rows);
echo '<p class="small muted">重复定义：材料数 ≠ 唯一 code 或唯一料号；未标 sample >0 需重跑 seed；fixture 应为 8/类。</p>';
