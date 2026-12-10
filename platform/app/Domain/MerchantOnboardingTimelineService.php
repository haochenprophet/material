<?php
declare(strict_types=1);

/** 商家入驻里程碑：店铺、KYC、首件提报、首次上架。只读派生。 */
final class MerchantOnboardingTimelineService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<int,array<string,mixed>> */
    public function timeline(?int $storeId): array
    {
        if ($storeId === null || $storeId < 1) { return []; }
        $events = [];
        try {
            $stmt = $this->pdo->prepare('SELECT id,name,status,created_at FROM store WHERE id=? LIMIT 1');
            $stmt->execute([$storeId]);
            $store = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($store)) { return []; }
            $events[] = ['at' => (string) ($store['created_at'] ?? ''), 'title' => '店铺创建 · ' . (string) ($store['name'] ?? ''), 'type' => '入驻', 'tone' => 'info'];

            $stmt = $this->pdo->prepare('SELECT status,created_at,reviewed_at FROM merchant_kyc WHERE store_id=? ORDER BY id DESC LIMIT 1');
            $stmt->execute([$storeId]);
            $kyc = $stmt->fetch(PDO::FETCH_ASSOC);
            if (is_array($kyc)) {
                $events[] = ['at' => (string) ($kyc['created_at'] ?? ''), 'title' => '提交商家认证', 'type' => 'KYC', 'tone' => 'warn', 'meta' => [(string) ($kyc['status'] ?? '')]];
                if ((string) ($kyc['reviewed_at'] ?? '') !== '') {
                    $events[] = ['at' => (string) $kyc['reviewed_at'], 'title' => '认证审核 · ' . (string) ($kyc['status'] ?? ''), 'type' => 'KYC', 'tone' => (string) ($kyc['status'] ?? '') === 'verified' ? 'ok' : 'danger'];
                }
            }
            $stmt = $this->pdo->prepare("SELECT COUNT(*) AS total,MIN(created_at) AS first_at,MIN(CASE WHEN published_at IS NOT NULL THEN published_at END) AS first_live FROM listing WHERE store_id=? AND deleted_at IS NULL");
            $stmt->execute([$storeId]);
            $listing = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            if ((int) ($listing['total'] ?? 0) > 0) {
                $events[] = ['at' => (string) ($listing['first_at'] ?? ''), 'title' => '首件物料提报', 'type' => '物料', 'tone' => 'info', 'meta' => ['累计 ' . (int) $listing['total'] . ' 件']];
            }
            if ((string) ($listing['first_live'] ?? '') !== '') {
                $events[] = ['at' => (string) $listing['first_live'], 'title' => '首件物料上架', 'type' => '物料', 'tone' => 'ok'];
            }
        } catch (Throwable) {
            return [];
        }
        $events = array_values(array_filter($events, static fn (array $event): bool => (string) ($event['at'] ?? '') !== ''));
        usort($events, static fn (array $a, array $b): int => strtotime((string) $a['at']) <=> strtotime((string) $b['at']));
        return $events;
    }
}
