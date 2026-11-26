<?php
declare(strict_types=1);
/**
 * 生成 200 条搜索优化代码任务队列。
 * 运行：php material/platform/bin/build-search-code-tasks-200.php
 * 产出：storage/search-code-tasks-200.csv + docs/SEARCH-CODE-TASKS-200.md
 */
$domains = [
    'SEO' => [
        'label' => '抓取与索引卫生',
        'priority' => 'P0',
        'hint' => 'framework/CuiLayout.php, app/Router.php, public/robots.txt',
        'actions' => [
            'CuiLayout 增加按页 robots 选项',
            '后台/账户/订单/支付页面 noindex',
            '内部搜索页 noindex,follow',
            '搜索结果筛选/排序 URL noindex',
            'canonical 生成器与规范化',
            '筛选/分页 canonical 规则',
            '不存在商品返回 404',
            '已删除商品返回 410',
            'demo/空详情页不进入索引',
            'robots.txt 使用生产域名',
            '删除重复 sitemap 路由',
            '尾斜杠与大小写 URL 规范化',
            '追踪参数 canonical 清理',
            '品类分页 canonical 策略',
            'hreflang 预留与中文默认',
            '商品页 meta description 生成',
            '标题模板与重复标题检测',
            '详情页唯一 H1 校验',
            '商品页 Open Graph 补全',
            '索引卫生自动回归测试',
        ],
    ],
    'SITEMAP' => [
        'label' => 'Sitemap 与 URL 发现',
        'priority' => 'P0',
        'hint' => 'app/Router.php, public/robots.txt, bin/',
        'actions' => [
            'sitemap index 路由',
            '商品 listing sitemap',
            '品类 sitemap',
            '企业 sitemap',
            'lastmod 写入',
            'sitemap gzip 输出',
            '50,000 URL 分片',
            '排除 inactive/deleted 商品',
            'sitemap 单测',
            'robots 引用生产 sitemap',
            '统一商品 URL 构造器',
            'URL slug/ID 规则文档',
            '分页 sitemap 策略',
            '旧库薄页 noindex 策略',
            'sitemap 缓存与 ETag',
            'sitemap 生成 CLI',
            'Search Console 提交清单',
            '断链 URL 扫描',
            'sitemap index 回归测试',
            'sitemap 新鲜度监控',
        ],
    ],
    'STRUCT' => [
        'label' => '结构化数据',
        'priority' => 'P0',
        'hint' => 'views/pages/detail.php, category.php, home.php',
        'actions' => [
            'Product JSON-LD',
            'Offer 价格/币种',
            'availability 状态映射',
            'itemCondition 状态映射',
            'Brand/manufacturer 字段',
            'BreadcrumbList',
            'Organization 首页标记',
            'ItemList 品类标记',
            'AggregateRating 真实评价门禁',
            '无价格不输出 Offer.price',
            'JSON-LD CSP nonce',
            'Schema Validator 测试',
            '商品 canonical 一致',
            '品类页 schema 校验',
            '企业页 schema 校验',
            '搜索页不输出富结果 schema',
            'Rich Results 检查清单',
            '结构化数据降级策略',
            'schema 字段字典',
            '结构化数据回归测试',
        ],
    ],
    'MYSQL' => [
        'label' => 'MySQL 索引与检索',
        'priority' => 'P0',
        'hint' => 'database/, app/Repository/PdoSearchIndexRepository.php',
        'actions' => [
            'sc_search_index FULLTEXT 索引',
            'ngram parser 配置确认',
            '搜索索引字段补全',
            'status/entity_type 复合索引',
            'entity 唯一键校验',
            'listing FULLTEXT 使用',
            'material FULLTEXT 使用',
            'legacy FULLTEXT 使用',
            'enterprise 中文 parser 修复',
            '索引回填 SQL',
            '批量 upsert 幂等',
            'keyset 分页查询',
            'EXPLAIN 基线',
            '慢查询日志接入',
            '只读副本路由',
            '索引膨胀检查',
            'additive DDL 评审稿',
            '搜索事件表设计',
            '搜索索引分片规划',
            '查询超时/LIKE 降级',
        ],
    ],
    'QUERY' => [
        'label' => '查询理解',
        'priority' => 'P0',
        'hint' => 'app/Data/SearchQueryParser.php',
        'actions' => [
            '电阻单位归一化',
            '电容单位归一化',
            '封装公制/英制映射',
            '品牌别名映射',
            '精确 MPN 识别',
            'CJK 2-gram 回归',
            'ASCII 型号分段',
            '停用词安全过滤',
            '同义词扩展',
            '查询意图分类',
            '零结果查询放宽',
            '编辑距离纠错',
            '引号短语查询',
            '筛选参数提取',
            '品类意图推断',
            '数值范围解析',
            '角色/租户上下文',
            '长度与控制字符安全',
            '摘要高亮一致性',
            '查询解析回归测试',
        ],
    ],
    'RANK' => [
        'label' => '召回与排序',
        'priority' => 'P1',
        'hint' => 'app/Data/SearchRankingEngine.php, PdoSearchRepository.php',
        'actions' => [
            'BM25 字段权重校准',
            '精确 MPN 置顶',
            '品牌精确匹配加权',
            '库存/可履约加权',
            '交期权重',
            '质检等级权重',
            '时效衰减',
            '重复物料合并',
            '店铺多样性',
            'RRF 混合路',
            '品类意图加权',
            '零结果兜底',
            'total 语义明确',
            '游标稳定性',
            'NDCG 评测钩子',
            'A/B 影子开关',
            '排序护栏',
            '排序解释字段',
            '权重配置化',
            '排序回归测试',
        ],
    ],
    'UI' => [
        'label' => '搜索页面与交互',
        'priority' => 'P1',
        'hint' => 'views/pages/search.php, components/',
        'actions' => [
            '搜索页 noindex 提示',
            '品牌分面',
            '封装分面',
            '库存分面',
            '质检等级分面',
            '前缀建议',
            '最近搜索建议',
            '零结果替代料',
            '390px 移动布局',
            '键盘可达性',
            'aria-live 结果更新',
            '游标加载更多',
            '结果数语义文案',
            '空/加载/错误三态',
            '搜索框自动聚焦',
            '可分享 URL',
            '筛选 chips',
            '一键清除筛选',
            '商品卡字段补全',
            '搜索页 e2e 测试',
        ],
    ],
    'PERF' => [
        'label' => '性能与页面体验',
        'priority' => 'P1',
        'hint' => 'public/assets/, views, framework/CuiLayout.php',
        'actions' => [
            'CWV 采集基线',
            'LCP 图片优化',
            '商品图懒加载',
            'JS 按页拆分',
            'script defer 策略',
            '首屏 CSS 收敛',
            '缓存响应头',
            '搜索 TTFB 优化',
            '查询结果缓存',
            'Redis 缓存适配',
            'CDN/压缩策略',
            'Brotli/Gzip 检查',
            '字体加载策略',
            'CLS 尺寸预留',
            'INP 长任务治理',
            '资源预算门禁',
            'Lighthouse 流程',
            '移动端性能测试',
            '性能告警',
            '性能回归报告',
        ],
    ],
    'OBS' => [
        'label' => '观测、评测与实验',
        'priority' => 'P1',
        'hint' => 'app/Data/SearchPageProvider.php, bin/, database/',
        'actions' => [
            'search event 表',
            '点击事件记录',
            '零结果记录',
            'P50/P95 指标',
            '索引延迟指标',
            '搜索看板',
            '零结果告警',
            'NDCG 基线',
            '300 条标注查询',
            'AB 分桶',
            '实验护栏',
            'Search Console 接入',
            'CrUX 接入',
            '访问日志分析',
            '异常追踪',
            '搜索审计链',
            '周报生成',
            '事件测试',
            '隐私/采样策略',
            '值班 Runbook',
        ],
    ],
    'CONTENT' => [
        'label' => '内容可信与规模化治理',
        'priority' => 'P2',
        'hint' => 'views/pages/detail.php, enterprise, docs/',
        'actions' => [
            '商品内容模板',
            '供应商实名与资质',
            'datasheet 字段',
            'provenance 溯源',
            '认证字段',
            '物料生命周期展示',
            '重复/变体 canonical',
            '薄页 noindex',
            '规模化内容防滥用门禁',
            '重复内容检测',
            'E-E-A-T 作者/主体',
            '信任页建设',
            '评价真实性校验',
            '内容质量分',
            'sitemap 收录门禁',
            '索引收录门禁',
            '内容审计 CLI',
            'AI 可引用结构',
            '来源引用要求',
            '内容回归测试',
        ],
    ],
];
$rows = [];
$n = 0;
$done = [
    'SEO-001' => 'CuiLayout robots 选项',
    'SEO-002' => '私有页面 noindex',
    'SEO-003' => '搜索页 noindex,follow',
    'SEO-004' => '搜索筛选/排序 URL 继承 noindex',
    'SEO-006' => '商品不存在 404',
    'SITEMAP-002' => '商品 sitemap 197 条',
    'SITEMAP-005' => 'sitemap lastmod',
    'STRUCT-001' => 'Product JSON-LD',
    'STRUCT-002' => 'Offer JSON-LD',
    'STRUCT-006' => 'BreadcrumbList',
    'QUERY-001' => 'Ω/ohm 归一',
    'QUERY-003' => '0603/1608 封装映射',
    'QUERY-004' => '品牌别名',
    'RANK-002' => '精确 MPN 置顶',
    'MYSQL-017' => '083 FULLTEXT 评审稿',
];
foreach ($domains as $code => $domain) {
    foreach ($domain['actions'] as $i => $action) {
        $n++;
        $id = sprintf('%s-%03d', $code, $i + 1);
        $priority = $i < 5 ? 'P0' : ($i < 12 ? 'P1' : $domain['priority']);
        $rows[] = [
            'id' => $id,
            'domain' => $code,
            'domain_label' => $domain['label'],
            'action' => $action,
            'priority' => $priority,
            'files' => $domain['hint'],
            'acceptance' => '实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据',
            'status' => isset($done[$id]) ? 'DONE' : 'PENDING',
        ];
    }
}
$base = dirname(__DIR__);
$csvPath = $base . '/storage/search-code-tasks-200.csv';
$docPath = $base . '/docs/SEARCH-CODE-TASKS-200.md';
$fp = fopen($csvPath, 'wb');
fputcsv($fp, ['id', 'domain', 'domain_label', 'action', 'priority', 'files', 'acceptance', 'status'], ',', '"', '');
foreach ($rows as $r) { fputcsv($fp, $r, ',', '"', ''); }
fclose($fp);
$md = [
    '# 搜索优化代码任务 200 条',
    '',
    '> 生成：2026-11-26 · 来源：Google Search Optimization 2026 方案',
    '> 规则：真实代码 + 测试 + 证据；不执行未确认的破坏性 DDL。',
    '',
    '## 总览',
    '',
    '| 域 | 任务数 | P0 | P1 | P2 |',
    '|---|---:|---:|---:|---:|',
];
$byDomain = [];
foreach ($rows as $r) { $byDomain[$r['domain']][] = $r; }
foreach ($byDomain as $code => $list) {
    $c = ['P0' => 0, 'P1' => 0, 'P2' => 0];
    foreach ($list as $r) { $c[$r['priority']]++; }
    $md[] = '| ' . $code . ' ' . $list[0]['domain_label'] . ' | ' . count($list) . ' | ' . $c['P0'] . ' | ' . $c['P1'] . ' | ' . $c['P2'] . ' |';
}
$md[] = '';
$md[] = '## 任务清单';
foreach ($byDomain as $code => $list) {
    $md[] = '';
    $md[] = '### ' . $code . ' · ' . $list[0]['domain_label'];
    $md[] = '';
    $md[] = '| ID | 优先级 | 状态 | 动作 | 落点 | 验收 |';
    $md[] = '|---|---|---|---|---|---|';
    foreach ($list as $r) {
        $md[] = '| ' . $r['id'] . ' | ' . $r['priority'] . ' | ' . $r['status'] . ' | ' . $r['action'] . ' | `' . $r['files'] . '` | ' . $r['acceptance'] . ' |';
    }
}
file_put_contents($docPath, implode(PHP_EOL, $md) . PHP_EOL);
echo 'tasks=' . count($rows) . PHP_EOL . 'csv=' . $csvPath . PHP_EOL . 'doc=' . $docPath . PHP_EOL;
