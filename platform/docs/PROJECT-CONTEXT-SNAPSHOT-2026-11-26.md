# 项目上下文快照（2026-11-26）

> 用途：给后续搜索优化、SEO、数据治理和 Agent 交接提供一份可核验的当前基线。
> 原则：只读盘点；本文不执行数据库迁移，不删除数据。

## 1. 项目与技术栈

| 项 | 当前值 |
|---|---|
| 仓库 | `E:\patent-sys\material` |
| 分支 | `ai-test`（生产分支 `ai` 另行同步） |
| 版本 | `3.44.0` |
| 运行形态 | PHP 8.4.3 + MySQL 8.0.28 + 原生 PDO，服务端渲染模块化单体 |
| 包管理 | 无 Composer；自定义 `framework/` 组件与 `public/assets/` |
| 测试 | CLI 测试 + `bin/verify.php` + `bin/release-check.php` |
| 当前验证 | `verify.php` 1,103 PASS / 0 FAIL；`perf.php` 9 PASS；`a11y.php` 66 PASS；`seo.php` 10 PASS |
| 本地服务 | `127.0.0.1:8095`（演示/旧进程）与 `127.0.0.1:8096`（只读 DB 模式基线） |

## 2. 业务模块

当前 10 个规模域：

```text
M01 数据架构与分片
M02 主体与角色（买家/卖家/商家/企业）
M03 物料主数据（含 1000 万级规划）
M04 搜索与发现
M05 供需与交易
M06 库存与履约
M07 网站与门户
M08 性能与缓存
M09 安全与合规
M10 可观测与交付
```

## 3. 数据库现状

### 3.1 规模

- 167 个对象：**162 张基表 + 5 个视图**
- 搜索引擎核心表：

| 表 | 行数 | 说明 |
|---|---:|---|
| `listing` | 199 | 在售物料 listing，含价格、库存、等级、状态 |
| `material` | 199 | 物料主数据，含料号、品牌、类目、生命周期 |
| `legacy_part` | 25,267 | 旧库料号样本，搜索的主力长尾数据 |
| `sc_enterprise` | 0 | 企业名录为空 |
| `store` | 3 | 店铺样本 |
| `sc_search_index` | 0 | 持久化搜索索引尚未回填 |
| `sc_search_event` | 不存在 | 068 迁移未执行 |
| `sc_search_health_snapshot` | 不存在 | 069 迁移未执行 |
| `sc_search_fallback_result` | 不存在 | 069 迁移未执行 |

- `sc_search_index` 结构：`entity_type/entity_id/title/body/tags/status/updated_at`，唯一键 `(entity_type,entity_id)`，**没有 FULLTEXT 索引**。
- 已有 FULLTEXT：

```text
listing.ft_listing(title, description)        ngram
material.ft_material(name, description)       ngram
legacy_part.ft_legacy_search(part_number, component_name, description, value)
sc_enterprise.ft_sc_enterprise(name, public_summary, industry)
```

### 3.2 迁移边界

- `051_search_index.sql` 已建 `sc_search_index`；
- `061`–`082` 等 additive 迁移大多**未执行到 MySQL**；
- 当前没有 `sc_search_event` / 搜索健康快照 / 降级结果表，搜索分析和线上实验不能依赖它们；
- 任何建表、索引、回填都需要单独评审；数据库删除仍必须人工确认。

## 4. 搜索实现现状

| 层 | 文件 | 当前能力 |
|---|---|---|
| 查询理解 | `app/Data/SearchQueryParser.php` | 全角/大小写/控制字符归一化；CJK 2-gram + 整串；ASCII 型号分段；BOOLEAN/LIKE；编辑距离纠错；高亮 |
| 相关性 | `app/Data/SearchRankingEngine.php` | BM25 `k1=1.2,b=0.75`；title/tags/body 加权 5/3/1；时效/质量+库存；RRF 接口 |
| 多源召回 | `app/Repository/PdoSearchRepository.php` | listing/material、legacy_part、sc_enterprise、sc_search_index 多源；每源有界；游标；分面；商品卡 |
| 持久化索引 | `app/Repository/PdoSearchIndexRepository.php` | `sc_search_index` upsert、LIKE/MATCH、suggest |
| 页面 | `views/pages/search.php` | 搜索框、分面 chips、在售卡片、空态、建议词、游标下一页 |
| API | `app/Api.php` + `openapi.json` | `GET /api/v1/search?q=&type=&limit=&cursor=` |
| 页面适配 | `app/Data/SearchPageData.php` / `SearchPageProvider.php` | 缓存/降级/分面/结果的组合层；页面目前仍直接调用仓储 |

