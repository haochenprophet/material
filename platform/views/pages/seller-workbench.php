<?php
declare(strict_types=1);
/** 独立卖家工作台：真实待办、提报、财务与主 CTA；不再复用提报表单。 */
$dbReady = Database::configured();
$storeId = MerchantContext::storeId();
$rows = [];
$finance = null;
$sellerOrg = null;
$notice = null;
if ($dbReady) {
    try {
        $pdo = Database::pdo();
        $rows = (new PdoSellerListingRepository($pdo))->all($storeId, 50);
        $financeRepo = new PdoFinanceRepository($pdo);
        $sellerOrg = $financeRepo->resolveSellerOrg((int) (Auth::id() ?? 0));
        if ($sellerOrg !== null) { $finance = $financeRepo->sellerSummary($sellerOrg); }
    } catch (Throwable $e) {
        $notice = '卖家数据读取失败：' . UserError::message($e, '数据读取失败');
    }
}
$pending = 0; $rejected = 0; $listed = 0;
foreach ($rows as $r) {
    $st = (string) ($r['status'] ?? '');
    if ($st === 'pending_review') { $pending++; }
    if ($st === 'rejected') { $rejected++; }
    if ($st === 'listed') { $listed++; }
}
$quotePending = 0; $orderPending = 0;
if ($dbReady) {
    try {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM sc_rfq_quote WHERE supplier_id=? AND status IN (\'submitted\',\'accepted\')');
        $stmt->execute([(int) (Auth::id() ?? 0)]);
        $quotePending = (int) $stmt->fetchColumn();
        $supplierCode = (string) ($pdo->query('SELECT code FROM sc_supplier WHERE id=' . (int) (Auth::id() ?? 0) . ' LIMIT 1')->fetchColumn() ?: '');
        if ($supplierCode !== '') {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM sc_trade_order WHERE seller_code=? AND status IN ('pending_confirm','confirmed','shipped')");
            $stmt->execute([$supplierCode]);
            $orderPending = (int) $stmt->fetchColumn();
        }
    } catch (Throwable) { $quotePending = 0; $orderPending = 0; }
}
echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '卖家工作台']]);
echo CuiPageHeader::render([
    'title' => '卖家工作台',
    'subtitle' => $storeId !== null ? '店铺 #' . $storeId . ' · 待办、提报、价格库存与收益' : '管理员视角 / 未绑定店铺',
    'actions' => [
        CuiButton::render(['label' => '提报物料', 'variant' => 'primary', 'href' => '/seller/listings/new']),
        CuiButton::render(['label' => I18n::t('side.my_shop'), 'icon' => 'box', 'href' => '/seller/store']),
        CuiButton::render(['label' => '我要买', 'icon' => 'search', 'href' => '/buyer/requirements']),
        CuiButton::render(['label' => '我的提报', 'href' => '/seller/listings']),
        CuiButton::render(['label' => '物料图片', 'href' => '/seller/images']),
        CuiButton::render(['label' => '卖家订单', 'href' => '/seller/orders']),
    ],
]);
echo CuiSectionSearch::render('listings', '', '搜索在售物料标题 / 描述');
if (!$dbReady) {
    echo '<div class="alert alert-info">演示模式未配置数据库：工作台只展示空态与入口。</div>';
} elseif ($storeId === null && !Auth::can('admin.view')) {
    echo '<div class="alert alert-warn">当前账号未绑定商家店铺，请先完成商家认证或联系运营。</div>';
}
if ($notice !== null) { echo '<div class="alert alert-error" role="alert">' . CuiHtml::e($notice) . '</div>'; }
$nextAction = $quotePending > 0 ? ['label' => '处理 ' . $quotePending . ' 条报价', 'href' => '/demands?tab=square'] : ($orderPending > 0 ? ['label' => '跟进 ' . $orderPending . ' 个订单', 'href' => '/seller/orders'] : ($pending > 0 ? ['label' => '跟进 ' . $pending . ' 条待审提报', 'href' => '/seller/listings'] : ['label' => '提交物料', 'href' => '/seller/listings/new']));
echo '<div class="seller-priority"><div><span class="cat-kicker">SELLER NEXT STEP</span><b>今天先做</b><span>待报价 ' . $quotePending . ' · 进行中订单 ' . $orderPending . ' · 待审提报 ' . $pending . ' · 待结算 ' . ($finance !== null ? Cui::money((float) $finance['settle_pending']) : 'N/A') . '</span></div><a class="btn btn-primary" href="' . Cui::url($nextAction['href']) . '">' . CuiHtml::e($nextAction['label']) . ' →</a></div>';
echo '<div class="kpis">'
    . '<div class="kpi"><b>' . $pending . '</b><span>待审核</span><em>需要跟进</em></div>'
    . '<div class="kpi"><b>' . $rejected . '</b><span>已驳回</span><em>查看原因</em></div>'
    . '<div class="kpi"><b>' . $listed . '</b><span>已上架</span><em>可被买家搜索</em></div>'
    . '<div class="kpi"><b>' . ($finance !== null ? '¥' . number_format((float) $finance['settle_pending'], 2) : 'N/A') . '</b><span>待结算</span><em>' . ($sellerOrg !== null ? '企业 #' . $sellerOrg : '未绑定企业') . '</em></div>'
    . '</div>';
