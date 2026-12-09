<?php
declare(strict_types=1);

/** 店铺管理：资料/公告/精选/公开店铺/权限/迁移 静态闭环测试。 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
$check = static function (string $label, bool $ok, string $detail = '') use (&$pass, &$fail): void {
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? ' (' . $detail . ')' : '') . PHP_EOL; }
};
$root = PLATFORM_PATH;
$router = (string) file_get_contents($root . '/app/Router.php');
$view = (string) file_get_contents($root . '/views/pages/store-management.php');
$shop = (string) file_get_contents($root . '/views/pages/shop.php');
$service = (string) file_get_contents($root . '/app/Domain/StoreManagementService.php');
$migration = (string) file_get_contents($root . '/database/141_store_operations.sql');
$sidebar = (string) file_get_contents($root . '/framework/CuiSidebar.php');

$check('店铺管理路由存在', str_contains($router, "'/seller/store'") && str_contains($router, "'/merchant/store'") && str_contains($router, 'store-management') && str_contains($router, "'/seller/store/orders'"));
$check('店铺订单页聚合与状态筛选', str_contains((string) file_get_contents($root . '/views/pages/store-orders.php'), 'orderSummary') && str_contains((string) file_get_contents($root . '/views/pages/store-orders.php'), '订单号') && str_contains($service, 'public function orders'));
$check('店铺评价回复与归属校验', str_contains($router, '/seller/store/review-reply') && str_contains($router, '只能回复本店评价') && str_contains($view, '买家评价') && str_contains($shop, '商家回复'));
$check('采购活动发布与暂停', str_contains($router, '/seller/store/promotion') && str_contains($router, '/seller/store/promotion/pause') && str_contains($view, '采购活动') && str_contains((string) file_get_contents($root . '/database/142_store_promotion.sql'), 'sc_store_promotion'));
$check('店铺成员与店铺级访问', str_contains($router, '/seller/store/staff') && str_contains($view, '店铺成员') && str_contains($service, 'public function staff') && str_contains((string) file_get_contents($root . '/app/Security/MerchantContext.php'), 'sc_store_staff'));
$check('店铺履约页与物流聚合', str_contains($router, '/seller/store/fulfillment') && str_contains((string) file_get_contents($root . '/views/pages/store-fulfillment.php'), 'shipment_no') && str_contains($service, 'fulfillmentSummary') && str_contains($service, 'public function shipments'));
$followSql = (string) preg_replace('/^--.*$/m', '', (string) file_get_contents($root . '/database/143_store_follow.sql'));
$check('店铺关注与软状态切换', str_contains($router, '/follow') && str_contains($service, 'toggleFollow') && str_contains($shop, '/follow') && str_contains($followSql, 'status') && preg_match('/\bDELETE\b/i', $followSql) !== 1);
$afterSalesSql = (string) preg_replace('/^--.*$/m', '', (string) file_get_contents($root . '/database/079_after_sales_case.sql'));
$check('店铺售后工单聚合', str_contains($router, '/seller/store/after-sales') && str_contains($service, 'afterSalesSummary') && str_contains($service, 'public function afterSales') && str_contains((string) file_get_contents($root . '/views/pages/store-after-sales.php'), 'afterSales') && str_contains($afterSalesSql, 'CREATE TABLE IF NOT EXISTS sc_after_sales_case'));
$check('店铺 14 天订单趋势', str_contains($service, 'public function orderTrend') && str_contains($view, '近 14 天订单趋势') && str_contains($view, 'store-trend'));
$check('多店切换与授权列表', str_contains($router, '/seller/store/switch') && str_contains((string) file_get_contents($root . '/app/Security/MerchantContext.php'), 'public static function stores') && str_contains((string) file_get_contents($root . '/app/Security/MerchantContext.php'), 'active_store_id') && str_contains($view, '切换店铺'));
$check('店铺经营报表 CSV', str_contains($router, '/seller/store/report.csv') && str_contains($router, 'Content-Type: text/csv') && str_contains($router, '店铺经营报表') && str_contains($view, '/seller/store/report.csv'));
$check('店铺概况只读 API', str_contains($router, '/api/v1/store/overview') && str_contains($router, "'service_tags' => \$service->serviceTags") && str_contains((string) file_get_contents($root . '/docs/STORE-OVERVIEW-API.md'), 'GET /api/v1/store/overview'));
$check('店铺库存快速维护', str_contains($router, '/seller/store/inventory') && str_contains($service, 'public function inventory') && str_contains($service, 'public function updateStock') && str_contains((string) file_get_contents($root . '/views/pages/store-inventory.php'), '总库存'));
$check('店铺物料上下架', str_contains($router, '/seller/store/listings') && str_contains($router, '/seller/store/listing-status') && str_contains($service, 'setListingVisibility') && str_contains((string) file_get_contents($root . '/views/pages/store-listings.php'), '恢复上架'));
$check('店铺固定价维护', str_contains($router, '/seller/store/listing-price') && str_contains($service, 'setListingPrice') && str_contains((string) file_get_contents($root . '/views/pages/store-listings.php'), 'listing-price'));
$check('买家关注店铺列表', str_contains($router, '/buyer/stores') && str_contains($service, 'public function followedStores') && str_contains((string) file_get_contents($root . '/views/pages/buyer-stores.php'), 'followedStores'));
$check('店铺物料批量上下架', str_contains($router, '/seller/store/listing-batch') && str_contains($service, 'setListingVisibilityBatch') && str_contains((string) file_get_contents($root . '/views/pages/store-listings.php'), 'storeBatch'));
$check('店铺商城物料搜索', str_contains($shop, "q = trim") && str_contains($shop, 'store_products') && str_contains($shop, 'mb_strpos'));
$check('店铺公告隐藏/显示', str_contains($router, '/seller/store/announcement/status') && str_contains($service, 'setAnnouncementStatus') && str_contains($view, 'announcement/status'));
$check('店铺可信标签', str_contains($service, 'public function trustBadges') && str_contains($shop, 'trustBadges') && str_contains($view, 'trustBadges'));
$check('店铺服务政策展示与 API', str_contains($shop, 'shippingPolicy') && str_contains($shop, 'afterSalesPolicy') && str_contains($router, "'shipping_policy' =>") && str_contains($router, "'after_sales_policy' =>"));
$check('店铺物料分页与排序', str_contains($shop, '$totalPages') && str_contains($shop, '$pageListings') && str_contains($shop, 'price_asc'));
$check('店铺物料分类筛选', str_contains($service, 'public function categories') && str_contains($shop, '$cat') && str_contains((string) file_get_contents($root . '/app/Repository/PdoStoreRepository.php'), 'l.category_id'));
$check('店铺评价分布', str_contains($service, 'public function reviewSummary') && str_contains($view, '评价分布') && str_contains($view, 'reviewSummary'));
$check('店铺休假模式', str_contains($service, 'vacation_mode') && str_contains($view, 'vacation_mode') && str_contains($shop, 'vacation_mode') && str_contains((string) file_get_contents($root . '/database/144_store_vacation.sql'), 'vacation_mode'));
$check('店铺库存 CSV 导出', str_contains($router, '/seller/store/inventory.csv') && str_contains((string) file_get_contents($root . '/views/pages/store-inventory.php'), 'inventory.csv'));
$check('店铺订单 CSV 导出', str_contains($router, '/seller/store/orders.csv') && str_contains((string) file_get_contents($root . '/views/pages/store-orders.php'), 'orders.csv'));
$check('店铺低库存阈值', str_contains($service, 'low_stock_threshold') && str_contains((string) file_get_contents($root . '/views/pages/store-inventory.php'), '$threshold') && str_contains((string) file_get_contents($root . '/database/145_store_inventory_threshold.sql'), 'low_stock_threshold'));
$check('店铺公告编辑', str_contains($router, '/seller/store/announcement/edit') && str_contains($router, '/seller/store/announcement/update') && str_contains($service, 'updateAnnouncement') && str_contains((string) file_get_contents($root . '/views/pages/store-announcement-edit.php'), '公告内容'));
$check('店铺数据导出中心', str_contains($router, '/seller/store/exports') && str_contains($router, '/seller/store/after-sales.csv') && str_contains($router, '/seller/store/reviews.csv') && str_contains($service, 'public function reviews'));
$check('店铺成员写权限门禁', str_contains($router, 'MerchantContext::canWriteStore()') && str_contains((string) file_get_contents($root . '/app/Security/MerchantContext.php'), 'storeRole') && str_contains((string) file_get_contents($root . '/app/Security/MerchantContext.php'), 'canWriteStore'));
$check('店铺服务时间与电话', str_contains($service, 'service_hours') && str_contains($shop, 'serviceHours') && str_contains($shop, 'servicePhone') && str_contains((string) file_get_contents($root . '/database/146_store_service_contact.sql'), 'service_hours'));
$check('店铺收益摘要', str_contains($service, 'public function financeSummary') && str_contains($view, '店铺收益') && str_contains($router, "'finance' => \$service->financeSummary"));
$check('店铺物料表现', str_contains($service, 'public function topMaterials') && str_contains($service, 'public function inventoryValue') && str_contains($view, '物料表现'));
$check('买家端评价分布', str_contains($shop, 'reviewSummary') && str_contains($shop, '$summaryMax'));
$check('店铺成员角色调整', str_contains($router, '/seller/store/staff-role') && str_contains($service, 'setStaffRole') && str_contains($view, 'staff-role'));
$check('店铺 KYC 状态展示', str_contains($service, 'public function kycStatus') && str_contains($view, 'KYC ') && str_contains($router, "'kyc' => \$service->kycStatus"));
$check('店铺买家联系入口', str_contains($service, 'public function contactUserId') && str_contains($shop, 'contactUserId') && str_contains($shop, '/messages?to='));
$check('店铺结构化数据', str_contains($shop, 'application/ld+json') && str_contains($shop, "'@type' => 'Store'") && str_contains($shop, 'AggregateRating'));
$check('店铺概况 API 经营扩展', str_contains($router, "'review_summary' =>") && str_contains($router, "'inventory_value' =>") && str_contains($router, "'top_materials' =>"));
$check('店铺待办聚合', str_contains($service, 'public function actionItems') && str_contains($view, '店铺待办') && str_contains($view, '$actionItems'));
$check('商城目录可信标签', str_contains($service, 'public function publicBadges') && str_contains((string) file_get_contents($root . '/views/pages/shops.php'), '$storeExtras'));
$check('店铺资料保存 POST 与 CSRF', str_contains($router, '/seller/store/profile') && str_contains($router, '/seller/store/announcement') && str_contains($router, '/seller/store/featured') && str_contains($router, 'hash_equals(Cui::csrf()'));
$check('店铺归属校验', str_contains($router, 'MerchantContext::storeId()') && str_contains($service, 'WHERE s.id = ?'));
$check('资料/公告/精选 UI', str_contains($view, '店铺资料') && str_contains($view, '店铺公告') && str_contains($view, '店铺精选') && str_contains($view, '店铺完整度'));
$check('经营指标与买家预览', str_contains($view, '在售物料') && str_contains($view, '预览店铺') && str_contains($view, '买家视角'));
$check('公开店铺接入横幅/服务/公告', str_contains($shop, 'shop-banner') && str_contains($shop, 'shop-tags') && str_contains($shop, 'announcements'));
$check('侧栏/卖家/企业店铺入口', str_contains($sidebar, "'/seller/store'") && str_contains((string) file_get_contents($root . '/views/pages/seller-workbench.php'), "'/seller/store'") && str_contains((string) file_get_contents($root . '/views/pages/merchant.php'), "'/seller/store'") && str_contains((string) file_get_contents($root . '/views/pages/enterprise.php'), "'/seller/store'"));
$check('店铺管理服务方法完整', str_contains($service, 'saveProfile') && str_contains($service, 'addAnnouncement') && str_contains($service, 'setFeatured') && str_contains($service, 'recentOrders') && str_contains($service, 'completeness'));
$check('数据库 additive 且无删除', str_contains($migration, 'CREATE TABLE IF NOT EXISTS sc_store_setting') && str_contains($migration, 'sc_store_announcement') && str_contains($migration, 'sc_store_featured') && preg_match('/\b(DELETE|TRUNCATE|DROP|ALTER\s+TABLE\s+.*DROP)\b/i', $migration) !== 1);

$svc = new StoreManagementService(new PDO('sqlite::memory:'));
$full = $svc->completeness(['name' => 'A', 'description' => 'B', 'logo' => 'C', 'banner' => 'D', 'announcement' => 'E', 'service_tags' => 'F', 'shipping_policy' => 'G', 'after_sales_policy' => 'H']);
$empty = $svc->completeness([]);
$check('完整度计算', ($full['score'] ?? 0) === 100 && ($empty['score'] ?? 0) === 0 && count($empty['missing']) === 8);
$check('服务标签解析', $svc->serviceTags(['service_tags' => '原厂渠道，全检,支持 BOM']) === ['原厂渠道', '全检', '支持 BOM']);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
