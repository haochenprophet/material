<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pdo = Database::pdo();
$orders = $pdo->query('SELECT o.total,o.paid_amount,o.refund_amount,o.status,o.buyer_user_id,o.seller_org_id,o.created_at,COALESCE((SELECT SUM(l.qty) FROM sales_order_line l WHERE l.order_id=o.id),0) AS qty FROM sales_order o ORDER BY o.id DESC LIMIT 5000')->fetchAll(PDO::FETCH_ASSOC) ?: [];
$settlements = $pdo->query('SELECT net_amount,status FROM settlement ORDER BY id DESC LIMIT 5000')->fetchAll(PDO::FETCH_ASSOC) ?: [];
$snapshot = new AnalyticsSnapshot();
$agg = $snapshot->aggregate($orders, $settlements);
$out = [
    'generated_at' => date('c'),
    'scope' => ['orders_limit' => 5000, 'settlements_limit' => 5000],
    'summary' => $agg,
    'daily' => $snapshot->timeSeries($orders, 'created_at', 'day'),
    'monthly' => $snapshot->timeSeries($orders, 'created_at', 'month'),
    'top_sellers' => $snapshot->top($orders, 'seller_org_id', 10),
    'top_buyers' => $snapshot->top($orders, 'buyer_user_id', 10),
];
echo $snapshot->exportJson($out) . PHP_EOL;
