<?php
declare(strict_types=1);
/**
 * M05 F02 RFQ 与报价（/buyer/rfqs，需 quote.create）。
 *
 * RFQ 列表 + 状态筛选 + 详情（需求行/供应商报价/比价排名）+ 建单/报价/截止/比价/授标动作；四态齐备。
 * 数据来自 RfqQuoteService / PriceComparisonService；前端由 app.js 渐进增强
 * （Tab 键盘切换、c 比价、报价行增删、异步动作），无脚本时全部退化为表单提交。
 */
/** @var array<string,mixed> $model */
$model = $model ?? RfqQuotePageData::build(RfqQuotePageData::demoDashboard());
$layout = $model['layout'];
$detail = $model['detail'];
$comparison = $model['comparison'];
$notice = Cui::flash('rfq_notice');
$errorFlash = Cui::flash('rfq_error');

echo CuiBreadcrumb::render([
    ['label' => '首页', 'href' => '/'],
    ['label' => '买家中心', 'href' => '/account'],
    ['label' => 'RFQ 与报价'],
]);
echo CuiPageHeader::render([
    'title' => 'RFQ 与报价',
    'subtitle' => '询价单 → 供应商报价 → 横向比价 → 授标；报价经 RfqEngine 校验，比价与授标结论可审计。',
    'actions' => [
        CuiButton::render(['label' => '创建 RFQ', 'variant' => 'primary', 'icon' => 'plus', 'href' => '#rfq-create']),
        CuiButton::render(['label' => '采购需求', 'icon' => 'list', 'href' => '/buyer/requirements']),
    ],
]);

if ($notice !== null && $notice !== '') {
    echo '<div class="alert" data-rfq-notice role="status">' . CuiHtml::e($notice) . '</div>';
}
if ($errorFlash !== null && $errorFlash !== '') {
    echo '<div class="alert alert-warn" data-rfq-form-error role="alert">' . CuiHtml::e($errorFlash) . '</div>';
}

echo '<div class="kpis" data-rfq-kpis>';
foreach ($model['kpis'] as $kpi) {
    echo '<div class="kpi" data-kpi="' . CuiHtml::e((string) $kpi['key']) . '"><b>' . CuiHtml::e((string) $kpi['value']) . '</b>'
        . '<span>' . CuiHtml::e((string) $kpi['label']) . '</span><em>' . CuiHtml::e((string) $kpi['hint']) . '</em></div>';
}
echo '</div>';

echo '<section class="service-panel rfq-panel" id="' . CuiHtml::e($model['aria']['section']) . '" data-rfq-quotes'
    . ' data-rfq-state="' . CuiHtml::e($model['state']) . '"'
    . ' data-rfq-rows-endpoint="' . CuiHtml::e((string) $model['endpoints']['rows']) . '"'
    . ' data-rfq-summary-endpoint="' . CuiHtml::e((string) $model['endpoints']['summary']) . '"'
    . ' aria-labelledby="rfq-heading">';
echo '<div class="section-head"><h2 id="rfq-heading">询价列表</h2><span>数据源：<code>' . CuiHtml::e($model['source']) . '</code>'
    . ' · 更新于 <time data-rfq-updated datetime="' . CuiHtml::e($model['generated_at']) . '">' . CuiHtml::e($model['generated_at']) . '</time></span></div>';

echo '<div class="rfq-tabs" role="tablist" id="' . CuiHtml::e($model['aria']['tablist']) . '" aria-label="按状态筛选 RFQ" data-rfq-tabs>';
foreach ($model['tabs'] as $index => $tab) {
    echo '<a class="rfq-tab' . ($tab['active'] ? ' is-active' : '') . '" role="tab" id="rfq-tab-' . CuiHtml::e((string) $tab['status']) . '"'
        . ' data-rfq-status-tab data-status="' . CuiHtml::e((string) $tab['status']) . '"'
        . ' aria-selected="' . ($tab['active'] ? 'true' : 'false') . '"'
        . ' tabindex="' . ($tab['active'] || ($index === 0 && $model['filters']['status'] === '') ? '0' : '-1') . '"'
        . ' href="' . CuiHtml::e((string) $tab['href']) . '">' . CuiHtml::e((string) $tab['label'])
        . '<span class="rfq-tab-count">' . (int) $tab['count'] . '</span></a>';
}
echo '</div>';

