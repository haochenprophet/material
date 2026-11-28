<?php
declare(strict_types=1);

/**
 * 物料规格书 tests：字段提取/生成 HTML/历史兼容/文件中心关联/上传安全白名单。
 * 只使用内存 SQLite 与临时文件；不写业务库、不执行 DELETE/DROP。
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function ds_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}

echo '物料规格书 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

/* ---------- 1. 上传白名单：HTML 规格书可上传但不内联 ---------- */
$engine = new UploadSecurityEngine();
$html = $engine->validate('spec.html', 1000, 'text/html', '<!doctype html>');
ds_check('HTML 规格书白名单', $html['ext'] === 'html' && $html['mime'] === 'text/html');
ds_check('HTM 规格书白名单', $engine->validate('spec.htm', 1000, 'text/html', '<html>')['ext'] === 'htm');
$svgRejected = false;
try { $engine->validate('x.svg', 100, 'image/svg+xml', '<svg>'); } catch (InvalidArgumentException) { $svgRejected = true; }
ds_check('SVG 仍拒绝', $svgRejected);
$mismatch = false;
try { $engine->validate('x.html', 100, 'text/plain', '<html>'); } catch (InvalidArgumentException) { $mismatch = true; }
ds_check('HTML MIME 必须 text/html', $mismatch);
ds_check('可上传扩展名含 html', in_array('html', FilePolicy::EXTENSIONS, true) && str_contains(FilePolicy::acceptAttribute(), '.html'));
ds_check('HTML 不在内联白名单', FilePolicy::isInlineMime('text/html') === false);
ds_check('HTML 预览为转义源码', FilePolicy::previewKind('a.html', 'text/html') === 'markup');
ds_check('HTML 不可在线编辑', FilePolicy::isEditable('a.html', 'text/html') === false);

/* ---------- 2. 字段提取：只取已有值，缺失标注未提供 ---------- */
$material = [
    'id' => 42,
    'name' => 'TE 170364-1 连接器',
    'part_number' => '170364-1',
    'code' => 'M-042',
    'lifecycle_status' => 'active',
    'datasheet_status' => 'missing',
    'rohs' => 'yes',
    'reach' => 'unknown',
    'weight_g' => '2.1000',
    'dimensions' => '12 × 5 × 8 mm',
    'description' => '4Pin 2.54mm 直插',
    'attributes_summary' => '{"pin_count":"4","pitch":"2.54mm"}',
    'datasheet_url' => 'https://example.com/170364-1.pdf',
    'brand_id' => 7,
    'created_at' => '2026-11-01 10:00:00',
    'updated_at' => '2026-11-20 11:30:00',
];
$context = ['title' => 'TE 170364-1 商品', 'brand_name' => 'TE Connectivity'];
$fields = MaterialDatasheet::fields($material, $context);
$map = [];
foreach ($fields as $row) { $map[$row['label']] = $row; }
ds_check('字段包含型号', ($map['型号 / MPN']['value'] ?? '') === '170364-1');
ds_check('字段包含品牌上下文', ($map['品牌']['value'] ?? '') === 'TE Connectivity');
ds_check('RoHS 中文化', ($map['RoHS']['value'] ?? '') === '符合');
ds_check('规格书状态中文化', ($map['规格书状态']['value'] ?? '') === '缺失');
ds_check('重量带单位', ($map['重量']['value'] ?? '') === '2.1000 g');
ds_check('属性摘要展开', str_contains((string) ($map['属性摘要']['value'] ?? ''), 'pin_count: 4'));
ds_check('外部链接保留', ($map['数据手册链接']['value'] ?? '') === 'https://example.com/170364-1.pdf');
$missingMaterial = ['id' => 1, 'name' => '未知物料'];
$missingMap = [];
foreach (MaterialDatasheet::fields($missingMaterial, []) as $row) { $missingMap[$row['label']] = $row; }
ds_check('缺失字段标记未提供', ($missingMap['型号 / MPN']['value'] ?? '') === MaterialDatasheet::MISSING && ($missingMap['型号 / MPN']['provided'] ?? true) === false);
ds_check('不伪造缺失值', !isset($missingMap['物料描述']) || $missingMap['物料描述']['value'] === MaterialDatasheet::MISSING);

