<?php
declare(strict_types=1);
/** @var string $id */
$dbProduct = null;
if (CatalogRepositoryFactory::source() === 'db') {
    $dbProduct = CatalogRepositoryFactory::make()->find((string) ($id ?? ''));
}
$d = $dbProduct !== null ? (new CatalogDetailPresenter())->present($dbProduct) : DemoData::detail();
$productJsonLd = null;
if ($dbProduct !== null && Database::configured()) {
    $ldUrl = Cui::absoluteUrl('/p/p' . (int) ($dbProduct['listing_id'] ?? 0));
    $priceRaw = $dbProduct['price'] ?? $d['price'] ?? null;
    $price = is_numeric($priceRaw) ? (float) $priceRaw : null;
    if ($price === null && is_string($priceRaw)) {
        $price = preg_match('/(\d+(?:\.\d+)?)/', $priceRaw, $m) === 1 ? (float) $m[1] : null;
    }
    $productJsonLd = [
        '@context' => 'https://schema.org',
        '@type' => 'Product',
        'name' => (string) ($d['title'] ?? $dbProduct['title'] ?? '物料'),
        'description' => (string) ($dbProduct['description'] ?? $dbProduct['title'] ?? ''),
        'url' => $ldUrl,
    ];
    $partNumber = trim((string) ($dbProduct['part_number'] ?? ''));
    if ($partNumber !== '') {
        $productJsonLd['sku'] = $partNumber;
        $productJsonLd['mpn'] = $partNumber;
    }
    $brandName = trim((string) ($dbProduct['brand_name'] ?? ''));
    if ($brandName !== '') {
        $productJsonLd['brand'] = ['@type' => 'Brand', 'name' => $brandName];
    }
    $imagePath = trim((string) ($dbProduct['image_path'] ?? ''));
    if ($imagePath !== '') {
        $productJsonLd['image'] = Cui::absoluteUrl($imagePath);
    }
    $rating = (float) ($dbProduct['rating'] ?? 0);
    $reviewCount = (int) ($dbProduct['review_count'] ?? 0);
    if ($rating > 0 && $reviewCount > 0) {
        $productJsonLd['aggregateRating'] = [
            '@type' => 'AggregateRating',
            'ratingValue' => round($rating, 1),
            'reviewCount' => $reviewCount,
            'bestRating' => 5,
            'worstRating' => 1,
        ];
    }
    if ($price !== null && $price > 0) {
        $condition = strtolower(trim((string) ($dbProduct['item_condition'] ?? $dbProduct['condition'] ?? '')));
        $conditionMap = [
            'new' => 'NewCondition',
            'surplus' => 'UsedCondition',
            'refurb' => 'RefurbishedCondition',
            'used' => 'UsedCondition',
            'scrap' => 'DamagedCondition',
        ];
        $expiresAt = trim((string) ($dbProduct['expires_at'] ?? ''));
        $priceValidUntil = $expiresAt !== '' ? strtotime($expiresAt) : false;
        $productJsonLd['offers'] = [
            '@type' => 'Offer',
            'url' => $ldUrl,
            'priceCurrency' => (string) ($dbProduct['currency'] ?? 'CNY'),
            'price' => number_format($price, 2, '.', ''),
            'availability' => ((float) ($dbProduct['quantity'] ?? 0) > 0) ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
            'itemCondition' => 'https://schema.org/' . ($conditionMap[$condition] ?? 'UsedCondition'),
            'seller' => ['@type' => 'Organization', 'name' => (string) ($dbProduct['store_name'] ?? $d['seller'] ?? '商家')],
        ];
        if ($priceValidUntil !== false && $priceValidUntil > time()) {
            $productJsonLd['offers']['priceValidUntil'] = date('Y-m-d', $priceValidUntil);
        }
    }
    $breadcrumb = null;
    $crumbs = [];
    $position = 1;
    foreach ((array) ($d['crumbs'] ?? []) as $crumb) {
        if (!is_array($crumb) || empty($crumb['label'])) { continue; }
        $item = ['@type' => 'ListItem', 'position' => $position++, 'name' => (string) $crumb['label']];
        if (!empty($crumb['href'])) { $item['item'] = Cui::absoluteUrl((string) $crumb['href']); }
        $crumbs[] = $item;
    }
    if ($crumbs !== []) {
        $breadcrumb = ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $crumbs];
    }
}

