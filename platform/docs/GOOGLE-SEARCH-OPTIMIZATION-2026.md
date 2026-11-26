# Google 搜索算法体系与本站搜索优化方案

> 版本：1.0（2026-11-26）
> 对象：`material/platform` 全站搜索、品类/商品页、企业名录、BOM、API 与后台搜索
> 性质：研究 + 可执行方案；本文不执行数据库迁移、不删除数据、不改线上流量
> 配套基线：[PROJECT-CONTEXT-SNAPSHOT-2026-11-26.md](PROJECT-CONTEXT-SNAPSHOT-2026-11-26.md)

---

## 0. 执行摘要

本站搜索要同时解决两个不同问题：

```text
A. Google 自然搜索：让真实、有价值的物料/企业/品类页被正确抓取、理解、排序和展示
B. 站内搜索：让采购用户用型号、料号、品牌、参数、中文描述快速找到可履约的物料
```

两者共享“查询理解、内容质量、页面体验、可信数据”的底层能力，但不能混为一谈：

- Google 排名不是一套固定公式，也不存在“提交某个文件就提升排名”；
- 站内搜索的最终目标是**采购任务完成率**，不是复制 Google 的权重；
- 当前本站最大的问题不是 BM25 公式，而是：**索引未回填、商品页不可发现、搜索页可索引、结构化数据缺失、内容可信度不足、没有评测闭环**。

优先级结论：

```text
P0（0–30 天）：索引与收录卫生、商品 sitemap、Product 结构化数据、sc_search_index 回填、评测基线
P1（30–90 天）：查询理解与混合召回、内容/供应商可信度、Core Web Vitals、搜索分析闭环
P2（90–180 天）：语义/向量混合、OpenSearch 规模化、AI 搜索答案可引用性、实验平台
```

---

## 1. Google 搜索算法体系：先理解“系统”，再谈优化

Google 官方把搜索描述为**多个排名系统协同**，而不是单一算法；Google 也明确不存在一份可以逐项加权的公开“排名因素表”。因此优化应围绕可验证的质量原则，而不是追逐传闻。

### 1.1 抓取 → 索引 → 展示

Google 的基本流程：

```text
发现 URL（链接/sitemap）
→ 抓取（Googlebot 能否访问、HTTP 状态、robots）
→ 渲染/解析（HTML、JS、结构化数据）
→ 索引（canonical、内容质量、重复内容）
→ 查询理解与召回
→ 多个排名系统排序
→ 搜索结果页/富结果/AI 功能
```

可索引的最低要求（Search Essentials）：

- Googlebot 没有被 robots.txt 或访问控制阻挡；
- 页面可访问，返回 HTTP 200；
- 页面有可索引内容；
- 遵守 spam policies，而不是靠作弊获得排名。

对本项目的直接含义：

- `/search?q=` 是内部搜索结果页，默认不应进入 Google 索引；
- 商品不存在时必须返回 404/410，不能返回“空详情 200”；
- sitemap 必须包含真正的商品/企业/品类 URL，而不是把 `/search` 放进去；
- `robots.txt` 的 Sitemap 必须是生产域名。

### 1.2 排名系统与信号

Google 的排名系统会综合多类信号，常见大类包括：

| 信号类别 | Google 关注点 | 本站对应 |
|---|---|---|
| 相关性 | 查询与内容是否匹配、语言/地区/意图 | 型号、料号、品类、参数、企业名匹配 |
| 质量/有用性 | 内容是否原创、有帮助、可信 | 规格、供应商、质检、datasheet、溯源 |
| 链接/权威 | 是否有可信来源引用 | 行业目录、供应商、媒体、标准组织 |
| 页面体验 | Core Web Vitals、HTTPS、移动端、广告干扰 | 首屏、图片、JS、CLS、移动筛选 |
| 新鲜度 | 内容/价格/库存是否及时 | listing 更新时间、库存、交期 |
| 上下文 | 语言、地区、设备、查询意图 | 中文/英文、地区、买家/卖家角色 |

