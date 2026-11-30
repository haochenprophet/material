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
$pdo->exec("CREATE TABLE sc_rfq_line (id INTEGER PRIMARY KEY AUTOINCREMENT, rfq_no TEXT NOT NULL, line_no INTEGER NOT NULL, material_part TEXT NOT NULL, material_name TEXT NOT NULL DEFAULT '', brand TEXT NOT NULL DEFAULT '', package_type TEXT NOT NULL DEFAULT '', params_text TEXT NOT NULL DEFAULT '', quantity REAL NOT NULL DEFAULT 0, unit TEXT NOT NULL DEFAULT 'pcs', target_price REAL NOT NULL DEFAULT 0, need_date TEXT, note TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL, UNIQUE(rfq_no,line_no))");
$pdo->exec("CREATE TABLE sc_rfq_quote (id INTEGER PRIMARY KEY AUTOINCREMENT, quote_no TEXT NOT NULL UNIQUE, rfq_no TEXT NOT NULL, supplier_id INTEGER NOT NULL DEFAULT 0, supplier_code TEXT NOT NULL, supplier_name TEXT NOT NULL DEFAULT '', currency TEXT NOT NULL DEFAULT 'CNY', status TEXT NOT NULL DEFAULT 'submitted', tax_rate REAL NOT NULL DEFAULT 0, payment_days INTEGER NOT NULL DEFAULT 0, lead_days_max INTEGER NOT NULL DEFAULT 0, subtotal REAL NOT NULL DEFAULT 0, total_amount REAL NOT NULL DEFAULT 0, valid_until TEXT, lines_json TEXT NOT NULL, reasons_json TEXT NOT NULL, valid INTEGER NOT NULL DEFAULT 1, dedupe_key TEXT UNIQUE, submitted_at TEXT NOT NULL, updated_at TEXT NOT NULL)");
$pdo->exec("CREATE TABLE sc_demand_profile (id INTEGER PRIMARY KEY AUTOINCREMENT, rfq_no TEXT NOT NULL UNIQUE, buyer_id INTEGER NOT NULL DEFAULT 0, buyer_name TEXT NOT NULL DEFAULT '', buyer_role TEXT NOT NULL DEFAULT 'buyer', category_key TEXT NOT NULL DEFAULT '', spec_json TEXT NOT NULL, quality_requirements TEXT NOT NULL DEFAULT '', package_price REAL NOT NULL DEFAULT 0, estimated_total REAL NOT NULL DEFAULT 0, currency TEXT NOT NULL DEFAULT 'CNY', datasheet_file_key TEXT, credit_score INTEGER NOT NULL DEFAULT 0, credit_level TEXT NOT NULL DEFAULT 'C', review_status TEXT NOT NULL DEFAULT 'pending', review_note TEXT NOT NULL DEFAULT '', reviewed_by INTEGER, reviewed_at TEXT, published_at TEXT, close_reason TEXT NOT NULL DEFAULT '', closed_at TEXT, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)");
$pdo->exec("CREATE TABLE sc_demand_claim (id INTEGER PRIMARY KEY AUTOINCREMENT, rfq_no TEXT NOT NULL, supplier_id INTEGER NOT NULL, supplier_name TEXT NOT NULL DEFAULT '', message TEXT NOT NULL DEFAULT '', status TEXT NOT NULL DEFAULT 'active', created_at TEXT NOT NULL, updated_at TEXT NOT NULL, UNIQUE(rfq_no,supplier_id))");
$pdo->exec("CREATE TABLE sc_demand_event (id INTEGER PRIMARY KEY AUTOINCREMENT, rfq_no TEXT NOT NULL, event_type TEXT NOT NULL, actor_id INTEGER NOT NULL DEFAULT 0, actor_role TEXT NOT NULL DEFAULT '', message TEXT NOT NULL DEFAULT '', metadata_json TEXT NOT NULL DEFAULT '{}', created_at TEXT NOT NULL)");
$pdo->exec("CREATE TABLE sc_demand_quote_attachment (id INTEGER PRIMARY KEY AUTOINCREMENT, quote_no TEXT NOT NULL, rfq_no TEXT NOT NULL, file_key TEXT NOT NULL, label TEXT NOT NULL DEFAULT '', kind TEXT NOT NULL DEFAULT 'datasheet', created_at TEXT NOT NULL, UNIQUE(quote_no,file_key))");
$pdo->exec("CREATE TABLE sc_demand_feedback (id INTEGER PRIMARY KEY AUTOINCREMENT, rfq_no TEXT NOT NULL, actor_id INTEGER NOT NULL DEFAULT 0, actor_role TEXT NOT NULL DEFAULT '', rating INTEGER NOT NULL DEFAULT 0, comment TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL, UNIQUE(rfq_no,actor_id))");
$pdo->exec("CREATE TABLE sc_demand_deposit (id INTEGER PRIMARY KEY AUTOINCREMENT, rfq_no TEXT NOT NULL, supplier_id INTEGER NOT NULL DEFAULT 0, amount REAL NOT NULL DEFAULT 0, status TEXT NOT NULL DEFAULT 'pending', note TEXT NOT NULL DEFAULT '', confirmed_by INTEGER, confirmed_at TEXT, created_at TEXT NOT NULL, updated_at TEXT NOT NULL, UNIQUE(rfq_no,supplier_id))");
$pdo->exec("CREATE TABLE sc_demand_deposit_payment (id INTEGER PRIMARY KEY AUTOINCREMENT, deposit_id INTEGER NOT NULL DEFAULT 0, rfq_no TEXT NOT NULL, supplier_id INTEGER NOT NULL DEFAULT 0, payment_no TEXT NOT NULL DEFAULT '', amount REAL NOT NULL DEFAULT 0, status TEXT NOT NULL DEFAULT 'created', refunded_amount REAL NOT NULL DEFAULT 0, note TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL, paid_at TEXT, refunded_at TEXT, updated_at TEXT NOT NULL, UNIQUE(rfq_no,supplier_id))");
$pdo->exec("CREATE TABLE sc_trade_payment (id INTEGER PRIMARY KEY AUTOINCREMENT, payment_no TEXT NOT NULL UNIQUE, order_no TEXT NOT NULL DEFAULT '', buyer_id INTEGER NOT NULL DEFAULT 0, channel TEXT NOT NULL DEFAULT 'sandbox', amount REAL NOT NULL DEFAULT 0, currency TEXT NOT NULL DEFAULT 'CNY', status TEXT NOT NULL DEFAULT 'created', idempotency_key TEXT UNIQUE, external_ref TEXT NOT NULL DEFAULT '', failure_reason TEXT NOT NULL DEFAULT '', refunded_amount REAL NOT NULL DEFAULT 0, note TEXT NOT NULL DEFAULT '', version INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, updated_at TEXT NOT NULL, authorized_at TEXT, captured_at TEXT, failed_at TEXT, refunded_at TEXT, cancelled_at TEXT)");
$pdo->exec("CREATE TABLE sc_trade_payment_event (id INTEGER PRIMARY KEY AUTOINCREMENT, payment_no TEXT NOT NULL, event_type TEXT NOT NULL, from_status TEXT NOT NULL DEFAULT '', to_status TEXT NOT NULL DEFAULT '', message TEXT NOT NULL DEFAULT '', actor TEXT NOT NULL DEFAULT '', dedupe_key TEXT NOT NULL UNIQUE, occurred_at TEXT NOT NULL)");
$pdo->exec("CREATE TABLE sc_demand_notification (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL DEFAULT 0, audience_role TEXT NOT NULL DEFAULT '', rfq_no TEXT NOT NULL DEFAULT '', notice_type TEXT NOT NULL, title TEXT NOT NULL, message TEXT NOT NULL DEFAULT '', link TEXT NOT NULL DEFAULT '', status TEXT NOT NULL DEFAULT 'unread', dedupe_key TEXT NOT NULL UNIQUE, created_at TEXT NOT NULL, read_at TEXT)");
$pdo->exec("CREATE TABLE sc_demand_template (id INTEGER PRIMARY KEY AUTOINCREMENT, owner_id INTEGER NOT NULL, name TEXT NOT NULL, title TEXT NOT NULL, category_key TEXT NOT NULL DEFAULT '', spec_text TEXT NOT NULL, quality_requirements TEXT NOT NULL, package_price REAL NOT NULL DEFAULT 0, currency TEXT NOT NULL DEFAULT 'CNY', lines_json TEXT NOT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)");
$pdo->exec("CREATE TABLE sc_demand_negotiation (id INTEGER PRIMARY KEY AUTOINCREMENT, rfq_no TEXT NOT NULL, quote_no TEXT NOT NULL DEFAULT '', supplier_id INTEGER NOT NULL DEFAULT 0, round_no INTEGER NOT NULL DEFAULT 1, actor_id INTEGER NOT NULL DEFAULT 0, actor_role TEXT NOT NULL DEFAULT '', action TEXT NOT NULL, amount REAL NOT NULL DEFAULT 0, message TEXT NOT NULL DEFAULT '', status TEXT NOT NULL DEFAULT 'open', created_at TEXT NOT NULL)");
$pdo->exec("CREATE TABLE sc_demand_quote_version (id INTEGER PRIMARY KEY AUTOINCREMENT, rfq_no TEXT NOT NULL, quote_no TEXT NOT NULL, supplier_id INTEGER NOT NULL DEFAULT 0, version_no INTEGER NOT NULL DEFAULT 1, total_amount REAL NOT NULL DEFAULT 0, lines_json TEXT NOT NULL, status TEXT NOT NULL DEFAULT 'active', source TEXT NOT NULL DEFAULT 'quote', negotiation_id INTEGER, created_at TEXT NOT NULL, UNIQUE(quote_no,version_no))");
$pdo->exec("CREATE TABLE sc_demand_deposit_callback (id INTEGER PRIMARY KEY AUTOINCREMENT, provider TEXT NOT NULL, event_id TEXT NOT NULL, payment_no TEXT NOT NULL, external_id TEXT NOT NULL DEFAULT '', amount REAL NOT NULL DEFAULT 0, status TEXT NOT NULL, raw_json TEXT NOT NULL, process_status TEXT NOT NULL DEFAULT 'received', created_at TEXT NOT NULL, processed_at TEXT, UNIQUE(provider,event_id))");
$pdo->exec("CREATE TABLE sc_demand_notification_pref (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL UNIQUE, email TEXT NOT NULL DEFAULT '', phone TEXT NOT NULL DEFAULT '', im_webhook TEXT NOT NULL DEFAULT '', email_enabled INTEGER NOT NULL DEFAULT 0, sms_enabled INTEGER NOT NULL DEFAULT 0, im_enabled INTEGER NOT NULL DEFAULT 0, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)");
$pdo->exec("CREATE TABLE sc_demand_finance (id INTEGER PRIMARY KEY AUTOINCREMENT, rfq_no TEXT NOT NULL UNIQUE, buyer_id INTEGER NOT NULL DEFAULT 0, demand_amount REAL NOT NULL DEFAULT 0, package_amount REAL NOT NULL DEFAULT 0, contract_no TEXT NOT NULL DEFAULT '', contract_amount REAL NOT NULL DEFAULT 0, order_count INTEGER NOT NULL DEFAULT 0, order_amount REAL NOT NULL DEFAULT 0, deposit_amount REAL NOT NULL DEFAULT 0, deposit_confirmed REAL NOT NULL DEFAULT 0, deposit_refunded REAL NOT NULL DEFAULT 0, status TEXT NOT NULL DEFAULT 'draft', last_synced_at TEXT NOT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)");
$pdo->exec("CREATE TABLE sc_demand_import_batch (id INTEGER PRIMARY KEY AUTOINCREMENT, owner_id INTEGER NOT NULL DEFAULT 0, filename TEXT NOT NULL DEFAULT '', source_hash TEXT NOT NULL DEFAULT '', total_rows INTEGER NOT NULL DEFAULT 0, groups_created INTEGER NOT NULL DEFAULT 0, groups_duplicate INTEGER NOT NULL DEFAULT 0, groups_failed INTEGER NOT NULL DEFAULT 0, errors_json TEXT NOT NULL, created_at TEXT NOT NULL)");
$pdo->exec("CREATE TABLE sc_demand_import_item (id INTEGER PRIMARY KEY AUTOINCREMENT, batch_id INTEGER NOT NULL DEFAULT 0, rfq_no TEXT NOT NULL DEFAULT '', title TEXT NOT NULL DEFAULT '', status TEXT NOT NULL DEFAULT 'created', created_at TEXT NOT NULL, UNIQUE(batch_id,rfq_no))");
$pdo->exec("CREATE TABLE sc_demand_import_mapping (id INTEGER PRIMARY KEY AUTOINCREMENT, owner_id INTEGER NOT NULL DEFAULT 0, name TEXT NOT NULL DEFAULT '', mapping_json TEXT NOT NULL, headers_json TEXT NOT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL, UNIQUE(owner_id,name))");
$pdo->exec("CREATE TABLE sc_demand_import_job (id INTEGER PRIMARY KEY AUTOINCREMENT, owner_id INTEGER NOT NULL DEFAULT 0, filename TEXT NOT NULL DEFAULT '', csv_text TEXT NOT NULL, mapping_json TEXT NOT NULL, draft INTEGER NOT NULL DEFAULT 0, status TEXT NOT NULL DEFAULT 'queued', attempts INTEGER NOT NULL DEFAULT 0, progress INTEGER NOT NULL DEFAULT 0, progress_total INTEGER NOT NULL DEFAULT 0, total_rows INTEGER NOT NULL DEFAULT 0, batch_id INTEGER, result_json TEXT NOT NULL, error_text TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL, started_at TEXT, finished_at TEXT, updated_at TEXT NOT NULL)");
$pdo->exec("CREATE TABLE sc_demand_award_allocation (id INTEGER PRIMARY KEY AUTOINCREMENT, rfq_no TEXT NOT NULL, line_no INTEGER NOT NULL, quote_no TEXT NOT NULL, supplier_id INTEGER NOT NULL DEFAULT 0, supplier_name TEXT NOT NULL DEFAULT '', amount REAL NOT NULL DEFAULT 0, contract_no TEXT NOT NULL DEFAULT '', order_no TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL, UNIQUE(rfq_no,line_no))");
$pdo->exec("CREATE TABLE sc_demand_recommendation_event (id INTEGER PRIMARY KEY AUTOINCREMENT, rfq_no TEXT NOT NULL, supplier_id INTEGER NOT NULL DEFAULT 0, event_type TEXT NOT NULL, rank_no INTEGER NOT NULL DEFAULT 0, score REAL NOT NULL DEFAULT 0, actor_id INTEGER NOT NULL DEFAULT 0, metadata_json TEXT NOT NULL, dedupe_key TEXT NOT NULL UNIQUE, created_at TEXT NOT NULL)");
$pdo->exec("CREATE TABLE sc_demand_finance_match (id INTEGER PRIMARY KEY AUTOINCREMENT, rfq_no TEXT NOT NULL UNIQUE, contract_no TEXT NOT NULL DEFAULT '', order_count INTEGER NOT NULL DEFAULT 0, order_amount REAL NOT NULL DEFAULT 0, payment_amount REAL NOT NULL DEFAULT 0, contract_amount REAL NOT NULL DEFAULT 0, demand_amount REAL NOT NULL DEFAULT 0, contract_variance REAL NOT NULL DEFAULT 0, order_variance REAL NOT NULL DEFAULT 0, payment_variance REAL NOT NULL DEFAULT 0, status TEXT NOT NULL DEFAULT 'incomplete', findings_json TEXT NOT NULL, matched_at TEXT NOT NULL)");
$pdo->exec("CREATE TABLE sc_demand_match_assignment (id INTEGER PRIMARY KEY AUTOINCREMENT, rfq_no TEXT NOT NULL, viewer_id INTEGER NOT NULL DEFAULT 0, variant TEXT NOT NULL DEFAULT 'A', weights_json TEXT NOT NULL, created_at TEXT NOT NULL, UNIQUE(rfq_no,viewer_id))");
$pdo->exec("CREATE TABLE sc_demand_match_config (config_key TEXT NOT NULL PRIMARY KEY, config_value TEXT NOT NULL DEFAULT '', updated_at TEXT NOT NULL)");
$pdo->exec("CREATE TABLE sc_demand_billing (id INTEGER PRIMARY KEY AUTOINCREMENT, bill_no TEXT NOT NULL UNIQUE, rfq_no TEXT NOT NULL, contract_no TEXT NOT NULL DEFAULT '', order_no TEXT NOT NULL DEFAULT '', buyer_id INTEGER NOT NULL DEFAULT 0, seller_code TEXT NOT NULL DEFAULT '', seller_name TEXT NOT NULL DEFAULT '', amount REAL NOT NULL DEFAULT 0, currency TEXT NOT NULL DEFAULT 'CNY', tax_rate REAL NOT NULL DEFAULT 0.13, tax_amount REAL NOT NULL DEFAULT 0, status TEXT NOT NULL DEFAULT 'draft', invoice_no TEXT NOT NULL DEFAULT '', invoice_title TEXT NOT NULL DEFAULT '', invoice_tax_no TEXT NOT NULL DEFAULT '', paid_amount REAL NOT NULL DEFAULT 0, due_date TEXT, issued_at TEXT, paid_at TEXT, created_at TEXT NOT NULL, updated_at TEXT NOT NULL, UNIQUE(order_no))");
$pdo->exec("CREATE TABLE sc_demand_receivable (id INTEGER PRIMARY KEY AUTOINCREMENT, bill_no TEXT NOT NULL UNIQUE, rfq_no TEXT NOT NULL, buyer_id INTEGER NOT NULL DEFAULT 0, order_no TEXT NOT NULL DEFAULT '', amount REAL NOT NULL DEFAULT 0, received_amount REAL NOT NULL DEFAULT 0, status TEXT NOT NULL DEFAULT 'open', due_date TEXT, last_receipt_at TEXT, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)");
$pdo->exec("CREATE TABLE sc_demand_payable (id INTEGER PRIMARY KEY AUTOINCREMENT, bill_no TEXT NOT NULL UNIQUE, rfq_no TEXT NOT NULL, seller_code TEXT NOT NULL DEFAULT '', seller_name TEXT NOT NULL DEFAULT '', order_no TEXT NOT NULL DEFAULT '', amount REAL NOT NULL DEFAULT 0, paid_amount REAL NOT NULL DEFAULT 0, status TEXT NOT NULL DEFAULT 'open', due_date TEXT, last_payment_at TEXT, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)");
$pdo->exec("CREATE TABLE sc_demand_finance_txn (id INTEGER PRIMARY KEY AUTOINCREMENT, side TEXT NOT NULL, bill_no TEXT NOT NULL, txn_type TEXT NOT NULL, amount REAL NOT NULL DEFAULT 0, note TEXT NOT NULL DEFAULT '', actor_id INTEGER NOT NULL DEFAULT 0, created_at TEXT NOT NULL)");
$pdo->exec("CREATE TABLE sc_trade_order (id INTEGER PRIMARY KEY AUTOINCREMENT, order_no TEXT NOT NULL UNIQUE, buyer_id INTEGER NOT NULL DEFAULT 0, seller_code TEXT NOT NULL DEFAULT '', seller_name TEXT NOT NULL DEFAULT '', contract_no TEXT NOT NULL DEFAULT '', title TEXT NOT NULL DEFAULT '', qty REAL NOT NULL DEFAULT 0, unit TEXT NOT NULL DEFAULT '件', unit_price REAL NOT NULL DEFAULT 0, amount REAL NOT NULL DEFAULT 0, currency TEXT NOT NULL DEFAULT 'CNY', status TEXT NOT NULL DEFAULT 'pending_confirm', source_type TEXT NOT NULL DEFAULT 'rfq', source_no TEXT NOT NULL DEFAULT '', note TEXT NOT NULL DEFAULT '', dedupe_key TEXT UNIQUE, version INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, updated_at TEXT NOT NULL, confirmed_at TEXT, paid_at TEXT, shipped_at TEXT, completed_at TEXT, cancelled_at TEXT)");
$pdo->exec("CREATE TABLE sc_trade_order_event (id INTEGER PRIMARY KEY AUTOINCREMENT, order_no TEXT NOT NULL, event_type TEXT NOT NULL, from_status TEXT NOT NULL DEFAULT '', to_status TEXT NOT NULL DEFAULT '', message TEXT NOT NULL DEFAULT '', actor TEXT NOT NULL DEFAULT '', dedupe_key TEXT NOT NULL UNIQUE, occurred_at TEXT NOT NULL)");
$pdo->exec("CREATE TABLE sc_notification_outbox (id INTEGER PRIMARY KEY AUTOINCREMENT, channel TEXT NOT NULL, template TEXT NOT NULL, recipient TEXT NOT NULL, subject TEXT, body TEXT NOT NULL, payload_json TEXT, dedupe_key TEXT NOT NULL UNIQUE, status TEXT NOT NULL DEFAULT 'pending', attempts INTEGER NOT NULL DEFAULT 0, last_error TEXT, next_attempt_at TEXT, sent_at TEXT, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)");
$pdo->exec("CREATE TABLE ledger_voucher (id INTEGER PRIMARY KEY AUTOINCREMENT, entry_no TEXT NOT NULL UNIQUE, event_key TEXT NOT NULL UNIQUE, biz_type TEXT NOT NULL, biz_id TEXT NOT NULL, currency TEXT NOT NULL DEFAULT 'CNY', status TEXT NOT NULL DEFAULT 'posted', posted_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, reversed_by TEXT)");
$pdo->exec("CREATE TABLE ledger_entry (id INTEGER PRIMARY KEY AUTOINCREMENT, entry_no TEXT NOT NULL, line_no INTEGER NOT NULL, account_id INTEGER NOT NULL, debit REAL NOT NULL DEFAULT 0, credit REAL NOT NULL DEFAULT 0, currency TEXT NOT NULL DEFAULT 'CNY', biz_type TEXT NOT NULL DEFAULT '', biz_id TEXT NOT NULL DEFAULT '')");
$pdo->exec("CREATE TABLE ledger_account (id INTEGER PRIMARY KEY, code TEXT NOT NULL, name TEXT NOT NULL, type TEXT NOT NULL, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)");
$pdo->exec("INSERT INTO ledger_account (id,code,name,type) VALUES (1,'1001','支付机构备付金','asset'),(4,'2202','应付账款-卖家','liability'),(8,'6002','主营业务收入-佣金','revenue')");
$pdo->exec("CREATE TABLE sc_ledger_period (period TEXT NOT NULL PRIMARY KEY, status TEXT NOT NULL DEFAULT 'open', closed_at TEXT, closed_by INTEGER NOT NULL DEFAULT 0, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)");
$pdo->exec("CREATE TABLE sc_demand_invoice (id INTEGER PRIMARY KEY AUTOINCREMENT, invoice_no TEXT NOT NULL UNIQUE, bill_no TEXT NOT NULL, rfq_no TEXT NOT NULL, invoice_type TEXT NOT NULL DEFAULT 'blue', original_invoice_no TEXT NOT NULL DEFAULT '', amount REAL NOT NULL DEFAULT 0, tax_amount REAL NOT NULL DEFAULT 0, title TEXT NOT NULL DEFAULT '', tax_no TEXT NOT NULL DEFAULT '', status TEXT NOT NULL DEFAULT 'issued', reason TEXT NOT NULL DEFAULT '', issued_by INTEGER NOT NULL DEFAULT 0, issued_at TEXT NOT NULL, created_at TEXT NOT NULL)");
$pdo->exec("CREATE TABLE sc_demand_billing_refund (id INTEGER PRIMARY KEY AUTOINCREMENT, bill_no TEXT NOT NULL, rfq_no TEXT NOT NULL, amount REAL NOT NULL DEFAULT 0, reason TEXT NOT NULL DEFAULT '', actor_id INTEGER NOT NULL DEFAULT 0, created_at TEXT NOT NULL)");
$pdo->exec("CREATE TABLE sc_demand_payment_allocation (id INTEGER PRIMARY KEY AUTOINCREMENT, payment_no TEXT NOT NULL, bill_no TEXT NOT NULL, rfq_no TEXT NOT NULL DEFAULT '', order_no TEXT NOT NULL DEFAULT '', amount REAL NOT NULL DEFAULT 0, status TEXT NOT NULL DEFAULT 'allocated', created_at TEXT NOT NULL, UNIQUE(payment_no,bill_no))");
$pdo->exec("CREATE TABLE sc_ledger_reopen_request (id INTEGER PRIMARY KEY AUTOINCREMENT, period TEXT NOT NULL, reason TEXT NOT NULL DEFAULT '', requested_by INTEGER NOT NULL DEFAULT 0, status TEXT NOT NULL DEFAULT 'pending', approved_by INTEGER NOT NULL DEFAULT 0, approved_at TEXT, created_at TEXT NOT NULL)");
$pdo->exec("CREATE TABLE sc_demand_credit_event (id INTEGER PRIMARY KEY AUTOINCREMENT, buyer_id INTEGER NOT NULL DEFAULT 0, event_type TEXT NOT NULL, amount REAL NOT NULL DEFAULT 0, message TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL)");
$pdo->exec("CREATE TABLE sc_trade_credit_account (id INTEGER PRIMARY KEY AUTOINCREMENT, account_no TEXT NOT NULL UNIQUE, buyer_id INTEGER NOT NULL DEFAULT 0, buyer_name TEXT NOT NULL DEFAULT '', org_name TEXT NOT NULL DEFAULT '', credit_limit REAL NOT NULL DEFAULT 0, used_amount REAL NOT NULL DEFAULT 0, due_days INTEGER NOT NULL DEFAULT 30, status TEXT NOT NULL DEFAULT 'active', risk_level TEXT NOT NULL DEFAULT 'low', score INTEGER NOT NULL DEFAULT 600, currency TEXT NOT NULL DEFAULT 'CNY', version INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, updated_at TEXT NOT NULL, frozen_at TEXT)");
$pdo->exec("CREATE TABLE sc_demand_bank_statement (id INTEGER PRIMARY KEY AUTOINCREMENT, bank_ref TEXT NOT NULL UNIQUE, bank_name TEXT NOT NULL DEFAULT '', direction TEXT NOT NULL DEFAULT 'in', amount REAL NOT NULL DEFAULT 0, currency TEXT NOT NULL DEFAULT 'CNY', occurred_at TEXT, status TEXT NOT NULL DEFAULT 'unmatched', matched_payment_no TEXT NOT NULL DEFAULT '', matched_bill_no TEXT NOT NULL DEFAULT '', note TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL, updated_at TEXT NOT NULL)");
$pdo->exec("CREATE TABLE sc_demand_automation_run (id INTEGER PRIMARY KEY AUTOINCREMENT, run_no TEXT NOT NULL UNIQUE, trigger_type TEXT NOT NULL DEFAULT 'manual', status TEXT NOT NULL DEFAULT 'running', started_at TEXT NOT NULL, finished_at TEXT, duration_ms INTEGER NOT NULL DEFAULT 0, metrics_json TEXT NOT NULL, error_message TEXT NOT NULL DEFAULT '', actor_id INTEGER NOT NULL DEFAULT 0)");
$pdo->exec("CREATE TABLE sc_demand_bank_exception (id INTEGER PRIMARY KEY AUTOINCREMENT, statement_id INTEGER NOT NULL UNIQUE, bank_ref TEXT NOT NULL, status TEXT NOT NULL DEFAULT 'open', assigned_to INTEGER NOT NULL DEFAULT 0, note TEXT NOT NULL DEFAULT '', resolution TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL, updated_at TEXT NOT NULL)");
$pdo->exec("CREATE TABLE sc_demand_bad_debt_provision (id INTEGER PRIMARY KEY AUTOINCREMENT, period TEXT NOT NULL, buyer_id INTEGER NOT NULL DEFAULT 0, amount REAL NOT NULL DEFAULT 0, status TEXT NOT NULL DEFAULT 'posted', entry_no TEXT NOT NULL DEFAULT '', reversal_entry_no TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL, updated_at TEXT NOT NULL, UNIQUE(period,buyer_id))");
$pdo->exec("CREATE TABLE sc_demand_collection_task (id INTEGER PRIMARY KEY AUTOINCREMENT, bill_no TEXT NOT NULL UNIQUE, rfq_no TEXT NOT NULL DEFAULT '', buyer_id INTEGER NOT NULL DEFAULT 0, overdue_days INTEGER NOT NULL DEFAULT 0, outstanding REAL NOT NULL DEFAULT 0, level INTEGER NOT NULL DEFAULT 1, status TEXT NOT NULL DEFAULT 'open', assignee_id INTEGER NOT NULL DEFAULT 0, promise_date TEXT, note TEXT NOT NULL DEFAULT '', last_notified_at TEXT, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)");
$pdo->exec("CREATE TABLE sc_demand_settlement (id INTEGER PRIMARY KEY AUTOINCREMENT, settlement_no TEXT NOT NULL UNIQUE, bill_no TEXT NOT NULL UNIQUE, rfq_no TEXT NOT NULL DEFAULT '', seller_name TEXT NOT NULL DEFAULT '', gross_amount REAL NOT NULL DEFAULT 0, commission REAL NOT NULL DEFAULT 0, net_amount REAL NOT NULL DEFAULT 0, status TEXT NOT NULL DEFAULT 'draft', period TEXT NOT NULL DEFAULT '', approved_at TEXT, paid_at TEXT, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)");
$pdo->exec("CREATE TABLE sc_payment_readiness_check (id INTEGER PRIMARY KEY AUTOINCREMENT, mode TEXT NOT NULL DEFAULT 'mock', providers_ready INTEGER NOT NULL DEFAULT 0, providers_total INTEGER NOT NULL DEFAULT 0, snapshot_json TEXT NOT NULL DEFAULT '{}', created_at TEXT NOT NULL)");
$pdo->exec("CREATE TABLE sc_payment_channel_certification (id INTEGER PRIMARY KEY AUTOINCREMENT, provider TEXT NOT NULL, environment TEXT NOT NULL DEFAULT 'sandbox', status TEXT NOT NULL DEFAULT 'pending', note TEXT NOT NULL DEFAULT '', tester_id INTEGER NOT NULL DEFAULT 0, tested_at TEXT, created_at TEXT NOT NULL, updated_at TEXT NOT NULL, UNIQUE(provider,environment))");
$pdo->exec("CREATE TABLE sc_demand_automation_lock (id INTEGER PRIMARY KEY AUTOINCREMENT, lock_name TEXT NOT NULL, owner_run_no TEXT NOT NULL, acquired_at TEXT NOT NULL, expires_at TEXT NOT NULL, released_at TEXT)");
$pdo->exec("CREATE TABLE sc_payment_route_decision (id INTEGER PRIMARY KEY AUTOINCREMENT, bill_no TEXT NOT NULL, provider TEXT NOT NULL, amount REAL NOT NULL DEFAULT 0, reason_json TEXT NOT NULL DEFAULT '{}', created_at TEXT NOT NULL)");
$pdo->exec("CREATE TABLE sc_legacy_part_lifecycle (id INTEGER PRIMARY KEY AUTOINCREMENT, part_number TEXT NOT NULL UNIQUE, lifecycle_status TEXT NOT NULL DEFAULT 'unknown', replacement_part_no TEXT NOT NULL DEFAULT '', note TEXT NOT NULL DEFAULT '', updated_by INTEGER NOT NULL DEFAULT 0, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)");
$pdo->exec("CREATE TABLE sc_inventory_lot (id INTEGER PRIMARY KEY AUTOINCREMENT, material_part TEXT NOT NULL, quantity REAL NOT NULL DEFAULT 0, status TEXT NOT NULL DEFAULT 'available')");
$pdo->exec("CREATE TABLE sc_inspection (id INTEGER PRIMARY KEY AUTOINCREMENT, lot_id INTEGER NOT NULL DEFAULT 0, result TEXT NOT NULL DEFAULT 'pending', defect_code TEXT, quantity REAL NOT NULL DEFAULT 0, created_at TEXT NOT NULL)");
$pdo->exec("CREATE TABLE legacy_part (id INTEGER PRIMARY KEY AUTOINCREMENT, category_key TEXT NOT NULL, subcategory_key TEXT NOT NULL, part_number TEXT NOT NULL, component_name TEXT NOT NULL, description TEXT, package_type TEXT, value TEXT)");
$pdo->exec("CREATE TABLE sc_legacy_alternative_feedback (id INTEGER PRIMARY KEY AUTOINCREMENT, source_part TEXT NOT NULL, candidate_part TEXT NOT NULL, useful INTEGER NOT NULL DEFAULT 1, actor_id INTEGER NOT NULL DEFAULT 0, created_at TEXT NOT NULL)");
$pdo->exec("CREATE TABLE sc_payment_gateway_order (id INTEGER PRIMARY KEY AUTOINCREMENT, provider TEXT NOT NULL, out_trade_no TEXT NOT NULL UNIQUE, payment_no TEXT NOT NULL DEFAULT '', bill_no TEXT NOT NULL DEFAULT '', rfq_no TEXT NOT NULL DEFAULT '', amount REAL NOT NULL DEFAULT 0, currency TEXT NOT NULL DEFAULT 'CNY', status TEXT NOT NULL DEFAULT 'created', trade_no TEXT NOT NULL DEFAULT '', pay_url TEXT NOT NULL DEFAULT '', raw_request TEXT NOT NULL DEFAULT '{}', raw_response TEXT NOT NULL DEFAULT '{}', paid_at TEXT, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)");
$pdo->exec("CREATE TABLE sc_payment_gateway_notify (id INTEGER PRIMARY KEY AUTOINCREMENT, provider TEXT NOT NULL, out_trade_no TEXT NOT NULL, headers_json TEXT NOT NULL, payload_json TEXT NOT NULL, signature_valid INTEGER NOT NULL DEFAULT 0, processed INTEGER NOT NULL DEFAULT 0, message TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL)");
$pdo->exec("CREATE TABLE sc_payment_gateway_refund (id INTEGER PRIMARY KEY AUTOINCREMENT, provider TEXT NOT NULL, out_trade_no TEXT NOT NULL, refund_no TEXT NOT NULL UNIQUE, amount REAL NOT NULL DEFAULT 0, reason TEXT NOT NULL DEFAULT '', status TEXT NOT NULL DEFAULT 'success', trade_no TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL)");
$pdo->exec("CREATE TABLE sc_store_product_directory (id INTEGER PRIMARY KEY AUTOINCREMENT, store_id INTEGER NOT NULL, store_name TEXT NOT NULL, part_no TEXT NOT NULL, price REAL NOT NULL DEFAULT 0, quantity INTEGER NOT NULL DEFAULT 0, status TEXT NOT NULL DEFAULT 'listed')");
$pdo->exec("CREATE TABLE sc_supplier (id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT NOT NULL UNIQUE, name TEXT NOT NULL, status TEXT NOT NULL DEFAULT 'active', rating REAL NOT NULL DEFAULT 0, lead_days INTEGER NOT NULL DEFAULT 0, store_id INTEGER)");
$pdo->exec("CREATE TABLE sc_supplier_qualification (id INTEGER PRIMARY KEY AUTOINCREMENT, supplier_id INTEGER NOT NULL, qualification_type TEXT NOT NULL, status TEXT NOT NULL DEFAULT 'valid', valid_until TEXT)");
$pdo->exec("CREATE TABLE sc_trade_contract (id INTEGER PRIMARY KEY AUTOINCREMENT, contract_no TEXT NOT NULL UNIQUE, buyer_id INTEGER NOT NULL DEFAULT 0, seller_code TEXT NOT NULL DEFAULT '', seller_name TEXT NOT NULL DEFAULT '', title TEXT NOT NULL, category TEXT NOT NULL DEFAULT '', amount REAL NOT NULL DEFAULT 0, currency TEXT NOT NULL DEFAULT 'CNY', status TEXT NOT NULL DEFAULT 'draft', source_type TEXT NOT NULL DEFAULT 'manual', source_no TEXT NOT NULL DEFAULT '', sign_mode TEXT NOT NULL DEFAULT 'online', start_date TEXT, end_date TEXT, owner TEXT NOT NULL DEFAULT '', note TEXT NOT NULL DEFAULT '', dedupe_key TEXT UNIQUE, version INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, updated_at TEXT NOT NULL, signed_at TEXT, terminated_at TEXT)");
$pdo->exec("CREATE TABLE sc_trade_contract_event (id INTEGER PRIMARY KEY AUTOINCREMENT, contract_no TEXT NOT NULL, event_type TEXT NOT NULL, from_status TEXT NOT NULL DEFAULT '', to_status TEXT NOT NULL DEFAULT '', message TEXT NOT NULL DEFAULT '', actor TEXT NOT NULL DEFAULT '', dedupe_key TEXT NOT NULL UNIQUE, occurred_at TEXT NOT NULL)");
$pdo->exec("INSERT INTO sc_supplier (id,code,name,status,rating,lead_days,store_id) VALUES (9,'SUP-9','华强北供应链','active',4.8,3,9)");
$pdo->exec("INSERT INTO sc_supplier_qualification (supplier_id,qualification_type,status,valid_until) VALUES (9,'ISO9001','valid','2027-12-31')");
$pdo->exec("INSERT INTO sc_store_product_directory (store_id,store_name,part_no,price,quantity,status) VALUES (9,'华强北供应链','TE 170364-1',1.75,30000,'listed')");
$pdo->exec("INSERT INTO sc_trade_credit_account (account_no,buyer_id,score,status,risk_level,created_at,updated_at) VALUES ('CR-7',7,500,'active','medium',datetime('now'),datetime('now'))");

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
dc_check('单需求物料合计', (float) $created['profile']['estimated_total'] === 37600.0);
$minePage = $service->pageData($viewer, ['tab' => 'mine']);
dc_check('需求列表合计金额', (int) ($minePage['summary']['count'] ?? 0) === 1 && (float) $minePage['summary']['estimated_total'] === 37600.0);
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
dc_check('供应商资格通过后承接与幂等', $claim['created'] === true && $claimAgain['duplicate'] === true && count($repo->claims((string) $created['rfq_no'])) === 1);
dc_check('承接保证金待确认', ($claim['deposit']['amount'] ?? 0) === 6400.0 && ($claim['deposit']['status'] ?? '') === 'pending');
$recommendations = $repo->recommendSuppliers((string) $created['rfq_no']);
dc_check('按料号推荐供应商', $recommendations !== [] && (int) $recommendations[0]['supplier_id'] === 9);
$recommendationsV2 = $repo->recommendSuppliersV2((string) $created['rfq_no']);
dc_check('匹配 v2 评分与解释', $recommendationsV2 !== [] && (float) $recommendationsV2[0]['score'] > 0 && ($recommendationsV2[0]['reasons'] ?? []) !== []);
dc_check('发布/审核通知落库', count($service->notifications(7, 'buyer')) >= 1 && count($service->notifications(0, 'admin')) >= 1);