$images = [];
$prov = null;
$legacyComments = [];
$comments = ['items' => [], 'next' => 0, 'count' => 0, 'total' => 0, 'has_more' => false];
$reviews = [];
$credit = null;
$store = null;
$reviewRepo = null;
$distribution = [];
$history = [];
$historyPoints = [];
$historySpark = '';
$uid = Auth::check() ? (int) (Auth::id() ?? 0) : 0;
$materialId = 0;
$materialFiles = [];
$materialFileRepo = null;
$canUploadMaterial = false;
$quoteUrl = '/login?next=' . rawurlencode('/p/' . (int) ($dbProduct['listing_id'] ?? 0));
$quoteAllowed = Auth::check() && Auth::can('quote.create');
if ($dbProduct !== null && $quoteAllowed) {
    $quotePart = trim((string) ($dbProduct['part_number'] ?? ''));
    $quotePrice = preg_replace('/[^0-9.]/', '', (string) ($dbProduct['price'] ?? '0')) ?: '0';
    $quoteLine = '1|' . $quotePart . '|1|' . $quotePrice . '|' . (string) ($dbProduct['title'] ?? '') . '|个';
    $quoteUrl = '';
}
$commentEntityType = 'material';
$commentEntityId = '';
$commentEntityLabel = '';
$commentReturnUrl = '';
if ($dbProduct !== null && Database::configured()) {
    $pdo = Database::pdo();
    $commerce = new PdoCommerceRepository($pdo);
    $materialId = (int) ($dbProduct['material_id'] ?? 0);
    $storeId = (int) ($dbProduct['store_id'] ?? 0);
    $images = $commerce->images($materialId);
    $prov = $commerce->provenance($materialId);
    $legacyComments = $commerce->commentsTree($materialId);
    $commentEntityId = (string) $materialId;
    $commentReturnUrl = '/p/' . (int) ($dbProduct['listing_id'] ?? 0) . '#comments';
    try {
        $commentService = new EntityInteractionService($pdo);
        $comments = $commentService->commentsThread('material', $commentEntityId, 0, 20, $uid);
        $commentEntityLabel = $commentService->entityLabel('material', $commentEntityId);
    } catch (Throwable $e) {
        AppLog::warning(__FILE__, $e);
    }
    $reviewRepo = new PdoReviewRepository($pdo);
    $reviews = $reviewRepo->forMaterial($materialId, 20);
    $distribution = $reviewRepo->distribution($materialId);
    $materialFileRepo = new PdoFileRepository($pdo);
    $materialFiles = $materialFileRepo->filesForObject('material', (string) $materialId, $uid > 0 ? $uid : null, $uid > 0 ? $materialFileRepo->enterpriseIdForUser($uid) : null, FilePolicy::PAGE_LIMIT, Auth::role() === 'admin');
    $canUploadMaterial = Auth::check() && (Auth::can('listing.create') || Auth::role() === 'admin');
    /* 规格书：文件中心上传优先 + 历史附件/外链兼容 + 无上传时实时生成。 */
    $datasheetPanel = null;
    $dsPageId = (int) ($dbProduct['listing_id'] ?? 0);
    if ($dsPageId > 0) {
        try {
            $dsRepo = new MaterialDatasheetRepository($pdo);
            $dsMaterial = $dsRepo->material($materialId) ?? [];
            $listingFiles = $materialFileRepo->filesForObject('listing', (string) $dsPageId, $uid > 0 ? $uid : null, $uid > 0 ? $materialFileRepo->enterpriseIdForUser($uid) : null, FilePolicy::PAGE_LIMIT, Auth::role() === 'admin', 'datasheet');
            $datasheetPanel = MaterialDatasheet::panelData(
                $dsMaterial,
                $materialId,
                $dsPageId,
                $materialFiles,
                $listingFiles,
                $dsRepo->legacyAttachments($materialId),
                (string) ($d['title'] ?? ''),
                $dsRepo->brandName((int) ($dsMaterial['brand_id'] ?? 0))
            );
        } catch (Throwable $e) {
            AppLog::warning(__FILE__, $e);
        }
    }
    $credit = (new PdoCreditRepository($pdo))->material($materialId);
    $history = (new PdoCreditRepository($pdo))->history('material', $materialId, 10);
    $historyPoints = (new CreditHistory())->points($history);
    $historySpark = (new CreditHistory())->sparkline($historyPoints, 320, 64);
    if ($storeId > 0) {
        $store = (new PdoStoreRepository($pdo))->findById($storeId);
        if ($store !== null) {
            $d['seller'] = (string) $store['name'];
            $d['badges'][] = ['商家 ' . (string) ($store['grade'] ?? 'NA'), 'blue'];
        }
    }
    if ($credit !== null) {
        $d['badges'][] = ['信用 ' . (string) $credit['grade'] . ' · ' . (int) $credit['score'], 'ok'];
    }
}
if ($dbProduct === null && (($id ?? 'p1') !== 'p1')) {
    $p = DemoData::product((string) $id);
    if ($p === null) {
        echo CuiEmpty::render('物料不存在', '可能已下架，去看同类物料。', CuiButton::render(['label' => '返回搜索', 'href' => '/search']));
        return;
    }
    $d['title'] = $p['title'];
    $d['price'] = $p['price'];
    $d['unit'] = $p['unit'] ?? '个';
    $d['badges'] = [[$p['badge'] ?? '在售', 'ok'], ['寄售', 'blue'], [$p['location'] ?? '', '']];
    $d['stock'] = $p['stock'];
}
/* 规格书入口：无数据库/演示模式仅提供实时生成版。 */
$dsPageId = $dsPageId ?? '';
if ((string) $dsPageId === '') {
    $demoPageId = (string) ($id ?? $d['id'] ?? 'p1');
    $demoData = MaterialDatasheet::demoData($d);
    $datasheetPanel = MaterialDatasheet::panelData($demoData['material'], 0, 0, [], [], [], (string) ($d['title'] ?? '物料'), '');
    if ($demoPageId !== '') {
        $dsPageUrl = '/p/' . rawurlencode($demoPageId) . '/datasheet';
        $dsDownloadUrl = $dsPageUrl . '?download=1';
    }
} else {
    $dsPageUrl = '/p/' . (int) $dsPageId . '/datasheet';
    $dsDownloadUrl = $dsPageUrl . '?download=1';
}

