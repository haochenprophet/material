<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$auditor = new QueryPlanAuditor(Database::pdo());
$queries = [
    "SELECT * FROM sales_order WHERE seller_org_id=1 AND status='completed' ORDER BY created_at DESC LIMIT 20",
    "SELECT * FROM sales_order WHERE buyer_user_id=1 AND status='pending_payment' ORDER BY created_at DESC LIMIT 20",
    "SELECT * FROM settlement WHERE seller_org_id=1 AND status='paid' ORDER BY period_start DESC LIMIT 20",
    "SELECT * FROM integration_outbox WHERE status='pending' AND available_at<=NOW(3) ORDER BY id LIMIT 20",
    "SELECT * FROM sc_enterprise WHERE status='active' AND enterprise_type='seller' ORDER BY id DESC LIMIT 20",
];
echo json_encode($auditor->audit($queries), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