Google 使用 BERT/MUM/神经匹配/段落索引等系统理解自然语言和长查询；这些系统的共同方向是**理解意图和上下文**，而不是机械匹配关键词。本站的 2-gram + 型号分段是正确起点，但还需要单位、品牌、封装、同义词、属性意图和精确型号优先。

### 1.3 有帮助内容与 E-E-A-T

Google 的 helpful content 指导强调“为人写、对人有帮助”，核心自检：

```text
Who：谁写的/谁提供的？是否可信？
How：内容如何产生？是否有第一手经验/真实数据？
Why：为什么用户要信任它，而不是其他来源？
```

E-E-A-T：

```text
Experience（经验）
Expertise（专业）
Authoritativeness（权威）
Trust（信任，Google 称为最重要的成员）
```

E-E-A-T **不是可直接读取的排名分数**，而是质量评估框架。对 B2B 物料站，最可执行的信任信号是：

- 供应商/企业实名与资质；
- 物料规格、品牌、封装、生命周期、datasheet；
- 质检等级、检测报告、批次/溯源；
- 真实库存、交期、MOQ、价格条件；
- 评价必须来自真实交易/真实用户，不能伪造；
- 页面明确联系人、公司主体、服务条款和隐私政策。

### 1.4 页面体验与 Core Web Vitals

Google 页面体验关注整体体验，而不是单一指标。当前 CWV 三个稳定指标：

| 指标 | Good | 需改进 | Poor |
|---|---:|---:|---:|
| LCP（最大内容绘制） | ≤ 2.5s | 2.5–4.0s | > 4.0s |
| INP（交互到下一次绘制） | ≤ 200ms | 200–500ms | > 500ms |
| CLS（累计布局偏移） | ≤ 0.1 | 0.1–0.25 | > 0.25 |

其他页面体验因素：HTTPS、移动端可用、避免干扰性插页广告、主要内容容易识别。  
注意：CWV 是体验信号之一，不是“分数高就一定排名高”；但对本站这种商品/参数密集型页面，图片、字体、JS 和布局抖动会直接影响转化，必须测。

### 1.5 结构化数据与富结果

结构化数据的作用是**帮助 Google 理解页面实体**，从而有机会获得富结果；它不是排名保证。

本站应优先：

- `Product` + `Offer`：商品/物料详情；
- `BreadcrumbList`：品类/商品路径；
- `Organization`：公司主体、logo、联系方式；
- `ItemList`：品类列表/集合页；
- 可选 `AggregateRating`：只有真实评价时；
- `Merchant listing`：有 Merchant Center/商品 feed 时再扩展。

硬规则：

```text
JSON-LD 必须与页面可见内容一致
价格、库存、评分、认证不得编造
没有真实评价就不输出 aggregateRating
没有真实价格就不输出 Offer.price
```

### 1.6 Spam policies 与规模化内容风险

Google spam policies 明确会打击：

- 规模化的、主要为排名而生成的内容（scaled content abuse）；
- 抓取/拼凑内容、薄内容；
- doorway pages、cloaking、隐藏文本/链接；
- 关键词堆砌、链接买卖；
- 站点声誉滥用（site reputation abuse）；
- 欺骗性重定向。

本站规划过 1000 万物料，这是最大风险点：**不能为每个变体/空属性/重复料号生成一个可索引薄页**。正确策略：

- 只为有独立规格、供应商、库存/报价或独立搜索价值的实体建可索引页；
- 重复/变体页使用 canonical 合并；
- 无内容/无供应商/无数据的页面 noindex 或不生成；
- 先做质量分级，再决定是否进入 sitemap。

### 1.7 AI Overviews / AI Mode（2026）

Google 的 AI 搜索功能（AI Overviews、AI Mode）建立在核心搜索排名与信息检索之上；Google 官方 AI 优化指南的核心意思是：

