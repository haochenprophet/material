<?php
declare(strict_types=1);
$materials = []; $requests = []; $pending = []; $procurements = []; $summary = ['requests'=>0,'pending'=>0,'approved'=>0,'ordered'=>0,'procurements'=>0]; $alternatives = [];
$uid = Auth::check() ? (int) (Auth::user()['id'] ?? 0) : 0;
$enterpriseId = null;
if (Database::configured() && $uid > 0) {
    try { $enterpriseId = (new PdoEnterpriseRepository(Database::pdo()))->enterpriseIdForUser($uid); } catch (Throwable $e) { AppLog::warning(__FILE__, $e); }
}
if (Database::configured()) {
    try {
        $repo = new PdoEnterpriseMaterialRepository(Database::pdo());
        $materials = $repo->materials((string) ($_GET['q'] ?? ''));
        $requests = $repo->requests('', $enterpriseId);
        $pending = $repo->pendingApprovals($enterpriseId);
        $procurements = $repo->procurements($enterpriseId);
        $summary = $repo->summary();
        $altPart = trim((string) ($_GET['alt'] ?? ''));
        if ($altPart !== '') { $alternatives = $repo->alternatives($altPart); }
    } catch (Throwable $e) { AppLog::warning(__FILE__, $e); }
}
$notice = Cui::flash('em_notice'); $error = Cui::flash('em_error');
echo CuiBreadcrumb::render([['label'=>'首页','href'=>'/'],['label'=>'企业模块','href'=>'/enterprise'],['label'=>'物料流程']]);
echo CuiPageHeader::render(['title'=>'企业物料流程','subtitle'=>'物料主数据、替代料、物料申请、签核、采购，一条链路可追踪。','actions'=>[CuiButton::render(['label'=>'返回企业采购','href'=>'/enterprise']),CuiButton::render(['label'=>'物料主数据','href'=>'/materials'])]]);
if ($notice !== null) { echo '<div class="alert alert-ok">' . CuiHtml::e($notice) . '</div>'; }
if ($error !== null) { echo '<div class="alert alert-error">' . CuiHtml::e($error) . '</div>'; }
echo '<div class="kpis"><div class="kpi"><b>'.(int)$summary['requests'].'</b><span>物料申请</span><em>累计</em></div><div class="kpi"><b>'.(int)$summary['pending'].'</b><span>待签核</span><em>submitted</em></div><div class="kpi"><b>'.(int)$summary['approved'].'</b><span>已批准</span><em>approved</em></div><div class="kpi"><b>¥'.number_format((float)$summary['procurements'],0).'</b><span>采购金额</span><em>ordered</em></div></div>';

echo '<section class="service-panel"><div class="section-head"><h3>物料目录与替代料</h3><span>'.count($materials).' 条</span></div>';
echo '<form class="cat-filter" method="get" action="'.Cui::url('/enterprise/materials').'"><input class="input" name="q" value="'.CuiHtml::e((string)($_GET['q']??'')).'" placeholder="料号/名称"><button class="btn btn-sm" type="submit">搜索物料</button></form>';
if ($materials === []) { echo '<p class="hint">暂无物料；请先在物料主数据创建。</p>'; } else {
    $rows=[]; foreach ($materials as $m) { $rows[]=[CuiHtml::e((string)$m['part_no']),CuiHtml::e((string)$m['name']),CuiHtml::e((string)($m['category']??'')),CuiHtml::e((string)$m['unit']),'¥'.number_format((float)$m['reference_price'],4),CuiBadge::render((string)$m['lifecycle'],'ok'),'<a class="btn btn-sm" href="'.Cui::url('/enterprise/materials?alt='.urlencode((string)$m['part_no'])).'">替代料</a>']; }
    echo CuiTable::render(['料号','名称','分类','单位','参考价','生命周期',''],$rows);
}
if ($alternatives !== []) { echo '<div class="section-head"><h3>替代料</h3><span>'.CuiHtml::e((string)($_GET['alt']??'')).'</span></div>'; $rows=[]; foreach ($alternatives as $a) { $rows[]=[CuiHtml::e((string)$a['alternative_part']),CuiHtml::e((string)($a['alternative_name']??'')),CuiHtml::e((string)($a['reason']??'')),CuiBadge::render((string)$a['status'],'warn')]; } echo CuiTable::render(['替代料号','名称','原因','状态'],$rows); }
echo '</section>';

