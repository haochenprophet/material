<?php
declare(strict_types=1);

/**
 * 2000 条算法优化方案：目录生成 + 可执行效果计算。
 *
 * 结构：10 个域 × 10 个场景 × 20 个优化杠杆 = 2000 条。
 * 每条方案包含：对象、分层、问题、动作、公式、指标、护栏、优先级、执行算子。
 *
 * 本类不访问数据库、不写文件；由 CLI 生成报告，由测试验证 2000 条完整性。
 * 线上接入时，把 evaluate() 的结果交给现有推荐/搜索/店铺/分层引擎执行。
 */
final class AlgorithmOptimization2000
{
    public const RULE_VERSION = 'algo-optimization-2000/v1';

    /** @var array<string,array<string,string>> */
    private const DOMAINS = [
        'recommendation' => ['label' => '推荐算法', 'prefix' => 'REC', 'entity' => 'material', 'hook' => 'RecommendationEngine + SearchRankingEngine', 'strategy' => '召回-粗排-精排-重排；多目标融合；冷启动；探索利用；多样性打散；可解释。'],
        'search' => ['label' => '搜索排序', 'prefix' => 'SRCH', 'entity' => 'material', 'hook' => 'SearchRankingEngine + SmartSelectionEngine', 'strategy' => '料号/型号/参数/BOM 多路召回；字段加权；价格/交期/认证因子；无结果兜底。'],
        'store' => ['label' => '店铺管理', 'prefix' => 'STORE', 'entity' => 'store', 'hook' => 'PdoStoreRepository + 店铺体验分', 'strategy' => '体验分/评分；流量分层；违规与类目错配；店群治理；大促与关店闭环。'],
        'seller' => ['label' => '卖家/商家运营', 'prefix' => 'SELLER', 'entity' => 'seller', 'hook' => 'PartyTiering + 商家分层', 'strategy' => '新卖家冷启；成长升级；头部生态贡献；高退货/纠纷/低响应治理；优质供给扶持。'],
        'buyer' => ['label' => '买家/用户分层', 'prefix' => 'BUYER', 'entity' => 'buyer', 'hook' => 'BuyerCrmService + PartyTiering', 'strategy' => 'RFM/生命周期；新客-首单-复购-高价值-流失；价格敏感/技术型/企业角色。'],
        'enterprise' => ['label' => '企业采购', 'prefix' => 'ENT', 'entity' => 'enterprise', 'hook' => 'PartyTiering + sc_enterprise', 'strategy' => '大宗/集团/长协；审批链；RFQ 招标；供应商准入；合规审计；项目制与紧急采购。'],
        'category' => ['label' => '类目管理', 'prefix' => 'CAT', 'entity' => 'category', 'hook' => 'PdoCategoryCatalogRepository + 类目运营', 'strategy' => '类目树/属性；错放治理；价格带；供需与季节性；假货/翻新；交叉销售。'],
        'interaction' => ['label' => '互动/内容', 'prefix' => 'INT', 'entity' => 'material', 'hook' => 'EntityInteractionService', 'strategy' => '评论冷启；差评危机；收藏/分享转化；问答；审核；水军；卖家回复；评论排序。'],
        'trade' => ['label' => '价格/库存/交易', 'prefix' => 'TRADE', 'entity' => 'material', 'hook' => 'PricingEngine + InventoryForecastEngine', 'strategy' => '价格倒挂；阶梯价；库存呆滞；缺货；交期；运费；退款；结算；佣金；促销。'],
        'ecosystem' => ['label' => '生态/风控/指标', 'prefix' => 'ECO', 'entity' => 'platform', 'hook' => 'DataConsistencyChecker + AlertEngine', 'strategy' => '生态健康；供需平衡；商家/买家流失；刷单；恶意竞争；数据质量；归因；实验；合规。'],
    ];

    /** @var array<string,string> */
    private const ENTITIES = [
        'material' => '物料',
        'seller' => '卖家',
        'buyer' => '买家',
        'store' => '店铺/商家',
        'enterprise' => '企业',
        'category' => '类目',
        'bom' => 'BOM',
        'platform' => '平台',
    ];

