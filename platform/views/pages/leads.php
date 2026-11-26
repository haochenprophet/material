<?php
declare(strict_types=1);
$leads = []; $summary = ['total'=>0,'open'=>0,'won'=>0,'lost'=>0,'pipeline'=>0,'conversion'=>0]; $customers = [];
if (Database::configured()) {
    try {
        $repo = new PdoLeadRepository(Database::pdo());
        $leads = $repo->leads();
        $summary = $repo->summary();
        $customers = (new PdoBuyerCrmRepository(Database::pdo()))->customers();
    } catch (Throwable $e) { AppLog::warning(__FILE__, $e); }
}
echo CuiBreadcrumb::render([['label'=>'首页','href'=>'/'],['label'=>'线索与广告']]);
echo CuiPageHeader::render(['title'=>'线索与广告','subtitle'=>'来源、活动、评分、跟进、赢单；把广告投入转成可追踪商机。','actions'=>[CuiButton::render(['label'=>'客户与商机','href'=>'/customers'])]]);
$notice=Cui::flash('lead_notice');$error=Cui::flash('lead_error');
if($notice!==null)echo '<div class="alert alert-ok">'.CuiHtml::e($notice).'</div>';
if($error!==null)echo '<div class="alert alert-error">'.CuiHtml::e($error).'</div>';
echo '<div class="kpis"><div class="kpi"><b>'.(int)$summary['total'].'</b><span>线索总数</span><em>全部</em></div><div class="kpi"><b>'.(int)$summary['open'].'</b><span>跟进中</span><em>open</em></div><div class="kpi"><b>'.(int)$summary['won'].'</b><span>赢单</span><em>won</em></div><div class="kpi"><b>¥'.number_format((float)$summary['pipeline'],0).'</b><span>线索金额</span><em>open</em></div><div class="kpi"><b>'.number_format((float)$summary['conversion']*100,1).'%</b><span>转化率</span><em>won/total</em></div></div>';
echo '<section class="service-panel"><div class="section-head"><h3>新建线索</h3><span>广告/自然/活动</span></div>';
if(!Auth::check()){echo '<p class="hint">需要登录。</p>';}else{
 echo '<form method="post" action="'.Cui::url('/leads').'" class="cat-filter">'.Cui::csrfField();
 echo '<div class="filter-group"><span>客户</span><select class="input" name="customer_id"><option value="0">未关联</option>';foreach($customers as $c){echo '<option value="'.(int)$c['id'].'">'.CuiHtml::e((string)$c['name']).'</option>';}echo '</select></div>';
 echo '<div class="filter-group"><span>标题</span><input class="input" name="title" required></div>';
 echo '<div class="filter-group"><span>来源</span><select class="input" name="source"><option value="organic">自然</option><option value="ad">广告</option><option value="event">活动</option><option value="referral">转介绍</option></select></div>';
 echo '<div class="filter-group"><span>活动</span><input class="input" name="campaign" placeholder="Q4-connector"></div>';
 echo '<div class="filter-group"><span>金额</span><input class="input" name="amount" type="number" min="0" step="0.01" value="0"></div>';
 echo '<div class="filter-group"><span>评分</span><input class="input" name="score" type="number" min="0" max="100" value="50"></div>';
 echo '<div class="filter-actions">'.CuiButton::render(['label'=>'保存线索','variant'=>'primary','type'=>'submit']).'</div></form>';
}
echo '</section>';
echo '<section class="service-panel"><div class="section-head"><h3>线索池</h3><span>'.count($leads).' 条</span></div>';
if($leads===[]){echo '<p class="hint">暂无线索。</p>';}else{
 $rows=[];foreach($leads as $l){$rows[]=[CuiHtml::e((string)$l['title']),CuiHtml::e((string)($l['source']??'')),CuiHtml::e((string)($l['campaign']??'')),'¥'.number_format((float)$l['amount'],2),(int)($l['score']??0),CuiBadge::render((string)$l['stage'],'warn'),CuiBadge::render((string)$l['status'],'ok')];}
 echo CuiTable::render(['标题','来源','活动','金额','评分','阶段','状态'],$rows);
}
echo '</section>';