- 没有“AI 专用文件”或特殊 schema 的捷径；
- 页面首先要能被索引、能参与普通搜索；
- 内容要清晰、独特、可核验，有明确答案和证据；
- 生成式回答会引用支持它的网页，来源选择与普通搜索质量相关；
- 不要相信“给 AI 写特殊文本/关键词”的伪优化。

对本站的可执行动作：

- 商品页给出结构化的“是什么/适用什么/规格/交期/MOQ/认证/替代料”；
- 规格、库存、价格、供应商信息用真实数据；
- 重要结论有可核验来源（datasheet、质检、企业资质）；
- 保持标题、H1、面包屑、表格和正文语义清晰；
- 不做“AI 专用”隐藏文本或批量生成无依据 FAQ。

### 1.8 核心更新与测量

Google 核心更新是广泛的整体质量重估，不是针对某个站的固定修补清单。正确做法：

- 用 Search Console 对比更新前后至少一整周；
- 看查询/页面/国家/设备的流量变化，而不是只看总流量；
- 优先修复“内容质量、可信度、页面体验、技术收录”，不要寻找“更新补丁”；
- 任何改动先影子/小流量，设零结果率、P95、转化护栏。

---

## 2. 当前网站诊断

### 2.1 外部 SEO 诊断

| 问题 | 证据 | 影响 | 优先级 |
|---|---|---|---:|
| 搜索页可索引 | `/search?q=电阻`：canonical `/search`，robots `index,follow` | 产生大量内部搜索薄页/重复页 | P0 |
| 商品 sitemap 为 0 | `/sitemap.xml` 37 locs，`/p/` 计数 0 | 199 个 listing 几乎无发现入口 | P0 |
| sitemap 含 `/search` | 当前静态 URL 列表中包含搜索页 | 引导 Google 抓取不该收录的页面 | P0 |
| 软 404 | `/p/p999999` 返回 200 | 抓取预算浪费、索引污染 | P0 |
| robots Sitemap localhost | `http://127.0.0.1:8095/sitemap.xml` | 生产 sitemap 无法被发现 | P0 |
| 全局 index,follow | `CuiLayout` 所有页面统一输出 | 后台/账户/私有页未按页 noindex | P0 |
| 商品页无 JSON-LD | `/p/p14` JSON-LD=0 | 失去 Product/Offer 富结果机会 | P0 |
| 重复 sitemap 路由 | `Router` 中 `/sitemap.xml` 出现两处 | 维护歧义、行为不确定 | P0 |
| 无 sitemap index/lastmod | 单文件 37 静态 URL | 无法按类型分批、无更新时间 | P1 |
| 无 hreflang | 中文为主，暂无英文/多地区 | 国际化扩展受限 | P2 |

### 2.2 站内搜索诊断

| 问题 | 证据 | 影响 | 优先级 |
|---|---|---|---:|
| 持久索引为空 | `sc_search_index=0` | 索引路无召回；无法按实体统一排序 | P0 |
| 索引无 FULLTEXT | `sc_search_index` 仅普通索引 | MATCH 不可用，只能 LIKE | P0 |
| 企业数据为空 | `sc_enterprise=0` | 企业搜索无真实结果 | P1 |
| 商品数据薄 | listing/material 各 199 | 评测样本少，长尾覆盖不足 | P1 |
| 查询单位/别名不足 | 无 Ω/ohm、uF/nF、0603/1608、品牌别名统一 | 型号/参数查询漏召回 | P0 |
| 零结果策略弱 | 只有建议词/空态 | 采购任务中断 | P0 |
| 分面仅 source/type/category | `PdoSearchRepository::buildFacets` | 无法按品牌/封装/库存/交期收窄 | P1 |
| 无搜索事件表 | `sc_search_event` 不存在 | 无点击/零结果/实验数据 | P0 |
| 无标注评测集 | 只有单元测试 | 排序改动无 NDCG/零结果基线 | P0 |
| total 语义模糊 | `total=count(ranked)` | 用户/运营误以为是全库数 | P1 |
| 页面直接调仓储 | `search.php` 未使用 `SearchPageProvider` | 缓存/降级/实验难统一 | P1 |