echo '<div class="rfq-toolbar">';
echo '<form class="filter-bar" data-rfq-filter role="search" method="get" action="' . Cui::url('/buyer/rfqs') . '">';
echo '<label class="sr-only" for="rfq-q">搜索 RFQ 编号或标题</label>';
echo '<input class="input" id="rfq-q" type="search" name="q" value="' . CuiHtml::e($model['filters']['q']) . '" placeholder="搜索 RFQ 编号 / 标题" autocomplete="off">';
if ($model['filters']['status'] !== '') {
    echo '<input type="hidden" name="status" value="' . CuiHtml::e((string) $model['filters']['status']) . '">';
}
echo CuiButton::render(['label' => '搜索', 'type' => 'submit']);
echo '</form>';
echo '<div class="rfq-toolbar-actions">'
    . '<button class="btn btn-sm" type="button" data-rfq-refresh>刷新</button>'
    . '<a class="link" href="#rfq-create" data-rfq-create-jump>创建 RFQ</a>'
    . '</div>';
echo '<p class="sr-only" id="' . CuiHtml::e($model['aria']['live']) . '" data-rfq-live aria-live="polite" aria-atomic="true"></p>';
echo '</div>';

echo '<section id="' . CuiHtml::e($model['aria']['list']) . '" class="rfq-results" data-rfq-results aria-busy="' . CuiHtml::e($model['aria']['busy']) . '"'
    . ' style="min-height:' . (int) $layout['reserved_height_px'] . 'px">';
echo '<div class="rfq-skeleton" data-rfq-skeleton aria-hidden="true"' . ($model['loading'] ? '' : ' hidden') . '>';
for ($i = 0; $i < 3; $i++) {
    echo '<div class="rfq-skeleton-row"></div>';
}
echo '</div>';

if ($model['error'] !== null) {
    echo '<div class="alert alert-warn" data-rfq-error role="alert">' . CuiHtml::e((string) $model['error'])
        . ' <a class="link" href="' . Cui::url('/buyer/rfqs') . '">重试</a></div>';
}
if ($model['state'] === RfqQuotePageData::STATE_EMPTY) {
    echo CuiEmpty::render('暂无 RFQ', (string) $model['notice_text'], CuiButton::render(['label' => '创建 RFQ', 'href' => '#rfq-create']));
}

echo '<table class="table rfq-table" data-rfq-table' . ($model['rows'] === [] ? ' hidden' : '') . '>';
echo '<caption class="sr-only">询价单列表（按创建时间倒序，游标分页）</caption>';
echo '<thead><tr><th scope="col">RFQ 编号</th><th scope="col">标题</th><th scope="col">来源需求</th><th scope="col">状态</th>'
    . '<th scope="col">邀请</th><th scope="col">报价</th><th scope="col">截止</th><th scope="col">操作</th></tr></thead>';