echo '<div class="commerce-section"><div class="section-head"><h2>最近提报</h2><span>' . count($rows) . ' 条</span></div>';
if ($rows === []) {
    echo CuiEmpty::render('还没有提报', '提交物料后，审核、上架和收益会在这里汇总。', CuiButton::render(['label' => '提报物料', 'variant' => 'primary', 'href' => '/seller/listings/new']));
} else {
    $table = [];
    foreach (array_slice($rows, 0, 8) as $r) {
        $status = (string) ($r['status'] ?? '');
        $table[] = [
            '#' . (int) ($r['id'] ?? 0),
            CuiHtml::e((string) ($r['part_number'] ?? '')),
            CuiHtml::e((string) ($r['title'] ?? '')),
            '¥' . number_format((float) ($r['price'] ?? 0), 2),
            number_format((float) ($r['quantity'] ?? 0), 0),
            CuiBadge::render(PdoSellerListingRepository::label($status), PdoSellerListingRepository::kind($status)),
            CuiHtml::e((string) ($r['review_reason'] ?? '')),
        ];
    }
    echo CuiTable::render(['ID', 'MPN', '标题', '价格', '库存', '状态', '审核反馈'], $table);
    echo '<p><a class="btn btn-sm" href="' . Cui::url('/seller/listings') . '">查看全部提报 →</a></p>';
}
echo '</div>';
echo '<div class="commerce-section"><div class="section-head"><h2>收益与结算</h2><span>真实数据，无记录显示 N/A</span></div>';
if ($finance !== null) {
    echo '<div class="kpis">'
        . '<div class="kpi"><b>¥' . number_format((float) $finance['gross'], 2) . '</b><span>累计成交</span></div>'
        . '<div class="kpi"><b>¥' . number_format((float) $finance['commission'] + (float) $finance['service_fee'], 2) . '</b><span>平台费用</span></div>'
        . '<div class="kpi"><b>¥' . number_format((float) $finance['settle_pending'], 2) . '</b><span>待结算</span></div>'
        . '</div><p><a class="btn btn-sm" href="' . Cui::url('/finance?as=seller') . '">查看财务明细 →</a></p>';
} else {
    echo '<p class="hint">未绑定企业，暂无收益汇总。绑定后可查看成交、佣金、净额与待结算。</p>';
}
echo '</div>';

if ($dbReady && $storeId !== null) {
    try {
        $sellerTimeline = (new StoreManagementService(Database::pdo()))->activityTimeline($storeId, 15);
        if ($sellerTimeline !== []) {
            echo '<div class="commerce-section"><div class="section-head"><h2>经营动态</h2><span>店铺 ' . (int) $storeId . ' · 最近 ' . count($sellerTimeline) . ' 条</span></div>'
                . CuiTimeline::render($sellerTimeline, ['label' => '卖家经营时间线', 'order' => 'desc', 'density' => 'compact', 'limit' => 12, 'searchable' => true])
                . '</div>';
        }
    } catch (Throwable $e) {
        AppLog::warning(__FILE__, $e);
    }
}