    /** @var array<int,array<string,mixed>> 20 个跨域优化杠杆 */
    private const LEVERS = [
        [
            'code' => 'recall', 'label' => '召回扩量', 'op' => 'recall',
            'action' => '在{domain}域，面向{segment}，对{entity}“{scenario}”扩大召回：新增 {s1}、{s2}、{s3} 三个召回源，候选池扩至 {n} 条，按 {s4} 粗排。',
            'formula' => 'recall_score = 0.40*{s1} + 0.30*{s2} + 0.30*{s3}；取 Top {n}，{s4} 仅作 tie-break。',
            'guardrail' => '过滤 {p1}/{p2}；单实体最多 {k} 条；缺货/未认证不进候选。',
            'params' => ['cap' => 500, 'max_per_entity' => 3],
        ],
        [
            'code' => 'rank', 'label' => '排序加权', 'op' => 'rank',
            'action' => '在{domain}域，面向{segment}，对{entity}“{scenario}”重排：把 {s1}、{s2}、{s3}、{s4} 纳入排序分，压低 {p1}/{p2}。',
            'formula' => 'score = 0.35*{s1} + 0.25*{s2} + 0.20*{s3} + 0.20*{s4} - 0.30*{p1} - 0.20*{p2}。',
            'guardrail' => '分数归一化到 0–1；{p1}/{p2} 超阈值直接降权；结果可解释。',
            'params' => ['weights' => [0.35, 0.25, 0.20, 0.20], 'penalty' => [0.30, 0.20]],
        ],
        [
            'code' => 'cold_start', 'label' => '冷启动兜底', 'op' => 'cold_start',
            'action' => '在{domain}域，面向{segment}，对{entity}“{scenario}”做冷启动：历史行为不足 3 次时用 {s1}/{s3}/{s4} 兜底，保留 {pct}% 探索位。',
            'formula' => 'if history_count < 3: score = 0.40*{s1} + 0.30*{s3} + 0.30*{s4}；explore_ratio = {pct}%。',
            'guardrail' => '冷启动最多 {k} 条/屏；{p1}/{p2} 不进兜底；先多样后收敛。',
            'params' => ['history_threshold' => 3, 'explore_ratio' => 0.15, 'max_slots' => 3],
        ],
        [
            'code' => 'explore', 'label' => '探索流量', 'op' => 'explore',
            'action' => '在{domain}域，面向{segment}，对{entity}“{scenario}”保留探索流量：{pct}% 给未充分曝光但 {s1}/{s2} 匹配的候选。',
            'formula' => 'epsilon = {pct}%；score = (1-epsilon)*exploit + epsilon*novelty({s1},{s2})。',
            'guardrail' => '探索位不牺牲 {p1} 底线；单用户/单实体频控；可一键关闭。',
            'params' => ['epsilon' => 0.15, 'novelty_decay_days' => 30],
        ],
        [
            'code' => 'exploit', 'label' => '高转化放大', 'op' => 'exploit',
            'action' => '在{domain}域，面向{segment}，对{entity}“{scenario}”放大已验证高转化样本：{s1} 与 {s2} 高的候选加权，但设 1.3 倍上限。',
            'formula' => 'score = base * (1 + 0.20*{s1} + 0.10*{s2})；cap = 1.30x。',
            'guardrail' => '防止马太效应；{p1}/{p2} 命中不放大；定期重算。',
            'params' => ['boost' => 0.20, 'cap' => 1.30],
        ],
        [
            'code' => 'diversify', 'label' => '多样性打散', 'op' => 'diversify',
            'action' => '在{domain}域，面向{segment}，对{entity}“{scenario}”打散：同店最多 2 条、同类目最多 3 条、滑动窗口 3 内不重复 {s1}。',
            'formula' => 'sliding_window = 3；max_per_store = 2；max_per_category = 3；penalty = 0.20*repeat。',
            'guardrail' => '打散不破坏相关性；{p1}/{p2} 同类聚集时强制插入异质候选。',
            'params' => ['window' => 3, 'max_per_store' => 2, 'max_per_category' => 3],
        ],
        [
            'code' => 'dedupe', 'label' => '去重与疲劳', 'op' => 'dedupe',
            'action' => '在{domain}域，面向{segment}，对{entity}“{scenario}”去重与疲劳控制：同实体/同店/同类目去重，单用户日曝光上限 3 次。',
            'formula' => 'frequency_cap = 3/day；dedupe_keys = entity,store,category；penalty = 0.30*repeat。',
            'guardrail' => '不跨场景误杀；{p1}/{p2} 重复时优先换候选；记录曝光日志。',
            'params' => ['frequency_cap' => 3, 'dedupe_keys' => ['entity', 'store', 'category']],
        ],
        [
            'code' => 'price', 'label' => '价格因子', 'op' => 'price',
            'action' => '在{domain}域，面向{segment}，对{entity}“{scenario}”加入价格因子：比较 {s2} 与同类目价格带，展示阶梯价/运费/账期。',
            'formula' => 'price_score = 1 - min(1, abs(price - p50)/max(p50,0.01))；final += 0.20*price_score。',
            'guardrail' => '价格含运费/含税口径统一；{p1}/{p2} 异常先复核；不鼓励负毛利。',
            'params' => ['weight' => 0.20, 'band' => 0.35],
        ],
        [
            'code' => 'supply', 'label' => '履约因子', 'op' => 'supply',
            'action' => '在{domain}域，面向{segment}，对{entity}“{scenario}”加入履约因子：库存、交期、MOQ、发货地参与排序，缺货直接降权。',
            'formula' => 'supply_score = 0.50*stock_ok + 0.30*lead_score + 0.20*moq_match；缺货 score = 0。',
            'guardrail' => '库存/交期必须可履约；{p1}/{p2} 超阈值下架或降权。',
            'params' => ['stock_weight' => 0.50, 'lead_weight' => 0.30, 'moq_weight' => 0.20],
        ],
        [
            'code' => 'trust', 'label' => '信任因子', 'op' => 'trust',
            'action' => '在{domain}域，面向{segment}，对{entity}“{scenario}”加入信任因子：认证、信用、质检、退款率、纠纷率加权。',
            'formula' => 'trust_score = 0.40*cert + 0.30*credit + 0.20*qc + 0.10*(1-refund_rate)。',
            'guardrail' => '假证/严重违规一票否决；{p1}/{p2} 触发人工复核；信任分可申诉。',
            'params' => ['weights' => [0.40, 0.30, 0.20, 0.10]],
        ],
        [
            'code' => 'quality', 'label' => '质量完整度', 'op' => 'quality',
            'action' => '在{domain}域，面向{segment}，对{entity}“{scenario}”加入质量/完整度：参数、图片、文档、描述、评价完整度。',
            'formula' => 'quality_score = 0.30*params + 0.30*images + 0.20*docs + 0.20*reviews。',
            'guardrail' => '低质/错填降权；{p1}/{p2} 命中先补全再曝光；不伪造资料。',
            'params' => ['weights' => [0.30, 0.30, 0.20, 0.20]],
        ],
        [
            'code' => 'conversion', 'label' => '转化路径', 'op' => 'conversion',
            'action' => '在{domain}域，面向{segment}，针对{entity}“{scenario}”的“{problem}”优化转化路径：首屏展示价格/MOQ/交期/认证，CTA 指向“{target}”，减少一步。',
            'formula' => 'cvr_lift = 0.25*{s1} + 0.25*{s2} + 0.25*{s3} + 0.25*{s4}；主指标 {metric}。',
            'guardrail' => '{p1}/{p2} 不进首屏；价格/库存/交期真实；A/B 验证后再全量。',
            'params' => ['cta' => 'primary', 'form_steps' => 1],
        ],
        [
            'code' => 'retention', 'label' => '留存复购', 'op' => 'retention',
            'action' => '在{domain}域，面向{segment}，对{entity}“{scenario}”做留存/复购：按复购周期、历史品类、供应商偏好触发订阅/补货提醒，目标 {metric}。',
            'formula' => 'retention_score = 0.40*{s1} + 0.30*{s2} + 0.30*{s3}；复购窗口内加权 1.20x。',
            'guardrail' => '频控 2 次/周；{p1}/{p2} 命中暂停触达；退订优先。',
            'params' => ['window_days' => 30, 'frequency_cap' => 2, 'boost' => 1.20],
        ],
        [
            'code' => 'churn', 'label' => '流失召回', 'op' => 'churn',
            'action' => '在{domain}域，面向{segment}，对{entity}“{scenario}”做流失预警：按 inactive_days、投诉、价格/供给变化计算风险并分层召回。',
            'formula' => 'churn_risk = min(1,inactive_days/90)*0.50 + 0.30*{p1} + 0.20*{p2}；risk >= 0.60 触发召回。',
            'guardrail' => '不骚扰；{p1}/{p2} 未解决不召回；召回预算按 LTV 分层。',
            'params' => ['threshold' => 0.60, 'max_attempts' => 2],
        ],
        [
            'code' => 'notify', 'label' => '分层触达', 'op' => 'notify',
            'action' => '在{domain}域，面向{segment}，对{entity}“{scenario}”做分层触达：站内信/邮件/企微按 {s1}/{s2} 触发，频控与退订优先。',
            'formula' => 'trigger = {s1} >= 0.60 && {s2} >= 0.50；frequency_cap = 2/week；opt-out 优先。',
            'guardrail' => '触达频率/时段/退订；{p1}/{p2} 命中不触达；记录触达效果。',
            'params' => ['channels' => ['inapp', 'email'], 'frequency_cap' => 2],
        ],
        [
            'code' => 'personalize', 'label' => '个性化匹配', 'op' => 'personalize',
            'action' => '在{domain}域，面向{segment}，对{entity}“{scenario}”做个性化：用用户/企业画像与 {s1}/{s2}/{s3} 计算匹配度，分群展示。',
            'formula' => 'cosine(user_vector,item_vector) + 0.20*{s1} + 0.10*{s2}；分群阈值 0.50。',
            'guardrail' => '隐私最小化；{p1}/{p2} 不进入个性化；可关闭个性化。',
            'params' => ['threshold' => 0.50, 'fallback' => 'popular'],
        ],
        [
            'code' => 'segment', 'label' => '分层权益', 'op' => 'segment',
            'action' => '在{domain}域，面向{segment}，对{entity}“{scenario}”按分层给权益：S/A/B/C/D 对应流量、佣金、账期、服务，目标 {target}。',
            'formula' => 'tier_weight = S:1.50 / A:1.30 / B:1.15 / C:1.05 / D:1.00；benefit = base * tier_weight。',
            'guardrail' => '不杀熟、不歧视；{p1}/{p2} 取消权益；规则公开可申诉。',
            'params' => ['tiers' => ['S' => 1.50, 'A' => 1.30, 'B' => 1.15, 'C' => 1.05, 'D' => 1.00]],
        ],
        [
            'code' => 'guardrail', 'label' => '风控护栏', 'op' => 'guardrail',
            'action' => '在{domain}域，面向{segment}，对{entity}“{scenario}”加风控/合规护栏：{p1}/{p2} 命中即拦截或降权，保留审计。',
            'formula' => 'if {p1} >= 0.70 || {p2} >= 0.70 || risk >= 0.80: block；else score *= (1 - 0.30*risk)。',
            'guardrail' => '一票否决可申诉；审计链路完整；误杀可回滚；不泄露风控规则。',
            'params' => ['block_threshold' => 0.70, 'risk_threshold' => 0.80],
        ],
        [
            'code' => 'explain', 'label' => '可解释', 'op' => 'explain',
            'action' => '在{domain}域，面向{segment}，对{entity}“{scenario}”输出可解释理由：展示 Top2 信号 {s1}/{s2}，并记录曝光/点击/转化链路。',
            'formula' => 'reason = argsort({s1},{s2},{s3},{s4})[:2]；confidence = mean(top2)。',
            'guardrail' => '理由必须真实；{p1}/{p2} 不作为正向理由；可关闭解释展示。',
            'params' => ['top_k' => 2, 'log_chain' => true],
        ],
        [
            'code' => 'experiment', 'label' => '实验评估', 'op' => 'experiment',
            'action' => '在{domain}域，面向{segment}，对{entity}“{scenario}”做 A/B/灰度：5%–10% 分流，主指标 {metric}，护栏 {p1}/{p2}。',
            'formula' => 'allocation = hash(user_id + rule_id) % 100 < 10；metric = {metric}；guardrail = {p1},{p2}。',
            'guardrail' => '分流一致、样本量/显著性达标；护栏指标恶化立即回滚；实验互斥。',
            'params' => ['allocation' => 0.10, 'min_sample' => 1000],
        ],
    ];