echo '<tbody data-rfq-body>';
foreach ($model['rows'] as $row) {
    echo '<tr data-rfq-row tabindex="-1">';
    echo '<td data-label="RFQ 编号"><code>' . CuiHtml::e((string) $row['rfq_no']) . '</code></td>';
    echo '<td data-label="标题"><a class="link" href="' . CuiHtml::e((string) $row['detail_url']) . '">' . CuiHtml::e((string) $row['title']) . '</a></td>';
    echo '<td data-label="来源需求">' . CuiHtml::e((string) ($row['requirement_no'] !== '' ? $row['requirement_no'] : '—')) . '</td>';
    echo '<td data-label="状态"><span class="badge" data-status="' . CuiHtml::e((string) $row['status']) . '">' . CuiHtml::e((string) $row['status_label']) . '</span></td>';
    echo '<td data-label="邀请">' . (int) $row['invited_count'] . ' 家</td>';
    echo '<td data-label="报价">' . CuiHtml::e((string) $row['quote_count_display']) . '</td>';
    echo '<td data-label="截止">' . CuiHtml::e((string) $row['deadline_display']) . ($row['overdue'] ? ' <span class="badge is-warn">已到期</span>' : '') . '</td>';
    echo '<td data-label="操作"><a class="link" href="' . CuiHtml::e((string) $row['detail_url']) . '">查看</a></td>';
    echo '</tr>';
}
echo '</tbody></table>';
echo '<div class="rfq-more">';
if ($model['has_more']) {
    echo '<button class="btn btn-sm" type="button" data-rfq-more data-next-url="' . CuiHtml::e((string) $model['next_url']) . '">加载更多</button>'
        . '<a class="link" data-rfq-more-fallback href="' . CuiHtml::e((string) $model['next_url']) . '" hidden>加载更多（无脚本）</a>';
} else {
    echo '<p class="hint" data-rfq-done>已加载全部 ' . (int) $model['count'] . ' 个 RFQ。</p>';
}
echo '</div>';
echo '</section>';