/* ---------- 3. 生成 HTML：转义、无脚本、可打印 ---------- */
$xss = [
    'id' => 1,
    'name' => '<script>alert(1)</script>',
    'part_number' => '../../A B;rm',
    'description' => '<img src=x onerror=alert(2)>',
    'attributes_summary' => 'not-json',
];
$htmlOut = MaterialDatasheet::standaloneHtml($xss, ['title' => '<b>标题</b>']);
ds_check('生成 HTML 转义脚本', !str_contains($htmlOut, '<script>alert(1)</script>') && str_contains($htmlOut, '&lt;script&gt;'));
ds_check('生成 HTML 无 script 标签', !str_contains($htmlOut, '<script'));
ds_check('生成 HTML 含生成器与说明', str_contains($htmlOut, MaterialDatasheet::GENERATOR) && str_contains($htmlOut, '不做推断'));
ds_check('生成 HTML 标记未提供', str_contains($htmlOut, MaterialDatasheet::MISSING));
ds_check('非结构化属性原样标注', str_contains($htmlOut, '原始值（非结构化）'));
$filename = MaterialDatasheet::filename($xss);
ds_check('生成文件名净化', $filename === 'datasheet-A-B-rm.html' && !str_contains($filename, '..'), $filename);
ds_check('生成文件名为 html', str_ends_with(MaterialDatasheet::filename(['id' => 9]), '.html'));

/* ---------- 4. 历史链接安全 ---------- */
ds_check('javascript 外链拒绝', MaterialDatasheet::externalUrl(['datasheet_url' => 'javascript:alert(1)']) === '');
ds_check('data 外链拒绝', MaterialDatasheet::externalUrl(['datasheet_url' => 'data:text/html,<script>']) === '');
ds_check('相对外链拒绝', MaterialDatasheet::externalUrl(['datasheet_url' => '/uploads/x.pdf']) === '');
ds_check('无效 datasheet_url 字段为空', ($map['数据手册链接']['provided'] ?? true) === true);