### 2.3 根本原因

```text
不是 BM25 不够好，而是：
1) 可索引的商品页太少且不可发现；
2) 索引层没有真实文档；
3) 查询理解没有覆盖 B2B 型号/单位/品牌语言；
4) 内容可信度与结构化数据不足；
5) 没有评测和观测，无法证明改动有效。
```

---

## 3. 优化方案总览

### 3.1 两条主线

```text
外部 Google 搜索（获取）
  收录卫生 → 商品发现 → 内容可信 → 结构化数据 → 页面体验 → AI 可引用

站内搜索（转化）
  查询理解 → 多路召回 → 相关性排序 → 分面/建议 → 零结果兜底 → 评测闭环
```

### 3.2 优先级

| 优先级 | 时间 | 目标 | 不做会怎样 |
|---|---|---|---|
| P0 | 0–30 天 | 收录卫生、商品 sitemap、Product JSON-LD、索引回填、评测基线 | 商品不被发现，搜索指标不可信 |
| P1 | 30–90 天 | 查询理解、混合召回、内容/供应商可信、CWV、分析闭环 | 有流量但转化低，搜索体验不稳定 |
| P2 | 90–180 天 | 语义/向量、OpenSearch、AI 答案、实验平台 | 无法支撑 1000 万级物料与国际化 |

---

## 4. P0：0–30 天可执行方案

### 4.1 收录与索引卫生

**目标**：让 Google 只抓取和索引应该收录的页面。

具体动作：

1. **按页 robots 控制**  
   修改 `framework/CuiLayout.php`：支持 `robots` 选项，默认公开页 `index,follow`；
   - `/search`、`/search?q=*`、筛选/排序/分页搜索：`noindex,follow`；
   - `/admin/*`、`/account/*`、订单/支付/结算/消息/文件：`noindex,nofollow`；
   - 空详情/演示页：`noindex,follow` 或 404/410。

2. **搜索页 canonical**  
   - 搜索页 canonical 固定到 `/search`（不带 q/filter）；
   - 不把搜索 URL 放进 sitemap；
   - 用 `noindex` 而不是在 robots.txt 里 Disallow（否则 Google 看不到 noindex）。

3. **修复软 404**  
   - `/p/{id}` 查不到真实 listing 时返回 HTTP 404/410，而不是 200 空详情；
   - demo 页面与真实页面分离，demo 不进入生产 sitemap；
   - 下架/删除商品返回 410（如确定永久删除）或 404。

4. **修复 sitemap 路由与域名**  
   - `Router` 中重复的 `/sitemap.xml` 只保留一个；
   - `robots.txt` 的 `Sitemap:` 使用生产配置域名，不写 localhost；
   - robots.txt 允许公开页，Disallow `/admin/`、`/api/`；搜索页用 noindex，不靠 Disallow。

5. **canonical 规范化**  
   - 统一小写路径、去追踪参数、去重复斜杠；
   - 品类分页：每页自 canonical，避免全部 canonical 到第一页导致深层商品不可发现；
   - 商品页 canonical 指向自身规范 URL（当前 `/p/p14`），不要在列表/搜索中生成多个等价 URL。

### 4.2 商品/品类/企业 sitemap

**目标**：让 199 个 listing、品类、真实企业有明确发现入口。

建议结构：

```text
/sitemap.xml                 sitemap index
/sitemaps/core.xml           首页、搜索说明页（不含搜索结果）、服务页
/sitemaps/categories.xml     24 个品类
/sitemaps/products-0001.xml  在售 listing，按 50,000/文件分批
/sitemaps/enterprises.xml    公开且 active 的企业
```

规则：

- 商品 URL：`/p/p{listing_id}`；只包含 `status=listed`、未删除、价格/库存/详情有效的 listing；
- `lastmod` 使用 `listing.updated_at` / `material.updated_at`；
- 排除 demo、草稿、下架、空详情、无价格/无供应商的薄页；
- sitemap index 使用 gzip；单文件 ≤50,000 URL / ≤50MB；
- 提交 Google Search Console，观察“已发现/已编入索引”比例。