当前搜索流程：

```text
q
→ SearchQueryParser：归一化 + 2-gram/型号 token + BOOLEAN/LIKE
→ PdoSearchRepository：listing/material、legacy_part、enterprise、index 多路有界召回
→ SearchRankingEngine：BM25 + 字段加权 + 时效/质量
→ 分面/游标/摘要/高亮
→ search.php 或 /api/v1/search
```

## 5. 搜索与 SEO 实测基线

### 5.1 站内搜索

在 DB 模式（`127.0.0.1:8096`）下抽样：

| 查询 | 候选数 | 耗时 |
|---|---:|---:|
| 电阻 | 5 | 6.9 ms |
| 0603 | 10 | 91.8 ms |
| TE | 10 | 44.3 ms |
| 电容 0402 | 10 | 111.5 ms |
| 不存在型号XYZ | 0 | 15.8 ms |

- 结果能命中 `listing` / `legacy_part`；
- `sc_enterprise` 为空，企业搜索没有真实结果；
- `sc_search_index` 为空，站内索引路召回为空；
- 零结果只有建议词/空态，没有系统化的查询放宽与兜底策略；
- `total` 是“有界候选数量”，不是全库精确总数。

### 5.2 外部 SEO 基线

| 检查 | 当前结果 | 风险 |
|---|---|---|
| `/search?q=电阻` | 200；`canonical=/search`；`robots=index,follow` | 内部搜索结果可被索引，易产生大量薄页/重复页 |
| `/sitemap.xml` | 200；37 个 `<loc>`；24 个品类、**0 个商品**、含 `/search` | 商品页几乎没有被发现路径；sitemap 含不应收录的搜索页 |
| `/enterprises/sitemap.xml` | 存在，但 `sc_enterprise=0` | 空 sitemap |
| `robots.txt` | `Sitemap: http://127.0.0.1:8095/sitemap.xml` | 生产域名硬编码为 localhost |
| 商品详情 `/p/p14` | 200；canonical 自身；`index,follow`；**JSON-LD=0** | 缺 Product/Offer/Breadcrumb 结构化数据 |
| 商品详情 `/p/p999999` | **200** | 不存在商品返回软 404，浪费抓取预算、污染索引 |
| 品类页 `/category/resistor` | JSON-LD=1；index,follow | 已有基础结构化数据，但商品层缺失 |
| `CuiLayout` | 所有页面统一 `index,follow` | 管理后台/账户/私有页没有按页 noindex |
| 页面体积/资源 | 首页 31.7 KB、搜索页 16.9 KB；`app.js` 102.7 KB、`trade.js` 48 KB、CSS 合计约 132 KB | 需测 LCP/INP/CLS，不是仅看 HTML |
| 本地搜索响应 | 18 ms TTFB（本地单机） | 不能代表生产 CWV |

### 5.3 结构化数据

当前只有：

- 品类页 `category.php`：JSON-LD；
- 企业详情 `enterprise-detail.php`：JSON-LD；
- 首页/商品详情没有 Product、Offer、BreadcrumbList、Organization。

## 6. 主要缺口

1. 外部 Google 收录：搜索页可索引、商品 sitemap 为 0、软 404、robots 域名错误、后台缺少 noindex。
2. 内容质量：商品/物料页缺少可验证的规格、供应商、质检、datasheet、溯源；大规模物料有“薄内容/规模化内容滥用”风险。
3. 结构化数据：商品层没有 Product/Offer/Breadcrumb，无法争取商品富结果。
4. 站内索引：`sc_search_index` 为空、无 FULLTEXT、无增量同步和事件表。
5. 查询理解：单位/封装/品牌同义词不足，型号精确匹配和属性意图未系统化。
6. 评测与观测：没有标注查询集、NDCG/零结果看板、Search Console/CrUX 接入。
7. 页面体验：缺少生产 CWV 数据和 LCP/INP/CLS 预算执行。

## 7. 约束

- 不执行数据库删除；DDL/DML 变更需按 `DATABASE-DELETE-POLICY.md` 和人工流程；
- 不把未验证的生成文本算作搜索优化交付；
- 不把内部搜索页、后台页、账户页暴露给 Google；
- 不伪造评价、价格、库存、认证等结构化数据；
- 任何索引回填先在只读副本/影子环境验证，再切换生产。