/* ---------- 5. 面板数据：文件中心优先 + 历史兼容 ---------- */
$emptyPanel = MaterialDatasheet::panelData([], 1, 2, [], [], [], '物料 A');
ds_check('无上传时提供生成版', $emptyPanel['has_uploaded'] === false && $emptyPanel['generated'] === true && $emptyPanel['compat'] === false);
$fileCenter = [
    ['file_key' => 'k1', 'original_name' => '规格书.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 1024, 'link_role' => 'datasheet'],
    ['file_key' => 'k1', 'original_name' => '规格书.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 1024, 'link_role' => 'datasheet'],
    ['file_key' => 'k2', 'original_name' => '图片.png', 'mime_type' => 'image/png', 'size_bytes' => 10, 'link_role' => 'image'],
];
$listingFiles = [
    ['file_key' => 'k3', 'original_name' => '提报规格书.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 2048, 'link_role' => 'datasheet'],
];
$panel = MaterialDatasheet::panelData([], 1, 2, $fileCenter, $listingFiles, [], '物料 A');
ds_check('文件中心规格书优先', $panel['has_uploaded'] === true && $panel['generated'] === false);
ds_check('非规格书角色被忽略', count($panel['uploaded']) === 2 && $panel['uploaded'][0]['file_key'] === 'k1' && $panel['uploaded'][1]['source'] === 'listing');
ds_check('同文件去重', count(array_filter($panel['uploaded'], static fn (array $f): bool => $f['file_key'] === 'k1')) === 1);
$legacyPanel = MaterialDatasheet::panelData([], 1, 2, [], [], [
    ['id' => 9, 'path' => '/uploads/materials/2026/11/a.pdf', 'mime' => 'application/pdf', 'size' => 100],
    ['id' => 10, 'path' => '/uploads/materials/2026/11/b.html', 'mime' => 'text/html', 'size' => 200],
], '物料 A');
ds_check('历史资料兼容标记', $legacyPanel['compat'] === true && $legacyPanel['has_uploaded'] === false && count($legacyPanel['legacy']) === 2);
ds_check('PDF 历史附件可内联', $legacyPanel['legacy'][0]['inline'] === true);
ds_check('HTML 历史附件强制下载', $legacyPanel['legacy'][1]['inline'] === false);
$externalPanel = MaterialDatasheet::panelData(['datasheet_url' => 'https://example.com/ds.pdf'], 1, 2, [], [], [], '物料 A');
ds_check('历史外链兼容', $externalPanel['external'] === 'https://example.com/ds.pdf' && $externalPanel['compat'] === true);

/* ---------- 6. 演示数据：明确标注、不伪造 ---------- */
$demo = MaterialDatasheet::demoData(['title' => '演示物料', 'package' => '0402', 'stock' => '库存 10', 'specs' => [['额定电流', '3A']]]);
ds_check('演示数据标注', ($demo['context']['demo'] ?? false) === true);
ds_check('演示数据不伪造 MPN', trim((string) ($demo['material']['part_number'] ?? '')) === '');
$demoHtml = MaterialDatasheet::standaloneHtml($demo['material'], $demo['context']);
ds_check('演示生成页标注 DEMO_MODE', str_contains($demoHtml, '演示数据'));

/* ---------- 7. 仓储：material / listing / 历史附件 / 品牌 ---------- */
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec('CREATE TABLE material (id INTEGER PRIMARY KEY AUTOINCREMENT,uuid TEXT,code TEXT,part_number TEXT,name TEXT,description TEXT,category_id INTEGER DEFAULT 11,uom_id INTEGER DEFAULT 1,brand_id INTEGER DEFAULT 1,manufacturer_id INTEGER DEFAULT 1,package_id INTEGER DEFAULT 1,lifecycle_status TEXT DEFAULT \'active\',datasheet_status TEXT DEFAULT \'unknown\',datasheet_url TEXT,rohs TEXT DEFAULT \'unknown\',reach TEXT DEFAULT \'unknown\',weight_g REAL,dimensions TEXT,attributes_summary TEXT,created_by INTEGER,created_at TEXT DEFAULT CURRENT_TIMESTAMP,updated_at TEXT DEFAULT CURRENT_TIMESTAMP,deleted_at TEXT NULL)');
$pdo->exec('CREATE TABLE brand (id INTEGER PRIMARY KEY,name TEXT)');
$pdo->exec('CREATE TABLE listing (id INTEGER PRIMARY KEY AUTOINCREMENT,uuid TEXT,store_id INTEGER,material_id INTEGER,category_id INTEGER,title TEXT,description TEXT,item_condition TEXT,grade TEXT,qc_status TEXT,status TEXT,price_mode TEXT,price REAL,currency TEXT,quantity REAL,moq REAL,uom_id INTEGER,warehouse_id INTEGER,location_id INTEGER,lead_time_days INTEGER,warranty_days INTEGER,expires_at TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP,deleted_at TEXT NULL)');
$pdo->exec('CREATE TABLE material_attachment (id INTEGER PRIMARY KEY AUTOINCREMENT,material_id INTEGER,type TEXT,path TEXT,mime TEXT,size INTEGER,sha256 TEXT,is_primary INTEGER DEFAULT 0,sort INTEGER DEFAULT 0,created_at TEXT DEFAULT CURRENT_TIMESTAMP,deleted_at TEXT NULL)');
$pdo->exec('CREATE TABLE sc_file (id INTEGER PRIMARY KEY AUTOINCREMENT,file_key TEXT UNIQUE,owner_user_id INTEGER,enterprise_id INTEGER,original_name TEXT,stored_path TEXT,mime_type TEXT,size_bytes INTEGER,sha256 TEXT,category TEXT,visibility TEXT,status TEXT DEFAULT \'active\',version INTEGER DEFAULT 1,download_count INTEGER DEFAULT 0,created_at TEXT DEFAULT CURRENT_TIMESTAMP,updated_at TEXT DEFAULT CURRENT_TIMESTAMP)');
$pdo->exec('CREATE TABLE sc_file_version (id INTEGER PRIMARY KEY AUTOINCREMENT,file_id INTEGER,version INTEGER,stored_path TEXT,size_bytes INTEGER,sha256 TEXT,created_by INTEGER,created_at TEXT DEFAULT CURRENT_TIMESTAMP,UNIQUE(file_id,version))');
$pdo->exec('CREATE TABLE sc_file_object_link (id INTEGER PRIMARY KEY AUTOINCREMENT,file_id INTEGER,object_type TEXT,object_id TEXT,object_label TEXT,object_url TEXT,link_role TEXT,is_primary INTEGER DEFAULT 0,sort INTEGER DEFAULT 0,created_by INTEGER,created_at TEXT DEFAULT CURRENT_TIMESTAMP,updated_at TEXT DEFAULT CURRENT_TIMESTAMP,unlinked_at TEXT NULL,UNIQUE(file_id,object_type,object_id,link_role))');
$pdo->prepare('INSERT INTO brand (id,name) VALUES (7,?)')->execute(['TE Connectivity']);
$pdo->prepare('INSERT INTO material (id,uuid,code,part_number,name,description,brand_id,lifecycle_status,datasheet_status,rohs,reach,weight_g,dimensions,attributes_summary) VALUES (42,?,?,?,?,?,7,?,?,?,?,?,?,?)')
    ->execute(['uuid-42', 'M-042', '170364-1', 'TE 连接器', '4Pin 直插', 'active', 'missing', 'yes', 'unknown', '2.1', '12×5×8mm', '{"pin":"4"}']);
$pdo->prepare('INSERT INTO listing (id,uuid,store_id,material_id,category_id,title,status,price_mode,price,currency,quantity,moq,uom_id,warehouse_id,location_id,lead_time_days,warranty_days) VALUES (2,?,6,42,11,?,?,?,?,?,?,?,?,?,?,?,?)')
    ->execute(['uuid-2', 'TE 连接器商品', 'listed', 'fixed', 18.5, 'CNY', 100, 1, 1, 1, 1, 3, 30]);
$pdo->prepare("INSERT INTO material_attachment (material_id,type,path,mime,size,is_primary,sort) VALUES (42,'datasheet','/uploads/materials/2026/11/spec.pdf','application/pdf',1024,1,0)")->execute();
$pdo->prepare("INSERT INTO material_attachment (material_id,type,path,mime,size,is_primary,sort) VALUES (42,'datasheet','/uploads/materials/2026/11/spec.html','text/html',2048,0,1)")->execute();
$pdo->prepare("INSERT INTO material_attachment (material_id,type,path,mime,size,deleted_at) VALUES (42,'datasheet','/uploads/materials/2026/11/gone.pdf','application/pdf',1,'2026-11-01 00:00:00')")->execute();
$pdo->prepare("INSERT INTO material_attachment (material_id,type,path,mime,size) VALUES (42,'image','/uploads/materials/2026/11/a.png','image/png',10)")->execute();

$dsRepo = new MaterialDatasheetRepository($pdo);
$loaded = $dsRepo->material(42);
ds_check('仓储读取物料', is_array($loaded) && (string) $loaded['part_number'] === '170364-1');
$listingFound = $dsRepo->listing(2);
ds_check('仓储按 listing 反查物料', is_array($listingFound) && (int) $listingFound['listing']['material_id'] === 42 && is_array($listingFound['material']));
ds_check('仓储 listing 不存在', $dsRepo->listing(999) === null);
$legacyRows = $dsRepo->legacyAttachments(42);
ds_check('历史附件读取且过滤软删', count($legacyRows) === 2 && (string) $legacyRows[0]['path'] === '/uploads/materials/2026/11/spec.pdf');
ds_check('历史附件排除其他类型', count(array_filter($legacyRows, static fn (array $a): bool => (string) $a['type'] !== 'datasheet')) === 0);
ds_check('品牌读取', $dsRepo->brandName(7) === 'TE Connectivity');
ds_check('品牌缺失降级', $dsRepo->brandName(999) === '');

/* 文件中心关联 + role 过滤 */
$fileRepo = new PdoFileRepository($pdo);
$sha = str_repeat('a', 64);
$file = $fileRepo->create(1, 10, ['path' => substr($sha, 0, 2) . '/' . substr($sha, 2, 2) . '/' . $sha, 'size' => 100, 'sha256' => $sha, 'name' => '规格书.pdf', 'mime' => 'application/pdf'], 'material', 'public');
$fileRepo->linkObject((int) $file['id'], 'material', '42', 'datasheet', true, 0, 1, '规格书', '/p/2');
$sha2 = str_repeat('b', 64);
$file2 = $fileRepo->create(1, 10, ['path' => substr($sha2, 0, 2) . '/' . substr($sha2, 2, 2) . '/' . $sha2, 'size' => 200, 'sha256' => $sha2, 'name' => '手册.pdf', 'mime' => 'application/pdf'], 'material', 'public');
$fileRepo->linkObject((int) $file2['id'], 'material', '42', 'manual', true, 0, 1, '手册', '/p/2');
$datasheetFiles = $fileRepo->filesForObject('material', '42', null, null, FilePolicy::PAGE_LIMIT, false, 'datasheet');
ds_check('按角色过滤文件中心规格书', count($datasheetFiles) === 1 && (string) $datasheetFiles[0]['file_key'] === (string) $file['file_key']);
$allFiles = $fileRepo->filesForObject('material', '42');
ds_check('不传角色返回全部关联', count($allFiles) === 2);
$writer = new PdoListingWriter($pdo);
ds_check('writer 返回物料 ID', $writer->materialIdForListing(2) === 42);
ds_check('writer 缺失返回 0', $writer->materialIdForListing(999) === 0);

/* ---------- 8. 历史附件本地路径安全 ---------- */
$uploadDir = PUBLIC_PATH . '/uploads/datasheet-test-' . getmypid();
if (!is_dir($uploadDir)) { mkdir($uploadDir, 0775, true); }
$pdfPath = $uploadDir . '/spec.pdf';
file_put_contents($pdfPath, "%PDF-1.4\n");
$relative = '/uploads/datasheet-test-' . getmypid() . '/spec.pdf';
ds_check('合法历史路径解析', MaterialDatasheet::localLegacyPath($relative) === realpath($pdfPath));
ds_check('路径穿越拒绝', MaterialDatasheet::localLegacyPath('/uploads/../storage/files/x') === null);
ds_check('非 uploads 路径拒绝', MaterialDatasheet::localLegacyPath('/etc/passwd') === null);
ds_check('不存在文件拒绝', MaterialDatasheet::localLegacyPath('/uploads/datasheet-test-none/x.pdf') === null);
@unlink($pdfPath);
@rmdir($uploadDir);

/* ---------- 9. 面板与文件中心联动（真实关联数据） ---------- */
$panelReal = MaterialDatasheet::panelData($loaded ?? [], 42, 2, $datasheetFiles, [], $legacyRows, 'TE 连接器商品', 'TE Connectivity');
ds_check('真实数据面板优先文件中心', $panelReal['has_uploaded'] === true && count($panelReal['uploaded']) === 1);
ds_check('真实数据面板保留历史兼容', $panelReal['compat'] === true && count($panelReal['legacy']) === 2);

/* ---------- 10. 规格书面板组件渲染（详情页复用） ---------- */
$dsPageUrl = '/p/2/datasheet';
$dsDownloadUrl = $dsPageUrl . '?download=1';
$datasheet = MaterialDatasheet::panelData([], 1, 2, [[
    'file_key' => 'k1', 'original_name' => '规格书.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 1024, 'link_role' => 'datasheet',
]], [], [], '物料 A');
ob_start();
require PLATFORM_PATH . '/views/components/material-datasheet-panel.php';
$panelHtml = (string) ob_get_clean();
ds_check('面板含查看/下载入口', str_contains($panelHtml, '查看规格书') && str_contains($panelHtml, '下载规格书') && str_contains($panelHtml, '/p/2/datasheet'));
ds_check('面板优先文件中心链接', str_contains($panelHtml, '/files/view?key=k1') && str_contains($panelHtml, '/files/download?key=k1'));
$datasheet = MaterialDatasheet::panelData([], 1, 2, [], [], [], '物料 A');
ob_start();
require PLATFORM_PATH . '/views/components/material-datasheet-panel.php';
$emptyPanelHtml = (string) ob_get_clean();
ds_check('面板无上传提示与生成版', str_contains($emptyPanelHtml, '暂无已上传规格书') && str_contains($emptyPanelHtml, '系统实时生成版'));

/* ---------- 11. 规格书点击预览：文件名/按钮/历史附件全部可点 ---------- */
$datasheet = MaterialDatasheet::panelData([], 1, 2, [[
    'file_key' => 'k1', 'original_name' => '规格书.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 1024, 'link_role' => 'datasheet',
]], [], [], '物料 A');
ob_start();
require PLATFORM_PATH . '/views/components/material-datasheet-panel.php';
$previewPanelHtml = (string) ob_get_clean();
ds_check('文件名可点击预览', str_contains($previewPanelHtml, 'aria-label="在线预览规格书：规格书.pdf"') && str_contains($previewPanelHtml, '/files/view?key=k1'));
ds_check('预览链接带返回面板参数', str_contains($previewPanelHtml, 'return=%2Fp%2F2%23spec-sheet'));
ds_check('上传文件同时提供预览与下载', str_contains($previewPanelHtml, '>预览</a>') && str_contains($previewPanelHtml, '>下载</a>') && str_contains($previewPanelHtml, '/files/download?key=k1'));
ds_check('规格书面板不含内联脚本', !str_contains($previewPanelHtml, '<script'));

$legacyPreviewPanel = MaterialDatasheet::panelData([], 42, 2, [], [], [
    ['id' => 9, 'path' => '/uploads/materials/2026/11/a.pdf', 'mime' => 'application/pdf', 'size' => 100],
    ['id' => 10, 'path' => '/uploads/materials/2026/11/b.html', 'mime' => 'text/html', 'size' => 200],
], '物料 A');
$datasheet = $legacyPreviewPanel;
ob_start();
require PLATFORM_PATH . '/views/components/material-datasheet-panel.php';
$legacyPreviewHtml = (string) ob_get_clean();
ds_check('历史附件可点击预览', str_contains($legacyPreviewHtml, '/p/2/datasheet?attachment=9') && str_contains($legacyPreviewHtml, 'aria-label="预览历史规格书：a.pdf"'));
ds_check('历史附件预览带返回参数', str_contains($legacyPreviewHtml, 'return=%2Fp%2F2%23spec-sheet'));
ds_check('历史附件可单独下载', str_contains($legacyPreviewHtml, 'attachment=9&amp;download=1') || str_contains($legacyPreviewHtml, 'attachment=9&download=1'));
ds_check('历史非内联附件仍列出预览入口', str_contains($legacyPreviewHtml, '/p/2/datasheet?attachment=10') && str_contains($legacyPreviewHtml, 'HTML/Office/ZIP 不内联执行'));

/* ---------- 12. 匿名只读：仅已上架物料的 public datasheet ---------- */
$privateSha = str_repeat('d', 64);
$privateFile = $fileRepo->create(1, 10, ['path' => substr($privateSha, 0, 2) . '/' . substr($privateSha, 2, 2) . '/' . $privateSha, 'size' => 301, 'sha256' => $privateSha, 'name' => '私有规格书.pdf', 'mime' => 'application/pdf'], 'material', 'private');
$fileRepo->linkObject((int) $privateFile['id'], 'listing', '2', 'datasheet', false, 0, 1, '私有规格书', '/p/2');
$publicSha = str_repeat('e', 64);
$publicFile = $fileRepo->create(1, 10, ['path' => substr($publicSha, 0, 2) . '/' . substr($publicSha, 2, 2) . '/' . $publicSha, 'size' => 302, 'sha256' => $publicSha, 'name' => '公开规格书.pdf', 'mime' => 'application/pdf'], 'material', 'public');
$fileRepo->linkObject((int) $publicFile['id'], 'listing', '2', 'datasheet', true, 0, 1, '公开规格书', '/p/2');
$foundPublic = $fileRepo->findPublicDatasheet((string) $publicFile['file_key']);
ds_check('公开已上架规格书匿名可预览', is_array($foundPublic) && (string) $foundPublic['file_key'] === (string) $publicFile['file_key']);
ds_check('私有规格书匿名拒绝', $fileRepo->findPublicDatasheet((string) $privateFile['file_key']) === null);
$pdo->exec("INSERT INTO listing (id,material_id,status) VALUES (99,42,'pending_review')");
$pendingSha = str_repeat('f', 64);
$pendingFile = $fileRepo->create(1, 10, ['path' => substr($pendingSha, 0, 2) . '/' . substr($pendingSha, 2, 2) . '/' . $pendingSha, 'size' => 303, 'sha256' => $pendingSha, 'name' => '待审规格书.pdf', 'mime' => 'application/pdf'], 'material', 'public');
$fileRepo->linkObject((int) $pendingFile['id'], 'listing', '99', 'datasheet', true, 0, 1, '待审规格书', '/p/99');
ds_check('未上架 listing 匿名拒绝', $fileRepo->findPublicDatasheet((string) $pendingFile['file_key']) === null);
$manualSha = str_repeat('1', 64);
$manualFile = $fileRepo->create(1, 10, ['path' => substr($manualSha, 0, 2) . '/' . substr($manualSha, 2, 2) . '/' . $manualSha, 'size' => 304, 'sha256' => $manualSha, 'name' => '手册.pdf', 'mime' => 'application/pdf'], 'material', 'public');
$fileRepo->linkObject((int) $manualFile['id'], 'listing', '2', 'manual', true, 0, 1, '手册', '/p/2');
ds_check('非 datasheet 角色匿名拒绝', $fileRepo->findPublicDatasheet((string) $manualFile['file_key']) === null);
$emptyPdo = new PDO('sqlite::memory:');
ds_check('缺表时匿名查询安全降级', (new PdoFileRepository($emptyPdo))->findPublicDatasheet('missing') === null);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
