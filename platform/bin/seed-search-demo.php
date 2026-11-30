<?php
declare(strict_types=1);
/**
 * 搜索演示数据：买家 / 卖家 / 商家 / 店铺。
 * 只增不删；按 enterprise code 幂等跳过已存在记录。
 *   php platform/bin/seed-search-demo.php --execute
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
if (!Database::configured()) { fwrite(STDERR, "数据库未配置\n"); exit(2); }
$execute = in_array('--execute', $argv, true);
$pdo = Database::pdo();
$now = date('Y-m-d H:i:s');
$prefix = 'SEARCH-DEMO';
$datasets = [
    ['type' => 'buyer', 'zh' => '搜索测试买家A', 'en' => 'Search Demo Buyer A', 'category' => '连接器/电阻/电容'],
    ['type' => 'buyer', 'zh' => '搜索测试买家B', 'en' => 'Search Demo Buyer B', 'category' => 'PCB/连接器'],
    ['type' => 'buyer', 'zh' => '搜索测试买家C', 'en' => 'Search Demo Buyer C', 'category' => '电源/传感器'],
    ['type' => 'seller', 'zh' => '搜索测试卖家A', 'en' => 'Search Demo Seller A', 'category' => '连接器/端子'],
    ['type' => 'seller', 'zh' => '搜索测试卖家B', 'en' => 'Search Demo Seller B', 'category' => '电阻/电容'],
    ['type' => 'seller', 'zh' => '搜索测试卖家C', 'en' => 'Search Demo Seller C', 'category' => 'PCB/PCBA'],
    ['type' => 'merchant', 'zh' => '搜索测试商家A', 'en' => 'Search Demo Merchant A', 'category' => '连接器商城'],
    ['type' => 'merchant', 'zh' => '搜索测试商家B', 'en' => 'Search Demo Merchant B', 'category' => '被动器件商城'],
    ['type' => 'merchant', 'zh' => '搜索测试商家C', 'en' => 'Search Demo Merchant C', 'category' => '工业电源商城'],
];
$plan = [];
$created = ['org' => 0, 'enterprise' => 0, 'profile' => 0, 'store' => 0, 'merchant_profile' => 0];
$skipped = 0;
foreach ($datasets as $index => $data) {
    $code = $prefix . '-' . strtoupper($data['type']) . '-' . ($index + 1);
    $plan[] = $code . ' ' . $data['zh'];
    if (!$execute) { continue; }
    $check = $pdo->prepare('SELECT id FROM sc_enterprise WHERE code=? LIMIT 1');
    $check->execute([$code]);
    if ($check->fetchColumn() !== false) { $skipped++; continue; }
    $hex = bin2hex(random_bytes(16));
    $uuid = substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20, 12);
    $uuidBin = random_bytes(16);
    $orgName = $data['zh'] . '（演示组织）';
    $orgTax = $prefix . '-TAX-' . ($index + 1);
    $orgType = 'company';
    $enterpriseType = $data['type'] === 'buyer' ? 'buyer' : ($data['type'] === 'seller' ? 'seller' : 'both');
    $pdo->beginTransaction();
    try {
        $pdo->prepare("INSERT INTO org (uuid,name,type,tax_no,legal_person,status,created_at,updated_at) VALUES (?,?,?,?,?,'active',?,?)")
            ->execute([$uuid, $orgName, $orgType, $orgTax, $data['zh'], $now, $now]);
        $orgId = (int) $pdo->lastInsertId();
        $created['org']++;
        $pdo->prepare("INSERT INTO sc_enterprise (code,name,enterprise_type,status,org_id,industry,region,scale,public_summary,created_at,updated_at,uuid) VALUES (?,?,?,'active',?,?,?,?,?,?,?,?)")
            ->execute([$code, $data['zh'], $enterpriseType, $orgId, '电子物料', '华南', 'medium', '搜索测试数据：' . $data['category'], $now, $now, $uuidBin]);
        $enterpriseId = (int) $pdo->lastInsertId();
        $created['enterprise']++;
        if ($data['type'] === 'buyer') {
            $pdo->prepare('INSERT INTO sc_buyer_profile (enterprise_id,procurement_categories,monthly_budget_level,payment_terms_days,preferred_regions,procurement_note,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?)')
                ->execute([$enterpriseId, $data['category'], 'medium', 30, '华南', '搜索测试买家偏好：' . $data['category'], $now, $now]);
            $created['profile']++;
        } elseif ($data['type'] === 'seller') {
            $pdo->prepare('INSERT INTO sc_seller_profile (enterprise_id,supply_categories,capacity_note,lead_time_days,delivery_regions,supply_note,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?)')
                ->execute([$enterpriseId, $data['category'], '稳定产能', 3, '华南', '搜索测试卖家能力：' . $data['category'], $now, $now]);
            $created['profile']++;
        } else {
            $slug = $prefix . '-STORE-' . ($index + 1);
            $storeName = $data['zh'] . '店铺';
            $pdo->prepare('INSERT INTO sc_merchant_profile (enterprise_id,store_name,store_slug,commission_plan,settlement_cycle,store_status,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?)')
                ->execute([$enterpriseId, $storeName, $slug, 'standard', 'monthly', 'open', $now, $now]);
            $created['profile']++;
            $pdo->prepare('INSERT INTO store (uuid,org_id,name,slug,description,status,rating,rating_count,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?)')
                ->execute([$uuid, $orgId, $storeName, strtolower($slug), '搜索测试店铺：' . $data['category'], 'active', 4.8, 12, $now, $now]);
            $storeId = (int) $pdo->lastInsertId();
            $created['store']++;
            $pdo->prepare('INSERT INTO merchant_profile (store_id,merchant_code,contact_name,phone,email,address,description,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?)')
                ->execute([$storeId, 'M-' . $slug, $data['zh'], '13800000000', strtolower($code) . '@example.test', '深圳华强北', '搜索测试商家', 'active', $now, $now]);
            $created['merchant_profile']++;
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        fwrite(STDERR, "创建失败 {$code}：" . $e->getMessage() . PHP_EOL);
        exit(1);
    }
}
echo ($execute ? '执行' : '演练') . '完成' . PHP_EOL;
foreach ($plan as $line) { echo ' - ' . $line . PHP_EOL; }
if ($execute) {
    echo 'created=' . json_encode($created, JSON_UNESCAPED_UNICODE) . ' skipped=' . $skipped . PHP_EOL;
} else {
    echo '加 --execute 才会写入数据库' . PHP_EOL;
}
