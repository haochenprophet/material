<?php
declare(strict_types=1);
$orders = DemoData::orders();

echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '买家中心']]);
echo CuiPageHeader::render([
    'title' => '买家中心',
    'subtitle' => '项目、BOM、订单与信用，一处掌握；需要人工支持时随时进入服务中台。',
    'actions' => [
        CuiButton::render(['label' => '上传 BOM', 'icon' => 'upload', 'href' => '/bom', 'attrs' => ['class' => 'btn-bom']]),
        CuiButton::render(['label' => '服务与支持', 'icon' => 'file', 'href' => '/service']),
    ],
]);

echo '<div class="kpis account-kpis">';
echo CuiKpi::render('128', 'BOM 行', '+12 本周');
echo CuiKpi::render('4', '进行中项目', '2 个待报价');
echo CuiKpi::render('12', '订单', '3 个待收货');
echo CuiKpi::render('A', '买家信用', '履约良好');
echo '</div>';

echo '<section class="account-grid">';
echo '<a class="account-card" href="/bom"><span>' . Cui::icon('upload') . '</span><b>BOM 配单</b><small>上传、匹配、报价</small><i>→</i></a>';
echo '<a class="account-card" href="/orders/SO-20261124-0081"><span>' . Cui::icon('list') . '</span><b>我的订单</b><small>跟踪、对账、售后</small><i>→</i></a>';
echo '<a class="account-card" href="/search"><span>' . Cui::icon('search') . '</span><b>继续选型</b><small>21 品类、25,270 料号</small><i>→</i></a>';
echo '<a class="account-card" href="/customers"><span>' . Cui::icon('user') . '</span><b>客户与商机</b><small>客户档案/商机</small><i>→</i></a>';
echo '<a class="account-card" href="/service"><span>' . Cui::icon('file') . '</span><b>人工支持</b><small>30 分钟响应</small><i>→</i></a>';
echo '</section>';

$rows = [];
foreach (array_slice($orders, 0, 4) as $o) {
    $rows[] = [
        '<a href="' . Cui::url('/orders/' . $o['no']) . '"><b>' . CuiHtml::e($o['no']) . '</b></a>',
        CuiHtml::e($o['amount']),
        CuiBadge::render($o['status'], $o['kind']),
        CuiHtml::e($o['time']),
    ];
}
echo CuiCard::render(CuiCard::header('最近订单', '按时间倒序') . CuiTable::render(['订单号', '金额', '状态', '时间'], $rows));
echo '<div class="account-tip">' . Cui::icon('check') . ' 报价/库存为演示数据；正式交易以合同与对账单为准。</div>';