$quoteBlocked = false;
try {
    $service->quote((string) $created['rfq_no'], ['supplier_code' => 'SUP-HQ', 'price_1' => '1.80', 'price_2' => '0.0115'], ['id' => 9, 'name' => '华强北供应链', 'role' => 'seller']);
} catch (RuntimeException) { $quoteBlocked = true; }
dc_check('保证金未确认拒绝报价', $quoteBlocked);
$depositService = new DemandDepositPaymentService($pdo);
$paid = $depositService->pay((string) $created['rfq_no'], 9, 9);
dc_check('在线支付确认保证金', ($paid['paid'] ?? false) === true && ($paid['deposit']['status'] ?? '') === 'confirmed' && ($paid['payment']['status'] ?? '') === 'paid');
$ledgerCount = (int) $pdo->query('SELECT COUNT(*) FROM ledger_entry')->fetchColumn();
dc_check('保证金支付记账', $ledgerCount === 2);
$recon = (new DemandDepositReconciliationService($pdo))->run();
dc_check('保证金三方对账', ($recon['clean'] ?? false) === true);
$callbackSecret = 'demand-callback-secret-123';
$callback = new DemandDepositCallbackService($pdo, $callbackSecret);
$payload = [
    'provider' => 'sandbox', 'event_id' => 'evt-demand-1', 'payment_no' => (string) $paid['payment']['payment_no'],
    'external_id' => 'ext-1', 'amount' => 6400, 'currency' => 'CNY', 'status' => 'succeeded', 'timestamp' => time(),
];
$callbackResult = $callback->handle($payload, $callback->sign($payload));
dc_check('保证金回调幂等', ($callbackResult['duplicate'] ?? false) === true && (int) $pdo->query('SELECT COUNT(*) FROM sc_demand_deposit_callback')->fetchColumn() === 1);
$quoted = $service->quote((string) $created['rfq_no'], [
    'supplier_code' => 'SUP-HQ',
    'supplier_name' => '华强北供应链',
    'tax_rate' => '13',
    'payment_days' => '30',
    'lead_days' => '7',
    'price_1' => '1.80',
    'price_2' => '0.0115',
    'attachment_file_key' => 'quote-datasheet-001',
    'attachment_label' => '报价规格书',
], ['id' => 9, 'name' => '华强北供应链', 'role' => 'seller']);
$detail = $repo->findDemand((string) $created['rfq_no']);
dc_check('供应商报价落库', count($detail['quotes'] ?? []) === 1 && (float) $detail['quotes'][0]['total_amount'] > 0);
dc_check('报价附件与横向对比', count($detail['quotes'][0]['attachments'] ?? []) === 1 && count($detail['comparison'] ?? []) === 2);
dc_check('报价写入 Trace', in_array('quoted', array_column($detail['events'], 'event_type'), true));
$quoteNoForNeg = (string) $detail['quotes'][0]['quote_no'];
$counter = $service->counterOffer((string) $created['rfq_no'], $quoteNoForNeg, 35000, '目标总价下调', $viewer);
$reply = $service->respondOffer((string) $created['rfq_no'], $quoteNoForNeg, 'accept', 35000, '接受目标价', ['id' => 9, 'name' => '华强北供应链', 'role' => 'seller']);
$detail = $repo->findDemand((string) $created['rfq_no']);
dc_check('多轮议价闭环', ($counter['round_no'] ?? 0) === 1 && ($reply['round_no'] ?? 0) === 2 && count($detail['negotiations'] ?? []) === 2);
dc_check('议价生成报价 v2 并保留 v1', count($detail['quotes'][0]['versions'] ?? []) === 2 && (float) $detail['quotes'][0]['effective_total'] === 35000.0);
$awardAdvice = (new DemandAwardAdvisorService($pdo))->recommend($detail);
dc_check('授标建议多方案', ($awardAdvice['items'] ?? []) !== [] && in_array('综合最优', $awardAdvice['items'][0]['labels'] ?? [], true));
$template = $service->saveTemplateFromDemand((string) $created['rfq_no'], '连接器标准模板', $viewer);
dc_check('需求保存为模板', ($template['id'] ?? 0) > 0 && count($service->templates(7)) === 1);
$notices = $service->notifications(7, 'buyer');
$service->markNotificationRead((int) $notices[0]['id'], 7, 'buyer');
dc_check('通知已读', $service->unreadNotifications(7, 'buyer') < count($notices));
$prefs = $service->saveNotificationPreferences(7, ['email' => 'buyer@example.com', 'phone' => '13800138000', 'email_enabled' => true, 'sms_enabled' => false, 'im_enabled' => false]);
dc_check('通知偏好中心', ($prefs['email'] ?? '') === 'buyer@example.com' && !empty($prefs['email_enabled']));
$noticeRepo = new PdoDemandNotificationRepository($pdo);
$noticeRepo->push(7, '', (string) $created['rfq_no'], 'prefs_test', '偏好测试通知', '邮件通道测试', '/demands', 'demand:prefs:1');
dc_check('外部邮件进入通知队列', (int) $pdo->query("SELECT COUNT(*) FROM sc_notification_outbox WHERE channel='email'")->fetchColumn() === 1);
$repo->recordAward((string) $created['rfq_no'], ['mode' => 'auto', 'awarded' => true, 'totals' => ['total' => 36000]], 7);
$repo->recordOrders((string) $created['rfq_no'], [['order_no' => 'SO-DEMAND-1']], 7);
$afterAward = $repo->events((string) $created['rfq_no']);
dc_check('授标与订单写入 Trace', in_array('awarded', array_column($afterAward, 'event_type'), true) && in_array('ordered', array_column($afterAward, 'event_type'), true));