if ($detail !== null) {
    echo '<section class="service-panel rfq-detail" id="' . CuiHtml::e($model['aria']['detail']) . '" data-rfq-detail aria-labelledby="rfq-detail-heading">';
    echo '<div class="section-head"><h2 id="rfq-detail-heading">' . CuiHtml::e((string) $detail['title']) . '</h2>'
        . '<span><code>' . CuiHtml::e((string) $detail['rfq_no']) . '</code> · ' . CuiHtml::e((string) $detail['status_label'])
        . ' · 截止 ' . CuiHtml::e((string) $detail['deadline_display']) . '</span></div>';
    echo '<p class="hint">来源需求：' . CuiHtml::e((string) ($detail['requirement_no'] !== '' ? $detail['requirement_no'] : '—'))
        . ' · 邀请 ' . (int) $detail['invited_count'] . ' 家 · 报价 ' . (int) $detail['quote_count'] . ' 份</p>';

    echo '<h3>需求行</h3>';
    $lineTotal = count((array) $detail['lines']);
    $linePageSize = 100;
    $linePage = max(1, (int) ($_GET['line_page'] ?? 1));
    $linePages = max(1, (int) ceil($lineTotal / $linePageSize));
    if ($linePage > $linePages) { $linePage = $linePages; }
    $lineOffset = ($linePage - 1) * $linePageSize;
    $lineSlice = array_slice((array) $detail['lines'], $lineOffset, $linePageSize);
    if ($lineTotal > $linePageSize) {
        $lineUrl = static fn (int $page): string => '/buyer/rfqs?' . http_build_query(['rfq_no' => (string) $detail['rfq_no'], 'line_page' => $page]) . '#rfq-lines';
        echo '<div class="rfq-line-pager"><span>需求行 ' . ($lineOffset + 1) . '–' . min($lineTotal, $lineOffset + $linePageSize) . ' / ' . $lineTotal . '</span>';
        if ($linePage > 1) { echo '<a class="link" href="' . Cui::url($lineUrl($linePage - 1)) . '">上一页</a>'; }
        if ($linePage < $linePages) { echo '<a class="link" href="' . Cui::url($lineUrl($linePage + 1)) . '">下一页</a>'; }
        echo '</div>';
    }
    echo '<table class="table rfq-line-table" id="rfq-lines"><caption class="sr-only">RFQ 需求行</caption>';
    echo '<thead><tr><th scope="col">行号</th><th scope="col">物料编码</th><th scope="col">名称</th><th scope="col">品牌</th><th scope="col">封装</th><th scope="col">数量</th><th scope="col">目标单价</th><th scope="col">到货日</th></tr></thead><tbody>';
    foreach ($lineSlice as $line) {
        echo '<tr data-rfq-line><td data-label="行号">' . (int) $line['line_no'] . '</td>'
            . '<td data-label="物料编码"><code>' . CuiHtml::e((string) $line['material_part']) . '</code></td>'
            . '<td data-label="名称">' . CuiHtml::e((string) $line['material_name']) . '</td>'
            . '<td data-label="品牌">' . CuiHtml::e((string) ($line['brand'] ?? '')) . '</td>'
            . '<td data-label="封装">' . CuiHtml::e((string) ($line['package_type'] ?? '')) . '</td>'
            . '<td data-label="数量">' . CuiHtml::e((string) $line['quantity_display']) . ' ' . CuiHtml::e((string) $line['unit']) . '</td>'
            . '<td data-label="目标单价">' . CuiHtml::e((string) $line['target_price_display']) . '</td>'
            . '<td data-label="到货日">' . CuiHtml::e((string) ($line['need_date'] !== '' ? $line['need_date'] : '—')) . '</td></tr>';
    }
    echo '</tbody></table>';

    echo '<h3>供应商报价</h3>';
    if ($detail['quotes'] === []) {
        echo '<p class="hint" data-rfq-no-quotes>暂无报价；用下方「提交报价」表单录入第一份报价。</p>';
    } else {
        echo '<table class="table rfq-quote-table" data-rfq-quotes-table><caption class="sr-only">供应商报价（含引擎校验结论）</caption>';
        echo '<thead><tr><th scope="col">报价编号</th><th scope="col">供应商</th><th scope="col">状态</th><th scope="col">有效性</th>'
            . '<th scope="col">未税小计</th><th scope="col">含税合计</th><th scope="col">交期</th><th scope="col">校验提示</th></tr></thead><tbody>';
        foreach ($detail['quotes'] as $quote) {
            echo '<tr data-rfq-quote data-valid="' . ($quote['valid'] ? 'true' : 'false') . '">'
                . '<td data-label="报价编号"><code>' . CuiHtml::e((string) $quote['quote_no']) . '</code></td>'
                . '<td data-label="供应商">' . CuiHtml::e((string) $quote['supplier_name']) . '</td>'
                . '<td data-label="状态"><span class="badge">' . CuiHtml::e((string) $quote['status_label']) . '</span></td>'
                . '<td data-label="有效性"><span class="badge' . ($quote['valid'] ? '' : ' is-warn') . '">' . CuiHtml::e((string) $quote['valid_label']) . '</span></td>'
                . '<td data-label="未税小计">' . CuiHtml::e((string) $quote['subtotal_display']) . '</td>'
                . '<td data-label="含税合计">' . CuiHtml::e((string) $quote['total_display']) . '</td>'
                . '<td data-label="交期">' . (int) $quote['lead_days_max'] . ' 天</td>'
                . '<td data-label="校验提示">' . CuiHtml::e((string) $quote['reason_summary']) . '</td></tr>';
        }
        echo '</tbody></table>';
    }

    echo '<div class="rfq-actions" data-rfq-actions>';
    echo '<form method="post" action="' . Cui::url('/buyer/rfqs/close') . '" data-rfq-form="close">' . Cui::csrfField()
        . '<input type="hidden" name="rfq_no" value="' . CuiHtml::e((string) $detail['rfq_no']) . '">'
        . '<button class="btn btn-sm" type="submit">报价截止</button></form>';
    echo '<form method="post" action="' . Cui::url('/buyer/rfqs/compare') . '" data-rfq-form="compare">' . Cui::csrfField()
        . '<input type="hidden" name="rfq_no" value="' . CuiHtml::e((string) $detail['rfq_no']) . '">'
        . '<label class="sr-only" for="rfq-award-mode-cmp">比价授标模式</label>'
        . '<select class="input" id="rfq-award-mode-cmp" name="award_mode"><option value="auto">自动</option><option value="single">单授</option><option value="split">拆单</option></select>'
        . '<button class="btn btn-sm btn-primary" type="submit">比价</button></form>';
    echo '<form method="post" action="' . Cui::url('/buyer/rfqs/award') . '" data-rfq-form="award">' . Cui::csrfField()
        . '<input type="hidden" name="rfq_no" value="' . CuiHtml::e((string) $detail['rfq_no']) . '">'
        . '<label class="sr-only" for="rfq-award-mode">授标模式</label>'
        . '<select class="input" id="rfq-award-mode" name="award_mode"><option value="auto">自动</option><option value="single">单授</option><option value="split">拆单</option></select>'
        . '<button class="btn btn-sm" type="submit">授标</button></form>';
    echo '<a class="link" href="' . Cui::url('/buyer/rfqs') . '">返回列表</a>';
    echo '</div>';

    echo '<h3>提交报价</h3>';
    echo '<form class="rfq-form" method="post" action="' . Cui::url('/buyer/rfqs/quote') . '" data-rfq-quote-form>';
    echo Cui::csrfField();
    echo '<input type="hidden" name="rfq_no" value="' . CuiHtml::e((string) $detail['rfq_no']) . '">';
    echo CuiField::render(['label' => '报价编号', 'name' => 'quote_no', 'required' => true, 'value' => (string) $model['create']['quote_no'], 'placeholder' => '如 Q-S3-0001']);
    echo CuiField::render(['label' => '供应商编码', 'name' => 'supplier_code', 'required' => true, 'value' => (string) $model['create']['quote_supplier'], 'placeholder' => '如 S3']);
    echo CuiField::render(['label' => '供应商名称', 'name' => 'supplier_name', 'value' => '', 'placeholder' => '选填，默认与编码相同']);
    echo CuiField::render(['label' => '税率（0–1）', 'name' => 'tax_rate', 'type' => 'number', 'value' => (string) $model['create']['quote_tax_rate']]);
    echo CuiField::render(['label' => '账期（天）', 'name' => 'payment_days', 'type' => 'number', 'value' => (string) $model['create']['quote_payment_days']]);
    echo CuiField::render(['label' => '报价行', 'name' => 'lines', 'type' => 'textarea', 'rows' => 4, 'value' => '', 'help' => '每行：行号|物料编码|单价|交期天|MOQ（数量默认取需求行数量），例如 1|R-0603-100K|0.0115|5|5000']);
    echo '<div class="rfq-form-actions">' . CuiButton::render(['label' => '提交报价', 'type' => 'submit', 'variant' => 'primary']) . '</div>';
    echo '</form>';
    echo '</section>';
}