echo '<section class="service-panel"><div class="section-head"><h3>物料申请</h3><span>提交后进入签核</span></div>';
if (!Auth::check()) { echo '<p class="hint">需要登录后提交申请。</p>'; } else {
    echo '<form method="post" action="'.Cui::url('/enterprise/materials').'" class="cat-filter">'.Cui::csrfField().'<input type="hidden" name="action" value="request">';
    echo '<div class="filter-group"><span>料号</span><input class="input" name="part_no" required list="em-parts"></div>';
    echo '<datalist id="em-parts">'; foreach ($materials as $m) { echo '<option value="'.CuiHtml::e((string)$m['part_no']).'">'.CuiHtml::e((string)$m['name']).'</option>'; } echo '</datalist>';
    echo '<div class="filter-group"><span>名称</span><input class="input" name="name" required></div>';
    echo '<div class="filter-group"><span>数量</span><input class="input" name="qty" type="number" min="0.0001" step="0.0001" required></div>';
    echo '<div class="filter-group"><span>需求日期</span><input class="input" name="need_date" type="date"></div>';
    echo '<div class="filter-group"><span>原因</span><input class="input" name="reason" placeholder="项目/补料/替代"></div>';
    echo '<div class="filter-actions">'.CuiButton::render(['label'=>'提交申请','variant'=>'primary','type'=>'submit']).'</div></form>';
}
echo '</section>';

echo '<section class="service-panel"><div class="section-head"><h3>待签核</h3><span>'.count($pending).' 条</span></div>';
if ($pending === []) { echo '<p class="hint">没有待签核申请。</p>'; } else {
    $rows=[]; foreach ($pending as $r) { $rows[]=[CuiHtml::e((string)$r['request_no']),CuiHtml::e((string)$r['part_no']),CuiHtml::e((string)$r['name']),CuiHtml::e((string)$r['qty']),CuiHtml::e((string)($r['need_date']??'')),CuiBadge::render('待签核','warn'),'<form method="post" action="'.Cui::url('/enterprise/materials').'" style="display:inline">'.Cui::csrfField().'<input type="hidden" name="action" value="approve"><input type="hidden" name="request_id" value="'.(int)$r['id'].'"><button class="btn btn-sm" name="decision" value="approved" type="submit">批准</button> <button class="btn btn-sm" name="decision" value="rejected" type="submit">驳回</button></form>']; }
    echo CuiTable::render(['申请号','料号','名称','数量','需求日','状态','签核'],$rows);
}
echo '</section>';

echo '<section class="service-panel"><div class="section-head"><h3>采购下单</h3><span>已批准申请</span></div>';
if (!Auth::check()) { echo '<p class="hint">需要登录。</p>'; } else {
    $approved = array_values(array_filter($requests, fn($r) => $r['status'] === 'approved'));
    if ($approved === []) { echo '<p class="hint">暂无已批准申请。</p>'; } else {
        echo '<form method="post" action="'.Cui::url('/enterprise/materials').'" class="cat-filter">'.Cui::csrfField().'<input type="hidden" name="action" value="procure">';
        echo '<div class="filter-group"><span>申请</span><select class="input" name="request_id">'; foreach ($approved as $r) { echo '<option value="'.(int)$r['id'].'">'.CuiHtml::e((string)$r['request_no'].' · '.$r['part_no'].' · '.$r['qty']).'</option>'; } echo '</select></div>';
        echo '<div class="filter-group"><span>数量</span><input class="input" name="qty" type="number" min="0.0001" step="0.0001" required></div>';
        echo '<div class="filter-group"><span>单价</span><input class="input" name="unit_price" type="number" min="0" step="0.0001" value="0"></div>';
        echo '<div class="filter-group"><span>预计到货</span><input class="input" name="expected_at" type="date"></div>';
        echo '<div class="filter-actions">'.CuiButton::render(['label'=>'生成采购单','variant'=>'primary','type'=>'submit']).'</div></form>';
    }
}
if ($procurements !== []) { $rows=[]; foreach ($procurements as $p) { $rows[]=['#'.(int)$p['id'],'申请#'.(int)$p['request_id'],CuiHtml::e((string)$p['qty']),'¥'.number_format((float)$p['amount'],2),CuiBadge::render((string)$p['status'],'ok'),CuiHtml::e((string)($p['expected_at']??''))]; } echo CuiTable::render(['采购单','申请','数量','金额','状态','预计到货'],$rows); }
echo '</section>';