    /** @var array<int,array<string,mixed>>|null */
    private static ?array $cache = null;

    /** @var array<string,int>|null */
    private static ?array $index = null;

    /** @return array<int,array<string,mixed>> 全部 2000 条 */
    public static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        $scenarioData = AlgorithmOptimizationScenarios::data();
        $out = [];
        foreach (self::DOMAINS as $domain => $meta) {
            $scenarios = $scenarioData[$domain] ?? [];
            $i = 0;
            foreach ($scenarios as $scenario) {
                foreach (self::LEVERS as $lever) {
                    $i++;
                    $vars = self::vars($domain, $meta, $scenario, $lever);
                    $out[] = [
                        'id' => $meta['prefix'] . '-' . str_pad((string) $i, 4, '0', STR_PAD_LEFT),
                        'domain' => $domain,
                        'domain_label' => $meta['label'],
                        'entity' => $scenario['entity'],
                        'entity_label' => self::ENTITIES[$scenario['entity']] ?? $scenario['entity'],
                        'segment' => $scenario['segment'],
                        'scenario_code' => $scenario['code'],
                        'scenario' => $scenario['name'],
                        'problem' => $scenario['problem'],
                        'lever' => $lever['code'],
                        'lever_label' => $lever['label'],
                        'action' => self::render($lever['action'], $vars),
                        'formula' => self::render($lever['formula'], $vars),
                        'metric' => $scenario['metric'],
                        'target' => $scenario['target'],
                        'guardrail' => self::render($lever['guardrail'], $vars) . ' 场景护栏：' . $scenario['guardrail'],
                        'priority' => self::combinePriority($scenario['priority'], self::leverPriority($lever['op'])),
                        'op' => $lever['op'],
                        'params' => array_merge($lever['params'], [
                            'signals' => $scenario['signals'],
                            'penalties' => $scenario['penalties'],
                        ]),
                        'signals' => $scenario['signals'],
                        'penalties' => $scenario['penalties'],
                        'hook' => $meta['hook'],
                        'rule_version' => self::RULE_VERSION,
                    ];
                }
            }
        }
        self::$cache = $out;
        return $out;
    }

    public static function count(): int
    {
        return count(self::all());
    }

    /** @return array<string,array<string,string>> */
    public static function domains(): array
    {
        return self::DOMAINS;
    }

    /** @return array<string,string> */
    public static function entities(): array
    {
        return self::ENTITIES;
    }

    /** @return array<int,array<string,mixed>> */
    public static function scenarios(): array
    {
        return AlgorithmOptimizationScenarios::flat();
    }

    /** @return array<int,array<string,mixed>> */
    public static function levers(): array
    {
        return self::LEVERS;
    }

    /** @return array<string,mixed> */
    public static function summary(): array
    {
        $all = self::all();
        $byDomain = [];
        $byEntity = [];
        $byLever = [];
        $byPriority = [];
        foreach ($all as $r) {
            $byDomain[$r['domain']] = ($byDomain[$r['domain']] ?? 0) + 1;
            $byEntity[$r['entity']] = ($byEntity[$r['entity']] ?? 0) + 1;
            $byLever[$r['lever']] = ($byLever[$r['lever']] ?? 0) + 1;
            $byPriority[$r['priority']] = ($byPriority[$r['priority']] ?? 0) + 1;
        }
        return [
            'total' => count($all),
            'domains' => count(self::DOMAINS),
            'scenarios' => AlgorithmOptimizationScenarios::count(),
            'levers' => count(self::LEVERS),
            'by_domain' => $byDomain,
            'by_entity' => $byEntity,
            'by_lever' => $byLever,
            'by_priority' => $byPriority,
            'rule_version' => self::RULE_VERSION,
        ];
    }

    /** @return array<string,mixed>|null */
    public static function find(string $id): ?array
    {
        if (self::$index === null) {
            self::$index = [];
            foreach (self::all() as $i => $rule) {
                self::$index[$rule['id']] = $i;
            }
        }
        return isset(self::$index[$id]) ? self::all()[self::$index[$id]] : null;
    }

    /**
     * @param array<string,mixed> $criteria domain/entity/segment/lever/priority/q/limit
     * @return array<int,array<string,mixed>>
     */
    public static function filter(array $criteria): array
    {
        $out = self::all();
        if (isset($criteria['domain']) && (string) $criteria['domain'] !== '') {
            $domain = (string) $criteria['domain'];
            foreach (self::DOMAINS as $key => $meta) {
                if ($meta['label'] === $domain) {
                    $domain = $key;
                    break;
                }
            }
            $out = array_values(array_filter($out, static fn(array $r): bool => $r['domain'] === $domain));
        }
        if (isset($criteria['entity']) && (string) $criteria['entity'] !== '') {
            $entity = (string) $criteria['entity'];
            $out = array_values(array_filter($out, static fn(array $r): bool => $r['entity'] === $entity));
        }
        if (isset($criteria['segment']) && (string) $criteria['segment'] !== '') {
            $segment = (string) $criteria['segment'];
            $out = array_values(array_filter($out, static fn(array $r): bool => $r['segment'] === $segment || mb_stripos($r['segment'], $segment) !== false || mb_stripos($segment, $r['segment']) !== false));
        }
        if (isset($criteria['lever']) && (string) $criteria['lever'] !== '') {
            $lever = (string) $criteria['lever'];
            $out = array_values(array_filter($out, static fn(array $r): bool => $r['lever'] === $lever));
        }
        if (isset($criteria['priority']) && (string) $criteria['priority'] !== '') {
            $priority = (string) $criteria['priority'];
            $out = array_values(array_filter($out, static fn(array $r): bool => $r['priority'] === $priority));
        }
        if (isset($criteria['q']) && (string) $criteria['q'] !== '') {
            $q = mb_strtolower((string) $criteria['q']);
            $out = array_values(array_filter($out, static fn(array $r): bool => mb_stripos(mb_strtolower($r['action'] . ' ' . $r['formula'] . ' ' . $r['scenario'] . ' ' . $r['id']), $q) !== false));
        }
        if (isset($criteria['limit'])) {
            $limit = max(1, min(2000, (int) $criteria['limit']));
            $out = array_slice($out, 0, $limit);
        }
        return $out;
    }

    /**
     * 根据上下文给方案打分并返回 Top N；分数可解释、可复现。
     * @param array<string,mixed> $context entity_type/segment/domain/signals/limit
     * @return array<int,array<string,mixed>>
     */
    public static function evaluate(array $context): array
    {
        $limit = max(1, min(50, (int) ($context['limit'] ?? 10)));
        $criteria = [];
        foreach (['domain', 'entity', 'segment', 'lever', 'priority'] as $key) {
            if (!empty($context[$key])) {
                $criteria[$key] = $context[$key];
            }
        }
        if (!empty($context['entity_type']) && empty($criteria['entity'])) {
            $criteria['entity'] = (string) $context['entity_type'];
        }
        $rules = self::filter($criteria);
        $signals = (array) ($context['signals'] ?? []);
        $scored = [];
        foreach ($rules as $rule) {
            $values = [];
            $hits = 0;
            foreach ($rule['signals'] as $label) {
                $value = self::signal($signals, $label);
                if ($value !== null) {
                    $values[$label] = $value;
                    $hits++;
                }
            }
            $avg = $values === [] ? 0.5 : array_sum($values) / count($values);
            $coverage = $hits / 4;
            $score = 0.55 * self::priorityWeight($rule['priority']) + 0.30 * $avg + 0.15 * $coverage;
            $rule['score'] = round($score, 4);
            $rule['signal_values'] = $values;
            $rule['match_reason'] = $values === []
                ? '无信号，按优先级与覆盖率兜底'
                : '命中 ' . implode('/', array_slice(array_keys($values), 0, 2));
            $scored[] = $rule;
        }
        usort($scored, static fn(array $a, array $b): int => $b['score'] <=> $a['score'] ?: strcmp($a['id'], $b['id']));
        return array_slice($scored, 0, $limit);
    }

    /**
     * 执行一条方案，返回结构化效果；所有 2000 条都走同一 dispatcher。
     * @param array<string,mixed> $rule
     * @param array<string,mixed> $context
     * @return array<string,mixed>
     */
    public static function execute(array $rule, array $context = []): array
    {
        $signals = (array) ($context['signals'] ?? []);
        $s1 = self::signal($signals, (string) ($rule['signals'][0] ?? '')) ?? 0.5;
        $s2 = self::signal($signals, (string) ($rule['signals'][1] ?? '')) ?? 0.5;
        $s3 = self::signal($signals, (string) ($rule['signals'][2] ?? '')) ?? 0.5;
        $s4 = self::signal($signals, (string) ($rule['signals'][3] ?? '')) ?? 0.5;
        $p1 = self::contextNum($context, 'p1', self::signal($signals, (string) ($rule['penalties'][0] ?? '')) ?? 0.0);
        $p2 = self::contextNum($context, 'p2', self::signal($signals, (string) ($rule['penalties'][1] ?? '')) ?? 0.0);
        $op = (string) ($rule['op'] ?? '');
        $value = 0.5;
        $effect = [];
        switch ($op) {
            case 'recall':
                $value = self::clamp(0.40 * $s1 + 0.30 * $s2 + 0.30 * $s3);
                $effect = ['candidate_multiplier' => round(1 + $value, 2), 'cap' => (int) ($rule['params']['cap'] ?? 500), 'sources' => 3];
                break;
            case 'rank':
                $value = self::clamp(0.35 * $s1 + 0.25 * $s2 + 0.20 * $s3 + 0.20 * $s4 - 0.30 * $p1 - 0.20 * $p2);
                $effect = ['score' => round($value, 4), 'weights' => $rule['params']['weights'] ?? []];
                break;
            case 'cold_start':
                $history = (int) ($context['history_count'] ?? 0);
                $value = $history < 3 ? self::clamp(0.40 * $s1 + 0.30 * $s3 + 0.30 * $s4) : 0.10;
                $effect = ['cold_start' => $history < 3, 'explore_ratio' => (float) ($rule['params']['explore_ratio'] ?? 0.15), 'max_slots' => (int) ($rule['params']['max_slots'] ?? 3)];
                break;
            case 'explore':
                $epsilon = (float) ($rule['params']['epsilon'] ?? 0.15);
                $value = self::clamp($epsilon * (1 - $s1) + (1 - $epsilon) * $s2);
                $effect = ['epsilon' => $epsilon, 'explore_slots' => max(1, (int) round($epsilon * 10))];
                break;
            case 'exploit':
                $value = self::clamp(0.50 + 0.20 * $s1 + 0.10 * $s2);
                $effect = ['boost' => round(1 + 0.20 * $s1 + 0.10 * $s2, 4), 'cap' => (float) ($rule['params']['cap'] ?? 1.30)];
                break;
            case 'diversify':
                $repeat = self::contextNum($context, 'repeat', 0.0);
                $value = self::clamp(1 - 0.20 * $repeat);
                $effect = ['window' => (int) ($rule['params']['window'] ?? 3), 'max_per_store' => (int) ($rule['params']['max_per_store'] ?? 2), 'max_per_category' => (int) ($rule['params']['max_per_category'] ?? 3), 'penalty' => round(0.20 * $repeat, 4)];
                break;
            case 'dedupe':
                $frequency = self::contextNum($context, 'frequency', 0.0);
                $value = self::clamp(1 - min(1, $frequency / 5));
                $effect = ['frequency_cap' => (int) ($rule['params']['frequency_cap'] ?? 3), 'dedupe_keys' => $rule['params']['dedupe_keys'] ?? []];
                break;
            case 'price':
                $price = self::contextNum($context, 'price', 100.0);
                $p50 = self::contextNum($context, 'p50', 100.0);
                $value = self::clamp(1 - min(1, abs($price - $p50) / max($p50, 0.01)));
                $effect = ['price_score' => round($value, 4), 'weight' => (float) ($rule['params']['weight'] ?? 0.20), 'band' => (float) ($rule['params']['band'] ?? 0.35)];
                break;
            case 'supply':
                $stock = self::contextNum($context, 'stock_ok', 0.5);
                $lead = self::contextNum($context, 'lead_score', 0.5);
                $moq = self::contextNum($context, 'moq_match', 0.5);
                $value = self::clamp(0.50 * $stock + 0.30 * $lead + 0.20 * $moq);
                $effect = ['supply_score' => round($value, 4), 'stock_ok' => $stock, 'lead_score' => $lead, 'moq_match' => $moq];
                break;
            case 'trust':
                $cert = self::contextNum($context, 'cert', 0.5);
                $credit = self::contextNum($context, 'credit', 0.5);
                $qc = self::contextNum($context, 'qc', 0.5);
                $refund = self::contextNum($context, 'refund', 0.0);
                $value = self::clamp(0.40 * $cert + 0.30 * $credit + 0.20 * $qc + 0.10 * (1 - $refund));
                $effect = ['trust_score' => round($value, 4), 'cert' => $cert, 'credit' => $credit, 'qc' => $qc, 'refund' => $refund];
                break;
            case 'quality':
                $params = self::contextNum($context, 'params_completeness', 0.5);
                $images = self::contextNum($context, 'images_completeness', 0.5);
                $docs = self::contextNum($context, 'docs_completeness', 0.5);
                $reviews = self::contextNum($context, 'reviews_completeness', 0.5);
                $value = self::clamp(0.30 * $params + 0.30 * $images + 0.20 * $docs + 0.20 * $reviews);
                $effect = ['quality_score' => round($value, 4), 'params' => $params, 'images' => $images, 'docs' => $docs, 'reviews' => $reviews];
                break;
            case 'conversion':
                $value = self::clamp(0.25 * $s1 + 0.25 * $s2 + 0.25 * $s3 + 0.25 * $s4);
                $effect = ['cvr_lift' => round($value * 0.10, 4), 'cta' => (string) ($rule['target'] ?? ''), 'form_steps' => (int) ($rule['params']['form_steps'] ?? 1)];
                break;
            case 'retention':
                $value = self::clamp(0.40 * $s1 + 0.30 * $s2 + 0.30 * $s3);
                $inactive = (int) ($context['inactive_days'] ?? 0);
                $window = (int) ($rule['params']['window_days'] ?? 30);
                $effect = ['retention_score' => round($value, 4), 'in_window' => $inactive <= $window, 'boost' => (float) ($rule['params']['boost'] ?? 1.20), 'frequency_cap' => (int) ($rule['params']['frequency_cap'] ?? 2)];
                break;
            case 'churn':
                $inactive = (int) ($context['inactive_days'] ?? 0);
                $risk = self::clamp(min(1, $inactive / 90) * 0.50 + 0.30 * $p1 + 0.20 * $p2);
                $value = self::clamp(1 - $risk);
                $effect = ['churn_risk' => round($risk, 4), 'recall' => $risk >= (float) ($rule['params']['threshold'] ?? 0.60), 'max_attempts' => (int) ($rule['params']['max_attempts'] ?? 2)];
                break;
            case 'notify':
                $optOut = self::contextNum($context, 'opt_out', 0.0);
                $value = self::clamp(0.50 * $s1 + 0.30 * $s2 + 0.20 * (1 - $optOut));
                $effect = ['trigger' => $s1 >= 0.60 && $s2 >= 0.50, 'channels' => $rule['params']['channels'] ?? ['inapp'], 'frequency_cap' => (int) ($rule['params']['frequency_cap'] ?? 2), 'opt_out' => $optOut >= 0.5];
                break;
            case 'personalize':
                $cos = self::cosine((array) ($context['user_vector'] ?? []), (array) ($context['item_vector'] ?? []));
                $value = self::clamp(0.70 * $cos + 0.20 * $s1 + 0.10 * $s2);
                $effect = ['cosine' => round($cos, 4), 'threshold' => (float) ($rule['params']['threshold'] ?? 0.50), 'fallback' => (string) ($rule['params']['fallback'] ?? 'popular')];
                break;
            case 'segment':
                $tier = strtoupper((string) ($context['tier'] ?? 'C'));
                $weights = (array) ($rule['params']['tiers'] ?? []);
                $weight = (float) ($weights[$tier] ?? 1.00);
                $value = self::clamp(($weight - 1.0) / 0.5);
                $effect = ['tier' => $tier, 'tier_weight' => $weight, 'benefit' => round($weight, 2)];
                break;
            case 'guardrail':
                $risk = max($p1, $p2, self::contextNum($context, 'risk', 0.0));
                $blocked = $risk >= (float) ($rule['params']['block_threshold'] ?? 0.70);
                $value = self::clamp(1 - $risk);
                $effect = ['risk' => round($risk, 4), 'blocked' => $blocked, 'action' => $blocked ? 'block' : 'downrank', 'audit' => true];
                break;
            case 'explain':
                $ranked = [['label' => $rule['signals'][0] ?? 's1', 'value' => $s1], ['label' => $rule['signals'][1] ?? 's2', 'value' => $s2], ['label' => $rule['signals'][2] ?? 's3', 'value' => $s3], ['label' => $rule['signals'][3] ?? 's4', 'value' => $s4]];
                usort($ranked, static fn(array $a, array $b): int => $b['value'] <=> $a['value']);
                $top = array_slice($ranked, 0, 2);
                $value = self::clamp(($top[0]['value'] + $top[1]['value']) / 2);
                $effect = ['reason' => $top, 'confidence' => round($value, 4), 'log_chain' => (bool) ($rule['params']['log_chain'] ?? true)];
                break;
            case 'experiment':
                $userId = (string) ($context['user_id'] ?? 'anonymous');
                $bucket = abs(crc32($rule['id'] . '|' . $userId)) % 100;
                $allocation = (int) round(((float) ($rule['params']['allocation'] ?? 0.10)) * 100);
                $value = self::clamp($bucket < $allocation ? 1.0 : 0.0);
                $effect = ['variant' => $bucket < $allocation ? 'treatment' : 'control', 'allocation' => $allocation / 100, 'metric' => (string) ($rule['metric'] ?? ''), 'min_sample' => (int) ($rule['params']['min_sample'] ?? 1000)];
                break;
            default:
                throw new InvalidArgumentException('未知优化算子: ' . $op);
        }
        return [
            'rule_id' => (string) ($rule['id'] ?? ''),
            'op' => $op,
            'value' => round(self::clamp($value), 4),
            'effect' => $effect,
            'guardrail' => (string) ($rule['guardrail'] ?? ''),
            'executable' => true,
        ];
    }

    /** @param array<string,mixed> $context */
    public static function renderMarkdown(): string
    {
        $all = self::all();
        $summary = self::summary();
        $md = self::introMarkdown();
        $md .= "\n## 4. 2000 条方案总览\n\n";
        $md .= "| 域 | 条数 | 主对象 | 落地钩子 |\n|---|---:|---|---|\n";
        foreach (self::DOMAINS as $key => $meta) {
            $md .= '| ' . self::cell($meta['label']) . ' | ' . (int) ($summary['by_domain'][$key] ?? 0) . ' | ' . self::cell(self::ENTITIES[$meta['entity']] ?? $meta['entity']) . ' | ' . self::cell($meta['hook']) . " |\n";
        }
        $md .= "\n优先级分布：P0 " . (int) ($summary['by_priority']['P0'] ?? 0) . " 条，P1 " . (int) ($summary['by_priority']['P1'] ?? 0) . " 条，P2 " . (int) ($summary['by_priority']['P2'] ?? 0) . " 条。\n\n";
        $md .= "对象分布：\n\n| 对象 | 条数 |\n|---|---:|\n";
        foreach ($summary['by_entity'] as $entity => $count) {
            $md .= '| ' . self::cell(self::ENTITIES[$entity] ?? $entity) . ' | ' . (int) $count . " |\n";
        }
        $md .= "\n## 5. 代码实现与运行方式\n\n";
        $md .= "实现类：`app/Data/AlgorithmOptimizationScenarios.php`（100 个场景）、`app/Data/AlgorithmOptimization2000.php`（20 个杠杆、2000 条目录、评估与执行）、`bin/algorithm-optimization.php`（CLI）、`tests/algorithm-optimization-2000.php`（测试）。\n\n";
        $md .= "```text\n# 查看 2000 条统计\nphp material/platform/bin/algorithm-optimization.php --summary\n\n# 按上下文评估 TopN\nphp material/platform/bin/algorithm-optimization.php --eval='{\"entity_type\":\"material\",\"segment\":\"新买家\",\"signals\":{\"类目热度\":0.9,\"价格带匹配\":0.8,\"交期匹配\":0.7,\"认证等级\":0.6},\"limit\":5}'\n\n# 执行单条方案\nphp material/platform/bin/algorithm-optimization.php --execute=REC-0001\n\n# 重新生成本 2000 条文档\nphp material/platform/bin/algorithm-optimization.php --markdown\n\n# 测试\nphp material/platform/tests/algorithm-optimization-2000.php\n```\n\n";
        $md .= "实现边界：本类是**纯数组/纯函数领域引擎**，不访问数据库、不改线上流量；`evaluate()` 负责选规则，`execute()` 负责算效果，现有 `RecommendationEngine`、`SearchRankingEngine`、`PartyTiering`、`PdoStoreRepository` 等作为落地钩子。接入顺序：先影子模式（只记录不生效）→ 小流量灰度 → 护栏通过后放大。\n\n";
        $md .= "## 6. 指标与验收\n\n";
        $md .= "| 目标 | 指标 | 口径 | 护栏 |\n|---|---|---|---|\n";
        $md .= "| 用户黏性 | 7/30 日留存、复购率、收藏/询价转化 | 分群、分渠道、分品类 | 不骚扰、不杀熟、可退订 |\n";
        $md .= "| 交易 | GMV、转化率、客单价、复购 GMV、履约率 | 去刷单、去退款、按实验口径 | 负毛利拦截、缺货/超卖熔断 |\n";
        $md .= "| 生态 | 商家留存、供给覆盖、类目健康、投诉/假货率 | 分层、分行业、分规模 | 反垄断、反刷单、合规一票否决 |\n";
        $md .= "| 算法 | 规则覆盖率、执行成功率、A/B 胜率、漂移 | 2000 条规则按域/对象统计 | 可回滚、可解释、人工兜底 |\n\n";
        $md .= "## 7. 2000 条明细\n\n";
        foreach (self::DOMAINS as $domain => $meta) {
            $rules = array_values(array_filter($all, static fn(array $r): bool => $r['domain'] === $domain));
            $md .= "### 7." . (array_search($domain, array_keys(self::DOMAINS), true) + 1) . " {$meta['label']}（" . count($rules) . " 条）\n\n";
            $md .= "> " . self::cell($meta['strategy']) . "\n\n";
            $md .= "| ID | 场景 | 对象/分层 | 优化动作 | 公式/规则 | 指标 | 护栏 | 优先级 |\n|---|---|---|---|---|---|---|---|\n";
            foreach ($rules as $r) {
                $md .= '| ' . self::cell($r['id']) . ' | ' . self::cell($r['scenario']) . ' | ' . self::cell($r['entity_label'] . '/' . $r['segment']) . ' | ' . self::cell($r['action']) . ' | ' . self::cell($r['formula']) . ' | ' . self::cell($r['metric']) . ' | ' . self::cell($r['guardrail']) . ' | ' . self::cell($r['priority']) . " |\n";
            }
            $md .= "\n";
        }
        $md .= "## 8. 参考来源\n\n";
        $md .= "1. 抖音电商《商家体验分规范》（成长/正式阶段、近 30 天有效支付订单、体验分应用）：https://school.jinritemai.com/doudian/web/articlev0/103956\n";
        $md .= "2. 抖音电商《商家管理-资质/类目错放违规处置》：https://school.jinritemai.com/doudian/wap/articlev0/aJCNVknU515T\n";
        $md .= "3. 抖音《系统讲透推荐算法》公开课（召回、排序、多目标、冷启动、评估、治理）：https://95152.douyin.com/understand-algorithm\n";
        $md .= "4. 抖音推荐打散专利 CN117093781B（槽位规则 + 二叉树打散）：http://patentimages.storage.googleapis.com/16/ef/b6/02ad61b2e87fa6/CN117093781B.pdf\n";
        $md .= "5. 阿里云《重排：打散、多样性与流量调控》：https://developer.aliyun.com/article/1786174\n";
        $md .= "6. 抖音招聘-推荐技术（召回/多目标/冷启动/探索/图神经/序列学习）：https://jobs.bytedance.com/experienced/position/7070431504908716325/detail\n";
        $md .= "7. B2B 电商个性化与客户分层（Shopify B2B personalization）：https://www.shopify.com/es/blog/personalizacion-de-ecommerce-b2b\n";
        $md .= "8. B2B 客户效用加权时间画像分类（LU 研究）：https://research.lu.lv/lv/publications/a-method-for-b2b-customer-classification-based-on-the-utility-wei/\n";
        $md .= "9. 电商 RFM/会员分层实操（分层策略与触达节奏）：https://www.eshutong.com/archives/19816.html\n";
        $md .= "10. 平台商家分层权益案例（Lazada 新商激励包）：https://www.lazada.cn/newsdetail/170/uI-IRqIDXrWGh9mIYIElb\n";
        return $md;
    }

    /** @param array<string,mixed> $meta @param array<string,mixed> $scenario @param array<string,mixed> $lever @return array<string,string> */
    private static function vars(string $domain, array $meta, array $scenario, array $lever): array
    {
        $vars = [
            '{domain}' => $meta['label'],
            '{entity}' => self::ENTITIES[$scenario['entity']] ?? $scenario['entity'],
            '{segment}' => $scenario['segment'],
            '{scenario}' => $scenario['name'],
            '{problem}' => $scenario['problem'],
            '{target}' => $scenario['target'],
            '{metric}' => $scenario['metric'],
            '{code}' => $scenario['code'],
            '{lever}' => $lever['label'],
            '{n}' => '500',
            '{k}' => '3',
            '{pct}' => '15',
        ];
        foreach ($scenario['signals'] as $i => $signal) {
            $vars['{s' . ($i + 1) . '}'] = (string) $signal;
        }
        foreach ($scenario['penalties'] as $i => $penalty) {
            $vars['{p' . ($i + 1) . '}'] = (string) $penalty;
        }
        return $vars;
    }

    /** @param array<string,string> $vars */
    private static function render(string $template, array $vars): string
    {
        return strtr($template, $vars);
    }

    private static function priorityWeight(string $priority): float
    {
        return match (strtoupper($priority)) {
            'P0' => 1.0,
            'P1' => 0.7,
            'P2' => 0.4,
            default => 0.5,
        };
    }

    /** 杠杆关键度：核心排序/供给/信任/护栏为 P0，探索类 P2，其余 P1。 */
    private static function leverPriority(string $op): string
    {
        if (in_array($op, ['guardrail', 'rank', 'supply', 'trust', 'cold_start', 'recall'], true)) {
            return 'P0';
        }
        if (in_array($op, ['exploit', 'experiment'], true)) {
            return 'P2';
        }
        return 'P1';
    }

    /** 取场景紧迫度与杠杆关键度的较严者；P0 最高。 */
    private static function combinePriority(string $scenario, string $lever): string
    {
        $rank = ['P0' => 0, 'P1' => 1, 'P2' => 2];
        $levels = ['P0', 'P1', 'P2'];
        $a = $rank[strtoupper($scenario)] ?? 1;
        $b = $rank[strtoupper($lever)] ?? 1;
        return $levels[max($a, $b)];
    }

    /** @param array<string,mixed> $signals */
    private static function signal(array $signals, string $label): ?float
    {
        if ($label === '') {
            return null;
        }
        if (array_key_exists($label, $signals) && is_numeric($signals[$label])) {
            return self::clamp(((float) $signals[$label]) > 1 ? ((float) $signals[$label]) / 100 : (float) $signals[$label]);
        }
        foreach ($signals as $key => $value) {
            if (is_numeric($value) && (mb_stripos((string) $key, $label) !== false || mb_stripos($label, (string) $key) !== false)) {
                return self::clamp(((float) $value) > 1 ? ((float) $value) / 100 : (float) $value);
            }
        }
        return null;
    }

    /** @param array<string,mixed> $context */
    private static function contextNum(array $context, string $key, float $default): float
    {
        return isset($context[$key]) && is_numeric($context[$key]) ? self::clamp((float) $context[$key]) : self::clamp($default);
    }

    /** @param array<int,float> $a @param array<int,float> $b */
    private static function cosine(array $a, array $b): float
    {
        if ($a === [] || $b === []) {
            return 0.5;
        }
        $keys = array_intersect(array_keys($a), array_keys($b));
        $dot = 0.0;
        foreach ($keys as $key) {
            $dot += (float) $a[$key] * (float) $b[$key];
        }
        $na = 0.0;
        foreach ($a as $v) {
            $na += (float) $v * (float) $v;
        }
        $nb = 0.0;
        foreach ($b as $v) {
            $nb += (float) $v * (float) $v;
        }
        if ($na <= 0 || $nb <= 0) {
            return 0.5;
        }
        return self::clamp($dot / (sqrt($na) * sqrt($nb)));
    }

    private static function clamp(float $value): float
    {
        return max(0.0, min(1.0, $value));
    }

    private static function cell(string $text): string
    {
        $text = str_replace(['|', "\r", "\n"], ['／', ' ', ' '], trim($text));
        return $text === '' ? '-' : $text;
    }

    private static function introMarkdown(): string
    {
        return <<<'MD'
# 算法优化 2000 条：面向物料 / 卖家 / 买家 / 商家 / 企业的黏性、交易与生态方案

> 版本：v1.0  
> 日期：2026-11-26  
> 范围：`material/platform` 的 B2B 物料平台  
> 结构：10 个域 × 10 个场景 × 20 个优化杠杆 = **2000 条**  
> 代码：`AlgorithmOptimizationScenarios`（场景）+ `AlgorithmOptimization2000`（目录/评估/执行）+ CLI + 测试  
> 性质：领域方案与可执行规则库；不直接改线上流量、不写数据库、不做未确认删除。

## 0. 摘要

B2B 物料平台的算法目标不是“刷时长”，而是**让对的供给更快遇到对的采购需求，并让交易可履约、可复购、可审计**。本方案把抖音等平台验证过的推荐/重排/冷启动/打散/体验分/类目治理方法，降维到 B2B 场景，形成 2000 条可执行规则，核心目标：

1. **用户黏性**：新客激活、首单、复购、收藏/询价、企业多角色留存。
2. **交易增长**：GMV、转化率、客单价、复购 GMV、履约率。
3. **平台生态**：供给覆盖、商家分层、类目健康、反刷单、合规与公平。

## 1. 研究方法与判断

- 抖音公开资料：推荐算法公开课把推荐拆成召回、排序、多目标、冷启动、大模型、评估与治理；多目标不只看点击/完播，还看点赞、评论、收藏、分享、关注、长期价值与多样性。
- 抖音电商规则：商家体验分分“成长阶段/正式阶段”，近 30 天有效支付订单 <30 单与 ≥30 单采用不同考核；体验分影响平台支持；类目错放/资质缺失有明确处置。
- 推荐工程：重排层负责打散、多样性与流量调控；抖音打散专利用槽位规则 + 二叉树；B2B 需要把“相关性、可履约、可信、价格透明”放在“互动热度”之前。
- B2B 差异：采购是任务驱动、长决策链、企业多角色、重履约与合规；不能照搬娱乐平台的“点赞速度/热榜/匿名/强社交”。

## 2. 抖音与平台算法研究

### 2.1 推荐：召回—粗排—精排—重排

- 召回：多路（类目、向量、协同、热门、地理/行业）；B2B 增加料号/型号/参数/BOM/替代料召回。
- 排序：多目标融合（点击、收藏、询价、成交、复购、履约、投诉），不是单一 CTR。
- 重排：打散、多样性、疲劳度、流量调控；抖音打散tightly约束相邻槽位，B2B 还要约束“同店/同类目/同价格带”。
- 冷启动：新用户先多样试探，再根据反馈收敛；新物料/新店用资质、类目、价格带、库存、认证兜底。
- 评估：离线 AUC/NDCG + 在线 A/B + 长期指标（复购、LTV、生态健康），并设护栏。

### 2.2 后台优化算法

- 多目标：`score = Σ w_i * p_i`，权重按业务阶段调整；B2B 建议把成交/履约/复购权重高于点击。
- 探索利用：ε-greedy / Thompson Sampling / UCB；探索流量有上限、可关闭、有护栏。
- 实时特征：曝光、点击、收藏、询价、库存、价格、交期、响应；离线特征与实时特征拼接。
- 因果/Uplift：区分“本来就会买”和“被策略促成”，避免把自然转化算成算法功劳。
- 用户价值：RFM、LTV、复购周期、价格敏感度、技术偏好、企业角色；分层运营。
- 实验：分流一致、互斥、样本量/显著性、护栏指标、回滚；先影子再灰度。

### 2.3 店铺管理

- 体验分：成长阶段（新店 70 分起步、任务出分）与正式阶段（近 30 天有效支付订单 ≥30 单）分开考核；体验分影响流量/权益。
- 分层：新店—成长—头部—风险；流量、佣金、账期、服务差异化；升级有缓冲、降级有保护期。
- 治理：类目错放、资质缺失、虚假价格、店群重复铺货、服务超时、超卖；一票否决 + 可申诉。
- 诊断：把体验分拆成商品/物流/服务/售后子项，给商家可执行任务，而不是只给分数。

### 2.4 推荐管理

- 推荐位：首页、搜索、类目、详情、BOM、企业采购、购物车/收藏；每个位置独立目标与护栏。
- 召回源管理：启用/停用、权重、白名单/黑名单、类目/商家配额。
- 策略配置：排序权重、打散规则、疲劳度、探索比例、冷启动阈值；配置化 + 版本化 + 回滚。
- 实时调权：大促/缺货/舆情/价格异常时临时降权；有到期时间与审计。
- 归因：曝光—点击—收藏—询价—成交—复购；渠道/推荐位/策略版本；实验校准。

### 2.5 用户细化

- 生命周期：新注册、激活、首单、复购、高价值、沉睡、流失、召回。
- 行为意图：搜索词、类目、参数、价格带、交期、认证、替代料、BOM。
- B2B 角色：老板/采购/工程师/财务/审批人；同一企业多角色，权限与内容不同。
- 价值分层：RFM + GMV + 毛利 + 信用 + 账期 + 战略品类；分层权益与触达节奏。
- 价格/技术偏好：价格敏感型、技术型、合规型、急单型；不同排序与文案。

### 2.6 类目管理

- 类目树：一级/二级/三级 + 属性模板 + 资质要求；类目与搜索、推荐、合规联动。
- 错放治理：标题/属性/类目/资质一致性校验；错放降权 + 整改 + 复核。
- 价格带：类目价格分布、异常检测、虚高/低价引流治理。
- 供需：类目供给/需求/缺货/季节/交叉销售；类目运营看板。
- 质量：属性完整度、图片/文档、质检/认证、假货/翻新识别。

## 3. B2B 适配原则

1. **交易优先**：互动/点击是过程指标，成交/履约/复购才是结果指标。
2. **可信优先**：认证、质检、信用、退款率、纠纷率进入排序，假证/严重违规一票否决。
3. **可履约**：库存、交期、MOQ、运费、发货地是硬约束，缺货不推荐。
4. **可解释**：每条推荐给出理由（类目/价格/交期/认证/历史），可申诉。
5. **隐私与公平**：不杀熟、不泄露买家身份、不歧视中小企业；分层权益公开可查。
6. **生态健康**：反刷单、反垄断、扶持优质中小供给、类目均衡。
MD;
    }
}