### 4.3 商品页结构化数据

在 `views/pages/detail.php` 输出 JSON-LD：

```json
{
  "@context": "https://schema.org",
  "@type": "Product",
  "name": "物料标题",
  "sku": "listing uuid 或料号",
  "mpn": "制造商料号",
  "brand": {"@type": "Brand", "name": "品牌"},
  "description": "可见描述，不编造",
  "image": ["https://.../真实图片"],
  "offers": {
    "@type": "Offer",
    "url": "https://.../p/p14",
    "priceCurrency": "CNY",
    "price": "18.50",
    "availability": "https://schema.org/InStock",
    "itemCondition": "https://schema.org/UsedCondition",
    "seller": {"@type": "Organization", "name": "店铺/企业名"}
  }
}
```

同时输出：

- `BreadcrumbList`：首页 → 品类 → 商品；
- 首页 `Organization`：公司名、logo、url、联系方式；
- 品类页 `ItemList` / `BreadcrumbList`；
- 只有真实评价才输出 `AggregateRating`；
- 没有价格/库存就不要输出对应字段。

验收：

- Rich Results Test / Schema Markup Validator 通过；
- 结构化数据与可见内容一致；
- 商品页 200/404 状态正确；
- Search Console“商品摘要/面包屑”无严重错误。

### 4.4 回填站内搜索索引

**目标**：让 `sc_search_index` 真正成为统一检索层，而不是空表。

步骤：

1. 新增 additive FULLTEXT（评审后执行，不在本文直接执行）：

```sql
ALTER TABLE sc_search_index
  ADD FULLTEXT INDEX ft_search_doc (title, body, tags) WITH PARSER ngram;
```

2. 回填脚本（只读源表、批量 upsert）：

```text
material → entity_type=material, entity_id=material.id,
           title=name/part_number, body=description/attributes_summary
listing  → entity_type=listing, entity_id=listing.id,
           title=listing.title, body=description/品牌/封装/等级
enterprise → entity_type=enterprise（有真实数据后）
```

3. 增量同步：

```text
material/listing/enterprise 写入/下架
→ outbox 事件
→ 幂等消费者
→ sc_search_index upsert / hidden
→ 索引延迟指标
```

4. 质量门禁：

- 回填前后抽样对比（title/body/tags 完整率）；
- 空 title/body 不进入 active；
- 下架/删除用 hidden tombstone，不物理删；
- 索引重建可重复、可回滚。

### 4.5 站内查询理解升级

当前 `SearchQueryParser` 已有归一化、2-gram、型号分段。P0 增补：

| 能力 | 规则 |
|---|---|
| 单位归一 | `Ω/ohm/欧` → ohm；`uF/µF/μF` → uF；`nF`、`pF`、`mH`、`mΩ` 统一 |
| 封装归一 | `0603` ↔ `1608`（公制/英制）映射；`0402`、`0805`、`1206` 同理 |
| 品牌别名 | `TI/德州仪器`、`Murata/村田`、`Yageo/国巨` 等 |
| 型号精确 | 含 `-`、`/`、`.` 的料号整串优先，精确命中权重高于 bigram |
| 意图识别 | `料号`、`品类`、`品牌`、`参数`、`企业`、`替代料` |
| 同义词 | 从 `material_alias` / 品类关键词生成；同义词命中降权 0.8 |
| 查询放宽 | 零结果时按“去停用词 → 去单位 → 品类放宽 → 热销兜底”逐级放宽 |

### 4.6 排序与零结果

排序建议：

```text
final = BM25(field weighted)
      + 1.5 * exact_mpn_match
      + 1.0 * brand_exact
      + 0.3 * in_stock
      + 0.2 * lead_time_score
      + 0.2 * quality/grade
      - 0.5 * out_of_stock_penalty
```

说明：

