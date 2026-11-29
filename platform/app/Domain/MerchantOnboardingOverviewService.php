<?php
declare(strict_types=1);

/** 商家入驻真实进度：KYC 状态、提报数量、上架数量与下一步。 */
final class MerchantOnboardingOverviewService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string,mixed> */
    public function overview(?int $storeId): array
    {
        $out = ['store_id' => $storeId, 'kyc_status' => 'not_started', 'listings' => 0, 'listed' => 0, 'pending' => 0, 'next' => ['label' => '提交商家认证', 'href' => '/seller/kyc']];
        if ($storeId === null || $storeId < 1) { return $out; }
        try {
            $stmt = $this->pdo->prepare('SELECT status,deposit_amount,created_at FROM merchant_kyc WHERE store_id=? ORDER BY id DESC LIMIT 1');
            $stmt->execute([$storeId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (is_array($row)) { $out['kyc_status'] = (string) ($row['status'] ?? 'submitted'); }
            $stmt = $this->pdo->prepare('SELECT COUNT(*) c,SUM(CASE WHEN status=\'listed\' THEN 1 ELSE 0 END) listed,SUM(CASE WHEN status=\'pending_review\' THEN 1 ELSE 0 END) pending FROM listing WHERE store_id=? AND deleted_at IS NULL');
            $stmt->execute([$storeId]);
            $stats = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $out['listings'] = (int) ($stats['c'] ?? 0);
            $out['listed'] = (int) ($stats['listed'] ?? 0);
            $out['pending'] = (int) ($stats['pending'] ?? 0);
            if ($out['kyc_status'] !== 'verified' && $out['kyc_status'] !== 'approved') {
                $out['next'] = ['label' => '完成商家认证', 'href' => '/seller/kyc'];
            } elseif ($out['listed'] === 0) {
                $out['next'] = ['label' => '提交第一条物料', 'href' => '/seller/listings/new'];
            } elseif ($out['pending'] > 0) {
                $out['next'] = ['label' => '跟进 ' . $out['pending'] . ' 条待审提报', 'href' => '/seller/listings'];
            } else {
                $out['next'] = ['label' => '进入卖家工作台', 'href' => '/seller'];
            }
        } catch (Throwable) {}
        return $out;
    }
}
