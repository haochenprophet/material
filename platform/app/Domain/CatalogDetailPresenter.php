<?php
declare(strict_types=1);

/** 把目录卡片数据映射成 detail.php 需要的详情结构（DB 只读）。 */
final class CatalogDetailPresenter
{
    /** @param array<string, mixed> $product */
    public function present(array $product): array
    {
        $price = (string) ($product['price'] ?? '¥0.00');
        $unit = (string) ($product['unit'] ?? '个');
        $badge = (string) ($product['badge'] ?? '在售');
        $badgeKind = (string) ($product['badgeKind'] ?? '');
        $spec = (string) ($product['spec'] ?? '');
        $part = trim((string) ($product['part_number'] ?? ''));
        $leadDays = (int) ($product['lead_time_days'] ?? 0);
        $warrantyDays = (int) ($product['warranty_days'] ?? 0);
        $condition = trim((string) ($product['item_condition'] ?? ''));
        $qcStatus = trim((string) ($product['qc_status'] ?? ''));
        $certifications = trim((string) ($product['certifications'] ?? ''));
        $storeName = trim((string) ($product['store_name'] ?? ''));
        $brandName = trim((string) ($product['brand_name'] ?? ''));
        $badges = [[$badge, $badgeKind]];
        $location = trim((string) ($product['location'] ?? ''));
        if ($location !== '') { $badges[] = [$location, '']; }
        return [
            'title' => (string) ($product['title'] ?? '物料'),
            'crumbs' => [
                ['label' => '首页', 'href' => '/'],
                ['label' => '搜索', 'href' => '/search'],
                ['label' => (string) ($product['title'] ?? '物料')],
            ],
            'badges' => $badges,
            'price' => $price,
            'unit' => $unit,
            'tax' => '未税价 · 税费以商家报价为准',
            'tier' => [['1+', $price]],
            'stock' => preg_replace('/^库存\s*/u', '', (string) ($product['stock'] ?? '库存 0')) ?: '0',
            'lead' => $leadDays > 0 ? $leadDays . ' 天' : '未提供',
            'warranty' => $warrantyDays > 0 ? $warrantyDays . ' 天' : '未提供',
            'package' => $spec !== '' ? $spec : ($part !== '' ? $part : '未提供'),
            'seller' => $storeName !== '' ? $storeName : ($brandName !== '' ? $brandName : '待认证商家'),
            'specs' => [
                ['型号', $part !== '' ? $part : (string) ($product['title'] ?? '')],
                ['品牌', $brandName !== '' ? $brandName : '未提供'],
                ['成色', $condition !== '' ? $condition : '未提供'],
                ['质检状态', $qcStatus !== '' ? $qcStatus : '未质检'],
                ['认证', $certifications !== '' ? $certifications : '未提供'],
            ],
        ];
    }
}
