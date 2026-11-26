<?php
declare(strict_types=1);
$files=[];$used=0;$quota=0;$uid=0;
if(Auth::check()){$u=Auth::user();$uid=(int)($u['id']??0);$ent=isset($u['enterprise_id'])?(int)$u['enterprise_id']:null;}
if(Database::configured()&&$uid>0){try{$repo=new PdoFileRepository(Database::pdo());$files=$repo->listForUser($uid,$ent??null);$used=$repo->usedBytes($uid);$quota=$repo->quotaBytes();}catch (Throwable $e) { AppLog::warning(__FILE__, $e); }}
$notice=Cui::flash('file_notice');$error=Cui::flash('file_error');
echo CuiBreadcrumb::render([['label'=>'首页','href'=>'/'],['label'=>'文件管理']]);
echo CuiPageHeader::render(['title'=>'文件管理','subtitle'=>'上传、下载、分类、版本、分享、回收站与配额；元数据入库，文件内容按哈希存储。','actions'=>[CuiButton::render(['label'=>'消息中心','href'=>'/messages'])]]);
if($notice!==null)echo '<div class="alert alert-ok">'.CuiHtml::e($notice).'</div>';if($error!==null)echo '<div class="alert alert-error">'.CuiHtml::e($error).'</div>';
if(!Auth::check()){echo '<section class="service-panel"><p class="hint">请先登录后管理文件。<a href="'.Cui::url('/login?next=/files').'">去登录</a></p></section>';return;}
$pct=$quota>0?min(100,(int)round($used/$quota*100)):0;
echo '<div class="kpis"><div class="kpi"><b>'.count($files).'</b><span>文件数</span><em>active</em></div><div class="kpi"><b>'.number_format($used/1048576,2).' MB</b><span>已用空间</span><em>'.number_format($quota/1073741824,1).' GB 配额</em></div><div class="kpi"><b>'.$pct.'%</b><span>配额使用</span><em>存储</em></div><div class="kpi"><b>SHA-256</b><span>去重</span><em>内容寻址</em></div></div>';
echo '<section class="service-panel"><div class="section-head"><h3>上传文件</h3><span>最大 50MB</span></div>';
echo '<form method="post" action="'.Cui::url('/files').'" enctype="multipart/form-data" class="cat-filter">'.Cui::csrfField().'<input type="hidden" name="action" value="upload">';
echo '<div class="filter-group"><span>文件</span><input class="input" type="file" name="file" required></div>';
echo '<div class="filter-group"><span>分类</span><select class="input" name="category"><option value="general">通用</option><option value="docs">文档</option><option value="image">图片</option><option value="contract">合同</option><option value="quality">质检</option></select></div>';
echo '<div class="filter-group"><span>可见性</span><select class="input" name="visibility"><option value="private">仅自己</option><option value="tenant">同企业</option><option value="public">公开</option></select></div>';
echo '<div class="filter-actions">'.CuiButton::render(['label'=>'上传','variant'=>'primary','type'=>'submit']).'</div></form></section>';
echo '<section class="service-panel"><div class="section-head"><h3>我的文件</h3><span>'.count($files).' 个</span></div>';
if($files===[]){echo '<p class="hint">暂无文件。</p>';}else{$rows=[];foreach($files as $f){$rows[]=[CuiHtml::e((string)$f['original_name']),CuiHtml::e((string)$f['category']),number_format((int)$f['size_bytes']/1024,1).' KB',CuiHtml::e((string)$f['visibility']),'<a class="btn btn-sm" href="'.Cui::url('/files/download?key='.rawurlencode((string)$f['file_key'])).'">下载</a>','<form method="post" action="'.Cui::url('/files').'" style="display:inline">'.Cui::csrfField().'<input type="hidden" name="action" value="share"><input type="hidden" name="file_key" value="'.CuiHtml::e((string)$f['file_key']).'"><button class="btn btn-sm" type="submit">分享</button></form>','<form method="post" action="'.Cui::url('/files').'" style="display:inline">'.Cui::csrfField().'<input type="hidden" name="action" value="trash"><input type="hidden" name="file_key" value="'.CuiHtml::e((string)$f['file_key']).'"><button class="btn btn-sm" type="submit">移入回收站</button></form>'];}echo CuiTable::render(['文件名','分类','大小','可见性','下载','分享','操作'],$rows);}
echo '</section>';