$commentCount = 0;
$commentEntityId = (string) ($dbProduct['material_id'] ?? $d['id']);
if (Database::configured()) {
    try { $commentCount = (new PdoCommentRepository(Database::pdo()))->count('material', $commentEntityId); } catch (Throwable $e) { AppLog::warning(__FILE__, $e); }
}
echo CuiBreadcrumb::render($d['crumbs']);
if ($productJsonLd !== null) {
    $schema = $breadcrumb !== null ? [$productJsonLd, $breadcrumb] : $productJsonLd;
    echo '<script type="application/ld+json" nonce="' . CuiHtml::e(Cui::cspNonce()) . '">' . json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>';
}
echo CuiPageHeader::render([
    'title' => $d['title'],
    'subtitle' => '检测报告随货 · 30 天质保 · 寄售/撮合均可开票',
    'actions' => [
        CuiButton::render(['label' => '规格书', 'icon' => 'file', 'href' => $dsPageUrl ?? ('/p/' . rawurlencode((string) ($id ?? 'p1')) . '/datasheet')]),
        CuiButton::render(['label' => '评论 ' . $commentCount, 'icon' => 'chat', 'href' => '/comments?entity_type=material&entity_id=' . rawurlencode($commentEntityId)]),
        CuiButton::render(['label' => '分享', 'icon' => 'share', 'data' => ['action' => 'toast', 'toast' => '已复制分享链接']]),
    ],
]);
if (($dbProduct['material_id'] ?? 0) > 0) {
    $interactionType = 'material';
    $interactionId = (string) $dbProduct['material_id'];
    $interactionReturn = '/p/' . (int) ($dbProduct['listing_id'] ?? 0);
    require PLATFORM_PATH . '/views/components/interaction-bar.php';
}

$badges = '';
foreach ($d['badges'] as $b) {
    $badges .= CuiBadge::render((string) $b[0], (string) $b[1]);
}

echo '<div class="detail-grid">';
$orderNotice = Cui::flash('order_notice');
$orderError = Cui::flash('order_error');
if ($orderNotice !== null) { echo '<div class="alert alert-ok" role="status">' . CuiHtml::e($orderNotice) . '</div>'; }
if ($orderError !== null) { echo '<div class="alert alert-error" role="alert">' . CuiHtml::e($orderError) . '</div>'; }
echo '<div class="detail-gallery">';
if ($images !== []) {
    $main = (string) $images[0]['path'];
    $gallery = '<div class="gallery"><div class="main-img"><img src="' . CuiHtml::e($main) . '" alt="' . CuiHtml::e($d['title']) . '"></div><div class="thumbs">';
    foreach ($images as $img) {
        $gallery .= '<a href="#gallery" class="thumb-link" data-src="' . CuiHtml::e((string) $img['path']) . '"><img src="' . CuiHtml::e((string) $img['path']) . '" alt=""></a>';
    }
    $gallery .= '</div></div>';
    echo CuiCard::render($gallery, ['class' => 'gallery-card']);
} else {
    echo CuiCard::render('<div class="gallery"><div class="main-img">' . CuiHtml::e($d['title']) . ' · 实拍图</div><div class="thumbs"><span></span><span></span><span></span><span></span></div></div>', ['class' => 'gallery-card']);
}
echo '</div>';