$quoteNo = (string) $detail['quotes'][0]['quote_no'];
$contract = $service->createContract((string) $created['rfq_no'], $quoteNo, $viewer);
dc_check('一键生成合同草稿', ($contract['created'] ?? false) === true && (string) ($contract['contract']['contract_no'] ?? '') !== '');
dc_check('合同写入 Trace', in_array('contracted', array_column($repo->events((string) $created['rfq_no']), 'event_type'), true));
$financeService = new DemandFinanceService($pdo);
$financeRow = $financeService->sync((string) $created['rfq_no']);
dc_check('需求财务桥同步合同金额', (float) ($financeRow['demand_amount'] ?? 0) === 37600.0 && (float) ($financeRow['contract_amount'] ?? 0) === 35000.0);
$pdo->prepare("INSERT INTO sc_trade_order (order_no,buyer_id,seller_code,contract_no,title,amount,status,source_type,source_no,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)")
    ->execute(['SO-DEMAND-1', 7, 'SUP-HQ', (string) ($contract['contract']['contract_no'] ?? ''), '需求订单', 35000, 'pending_confirm', 'rfq', (string) $created['rfq_no'], date('Y-m-d H:i:s'), date('Y-m-d H:i:s')]);
$financeRow = $financeService->sync((string) $created['rfq_no']);
$financeDashboard = $financeService->dashboard(7);
dc_check('需求财务桥订单与汇总', (int) ($financeRow['order_count'] ?? 0) === 1 && (float) ($financeDashboard['summary']['order_amount'] ?? 0) === 35000.0);

$page = $service->pageData(['id' => 1, 'name' => '平台运营', 'role' => 'admin'], ['tab' => 'review']);
dc_check('平台审核页模型', ($page['can_review'] ?? false) === true && array_key_exists('detail', $page));

