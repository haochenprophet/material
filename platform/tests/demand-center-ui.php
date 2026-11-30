<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass = 0;
$fail = 0;
function dcu_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}
echo '需求中心页面 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$viewer = ['id' => 1, 'account' => 'admin@demo', 'name' => '平台运营', 'role' => 'admin'];
$model = DemandCenterService::demoPageData($viewer);
$model['can_publish'] = true;
$model['can_review'] = true;
$model['tabs'][] = ['key' => 'review', 'label' => '平台审核', 'count' => 1, 'href' => '/demands?tab=review', 'active' => false];
ob_start();
require PLATFORM_PATH . '/views/pages/demand-center.php';
$html = (string) ob_get_clean();
dcu_check('页面标题与发布入口', str_contains($html, '需求中心 · 发布与承接') && str_contains($html, '发布采购需求'));
dcu_check('发布表单简洁结构', str_contains($html, 'class="publish-form"') && str_contains($html, 'publish-line-head') && str_contains($html, 'publish-more-lines') && str_contains($html, 'publish-advanced'));
dcu_check('发布表单字段完整', str_contains($html, 'name="title"') && str_contains($html, 'name="category_key"') && str_contains($html, 'name="deadline"') && str_contains($html, 'name="spec"') && str_contains($html, 'name="quality_requirements"') && str_contains($html, 'name="material_part[]"') && str_contains($html, 'name="material_name[]"') && str_contains($html, 'name="quantity[]"') && str_contains($html, 'name="unit[]"') && str_contains($html, 'name="target_price[]"') && str_contains($html, 'name="need_date[]"') && str_contains($html, 'name="line_note[]"') && str_contains($html, 'name="package_price"') && str_contains($html, 'name="currency"') && str_contains($html, 'name="datasheet_file_key"') && str_contains($html, 'name="note"'));
dcu_check('AI 折叠入口与快捷跳转', str_contains($html, 'ai-collapse') && str_contains($html, '用 AI / 文档快速填充'));
dcu_check('需求 tabs 语义容器', str_contains($html, '<nav class="demand-tabs" aria-label="需求视图">'));
echo 'DBGCHUNK=' . (str_contains($html, '大文件分片上传') ? '1' : '0') . ' LEN=' . strlen($html) . PHP_EOL;
dcu_check('批量导入与金额合计', str_contains($html, '上传需求文档批量生成') && str_contains($html, 'DOCX') && str_contains($html, 'PDF') && str_contains($html, '预览导入') && str_contains($html, '物料目标合计') && str_contains($html, 'name="draft"') && str_contains($html, '后台导入') && str_contains($html, '导入指南') && str_contains($html, '大文件分片上传'));
dcu_check('AI 需求解析入口', str_contains($html, 'AI 需求解析') && str_contains($html, '填写或上传') && str_contains($html, '确认发布'));
dcu_check('AI 需求解析业务流指向', str_contains($html, '平台审核') && str_contains($html, '供应商承接报价') && str_contains($html, '草稿确认前不会创建需求'));
dcu_check('AI 需求解析支持附加上传文档', str_contains($html, 'name="ai_file"') && str_contains($html, 'enctype="multipart/form-data"') && str_contains($html, 'ai-file-pick') && str_contains($html, '≤2000 行') && str_contains($html, '下载标准 XLSX 模板') && str_contains($html, 'data-ai-drop'));
$_SESSION['demand_ai_parse'] = [
    'title' => '连接器补货', 'category_key' => 'connector', 'deadline' => '2026-12-15',
    'lines' => [
        ['material_part' => 'TE 170364-1', 'material_name' => '连接器', 'quantity' => 5000, 'unit' => 'pcs', 'target_price' => 1.75, 'group_title' => '连接器补货'],
        ['material_part' => 'STM32F103C8T6', 'material_name' => 'MCU', 'quantity' => 120, 'unit' => 'pcs', 'target_price' => 9.8, 'group_title' => 'MCU 补货'],
    ],
    'groups' => 2, 'rows' => 2, 'merged' => 0, 'errors' => [], 'warnings' => [],
    'confidence' => 100, 'mode' => 'document', 'provider_label' => '文档规则解析', 'source' => 'document', 'filename' => '需求清单.xlsx',
];
ob_start();
require PLATFORM_PATH . '/views/pages/demand-center.php';
$htmlAiDoc = (string) ob_get_clean();
unset($_SESSION['demand_ai_parse']);
dcu_check('AI 文档草稿预览与批量发布入口', str_contains($htmlAiDoc, '需求清单.xlsx') && str_contains($htmlAiDoc, '2 条需求 / 2 行物料') && str_contains($htmlAiDoc, '批量发布 2 条需求') && str_contains($htmlAiDoc, '/demands/ai/publish-batch') && str_contains($htmlAiDoc, 'MCU 补货'));
dcu_check('AI 文档草稿状态与产出摘要', str_contains($htmlAiDoc, 'ai-draft-badge') && str_contains($htmlAiDoc, '草稿') && str_contains($htmlAiDoc, '置信度') && str_contains($htmlAiDoc, '物料行') && str_contains($htmlAiDoc, '待修正'));
dcu_check('AI 文档草稿不再显示单条发布入口', !str_contains($htmlAiDoc, '/demands/ai/publish"'));
dcu_check('需求列表与详情', str_contains($html, '需求列表') && str_contains($html, '技术规格与核心要素') && str_contains($html, '导出物料行 CSV'));
dcu_check('供应商承接与报价表单', str_contains($html, '承接需求') && str_contains($html, '提交报价'));
dcu_check('平台审核表单', str_contains($html, '平台审核') && str_contains($html, '人工放行'));
dcu_check('需求 Trace 列表', str_contains($html, '需求 Trace') && str_contains($html, 'review_approved'));
dcu_check('无内联脚本', !str_contains($html, '<script>'));
$model['recommendations'] = [['supplier_name' => '华强北供应链', 'reason' => '在售料号匹配：TE 170364-1', 'rating' => 4.8, 'lead_days' => 3]];
$model['reminders'] = [['rfq_no' => 'RFQ-DEMO-0001', 'title' => '演示即将截止需求', 'days_left' => 2]];
$model['detail']['rfq']['status'] = 'closed';
$model['detail']['profile']['buyer_id'] = 1;
$model['detail']['deposits'] = [['supplier_id' => 9, 'amount' => 6400, 'status' => 'pending', 'note' => '待确认', 'created_at' => date('Y-m-d H:i:s')]];
$model['detail']['feedback'] = [['actor_role' => 'buyer', 'rating' => 5, 'comment' => '履约顺利', 'created_at' => date('Y-m-d H:i:s')]];
ob_start();
require PLATFORM_PATH . '/views/pages/demand-center.php';
$html2 = (string) ob_get_clean();
dcu_check('推荐供应商与到期提醒', str_contains($html2, '推荐供应商') && str_contains($html2, '即将截止'));
dcu_check('保证金确认与复盘评分', str_contains($html2, '承接保证金') && str_contains($html2, '确认保证金') && str_contains($html2, '关闭后复盘'));
$_SESSION['demand_import_preview'] = ['rows' => 2, 'merged' => 1, 'errors' => ['第 2 行数量必须大于 0'], 'groups' => [['title' => '预览需求', 'category_key' => 'connector', 'spec' => '文档导入：待补充技术规格', 'quality_requirements' => '文档导入：待补充品质要求', 'lines' => [['material_part' => 'PART-PREVIEW', 'brand' => 'TE', 'package_type' => 'DIP', 'quantity' => 10, 'target_price' => 1.5, 'need_date' => '2026-12-20']]]]];
ob_start();
require PLATFORM_PATH . '/views/pages/demand-center.php';
$html3 = (string) ob_get_clean();
unset($_SESSION['demand_import_preview']);
dcu_check('导入预览物料样例与错误行', str_contains($html3, '物料行样例（前 20 行）') && str_contains($html3, 'PART-PREVIEW') && str_contains($html3, '合并 1 行') && str_contains($html3, '第 2 行数量必须大于 0') && str_contains($html3, '待补规格/品质') && str_contains($html3, '下载全部错误行 CSV'));
$model['detail']['lines'] = [];
for ($i = 1; $i <= 150; $i++) { $model['detail']['lines'][] = ['material_part' => 'BULK-' . $i, 'material_name' => '批量物料', 'brand' => 'TE', 'package_type' => '0603', 'params_text' => '10K', 'quantity' => 1, 'unit' => 'pcs', 'target_price' => 1.0, 'need_date' => '2026-12-20', 'note' => '']; }
$_GET['line_page'] = 2;
ob_start();
require PLATFORM_PATH . '/views/pages/demand-center.php';
$html4 = (string) ob_get_clean();
unset($_GET['line_page']);
dcu_check('500+ 行需求详情分页', str_contains($html4, '物料行 101–150 / 150') && str_contains($html4, '上一页') && str_contains($html4, 'BULK-150'));
$batchLines = [];
for ($i = 1; $i <= 150; $i++) { $batchLines[] = ['line_no' => $i, 'material_part' => 'BATCH-' . $i, 'material_name' => '批次物料', 'quantity' => 1, 'unit' => 'pcs', 'target_price' => 1, 'need_date' => '2026-12-20']; }
$model['import_batch'] = ['batch' => ['id' => 99], 'items' => [['rfq_no' => 'RFQ-BATCH', 'title' => '批次需求', 'category_key' => '', 'review_status' => 'draft', 'rfq_status' => 'draft', 'deadline' => '', 'lines' => $batchLines]]];
$_GET['line_page'] = 2;
ob_start();
require PLATFORM_PATH . '/views/pages/demand-center.php';
$htmlBatch = (string) ob_get_clean();
unset($_GET['line_page'], $model['import_batch']);
dcu_check('导入批次物料行分页', str_contains($htmlBatch, '物料行 101–150 / 150') && str_contains($htmlBatch, 'BATCH-150') && str_contains($htmlBatch, '批量提交 1 条草稿审核'));
$_SESSION['demand_import_preview'] = ['rows' => 1, 'merged' => 0, 'errors' => ['表头必须包含“需求标题/标题”和“料号/material_part”，或使用列映射'], 'headers' => ['名称A', '编码B', '数量C'], 'mapping' => [], 'groups' => []];
ob_start();
require PLATFORM_PATH . '/views/pages/demand-center.php';
$html5 = (string) ob_get_clean();
unset($_SESSION['demand_import_preview']);
dcu_check('未知表头列映射表单', str_contains($html5, '未自动识别表头') && str_contains($html5, 'mapping[title]') && str_contains($html5, 'mapping[material_part]') && str_contains($html5, '应用列映射并预览'));
$model = [
    'notifications' => [['id' => 1, 'title' => '需求审核通过', 'message' => '已公开到需求广场', 'link' => '/demands?rfq_no=RFQ-DEMO-0001', 'status' => 'unread', 'notice_type' => 'review_approved', 'created_at' => date('Y-m-d H:i:s')]],
    'unread' => 1,
    'viewer' => $viewer,
];
ob_start();
require PLATFORM_PATH . '/views/pages/demand-notifications.php';
$html3 = (string) ob_get_clean();
dcu_check('通知中心页面', str_contains($html3, '需求通知') && str_contains($html3, '全部标为已读') && str_contains($html3, '需求审核通过') && str_contains($html3, '通知外发偏好'));
$model = [
    'summary' => ['count' => 1, 'demand_amount' => 37600, 'package_amount' => 128000, 'contract_amount' => 35000, 'order_amount' => 35000, 'deposit_confirmed' => 6400],
    'items' => [['rfq_no' => 'RFQ-DEMO-0001', 'status' => 'ordered', 'demand_amount' => 37600, 'package_amount' => 128000, 'contract_no' => 'CT-DEMO', 'contract_amount' => 35000, 'order_count' => 1, 'order_amount' => 35000, 'deposit_confirmed' => 6400, 'last_synced_at' => date('Y-m-d H:i:s')]],
    'matches' => [['rfq_no' => 'RFQ-DEMO-0001', 'contract_no' => 'CT-DEMO', 'contract_amount' => 35000, 'order_count' => 1, 'order_amount' => 35000, 'payment_amount' => 35000, 'status' => 'matched', 'findings' => []]],
    'bills' => [['bill_no' => 'BILL-DEMO-1', 'rfq_no' => 'RFQ-DEMO-0001', 'order_no' => 'SO-DEMO', 'amount' => 35000, 'paid_amount' => 35000, 'status' => 'paid', 'invoice_no' => 'INV-1']],
    'invoices' => [['invoice_no' => 'INV-1', 'bill_no' => 'BILL-DEMO-1', 'invoice_type' => 'blue', 'amount' => 35000, 'status' => 'issued', 'original_invoice_no' => '']],
    'allocations' => [['payment_no' => 'PAY-1', 'bill_no' => 'BILL-DEMO-1', 'order_no' => 'SO-DEMO', 'amount' => 35000, 'status' => 'allocated']],
    'trial_balance' => ['items' => [['code' => '1001', 'name' => '支付机构备付金', 'type' => 'asset', 'debit' => 35000, 'credit' => 0, 'balance' => 35000]], 'debit' => 35000, 'credit' => 35000, 'balanced' => true],
    'gl_reconcile' => ['receivable_diff' => 0, 'payable_diff' => 0, 'clean' => true],
    'credit_control' => ['credit_limit' => 100000, 'outstanding' => 35000, 'overdue' => 0, 'available' => 65000, 'blocked' => false, 'buyer_id' => 7],
    'bad_debt' => ['provision' => 350],
    'bad_debt_records' => [['id' => 1, 'period' => '2026-11', 'buyer_id' => 7, 'amount' => 350, 'status' => 'posted', 'entry_no' => 'LV-1']],
    'bank_statements' => [['bank_ref' => 'BANK-1', 'direction' => 'in', 'amount' => 35000, 'status' => 'matched', 'matched_payment_no' => 'PAY-1', 'note' => '']],
    'bank_exceptions' => [['id' => 1, 'bank_ref' => 'BANK-2', 'status' => 'open', 'assigned_to' => 0, 'age_hours' => 30, 'sla' => 'overdue', 'note' => '未匹配', 'resolution' => '']],
    'bank_exception_summary' => ['open' => 1, 'assigned' => 0, 'stale' => 1, 'total' => 1],
    'automation_runs' => [['run_no' => 'AUTO-1', 'trigger_type' => 'ui', 'status' => 'success', 'duration_ms' => 12, 'error_message' => '']],
    'automation_monitor' => ['total' => 1, 'success' => 1, 'failed' => 0, 'skipped' => 0, 'avg_duration_ms' => 12, 'failure_streak' => 2, 'last' => ['run_no' => 'AUTO-1']],
    'channel_recon' => ['gateway_paid' => 1, 'trade_captured' => 1, 'findings' => [], 'clean' => true],
    'collection_tasks' => [['id' => 1, 'bill_no' => 'BILL-DEMO-1', 'overdue_days' => 35, 'outstanding' => 35000, 'level' => 2, 'status' => 'open', 'assignee_id' => 0, 'promise_date' => null]],
    'invoice_pending' => [['bill_no' => 'BILL-DEMO-2', 'rfq_no' => 'RFQ-DEMO-0001', 'amount' => 1000, 'invoice_title' => '', 'invoice_tax_no' => '']],
    'settlements' => [['id' => 1, 'settlement_no' => 'STL-DEMO-1', 'bill_no' => 'BILL-DEMO-1', 'gross_amount' => 35000, 'commission' => 1750, 'net_amount' => 33250, 'status' => 'draft']],
    'payment_providers' => ['alipay' => '支付宝（模拟）', 'wechat' => '微信支付（模拟）', 'unionpay' => '银联全渠道（模拟）'],
    'cashflow' => ['overdue' => 1000, 'due_7' => 2000, 'due_30' => 3000, 'ar_outstanding' => 6000, 'ap_outstanding' => 500, 'pending_payout' => 400, 'pending_invoice' => 1, 'forecast_7' => 1600, 'forecast_30' => 4100],
    'gateway_orders' => [['provider' => 'alipay', 'out_trade_no' => 'GW-1', 'bill_no' => 'BILL-DEMO-1', 'amount' => 35000, 'status' => 'paid', 'trade_no' => 'MOCK-ALI-1']],
    'mock_payment' => ['provider' => 'alipay', 'out_trade_no' => 'GW-1', 'amount' => 35000, 'status' => 'created'],
    'viewer' => $viewer,
];
ob_start();
require PLATFORM_PATH . '/views/pages/demand-finance.php';
$html4 = (string) ob_get_clean();
dcu_check('需求财务桥页面', str_contains($html4, '需求财务视图') && str_contains($html4, '需求财务桥') && str_contains($html4, '同步需求财务'));
dcu_check('账单发票与多单匹配', str_contains($html4, '账单 / 发票') && str_contains($html4, '多单匹配') && str_contains($html4, '登记发票'));
dcu_check('发票生命周期与总账结账', str_contains($html4, '发票生命周期') && str_contains($html4, '支付核销') && str_contains($html4, '总账试算 / 结账'));
dcu_check('信用控制与自动对账', str_contains($html4, '信用控制 / 坏账准备') && str_contains($html4, '银行流水对账') && str_contains($html4, '运行自动对账/信用扫描') && str_contains($html4, '差异池') && str_contains($html4, '自动化运行记录'));
dcu_check('差异池 SLA', str_contains($html4, '超时 1') && str_contains($html4, 'overdue'));
dcu_check('差异池批量分派', str_contains($html4, '未分派差异全部转给我'));
dcu_check('现金流账龄展望', str_contains($html4, '现金流 / 账龄展望') && str_contains($html4, '30 天净现金流'));
dcu_check('自动化运行监控', str_contains($html4, '平均耗时') && str_contains($html4, '次跳过') && str_contains($html4, '2 连败'));
dcu_check('渠道对账', str_contains($html4, '渠道对账') && str_contains($html4, '网关支付 ↔ 交易支付单'));
dcu_check('逾期催收任务', str_contains($html4, '逾期催收任务') && str_contains($html4, '扫描逾期并催收'));
dcu_check('自动开票合规保护', str_contains($html4, '待开票账单') && str_contains($html4, '自动开票（仅资料齐备）'));
dcu_check('需求结算放款', str_contains($html4, '需求结算 / 放款') && str_contains($html4, '复核通过'));
dcu_check('模拟支付收银台', str_contains($html4, '模拟收银台') && str_contains($html4, '支付网关交易') && str_contains($html4, '支付宝（模拟）'));
$model = [
    'summary' => ['demand_count' => 3, 'approved' => 2, 'pending' => 1, 'open' => 2, 'closed' => 1, 'estimated_total' => 80000, 'package_total' => 200000, 'quote_count' => 4, 'claim_count' => 2, 'contract_count' => 1, 'contract_amount' => 35000, 'order_count' => 1, 'order_amount' => 35000, 'conversion_rate' => 50],
    'categories' => [['category_key' => 'connector', 'demand_count' => 3, 'approved' => 2, 'estimated_total' => 80000]],
    'recent' => [['rfq_no' => 'RFQ-DEMO-0001', 'title' => '演示需求', 'buyer_name' => '演示买家', 'review_status' => 'approved', 'status' => 'open', 'estimated_total' => 80000, 'created_at' => date('Y-m-d H:i:s')]],
    'series' => [['date' => date('Y-m-d'), 'count' => 3, 'amount' => 80000]],
    'funnel' => ['published' => 3, 'approved' => 2, 'claimed' => 2, 'quoted' => 2, 'contracted' => 1, 'ordered' => 1],
    'matching' => ['exposure' => 10, 'click' => 2, 'claim' => 3, 'quote' => 2, 'award' => 1, 'claim_rate' => 30, 'quote_rate' => 20, 'award_rate' => 10, 'active_variant' => 'B', 'experiment' => ['variants' => ['A' => ['exposure' => 10, 'claim_rate' => 10, 'quote_rate' => 5, 'award_rate' => 2], 'B' => ['exposure' => 10, 'claim_rate' => 30, 'quote_rate' => 20, 'award_rate' => 10]]]],
    'viewer' => $viewer,
];
ob_start();
require PLATFORM_PATH . '/views/pages/demand-dashboard.php';
$html5 = (string) ob_get_clean();
dcu_check('需求经营驾驶舱页面', str_contains($html5, '需求经营驾驶舱') && str_contains($html5, '品类需求') && str_contains($html5, '需求→合同转化') && str_contains($html5, '导出 CSV'));
dcu_check('驾驶舱漏斗与趋势', str_contains($html5, '需求转化漏斗') && str_contains($html5, '每日需求趋势') && str_contains($html5, '匹配反馈') && str_contains($html5, 'A/B 实验'));

$anonModel = $model;
$anonModel['can_publish'] = false;
ob_start();
require PLATFORM_PATH . '/views/pages/demand-center.php';
$anonHtml = (string) ob_get_clean();
dcu_check('未登录发布入口简洁降级', str_contains($anonHtml, 'demand-login-cta') && str_contains($anonHtml, '登录后发布') && str_contains($anonHtml, 'id="demand-publish"') && substr_count($anonHtml, 'id="demand-publish"') === 1);
echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