$buy = '<div class="meta-row">' . $badges . '</div>';
$buy .= '<h2 class="title-lg">' . CuiHtml::e($d['title']) . '</h2>';
$buy .= '<div class="price-lg">' . CuiHtml::e($d['price']) . ' <small>/ ' . CuiHtml::e($d['unit']) . '（' . CuiHtml::e($d['tax']) . '）</small></div>';
/* 关键规格摘要：工程师先确认“是不是我要的规格”，再决定询价 */
$specPanel = MaterialSpecPanel::build([
    'title' => (string) ($d['title'] ?? ''),
    'package' => (string) ($d['package'] ?? ''),
    'specs' => (array) ($d['specs'] ?? []),
    'description' => (string) ($dbProduct['description'] ?? ''),
    'category_key' => (string) ($dbProduct['category_key'] ?? ''),
], (string) ($dbProduct['category_key'] ?? ''));
if (($specPanel['strip'] ?? []) !== []) {
    $buy .= '<div class="spec-strip" aria-label="关键规格">';
    foreach ($specPanel['strip'] as $sp) {
        $buy .= '<span class="spec-pill"><span>' . CuiHtml::e((string) $sp['label']) . '</span><b>' . CuiHtml::e((string) $sp['value']) . '</b></span>';
    }
    $buy .= '</div>';
}
$buy .= CuiTable::render(['数量', '单价'], array_map(static fn ($t) => [$t[0], $t[1]], $d['tier']), ['class' => 'tier-table static-table compact']);
$buy .= '<div class="kv"><b>库存</b><span>' . CuiHtml::e($d['stock']) . '</span><b>交期</b><span>' . CuiHtml::e($d['lead']) . '</span><b>质保</b><span>' . CuiHtml::e($d['warranty']) . '</span><b>封装</b><span>' . CuiHtml::e($d['package']) . '</span><b>卖家</b><span>' . CuiHtml::e($d['seller']) . '</span></div>';
if ($dbProduct !== null && $quoteAllowed) {
    $buy .= '<form method="post" action="' . Cui::url('/buyer/rfqs/create') . '" class="buy-rfq-form">' . Cui::csrfField()
        . '<input type="hidden" name="title" value="' . CuiHtml::e((string) ($dbProduct['title'] ?? '物料') . ' 询价') . '">'
        . '<input type="hidden" name="deadline" value="' . CuiHtml::e(date('Y-m-d', strtotime('+7 days'))) . '">'
        . '<input type="hidden" name="lines" value="' . CuiHtml::e($quoteLine) . '">'
        . '<button class="btn btn-primary" type="submit">加入询价</button></form>';
    $buy .= '<form method="post" action="' . Cui::url('/buyer/orders/create') . '" class="buy-order-form">' . Cui::csrfField()
        . '<input type="hidden" name="listing_id" value="' . (int) ($dbProduct['listing_id'] ?? 0) . '">'
        . '<input type="hidden" name="qty" value="1">'
        . '<input type="hidden" name="channel" value="sandbox">'
        . '<input type="hidden" name="idempotency_key" value="web:' . bin2hex(random_bytes(8)) . '">'
        . '<button class="btn btn-sm" type="submit">立即下单</button></form>';
    $buy .= '<p class="hint">下单需已绑定采购组织/企业；支付与结算在订单页继续。</p>';
    $buy .= '<div class="buy-actions">' . CuiButton::render(['label' => '购买咨询', 'href' => '/support?category=' . rawurlencode('订单与合同') . '&subject=' . rawurlencode((string) $d['title'] . ' 购买咨询')]) . '</div>';
} else {
    $buy .= '<div class="buy-actions">' . CuiButton::render(['label' => $quoteAllowed ? '创建询价' : '登录后询价', 'href' => $quoteUrl]) . CuiButton::render(['label' => '购买咨询', 'variant' => 'primary', 'href' => '/support?category=' . rawurlencode('订单与合同') . '&subject=' . rawurlencode((string) $d['title'] . ' 购买咨询')]) . '</div>';
}
$buy .= '<p class="hint"><a href="#spec-sheet">查看规格书</a> · <a href="#material-files">物料附件</a> · <a href="' . Cui::url('/issues/new?source_channel=material&source_ref_type=material&source_ref_id=' . rawurlencode((string) ($dbProduct['material_id'] ?? ''))) . '">问题反馈</a></p>';
if ($store !== null) {
    $buy .= '<div class="merchant-mini"><div><b>' . CuiHtml::e((string) $store['name']) . '</b><br><small class="muted">商家信用 ' . CuiHtml::e((string) ($store['grade'] ?? 'NA')) . ' · 评分 ' . number_format((float) ($store['rating'] ?? 0), 1) . '</small></div>'
        . CuiButton::render(['label' => '进入商家商城', 'href' => '/shop/' . rawurlencode((string) $store['slug'])]) . '</div>';
}

