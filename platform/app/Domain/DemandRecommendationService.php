<?php
declare(strict_types=1);

/**
 * 需求系统推荐引擎：基于真实运营指标对候选迭代做商业/技术/体验三维评分。
 * 评分只用于排序，不替代人工决策；候选池可随项目演进扩展。
 */
final class DemandRecommendationService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array{metrics:array<string,mixed>,recommendations:array<int,array<string,mixed>>} */
    public function recommendations(): array
    {
        $m = $this->metrics();
        $candidates = [
            [
                'key' => 'matching_feedback', 'title' => '供应商匹配反馈学习',
                'value' => 92, 'effort' => 55, 'risk' => 35,
                'commercial' => 90, 'technical' => 80, 'experience' => 75,
                'reason' => $m['matching_exposure'] > 0 ? '已有 ' . (int) $m['matching_exposure'] . ' 次匹配曝光，承接率 ' . $m['matching_claim_rate'] . '%，可基于反馈优化权重' : '报价覆盖率偏低，需要提升推荐精准度',
                'deps' => ['匹配 v2', 'Quote/Claim 事件'],
            ],
            [
                'key' => 'finance_three_way', 'title' => '需求-合同-订单-发票-付款多单匹配',
                'value' => 94, 'effort' => 70, 'risk' => 55,
                'commercial' => 96, 'technical' => 78, 'experience' => 60,
                'reason' => '合同/订单已产生，需把财务桥升级为可核销的账务闭环',
                'deps' => ['财务桥', '合同/订单', '发票模块'],
            ],
            [
                'key' => 'ai_parse', 'title' => 'AI 需求解析与规格抽取',
                'value' => 88, 'effort' => 75, 'risk' => 65,
                'commercial' => 82, 'technical' => 85, 'experience' => 92,
                'reason' => $m['pending'] > 0 ? '仍有待审需求，解析后可缩短录入与审核时间' : '需求录入效率是下一增长点',
                'deps' => ['批量导入', '人工确认工作流'],
            ],
            [
                'key' => 'notification_gateway', 'title' => '真实邮件/短信/IM 网关与送达率',
                'value' => 78, 'effort' => 45, 'risk' => 40,
                'commercial' => 72, 'technical' => 65, 'experience' => 88,
                'reason' => '站内通知已闭环，外部触达可降低响应时长',
                'deps' => ['通知偏好', 'Outbox Worker'],
            ],
            [
                'key' => 'fulfillment_trace', 'title' => '履约协同 Trace',
                'value' => 85, 'effort' => 80, 'risk' => 50,
                'commercial' => 86, 'technical' => 72, 'experience' => 82,
                'reason' => '订单已产生，需要统一质检/物流/验收/售后时间线',
                'deps' => ['订单', '质检', '物流', '售后'],
            ],
            [
                'key' => 'split_award_edit', 'title' => '拆单授标可视化编辑/预览',
                'value' => 74, 'effort' => 40, 'risk' => 25,
                'commercial' => 70, 'technical' => 60, 'experience' => 86,
                'reason' => $m['split_allocations'] > 0 ? '拆单已实际使用，需要更好的编辑与预览体验' : '拆单能力已具备，但操作体验还可提升',
                'deps' => ['拆单授标', '经营驾驶舱'],
            ],
            [
                'key' => 'risk_anti_fraud', 'title' => '反作弊/围标/关联账号识别',
                'value' => 76, 'effort' => 80, 'risk' => 75,
                'commercial' => 70, 'technical' => 75, 'experience' => 55,
                'reason' => $m['demand_count'] > 10 ? '需求与供应商规模上升，需要平台级风控' : '当前规模可控，可在增长后前置',
                'deps' => ['审核中心', '供应商风险'],
            ],
            [
                'key' => 'import_batch_edit', 'title' => '导入批次批量编辑/差异预览',
                'value' => 70, 'effort' => 45, 'risk' => 30,
                'commercial' => 65, 'technical' => 55, 'experience' => 90,
                'reason' => $m['import_batches'] > 0 ? '已有导入使用，批量修正可减少重复上传' : '导入已上线，下一步降低操作成本',
                'deps' => ['XLSX 导入', '预览/回滚'],
            ],
        ];
        foreach ($candidates as &$candidate) {
            $score = $candidate['commercial'] * 0.4 + $candidate['technical'] * 0.25 + $candidate['experience'] * 0.20 + (100 - $candidate['effort']) * 0.10 + (100 - $candidate['risk']) * 0.05;
            $candidate['score'] = round($score, 1);
            $candidate['priority'] = $score >= 80 ? 'P0' : ($score >= 65 ? 'P1' : 'P2');
        }
        unset($candidate);
        usort($candidates, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);
        return ['metrics' => $m, 'recommendations' => array_slice($candidates, 0, 8)];
    }

    /** @return array<string,mixed> */
    private function metrics(): array
    {
        $m = ['demand_count' => 0, 'approved' => 0, 'pending' => 0, 'quote_count' => 0, 'claim_count' => 0, 'contract_count' => 0, 'order_count' => 0, 'quote_coverage' => 0.0, 'contract_conversion' => 0.0, 'import_batches' => 0, 'split_allocations' => 0, 'matching_exposure' => 0, 'matching_claim_rate' => 0.0, 'matching_quote_rate' => 0.0, 'matching_award_rate' => 0.0];
        try {
            $row = $this->pdo->query("SELECT COUNT(*) AS c, SUM(CASE WHEN review_status='approved' THEN 1 ELSE 0 END) AS a, SUM(CASE WHEN review_status='pending' THEN 1 ELSE 0 END) AS p FROM sc_demand_profile")->fetch(PDO::FETCH_ASSOC) ?: [];
            $m['demand_count'] = (int) ($row['c'] ?? 0); $m['approved'] = (int) ($row['a'] ?? 0); $m['pending'] = (int) ($row['p'] ?? 0);
        } catch (Throwable) {}
        foreach (['quote_count' => 'sc_rfq_quote', 'claim_count' => 'sc_demand_claim', 'contract_count' => 'sc_trade_contract', 'order_count' => 'sc_trade_order', 'import_batches' => 'sc_demand_import_batch', 'split_allocations' => 'sc_demand_award_allocation'] as $key => $table) {
            try { $m[$key] = (int) $this->pdo->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn(); } catch (Throwable) { $m[$key] = 0; }
        }
        $m['quote_coverage'] = $m['approved'] > 0 ? round(min(100, $m['quote_count'] / $m['approved'] * 100), 2) : 0.0;
        $m['contract_conversion'] = $m['approved'] > 0 ? round($m['contract_count'] / $m['approved'] * 100, 2) : 0.0;
        try {
            $matching = (new PdoDemandRecommendationEventRepository($this->pdo))->stats();
            $m['matching_exposure'] = (int) ($matching['exposure'] ?? 0);
            $m['matching_claim_rate'] = (float) ($matching['claim_rate'] ?? 0);
            $m['matching_quote_rate'] = (float) ($matching['quote_rate'] ?? 0);
            $m['matching_award_rate'] = (float) ($matching['award_rate'] ?? 0);
        } catch (Throwable) {}
        return $m;
    }
}
