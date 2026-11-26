<?php
declare(strict_types=1);

/**
 * 搜索功能优化方案 2000 条：10 个搜索域 × 10 个搜索场景 × 20 个优化杠杆。
 *
 * 每条方案包含：对象、场景、问题、动作、公式、指标、护栏、优先级、落地钩子。
 * 纯数组/纯函数，不访问数据库、不写文件；由 CLI 渲染 Markdown/CSV，由测试校验完整性。
 *
 * 研究与落地对照见 docs/SEARCH-OPTIMIZATION-2000.md。
 */
final class SearchOptimization2000
{
    public const RULE_VERSION = 'search-optimization-2000/v1';

    /** @var array<string,array<string,string>> */
    private const DOMAINS = [
        'query' => [
            'label' => '查询理解', 'prefix' => 'SQ', 'entity' => 'material',
            'hook' => 'SearchQueryParser + PdoSearchRepository',
            'strategy' => '归一化、分词、同义词、查询扩展、拼写纠错、意图识别，保证“用户怎么说”与“库怎么存”对齐',
        ],
        'token' => [
            'label' => '分词与ngram', 'prefix' => 'ST', 'entity' => 'material',
            'hook' => 'SearchRankingEngine + MySQL ngram FULLTEXT',
            'strategy' => '中文 2-gram、型号分段、CJK/ASCII 混合、停用词与单字兜底，兼顾召回与精确',
        ],
        'index' => [
            'label' => '索引构建', 'prefix' => 'SI', 'entity' => 'material',
            'hook' => 'PdoSearchIndexRepository + EnterpriseSearchIndexer',
            'strategy' => '倒排/FULLTEXT/持久化索引、增量同步、重建与一致性校验，索引可重建可回滚',
        ],
        'recall' => [
            'label' => '多路召回', 'prefix' => 'SR', 'entity' => 'material',
            'hook' => 'PdoSearchRepository + PdoLegacyPartRepository',
            'strategy' => 'listing/material/旧库/企业/站内索引多路召回，每路有界，穷举与性能平衡',
        ],
        'rank' => [
            'label' => '相关性排序', 'prefix' => 'SK', 'entity' => 'material',
            'hook' => 'SearchRankingEngine（BM25 + 字段加权 + RRF）',
            'strategy' => 'BM25 基线 + 字段加权 + 时效/质量信号 + RRF 融合，避免单一 CTR 排序',
        ],
        'filter' => [
            'label' => '过滤与分面', 'prefix' => 'SF', 'entity' => 'material',
            'hook' => 'PdoSearchRepository::search + facets',
            'strategy' => '状态/库存/等级/租户硬过滤前置，分面与结果同源，支持一次点击收窄',
        ],
        'page' => [
            'label' => '分页与游标', 'prefix' => 'SP', 'entity' => 'material',
            'hook' => 'PdoSearchRepository cursor + keyset',
            'strategy' => '有界候选池 + 不透明游标，深页不随全量增长，查询变化游标失效',
        ],
        'suggest' => [
            'label' => '补全与纠错', 'prefix' => 'SS', 'entity' => 'material',
            'hook' => 'PdoSearchRepository::suggest + typoVariants',
            'strategy' => '前缀/热度/历史补全 + 编辑距离纠错 + 零结果建议词，降低二次改写',
        ],
        'eval' => [
            'label' => '评测与实验', 'prefix' => 'SE', 'entity' => 'material',
            'hook' => 'QueryPlanAuditor + A/B 指标',
            'strategy' => 'NDCG@10/MRR/零结果率/首屏 CTR，离线采样 + 小流量 A/B + 护栏',
        ],
        'ops' => [
            'label' => '观测与护栏', 'prefix' => 'SO', 'entity' => 'platform',
            'hook' => 'MetricsRegistry + DegradationManager + 慢查询审计',
            'strategy' => 'P95/P99、慢查询、降级兜底、缓存命中、权限与限流，搜索故障不拖垮交易',
        ],
    ];