- 不是照搬 Google；B2B 物料必须优先“能买到、参数对、交期可承诺”；
- 权重先写死为基线，后续用标注集/AB 校准；
- 同义词/模糊匹配不能压过精确型号；
- 缺货不应完全隐藏，但应降权并明确展示。

零结果策略：

```text
0 结果
→ 查询放宽（单位/同义词/去掉一个过滤条件）
→ 建议词（前缀 + 别名 + 热门）
→ 同品类热销/替代料
→ 明确空态与 BOM 上传入口
```

### 4.7 评测基线

先建立 300 条标注查询：

```text
100 条真实料号/型号
80 条中文品类/参数
50 条品牌 + 参数
40 条错拼/别名
30 条零结果/长尾
```

指标：

```text
NDCG@10
MRR
Precision@5
零结果率
首屏点击率（上线后）
P50/P95/P99
```

任何排序/索引改动：

```text
离线评测 → 影子流量 → 小流量 A/B → 全量
护栏：零结果率不升、P95 不退化、搜索→详情转化不降
```

---

## 5. P1：30–90 天

### 5.1 内容与 E-E-A-T 建设

- 商品详情模板补齐：品牌、制造商、封装、生命周期、datasheet、RoHS/REACH、工作温度、精度、替代料；
- 供应商/企业页：实名、资质、经营范围、质检能力、交付记录；
- 质检/溯源：批次、检测报告、provenance、质保；
- 评价：只允许真实交易/真实用户，展示来源和审核规则；
- 内容质量分级：A（可索引+可进 sitemap）、B（可索引不下发）、C（noindex）；
- **不要为 1000 万物料批量生成无差异薄页**；先聚合变体，再决定独立页。

### 5.2 页面体验与 CWV

执行顺序：

1. 用真实用户监控（CrUX/Search Console）建立 LCP/INP/CLS 基线；
2. LCP：商品主图/首屏图片尺寸、格式（WebP/AVIF）、`fetchpriority`、CDN；
3. INP：拆分 `app.js`/`trade.js`，按页面懒加载；减少长任务；
4. CLS：图片/广告/骨架屏预留尺寸，字体 `font-display: swap`；
5. TTFB：页面缓存、数据库索引、只读副本；
6. 验收：移动端 CWV 75 分位达到 Good，至少不低于改动前。

### 5.3 混合检索

- 关键词 BM25 + 向量召回（型号/描述/规格）+ 业务过滤；
- RRF 融合：`Σ 1/(k+rank_i)`，k=60；
- 精确 MPN/料号强制置顶；
- 语义结果只做补充，不覆盖精确型号；
- 先离线评估，再接 OpenSearch/向量库。

### 5.4 索引同步与观测

- outbox + 幂等消费者 + 死信队列；
- `sc_search_event` 记录 query、filters、result_count、click、position；
- 搜索健康快照：索引延迟、零结果率、P95、降级状态；
- 告警：索引延迟 >5 min、零结果率异常、错误率 >1%。

### 5.5 AI Overviews / AI Mode 可引用性

- 每个商品页有清晰的规格表和“适用/不适用”说明；
- 重要结论有 datasheet/质检/供应商来源；
- 企业页有主体、资质、联系方式；
- 保持内容可抓取（服务端渲染），不要关键内容只靠客户端 JS；
- 不创建“AI 专用”隐藏文本，不做无依据 FAQ 批量生成；
- 用 Search Console/AI 功能来源报告观察引用情况（如有）。

---

## 6. P2：90–180 天

- **OpenSearch/向量检索**：支撑 1000 万物料、分片、混合召回；
- **实体图谱**：物料-品牌-供应商-替代料-企业关系；
- **个性化/角色排序**：买家/卖家/工程师/企业采购不同意图；
- **多模态**：datasheet、图片、料号 OCR 检索；
- **国际化**：hreflang、英文/地区版本、单位/货币；
- **实验平台**：NDCG/CTR/转化离线+在线实验，自动护栏；
- **AI 答案评估**：引用准确性、事实一致性、来源可信度；
- **规模化内容治理**：10M 物料的质量分级、canonical、sitemap 分片、抓取预算。

