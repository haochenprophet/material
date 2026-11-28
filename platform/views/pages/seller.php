<?php
declare(strict_types=1);

/**
 * 卖家提报物料（单页表单）。
 *
 * 布局：左列（基本信息 / 价格与阶梯价 / 媒体）+ 右列（买家视角预览）。
 * 阶梯价：标准 10 档模型只展示 1–10K 的 6 个锚点，10K 以上默认与 10K 同价；
 * 前 5 档（10–99 … 10K–99,999）由卖家填写，1–9 档使用「起售价」。
 */
$steps = [
    ['label' => '基本信息', 'done' => true],
    ['label' => '规格', 'done' => true],
    ['label' => '物理', 'done' => true],
    ['label' => '媒体', 'done' => true],
    ['label' => '价格', 'current' => true],
];
$prefillPart = trim((string) ($_GET['part_number'] ?? ''));
$prefillTitle = trim((string) ($_GET['title'] ?? ''));

$basePrice = 18.50;
$moq = 1;
$tierSeed = [
    ['min_qty' => 1, 'price' => $basePrice],
    ['min_qty' => 10, 'price' => 17.20],
    ['min_qty' => 100, 'price' => 15.80],
];
$ladderResult = PricingEngine::optimizeLadder($tierSeed, ['unit' => '元/个']);
$ladderRows = $ladderResult['rows'] ?? [];
$tierInputs = [];
$flatRow = null;
foreach ($ladderRows as $row) {
    if ($row['min_qty'] > 10000) {
        $flatRow = $flatRow ?? $row;
        continue;
    }
    if ($row['min_qty'] <= 1) {
        continue;
    }
    $tierInputs[] = $row;
}
$maxDiscount = 0.0;
foreach ($tierInputs as $row) {
    $maxDiscount = max($maxDiscount, (float) $row['discount']);
}
$flatPrice = $flatRow !== null ? (float) $flatRow['price'] : $basePrice;

$tierHtml = '<div class="seller-ladder">'
    . '<div class="tier-head"><span>采购量（件）</span><span>单价（元/个）</span><span>相对起售价</span></div>';
foreach ($tierInputs as $row) {
    $minQty = (int) round((float) $row['min_qty']);
    $range = (string) $row['range'];
    $sourceLabel = (string) ($row['source_label'] ?? '');
    $sourceNote = (string) ($row['note'] ?? '');
    $tierHtml .= '<div class="tier-row">'
        . '<span class="tier-range">' . CuiHtml::e($range)
        . ($sourceLabel !== '手工定价' && $sourceLabel !== '' ? '<em class="tier-src">' . CuiHtml::e($sourceLabel) . '</em>' : '')
        . '</span>'
        . '<input class="input tier-price" type="number" name="tier_price[' . $minQty . ']"'
        . ' value="' . CuiHtml::e((string) $row['price_input']) . '" min="0.01" step="0.01"'
        . ' inputmode="decimal" aria-label="' . CuiHtml::e($range . ' 单价') . '"'
        . ' title="' . CuiHtml::e($sourceNote !== '' ? $sourceNote : '手工定价') . '">'
        . '<span class="tier-discount" data-tier-discount>'
        . CuiHtml::e((string) $row['discount_label']) . '</span>'
        . '</div>';
}
$tierHtml .= '</div>'
    . '<p class="seller-tier-note">10K 件以上默认与 10K 档同价（¥' . number_format($flatPrice, 2)
    . ' / 个）；如需大客户专项价，保存后提交运营审批。</p>'
    . '<div class="seller-tier-summary">'
    . '<span>最高优惠 <b id="tierMaxOff">' . number_format($maxDiscount * 100, 1) . '%</b></span>'
    . '<span>10K+ 同价 <b id="tierFlatPrice">¥' . number_format($flatPrice, 2) . '</b></span>'
    . '<span>阶梯价由平台统一校验，价格须随数量单调不增</span>'
    . '</div>';