    /** @var array<int,array<string,mixed>> 10 个搜索场景 */
    private const SURFACES = [
        [
            'code' => 'global', 'name' => '全站搜索', 'segment' => '全站访客', 'entity' => 'material',
            'target' => '首屏命中率 ≥85%', 'problem' => '跨物料/企业/旧库召回不全，零结果无兜底',
            'signals' => ['标题/料号匹配', '库存可履约', '店铺评分', '上架时效'],
            'penalties' => ['缺货', '类目错放'], 'priority' => 'P0',
            'guardrail' => '零结果必须给建议词或兜底热销，不得静默空页', 'metric' => '首屏 CTR / 零结果率',
        ],
        [
            'code' => 'category', 'name' => '品类页搜索', 'segment' => '品类采购买家', 'entity' => 'material',
            'target' => '品类内零结果率 <5%', 'problem' => '品类筛选与关键词组合后召回塌陷',
            'signals' => ['品类匹配', '参数命中', '价格带', '交期'],
            'penalties' => ['品类错放', '已下架'], 'priority' => 'P0',
            'guardrail' => '品类过滤不得被放宽到其他品类', 'metric' => '品类页转化率',
        ],
        [
            'code' => 'legacy', 'name' => '旧库料号搜索', 'segment' => '工程师/维修', 'entity' => 'legacy',
            'target' => '型号召回率 ≥90%', 'problem' => '25,267 行旧库只有 LIKE 全扫，长尾型号召回差',
            'signals' => ['料号前缀', '描述命中', '参数值', '封装'],
            'penalties' => ['重复数据', '过期料号'], 'priority' => 'P0',
            'guardrail' => '旧库结果必须标注来源与“无价格/库存”', 'metric' => '旧库命中率 / 响应时间',
        ],
        [
            'code' => 'enterprise', 'name' => '企业名录搜索', 'segment' => '采购/BD', 'entity' => 'enterprise',
            'target' => '企业命中率 ≥80%', 'problem' => '中文企业名走 LIKE，行业/地域组合召回弱',
            'signals' => ['企业名', '行业', '地域', '规模/信用'],
            'penalties' => ['未认证', '已关闭'], 'priority' => 'P1',
            'guardrail' => '未公开企业不进入公开名录结果', 'metric' => '企业页到达率',
        ],
        [
            'code' => 'bom', 'name' => 'BOM 配单搜索', 'segment' => 'BOM 工程师', 'entity' => 'bom',
            'target' => '配单命中率 ≥85%', 'problem' => '料号+参数+替代料多条件，单一关键词召回不足',
            'signals' => ['料号精确', '参数替代', '库存', 'MOQ'],
            'penalties' => ['停产', '无替代'], 'priority' => 'P0',
            'guardrail' => '替代料必须可溯源，缺货不隐藏需提示', 'metric' => 'BOM 配单成功率',
        ],
        [
            'code' => 'api', 'name' => 'API v1 搜索', 'segment' => '集成客户', 'entity' => 'material',
            'target' => 'P99 <200ms', 'problem' => '第三方调用无游标/限流/字段过滤，深页拖库',
            'signals' => ['请求限流', '字段过滤', '游标', '租户隔离'],
            'penalties' => ['无 token', '超频'], 'priority' => 'P1',
            'guardrail' => 'API 不允许无界查询与无鉴权访问', 'metric' => 'API P99 / 错误率',
        ],
        [
            'code' => 'admin', 'name' => '后台运营搜索', 'segment' => '运营/审核', 'entity' => 'platform',
            'target' => '审核检索 <2s', 'problem' => '状态/时间/操作人多条件组合，后台列表慢',
            'signals' => ['状态过滤', '时间范围', '操作人', '批量'],
            'penalties' => ['越权数据', '敏感字段'], 'priority' => 'P1',
            'guardrail' => '后台搜索必须租户/权限隔离并留审计', 'metric' => '后台检索 P95',
        ],
        [
            'code' => 'message', 'name' => '消息中心搜索', 'segment' => '买卖双方', 'entity' => 'message',
            'target' => '消息可检索 <1s', 'problem' => '会话内消息无全文索引，只能顺序翻页',
            'signals' => ['会话范围', '发送者', '时间', '关键词'],
            'penalties' => ['已撤回', '跨租户'], 'priority' => 'P2',
            'guardrail' => '只能搜本会话/本租户可见消息', 'metric' => '消息检索成功率',
        ],
        [
            'code' => 'comment', 'name' => '评论社区搜索', 'segment' => '社区用户', 'entity' => 'comment',
            'target' => '评论召回 ≥90%', 'problem' => '评论按实体归属检索，无关键词入口',
            'signals' => ['实体归属', '状态', '情感词', '时间'],
            'penalties' => ['已删除', '广告'], 'priority' => 'P2',
            'guardrail' => '已删除/审核中评论不进入结果', 'metric' => '评论检索使用率',
        ],
        [
            'code' => 'file', 'name' => '文件库搜索', 'segment' => '企业成员', 'entity' => 'file',
            'target' => '文件命中 <1s', 'problem' => '文件名/类别/所有者/可见性组合，OR 条件走全表',
            'signals' => ['文件名', '类别', '所有者', '可见性'],
            'penalties' => ['无权限', '已回收'], 'priority' => 'P2',
            'guardrail' => '可见性过滤必须下推，不得先查后滤', 'metric' => '文件检索耗时',
        ],
    ];