echo '<div class="detail-buy">';
echo CuiCard::render($buy, ['class' => 'buybox']);
if ($dbProduct !== null) {
    $qcGrade = (string) ($dbProduct['grade'] ?? 'NA');
    $qcStatus = trim((string) ($dbProduct['qc_status'] ?? ''));
    $warrantyDays = (int) ($dbProduct['warranty_days'] ?? 0);
    $qcText = $qcGrade !== 'NA' ? '质检等级 ' . $qcGrade . '（来源：listing grade）' : '未质检';
    if ($qcStatus !== '') { $qcText .= ' · 状态 ' . $qcStatus; }
    $trustBadges = CuiBadge::render($qcGrade !== 'NA' ? $qcGrade . ' 级' : '未质检', $qcGrade !== 'NA' ? 'ok' : 'warn');
    if ($warrantyDays > 0) { $trustBadges .= CuiBadge::render($warrantyDays . ' 天质保', 'blue'); }
    echo CuiCard::render('<div class="section-head"><h3>质检与信任</h3><span>' . CuiHtml::e($qcText) . '</span></div><p class="muted">仅展示数据库已有质检状态；未接入检测报告时不展示报告编号，不对外承诺未完成的检测。</p><div class="trust-row">' . $trustBadges . '</div>');
} else {
    echo CuiCard::render('<div class="section-head"><h3>质检与信任</h3><span>演示模式</span></div><p class="muted">当前为演示数据，无真实质检记录。</p>');
}
echo '</div>';

echo '<div class="detail-specs">';
$specManualUrl = $dsPageUrl ?? ('/p/' . rawurlencode((string) ($id ?? 'p1')) . '/datasheet');
$specHtml = '';
foreach ((array) ($specPanel['groups'] ?? []) as $group) {
    if (($group['key'] ?? '') === 'buyer' || ($group['rows'] ?? []) === []) {
        continue; // 采购维度在右侧报价卡，避免重复
    }
    $dt = '';
    foreach ((array) $group['rows'] as $row) {
        $dt .= '<dt>' . CuiHtml::e((string) $row[0]) . '</dt><dd>' . CuiHtml::e((string) $row[1]) . '</dd>';
    }
    $specHtml .= '<div class="spec-group"><h4>' . CuiHtml::e((string) $group['title']) . '</h4><dl class="spec-kv">' . $dt . '</dl></div>';
}
if ($specHtml === '') {
    $specHtml = CuiTable::render(['参数', '值'], array_map(static fn ($s) => [$s[0], $s[1]], $d['specs']), ['class' => 'compact static-table']);
}
$sameLinks = '';
foreach ((array) ($specPanel['same'] ?? []) as $link) {
    $sameLinks .= '<a class="link" href="' . Cui::url((string) $link['href']) . '">' . CuiHtml::e((string) $link['label']) . '</a> ';
}
echo CuiCard::render(
    CuiCard::header('规格参数', '按角色分组', '<a class="link" href="' . CuiHtml::e(Cui::url($specManualUrl)) . '">查看手册</a>')
    . '<div class="spec-groups">' . $specHtml . '</div>'
    . ($sameLinks !== '' ? '<p class="small" style="margin:10px 0 0">' . $sameLinks . '</p>' : '')
);
echo '</div>';
echo '</div>';

if (isset($datasheetPanel) && is_array($datasheetPanel) && isset($dsPageUrl, $dsDownloadUrl)) {
    require PLATFORM_PATH . '/views/components/material-datasheet-panel.php';
}

