<?php
declare(strict_types=1);
$materials=[];$forecasts=[];$policy=null;$part=trim((string)($_GET['part']??''));$warehouse=trim((string)($_GET['warehouse']??'DEFAULT'));
if(Database::configured()){try{$repo=new PdoInventoryForecastRepository(Database::pdo());$materials=$repo->materials();if($part!==''){$forecasts=$repo->latest($part,$warehouse);$policy=$repo->policy($part,$warehouse);}}catch (Throwable $e) { AppLog::warning(__FILE__, $e); }}
$notice=Cui::flash('inv_notice');$error=Cui::flash('inv_error');
$labels=[7=>'1周',30=>'1个月',90=>'1个季度',180=>'半年',365=>'1年'];
echo CuiBreadcrumb::render([['label'=>'首页','href'=>'/'],['label'=>'库存管理']]);
echo CuiPageHeader::render(['title'=>'库存管理','subtitle'=>'数量、价格、成本三条趋势，按周/月/季/半年/年预测；给出补货、维持、去库存建议。','actions'=>[CuiButton::render(['label'=>'问题反馈','href'=>'/issues/new?source_channel=order&source_ref_type=inventory&title='.rawurlencode('库存异常')]),CuiButton::render(['label'=>'供应链控制台','href'=>'/supply-chain']),CuiButton::render(['label'=>'消息中心','href'=>'/messages'])]]);
echo CuiSectionSearch::render('inventory', '', '搜索物料 / 批次 / 仓库');
if($notice!==null)echo '<div class="alert alert-ok">'.CuiHtml::e($notice).'</div>';if($error!==null)echo '<div class="alert alert-error">'.CuiHtml::e($error).'</div>';
echo '<div class="kpis"><div class="kpi"><b>5</b><span>预测周期</span><em>周/月/季/半年/年</em></div><div class="kpi"><b>3</b><span>趋势维度</span><em>数量/价格/成本</em></div><div class="kpi"><b>4</b><span>决策建议</span><em>补货/维持/去库存/预警</em></div><div class="kpi"><b>1</b><span>政策</span><em>安全库存/提前期</em></div></div>';
echo '<section class="service-panel"><div class="section-head"><h3>如何做库存管理</h3><span>5 步闭环</span></div><div class="service-steps">';
foreach([['01','建立台账','物料/批次/仓位/成本'],['02','设定政策','提前期、安全天数、服务水平'],['03','跟踪趋势','库存、价格、成本三条线'],['04','滚动预测','周/月/季/半年/年'],['05','执行复盘','补货/去库存/调整政策']] as [$n,$t,$d]){echo '<div class="service-step"><span>'.$n.'</span><b>'.CuiHtml::e($t).'</b><small>'.CuiHtml::e($d).'</small></div>';}
echo '</div></section>';
echo '<div class="dev-columns"><section class="service-panel"><div class="section-head"><h3>选择物料与政策</h3><span>生成预测</span></div>';
if(!Auth::check()){echo '<p class="hint">登录后可生成预测。</p>';}else{
 echo '<form method="post" action="'.Cui::url('/inventory').'" class="cat-filter">'.Cui::csrfField().'<input type="hidden" name="action" value="forecast">';
 echo '<div class="filter-group"><span>物料</span><select class="input" name="part">';foreach($materials as $m){echo '<option value="'.CuiHtml::e((string)$m['part_no']).'"'.($part===$m['part_no']?' selected':'').'>'.CuiHtml::e((string)$m['part_no'].' · '.$m['name']).'</option>';}echo '</select></div>';
 echo '<div class="filter-group"><span>仓库</span><input class="input" name="warehouse" value="'.CuiHtml::e($warehouse).'"></div>';
 echo '<div class="filter-group"><span>提前期(天)</span><input class="input" name="lead_days" type="number" min="0" value="'.(int)($policy['lead_days']??30).'"></div>';
 echo '<div class="filter-group"><span>安全天数</span><input class="input" name="safety_days" type="number" min="0" value="'.(int)($policy['safety_days']??14).'"></div>';
 echo '<div class="filter-actions">'.CuiButton::render(['label'=>'生成预测','variant'=>'primary','type'=>'submit']).'</div></form>';
 if($materials===[]){echo '<p class="hint">暂无物料；请先在物料主数据创建。</p>';}
}
echo '</section><section class="service-panel"><div class="section-head"><h3>预测说明</h3><span>线性趋势 + 需求均值</span></div><p class="hint">库存预测基于近 30 天出库、当前可用库存、物料参考价与批次成本。数据不足时置信度会自动降低，建议先积累 30 天流水。</p><p class="hint">价格/成本趋势在缺少历史价目表时以当前值平推；接入采购价历史后会自动反映趋势。</p></section></div>';
if($part!==''){
 echo '<section class="service-panel"><div class="section-head"><h3>'.CuiHtml::e($part).' · '.CuiHtml::e($warehouse).'</h3><span>'.count($forecasts).' 个周期</span></div>';
 if($forecasts===[]){echo '<p class="hint">暂无预测；点击生成。</p>';}else{$rows=[];foreach($forecasts as $f){$rows[]=[$labels[(int)$f['horizon_days']]??((int)$f['horizon_days'].'天'),CuiHtml::e((string)$f['qty_forecast']),'¥'.number_format((float)$f['price_forecast'],4),'¥'.number_format((float)$f['cost_forecast'],4),number_format((float)$f['confidence']*100,1).'%',CuiHtml::e((string)$f['recommendation'])];}echo CuiTable::render(['周期','库存预测','价格预测','成本预测','置信度','建议'],$rows);}
 echo '</section>';
}