$service->close((string) $created['rfq_no'], '项目计划调整', $viewer);
$closed = $repo->findDemand((string) $created['rfq_no']);
dc_check('发布方关闭需求', $closed['rfq']['status'] === 'closed' && $closed['profile']['close_reason'] === '项目计划调整');
dc_check('关闭写入 Trace', in_array('closed', array_column($closed['events'], 'event_type'), true));
$service->feedback((string) $created['rfq_no'], 5, '交付及时，复盘完成', $viewer);
dc_check('关闭后复盘评分', count($repo->feedback((string) $created['rfq_no'])) === 1 && $repo->feedback((string) $created['rfq_no'])[0]['rating'] === 5);
$refunded = $depositService->refund((string) $created['rfq_no'], 9, 7);
dc_check('关闭后退还保证金', ($refunded['refunded'] ?? false) === true && ($refunded['deposit']['status'] ?? '') === 'refunded');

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

$expiredInput = $input;
$expiredInput['title'] = '已过截止日需求';
$expiredInput['deadline'] = date('Y-m-d', time() - 86400);
$expired = $service->publish($expiredInput, $viewer);
$service->review((string) $expired['rfq_no'], 'approved', '历史需求', ['id' => 1, 'role' => 'admin']);
$closedDue = $repo->expireDueDemands(date('Y-m-d'));
$expiredDetail = $repo->findDemand((string) $expired['rfq_no']);
dc_check('到期需求自动下架', in_array((string) $expired['rfq_no'], $closedDue, true) && $expiredDetail['rfq']['status'] === 'closed');

$pendingInput = $input;
$pendingInput['title'] = '待审需求信用冻结';
$pending = $service->publish($pendingInput, $viewer);
$pdo->exec("UPDATE sc_trade_credit_account SET score=500 WHERE buyer_id=7");
$frozen = $repo->freezePendingByCredit(7);
$pendingDetail = $repo->findDemand((string) $pending['rfq_no']);
dc_check('信用下降自动冻结待审需求', $frozen >= 1 && $pendingDetail['profile']['review_status'] === 'needs_changes');

$csv = "需求标题,物料类别,技术规格,品质要求,报价截止日,打包价格,币种,料号,物料名称,数量,单位,目标单价,到货日期\n"
    . "批量需求A,connector,规格A,品质A,2026-12-31,1000,CNY,PART-A,连接器,100,pcs,2.5,2026-12-20\n"
    . "批量需求A,connector,规格A,品质A,2026-12-31,1000,CNY,PART-B,端子,200,pcs,0.5,2026-12-20\n"
    . "批量需求B,passive,规格B,品质B,2026-12-31,2000,CNY,PART-C,电容,300,pcs,0.1,2026-12-20\n";