if ($materialId > 0) {
    $fileRows = [];
    $materialFilesReturn = '/p/' . (int) ($dbProduct['listing_id'] ?? 0) . '#material-files';
    foreach ($materialFiles as $mf) {
        $key = (string) ($mf['file_key'] ?? '');
        $fileName = (string) ($mf['original_name'] ?? '');
        $roleLabel = FileLinkPolicy::roleLabel((string) ($mf['link_role'] ?? 'attachment'));
        $previewUrl = Cui::url('/files/view?key=' . rawurlencode($key) . '&return=' . rawurlencode($materialFilesReturn));
        $downloadUrl = Cui::url('/files/download?key=' . rawurlencode($key));
        $preview = $key !== '' ? '<a href="' . CuiHtml::e($previewUrl) . '" aria-label="预览文件：' . CuiHtml::e($fileName) . '">' . CuiHtml::e($fileName) . '</a>' : CuiHtml::e($fileName);
        if ((string) ($mf['mime_type'] ?? '') === 'image/png' || str_starts_with((string) ($mf['mime_type'] ?? ''), 'image/')) {
            $preview = '<a href="' . CuiHtml::e($previewUrl) . '" aria-label="预览图片：' . CuiHtml::e($fileName) . '"><img src="' . Cui::url('/files/raw?key=' . rawurlencode($key)) . '" alt="' . CuiHtml::e($fileName) . '" loading="lazy" style="width:96px;height:72px;object-fit:cover;border-radius:8px;border:1px solid #e5e5ea"></a>';
        }
        $fileRows[] = [
            $preview,
            CuiHtml::e($roleLabel),
            CuiHtml::e(FilePolicy::formatBytes((int) ($mf['size_bytes'] ?? 0))),
            '<a class="btn btn-sm" href="' . CuiHtml::e($previewUrl) . '" aria-label="预览文件：' . CuiHtml::e($fileName) . '">预览</a>'
                . ($key !== '' ? ' <a class="btn btn-sm" href="' . CuiHtml::e($downloadUrl) . '" aria-label="下载文件：' . CuiHtml::e($fileName) . '">下载</a>' : ''),
        ];
    }
    echo '<section class="service-panel" id="material-files"><div class="section-head"><h3>物料附件</h3><span>规格书 / 图纸 / 认证 / 图片 · ' . count($materialFiles) . ' 个文件</span></div>';
    if ($materialFiles === []) {
        echo '<p class="hint">暂无通过文件中心关联的附件。已有物料图片见上方图库。</p>';
    } else {
        echo CuiTable::render(['文件', '用途', '大小', '操作'], $fileRows, ['class' => 'static-table']);
    }
    if ($canUploadMaterial) {
        echo '<form method="post" action="' . Cui::url('/files') . '" enctype="multipart/form-data" class="cat-filter" style="margin-top:12px">' . Cui::csrfField();
        echo '<input type="hidden" name="action" value="link_upload"><input type="hidden" name="object_type" value="material"><input type="hidden" name="object_id" value="' . (int) $materialId . '"><input type="hidden" name="object_label" value="' . CuiHtml::e((string) ($d['title'] ?? '')) . '"><input type="hidden" name="return" value="/p/' . (int) ($dbProduct['listing_id'] ?? 0) . '#material-files">';
        echo '<div class="filter-group"><label for="material-file-input">文件</label><input class="input" id="material-file-input" type="file" name="file" required accept="' . CuiHtml::e(FilePolicy::acceptAttribute()) . '"></div>';
        echo '<div class="filter-group"><label for="material-file-role">用途</label><select class="input" id="material-file-role" name="link_role"><option value="datasheet">规格书</option><option value="drawing">图纸</option><option value="certificate">认证</option><option value="image">图片</option><option value="manual">手册</option><option value="attachment">其他附件</option></select></div>';
        echo '<div class="filter-group"><label for="material-file-visibility">可见性</label><select class="input" id="material-file-visibility" name="visibility"><option value="public">公开</option><option value="tenant">同企业</option></select></div>';
        echo '<div class="filter-actions">' . CuiButton::render(['label' => '上传并关联', 'variant' => 'primary', 'type' => 'submit']) . '</div></form>';
    }
    echo '</section>';
}

if ($prov !== null) {
    echo '<div class="commerce-section">' . CuiCard::render(CuiCard::header('物料溯源', '可核验') . '<div class="kv"><b>溯源码</b><span><code>' . CuiHtml::e((string) $prov['trace_code']) . '</code></span><b>来源</b><span>' . CuiHtml::e((string) $prov['source_name']) . '</span><b>批次</b><span>' . CuiHtml::e((string) ($prov['batch_no'] ?? '—')) . '</span><b>原产国</b><span>' . CuiHtml::e((string) ($prov['country'] ?? '—')) . '</span><b>采购日期</b><span>' . CuiHtml::e((string) ($prov['purchase_date'] ?? '—')) . '</span><b>质保</b><span>' . (int) $prov['warranty_days'] . ' 天</span></div><p class="small muted">来源/批次/认证由商家提报并留痕；后续接入扫码验真与检测报告。</p>') . '</div>';
}

$reviewOk = Cui::flash('review_result');
$reviewErr = Cui::flash('review_error');
if ($reviewOk !== null) { echo '<div class="alert alert-ok">' . CuiHtml::e($reviewOk) . '</div>'; }
if ($reviewErr !== null) { echo '<div class="alert alert-error">' . CuiHtml::e($reviewErr) . '</div>'; }
echo '<div class="commerce-section" id="reviews">' . CuiCard::render(CuiCard::header('物料点评', ($credit !== null ? (int) $credit['review_count'] : count($reviews)) . ' 条 · ' . ($credit !== null ? (string) $credit['grade'] : 'NA') . ' 级') . '<div class="review-summary">'
    . '<div class="review-score"><b>' . ($credit !== null ? number_format((float) $credit['avg_rating'], 1) : '—') . '</b><span>综合评分</span></div>'
    . '<div class="review-bars"><span>质量 ' . ($credit !== null ? number_format((float) $credit['quality_avg'], 1) : '—') . '</span><span>价格 ' . ($credit !== null ? number_format((float) $credit['price_avg'], 1) : '—') . '</span><span>交付 ' . ($credit !== null ? number_format((float) $credit['delivery_avg'], 1) : '—') . '</span><span>服务 ' . ($credit !== null ? number_format((float) $credit['service_avg'], 1) : '—') . '</span></div>'
    . '<div class="review-credit"><b>' . ($credit !== null ? (string) $credit['score'] : '—') . '</b><span>物料信用分</span></div></div>');