---

## 7. 代码落点

| 文件 | 需要改什么 | 优先级 |
|---|---|---:|
| `framework/CuiLayout.php` | 按页 robots/canonical；私有页 noindex；canonical 规范化 | P0 |
| `app/Router.php` | 修复重复 sitemap；sitemap index；商品/企业 sitemap；404/410 | P0 |
| `public/robots.txt` | 生产域名；不把搜索页放进 sitemap；公开/私有规则 | P0 |
| `views/pages/detail.php` | Product/Offer/Breadcrumb JSON-LD；不存在商品 404 | P0 |
| `views/pages/home.php` / `category.php` | Organization/ItemList/Breadcrumb | P1 |
| `views/pages/search.php` | noindex/follow；空态；分面；不输出无意义 canonical | P0 |
| `app/Data/SearchQueryParser.php` | 单位/封装/品牌/同义词语义；精确型号 | P0 |
| `app/Data/SearchRankingEngine.php` | 精确型号/品牌/库存/交期权重；评测校准 | P1 |
| `app/Repository/PdoSearchRepository.php` | 索引路优先；分面扩展；结果 URL 规范 | P0 |
| `app/Repository/PdoSearchIndexRepository.php` | FULLTEXT/MATCH；回填；增量 upsert | P0 |
| `database/051_search_index.sql` | 追加 `ft_search_doc`（评审后执行） | P0 |
| `app/Data/EnterpriseSearchIndexer.php` | 企业索引回填（当前企业表为空） | P1 |
| `app/Data/SearchPageProvider.php` | 页面统一走 provider（缓存/降级/实验） | P1 |
| `bin/` | 回填脚本、索引审计、sitemap 生成、评测脚本 | P0 |
| `tests/` | 标注集、NDCG、sitemap、robots、JSON-LD、404 测试 | P0 |

---

## 8. 数据与 DDL 建议（仅评审，不执行）

### 8.1 搜索索引增强

```sql
-- additive，需 DBA 评审后执行
ALTER TABLE sc_search_index
  ADD FULLTEXT INDEX ft_search_doc (title, body, tags) WITH PARSER ngram;

ALTER TABLE sc_search_index
  ADD COLUMN quality_score DECIMAL(4,3) NOT NULL DEFAULT 0.500,
  ADD COLUMN index_version INT UNSIGNED NOT NULL DEFAULT 1;
```

### 8.2 搜索事件/同步（如采用）