$priceCard = CuiCard::render(
    CuiCard::header('价格与阶梯价', '按数量自动生效')
    . '<div class="form2">'
    . CuiField::render([
        'label' => '起售价（1–9 件，元/个）',
        'name' => 'price',
        'type' => 'number',
        'value' => number_format($basePrice, 2),
        'required' => true,
        'help' => '买家购买 1–9 件时的单价；同时作为阶梯价基准。',
    ])
    . CuiField::render([
        'label' => '起订量 MOQ（件）',
        'name' => 'moq',
        'type' => 'number',
        'value' => (string) $moq,
        'help' => '低于 MOQ 的订单不接单。',
    ])
    . '</div>'
    . $tierHtml
);

$basicCard = CuiCard::render(
    CuiCard::header('基本信息', '标题与型号将用于检索')
    . '<div class="form2">'
    . CuiField::render(['label' => '类目', 'name' => 'category', 'type' => 'select', 'value' => 'connector', 'options' => ['connector' => '连接器', 'passive' => '被动件', 'ic' => '集成电路']])
    . CuiField::render(['label' => '品牌', 'name' => 'brand', 'type' => 'select', 'value' => 'te', 'options' => ['te' => 'TE Connectivity', 'molex' => 'Molex', 'other' => '其他']])
    . '</div>'
    . '<div class="form2">'
    . CuiField::render(['label' => '型号 / MPN', 'name' => 'part_number', 'value' => $prefillPart !== '' ? $prefillPart : '170364-1', 'required' => true])
    . CuiField::render(['label' => '成色', 'name' => 'condition', 'type' => 'select', 'value' => 'surplus', 'options' => ['new' => '全新', 'surplus' => '散新/工程余料', 'refurb' => '翻新', 'used' => '二手']])
    . '</div>'
    . CuiField::render(['label' => '标题', 'name' => 'title', 'value' => $prefillTitle !== '' ? $prefillTitle : 'TE 170364-1 连接器 4Pin 2.54mm 直插', 'required' => true])
    . '<div class="form2">'
    . CuiField::render(['label' => '数量', 'name' => 'qty', 'type' => 'number', 'value' => '1240'])
    . CuiField::render(['label' => '位置', 'name' => 'location', 'type' => 'select', 'value' => 'sz', 'options' => ['sz' => '深圳 · 华强北仓', 'su' => '苏州 · 园区仓']])
    . '</div>'
    . CuiField::render(['label' => '规格 / 电气', 'name' => 'spec', 'value' => '4Pin · 2.54mm · 3A · 250V · -40~105°C', 'help' => '自动带入类目属性模板；可修改。'])
    . CuiField::render(['label' => '尺寸 / 重量', 'name' => 'size', 'value' => '12 × 5 × 8 mm · 2.1g / 个'])
);

$mediaCard = CuiCard::render(
    CuiCard::header('图片与资料', '建议 4–8 张主图 · 规格书可选')
    . CuiField::render(['label' => '实物图片 / 视频 / 手册', 'name' => 'media_note', 'type' => 'textarea', 'value' => '已传 1 张主图；建议 4–8 张。', 'rows' => 2])
    . CuiUploader::render(['label' => '上传媒体', 'capture' => true, 'multiple' => true, 'count' => 1])
    . '<div class="field"><label for="seller-datasheet">规格书（PDF / 图片 / HTML / Office，单文件 ≤ 50MB）</label>'
    . '<input class="input" id="seller-datasheet" type="file" name="datasheet" accept="' . CuiHtml::e(FilePolicy::acceptAttribute()) . '" aria-describedby="seller-datasheet-help">'
    . '<div class="field-help" id="seller-datasheet-help">可选。提交后自动关联到物料与本次提报（角色=规格书），买家在物料详情页可查看/下载；HTML 规格书只提供源码预览与下载，浏览器不内联执行。</div></div>'
);