$distTotal = array_sum($distribution);
if ($distTotal > 0) {
    echo '<div class="rating-dist">';
    for ($s = 5; $s >= 1; $s--) {
        $cnt = (int) ($distribution[$s] ?? 0);
        $pct = $distTotal > 0 ? round($cnt / $distTotal * 100) : 0;
        echo '<div class="dist-row"><span>' . $s . ' 星</span><div class="dist-track"><i style="width:' . $pct . '%"></i></div><em>' . $cnt . '</em></div>';
    }
    echo '</div>';
}
if ($historySpark !== '') {
    echo '<div class="credit-history"><div class="section-head"><h3>信用历史</h3><span>最近 ' . count($history) . ' 次重算</span></div>' . $historySpark . '<div class="credit-events">';
    foreach (array_slice($history, 0, 5) as $e) {
        $delta = (int) ($e['delta'] ?? 0);
        echo '<span>' . CuiHtml::e(substr((string) $e['created_at'], 0, 16)) . ' · ' . (int) $e['score_before'] . ' → ' . (int) $e['score_after'] . '（' . ($delta >= 0 ? '+' : '') . $delta . '）</span>';
    }
    echo '</div></div>';
}
if ($reviews === []) {
    echo '<div class="notice">暂无点评，欢迎第一单后评价。</div>';
}
foreach ($reviews as $r) {
    $stars = str_repeat('★', (int) $r['rating']) . str_repeat('☆', 5 - (int) $r['rating']);
    echo '<div class="review-item"><div class="review-top"><b>' . CuiHtml::e((string) $r['author_name']) . '</b><span class="stars">' . $stars . '</span>' . ((int) $r['verified_purchase'] === 1 ? '<span class="badge badge-ok">真实交易</span>' : '') . '<span class="muted small">' . CuiHtml::e(substr((string) $r['created_at'], 0, 10)) . '</span></div><p>' . CuiHtml::e((string) $r['content']) . '</p><div class="small muted">质量 ' . (int) $r['quality'] . ' · 价格 ' . (int) $r['price'] . ' · 交付 ' . (int) $r['delivery'] . ' · 服务 ' . (int) $r['service'] . '</div>';
    if ($reviewRepo !== null) {
        $replies = $reviewRepo->replies((int) $r['id']);
        foreach ($replies as $rp) {
            echo '<div class="review-reply"><b>' . CuiHtml::e((string) $rp['author_name']) . ' 回复</b><p>' . CuiHtml::e((string) $rp['content']) . '</p></div>';
        }
        if (Auth::can('admin.view') || Auth::can('listing.create')) {
            echo '<form method="post" action="' . Cui::url('/reviews/' . (int) $r['id'] . '/reply') . '" class="reply-form">' . Cui::csrfField()
                . '<input class="input" name="content" placeholder="商家回复…" required><button class="btn btn-sm" type="submit">回复</button></form>';
        }
    }
    echo '</div>';
}
if ($dbProduct !== null) {
    $reviewed = false;
    if ($reviewRepo !== null && Auth::check()) {
        $u = Auth::user() ?? [];
        $reviewed = $reviewRepo->hasReviewed($reviewRepo->reviewerKey(Auth::id(), (string) ($u['account'] ?? '')), (int) $dbProduct['listing_id']);
    }
    echo '<div class="review-form"><h4>写点评</h4>';
    if (!Auth::check()) {
        echo '<p class="muted">登录后可点评。' . CuiButton::render(['label' => '去登录', 'href' => '/login?next=' . rawurlencode('/p/' . (int) $dbProduct['listing_id'] . '#reviews')]) . '</p>';
    } elseif ($reviewed) {
        echo '<p class="muted">你已点评过该物料，感谢反馈。</p>';
    } else {
        echo '<form method="post" action="' . Cui::url('/p/' . (int) $dbProduct['listing_id'] . '/reviews') . '">' . Cui::csrfField();
        foreach (['rating' => '综合', 'quality' => '质量', 'price' => '价格', 'delivery' => '交付', 'service' => '服务'] as $n => $label) {
            echo '<label class="review-field">' . $label . '<select class="input" name="' . $n . '">';
            for ($i = 5; $i >= 1; $i--) {
                echo '<option value="' . $i . '"' . ($i === 5 ? ' selected' : '') . '>' . $i . ' 星</option>';
            }
            echo '</select></label>';
        }
        echo '<textarea class="input" name="content" rows="3" placeholder="质量、批次、交期、服务…" required></textarea><label class="small"><input type="checkbox" name="verified_purchase" value="1"> 我确认收到货</label>';
        echo CuiButton::render(['label' => '发布点评', 'variant' => 'primary', 'type' => 'submit']) . '</form>';
    }
    echo '</div>';
}
echo '</div>';

$renderLegacyComments = static function (array $nodes, int $depth = 0) use (&$renderLegacyComments): string {
    $indent = min($depth, 10) * 18;
    $html = '<div class="comment-tree" style="margin-left:' . $indent . 'px" data-depth="' . $depth . '">';
    foreach ($nodes as $n) {
        $html .= '<div class="comment-item"><div class="comment-top"><b>' . CuiHtml::e((string) $n['author_name']) . '</b><span class="muted small">' . CuiHtml::e((string) $n['author_role']) . ' · ' . CuiHtml::e(substr((string) $n['created_at'], 0, 10)) . '</span></div><div class="comment-body">' . CommentText::html((string) $n['content']) . '</div>';
        if (!empty($n['replies'])) {
            $html .= $renderLegacyComments($n['replies'], $depth + 1);
        }
        $html .= '</div>';
    }
    return $html . '</div>';
};

