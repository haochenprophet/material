<?php
declare(strict_types=1);
$ocr = (new DemandOcrService())->status();
echo CuiBreadcrumb::render([['label' => '需求中心', 'href' => '/demands'], ['label' => '导入指南']]);
echo CuiPageHeader::render([
    'title' => '需求文档导入指南',
    'subtitle' => '支持 CSV / XLSX / DOCX / PDF 文本层 / TXT；先预览校验，再生成草稿或批量发布。',
    'actions' => [CuiButton::render(['label' => '下载 XLSX 模板', 'icon' => 'download', 'href' => '/demands/import/template']), CuiButton::render(['label' => '下载 CSV 模板', 'icon' => 'download', 'href' => '/demands/import/template?format=csv']), CuiButton::render(['label' => '返回需求中心', 'icon' => 'back', 'href' => '/demands'])],
]);
echo '<section class="service-panel"><div class="section-head"><h2>支持格式与限制</h2><span>上传前先看</span></div><div class="table-wrap">';
echo CuiTable::render(['项目', '说明'], [
    ['CSV / TXT', 'UTF-8 / UTF-8 BOM / GBK 兼容；逗号、制表符、分号自动识别'],
    ['Excel', 'XLSX 单 sheet；第一行表头；日期单元格自动转日期'],
    ['Word', 'DOCX 文本层；表格优先，正文兜底'],
    ['PDF', '仅文本层；扫描件需先 OCR 或转 Word/Excel'],
    ['单次行数', '最多 2000 行；超过请拆分文件'],
    ['单文件大小', '建议 ≤ 8MB；大文件用“后台导入”队列'],
]);
echo '</div></section>';
echo '<section class="service-panel"><div class="section-head"><h2>列名与别名</h2><span>中英文均可</span></div><div class="table-wrap">';
echo CuiTable::render(['字段', '必填', '常见别名'], [
    ['需求标题 / title', '是', 'title / requirement title / 需求标题 / 标题 / 需求名称 / 项目名称'],
    ['料号 / material_part', '是', '料号 / 物料编码 / 型号 / MPN / part number / part no. / PN'],
    ['数量 / quantity', '是', '数量 / qty / order qty / 需求数量 / 采购数量'],
    ['目标单价 / target_price', '否', '目标单价 / 单价 / price / target price / unit price'],
    ['交期 / need_date', '否', '交期 / 到货日期 / 需求日期 / delivery date / required date'],
    ['品牌 / brand', '否', '品牌 / 厂家 / manufacturer / mfr'],
    ['封装 / package_type', '否', '封装 / package / footprint / case'],
    ['参数 / params_text', '否', '参数 / specification / parameters / attributes'],
    ['技术规格 / spec', '否', '技术规格 / spec / specification'],
    ['品质要求 / quality', '否', '品质要求 / quality requirement'],
    ['备注 / note', '否', '备注 / remark / notes / comment'],
]);
echo '</div></section>';
echo '<section class="service-panel"><div class="section-head"><h2>扫描件 OCR</h2><span>' . (!empty($ocr['enabled']) ? '已配置' : '未配置') . '</span></div>';
echo '<p class="hint">' . CuiHtml::e((string) ($ocr['message'] ?? '')) . '</p>';
echo '<p class="hint">配置：<code>DEMAND_OCR_CMD</code>（JSON 命令数组，支持 <code>{image}</code> 占位）、<code>DEMAND_PDFTOPPM_BIN</code>、<code>DEMAND_OCR_LANG</code>。</p>';
echo '<p class="hint">示例：<code>DEMAND_OCR_CMD=["tesseract","{image}","stdout","-l","chi_sim+eng"]</code>。</p>';
echo '</section>';
echo '<section class="service-panel"><div class="section-head"><h2>推荐流程</h2><span>四步</span></div><ol>'
    . '<li>选择文件 → 预览导入（可选列映射）。</li>'
    . '<li>检查错误行、合并行、金额合计。</li>'
    . '<li>直接导入或“后台导入”入队。</li>'
    . '<li>草稿批次可批量提交审核；导入记录可回滚。</li>'
    . '</ol></section>';
echo '<section class="service-panel"><div class="section-head"><h2>常见错误</h2><span>错误行会带行号返回</span></div><div class="table-wrap">';
echo CuiTable::render(['错误', '处理'], [
    ['第 N 行数量必须大于 0', '补数量或删除该行'],
    ['第 N 行料号为空', '补料号；标题行不能当作物料行'],
    ['第 N 行目标单价非法', '改数字或留空'],
    ['未识别到有效表头', '下载模板；或使用手工列映射'],
    ['单次最多导入 2000 行', '拆分为多个文件'],
]);
echo '</div></section>';