```sql
CREATE TABLE IF NOT EXISTS sc_search_event (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  event_type VARCHAR(32) NOT NULL,
  query_text VARCHAR(255) NULL,
  result_count INT UNSIGNED NOT NULL DEFAULT 0,
  entity_type VARCHAR(40) NULL,
  entity_id VARCHAR(80) NULL,
  position INT UNSIGNED NULL,
  session_hash CHAR(64) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  KEY idx_search_event_time (created_at),
  KEY idx_search_event_query (query_text, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

所有 DDL 都必须：

```text
人工确认 → 备份 → 只执行确认范围 → 回滚方案 → 执行后校验
```

---

## 9. 验收指标

### 9.1 外部 Google 搜索

| 指标 | 目标（90 天） |
|---|---|
| 可索引商品页 | 当前 0 in sitemap → ≥95% active listing |
| 商品 404/410 正确率 | 100% |
| 商品页 Product JSON-LD 有效率 | ≥95% |
| Search Console 商品摘要严重错误 | 0 |
| CWV 移动端 Good 比例 | ≥75% |
| 搜索页被索引数 | 0（noindex 生效） |
| sitemap 发现→索引比例 | 建立基线并逐月提升 |

### 9.2 站内搜索

| 指标 | 目标（90 天） |
|---|---|
| 零结果率 | 从基线下降 ≥30% |
| NDCG@10 | +15% |
| MRR | +10% |
| P95 | ≤150ms（应用层） |
| 搜索→详情点击率 | +10% |
| 搜索→询价/下单 | +10% |
| 索引同步延迟 | ≤5min |
| 搜索可用性 | ≥99.9% |

### 9.3 护栏

- 不收录内部搜索/后台/私有页；
- 不伪造价格/库存/评分/认证；
- 不因优化绕过权限/租户隔离；
- 任何排序改动必须过离线评测与 A/B 护栏；
- 任何数据库删除/DDL 仍需人工确认。

---

## 10. 30/60/90 天路线图

### 0–30 天

```text
Week 1：修 robots/canonical/404；搜索页 noindex；sitemap index；Product JSON-LD 模板
Week 2：商品 sitemap 上线；索引回填脚本；FULLTEXT 评审；评测集 300 条
Week 3：查询单位/封装/品牌归一；零结果兜底；索引监控
Week 4：Search Console/CrUX 接入；P0 验收；输出基线报告
```

### 30–60 天

```text
内容质量分级；供应商/企业页可信信息；CWV 优化；搜索事件记录；
混合召回 PoC；分面扩展；AB 实验框架。
```

### 60–90 天

```text
索引增量同步；混合检索小流量；AI 可引用性内容模板；
商品统计/索引覆盖看板；90 天复盘与下一阶段计划。
```

---

## 11. 风险与边界

| 风险 | 控制 |
|---|---|
| 1000 万物料产生薄页/规模化内容滥用 | 质量分级；只索引有独立价值的实体；canonical/noindex |
| 搜索页被 Google 收录 | noindex,follow；不加入 sitemap；canonical `/search` |
| 结构化数据造假 | 只输出可见真实数据；无评价不输出 rating |
| 索引回填拖垮数据库 | 只读副本/分批/限速/可暂停；先影子 |
| 排序改动伤害转化 | 离线 NDCG + 小流量 AB + 护栏 |
| 生产 robots/sitemap 配置错误 | 配置化域名；发布前自动测试 |
| 数据库删除/DDL 风险 | 人工确认、备份、回滚；本文不执行 |

---

## 12. 参考来源（Google 官方优先）

- Google Search Essentials：<https://developers.google.com/search/docs/essentials>
- 技术需求：<https://developers.google.com/search/docs/essentials/technical>
- Spam policies：<https://developers.google.com/search/docs/essentials/spam-policies>
- 排名系统指南：<https://developers.google.com/search/docs/appearance/ranking-systems-guide>
- 页面体验：<https://developers.google.com/search/docs/appearance/page-experience>
- Core Web Vitals：<https://web.dev/articles/vitals>
- 有帮助内容：<https://developers.google.com/search/docs/fundamentals/creating-helpful-content>
- E-E-A-T / 质量评估指南：<https://developers.google.com/search/blog/2022/12/google-raters-guidelines-e-e-a-t>
- Search Quality Rater Guidelines：<https://guidelines.raterhub.com/searchqualityevaluatorguidelines.pdf>
- 结构化数据入门：<https://developers.google.com/search/docs/appearance/structured-data/intro-structured-data>
- Merchant listing 结构化数据：<https://developers.google.com/search/docs/appearance/structured-data/merchant-listing>
- Sitemaps：<https://developers.google.com/search/docs/crawling-indexing/sitemaps/overview>
- Canonical：<https://developers.google.com/search/docs/crawling-indexing/consolidate-duplicate-urls>
- noindex：<https://developers.google.com/search/docs/crawling-indexing/block-indexing>
- 核心更新：<https://developers.google.com/search/docs/appearance/core-updates>
- Search Console：<https://developers.google.com/search/docs/monitor-debug/search-console-start>
- AI 搜索优化指南：<https://developers.google.com/search/docs/fundamentals/ai-optimization-guide>

> 说明：Google 文档会持续更新；本文按 2026-11-26 可访问的官方公开资料整理。实施前应再次核对最新版本，不把第三方“排名因素权重”传闻当作事实。
