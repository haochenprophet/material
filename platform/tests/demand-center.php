<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function dc_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}

echo '需求发布中心 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE sc_rfq (id INTEGER PRIMARY KEY AUTOINCREMENT, rfq_no TEXT NOT NULL UNIQUE, requirement_no TEXT NOT NULL DEFAULT '', buyer_id INTEGER NOT NULL DEFAULT 0, title TEXT NOT NULL, currency TEXT NOT NULL DEFAULT 'CNY', status TEXT NOT NULL DEFAULT 'draft', deadline TEXT, invited_count INTEGER NOT NULL DEFAULT 0, quote_count INTEGER NOT NULL DEFAULT 0, dedupe_key TEXT UNIQUE, note TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL, updated_at TEXT NOT NULL, closed_at TEXT, awarded_at TEXT)");
$pdo->exec("CREATE TABLE sc_rfq_line (id INTEGER PRIMARY KEY AUTOINCREMENT, rfq_no TEXT NOT NULL, line_no INTEGER NOT NULL, material_part TEXT NOT NULL, material_name TEXT NOT NULL DEFAULT '', quantity REAL NOT NULL DEFAULT 0, unit TEXT NOT NULL DEFAULT 'pcs', target_price REAL NOT NULL DEFAULT 0, need_date TEXT, note TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL, UNIQUE(rfq_no,line_no))");
$pdo->exec("CREATE TABLE sc_rfq_quote (id INTEGER PRIMARY KEY AUTOINCREMENT, quote_no TEXT NOT NULL UNIQUE, rfq_no TEXT NOT NULL, supplier_id INTEGER NOT NULL DEFAULT 0, supplier_code TEXT NOT NULL, supplier_name TEXT NOT NULL DEFAULT '', currency TEXT NOT NULL DEFAULT 'CNY', status TEXT NOT NULL DEFAULT 'submitted', tax_rate REAL NOT NULL DEFAULT 0, payment_days INTEGER NOT NULL DEFAULT 0, lead_days_max INTEGER NOT NULL DEFAULT 0, subtotal REAL NOT NULL DEFAULT 0, total_amount REAL NOT NULL DEFAULT 0, valid_until TEXT, lines_json TEXT NOT NULL, reasons_json TEXT NOT NULL, valid INTEGER NOT NULL DEFAULT 1, dedupe_key TEXT UNIQUE, submitted_at TEXT NOT NULL, updated_at TEXT NOT NULL)");
$pdo->exec("CREATE TABLE sc_demand_profile (id INTEGER PRIMARY KEY AUTOINCREMENT, rfq_no TEXT NOT NULL UNIQUE, buyer_id INTEGER NOT NULL DEFAULT 0, buyer_name TEXT NOT NULL DEFAULT '', buyer_role TEXT NOT NULL DEFAULT 'buyer', category_key TEXT NOT NULL DEFAULT '', spec_json TEXT NOT NULL, quality_requirements TEXT NOT NULL DEFAULT '', package_price REAL NOT NULL DEFAULT 0, currency TEXT NOT NULL DEFAULT 'CNY', datasheet_file_key TEXT, credit_score INTEGER NOT NULL DEFAULT 0, credit_level TEXT NOT NULL DEFAULT 'C', review_status TEXT NOT NULL DEFAULT 'pending', review_note TEXT NOT NULL DEFAULT '', reviewed_by INTEGER, reviewed_at TEXT, published_at TEXT, close_reason TEXT NOT NULL DEFAULT '', closed_at TEXT, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)");
$pdo->exec("CREATE TABLE sc_demand_claim (id INTEGER PRIMARY KEY AUTOINCREMENT, rfq_no TEXT NOT NULL, supplier_id INTEGER NOT NULL, supplier_name TEXT NOT NULL DEFAULT '', message TEXT NOT NULL DEFAULT '', status TEXT NOT NULL DEFAULT 'active', created_at TEXT NOT NULL, updated_at TEXT NOT NULL, UNIQUE(rfq_no,supplier_id))");
$pdo->exec("CREATE TABLE sc_demand_event (id INTEGER PRIMARY KEY AUTOINCREMENT, rfq_no TEXT NOT NULL, event_type TEXT NOT NULL, actor_id INTEGER NOT NULL DEFAULT 0, actor_role TEXT NOT NULL DEFAULT '', message TEXT NOT NULL DEFAULT '', metadata_json TEXT NOT NULL DEFAULT '{}', created_at TEXT NOT NULL)");
$pdo->exec("CREATE TABLE sc_trade_credit_account (id INTEGER PRIMARY KEY AUTOINCREMENT, account_no TEXT NOT NULL UNIQUE, buyer_id INTEGER NOT NULL DEFAULT 0, score INTEGER NOT NULL DEFAULT 600, status TEXT NOT NULL DEFAULT 'active', risk_level TEXT NOT NULL DEFAULT 'low')");
$pdo->exec("INSERT INTO sc_trade_credit_account (account_no,buyer_id,score,status,risk_level) VALUES ('CR-7',7,500,'active','medium')");