    /** @var array<int,array<string,mixed>> 20 个优化杠杆 */
    private const LEVERS = [
        [
            'code' => 'normalize', 'label' => '查询归一化', 'op' => 'normalize',
            'action' => '对查询执行全角转半角、大小写折叠、单位与标点清洗，并限制 {n} 字符',
            'formula' => 'normalized = lower(fold_kana(trim(q))); len ≤ {n}',
            'guardrail' => '归一化不得改变料号/型号语义（保留 - _ / .）', 'params' => ['max_len' => 80],
        ],
        [
            'code' => 'tokenize', 'label' => '分词与ngram', 'op' => 'tokenize',
            'action' => 'CJK 连续串切 2-gram 并保留整串，ASCII 按型号分隔符再切，过滤停用词，最多 {n} 个 token',
            'formula' => 'tokens = bigram(cjk) ∪ segments(ascii) ∪ whole(cjk)', 'guardrail' => '单字/短词必须保留 LIKE 兜底', 'params' => ['max_tokens' => 24],
        ],
        [
            'code' => 'synonym', 'label' => '同义词扩展', 'op' => 'synonym',
            'action' => '用 material_alias / 品类关键词 / 常用别名扩展同义词，召回扩大 {pct}%',
            'formula' => 'expanded = q ∪ synonyms(q); synonym_match_weight = 0.8', 'guardrail' => '同义词命中降权，不能压过精确料号', 'params' => ['max_synonyms' => 5],
        ],
        [
            'code' => 'expand', 'label' => '查询扩展', 'op' => 'expand',
            'action' => '对型号/参数/品牌/替代料四向扩展，构造 OR 召回式而不是单关键词',
            'formula' => 'recall(q) = union(q, mpn(q), params(q), brand(q), substitutes(q))', 'guardrail' => '扩展只影响召回，不改变主排序信号', 'params' => ['max_or' => 12],
        ],
        [
            'code' => 'correct', 'label' => '拼写纠错', 'op' => 'correct',
            'action' => 'ASCII 词编辑距离 ≤1、中文 bigram 覆盖率 ≥{k}/10 时纠错，并标记 typo 供前端提示',
            'formula' => 'corrected = argmin_v edit_distance(token,v) if distance ≤ 1', 'guardrail' => '纠错结果必须展示原词与建议词，可一键还原', 'params' => ['max_distance' => 1],
        ],
        [
            'code' => 'autocomplete', 'label' => '自动补全', 'op' => 'autocomplete',
            'action' => '前缀 + 热度 + 历史三路补全，最多 {k} 条，回车即搜',
            'formula' => 'suggest = topk(prefix ∪ hot ∪ recent)', 'guardrail' => '补全不泄露无权限实体；空前缀不请求', 'params' => ['max_suggest' => 8],
        ],
        [
            'code' => 'recall', 'label' => '多路召回', 'op' => 'recall',
            'action' => 'listing/material/旧库/企业/站内索引五路召回，每路有界 {n} 条后合并',
            'formula' => 'candidates = ∪_i topN_i; N_i ≤ {n}', 'guardrail' => '单源最多 60 条，防止长尾淹没头部结果', 'params' => ['per_source' => 50],
        ],
        [
            'code' => 'bm25', 'label' => 'BM25排序', 'op' => 'rank',
            'action' => '用 BM25（k1=1.2，b=0.75）按 title/body/tags 三字段加权 5/1/3 重排',
            'formula' => 'score = Σ IDF(t)·tf·(k1+1)/(tf + k1·(1-b+b·dl/avgdl)); IDF 采用 BM25+ 非负形式', 'guardrail' => 'IDF 非负；短文档不得靠长度占优', 'params' => ['k1' => 1.2, 'b' => 0.75],
        ],
        [
            'code' => 'field_boost', 'label' => '字段加权', 'op' => 'rank',
            'action' => '料号/标题/标签/描述分级加权，精确料号命中提升 {k} 倍',
            'formula' => 'final = Σ w_f·score_f; w_title=5, w_tags=3, w_body=1', 'guardrail' => '精确命中不能被语义近似结果压过', 'params' => ['title' => 5, 'tags' => 3, 'body' => 1],
        ],
        [
            'code' => 'freshness', 'label' => '时效衰减', 'op' => 'rank',
            'action' => '上架/更新时间按 180 天半衰衰减，最多 +5% 时效分',
            'formula' => 'boost = 1 + 0.05·exp(-age_days/180)', 'guardrail' => '停产/过期料号不享受时效加权', 'params' => ['half_life_days' => 180],
        ],
        [
            'code' => 'quality', 'label' => '质量信任加权', 'op' => 'rank',
            'action' => '库存、店铺评分、质检等级、认证作为加法信号，缺失按 0 处理',
            'formula' => 'boost = 0.03·stock + 0.05·rating/5 + 0.10·quality', 'guardrail' => '信号缺失不惩罚；异常值先复核再加权', 'params' => ['stock' => 0.03, 'rating' => 0.05],
        ],
        [
            'code' => 'facet', 'label' => '分面聚合', 'op' => 'facet',
            'action' => '按来源/类型/品类/企业聚合分面计数，支持一次点击收窄结果',
            'formula' => 'facet[field] = count(group_by(field) over candidates)', 'guardrail' => '分面与结果同源，计数不得领先于过滤', 'params' => ['max_facets' => 8],
        ],
        [
            'code' => 'filter', 'label' => '过滤下推', 'op' => 'filter',
            'action' => '状态/库存/等级/租户硬过滤前置到 SQL，先过滤后排序',
            'formula' => 'results = rank(filter(candidates))', 'guardrail' => '过滤条件必须能命中索引；禁止先查后滤', 'params' => ['pushdown' => true],
        ],
        [
            'code' => 'dedupe', 'label' => '结果去重', 'op' => 'dedupe',
            'action' => '同 material/同店/同料号去重，保留相关性最高一条，不同商家报价保留',
            'formula' => 'dedupe_key = material_id or (store_id, part_number)', 'guardrail' => '去重不丢不同商家的有效报价', 'params' => ['keys' => ['material_id', 'store_id+part_number']],
        ],
        [
            'code' => 'diversify', 'label' => '多样性打散', 'op' => 'diversify',
            'action' => '同店最多 2 条、同品类最多 3 条，滑动窗口 3 条内不重复同实体',
            'formula' => 'max_per_store=2; max_per_category=3; window=3', 'guardrail' => '打散不得牺牲 Top1 相关性', 'params' => ['max_per_store' => 2, 'max_per_category' => 3],
        ],
        [
            'code' => 'rrf', 'label' => 'RRF融合', 'op' => 'rank',
            'action' => '关键词路与语义/多字段路用 RRF 融合，k=60，兼顾精确与泛化',
            'formula' => 'score(d) = Σ_i 1/(60 + rank_i(d))', 'guardrail' => '融合后仍走业务护栏与降级', 'params' => ['k' => 60],
        ],
        [
            'code' => 'pagination', 'label' => '游标分页', 'op' => 'pagination',
            'action' => '有界候选池 + 不透明游标翻页，深页成本 O({k})，查询变化游标自动失效',
            'formula' => 'cursor = base64({v,offset,hash(q)}); offset ≤ {n}', 'guardrail' => '非法/过期游标回退首页，不报 500', 'params' => ['max_offset' => 480],
        ],
        [
            'code' => 'cache', 'label' => '搜索缓存', 'op' => 'cache',
            'action' => '热门查询/分面/建议词缓存 30–60s，下架/改价按版本号主动失效',
            'formula' => 'cache_key = hash(q + filters + sort + version)', 'guardrail' => '不可缓存越权结果；失效必须及时', 'params' => ['ttl' => 45],
        ],
        [
            'code' => 'evaluate', 'label' => '相关性评测', 'op' => 'evaluate',
            'action' => '用 NDCG@10/MRR/零结果率/首屏 CTR 做离线评测与小流量 A/B',
            'formula' => 'NDCG@k = DCG@k / IDCG@k; MRR = mean(1/rank_first_relevant)', 'guardrail' => '实验护栏：零结果率不升、P99 不退化', 'params' => ['k' => 10, 'ab_min_sample' => 1000],
        ],
        [
            'code' => 'guardrail', 'label' => '降级与护栏', 'op' => 'guardrail',
            'action' => 'FULLTEXT 超时/异常时降级 LIKE 兜底，记录指标并告警，权限过滤始终生效',
            'formula' => 'fallback = LIKE(q) if match_timeout or match_error', 'guardrail' => '降级不绕过权限/租户过滤，不影响交易链路', 'params' => ['timeout_ms' => 800],
        ],
    ];

