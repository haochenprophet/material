<?php
declare(strict_types=1);

/**
 * 供应商评分卡：只使用有真实来源的维度。
 * 质量/交期/价格在未接入检验/交付/报价数据前显示 N/A，禁止用人工 rating 冒充。
 */
final class SupplierScorecardService
{
    /** @return array<string,mixed> */
    public function build(array $supplier, array $qualifications = [], array $kyc = [], ?string $today = null, ?array $qualityStats = null, ?array $deliveryStats = null, ?array $priceStats = null): array
    {
        $engine = new SupplierQualification();
        $today = $today ?? date('Y-m-d');
        $risk = $engine->riskScore($supplier, $kyc, $qualifications, ['today' => $today]);
        $profile = $engine->profileCompleteness($supplier);
        $alerts = $engine->expiryAlerts($qualifications, $today);
        $qualityScore = null;
        $qualitySamples = 0;
        if (is_array($qualityStats) && (int) ($qualityStats['total'] ?? 0) > 0 && $qualityStats['rate'] !== null) {
            $qualityScore = max(0, min(100, (float) $qualityStats['rate']));
            $qualitySamples = (int) $qualityStats['total'];
        }
        $deliveryScore = null;
        $deliverySamples = 0;
        if (is_array($deliveryStats) && (int) ($deliveryStats['total'] ?? 0) > 0 && $deliveryStats['rate'] !== null) {
            $deliveryScore = max(0, min(100, (float) $deliveryStats['rate']));
            $deliverySamples = (int) $deliveryStats['total'];
        }
        $priceScore = null;
        $priceSamples = 0;
        if (is_array($priceStats) && (int) ($priceStats['samples'] ?? 0) > 0 && $priceStats['rate'] !== null) {
            $priceScore = max(0, min(100, (float) $priceStats['rate']));
            $priceSamples = (int) $priceStats['samples'];
        }
        $dimensions = [
            'compliance' => max(0, 100 - (int) $risk['score']),
            'profile' => max(0, min(100, (int) $profile['score'])),
            'quality' => $qualityScore,
            'delivery' => $deliveryScore,
            'price' => $priceScore,
        ];
        $available = array_filter($dimensions, static fn ($v): bool => $v !== null);
        $score = $available === [] ? null : round(array_sum($available) / count($available), 1);
        $grade = $score === null ? 'N/A' : ($score >= 85 ? 'A' : ($score >= 70 ? 'B' : ($score >= 55 ? 'C' : 'D')));
        $riskEngine = new SupplierRiskEngine();
        return [
            'supplier_id' => (int) ($supplier['id'] ?? 0),
            'score' => $score,
            'grade' => $grade,
            'risk_score' => (int) $risk['score'],
            'risk_level' => (string) $risk['level'],
            'actions' => $riskEngine->actions((string) $risk['level']),
            'dimensions' => $dimensions,
            'available_dimensions' => count($available),
            'profile_score' => (int) $profile['score'],
            'profile_missing' => $profile['missing_labels'],
            'certificate_expiring' => count($alerts['expiring']),
            'certificate_expired' => count($alerts['expired']),
            'manual_rating' => (float) ($supplier['rating'] ?? 0),
            'quality_samples' => $qualitySamples,
            'delivery_samples' => $deliverySamples,
            'price_samples' => $priceSamples,
            'source_note' => '合规/档案/质量/交期/价格均来自真实记录。',
        ];
    }
}