$importer = new DemandImportService($service, $pdo);
$parsed = $importer->parse($csv);
$imported = $importer->import($csv, $viewer, 'demo.csv');
dc_check('CSV 解析合并分组', count($parsed['groups']) === 2 && $parsed['rows'] === 3 && count($parsed['groups'][0]['lines']) === 2);
$normalizedMergeCsv = "需求标题,料号,数量,目标单价,品牌,封装,参数,备注\n合并需求,PART-MERGE,10,1.5,TE,0603,10K,备注\n合并需求,part-merge,20,1.5,te,0603,10K,备注";
$normalizedMerge = $importer->parse($normalizedMergeCsv);
dc_check('跨文档重复行归一化合并', ($normalizedMerge['merged'] ?? 0) === 1 && count($normalizedMerge['groups'][0]['lines'] ?? []) === 1 && (float) ($normalizedMerge['groups'][0]['lines'][0]['quantity'] ?? 0) === 30.0);
$serialCsv = "需求标题,料号,数量,目标单价,技术规格,品质要求,报价截止日,到货日期\nExcel日期需求,PART-D,5,2,规格D,品质D,46387,46376\n";
$parsedSerial = $importer->parse($serialCsv);
dc_check('Excel 日期序列解析', ($parsedSerial['groups'][0]['deadline'] ?? '') === '2026-12-31' && ($parsedSerial['groups'][0]['lines'][0]['need_date'] ?? '') === '2026-12-20');
$xlsxPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'demand-test-' . bin2hex(random_bytes(4)) . '.xlsx';
$zip = new ZipArchive();
$zip->open($xlsxPath, ZipArchive::CREATE);
$zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/></Types>');
$zip->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheets><sheet name="Sheet1" sheetId="1" r:id="rId1" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"/></sheets></workbook>');
$zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row r="1"><c r="A1" t="inlineStr"><is><t>需求标题</t></is></c><c r="B1" t="inlineStr"><is><t>料号</t></is></c><c r="C1" t="inlineStr"><is><t>数量</t></is></c><c r="D1" t="inlineStr"><is><t>目标单价</t></is></c><c r="E1" t="inlineStr"><is><t>技术规格</t></is></c><c r="F1" t="inlineStr"><is><t>品质要求</t></is></c></row><row r="2"><c r="A2" t="inlineStr"><is><t>XLSX需求</t></is></c><c r="B2" t="inlineStr"><is><t>PART-X</t></is></c><c r="C2"><v>10</v></c><c r="D2"><v>3.5</v></c><c r="E2" t="inlineStr"><is><t>规格X</t></is></c><c r="F2" t="inlineStr"><is><t>品质X</t></is></c></row></sheetData></worksheet>');
$zip->close();
$xlsxCsv = (new XlsxReader())->toCsv($xlsxPath);
$parsedXlsx = $importer->parse($xlsxCsv);
@unlink($xlsxPath);
dc_check('XLSX 解析', count($parsedXlsx['groups']) === 1 && $parsedXlsx['groups'][0]['lines'][0]['material_part'] === 'PART-X');
$templatePath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'demand-template-' . bin2hex(random_bytes(4)) . '.xlsx';
file_put_contents($templatePath, XlsxTemplateBuilder::xlsx());
$templateCsv = (new XlsxReader())->toCsv($templatePath);
$parsedTemplate = $importer->parse($templateCsv);
@unlink($templatePath);
dc_check('XLSX 标准模板', count($parsedTemplate['groups']) === 1 && ($parsedTemplate['groups'][0]['lines'][0]['material_part'] ?? '') !== '' && ($parsedTemplate['groups'][0]['spec'] ?? '') !== '');
$standardCsv = "需求标题,料号,物料名称,品牌,封装,参数,数量,目标单价,技术规格,品质要求\n标准化需求,PART-STD,连接器,TE,0603,10K/1%,7,1.2,规格S,品质Q";
$parsedStandard = $importer->parse($standardCsv);
$standardImport = $importer->import($standardCsv, $viewer, 'standard.csv');
$standardLine = $pdo->query("SELECT brand,package_type,params_text FROM sc_rfq_line WHERE rfq_no='" . (string) ($standardImport['rfqs'][0] ?? '') . "' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
dc_check('需求行品牌/封装/参数标准化', ($parsedStandard['groups'][0]['lines'][0]['brand'] ?? '') === 'TE' && ($standardLine['brand'] ?? '') === 'TE' && ($standardLine['package_type'] ?? '') === '0603' && ($standardLine['params_text'] ?? '') === '10K/1%');
$englishCsv = "Requirement Title,Part Number,Qty,Target Price,Delivery Date,Brand,Package,Parameters,Remarks\nEnglish Demand,EN-PART-1,5,2.5,2026-12-31,TI,0603,10K/1%,English note";
$englishParsed = $importer->parse($englishCsv);
$englishLine = $englishParsed['groups'][0]['lines'][0] ?? [];
dc_check('英文表头需求文档解析', ($englishParsed['groups'][0]['title'] ?? '') === 'English Demand' && ($englishLine['material_part'] ?? '') === 'EN-PART-1' && (float) ($englishLine['quantity'] ?? 0) === 5.0 && ($englishLine['brand'] ?? '') === 'TI' && ($englishLine['package_type'] ?? '') === '0603');
$oldOcrCmd = getenv('DEMAND_OCR_CMD');
$oldTopdf = getenv('DEMAND_PDFTOPPM_BIN');
putenv('DEMAND_OCR_CMD=[]');
putenv('DEMAND_PDFTOPPM_BIN=');
$ocrDisabled = new DemandOcrService();
$ocrDisabledEnabled = $ocrDisabled->enabled();
$ocrDisabledBlocked = false;
try { $ocrDisabled->textFromImage(__FILE__); } catch (Throwable) { $ocrDisabledBlocked = true; }
$fakeOcrScript = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'fake-ocr-' . bin2hex(random_bytes(4)) . '.php';
file_put_contents($fakeOcrScript, "<?php echo 'OCR-PART,3';");
putenv('DEMAND_OCR_CMD=' . json_encode([PHP_BINARY, $fakeOcrScript]));
$ocrFake = (new DemandOcrService())->textFromImage(__FILE__);
putenv('DEMAND_OCR_CMD=' . ($oldOcrCmd === false ? '' : $oldOcrCmd));
putenv('DEMAND_PDFTOPPM_BIN=' . ($oldTopdf === false ? '' : $oldTopdf));
@unlink($fakeOcrScript);
dc_check('可插拔 OCR 适配器', !$ocrDisabledEnabled && $ocrDisabledBlocked && $ocrFake === 'OCR-PART,3');
$defaultOcr = new DemandOcrService();
dc_check('Windows 自带 OCR 默认可用', PHP_OS_FAMILY !== 'Windows' || ($defaultOcr->enabled() && str_contains(implode(' ', $defaultOcr->command()), 'windows-ocr.ps1')));
$ocrRealOk = true;
if (PHP_OS_FAMILY === 'Windows' && function_exists('imagettftext') && is_file('C:\\Windows\\Fonts\\arial.ttf')) {
    $realImage = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'demand-ocr-real-' . bin2hex(random_bytes(4)) . '.png';
    $im = imagecreatetruecolor(760, 120);
    $white = imagecolorallocate($im, 255, 255, 255);
    $black = imagecolorallocate($im, 0, 0, 0);
    imagefilledrectangle($im, 0, 0, 760, 120, $white);
    imagettftext($im, 28, 0, 20, 70, $black, 'C:\\Windows\\Fonts\\arial.ttf', 'PART-OCR-1 100 1.50 TE');
    imagepng($im, $realImage);
    imagedestroy($im);
    try { $ocrRealText = (new DemandOcrService())->textFromImage($realImage); $ocrRealOk = str_contains($ocrRealText, 'PART-OCR'); } catch (Throwable) { $ocrRealOk = false; }
    @unlink($realImage);
}
dc_check('Windows OCR 真实图片识别', $ocrRealOk);
$ocrPdfOk = true;
if (PHP_OS_FAMILY === 'Windows') {
    try {
        $ocrPdfText = (new DemandOcrService())->textFromPdf(dirname(__FILE__) . DIRECTORY_SEPARATOR . 'fixtures' . DIRECTORY_SEPARATOR . 'scanned-demand.pdf');
        $ocrPdfOk = str_contains($ocrPdfText, 'PART-OCR');
    } catch (Throwable) { $ocrPdfOk = false; }
}
dc_check('Windows OCR 扫描 PDF 识别', $ocrPdfOk);
$ocrText = "料号       数量   单价   品牌\nPART-OCR-1  100   1.50   TE\nPART-OCR-2  200   2.00   MOLEX";
$ocrCsv = (new DemandOcrTableParser())->toCsv($ocrText, '扫描件.pdf');
$ocrParsed = $ocrCsv !== null ? $importer->parse($ocrCsv) : [];
dc_check('OCR 表格结构化', ($ocrParsed['groups'][0]['lines'][0]['material_part'] ?? '') === 'PART-OCR-1' && (float) ($ocrParsed['groups'][0]['lines'][0]['quantity'] ?? 0) === 100.0 && (float) ($ocrParsed['groups'][0]['lines'][1]['target_price'] ?? 0) === 2.0);
$bulkCsv = "需求标题,料号,数量,目标单价,技术规格,品质要求,交期\n";
for ($i = 1; $i <= 500; $i++) { $bulkCsv .= '批量500需求,PART-' . $i . ',10,1.0,规格' . $i . ',品质,2026-12-31' . "\n"; }
$bulkStart = microtime(true);
$bulk = $importer->parse($bulkCsv);
$bulkElapsed = microtime(true) - $bulkStart;
dc_check('500+ 行解析与合并', ($bulk['rows'] ?? 0) === 500 && count($bulk['groups'] ?? []) === 1 && count($bulk['groups'][0]['lines'] ?? []) === 500 && $bulkElapsed < 5.0);
$bulkImportStart = microtime(true);
$bulkImport = $importer->import($bulkCsv, $viewer, 'bulk-500.csv');
$bulkImportElapsed = microtime(true) - $bulkImportStart;
$bulkLineCount = (int) $pdo->query("SELECT COUNT(*) FROM sc_rfq_line WHERE rfq_no='" . (string) ($bulkImport['rfqs'][0] ?? '') . "'")->fetchColumn();
dc_check('500+ 行一次性导入生成需求', ($bulkImport['created'] ?? 0) === 1 && ($bulkImport['rows'] ?? 0) === 500 && $bulkLineCount === 500 && $bulkImportElapsed < 10.0);
$overCsv = "需求标题,料号,数量,目标单价\n";
for ($i = 1; $i <= 2001; $i++) { $overCsv .= '超限需求,PART-' . $i . ',10,1.0' . "\n"; }
$over = $importer->parse($overCsv);
dc_check('超过 2000 行拒绝解析', ($over['groups'] ?? null) === [] && str_contains((string) ($over['errors'][0] ?? ''), '2000'));
$maxCsv = "需求标题,料号,数量,目标单价\n";
for ($i = 1; $i <= 2000; $i++) { $maxCsv .= '上限需求,PART-MAX-' . $i . ',1,1.0' . "\n"; }
$maxStart = microtime(true);
$maxParsed = $importer->parse($maxCsv);
$maxElapsed = microtime(true) - $maxStart;
dc_check('2000 行边界解析', ($maxParsed['rows'] ?? 0) === 2000 && count($maxParsed['groups'][0]['lines'] ?? []) === 2000 && $maxElapsed < 10.0);
$noSpecCsv = "需求标题,料号,数量,目标单价\n无规格文档,PART-NOSPEC,5,2.0";
$noSpecImport = $importer->import($noSpecCsv, $viewer, 'nospec.csv');
$noSpecProfile = $pdo->query("SELECT spec_json FROM sc_demand_profile WHERE rfq_no='" . (string) ($noSpecImport['rfqs'][0] ?? '') . "'")->fetch(PDO::FETCH_ASSOC);
dc_check('文档缺规格/品质自动兜底', ($noSpecImport['created'] ?? 0) === 1 && ($noSpecImport['failed'] ?? 1) === 0 && ($noSpecProfile['spec_json'] ?? '') !== '');
$errorCsv = (new DemandImportErrorExportService())->csv(['第 2 行数量必须大于 0', '第 9 行料号重复']);
dc_check('导入错误行 CSV 导出', str_starts_with($errorCsv, "\xEF\xBB\xBF") && str_contains($errorCsv, '错误内容') && str_contains($errorCsv, '第 2 行数量必须大于 0') && str_contains($errorCsv, '第 9 行料号重复'));
$dedupeCsv = "需求标题,料号,数量,目标单价,技术规格,品质要求\n去重需求,PART-DUP,10,1.5,规格D,品质D\n去重需求,PART-DUP,20,1.5,规格D,品质D";
$parsedDedupe = $importer->parse($dedupeCsv);
dc_check('同需求重复物料行合并', ($parsedDedupe['merged'] ?? 0) === 1 && count($parsedDedupe['groups'][0]['lines'] ?? []) === 1 && (float) ($parsedDedupe['groups'][0]['lines'][0]['quantity'] ?? 0) === 30.0);
$nonStandardCsv = "采购单号;物料编码;物料名称;厂商;封装形式;规格参数;采购数量;含税单价;需求交期\n非标准表头需求;PART-ALT;连接器;TE;DIP-4;4Pin/5A;8;2.8;2026-12-25";
$parsedNonStandard = $importer->parse($nonStandardCsv);
$nonStdLine = $parsedNonStandard['groups'][0]['lines'][0] ?? [];
dc_check('非标准表头/分号分隔兼容', ($parsedNonStandard['rows'] ?? 0) === 1 && ($nonStdLine['material_part'] ?? '') === 'PART-ALT' && ($nonStdLine['brand'] ?? '') === 'TE' && (float) ($nonStdLine['quantity'] ?? 0) === 8.0 && ($nonStdLine['need_date'] ?? '') === '2026-12-25');
$multiA = "需求标题,料号,数量,目标单价,技术规格,品质要求\n多文档需求,PART-M1,10,1.5,规格M,品质M";
$multiB = "需求标题,料号,数量,目标单价,技术规格,品质要求\n多文档需求,PART-M1,5,1.5,规格M,品质M\n多文档需求,PART-M2,20,2.0,规格M,品质M";
$multiMerged = DemandImportService::mergeCsvDocuments([$multiA, $multiB]);
$multiParsed = $importer->parse($multiMerged);
dc_check('多份需求文档合并解析', ($multiParsed['rows'] ?? 0) === 3 && count($multiParsed['groups'][0]['lines'] ?? []) === 2 && (float) ($multiParsed['groups'][0]['lines'][0]['quantity'] ?? 0) === 15.0);
$multiReorder = "料号,需求标题,目标单价,数量,技术规格,品质要求\nPART-M3,多文档需求,3.5,7,规格M,品质M";
$multiReorderParsed = $importer->parse(DemandImportService::mergeCsvDocuments([$multiA, $multiReorder]));
$reorderLine = $multiReorderParsed['groups'][0]['lines'][1] ?? [];
dc_check('多文档不同列序按表头对齐', ($reorderLine['material_part'] ?? '') === 'PART-M3' && (float) ($reorderLine['quantity'] ?? 0) === 7.0 && (float) ($reorderLine['target_price'] ?? 0) === 3.5);
$lineCsv = (new DemandLineExportService())->csv([['line_no' => 1, 'material_part' => 'PART-EXP', 'material_name' => '导出物料', 'brand' => 'TE', 'package_type' => 'DIP', 'params_text' => '5A', 'quantity' => 10, 'unit' => 'pcs', 'target_price' => 1.5, 'need_date' => '2026-12-20', 'note' => '']]);
dc_check('需求物料行 CSV 导出', str_starts_with($lineCsv, "\xEF\xBB\xBF") && str_contains($lineCsv, 'PART-EXP') && str_contains($lineCsv, '品牌') && str_contains($lineCsv, '目标单价'));
$pdo->exec("UPDATE sc_trade_credit_account SET score=720 WHERE buyer_id=7");
$draftCsv = "需求标题,料号,数量,目标单价,技术规格,品质要求\n草稿需求,PART-DRAFT,3,2.0,规格D,品质D";
$draftImport = $importer->import($draftCsv, $viewer, 'draft.csv', [], true);
$draftRfq = (string) ($draftImport['rfqs'][0] ?? '');
$draftProfile = $draftRfq !== '' ? $pdo->query("SELECT review_status FROM sc_demand_profile WHERE rfq_no='" . $draftRfq . "'")->fetch(PDO::FETCH_ASSOC) : [];
$submittedDraft = $draftRfq !== '' ? $service->submitDraft($draftRfq, $viewer) : [];
dc_check('批量导入草稿并提交审核', ($draftImport['draft'] ?? false) === true && ($draftProfile['review_status'] ?? '') === 'draft' && ($submittedDraft['review_status'] ?? '') === 'pending');
$draftCsv2 = "需求标题,料号,数量,目标单价,技术规格,品质要求\n草稿需求B,PART-DRAFT2,4,2.0,规格D,品质D";
$draftImport2 = $importer->import($draftCsv2, $viewer, 'draft2.csv', [], true);
$batchSubmit = $service->submitDraftBatch([(string) ($draftImport2['rfqs'][0] ?? ''), 'RFQ-NOT-EXIST'], $viewer);
dc_check('批量提交草稿单条失败不阻断', ($batchSubmit['submitted'] ?? 0) === 1 && count($batchSubmit['errors'] ?? []) === 1);
$jobCsv = "需求标题,料号,数量,目标单价,技术规格,品质要求\n异步任务需求,PART-JOB,2,3.0,规格J,品质J";
$jobService = new DemandImportJobService($pdo, $service);
$chunkCsv = "需求标题,料号,数量,目标单价\n";
for ($i = 1; $i <= 5; $i++) { $chunkCsv .= '拆分需求,PART-CHUNK-' . $i . ',1,1.0' . "\n"; }
$chunkIds = $jobService->enqueueChunks($chunkCsv, $viewer, 'chunk.csv', [], false, 2);
dc_check('超过 2000 行自动拆分任务', count($chunkIds) === 3 && count($jobService->recent((int) $viewer['id'], 10)) >= 3);
$chunkDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'demand-chunk-' . bin2hex(random_bytes(4));
$chunkUpload = new DemandChunkUploadService($pdo, $service, $chunkDir);
$uploadId = bin2hex(random_bytes(16));
$chunkCsvText = "需求标题,料号,数量,目标单价\n分片需求,PART-CHUNK-UPLOAD,8,2.0\n";
$chunkUpload->append($uploadId, 0, 2, substr($chunkCsvText, 0, 20));
$resumeStatus = $chunkUpload->status($uploadId);
$lastChunk = $chunkUpload->append($uploadId, 1, 2, substr($chunkCsvText, 20));
$completedJobs = $chunkUpload->complete($uploadId, 'chunk-upload.csv', $viewer);
dc_check('大文件分片上传拼装入队', !empty($lastChunk['complete']) && count($completedJobs) === 1 && (string) ($jobService->find((int) $completedJobs[0], (int) $viewer['id'])['status'] ?? '') === 'queued' && !is_dir($chunkDir . DIRECTORY_SEPARATOR . $uploadId));
dc_check('分片上传断点状态', ($resumeStatus['received'] ?? 0) === 1 && ($resumeStatus['indices'] ?? []) === [0]);
$staleUploadId = bin2hex(random_bytes(16));
$staleDir = $chunkDir . DIRECTORY_SEPARATOR . $staleUploadId;
mkdir($staleDir, 0700, true);
file_put_contents($staleDir . DIRECTORY_SEPARATOR . 'chunk-0.part', 'stale');
touch($staleDir, time() - 86400 * 2);
touch($staleDir . DIRECTORY_SEPARATOR . 'chunk-0.part', time() - 86400 * 2);
$cleaned = $chunkUpload->cleanupStale(24);
dc_check('分片上传僵尸目录清理', $cleaned >= 1 && !is_dir($staleDir));
$cancelId = $jobService->enqueue("需求标题,料号,数量,目标单价\n取消任务,PART-CANCEL,1,1.0", $viewer, 'cancel.csv');
$cancelled = $jobService->cancel($cancelId, (int) $viewer['id']);
$cancelAgainBlocked = false;
try { $jobService->cancel($cancelId, (int) $viewer['id']); } catch (Throwable) { $cancelAgainBlocked = true; }
dc_check('导入任务取消', (string) ($cancelled['status'] ?? '') === 'cancelled' && $cancelAgainBlocked);
$jobId = $jobService->enqueue($jobCsv, $viewer, 'async.csv');
$jobRun = $jobService->run($jobId, (int) $viewer['id']);
$jobRow = $jobService->find($jobId, (int) $viewer['id']);
dc_check('需求文档异步导入任务', ($jobRun['status'] ?? '') === 'done' && (int) ($jobRow['batch_id'] ?? 0) > 0 && (int) ($jobRow['result']['created'] ?? 0) === 1);
dc_check('导入任务进度记录', (int) ($jobRow['progress_total'] ?? 0) >= 1 && (int) ($jobRow['progress'] ?? 0) === (int) ($jobRow['progress_total'] ?? -1));
$pdo->prepare("UPDATE sc_demand_import_job SET status='failed',error_text='模拟失败' WHERE id=?")->execute([$jobId]);
$retryJob = $jobService->retry($jobId, (int) $viewer['id']);
$recentJobs = $jobService->recent((int) $viewer['id'], 5);
dc_check('导入任务失败重试与列表', ($retryJob['status'] ?? '') === 'queued' && count($recentJobs) >= 1 && (int) ($recentJobs[0]['id'] ?? 0) === $jobId);
$jobStats = $jobService->stats((int) $viewer['id']);
dc_check('导入任务统计', ($jobStats['queued'] ?? 0) >= 1 && array_key_exists('done', $jobStats) && array_key_exists('rows', $jobStats));
$pdo->prepare("UPDATE sc_demand_import_job SET status='failed',attempts=3,error_text='次数用尽' WHERE id=?")->execute([$jobId]);
$retryBlocked = false;
try { $jobService->retry($jobId, (int) $viewer['id']); } catch (Throwable) { $retryBlocked = true; }
dc_check('导入任务重试次数上限', $retryBlocked && (int) ($jobService->find($jobId, (int) $viewer['id'])['attempts'] ?? 0) === 3);
$staleId = $jobService->enqueue("需求标题,料号,数量,目标单价,技术规格,品质要求\n僵尸任务,PART-STALE,1,1.0,S,Q", $viewer, 'stale.csv');
$pdo->prepare("UPDATE sc_demand_import_job SET status='running',started_at='2020-01-01 00:00:00' WHERE id=?")->execute([$staleId]);
$recovered = $jobService->recoverStale(15);
dc_check('导入任务僵尸状态回收', $recovered >= 1 && (string) ($jobService->find($staleId, (int) $viewer['id'])['status'] ?? '') === 'queued');
$quality = (new DemandImportAnalyticsService($pdo))->summary((int) $viewer['id'], 30);
dc_check('需求导入质量报表', ($quality['batches'] ?? 0) >= 1 && ($quality['rows'] ?? 0) >= 1 && ($quality['groups'] ?? 0) >= 1 && is_array($quality['top_errors'] ?? null));
$mappedCsv = "A,B,C,D\n映射需求,MAP-1,12,3.4";
$parsedMapped = $importer->parse($mappedCsv, ['title' => 0, 'material_part' => 1, 'quantity' => 2, 'target_price' => 3]);
dc_check('未知表头手工列映射', count($parsedMapped['groups']) === 1 && ($parsedMapped['groups'][0]['title'] ?? '') === '映射需求' && ($parsedMapped['groups'][0]['lines'][0]['material_part'] ?? '') === 'MAP-1' && (float) ($parsedMapped['groups'][0]['lines'][0]['quantity'] ?? 0) === 12.0);
$mappingService = new DemandImportMappingService($pdo);
$savedMapping = $mappingService->save(7, '测试映射', ['title' => 0, 'material_part' => 1, 'quantity' => 2, 'target_price' => 3], ['A', 'B', 'C', 'D']);
$mappingList = $mappingService->listFor(7);
$mappingFound = $mappingService->find(7, (int) $savedMapping['id']);
dc_check('列映射配置保存与复用', ($savedMapping['name'] ?? '') === '测试映射' && count($mappingList) === 1 && ($mappingFound['mapping']['material_part'] ?? -1) === 1);
$docxPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'demand-doc-' . bin2hex(random_bytes(4)) . '.docx';
$docx = new ZipArchive();
$docx->open($docxPath, ZipArchive::CREATE);
$docx->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/></Types>');
$docx->addFromString('word/document.xml', '<?xml version="1.0" encoding="UTF-8"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:tbl>'
    . '<w:tr><w:tc><w:p><w:r><w:t>料号</w:t></w:r></w:p></w:tc><w:tc><w:p><w:r><w:t>物料名称</w:t></w:r></w:p></w:tc><w:tc><w:p><w:r><w:t>数量</w:t></w:r></w:p></w:tc><w:tc><w:p><w:r><w:t>单位</w:t></w:r></w:p></w:tc><w:tc><w:p><w:r><w:t>目标单价</w:t></w:r></w:p></w:tc><w:tc><w:p><w:r><w:t>到货日期</w:t></w:r></w:p></w:tc></w:tr>'
    . '<w:tr><w:tc><w:p><w:r><w:t>PART-DOCX</w:t></w:r></w:p></w:tc><w:tc><w:p><w:r><w:t>文档连接器</w:t></w:r></w:p></w:tc><w:tc><w:p><w:r><w:t>10</w:t></w:r></w:p></w:tc><w:tc><w:p><w:r><w:t>pcs</w:t></w:r></w:p></w:tc><w:tc><w:p><w:r><w:t>2.5</w:t></w:r></w:p></w:tc><w:tc><w:p><w:r><w:t>2026-12-20</w:t></w:r></w:p></w:tc></w:tr>'
    . '</w:tbl></w:body></w:document>');
$docx->close();
$docxCsv = (new DemandDocumentReader())->toCsv($docxPath, 'DOCX需求.docx');
$parsedDocx = $importer->parse($docxCsv);
@unlink($docxPath);
dc_check('DOCX 需求表格解析', count($parsedDocx['groups']) === 1 && ($parsedDocx['groups'][0]['lines'][0]['material_part'] ?? '') === 'PART-DOCX' && ($parsedDocx['groups'][0]['lines'][0]['quantity'] ?? 0) === 10.0);
$txtLines = ['文档需求A'];
for ($i = 1; $i <= 45; $i++) { $txtLines[] = 'PART-' . str_pad((string) $i, 4, '0', STR_PAD_LEFT) . ' 数量 ' . ($i * 10) . ' 目标价 1.5'; }
$txtPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'demand-text-' . bin2hex(random_bytes(4)) . '.txt';
file_put_contents($txtPath, implode("\n", $txtLines));
$txtCsv = (new DemandDocumentReader())->toCsv($txtPath, '客户需求.txt');
$parsedTxt = $importer->parse($txtCsv);
@unlink($txtPath);
dc_check('TXT 需求文档 AI 分块解析', count($parsedTxt['groups']) === 1 && count($parsedTxt['groups'][0]['lines']) === 45);
$pdfPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'demand-pdf-' . bin2hex(random_bytes(4)) . '.pdf';
file_put_contents($pdfPath, "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n2 0 obj\n<< /Type /Pages /Kids [] /Count 0 >>\nendobj\n4 0 obj\n<< /Length 70 >>\nstream\nBT /F1 12 Tf 72 720 Td (PART-PDF-1 qty 10 pcs price 1.5) Tj ET\nendstream\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n");
$pdfCsv = (new DemandDocumentReader())->toCsv($pdfPath, '客户PDF需求.pdf');
$parsedPdf = $importer->parse($pdfCsv);
@unlink($pdfPath);
dc_check('PDF 文本层解析', ($parsedPdf['groups'][0]['lines'][0]['material_part'] ?? '') === 'PART-PDF-1' && (float) ($parsedPdf['groups'][0]['lines'][0]['quantity'] ?? 0) === 10.0);
$largeCsv = "需求标题,料号,数量,目标单价\n大批次,"
    . implode("\n大批次,", array_map(static fn (int $i): string => 'BULK-' . $i . ',1,0.01', range(1, 600)));
$parsedLarge = $importer->parse($largeCsv);
dc_check('600 行需求批量解析', ($parsedLarge['rows'] ?? 0) === 600 && count($parsedLarge['groups'][0]['lines'] ?? []) === 600);
$pdo->exec("UPDATE sc_trade_credit_account SET score=720 WHERE buyer_id=7");
$largeImportCsv = "需求标题,料号,数量,目标单价,技术规格,品质要求\n超大批次,"
    . implode("\n超大批次,", array_map(static fn (int $i): string => 'LARGE-' . $i . ',1,0.01,批量规格,批量品质', range(1, 501)));
$largeImport = $importer->import($largeImportCsv, $viewer, 'large.csv');
$largeRfq = (string) ($largeImport['rfqs'][0] ?? '');
$largeLineCount = $largeRfq !== '' ? (int) $pdo->query("SELECT COUNT(*) FROM sc_rfq_line WHERE rfq_no='" . $largeRfq . "'")->fetchColumn() : 0;
dc_check('500+ 行批量发布闭环', ($largeImport['created'] ?? 0) === 1 && ($largeImport['rows'] ?? 0) === 501 && $largeLineCount === 501);
dc_check('批量导入需求并审计', $imported['created'] === 2 && $imported['failed'] === 0 && (int) $pdo->query('SELECT COUNT(*) FROM sc_demand_import_batch')->fetchColumn() >= 1);
$batchCountBefore = (int) $pdo->query('SELECT COUNT(*) FROM sc_demand_import_batch')->fetchColumn();
$repeatImport = $importer->import($csv, $viewer, 'demo-repeat.csv');
$batchCountAfter = (int) $pdo->query('SELECT COUNT(*) FROM sc_demand_import_batch')->fetchColumn();
dc_check('重复上传同一需求文档幂等', ($repeatImport['idempotent'] ?? false) === true && ($repeatImport['created'] ?? -1) === 0 && (int) ($repeatImport['batch_id'] ?? 0) === (int) ($imported['batch_id'] ?? 0) && $batchCountAfter === $batchCountBefore);
$dashboard = (new DemandDashboardService($pdo))->dashboard();
dc_check('需求经营驾驶舱', (int) ($dashboard['summary']['demand_count'] ?? 0) >= 1 && (float) ($dashboard['summary']['estimated_total'] ?? 0) > 0 && ($dashboard['categories'] ?? []) !== []);
dc_check('驾驶舱漏斗与趋势', ($dashboard['funnel']['published'] ?? 0) >= 1 && ($dashboard['series'] ?? []) !== []);
$recommendation = (new DemandRecommendationService($pdo))->recommendations();
dc_check('推荐引擎指标与排序', (int) ($recommendation['metrics']['demand_count'] ?? 0) >= 1 && ($recommendation['recommendations'] ?? []) !== [] && ($recommendation['recommendations'][0]['score'] >= $recommendation['recommendations'][1]['score']));
$filteredDashboard = (new DemandDashboardService($pdo))->dashboard(['category' => 'connector']);
dc_check('驾驶舱筛选与导出', (int) ($filteredDashboard['summary']['demand_count'] ?? 0) >= 1 && (new DemandDashboardService($pdo))->exportRows(['category' => 'connector']) !== []);

$batchRfq = (string) ($imported['rfqs'][0] ?? '');
$service->review($batchRfq, 'approved', '批量导入人工放行', ['id' => 1, 'role' => 'admin'], true);
$service->claim($batchRfq, '批量承接', ['id' => 9, 'name' => '华强北供应链', 'role' => 'seller']);
$batchQuote = $service->quote($batchRfq, ['supplier_code' => 'SUP-HQ', 'price_1' => '2.40', 'price_2' => '0.48'], ['id' => 9, 'name' => '华强北供应链', 'role' => 'seller']);
$award = (new DemandAwardService($pdo))->award($batchRfq, (string) ($batchQuote['quote']['quote_no'] ?? ''), $viewer);
dc_check('授标执行生成合同与订单', (string) ($award['contract']['contract_no'] ?? '') !== '' && (string) ($award['order']['order_no'] ?? '') !== '' && $repo->findDemand($batchRfq)['rfq']['status'] === 'awarded');
$pdo->prepare("INSERT INTO sc_trade_payment (payment_no,order_no,buyer_id,channel,amount,currency,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?)")
    ->execute(['PAY-AWD-TEST', (string) $award['order']['order_no'], 7, 'sandbox', 336, 'CNY', 'captured', date('Y-m-d H:i:s'), date('Y-m-d H:i:s')]);
$financeMatch = (new DemandFinanceMatchService($pdo))->match($batchRfq);
dc_check('财务多单匹配', ($financeMatch['status'] ?? '') === 'matched' && (float) ($financeMatch['payment_amount'] ?? 0) === 336.0);
$billing = new DemandBillingService($pdo);
$bills = $billing->syncFromDemand($batchRfq);
$financeRole = ['id' => 1, 'role' => 'finance', 'name' => '财务'];
$billing->issue((string) ($bills[0]['bill_no'] ?? ''), $financeRole);
$billing->registerInvoice((string) ($bills[0]['bill_no'] ?? ''), 'INV-DEMAND-1', '测试企业', '91310000TEST', $financeRole);
$billing->syncPayments((string) ($bills[0]['bill_no'] ?? ''), $financeRole);
$billAfter = $billing->find((string) ($bills[0]['bill_no'] ?? ''));
dc_check('账单开票与支付闭环', ($billAfter['status'] ?? '') === 'paid' && ($billAfter['invoice_no'] ?? '') === 'INV-DEMAND-1' && (float) ($billAfter['paid_amount'] ?? 0) === 336.0);
$arAp = new DemandArApService($pdo);
$arList = $arAp->syncBuyer(7);
$billNo = (string) ($bills[0]['bill_no'] ?? '');
$ledgerBefore = (int) $pdo->query('SELECT COUNT(*) FROM ledger_entry')->fetchColumn();
$arAp->recordReceipt($billNo, 100, $financeRole, '首款');
$arAp->recordReceivableAdjustment($billNo, 20, 'refund', $financeRole, '部分退款');
$arAp->payPayable($billNo, 336, $financeRole, '付供应商');
$arAp->remind($billNo, $financeRole);
$ledgerAfter = (int) $pdo->query('SELECT COUNT(*) FROM ledger_entry')->fetchColumn();
$aging = $arAp->aging(7);
$arAfter = $pdo->query("SELECT received_amount,status FROM sc_demand_receivable WHERE bill_no='" . $billNo . "'")->fetch(PDO::FETCH_ASSOC);
$apRow = $pdo->query("SELECT * FROM sc_demand_payable WHERE bill_no='" . $billNo . "'")->fetch(PDO::FETCH_ASSOC);
dc_check('应收应付子账部分收款/退款/付款', ($arList ?? []) !== [] && (float) ($arAfter['received_amount'] ?? 0) === 80.0 && ($arAfter['status'] ?? '') === 'partial' && (string) ($apRow['status'] ?? '') === 'settled' && (float) ($apRow['paid_amount'] ?? 0) === 336.0);
dc_check('应收总账凭证/账龄/催收', $ledgerAfter >= $ledgerBefore + 6 && (float) ($aging['current'] ?? 0) > 0 && (int) $pdo->query("SELECT COUNT(*) FROM sc_demand_notification WHERE notice_type='ar_reminder'")->fetchColumn() >= 1);
$invoiceService = new DemandInvoiceService($pdo);
$blue = $invoiceService->issue($billNo, 'INV-DEMAND-2', '测试企业', '91310000TEST', $financeRole);
$red = $invoiceService->red('INV-DEMAND-2', '退货红冲', $financeRole);
$voidInvoice = $invoiceService->issue($billNo, 'INV-DEMAND-3', '测试企业', '91310000TEST', $financeRole);
$invoiceService->void('INV-DEMAND-3', '开票错误', $financeRole);
$refundedBill = $invoiceService->refund($billNo, 50, '部分退款', $financeRole);
$allocationService = new DemandPaymentAllocationService($pdo);
$allocations = $allocationService->syncBuyer(7);
$gl = new DemandGlService($pdo);
$trial = $gl->trialBalance();
$reconcile = $gl->reconcileArAp(7);
$period = date('Y-m');
$closedPeriod = $gl->closePeriod($period, $financeRole);
dc_check('发票红冲/作废/部分退款', ($blue['invoice_no'] ?? '') === 'INV-DEMAND-2' && (string) ($red['invoice_type'] ?? '') === 'red' && (float) ($red['amount'] ?? 0) < 0 && (string) ($voidInvoice['status'] ?? '') === 'issued');
dc_check('支付核销/试算平衡/AR-AP 对账/期间结账', ($allocations ?? []) !== [] && !empty($trial['balanced']) && !empty($reconcile['clean']) && !empty($closedPeriod['closed']));
$lockedLedger = false;
try {
    (new PdoLedgerRepository($pdo))->post('lock-test-' . time(), 'test', 'lock', [['account_id' => 1, 'debit' => 1, 'credit' => 0], ['account_id' => 4, 'debit' => 0, 'credit' => 1]]);
} catch (RuntimeException) { $lockedLedger = true; }
$reopenRequest = $gl->requestReopen($period, '测试反结账', $financeRole);
$reopenDecision = $gl->decideReopen((int) ($reopenRequest['id'] ?? 0), true, ['id' => 1, 'role' => 'admin', 'name' => '管理员']);
dc_check('期间锁定/反结账审批', $lockedLedger && ($reopenDecision['status'] ?? '') === 'approved' && $gl->periodStatus($period)['status'] === 'open');
$pdo->prepare('INSERT INTO sc_trade_credit_account (account_no,buyer_id,buyer_name,credit_limit,used_amount,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?)')
    ->execute(['CA-DEMAND-TEST', 8, '测试采购商', 500, 0, 'active', date('Y-m-d H:i:s'), date('Y-m-d H:i:s')]);
$creditService = new DemandCreditControlService($pdo);
$creditCheck = $creditService->check(8, 800);
$badDebt = $creditService->badDebtProvision(7);
$bankService = new DemandBankReconcileService($pdo);
$bankService->import([
    ['bank_ref' => 'BANK-IN-336', 'amount' => 336, 'direction' => 'in', 'occurred_at' => date('Y-m-d')],
    ['bank_ref' => 'BANK-IN-999', 'amount' => 999, 'direction' => 'in', 'occurred_at' => date('Y-m-d')],
]);
$bankResult = $bankService->reconcile(true);
$automation = (new DemandAutomationRunner($pdo))->run(true, 7);
dc_check('信用额度拦截/坏账准备', ($creditCheck['allowed'] ?? true) === false && (float) ($badDebt['provision'] ?? 0) > 0 && $creditService->overview(7)['overdue'] >= 0);dc_check('银行流水自动对账/差异池/自动化', ($bankResult['matched'] ?? 0) === 1 && ($bankResult['exceptions'] ?? 0) === 1 && ($automation['execute'] ?? false) === true);
$pdo->prepare('INSERT INTO sc_trade_payment (payment_no,order_no,buyer_id,channel,amount,currency,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?)')
    ->execute(['PAY-FUZZY', 'SO-FUZZY', 7, 'sandbox', 123.45, 'CNY', 'captured', date('Y-m-d H:i:s'), date('Y-m-d H:i:s')]);
$bankService->import([['bank_ref' => 'BANK-IN-FUZZY', 'amount' => 123.44, 'direction' => 'in', 'occurred_at' => date('Y-m-d')]]);
$fuzzyResult = $bankService->reconcile(true);
$fuzzyNote = (string) $pdo->query("SELECT note FROM sc_demand_bank_statement WHERE bank_ref='BANK-IN-FUZZY'")->fetchColumn();
$exceptions = $bankService->exceptions();
$bankService->assignException((int) ($exceptions[0]['id'] ?? 0), 1);
$bankService->resolveException((int) ($exceptions[0]['id'] ?? 0), '人工确认差异', $financeRole);
$badDebtService = new DemandBadDebtService($pdo);
$provision = $badDebtService->post($period, 7, $financeRole);
$reversedProvision = $badDebtService->reverse((int) ($provision['id'] ?? 0), $financeRole);
$scheduler = new DemandAutomationScheduler($pdo);
$scheduledRun = $scheduler->run('test', true, 7, 1);
$runRows = $scheduler->recent(5);
dc_check('银行模糊匹配/差异池处理', ($fuzzyResult['matched'] ?? 0) === 1 && str_contains($fuzzyNote, 'auto:fuzzy') && ($reversedProvision['status'] ?? '') === 'reversed' && $badDebtService->find((int) ($provision['id'] ?? 0))['status'] === 'reversed');
dc_check('自动化调度/运行日志', ($scheduledRun['status'] ?? '') === 'success' && $runRows !== [] && $scheduler->recent(1)[0]['status'] === 'success');
$pdo->prepare("INSERT INTO sc_demand_automation_lock (lock_name,owner_run_no,acquired_at,expires_at) VALUES ('demand-automation','LOCK-TEST',?,?)")->execute([date('Y-m-d H:i:s'), date('Y-m-d H:i:s', time() + 300)]);
$lockedRun = $scheduler->run('locked-test', true, 7, 1);
dc_check('自动化并发锁', ($lockedRun['status'] ?? '') === 'skipped');
$pdo->prepare("UPDATE sc_demand_automation_lock SET released_at=? WHERE owner_run_no='LOCK-TEST'")->execute([date('Y-m-d H:i:s')]);
$automationMonitor = (new DemandAutomationMonitorService($pdo))->overview(50);
dc_check('自动化运行监控', ($automationMonitor['total'] ?? 0) >= 1 && ($automationMonitor['success'] ?? 0) >= 1 && ($automationMonitor['last'] ?? null) !== null);
$retryRun = $scheduler->retry((string) ($scheduledRun['run_no'] ?? ''), 1);
dc_check('自动化失败重试', ($retryRun['status'] ?? '') === 'success' && str_starts_with((string) ($retryRun['run_no'] ?? ''), 'AUTO-'));
foreach ([1, 2, 3] as $i) {
    $pdo->prepare("INSERT INTO sc_demand_automation_run (run_no,trigger_type,status,started_at,duration_ms,metrics_json,error_message) VALUES (?, 'test', 'failed', ?, 1, '{}', '模拟失败')")
        ->execute(['AUTO-FAIL-' . $i, date('Y-m-d H:i:s')]);
}
$failureStreak = (new DemandAutomationMonitorService($pdo))->consecutiveFailures();
dc_check('自动化连续失败告警', $failureStreak >= 3);
$refundGuardFailed = false;
try { PaymentProviderResultGuard::assertRefundAccepted('alipay', ['alipay_trade_refund_response' => ['code' => '40004', 'sub_msg' => '业务失败']]); } catch (Throwable) { $refundGuardFailed = true; }
$refundGuardOk = false;
try { PaymentProviderResultGuard::assertRefundAccepted('wechat', ['status' => 'PROCESSING']); $refundGuardOk = true; } catch (Throwable) {}
dc_check('支付退款业务结果守卫', $refundGuardFailed && $refundGuardOk);
$routeDecisionService = new PaymentRouteDecisionService($pdo);
$routeDecisionId = $routeDecisionService->record('BILL-ROUTE-TEST', 'alipay', 100, ['provider' => 'alipay', 'score' => 95]);
$routeDecisions = $routeDecisionService->recent(5);
dc_check('支付智能路由留痕', $routeDecisionId > 0 && ($routeDecisions[0]['provider'] ?? '') === 'alipay');
$lifecycleService = new LegacyPartLifecycleService($pdo);
$lifecycleSaved = $lifecycleService->save('LM358DR', 'eol', 'LM358DR-G4', '原厂停产', ['id' => 1, 'role' => 'admin']);
$lifecycleMap = $lifecycleService->mapFor(['LM358DR', 'UNKNOWN-PART']);
dc_check('旧库料号生命周期', ($lifecycleSaved['lifecycle_status'] ?? '') === 'eol' && ($lifecycleMap['LM358DR']['replacement_part_no'] ?? '') === 'LM358DR-G4' && count($lifecycleMap) === 1);
$lifecycleImport = $lifecycleService->importCsv("part_number,status,replacement,note\nNTC10K,eol,NTC10K-B,停产\nBAD,bogus,,", ['id' => 1, 'role' => 'admin']);
dc_check('旧库生命周期CSV导入', ($lifecycleImport['imported'] ?? 0) === 1 && ($lifecycleImport['skipped'] ?? 0) === 1);
$pdo->prepare("INSERT INTO sc_inventory_lot (material_part,quantity,status) VALUES (?,?, 'available')")->execute(['LM358DR', 100]);
$legacyInventory = (new LegacyPartInventoryService($pdo))->mapFor(['LM358DR', 'NONE']);
dc_check('旧库料号库存处置', (float) ($legacyInventory['LM358DR']['qty'] ?? 0) === 100.0 && count($legacyInventory) === 1);
$pdo->exec("INSERT INTO legacy_part (category_key,subcategory_key,part_number,component_name,description,package_type,value) VALUES ('resistor','chip','SRC-1','源料','x','0603','10K'),('resistor','chip','ALT-1','替代同封装','x','0603','10K'),('resistor','chip','ALT-2','替代异封装','x','0805','10K')");
$legacyAlternatives = (new LegacyPartAlternativeService($pdo))->recommend('SRC-1', 5);
dc_check('旧库替代料推荐', count($legacyAlternatives) === 2 && ($legacyAlternatives[0]['part_number'] ?? '') === 'ALT-1');
$pdo->exec("INSERT INTO sc_supplier_qualification (supplier_id,qualification_type,status,valid_until) VALUES (9,'ISO14001','valid','2020-01-01'),(9,'IATF16949','valid','" . date('Y-m-d', time() + 86400 * 10) . "')");
$supplierAlerts = (new SupplierQualificationAlertService($pdo))->scan(true);
dc_check('供应商资质到期提醒', ($supplierAlerts['expired'] ?? 0) >= 1 && ($supplierAlerts['near'] ?? 0) >= 1);
$pdo->prepare("INSERT INTO sc_inspection (lot_id,result,defect_code,quantity,created_at) VALUES (1,'fail','SOLDER',10,?)")->execute([date('Y-m-d H:i:s')]);
$qualityAlerts = (new QualityFailureAlertService($pdo))->scan(true);
dc_check('质检失败自动提醒', ($qualityAlerts['count'] ?? 0) >= 1 && !empty($qualityAlerts['notified']));
$feedbackService = new LegacyAlternativeFeedbackService($pdo);
$feedbackService->record('SRC-1', 'ALT-2', true, ['id' => 1, 'role' => 'buyer']);
$feedbackService->record('SRC-1', 'ALT-2', true, ['id' => 1, 'role' => 'buyer']);
$feedbackService->record('SRC-1', 'ALT-1', false, ['id' => 1, 'role' => 'buyer']);
$feedbackScores = $feedbackService->scores('SRC-1', ['ALT-1', 'ALT-2']);
dc_check('替代推荐反馈闭环', ($feedbackScores['ALT-2'] ?? 0) === 2 && ($feedbackScores['ALT-1'] ?? 0) === -1);
$feedbackStats = $feedbackService->stats('SRC-1');
dc_check('替代反馈统计', ($feedbackStats['useful'] ?? 0) === 2 && ($feedbackStats['useless'] ?? 0) === 1);
$feedbackTop = $feedbackService->top(10);
dc_check('替代反馈看板', $feedbackTop !== [] && ($feedbackTop[0]['source_part'] ?? '') === 'SRC-1');
$gwBill = 'BILL-GW-TEST';
$pdo->prepare("INSERT INTO sc_demand_billing (bill_no,rfq_no,contract_no,order_no,buyer_id,seller_name,amount,currency,tax_rate,tax_amount,status,paid_amount,due_date,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,0,?,?,?)")
    ->execute([$gwBill, $batchRfq, '', 'SO-GW-ALIPAY', 7, '模拟供应商', 100, 'CNY', 0.13, 11.5, 'issued', date('Y-m-d', time() + 86400 * 30), date('Y-m-d H:i:s'), date('Y-m-d H:i:s')]);
$pdo->prepare('INSERT INTO sc_demand_receivable (bill_no,rfq_no,buyer_id,order_no,amount,received_amount,status,due_date,created_at,updated_at) VALUES (?,?,?,?,?,0,\'open\',?,?,?)')
    ->execute([$gwBill, $batchRfq, 7, 'SO-GW-ALIPAY', 100, date('Y-m-d', time() + 86400 * 30), date('Y-m-d H:i:s'), date('Y-m-d H:i:s')]);
$gateway = new MockPaymentGatewayService($pdo);
$gwOrder = $gateway->createForBill($gwBill, 'alipay', $financeRole);
$gwPaid = $gateway->simulate((string) ($gwOrder['out_trade_no'] ?? ''), true);
$gwBillAfter = $billing->find($gwBill);
$gwAr = $pdo->query("SELECT received_amount FROM sc_demand_receivable WHERE bill_no='" . $gwBill . "'")->fetchColumn();
$gwNotify = (int) $pdo->query("SELECT COUNT(*) FROM sc_payment_gateway_notify WHERE signature_valid=1")->fetchColumn();
$gwReplay = $gateway->simulate((string) ($gwOrder['out_trade_no'] ?? ''), true);
$gwNotifyAfterReplay = (int) $pdo->query("SELECT COUNT(*) FROM sc_payment_gateway_notify WHERE signature_valid=1")->fetchColumn();
dc_check('支付回调重放幂等', !empty($gwReplay['duplicate']) && $gwNotifyAfterReplay === $gwNotify);
$gwRefund = $gateway->refund((string) ($gwOrder['out_trade_no'] ?? ''), 30, '测试部分退款', $financeRole);
$absBill = 'BILL-GW-ABS';
$pdo->prepare("INSERT INTO sc_demand_billing (bill_no,rfq_no,contract_no,order_no,buyer_id,seller_name,amount,currency,tax_rate,tax_amount,status,paid_amount,due_date,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,0,?,?,?)")
    ->execute([$absBill, $batchRfq, '', 'SO-GW-ABS', 7, '回调测试', 50, 'CNY', 0.13, 5.75, 'issued', date('Y-m-d', time() + 86400 * 30), date('Y-m-d H:i:s'), date('Y-m-d H:i:s')]);
putenv('PAYMENT_NOTIFY_BASE_URL=https://pay.example.test');
$absOrder = $gateway->createForBill($absBill, 'wechat', $financeRole);
putenv('PAYMENT_NOTIFY_BASE_URL');
$absRaw = json_decode((string) ($absOrder['raw_request'] ?? '{}'), true);
dc_check('支付回调绝对地址', str_starts_with((string) ($absRaw['notify_url'] ?? ''), 'https://pay.example.test/demands/pay/notify/'));
$wechatOrder = $gateway->createForBill('BILL-GW-TEST', 'wechat', $financeRole);
$unionPayOrder = $gateway->createForBill('BILL-GW-TEST', 'unionpay', $financeRole);
$invalidNotify = false;
try { $gateway->handleNotify('alipay', ['X-Mock-Alipay-Signature' => 'bad'], ['out_trade_no' => 'x', 'trade_status' => 'TRADE_SUCCESS']); } catch (RuntimeException) { $invalidNotify = true; }
dc_check('模拟支付宝支付/回调/退款/自动收款', (string) ($gwPaid['status'] ?? '') === 'paid' && (string) ($gwBillAfter['status'] ?? '') === 'paid' && (float) $gwAr === 100.0 && $gwNotify >= 1 && ($gwRefund['refund_no'] ?? '') !== '');dc_check('微信/银联模拟下单与伪造回调拦截', ($wechatOrder['out_trade_no'] ?? '') !== '' && ($unionPayOrder['out_trade_no'] ?? '') !== '' && $invalidNotify);
$wechatProvider = new MockWechatProvider();
$wechatNotify = $wechatProvider->notifyPayload(['out_trade_no' => 'WX-T', 'amount' => 1.23, 'trade_no' => 'T1']);
$wechatTampered = $wechatNotify['payload']; $wechatTampered['resource']['amount']['total'] = 999;
$unionProvider = new MockUnionPayProvider();
$unionNotify = $unionProvider->notifyPayload(['out_trade_no' => 'UP-T', 'amount' => 4.56, 'trade_no' => 'T2']);
$unionTampered = $unionNotify['payload']; $unionTampered['txnAmt'] = '999';
dc_check('微信/银联签名验签一致性', $wechatProvider->verifyNotify($wechatNotify['headers'], $wechatNotify['payload']) && !$wechatProvider->verifyNotify($wechatNotify['headers'], $wechatTampered) && $unionProvider->verifyNotify($unionNotify['headers'], $unionNotify['payload']) && !$unionProvider->verifyNotify($unionNotify['headers'], $unionTampered));
$routing = (new PaymentRoutingService($pdo))->choose(100, '');
dc_check('支付智能路由', in_array($routing['provider'] ?? '', ['alipay', 'wechat', 'unionpay'], true) && count((array) $routing['candidates']) === 3 && !empty($routing['auto']));

$splitRfq = (string) ($imported['rfqs'][1] ?? '');
$service->review($splitRfq, 'approved', '拆单测试审核', ['id' => 1, 'role' => 'admin'], true);
$service->claim($splitRfq, '拆单承接', ['id' => 9, 'name' => '华强北供应链', 'role' => 'seller']);
$splitQuote = $service->quote($splitRfq, ['supplier_code' => 'SUP-HQ', 'price_1' => '2.40', 'price_2' => '0.48'], ['id' => 9, 'name' => '华强北供应链', 'role' => 'seller']);
$splitDetail = $repo->findDemand($splitRfq);
$lineAwards = [];
foreach ($splitDetail['lines'] as $line) { $lineAwards[(int) $line['line_no']] = (string) $splitQuote['quote']['quote_no']; }
$split = (new DemandSplitAwardService($pdo))->award($splitRfq, $lineAwards, $viewer);
dc_check('行级拆单授标', ($split['groups'] ?? 0) === 1 && count($split['contracts'] ?? []) === 1 && (int) $pdo->query("SELECT COUNT(*) FROM sc_demand_award_allocation WHERE rfq_no='" . $splitRfq . "'")->fetchColumn() === 1);
$rollbackCsv = "需求标题,料号,数量,目标单价,技术规格,品质要求\n回滚测试需求,PART-R,10,1.5,规格R,品质R\n";
$rollbackImport = $importer->import($rollbackCsv, $viewer, 'rollback.csv');
$rollback = $importer->rollback((int) ($rollbackImport['batch_id'] ?? 0), $viewer);
dc_check('导入批次回滚审计', (int) ($rollback['rolled_back'] ?? 0) === 1 && (int) $pdo->query("SELECT COUNT(*) FROM sc_demand_import_item WHERE status='rolled_back'")->fetchColumn() >= 1);
$recStats = (new PdoDemandRecommendationEventRepository($pdo))->stats();
$recScores = (new PdoDemandRecommendationEventRepository($pdo))->supplierScores();
dc_check('匹配反馈事件与反馈分', ($recStats['claim'] ?? 0) >= 1 && ($recStats['quote'] ?? 0) >= 1 && ($recStats['award'] ?? 0) >= 1 && ($recScores[9] ?? 0) > 0);
$editCsv = "需求标题,料号,数量,目标单价,技术规格,品质要求\n批量编辑需求A,PART-E,10,1.5,规格E,品质E\n";
$editImport = $importer->import($editCsv, $viewer, 'edit.csv');
$batchView = $importer->batch((int) ($editImport['batch_id'] ?? 0), $viewer);
$batchUpdate = $importer->updateBatch((int) ($editImport['batch_id'] ?? 0), ['title' => '统一批量标题', 'category_key' => 'passive', 'deadline' => '2027-01-15'], $viewer);
$edited = $repo->findDemand((string) ($editImport['rfqs'][0] ?? ''));
dc_check('导入批次批量编辑', ($batchView['items'] ?? []) !== [] && ($batchUpdate['updated'] ?? 0) === 1 && $edited['rfq']['title'] === '统一批量标题' && $edited['profile']['category_key'] === 'passive' && $edited['rfq']['deadline'] === '2027-01-15');
$lineCsv = "需求标题,料号,数量,目标单价,技术规格,品质要求\n逐条编辑需求,PART-L,5,2.0,规格L,品质L\n";
$lineImport = $importer->import($lineCsv, $viewer, 'line-edit.csv');
$lineRfq = (string) ($lineImport['rfqs'][0] ?? '');
$linePreview = $importer->previewItems((int) ($lineImport['batch_id'] ?? 0), [$lineRfq => ['title' => '逐条编辑标题', 'deadline' => '2027-02-01']], $viewer);
$lineApply = $importer->applyItems((int) ($lineImport['batch_id'] ?? 0), [$lineRfq => ['title' => '逐条编辑标题', 'deadline' => '2027-02-01']], $viewer);
$lineEdited = $repo->findDemand($lineRfq);
dc_check('导入逐条编辑与差异预览', count($linePreview['diffs']) === 2 && $lineApply['updated'] === 2 && $lineEdited['rfq']['title'] === '逐条编辑标题' && $lineEdited['rfq']['deadline'] === '2027-02-01');
$lineNo = (int) ($lineEdited['lines'][0]['line_no'] ?? 0);
$lineChanges = [$lineRfq => [$lineNo => ['quantity' => '7', 'target_price' => '2.5']]];
$linePreview2 = $importer->previewLines((int) ($lineImport['batch_id'] ?? 0), $lineChanges, $viewer);
$lineApply2 = $importer->applyLines((int) ($lineImport['batch_id'] ?? 0), $lineChanges, $viewer);
$lineEdited2 = $repo->findDemand($lineRfq);
dc_check('导入物料行编辑与金额重算', count($linePreview2['diffs']) === 2 && $lineApply2['updated'] === 2 && (float) $lineEdited2['lines'][0]['quantity'] === 7.0 && (float) $lineEdited2['profile']['estimated_total'] === 17.5);
$experimentService = new DemandMatchingExperimentService($pdo);
$experiment = $experimentService->weightsFor(7);
$experimentService->assign((string) $created['rfq_no'], 7, $experiment['variant'], $experiment['weights']);
$service->recordRecommendationClick((string) $created['rfq_no'], 9, $viewer);
$recStatsAfter = (new PdoDemandRecommendationEventRepository($pdo))->stats();
dc_check('匹配 A/B 与点击反馈', ($experiment['variant'] ?? '') === 'A' && (int) $pdo->query('SELECT COUNT(*) FROM sc_demand_match_assignment')->fetchColumn() >= 1 && ($recStatsAfter['click'] ?? 0) >= 1);
$eventRepo = new PdoDemandRecommendationEventRepository($pdo);
for ($i = 0; $i < 20; $i++) {
    $experimentService->assign('RFQ-AB-A-' . $i, 100 + $i, 'A', $experiment['weights']);
    $experimentService->assign('RFQ-AB-B-' . $i, 200 + $i, 'B', $experiment['weights']);
    $eventRepo->record('RFQ-AB-A-' . $i, 9, 'exposure', 1, 50, 100 + $i, [], 'ab:a:exp:' . $i);
    $eventRepo->record('RFQ-AB-B-' . $i, 9, 'exposure', 1, 50, 200 + $i, ['variant' => 'B'], 'ab:b:exp:' . $i);
}
for ($i = 0; $i < 10; $i++) {
    $eventRepo->record('RFQ-AB-B-' . $i, 9, 'claim', 1, 50, 200 + $i, [], 'ab:b:claim:' . $i);
    $eventRepo->record('RFQ-AB-B-' . $i, 9, 'quote', 1, 50, 200 + $i, [], 'ab:b:quote:' . $i);
}
for ($i = 0; $i < 8; $i++) { $eventRepo->record('RFQ-AB-B-' . $i, 9, 'award', 1, 50, 200 + $i, [], 'ab:b:award:' . $i); }
$tuned = $experimentService->autoTune();
dc_check('匹配权重自动调优', ($tuned['changed'] ?? false) === true && ($tuned['active'] ?? '') === 'B' && $experimentService->activeVariant() === 'B');
$aiParsed = (new DemandAiParseService())->parse('采购 TE 170364-1 连接器 5000 个，目标价 1.75 元，2026-12-15 到货；STM32F103C8T6 120 颗，目标价 9.8 元');
$aiLines = (array) ($aiParsed['lines'] ?? []);
dc_check('AI 需求解析：品类/数量/目标价/交期', ($aiParsed['category_key'] ?? '') === 'connector' && count($aiLines) === 2 && ($aiLines[0]['material_part'] ?? '') === 'TE 170364-1' && (float) ($aiLines[0]['quantity'] ?? 0) === 5000.0 && (float) ($aiLines[0]['target_price'] ?? 0) === 1.75 && ($aiParsed['deadline'] ?? '') === '2026-12-15' && (int) ($aiParsed['confidence'] ?? 0) >= 70);
$aiEmpty = (new DemandAiParseService())->parse('');
dc_check('AI 解析空输入保护', ($aiEmpty['lines'] ?? []) === [] && ($aiEmpty['warnings'] ?? []) !== []);

// AI 需求解析：附加上传文档 → 结构化 → 批量发布草稿
$docCsv = "需求标题,料号,物料名称,数量,单位,目标单价,到货日期\n"
    . "连接器补货,TE 170364-1,连接器,5000,pcs,1.75,2026-12-15\n"
    . "连接器补货,STM32F103C8T6,MCU,120,pcs,9.8,2026-12-20\n";
$docImporter = new DemandImportService($service, $pdo);
$docImportParsed = $docImporter->parse($docCsv);
$docDraft = (new DemandAiParseService())->parseDocument($docImportParsed, '需求清单.csv');
dc_check('AI 文档草稿：来源/需求数/物料行/文件名', ($docDraft['source'] ?? '') === 'document' && (int) ($docDraft['groups'] ?? 0) === 1 && (int) ($docDraft['rows'] ?? 0) === 2 && count((array) ($docDraft['lines'] ?? [])) === 2 && ($docDraft['filename'] ?? '') === '需求清单.csv');
dc_check('AI 文档草稿：字段归一/分组标题/置信度', ($docDraft['lines'][0]['material_part'] ?? '') === 'TE 170364-1' && (float) ($docDraft['lines'][0]['quantity'] ?? 0) === 5000.0 && (string) ($docDraft['lines'][0]['group_title'] ?? '') === '连接器补货' && (int) ($docDraft['confidence'] ?? 0) >= 90 && ($docDraft['title'] ?? '') === '连接器补货');

$docTmpBase = tempnam(sys_get_temp_dir(), 'demanddoc');
$docTmpPath = $docTmpBase . '.csv';
@unlink($docTmpBase);
file_put_contents($docTmpPath, $docCsv);
$docFileDraft = (new DemandAiDocumentImportService($service, $pdo))->fromPath($docTmpPath, '需求清单.csv');
@unlink($docTmpPath);
dc_check('AI 文档上传：CSV 读取→草稿（含批量用 csv_b64）', (int) ($docFileDraft['rows'] ?? 0) === 2 && count((array) ($docFileDraft['lines'] ?? [])) === 2 && base64_decode((string) ($docFileDraft['csv_b64'] ?? ''), true) !== '');

$docTxtBase = tempnam(sys_get_temp_dir(), 'demandtxt');
$docTxtPath = $docTxtBase . '.txt';
@unlink($docTxtBase);
file_put_contents($docTxtPath, "STM32F103C8T6 qty 5000 pcs price 1.75\n");
$docTxtDraft = (new DemandAiDocumentImportService($service, $pdo))->fromPath($docTxtPath, '需求说明.txt');
@unlink($docTxtPath);
dc_check('AI 文档上传：TXT 文本层→草稿', count((array) ($docTxtDraft['lines'] ?? [])) === 1 && (string) ($docTxtDraft['source'] ?? '') === 'document');

$badDocParsed = $docImporter->parse("名称,数量\nA,1\n");
$badDocDraft = (new DemandAiParseService())->parseDocument($badDocParsed, 'bad.csv');
dc_check('AI 文档草稿：无效表头给出错误且无草稿行', (array) ($badDocDraft['lines'] ?? []) === [] && (array) ($badDocDraft['errors'] ?? []) !== []);
$badDocBase = tempnam(sys_get_temp_dir(), 'demandbad');
$badDocPath = $badDocBase . '.csv';
@unlink($badDocBase);
file_put_contents($badDocPath, "名称,数量\nA,1\n");
$badThrew = false;
try { (new DemandAiDocumentImportService($service, $pdo))->fromPath($badDocPath, 'bad.csv'); } catch (RuntimeException $e) { $badThrew = str_contains($e->getMessage(), '文档解析'); }
@unlink($badDocPath);
dc_check('AI 文档上传：无效文档拒绝并给出原因', $badThrew);
$enterpriseOverview = (new EnterpriseProcurementOverviewService($pdo))->overview(7);
dc_check('企业采购实时概览', is_array($enterpriseOverview) && array_key_exists('year_amount', $enterpriseOverview) && array_key_exists('pending_quotes', $enterpriseOverview) && is_array($enterpriseOverview['recent']));
$projectOverview = (new ProjectPortfolioOverviewService($pdo))->overview();
dc_check('项目组合实时概览', is_array($projectOverview) && array_key_exists('projects', $projectOverview) && array_key_exists('shortage_lines', $projectOverview));
$supplyOverview = (new SupplyChainOverviewService($pdo))->overview();
dc_check('供应链控制台实时概览', is_array($supplyOverview) && array_key_exists('inventory_value', $supplyOverview) && array_key_exists('quality_fail', $supplyOverview));
$adminOverview = (new AdminExceptionOverviewService($pdo))->overview();
dc_check('运营异常聚合概览', is_array($adminOverview) && array_key_exists('failed_automation', $adminOverview) && array_key_exists('overdue_amount', $adminOverview) && array_key_exists('qualification_expired', $adminOverview) && array_key_exists('quality_failures', $adminOverview));
$invoiceOverview = (new InvoiceBillingOverviewService($pdo))->overview();
dc_check('账单发票联动概览', is_array($invoiceOverview) && array_key_exists('pending_bills', $invoiceOverview) && array_key_exists('blue', $invoiceOverview['summary']));
$cardHtml = CuiProductCard::render(['id' => 'p1', 'title' => 'TE 连接器', 'spec' => 'TE-1', 'price' => '¥1.75', 'stock' => '库存 100', 'lead_days' => 3, 'location' => '华强北']);
dc_check('搜索结果卡展示交期', str_contains($cardHtml, '交期 3 天'));
$channelRecon = (new PaymentChannelReconcileService($pdo))->reconcile();
dc_check('支付渠道对账', is_array($channelRecon) && array_key_exists('findings', $channelRecon) && array_key_exists('gateway_paid', $channelRecon) && array_key_exists('clean', $channelRecon));
$pdo->prepare("UPDATE sc_demand_receivable SET due_date='2026-01-01' WHERE bill_no=?")->execute([$billNo]);
$collection = new DemandCollectionService($pdo);
$collectionScan = $collection->scan(true);
$collectionTasks = $collection->list(10);
$collection->updateStatus((int) ($collectionTasks[0]['id'] ?? 0), 'promised', 1, date('Y-m-d', time() + 86400 * 7), '客户承诺下周还款');
dc_check('逾期催收任务与状态更新', ($collectionScan['created'] ?? 0) >= 1 && $collectionTasks !== [] && ($collection->find($billNo)['status'] ?? '') === 'promised');
$invoiceAutomation = new DemandInvoiceAutomationService($pdo);
$autoBill = 'BILL-AUTO-TEST';
$pdo->prepare("INSERT INTO sc_demand_billing (bill_no,rfq_no,contract_no,order_no,buyer_id,seller_name,amount,currency,tax_rate,tax_amount,status,paid_amount,due_date,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,'paid',?,?,?,?)")
    ->execute([$autoBill, $batchRfq, '', 'SO-AUTO-TEST', 7, '自动开票供应商', 100, 'CNY', 0.13, 11.5, 100, date('Y-m-d', time() + 86400 * 30), date('Y-m-d H:i:s'), date('Y-m-d H:i:s')]);
$invoiceAutomation->saveProfile($autoBill, '自动开票测试企业', '91310000AUTO', $financeRole);
$autoInvoice = $invoiceAutomation->scan(true);
$autoBillInvoice = (string) $pdo->query("SELECT invoice_no FROM sc_demand_billing WHERE bill_no='" . $autoBill . "'")->fetchColumn();
dc_check('自动开票合规保护与执行', ($autoInvoice['issued'] ?? []) !== [] && $autoBillInvoice !== '');
$settlementService = new DemandSettlementService($pdo);
$settlement = $settlementService->createFromBill($autoBill, $financeRole);
$settlementApproved = $settlementService->approve((int) ($settlement['id'] ?? 0), $financeRole);
$pdo->prepare("INSERT INTO sc_demand_payable (bill_no,rfq_no,seller_name,order_no,amount,paid_amount,status,due_date,created_at,updated_at) VALUES (?,?,?,?,?,0,'open',?,?,?)")
    ->execute([$autoBill, $batchRfq, '自动开票供应商', 'SO-AUTO-TEST', 100, date('Y-m-d'), date('Y-m-d H:i:s'), date('Y-m-d H:i:s')]);
$settleLedgerBefore = (int) $pdo->query('SELECT COUNT(*) FROM ledger_entry')->fetchColumn();
$settlementPaid = $settlementService->pay((int) ($settlement['id'] ?? 0), $financeRole);
$settleLedgerAfter = (int) $pdo->query('SELECT COUNT(*) FROM ledger_entry')->fetchColumn();
$payableAfterSettlement = (string) $pdo->query("SELECT status FROM sc_demand_payable WHERE bill_no='" . $autoBill . "'")->fetchColumn();
dc_check('需求结算复核与放款', ($settlement['status'] ?? '') === 'draft' && (float) ($settlement['commission'] ?? 0) === 5.0 && ($settlementApproved['status'] ?? '') === 'approved' && ($settlementPaid['status'] ?? '') === 'paid' && $settleLedgerAfter >= $settleLedgerBefore + 3 && $payableAfterSettlement === 'settled');
$payoutStatement = $pdo->query("SELECT * FROM sc_demand_bank_statement WHERE direction='out' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$outReconcile = (new DemandBankReconcileService($pdo))->reconcile(true);
$payoutMatched = (string) $pdo->query("SELECT status FROM sc_demand_bank_statement WHERE id=" . (int) ($payoutStatement['id'] ?? 0))->fetchColumn();
dc_check('结算放款银行流水匹配', is_array($payoutStatement) && ($outReconcile['matched'] ?? 0) >= 1 && $payoutMatched === 'matched');
$pdo->prepare("INSERT INTO sc_demand_bank_exception (statement_id,bank_ref,status,note,created_at,updated_at) VALUES (?,?, 'open', 'SLA测试', ?, ?)")
    ->execute([999, 'BANK-SLA', date('Y-m-d H:i:s', time() - 86400 * 2), date('Y-m-d H:i:s', time() - 86400 * 2)]);
$bankSla = (new DemandBankReconcileService($pdo))->escalateStale(true);
$bankSlaSummary = (new DemandBankReconcileService($pdo))->sidebarSummary();
dc_check('差异池 SLA 超时升级', ($bankSla['stale'] ?? 0) >= 1 && ($bankSlaSummary['stale'] ?? 0) >= 1);
$assignedCount = (new DemandBankReconcileService($pdo))->assignAllOpen(1);
dc_check('差异池批量分派', (int) $assignedCount >= 1);
$readinessAudit = (new PaymentReadinessAuditService($pdo))->record();
$readinessRecent = (new PaymentReadinessAuditService($pdo))->recent(3);
dc_check('支付就绪检查留痕', ($readinessAudit['id'] ?? 0) > 0 && $readinessRecent !== []);
$cashflow = (new DemandCashflowService($pdo))->overview();
dc_check('现金流账龄展望', array_key_exists('overdue', $cashflow) && array_key_exists('forecast_30', $cashflow) && ($cashflow['ar_outstanding'] ?? 0) > 0);
$certService = new PaymentChannelCertificationService($pdo);
$certPassed = $certService->record('alipay', 'passed', '沙箱支付/退款通过', ['id' => 1, 'role' => 'admin']);
$certFailed = $certService->record('wechat', 'failed', '回调验签失败', ['id' => 1, 'role' => 'admin']);
dc_check('支付渠道沙箱认证记录', ($certPassed['status'] ?? '') === 'passed' && ($certFailed['status'] ?? '') === 'failed' && count($certService->list()) === 2);
$pdo->prepare("INSERT INTO sc_demand_bank_exception (statement_id,bank_ref,status,note,created_at,updated_at) VALUES (?,?, 'open', '自动分派测试', ?, ?)")
    ->execute([998, 'BANK-AUTO-ASSIGN', date('Y-m-d H:i:s', time() - 3600), date('Y-m-d H:i:s', time() - 3600)]);
$autoAssignResult = (new DemandAutomationRunner($pdo))->run(true, null, 9);
$autoAssignedTo = (int) $pdo->query("SELECT assigned_to FROM sc_demand_bank_exception WHERE bank_ref='BANK-AUTO-ASSIGN'")->fetchColumn();
dc_check('自动化差异分派', ($autoAssignResult['assigned_exceptions'] ?? 0) >= 1 && $autoAssignedTo === 9);
$settleAutoBill = 'BILL-SETTLE-AUTO';
$pdo->prepare("INSERT INTO sc_demand_billing (bill_no,rfq_no,contract_no,order_no,buyer_id,seller_name,amount,currency,tax_rate,tax_amount,status,paid_amount,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,'paid',?,?,?)")
    ->execute([$settleAutoBill, $batchRfq, '', 'SO-SETTLE-AUTO', 7, '自动结算供应商', 200, 'CNY', 0.13, 23, 200, date('Y-m-d H:i:s'), date('Y-m-d H:i:s')]);
$settleAutomation = (new DemandSettlementAutomationService($pdo))->scan(true);
$settleAuto = (new DemandSettlementService($pdo))->findByBill($settleAutoBill);
dc_check('自动生成结算草稿', ($settleAutomation['created'] ?? []) !== [] && ($settleAuto['status'] ?? '') === 'draft');

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
