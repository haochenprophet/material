<?php
declare(strict_types=1);
/** 库存账本：stock_balance + stock_reservation 实账，只读。 */
$rows = [];
$reservations = [];
$summary = ['skus' => 0, 'on_hand' => 0.0, 'reserved' => 0.0, 'available' => 0.0];
$error = null;
if (Database::configured()) {
    try {
        $pdo = Database::pdo();
        $rows = $pdo->query('SELECT sb.material_id,sb.warehouse_id,sb.lot_id,sb.on_hand,sb.reserved,sb.updated_at,m.part_number,m.name,w.name AS warehouse_name FROM stock_balance sb LEFT JOIN material m ON m.id=sb.material_id LEFT JOIN warehouse w ON w.id=sb.warehouse_id ORDER BY sb.updated_at DESC LIMIT 200')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $reservations = $pdo->query("SELECT id,material_id,warehouse_id,qty,ref_type,ref_id,line_no,status,expires_at FROM stock_reservation ORDER BY id DESC LIMIT 50")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $summary['skus'] = count($rows);
        foreach ($rows as $r) {
            $summary['on_hand'] += (float) $r['on_hand'];
            $summary['reserved'] += (float) $r['reserved'];
            $summary['available'] += max(0.0, (float) $r['on_hand'] - (float) $r['reserved']);
        }
    } catch (Throwable $e) { $error = UserError::message($e, '数据读取失败'); }
}
echo CuiBreadcrumb::render([['label' => '运营后台', 'href' => '/admin/orders'], ['label' => '库存账本']]);
echo CuiPageHeader::render(['title' => '库存账本', 'subtitle' => 'stock_balance 实账 + stock_reservation 预占；支付消耗、取消释放。', 'actions' => [CuiButton::render(['label' => '质量分析', 'href' => '/quality/analytics']), CuiButton::render(['label' => '采购/跟单', 'href' => '/supply-chain'])]]);
if ($error !== null) { echo '<div class="alert alert-error">' . CuiHtml::e($error) . '</div>'; }
echo '<div class="kpis"><div class="kpi"><b>' . (int) $summary['skus'] . '</b><span>库存行</span><em>material×warehouse</em></div><div class="kpi"><b>' . number_format((float) $summary['on_hand'], 2) . '</b><span>在库</span><em>on_hand</em></div><div class="kpi"><b>' . number_format((float) $summary['reserved'], 2) . '</b><span>预占</span><em>reserved</em></div><div class="kpi"><b>' . number_format((float) $summary['available'], 2) . '</b><span>可用</span><em>on_hand - reserved</em></div></div>';
echo '<div class="service-panel"><div class="section-head"><h2>库存余额</h2><span>' . count($rows) . ' 行</span></div>';
if ($rows === []) {
    echo '<p class="hint">暂无库存账本；下单会自动建账，支付后扣减。</p>';
} else {
    $table = [];
    foreach ($rows as $r) { $table[] = [CuiHtml::e((string) ($r['part_number'] ?? '#' . $r['material_id'])), CuiHtml::e((string) ($r['name'] ?? '')), CuiHtml::e((string) ($r['warehouse_name'] ?? $r['warehouse_id'])), number_format((float) $r['on_hand'], 2), number_format((float) $r['reserved'], 2), number_format(max(0.0, (float) $r['on_hand'] - (float) $r['reserved']), 2), CuiHtml::e((string) $r['updated_at'])]; }
    echo CuiTable::render(['料号', '名称', '仓库', '在库', '预占', '可用', '更新'], $table);
}
echo '</div>';
echo '<div class="service-panel"><div class="section-head"><h2>最近预占</h2><span>' . count($reservations) . ' 条</span></div>';
if ($reservations === []) {
    echo '<p class="hint">暂无预占记录。</p>';
} else {
    $resTable = [];
    foreach ($reservations as $r) { $resTable[] = ['#' . (int) $r['id'], (int) $r['material_id'], (int) $r['warehouse_id'], number_format((float) $r['qty'], 2), CuiHtml::e((string) $r['ref_type'] . ':' . (string) $r['ref_id']), CuiBadge::render((string) $r['status'], (string) $r['status'] === 'active' ? 'warn' : 'ok'), CuiHtml::e((string) ($r['expires_at'] ?? ''))]; }
    echo CuiTable::render(['ID', '物料', '仓库', '数量', '来源', '状态', '到期'], $resTable);
}
echo '</div>';