$previewCard = CuiCard::render(
    CuiCard::header('买家看到的样子', '实时预览')
    . '<div class="seller-preview" id="sellerPreview">'
    . CuiProductCard::render([
        'id' => 'p1',
        'title' => 'TE 170364-1 连接器',
        'spec' => '4Pin · 2.54mm · 直插',
        'price' => '¥' . number_format($basePrice, 2),
        'unit' => '个',
        'stock' => '库存 1,240',
        'location' => '深圳',
        'badge' => 'A 级质检',
        'badgeKind' => 'ok',
        'thumb' => 'TE 170364-1',
    ])
    . '</div>'
    . '<div class="seller-preview-meta">'
    . '<div class="seller-preview-row"><span>起订量（MOQ）</span><b id="previewMoq">' . $moq . ' 件</b></div>'
    . '<div class="seller-preview-row"><span>最高优惠</span><b id="previewMaxOff">' . number_format($maxDiscount * 100, 1) . '%</b></div>'
    . '<div class="seller-preview-row"><span>10K+ 单价</span><b id="previewFlatPrice">¥' . number_format($flatPrice, 2) . '</b></div>'
    . '</div>'
);

$sellerOk = Cui::flash('seller_result');
$sellerErr = Cui::flash('seller_error');
$sellerFinance = null;
$sellerOrg = null;
if (Database::configured()) {
    try {
        $fr = new PdoFinanceRepository(Database::pdo());
        $sellerOrg = $fr->resolveSellerOrg((int) (Auth::id() ?? 0));
        if ($sellerOrg !== null) {
            $sellerFinance = $fr->sellerSummary($sellerOrg);
        }
    } catch (Throwable) {
        $sellerFinance = null;
    }
}

echo CuiBreadcrumb::render([['label' => '卖家工作台', 'href' => '/seller'], ['label' => '提报物料']]);
echo CuiPageHeader::render([
    'title' => '提报物料',
    'subtitle' => '草稿自动保存 · 提交后 4 小时内审核 · 质检 72 小时',
    'actions' => [
        CuiButton::render(['label' => '联系买家', 'icon' => 'chat', 'href' => '/messages?contact=buyer', 'variant' => 'primary']),
        CuiButton::render(['label' => '卖家服务', 'icon' => 'chat', 'href' => '/support']),
        CuiButton::render(['label' => '消息中心', 'icon' => 'chat', 'href' => '/messages']),
        CuiButton::render(['label' => '财务总览', 'icon' => 'card', 'href' => '/finance?as=seller']),
        CuiButton::render(['label' => '预览', 'icon' => 'search', 'href' => '#sellerPreview']),
    ],
]);

echo CuiCard::render(CuiStepper::render($steps));

if (is_array($sellerFinance)) {
    $sf = $sellerFinance;
    echo '<section class="card">' . CuiCard::header('经营财务累计', '成交 / 成本 / 净收益')
        . '<div class="kpis">'
        . '<div class="kpi"><b>¥' . number_format((float) $sf['gross'], 2) . '</b><span>累计成交</span><em>' . (int) $sf['orders'] . ' 单</em></div>'
        . '<div class="kpi"><b>¥' . number_format((float) $sf['commission'] + (float) $sf['service_fee'], 2) . '</b><span>平台费用</span><em>佣金+服务费</em></div>'
        . '<div class="kpi"><b>¥' . number_format((float) $sf['net'], 2) . '</b><span>经营净额</span><em>结算后</em></div>'
        . '<div class="kpi"><b>¥' . number_format((float) $sf['settle_pending'], 2) . '</b><span>待结算</span><em>应收</em></div>'
        . '</div>'
        . '<p><a class="btn btn-sm" href="' . Cui::url('/finance?as=seller') . '">查看完整卖家财务 →</a></p></section>';
} elseif (Auth::check() && in_array(Auth::role(), ['seller', 'merchant'], true)) {
    echo '<div class="alert alert-warn">当前账号未绑定商家企业（enterprise.org_id），暂无法汇总卖家财务。</div>';
}

if ($sellerOk !== null) {
    echo '<div class="alert alert-ok">' . CuiHtml::e($sellerOk) . '</div>';
}
if ($sellerErr !== null) {
    echo '<div class="alert alert-error">' . CuiHtml::e($sellerErr) . '</div>';
}