    /** @var array<int,array<string,mixed>>|null */
    private static ?array $cache = null;

    /** @var array<string,int>|null */
    private static ?array $index = null;

    /** @return array<int,array<string,mixed>> */
    public static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        $out = [];
        foreach (self::DOMAINS as $domain => $meta) {
            $i = 0;
            foreach (self::SURFACES as $surface) {
                foreach (self::LEVERS as $lever) {
                    $i++;
                    $vars = self::vars($domain, $meta, $surface, $lever);
                    $leverAction = self::render((string) $lever['action'], $vars);
                    $action = '在' . $meta['label'] . '域，面向「' . $surface['name'] . '」（' . $surface['segment'] . '），针对“' . $surface['problem'] . '”，执行「' . $lever['label'] . '」：' . $leverAction . '。目标 ' . $surface['target'] . '；结合 ' . implode('/', $surface['signals']) . '，用 ' . $surface['penalties'][0] . '/' . $surface['penalties'][1] . ' 降权；策略要点：' . $meta['strategy'] . '。';
                    $out[] = [
                        'id' => $meta['prefix'] . '-' . str_pad((string) $i, 4, '0', STR_PAD_LEFT),
                        'domain' => $domain,
                        'domain_label' => $meta['label'],
                        'surface' => $surface['name'],
                        'surface_code' => $surface['code'],
                        'entity' => $surface['entity'],
                        'entity_label' => self::entityLabel($surface['entity']),
                        'segment' => $surface['segment'],
                        'problem' => $surface['problem'],
                        'lever' => $lever['code'],
                        'lever_label' => $lever['label'],
                        'op' => $lever['op'],
                        'action' => $action,
                        'formula' => self::render((string) $lever['formula'], $vars),
                        'metric' => $surface['metric'],
                        'target' => $surface['target'],
                        'guardrail' => self::render((string) $lever['guardrail'], $vars) . ' 场景护栏：' . $surface['guardrail'],
                        'priority' => self::combinePriority($surface['priority'], self::leverPriority($lever['op'])),
                        'hook' => $meta['hook'],
                        'params' => array_merge($lever['params'], ['signals' => $surface['signals'], 'penalties' => $surface['penalties']]),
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

    /** @return array<int,array<string,mixed>> */
    public static function surfaces(): array
    {
        return self::SURFACES;
    }

    /** @return array<int,array<string,mixed>> */
    public static function levers(): array
    {
        return self::LEVERS;
    }

    /** @return array<string,mixed> */
    public static function summary(): array
    {
        $byDomain = [];
        $bySurface = [];
        $byLever = [];
        $byPriority = [];
        foreach (self::all() as $rule) {
            $byDomain[$rule['domain']] = ($byDomain[$rule['domain']] ?? 0) + 1;
            $bySurface[$rule['surface']] = ($bySurface[$rule['surface']] ?? 0) + 1;
            $byLever[$rule['lever']] = ($byLever[$rule['lever']] ?? 0) + 1;
            $byPriority[$rule['priority']] = ($byPriority[$rule['priority']] ?? 0) + 1;
        }
        return [
            'total' => count(self::all()),
            'domains' => count(self::DOMAINS),
            'surfaces' => count(self::SURFACES),
            'levers' => count(self::LEVERS),
            'per_domain' => count(self::SURFACES) * count(self::LEVERS),
            'by_domain' => $byDomain,
            'by_surface' => $bySurface,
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
     * @param array<string,mixed> $criteria domain/surface/lever/priority/q/limit
     * @return array<int,array<string,mixed>>
     */
    public static function filter(array $criteria): array
    {
        $out = self::all();
        foreach (['domain' => 'domain', 'surface' => 'surface', 'lever' => 'lever', 'priority' => 'priority'] as $key => $field) {
            if (!isset($criteria[$key]) || (string) $criteria[$key] === '') {
                continue;
            }
            $needle = (string) $criteria[$key];
            if ($key === 'domain') {
                foreach (self::DOMAINS as $domainKey => $meta) {
                    if ($meta['label'] === $needle) {
                        $needle = $domainKey;
                        break;
                    }
                }
            }
            $out = array_values(array_filter($out, static fn(array $r): bool => (string) $r[$field] === $needle));
        }
        if (isset($criteria['q']) && (string) $criteria['q'] !== '') {
            $needle = mb_strtolower((string) $criteria['q']);
            $out = array_values(array_filter($out, static fn(array $r): bool => mb_stripos((string) $r['action'] . ' ' . $r['formula'], $needle) !== false));
        }
        $limit = isset($criteria['limit']) ? max(1, (int) $criteria['limit']) : 2000;
        return array_slice($out, 0, $limit);
    }

    public static function renderMarkdown(): string
    {
        $all = self::all();
        $summary = self::summary();
        $md = self::introMarkdown();
        $md .= "\n## 4. 2000 条总览\n\n";
        $md .= "| 搜索域 | 条数 | 对象 | 落地钩子 |\n|---|---:|---|---|\n";
        foreach (self::DOMAINS as $key => $meta) {
            $md .= '| ' . self::cell($meta['label']) . ' | ' . (int) ($summary['by_domain'][$key] ?? 0) . ' | ' . self::cell(self::entityLabel($meta['entity'])) . ' | ' . self::cell($meta['hook']) . " |\n";
        }
        $md .= "\n优先级分布：P0 " . (int) ($summary['by_priority']['P0'] ?? 0) . " 条，P1 " . (int) ($summary['by_priority']['P1'] ?? 0) . " 条，P2 " . (int) ($summary['by_priority']['P2'] ?? 0) . " 条。\n\n";
        $md .= "场景分布：\n\n| 场景 | 条数 |\n|---|---:|\n";
        foreach ($summary['by_surface'] as $surface => $count) {
            $md .= '| ' . self::cell($surface) . ' | ' . (int) $count . " |\n";
        }
        $md .= "\n每个域覆盖 20 个杠杆；每个杠杆在 10 个场景各 10 条，共 100 条；合计 2000 条。\n\n";
        $md .= "## 5. 已落地的搜索代码（与方案对应）\n\n";
        $md .= "| 组件 | 能力 | 对应方案域 |\n|---|---|---|\n";
        $md .= "| `app/Data/SearchQueryParser.php` | 归一化、CJK 2-gram、型号分段、布尔式、LIKE 兜底、编辑距离纠错、高亮 | SQ / ST / SS |\n";
        $md .= "| `app/Data/SearchRankingEngine.php` | BM25 + 字段加权 + 时效/质量信号 + 纠错兜底 + RRF + 分面 + 摘要 | SK / SR |\n";
        $md .= "| `app/Repository/PdoSearchRepository.php` | 五源召回、MySQL MATCH/ LIKE 兜底、分面、游标、建议词、商品卡映射 | SR / SF / SP / SS |\n";
        $md .= "| `app/Repository/PdoSearchIndexRepository.php` | 持久化索引 upsert（MySQL 原子）、MATCH 检索、suggest、facets | SI / SS |\n";
        $md .= "| `app/Repository/PdoLegacyPartRepository.php` | 旧库 ngram FULLTEXT 命中 + LIKE 兜底 + 建议词 | SR / ST / SS |\n";
        $md .= "| `views/pages/search.php` | 搜索页统一渲染：分面 chips、在售卡片、其他来源、建议词、下一页游标 | SF / SP / SS |\n";
        $md .= "| `app/Api.php` + `api/openapi.json` | `GET /api/v1/search`：q/type/limit/cursor + facets + 演示模式回退 | SR / SP / API |\n\n";
        $md .= "## 6. 运行方式\n\n";
        $md .= "```text\n# 查看 2000 条统计\nphp material/platform/bin/search-optimization.php --summary\n\n# 按域/场景/杠杆/优先级筛选\nphp material/platform/bin/search-optimization.php --list --domain=ranking --surface=全站搜索 --lever=bm25 --limit=10\n\n# 重新生成本文档\nphp material/platform/bin/search-optimization.php --markdown\n\n# 导出 CSV\nphp material/platform/bin/search-optimization.php --csv=storage/search-2000.csv\n\n# 测试\nphp material/platform/tests/search-optimization-2000.php\nphp material/platform/tests/search-query-parser.php\nphp material/platform/tests/search-ranking.php\nphp material/platform/tests/search-repository.php\nphp material/platform/tests/search-index-persistence.php\n```\n\n";
        $md .= "## 7. 指标与验收\n\n";
        $md .= "| 目标 | 指标 | 口径 | 护栏 |\n|---|---|---|---|\n";
        $md .= "| 相关性 | NDCG@10、MRR、首屏命中率 | 离线 200 条标注查询 + 抽样人工 | 零结果率不升 |\n";
        $md .= "| 性能 | P50/P95/P99、慢查询数 | 本机 + 生产只读副本 | FULLTEXT 超时降级 LIKE |\n";
        $md .= "| 转化 | 首屏 CTR、搜索→详情→询价 | 分渠道/品类/端 | 不刷量、不误导 |\n";
        $md .= "| 稳定性 | 索引同步延迟、缓存命中率 | 增量同步 + 事件 | 索引可重建、可回滚 |\n\n";
        $md .= "## 8. 2000 条明细\n\n";
        $n = 0;
        foreach (self::DOMAINS as $domain => $meta) {
            $rules = array_values(array_filter($all, static fn(array $r): bool => $r['domain'] === $domain));
            $md .= '### 8.' . (++$n) . ' ' . $meta['label'] . "（" . count($rules) . " 条）\n\n";
            $md .= '> ' . self::cell($meta['strategy']) . "\n\n";
            $md .= "| ID | 场景 | 杠杆 | 优化动作 | 公式/规则 | 指标 | 护栏 | 优先级 |\n|---|---|---|---|---|---|---|---|\n";
            foreach ($rules as $r) {
                $md .= '| ' . self::cell($r['id']) . ' | ' . self::cell($r['surface']) . ' | ' . self::cell($r['lever_label']) . ' | ' . self::cell($r['action']) . ' | ' . self::cell($r['formula']) . ' | ' . self::cell($r['metric']) . ' | ' . self::cell($r['guardrail']) . ' | ' . self::cell($r['priority']) . " |\n";
            }
            $md .= "\n";
        }
        $md .= "## 9. 参考来源（全网搜索算法研究）\n\n";
        $md .= "1. Okapi BM25 公式与参数（k1=1.2、b=0.75、BM25+ 非负 IDF 形式）：https://pkg.go.dev/github.com/richardwooding/file-search-on/internal/bm25\n";
        $md .= "2. MySQL 8.0 ngram Full-Text Parser（CJK 无空格分词、ngram_token_size）：https://dev.mysql.com/doc/refman/8.0/en/fulltext-search-ngram.html\n";
        $md .= "3. MySQL Full-Text Search Functions（BOOLEAN 模式、MATCH 语法）：https://dev.mysql.com/doc/refman/8.0/en/fulltext-search.html\n";
        $md .= "4. 混合检索与 RRF（BM25 + 向量按排名融合）：https://learn.microsoft.com/azure/search/hybrid-search-ranking\n";
        $md .= "5. 拼写容错与 Trie/编辑距离 Top-k 检索（TUM）：https://www.edu.sot.tum.de/fileadmin/w00bed/ddi/Publikationen/2005-09/2008-Krugel.pdf\n";
        $md .= "6. 搜索相关性评测与 NDCG/MRR/Precision@k 实现参考：https://github.com/babushkai/system-design-patterns/blob/main/14-search-systems/05-search-relevance-tuning.md\n";
        $md .= "7. Learning to Rank 中的 BM25 参数与专家检索实验：https://ar5iv.labs.arxiv.org/html/1302.0413\n";
        $md .= "8. 搜索系统工程与召回/排序分层（system design patterns）：https://github.com/babushkai/system-design-patterns/tree/main/14-search-systems\n";
        return $md;
    }

    /** @param array<string,mixed> $meta @param array<string,mixed> $surface @param array<string,mixed> $lever @return array<string,string> */
    private static function vars(string $domain, array $meta, array $surface, array $lever): array
    {
        $vars = [
            '{domain}' => $meta['label'],
            '{entity}' => self::entityLabel($surface['entity']),
            '{surface}' => $surface['name'],
            '{segment}' => $surface['segment'],
            '{problem}' => $surface['problem'],
            '{target}' => $surface['target'],
            '{metric}' => $surface['metric'],
            '{lever}' => $lever['label'],
            '{strategy}' => $meta['strategy'],
            '{n}' => '50',
            '{k}' => '3',
            '{pct}' => '15',
        ];
        foreach ($surface['signals'] as $i => $signal) {
            $vars['{s' . ($i + 1) . '}'] = (string) $signal;
        }
        foreach ($surface['penalties'] as $i => $penalty) {
            $vars['{p' . ($i + 1) . '}'] = (string) $penalty;
        }
        return $vars;
    }

    /** @param array<string,string> $vars */
    private static function render(string $template, array $vars): string
    {
        return strtr($template, $vars);
    }

    private static function entityLabel(string $entity): string
    {
        return match ($entity) {
            'material' => '物料',
            'legacy' => '旧库料号',
            'enterprise' => '企业',
            'bom' => 'BOM',
            'platform' => '平台',
            'message' => '消息',
            'comment' => '评论',
            'file' => '文件',
            default => $entity,
        };
    }

    private static function leverPriority(string $op): string
    {
        if (in_array($op, ['rank', 'recall', 'filter', 'guardrail', 'pagination'], true)) {
            return 'P0';
        }
        if (in_array($op, ['diversify', 'cache', 'facet'], true)) {
            return 'P1';
        }
        return 'P1';
    }

    private static function combinePriority(string $surface, string $lever): string
    {
        $rank = ['P0' => 0, 'P1' => 1, 'P2' => 2];
        $levels = ['P0', 'P1', 'P2'];
        $a = $rank[strtoupper($surface)] ?? 1;
        $b = $rank[strtoupper($lever)] ?? 1;
        return $levels[max($a, $b)];
    }

    private static function cell(string $text): string
    {
        return str_replace(['|', "\r", "\n"], ['\\|', ' ', ' '], $text);
    }

    private static function introMarkdown(): string
    {
        return <<<'MD'
# 搜索功能优化方案 2000 条（研究 + 可执行目录）

> 版本：v1.0
> 日期：2026-11-26
> 范围：`material/platform` 搜索面（全站搜索、品类页、旧库料号、企业名录、BOM 配单、API、后台、消息、评论、文件）
> 结构：10 个搜索域 × 10 个搜索场景 × 20 个优化杠杆 = **2000 条**
> 代码：`SearchQueryParser` + `SearchRankingEngine` + `PdoSearchRepository` + `PdoSearchIndexRepository` + `PdoLegacyPartRepository` + `views/pages/search.php` + `Api::/api/v1/search`
> 性质：方案目录与可执行规则库；不修改线上流量、不写数据库、不做未确认删除。

## 0. 摘要

B2B 物料搜索的核心不是“猜你喜欢”，而是**把对的料号在对的筛选条件下、以可履约的报价稳定召回出来**。本方案基于最新数据库与代码现状，把全网搜索工程中经过验证的做法（BM25 相关性、CJK ngram 分词、多路召回、RRF 融合、拼写容错、分面与游标、NDCG 评测）降维到本平台，形成 2000 条可执行方案，并已把核心能力落到搜索相关代码。

## 1. 最新基线与问题

- 数据库 `mats_platform_next2`：**162 张基表 + 5 视图**（不断增长）；`legacy_part` **25,267 行**；`listing`/`material` 各 199 行；`sc_search_index` 0 行（索引尚未回填）。
- FULLTEXT：`listing.ft_listing(title,description)`、`material.ft_material(name,description)` 已是 **ngram** parser；`legacy_part.ft_legacy_search(part_number,component_name,description,value)` 已由前序索引方案补齐；`sc_enterprise.ft_sc_enterprise` 仍是默认 parser，中文不可靠。
- 代码现状：全站搜索此前在 PHP 内存过滤（`array_filter`），旧库搜索为 4 列 `LIKE '%q%'` 全扫，搜索索引仓储只有 LIKE；**已有 ngram 索引未被使用**。
- 目标：首屏命中率、零结果率、P95/P99、索引同步延迟四个指标可观测、可回归。

## 2. 全网搜索算法研究要点

1. **倒排索引与分词**：搜索的基础是“文档 → 词项”映射；中文无空格，业界用 2-gram/词典分词。MySQL 提供 ngram parser（`ngram_token_size` 默认 2），适合本平台“型号 + 中文描述”混合场景；英文/型号走空白与 `- _ / .` 分隔。
2. **相关性排序**：BM25 是关键词检索事实标准，`score = Σ IDF·tf·(k1+1)/(tf + k1(1-b+b·dl/avgdl))`，常用 `k1=1.2, b=0.75`；BM25+ 用非负 IDF，避免高频词负分。B2B 场景再把库存、交期、质检、店铺评分作为加法信号，而不是纯 CTR 排序。
3. **多路召回与融合**：单路召回必然漏；业界用关键词 + 向量/多字段多路并行，再用 RRF（`Σ 1/(k+rank_i)`，k=60）融合。本平台先落地五路：listing、旧库、企业、站内索引、同义词扩展，均设每路上限。
4. **拼写容错**：ASCII 型号用编辑距离 ≤1；中文用 bigram 覆盖率，召回后标记 typo 并给“你是不是想搜”。纠错只在零结果/低召回时触发，避免误纠型号。
5. **自动补全与分面**：前缀 + 热度 + 历史三路补全；分面（来源/类型/品类/企业）让用户一次点击收窄，减少改写。
6. **分页与性能**：搜索面用“有界候选池 + 不透明游标”，深页成本不随全量增长；避免 `OFFSET` 大偏移与无界查询。
7. **评测**：离线用 NDCG@10、MRR、Precision@k；在线看首屏 CTR、零结果率、搜索→详情转化；任何排序改动先影子再小流量 A/B，并设护栏。
8. **工程边界**：索引可重建、可回滚；FULLTEXT 超时降级 LIKE；权限/租户过滤必须下推到 SQL，不能被搜索性能优化绕过。

## 3. 本平台落地映射

| 层 | 实现 | 说明 |
|---|---|---|
| 查询理解 | `SearchQueryParser::parse()` | 归一化、CJK 2-gram、型号分段、布尔式、LIKE 兜底、纠错候选、高亮 |
| 相关性 | `SearchRankingEngine` | BM25 + 字段加权（title 5 / body 1 / tags 3）+ 时效/质量信号 + RRF + 分面 |
| 召回 | `PdoSearchRepository` | MySQL MATCH（ngram）或 LIKE 兜底；listing / 旧库 / 企业 / 站内索引多路；每路有界 |
| 索引 | `PdoSearchIndexRepository` + `EnterpriseSearchIndexer` | `sc_search_index` 原子 upsert、MATCH 检索、suggest、facets；FULLTEXT 缺失时自动 LIKE |
| 旧库 | `PdoLegacyPartRepository` | `ft_legacy_search` 命中走 MATCH，否则原 LIKE 路径，行为兼容 |
| 入口 | `views/pages/search.php`、`Api::/api/v1/search` | 分面 chips、在售卡片、其他来源、建议词、游标翻页；API 同步支持 |
| 评测/观测 | `QueryPlanAuditor`、`MetricsRegistry`、慢查询 | EXPLAIN 审计、P95/P99、降级与告警 |

MD;
    }
}