$repo = new PdoDemandCenterRepository($pdo);
$service = new DemandCenterService($repo);
$input = [
    'title' => '2026Q4 连接器集中采购',
    'category_key' => 'connector',
    'spec' => 'TE 170364-1，4Pin，工作温度 -40~105°C',
    'quality_requirements' => '原厂或授权渠道，提供 COC、批次追溯与 8D。',
    'package_price' => 128000,
    'deadline' => date('Y-m-d', time() + 86400 * 10),
    'lines' => [
        ['material_part' => 'TE 170364-1', 'material_name' => '4Pin 连接器', 'quantity' => 20000, 'unit' => 'pcs', 'target_price' => 1.85],
        ['material_part' => 'GRM188R71C104KA01D', 'material_name' => '0402 电容', 'quantity' => 50000, 'unit' => 'pcs', 'target_price' => 0.012],
    ],
];
$viewer = ['id' => 7, 'account' => 'buyer@demand', 'name' => '采购张工', 'role' => 'buyer'];
$created = $service->publish($input, $viewer);
dc_check('发布需求生成 RFQ 与扩展档', $created['created'] === true && str_starts_with((string) $created['rfq_no'], 'RFQ-') && $created['profile']['review_status'] === 'pending');
dc_check('提交 Trace 落库', count($repo->events((string) $created['rfq_no'])) === 1 && $repo->events((string) $created['rfq_no'])[0]['event_type'] === 'submitted');

$again = $service->publish($input, $viewer);
dc_check('重复发布幂等', $again['duplicate'] === true && $again['rfq_no'] === $created['rfq_no'] && count($repo->listMine(7)) === 1);
$guestBlocked = false;
try { $service->publish($input, ['id' => 0, 'name' => '访客', 'role' => 'buyer']); } catch (RuntimeException) { $guestBlocked = true; }
dc_check('未登录身份拒绝发布', $guestBlocked);

$publicBefore = $repo->listPublic(['status' => 'open']);
dc_check('未审核需求不进入广场', $publicBefore === []);

$lowCreditBlocked = false;
try {
    $service->review((string) $created['rfq_no'], 'approved', '低信用尝试', ['id' => 1, 'role' => 'admin']);
} catch (RuntimeException) { $lowCreditBlocked = true; }
dc_check('信用分不足拒绝公开', $lowCreditBlocked);

$pdo->exec("UPDATE sc_trade_credit_account SET score=720, risk_level='low' WHERE buyer_id=7");
$reviewed = $service->review((string) $created['rfq_no'], 'approved', '信用与规格通过', ['id' => 1, 'name' => '平台运营', 'role' => 'admin']);
dc_check('信用达标审核通过并公开', $reviewed['review_status'] === 'approved' && $reviewed['credit']['score'] === 720);
$publicAfter = $repo->listPublic(['status' => 'open']);
dc_check('需求广场可见', count($publicAfter) === 1 && $publicAfter[0]['rfq']['rfq_no'] === $created['rfq_no']);

$claim = $service->claim((string) $created['rfq_no'], '可稳定供货', ['id' => 9, 'name' => '华强北供应链', 'role' => 'seller']);
$claimAgain = $service->claim((string) $created['rfq_no'], '重复承接', ['id' => 9, 'name' => '华强北供应链', 'role' => 'seller']);
dc_check('供应商承接与幂等', $claim['created'] === true && $claimAgain['duplicate'] === true && count($repo->claims((string) $created['rfq_no'])) === 1);

$quoted = $service->quote((string) $created['rfq_no'], [
    'supplier_code' => 'SUP-HQ',
    'supplier_name' => '华强北供应链',
    'tax_rate' => '13',
    'payment_days' => '30',
    'lead_days' => '7',
    'price_1' => '1.80',
    'price_2' => '0.0115',
], ['id' => 9, 'name' => '华强北供应链', 'role' => 'seller']);
$detail = $repo->findDemand((string) $created['rfq_no']);
dc_check('供应商报价落库', count($detail['quotes'] ?? []) === 1 && (float) $detail['quotes'][0]['total_amount'] > 0);
dc_check('报价写入 Trace', in_array('quoted', array_column($detail['events'], 'event_type'), true));
$repo->recordAward((string) $created['rfq_no'], ['mode' => 'auto', 'awarded' => true, 'totals' => ['total' => 36000]], 7);
$repo->recordOrders((string) $created['rfq_no'], [['order_no' => 'SO-DEMAND-1']], 7);
$afterAward = $repo->events((string) $created['rfq_no']);
dc_check('授标与订单写入 Trace', in_array('awarded', array_column($afterAward, 'event_type'), true) && in_array('ordered', array_column($afterAward, 'event_type'), true));

$page = $service->pageData(['id' => 1, 'name' => '平台运营', 'role' => 'admin'], ['tab' => 'review']);
dc_check('平台审核页模型', ($page['can_review'] ?? false) === true && array_key_exists('detail', $page));

$service->close((string) $created['rfq_no'], '项目计划调整', $viewer);
$closed = $repo->findDemand((string) $created['rfq_no']);
dc_check('发布方关闭需求', $closed['rfq']['status'] === 'closed' && $closed['profile']['close_reason'] === '项目计划调整');
dc_check('关闭写入 Trace', in_array('closed', array_column($closed['events'], 'event_type'), true));

$badClose = false;
try { $service->close((string) $created['rfq_no'], '别人关闭', ['id' => 8, 'role' => 'buyer']); } catch (RuntimeException) { $badClose = true; }
dc_check('非发布方关闭拒绝', $badClose);

$spamBlocked = false;
$spamInput = $input;
$spamInput['title'] = '急采购加微信 13800138000 刷单返利';
try {
    $spam = $service->publish($spamInput, $viewer);
    $service->review((string) $spam['rfq_no'], 'approved', 'spam', ['id' => 1, 'role' => 'admin']);
} catch (RuntimeException) { $spamBlocked = true; }
dc_check('广告/联系方式风险拒绝公开', $spamBlocked);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