echo '<form method="post" action="' . Cui::url('/seller/listings') . '" enctype="multipart/form-data" id="sellerForm">';
echo Cui::csrfField();
echo '<input type="hidden" name="idempotency_key" value="' . CuiHtml::e(bin2hex(random_bytes(16))) . '">';
echo '<div class="wizard-grid">';
echo '<div class="seller-main">' . $basicCard . $priceCard . $mediaCard . '</div>';
echo '<div class="wizard-preview">' . $previewCard . '</div>';
echo '</div>';
echo '<div class="actionbar">'
    . CuiButton::render(['label' => '重置表单', 'type' => 'reset'])
    . CuiButton::render(['label' => '提交审核', 'variant' => 'primary', 'type' => 'submit'])
    . '</div>';
echo '</form>';

$nonce = CuiHtml::e(Cui::cspNonce());
echo '<script nonce="' . $nonce . '">
(function () {
    var form = document.getElementById("sellerForm");
    if (!form) { return; }
    var preview = document.getElementById("sellerPreview");
    var priceInput = form.querySelector("[name=\\"price\\"]");
    var moqInput = form.querySelector("[name=\\"moq\\"]");
    var qtyInput = form.querySelector("[name=\\"qty\\"]");
    var titleInput = form.querySelector("[name=\\"title\\"]");
    var specInput = form.querySelector("[name=\\"spec\\"]");
    var tierInputs = Array.prototype.slice.call(form.querySelectorAll(".tier-price"));
    function num(input) { var v = input ? parseFloat(input.value) : 0; return isFinite(v) ? v : 0; }
    function money(v) { return (Math.round(v * 100) / 100).toFixed(2); }
    function text(input) { return input && input.value ? input.value : ""; }
    function updatePreview() {
        if (!preview) { return; }
        var titleEl = preview.querySelector(".product b");
        var specEl = preview.querySelector(".product small");
        var priceEl = preview.querySelector(".product .price");
        var stockEl = preview.querySelector(".product .stock");
        if (titleEl) { titleEl.textContent = text(titleInput) || "待填写标题"; }
        if (specEl) { specEl.textContent = text(specInput) || "待填写规格"; }
        if (priceEl) { priceEl.innerHTML = "¥" + money(num(priceInput)) + " <small>/个</small>"; }
        if (stockEl) { stockEl.textContent = "库存 " + (text(qtyInput) || "0") + " · 深圳"; }
        var moqEl = document.getElementById("previewMoq");
        if (moqEl) { moqEl.textContent = (text(moqInput) || "1") + " 件"; }
    }
    function updateTiers() {
        var base = num(priceInput);
        var maxOff = 0;
        tierInputs.forEach(function (input) {
            var cell = input.parentNode.querySelector("[data-tier-discount]");
            if (!cell) { return; }
            var value = num(input);
            if (value <= 0 || base <= 0) { cell.textContent = "—"; cell.classList.remove("is-bad"); return; }
            var off = (base - value) / base;
            cell.textContent = off > 0 ? "-" + (off * 100).toFixed(1) + "%" : "0%";
            cell.classList.toggle("is-bad", off < 0);
            if (off > maxOff) { maxOff = off; }
        });
        var maxEl = document.getElementById("tierMaxOff");
        if (maxEl) { maxEl.textContent = (maxOff * 100).toFixed(1) + "%"; }
        var previewMax = document.getElementById("previewMaxOff");
        if (previewMax) { previewMax.textContent = (maxOff * 100).toFixed(1) + "%"; }
        var last = tierInputs.length ? num(tierInputs[tierInputs.length - 1]) : 0;
        var flatEl = document.getElementById("tierFlatPrice");
        if (flatEl) { flatEl.textContent = last > 0 ? "¥" + money(last) : "—"; }
        var previewFlat = document.getElementById("previewFlatPrice");
        if (previewFlat) { previewFlat.textContent = last > 0 ? "¥" + money(last) : "—"; }
    }
    ["input", "change"].forEach(function (eventName) {
        form.addEventListener(eventName, function (event) {
            var target = event.target;
            if (!target || !target.matches) { return; }
            if (target.matches(".tier-price")) { updateTiers(); }
            if (target.matches("[name=\\"price\\"],[name=\\"moq\\"],[name=\\"qty\\"],[name=\\"title\\"],[name=\\"spec\\"]")) {
                updatePreview();
                updateTiers();
            }
        });
    });
    updatePreview();
    updateTiers();
})();
</script>';