if ($comparison !== null) {
    echo '<section class="service-panel rfq-compare" id="' . CuiHtml::e($model['aria']['compare']) . '" data-rfq-compare aria-labelledby="rfq-compare-heading">';
    echo '<div class="section-head"><h2 id="rfq-compare-heading">比价结果</h2><span><code>' . CuiHtml::e((string) $comparison['comparison_key']) . '</code>'
        . ' · ' . CuiHtml::e((string) $comparison['status']) . ' · 模式 ' . CuiHtml::e((string) $comparison['award_mode']) . '</span></div>';
    echo '<div class="kpis rfq-compare-kpis">';
    echo '<div class="kpi"><b>' . (int) $comparison['eligible_count'] . '</b><span>有效报价</span><em>共 ' . (int) $comparison['quote_count'] . ' 份</em></div>';
    echo '<div class="kpi"><b>' . CuiHtml::e((string) $comparison['best_overall']) . '</b><span>综合最优</span><em>引擎排名第一</em></div>';
    echo '<div class="kpi"><b>' . CuiHtml::e((string) $comparison['lowest_total_display']) . '</b><span>最低合计</span><em>未税口径</em></div>';
    echo '<div class="kpi"><b>' . CuiHtml::e((string) $comparison['savings_display']) . '</b><span>相对预算节省</span><em>可授标：' . ($comparison['award_ready'] ? '是' : '否') . '</em></div>';
    echo '</div>';
    if ($comparison['ranking'] === []) {
        echo '<p class="hint">比价明细为空；请先录入有效报价后再比价。</p>';
    } else {
        echo '<table class="table rfq-rank-table"><caption class="sr-only">比价排名（综合得分由 RfqEngine 计算）</caption>';
        echo '<thead><tr><th scope="col">排名</th><th scope="col">供应商</th><th scope="col">综合得分</th><th scope="col">合计</th><th scope="col">交期</th><th scope="col">账期</th></tr></thead><tbody>';
        foreach ($comparison['ranking'] as $rank) {
            echo '<tr data-rfq-rank><td data-label="排名">' . (int) $rank['rank'] . '</td>'
                . '<td data-label="供应商"><code>' . CuiHtml::e((string) $rank['supplier_code']) . '</code> ' . CuiHtml::e((string) $rank['supplier_name']) . '</td>'
                . '<td data-label="综合得分">' . CuiHtml::e((string) $rank['composite_score']) . '</td>'
                . '<td data-label="合计">' . CuiHtml::e((string) $rank['total_display']) . '</td>'
                . '<td data-label="交期">' . (int) $rank['lead_days_max'] . ' 天</td>'
                . '<td data-label="账期">' . (int) $rank['payment_days'] . ' 天</td></tr>';
        }
        echo '</tbody></table>';
    }
    echo '</section>';
}