echo '<div class="commerce-section" id="comments">';
if ($dbProduct !== null && $commentEntityId !== '') {
    $commentEntityType = 'material';
    $entityType = $commentEntityType;
    $entityId = $commentEntityId;
    $commentsCount = (int) ($comments['total'] ?? $comments['count'] ?? 0);
    $hasUniversal = ($comments['items'] ?? []) !== [];
    $legacyCount = count($legacyComments);
    echo '<section class="comment-thread" aria-labelledby="product-comment-title">';
    echo '<div class="comment-thread-head"><div><h2 id="product-comment-title">评论与回复</h2><p>' . $commentsCount . ' 条新评论' . ($legacyCount > 0 ? ' · ' . $legacyCount . ' 个历史根评论' : '') . ' · 支持文字、图片、视频、文件、表情和超链接 · 无限层级</p></div><span class="comment-thread-object">物料 · ' . CuiHtml::e($commentEntityLabel !== '' ? $commentEntityLabel : (string) ($d['title'] ?? '')) . '</span></div>';
    $commentTimeline = [];
    $commentRepo = Database::configured() ? new PdoCommentRepository(Database::pdo()) : null;
    foreach (($comments['items'] ?? []) as $commentRow) {
        $commentTimeline[] = TimelineEvent::fromComment((array) $commentRow);
        if ($commentRepo !== null) {
            foreach ($commentRepo->descendants((int) $commentRow['id'], $uid, 100) as $replyRow) {
                $commentTimeline[] = TimelineEvent::fromComment((array) $replyRow, 1);
            }
        }
    }
    if ($commentTimeline !== []) {
        echo CuiCard::render(CuiCard::header('评论动态', count($commentTimeline) . ' 条') . CuiTimeline::render($commentTimeline, ['label' => '评论动态时间线', 'order' => 'desc', 'density' => 'compact', 'limit' => 12]));
    }
    require PLATFORM_PATH . '/views/components/comment-composer.php';
    if ($hasUniversal) {
        echo '<div data-comment-list>';
        require PLATFORM_PATH . '/views/components/comment-items.php';
        echo '</div>';
    } elseif ($legacyCount === 0) {
        echo '<div class="comment-empty comment-empty-soft"><div class="comment-empty-icon" aria-hidden="true">💬</div><h3>还没有评论</h3><p>把批次、图片、检测报告或使用体验发出来，帮助其他采购者少走弯路。</p></div>';
    }
    if ((int) ($comments['next'] ?? 0) > 0) {
        echo '<div class="comment-more"><a class="btn" href="' . CuiHtml::e(Cui::url('/comments?entity_type=material&entity_id=' . rawurlencode($commentEntityId) . '&before=' . (int) $comments['next'])) . '">加载更早的评论</a></div>';
    }
    if ($legacyCount > 0) {
        if (!$hasUniversal) {
            echo '<div class="legacy-main"><p class="hint">以下为旧版评论（只读）；发布新评论后将优先展示新版评论树，旧评论仍保留在页面中。</p>' . $renderLegacyComments($legacyComments) . '</div>';
        } else {
            echo '<details class="legacy-comments"><summary>历史评论（旧版，只读） · ' . $legacyCount . ' 个根评论</summary><p class="hint">旧系统数据保留展示；新评论统一使用上方评论树。</p>' . $renderLegacyComments($legacyComments) . '</details>';
        }
    }
    require PLATFORM_PATH . '/views/components/emoji-dialog.php';
    require PLATFORM_PATH . '/views/components/comment-script.php';
    echo '</section>';
} else {
    echo CuiCard::render(CuiCard::header('评论', '登录后可参与讨论') . '<p class="muted">登录后可发表评论、上传图片/视频/文件和回复任意层级。</p>');
}
echo '</div>';

echo '<div class="sticky-buy"><div class="price-lg">' . CuiHtml::e($d['price']) . ' <small>/ ' . CuiHtml::e($d['unit']) . '</small></div>' . CuiButton::render(['label' => '询价', 'href' => '/support?category=' . rawurlencode('订单与合同') . '&subject=' . rawurlencode((string) $d['title'] . ' 询价')]) . CuiButton::render(['label' => '购买咨询', 'variant' => 'primary', 'href' => '/support?category=' . rawurlencode('订单与合同') . '&subject=' . rawurlencode((string) $d['title'] . ' 购买咨询')]) . '</div>';
?>
<script src="<?= CuiHtml::e(Cui::asset('js/file-preview.js')) ?>" defer></script>
