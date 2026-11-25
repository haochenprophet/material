<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function us_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '上传安全 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$e=new UploadSecurityEngine();
$r=$e->validate('photo.png',1000,'image/png',hex2bin('89504E470000'));
us_check('PNG 通过',$r['ext']==='png'&&$r['safe_name']==='photo.png');
us_check('图片识别',$e->isImage('png')===true);
$r2=$e->validate('spec.pdf',1000,'application/pdf',hex2bin('25504446'));
us_check('PDF 通过',$r2['mime']==='application/pdf');
$bad=false;try{$e->validate('../etc/passwd.txt',10,'text/plain','x');}catch(InvalidArgumentException){$bad=true;}us_check('路径穿越拒绝',$bad);
$bad2=false;try{$e->validate('a.exe',10,'application/octet-stream','x');}catch(InvalidArgumentException){$bad2=true;}us_check('exe 拒绝',$bad2);
$bad3=false;try{$e->validate('a.png',10,'image/jpeg',hex2bin('89504E47'));}catch(InvalidArgumentException){$bad3=true;}us_check('MIME 不符拒绝',$bad3);
$bad4=false;try{$e->validate('a.png',10,'image/png',hex2bin('FFD8FF'));}catch(InvalidArgumentException){$bad4=true;}us_check('文件头不符拒绝',$bad4);
$bad5=false;try{$e->validate('a.png',0,'image/png',hex2bin('89504E47'));}catch(InvalidArgumentException){$bad5=true;}us_check('零大小拒绝',$bad5);
$bad6=false;try{$e->validate('a.png',99999999,'image/png',hex2bin('89504E47'));}catch(InvalidArgumentException){$bad6=true;}us_check('超大小拒绝',$bad6);
$bad7=false;try{$e->validate('a',10,'text/plain','x');}catch(InvalidArgumentException){$bad7=true;}us_check('无扩展名拒绝',$bad7);
$weird=$e->validate('报告 2026!.pdf',1000,'application/pdf',hex2bin('25504446'));
us_check('文件名净化',$weird['safe_name']==='报告_2026_.pdf');
us_check('非图片',$e->isImage('pdf')===false);
us_check('zip 通过',$e->validate('a.zip',10,'application/zip',hex2bin('504B0304'))['ext']==='zip');
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);