echo '<section class="service-panel rfq-create" id="rfq-create" aria-labelledby="rfq-create-heading">';
echo '<div class="section-head"><h2 id="rfq-create-heading">创建 RFQ</h2><span>有邀约供应商时直接进入报价中</span></div>';
echo '<form class="rfq-form" method="post" action="' . Cui::url('/buyer/rfqs/create') . '" data-rfq-create-form>';
echo Cui::csrfField();
echo CuiField::render(['label' => 'RFQ 标题', 'name' => 'title', 'required' => true, 'value' => (string) $model['create']['title'], 'placeholder' => '例如 0603 电阻年度框架询价']);
echo CuiField::render(['label' => '来源需求编号', 'name' => 'requirement_no', 'value' => (string) $model['create']['requirement_no'], 'placeholder' => '选填，如 PR-20261126-0001']);
echo CuiField::render(['label' => '报价截止日期', 'name' => 'deadline', 'type' => 'date', 'required' => true, 'value' => (string) $model['create']['deadline']]);
echo CuiField::render(['label' => '邀约供应商编码', 'name' => 'supplier_codes', 'value' => (string) $model['create']['supplier_codes'], 'help' => '逗号分隔，如 S1,S2,S3']);
echo CuiField::render(['label' => '需求行', 'name' => 'lines', 'type' => 'textarea', 'rows' => 4, 'value' => '', 'help' => (string) $model['create']['lines_help']]);
echo '<div class="rfq-form-actions">'
    . CuiButton::render(['label' => '创建 RFQ', 'type' => 'submit', 'variant' => 'primary'])
    . '<button class="btn btn-sm" type="button" data-rfq-add-line>追加一行示例</button>'
    . '</div>';
echo '</form>';
echo '</section>';

echo '<section class="service-panel"><div class="section-head"><h3>验收规则</h3><span>键盘：←/→ 切换状态 · c 比价 · n 新建 · Esc 关闭详情</span></div><ul class="bullet-list">';
foreach (RfqQuotePageData::rules() as $rule) {
    echo '<li>' . CuiHtml::e($rule) . '</li>';
}
echo '</ul></section>';
