# 搜索优化代码任务 200 条

> 生成：2026-11-26 · 来源：Google Search Optimization 2026 方案
> 规则：真实代码 + 测试 + 证据；不执行未确认的破坏性 DDL。

## 总览

| 域 | 任务数 | P0 | P1 | P2 |
|---|---:|---:|---:|---:|
| SEO 抓取与索引卫生 | 20 | 13 | 7 | 0 |
| SITEMAP Sitemap 与 URL 发现 | 20 | 13 | 7 | 0 |
| STRUCT 结构化数据 | 20 | 13 | 7 | 0 |
| MYSQL MySQL 索引与检索 | 20 | 13 | 7 | 0 |
| QUERY 查询理解 | 20 | 13 | 7 | 0 |
| RANK 召回与排序 | 20 | 5 | 15 | 0 |
| UI 搜索页面与交互 | 20 | 5 | 15 | 0 |
| PERF 性能与页面体验 | 20 | 5 | 15 | 0 |
| OBS 观测、评测与实验 | 20 | 5 | 15 | 0 |
| CONTENT 内容可信与规模化治理 | 20 | 5 | 7 | 8 |

## 任务清单

### SEO · 抓取与索引卫生

| ID | 优先级 | 状态 | 动作 | 落点 | 验收 |
|---|---|---|---|---|---|
| SEO-001 | P0 | DONE | CuiLayout 增加按页 robots 选项 | `framework/CuiLayout.php, app/Router.php, public/robots.txt` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| SEO-002 | P0 | DONE | 后台/账户/订单/支付页面 noindex | `framework/CuiLayout.php, app/Router.php, public/robots.txt` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| SEO-003 | P0 | DONE | 内部搜索页 noindex,follow | `framework/CuiLayout.php, app/Router.php, public/robots.txt` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| SEO-004 | P0 | DONE | 搜索结果筛选/排序 URL noindex | `framework/CuiLayout.php, app/Router.php, public/robots.txt` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| SEO-005 | P0 | PENDING | canonical 生成器与规范化 | `framework/CuiLayout.php, app/Router.php, public/robots.txt` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| SEO-006 | P1 | DONE | 筛选/分页 canonical 规则 | `framework/CuiLayout.php, app/Router.php, public/robots.txt` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| SEO-007 | P1 | PENDING | 不存在商品返回 404 | `framework/CuiLayout.php, app/Router.php, public/robots.txt` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| SEO-008 | P1 | PENDING | 已删除商品返回 410 | `framework/CuiLayout.php, app/Router.php, public/robots.txt` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| SEO-009 | P1 | PENDING | demo/空详情页不进入索引 | `framework/CuiLayout.php, app/Router.php, public/robots.txt` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| SEO-010 | P1 | PENDING | robots.txt 使用生产域名 | `framework/CuiLayout.php, app/Router.php, public/robots.txt` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| SEO-011 | P1 | PENDING | 删除重复 sitemap 路由 | `framework/CuiLayout.php, app/Router.php, public/robots.txt` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| SEO-012 | P1 | PENDING | 尾斜杠与大小写 URL 规范化 | `framework/CuiLayout.php, app/Router.php, public/robots.txt` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| SEO-013 | P0 | PENDING | 追踪参数 canonical 清理 | `framework/CuiLayout.php, app/Router.php, public/robots.txt` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| SEO-014 | P0 | PENDING | 品类分页 canonical 策略 | `framework/CuiLayout.php, app/Router.php, public/robots.txt` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| SEO-015 | P0 | PENDING | hreflang 预留与中文默认 | `framework/CuiLayout.php, app/Router.php, public/robots.txt` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| SEO-016 | P0 | PENDING | 商品页 meta description 生成 | `framework/CuiLayout.php, app/Router.php, public/robots.txt` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| SEO-017 | P0 | PENDING | 标题模板与重复标题检测 | `framework/CuiLayout.php, app/Router.php, public/robots.txt` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| SEO-018 | P0 | PENDING | 详情页唯一 H1 校验 | `framework/CuiLayout.php, app/Router.php, public/robots.txt` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| SEO-019 | P0 | PENDING | 商品页 Open Graph 补全 | `framework/CuiLayout.php, app/Router.php, public/robots.txt` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| SEO-020 | P0 | PENDING | 索引卫生自动回归测试 | `framework/CuiLayout.php, app/Router.php, public/robots.txt` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |

### SITEMAP · Sitemap 与 URL 发现

| ID | 优先级 | 状态 | 动作 | 落点 | 验收 |
|---|---|---|---|---|---|
| SITEMAP-001 | P0 | PENDING | sitemap index 路由 | `app/Router.php, public/robots.txt, bin/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| SITEMAP-002 | P0 | DONE | 商品 listing sitemap | `app/Router.php, public/robots.txt, bin/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| SITEMAP-003 | P0 | PENDING | 品类 sitemap | `app/Router.php, public/robots.txt, bin/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| SITEMAP-004 | P0 | PENDING | 企业 sitemap | `app/Router.php, public/robots.txt, bin/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| SITEMAP-005 | P0 | DONE | lastmod 写入 | `app/Router.php, public/robots.txt, bin/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| SITEMAP-006 | P1 | PENDING | sitemap gzip 输出 | `app/Router.php, public/robots.txt, bin/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| SITEMAP-007 | P1 | PENDING | 50,000 URL 分片 | `app/Router.php, public/robots.txt, bin/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| SITEMAP-008 | P1 | PENDING | 排除 inactive/deleted 商品 | `app/Router.php, public/robots.txt, bin/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| SITEMAP-009 | P1 | PENDING | sitemap 单测 | `app/Router.php, public/robots.txt, bin/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| SITEMAP-010 | P1 | PENDING | robots 引用生产 sitemap | `app/Router.php, public/robots.txt, bin/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| SITEMAP-011 | P1 | PENDING | 统一商品 URL 构造器 | `app/Router.php, public/robots.txt, bin/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| SITEMAP-012 | P1 | PENDING | URL slug/ID 规则文档 | `app/Router.php, public/robots.txt, bin/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| SITEMAP-013 | P0 | PENDING | 分页 sitemap 策略 | `app/Router.php, public/robots.txt, bin/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| SITEMAP-014 | P0 | PENDING | 旧库薄页 noindex 策略 | `app/Router.php, public/robots.txt, bin/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| SITEMAP-015 | P0 | PENDING | sitemap 缓存与 ETag | `app/Router.php, public/robots.txt, bin/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| SITEMAP-016 | P0 | PENDING | sitemap 生成 CLI | `app/Router.php, public/robots.txt, bin/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| SITEMAP-017 | P0 | PENDING | Search Console 提交清单 | `app/Router.php, public/robots.txt, bin/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| SITEMAP-018 | P0 | PENDING | 断链 URL 扫描 | `app/Router.php, public/robots.txt, bin/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| SITEMAP-019 | P0 | PENDING | sitemap index 回归测试 | `app/Router.php, public/robots.txt, bin/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| SITEMAP-020 | P0 | PENDING | sitemap 新鲜度监控 | `app/Router.php, public/robots.txt, bin/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |

### STRUCT · 结构化数据

| ID | 优先级 | 状态 | 动作 | 落点 | 验收 |
|---|---|---|---|---|---|
| STRUCT-001 | P0 | DONE | Product JSON-LD | `views/pages/detail.php, category.php, home.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| STRUCT-002 | P0 | DONE | Offer 价格/币种 | `views/pages/detail.php, category.php, home.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| STRUCT-003 | P0 | PENDING | availability 状态映射 | `views/pages/detail.php, category.php, home.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| STRUCT-004 | P0 | PENDING | itemCondition 状态映射 | `views/pages/detail.php, category.php, home.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| STRUCT-005 | P0 | PENDING | Brand/manufacturer 字段 | `views/pages/detail.php, category.php, home.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| STRUCT-006 | P1 | DONE | BreadcrumbList | `views/pages/detail.php, category.php, home.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| STRUCT-007 | P1 | PENDING | Organization 首页标记 | `views/pages/detail.php, category.php, home.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| STRUCT-008 | P1 | PENDING | ItemList 品类标记 | `views/pages/detail.php, category.php, home.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| STRUCT-009 | P1 | PENDING | AggregateRating 真实评价门禁 | `views/pages/detail.php, category.php, home.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| STRUCT-010 | P1 | PENDING | 无价格不输出 Offer.price | `views/pages/detail.php, category.php, home.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| STRUCT-011 | P1 | PENDING | JSON-LD CSP nonce | `views/pages/detail.php, category.php, home.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| STRUCT-012 | P1 | PENDING | Schema Validator 测试 | `views/pages/detail.php, category.php, home.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| STRUCT-013 | P0 | PENDING | 商品 canonical 一致 | `views/pages/detail.php, category.php, home.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| STRUCT-014 | P0 | PENDING | 品类页 schema 校验 | `views/pages/detail.php, category.php, home.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| STRUCT-015 | P0 | PENDING | 企业页 schema 校验 | `views/pages/detail.php, category.php, home.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| STRUCT-016 | P0 | PENDING | 搜索页不输出富结果 schema | `views/pages/detail.php, category.php, home.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| STRUCT-017 | P0 | PENDING | Rich Results 检查清单 | `views/pages/detail.php, category.php, home.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| STRUCT-018 | P0 | PENDING | 结构化数据降级策略 | `views/pages/detail.php, category.php, home.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| STRUCT-019 | P0 | PENDING | schema 字段字典 | `views/pages/detail.php, category.php, home.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| STRUCT-020 | P0 | PENDING | 结构化数据回归测试 | `views/pages/detail.php, category.php, home.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |

### MYSQL · MySQL 索引与检索

| ID | 优先级 | 状态 | 动作 | 落点 | 验收 |
|---|---|---|---|---|---|
| MYSQL-001 | P0 | PENDING | sc_search_index FULLTEXT 索引 | `database/, app/Repository/PdoSearchIndexRepository.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| MYSQL-002 | P0 | PENDING | ngram parser 配置确认 | `database/, app/Repository/PdoSearchIndexRepository.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| MYSQL-003 | P0 | PENDING | 搜索索引字段补全 | `database/, app/Repository/PdoSearchIndexRepository.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| MYSQL-004 | P0 | PENDING | status/entity_type 复合索引 | `database/, app/Repository/PdoSearchIndexRepository.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| MYSQL-005 | P0 | PENDING | entity 唯一键校验 | `database/, app/Repository/PdoSearchIndexRepository.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| MYSQL-006 | P1 | PENDING | listing FULLTEXT 使用 | `database/, app/Repository/PdoSearchIndexRepository.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| MYSQL-007 | P1 | PENDING | material FULLTEXT 使用 | `database/, app/Repository/PdoSearchIndexRepository.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| MYSQL-008 | P1 | PENDING | legacy FULLTEXT 使用 | `database/, app/Repository/PdoSearchIndexRepository.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| MYSQL-009 | P1 | PENDING | enterprise 中文 parser 修复 | `database/, app/Repository/PdoSearchIndexRepository.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| MYSQL-010 | P1 | PENDING | 索引回填 SQL | `database/, app/Repository/PdoSearchIndexRepository.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| MYSQL-011 | P1 | PENDING | 批量 upsert 幂等 | `database/, app/Repository/PdoSearchIndexRepository.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| MYSQL-012 | P1 | PENDING | keyset 分页查询 | `database/, app/Repository/PdoSearchIndexRepository.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| MYSQL-013 | P0 | PENDING | EXPLAIN 基线 | `database/, app/Repository/PdoSearchIndexRepository.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| MYSQL-014 | P0 | PENDING | 慢查询日志接入 | `database/, app/Repository/PdoSearchIndexRepository.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| MYSQL-015 | P0 | PENDING | 只读副本路由 | `database/, app/Repository/PdoSearchIndexRepository.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| MYSQL-016 | P0 | PENDING | 索引膨胀检查 | `database/, app/Repository/PdoSearchIndexRepository.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| MYSQL-017 | P0 | DONE | additive DDL 评审稿 | `database/, app/Repository/PdoSearchIndexRepository.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| MYSQL-018 | P0 | PENDING | 搜索事件表设计 | `database/, app/Repository/PdoSearchIndexRepository.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| MYSQL-019 | P0 | PENDING | 搜索索引分片规划 | `database/, app/Repository/PdoSearchIndexRepository.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| MYSQL-020 | P0 | PENDING | 查询超时/LIKE 降级 | `database/, app/Repository/PdoSearchIndexRepository.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |

### QUERY · 查询理解

| ID | 优先级 | 状态 | 动作 | 落点 | 验收 |
|---|---|---|---|---|---|
| QUERY-001 | P0 | DONE | 电阻单位归一化 | `app/Data/SearchQueryParser.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| QUERY-002 | P0 | PENDING | 电容单位归一化 | `app/Data/SearchQueryParser.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| QUERY-003 | P0 | DONE | 封装公制/英制映射 | `app/Data/SearchQueryParser.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| QUERY-004 | P0 | DONE | 品牌别名映射 | `app/Data/SearchQueryParser.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| QUERY-005 | P0 | PENDING | 精确 MPN 识别 | `app/Data/SearchQueryParser.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| QUERY-006 | P1 | PENDING | CJK 2-gram 回归 | `app/Data/SearchQueryParser.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| QUERY-007 | P1 | PENDING | ASCII 型号分段 | `app/Data/SearchQueryParser.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| QUERY-008 | P1 | PENDING | 停用词安全过滤 | `app/Data/SearchQueryParser.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| QUERY-009 | P1 | PENDING | 同义词扩展 | `app/Data/SearchQueryParser.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| QUERY-010 | P1 | PENDING | 查询意图分类 | `app/Data/SearchQueryParser.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| QUERY-011 | P1 | PENDING | 零结果查询放宽 | `app/Data/SearchQueryParser.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| QUERY-012 | P1 | PENDING | 编辑距离纠错 | `app/Data/SearchQueryParser.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| QUERY-013 | P0 | PENDING | 引号短语查询 | `app/Data/SearchQueryParser.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| QUERY-014 | P0 | PENDING | 筛选参数提取 | `app/Data/SearchQueryParser.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| QUERY-015 | P0 | PENDING | 品类意图推断 | `app/Data/SearchQueryParser.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| QUERY-016 | P0 | PENDING | 数值范围解析 | `app/Data/SearchQueryParser.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| QUERY-017 | P0 | PENDING | 角色/租户上下文 | `app/Data/SearchQueryParser.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| QUERY-018 | P0 | PENDING | 长度与控制字符安全 | `app/Data/SearchQueryParser.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| QUERY-019 | P0 | PENDING | 摘要高亮一致性 | `app/Data/SearchQueryParser.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| QUERY-020 | P0 | PENDING | 查询解析回归测试 | `app/Data/SearchQueryParser.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |

### RANK · 召回与排序

| ID | 优先级 | 状态 | 动作 | 落点 | 验收 |
|---|---|---|---|---|---|
| RANK-001 | P0 | PENDING | BM25 字段权重校准 | `app/Data/SearchRankingEngine.php, PdoSearchRepository.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| RANK-002 | P0 | DONE | 精确 MPN 置顶 | `app/Data/SearchRankingEngine.php, PdoSearchRepository.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| RANK-003 | P0 | PENDING | 品牌精确匹配加权 | `app/Data/SearchRankingEngine.php, PdoSearchRepository.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| RANK-004 | P0 | PENDING | 库存/可履约加权 | `app/Data/SearchRankingEngine.php, PdoSearchRepository.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| RANK-005 | P0 | PENDING | 交期权重 | `app/Data/SearchRankingEngine.php, PdoSearchRepository.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| RANK-006 | P1 | PENDING | 质检等级权重 | `app/Data/SearchRankingEngine.php, PdoSearchRepository.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| RANK-007 | P1 | PENDING | 时效衰减 | `app/Data/SearchRankingEngine.php, PdoSearchRepository.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| RANK-008 | P1 | PENDING | 重复物料合并 | `app/Data/SearchRankingEngine.php, PdoSearchRepository.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| RANK-009 | P1 | PENDING | 店铺多样性 | `app/Data/SearchRankingEngine.php, PdoSearchRepository.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| RANK-010 | P1 | PENDING | RRF 混合路 | `app/Data/SearchRankingEngine.php, PdoSearchRepository.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| RANK-011 | P1 | PENDING | 品类意图加权 | `app/Data/SearchRankingEngine.php, PdoSearchRepository.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| RANK-012 | P1 | PENDING | 零结果兜底 | `app/Data/SearchRankingEngine.php, PdoSearchRepository.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| RANK-013 | P1 | PENDING | total 语义明确 | `app/Data/SearchRankingEngine.php, PdoSearchRepository.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| RANK-014 | P1 | PENDING | 游标稳定性 | `app/Data/SearchRankingEngine.php, PdoSearchRepository.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| RANK-015 | P1 | PENDING | NDCG 评测钩子 | `app/Data/SearchRankingEngine.php, PdoSearchRepository.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| RANK-016 | P1 | PENDING | A/B 影子开关 | `app/Data/SearchRankingEngine.php, PdoSearchRepository.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| RANK-017 | P1 | PENDING | 排序护栏 | `app/Data/SearchRankingEngine.php, PdoSearchRepository.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| RANK-018 | P1 | PENDING | 排序解释字段 | `app/Data/SearchRankingEngine.php, PdoSearchRepository.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| RANK-019 | P1 | PENDING | 权重配置化 | `app/Data/SearchRankingEngine.php, PdoSearchRepository.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| RANK-020 | P1 | PENDING | 排序回归测试 | `app/Data/SearchRankingEngine.php, PdoSearchRepository.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |

### UI · 搜索页面与交互

| ID | 优先级 | 状态 | 动作 | 落点 | 验收 |
|---|---|---|---|---|---|
| UI-001 | P0 | PENDING | 搜索页 noindex 提示 | `views/pages/search.php, components/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| UI-002 | P0 | PENDING | 品牌分面 | `views/pages/search.php, components/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| UI-003 | P0 | PENDING | 封装分面 | `views/pages/search.php, components/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| UI-004 | P0 | PENDING | 库存分面 | `views/pages/search.php, components/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| UI-005 | P0 | PENDING | 质检等级分面 | `views/pages/search.php, components/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| UI-006 | P1 | PENDING | 前缀建议 | `views/pages/search.php, components/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| UI-007 | P1 | PENDING | 最近搜索建议 | `views/pages/search.php, components/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| UI-008 | P1 | PENDING | 零结果替代料 | `views/pages/search.php, components/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| UI-009 | P1 | PENDING | 390px 移动布局 | `views/pages/search.php, components/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| UI-010 | P1 | PENDING | 键盘可达性 | `views/pages/search.php, components/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| UI-011 | P1 | PENDING | aria-live 结果更新 | `views/pages/search.php, components/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| UI-012 | P1 | PENDING | 游标加载更多 | `views/pages/search.php, components/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| UI-013 | P1 | PENDING | 结果数语义文案 | `views/pages/search.php, components/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| UI-014 | P1 | PENDING | 空/加载/错误三态 | `views/pages/search.php, components/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| UI-015 | P1 | PENDING | 搜索框自动聚焦 | `views/pages/search.php, components/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| UI-016 | P1 | PENDING | 可分享 URL | `views/pages/search.php, components/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| UI-017 | P1 | PENDING | 筛选 chips | `views/pages/search.php, components/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| UI-018 | P1 | PENDING | 一键清除筛选 | `views/pages/search.php, components/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| UI-019 | P1 | PENDING | 商品卡字段补全 | `views/pages/search.php, components/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| UI-020 | P1 | PENDING | 搜索页 e2e 测试 | `views/pages/search.php, components/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |

### PERF · 性能与页面体验

| ID | 优先级 | 状态 | 动作 | 落点 | 验收 |
|---|---|---|---|---|---|
| PERF-001 | P0 | PENDING | CWV 采集基线 | `public/assets/, views, framework/CuiLayout.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| PERF-002 | P0 | PENDING | LCP 图片优化 | `public/assets/, views, framework/CuiLayout.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| PERF-003 | P0 | PENDING | 商品图懒加载 | `public/assets/, views, framework/CuiLayout.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| PERF-004 | P0 | PENDING | JS 按页拆分 | `public/assets/, views, framework/CuiLayout.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| PERF-005 | P0 | PENDING | script defer 策略 | `public/assets/, views, framework/CuiLayout.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| PERF-006 | P1 | PENDING | 首屏 CSS 收敛 | `public/assets/, views, framework/CuiLayout.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| PERF-007 | P1 | PENDING | 缓存响应头 | `public/assets/, views, framework/CuiLayout.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| PERF-008 | P1 | PENDING | 搜索 TTFB 优化 | `public/assets/, views, framework/CuiLayout.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| PERF-009 | P1 | PENDING | 查询结果缓存 | `public/assets/, views, framework/CuiLayout.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| PERF-010 | P1 | PENDING | Redis 缓存适配 | `public/assets/, views, framework/CuiLayout.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| PERF-011 | P1 | PENDING | CDN/压缩策略 | `public/assets/, views, framework/CuiLayout.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| PERF-012 | P1 | PENDING | Brotli/Gzip 检查 | `public/assets/, views, framework/CuiLayout.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| PERF-013 | P1 | PENDING | 字体加载策略 | `public/assets/, views, framework/CuiLayout.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| PERF-014 | P1 | PENDING | CLS 尺寸预留 | `public/assets/, views, framework/CuiLayout.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| PERF-015 | P1 | PENDING | INP 长任务治理 | `public/assets/, views, framework/CuiLayout.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| PERF-016 | P1 | PENDING | 资源预算门禁 | `public/assets/, views, framework/CuiLayout.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| PERF-017 | P1 | PENDING | Lighthouse 流程 | `public/assets/, views, framework/CuiLayout.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| PERF-018 | P1 | PENDING | 移动端性能测试 | `public/assets/, views, framework/CuiLayout.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| PERF-019 | P1 | PENDING | 性能告警 | `public/assets/, views, framework/CuiLayout.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| PERF-020 | P1 | PENDING | 性能回归报告 | `public/assets/, views, framework/CuiLayout.php` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |

### OBS · 观测、评测与实验

| ID | 优先级 | 状态 | 动作 | 落点 | 验收 |
|---|---|---|---|---|---|
| OBS-001 | P0 | PENDING | search event 表 | `app/Data/SearchPageProvider.php, bin/, database/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| OBS-002 | P0 | PENDING | 点击事件记录 | `app/Data/SearchPageProvider.php, bin/, database/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| OBS-003 | P0 | PENDING | 零结果记录 | `app/Data/SearchPageProvider.php, bin/, database/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| OBS-004 | P0 | PENDING | P50/P95 指标 | `app/Data/SearchPageProvider.php, bin/, database/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| OBS-005 | P0 | PENDING | 索引延迟指标 | `app/Data/SearchPageProvider.php, bin/, database/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| OBS-006 | P1 | PENDING | 搜索看板 | `app/Data/SearchPageProvider.php, bin/, database/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| OBS-007 | P1 | PENDING | 零结果告警 | `app/Data/SearchPageProvider.php, bin/, database/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| OBS-008 | P1 | PENDING | NDCG 基线 | `app/Data/SearchPageProvider.php, bin/, database/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| OBS-009 | P1 | PENDING | 300 条标注查询 | `app/Data/SearchPageProvider.php, bin/, database/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| OBS-010 | P1 | PENDING | AB 分桶 | `app/Data/SearchPageProvider.php, bin/, database/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| OBS-011 | P1 | PENDING | 实验护栏 | `app/Data/SearchPageProvider.php, bin/, database/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| OBS-012 | P1 | PENDING | Search Console 接入 | `app/Data/SearchPageProvider.php, bin/, database/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| OBS-013 | P1 | PENDING | CrUX 接入 | `app/Data/SearchPageProvider.php, bin/, database/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| OBS-014 | P1 | PENDING | 访问日志分析 | `app/Data/SearchPageProvider.php, bin/, database/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| OBS-015 | P1 | PENDING | 异常追踪 | `app/Data/SearchPageProvider.php, bin/, database/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| OBS-016 | P1 | PENDING | 搜索审计链 | `app/Data/SearchPageProvider.php, bin/, database/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| OBS-017 | P1 | PENDING | 周报生成 | `app/Data/SearchPageProvider.php, bin/, database/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| OBS-018 | P1 | PENDING | 事件测试 | `app/Data/SearchPageProvider.php, bin/, database/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| OBS-019 | P1 | PENDING | 隐私/采样策略 | `app/Data/SearchPageProvider.php, bin/, database/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| OBS-020 | P1 | PENDING | 值班 Runbook | `app/Data/SearchPageProvider.php, bin/, database/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |

### CONTENT · 内容可信与规模化治理

| ID | 优先级 | 状态 | 动作 | 落点 | 验收 |
|---|---|---|---|---|---|
| CONTENT-001 | P0 | PENDING | 商品内容模板 | `views/pages/detail.php, enterprise, docs/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| CONTENT-002 | P0 | PENDING | 供应商实名与资质 | `views/pages/detail.php, enterprise, docs/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| CONTENT-003 | P0 | PENDING | datasheet 字段 | `views/pages/detail.php, enterprise, docs/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| CONTENT-004 | P0 | PENDING | provenance 溯源 | `views/pages/detail.php, enterprise, docs/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| CONTENT-005 | P0 | PENDING | 认证字段 | `views/pages/detail.php, enterprise, docs/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| CONTENT-006 | P1 | PENDING | 物料生命周期展示 | `views/pages/detail.php, enterprise, docs/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| CONTENT-007 | P1 | PENDING | 重复/变体 canonical | `views/pages/detail.php, enterprise, docs/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| CONTENT-008 | P1 | PENDING | 薄页 noindex | `views/pages/detail.php, enterprise, docs/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| CONTENT-009 | P1 | PENDING | 规模化内容防滥用门禁 | `views/pages/detail.php, enterprise, docs/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| CONTENT-010 | P1 | PENDING | 重复内容检测 | `views/pages/detail.php, enterprise, docs/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| CONTENT-011 | P1 | PENDING | E-E-A-T 作者/主体 | `views/pages/detail.php, enterprise, docs/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| CONTENT-012 | P1 | PENDING | 信任页建设 | `views/pages/detail.php, enterprise, docs/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| CONTENT-013 | P2 | PENDING | 评价真实性校验 | `views/pages/detail.php, enterprise, docs/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| CONTENT-014 | P2 | PENDING | 内容质量分 | `views/pages/detail.php, enterprise, docs/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| CONTENT-015 | P2 | PENDING | sitemap 收录门禁 | `views/pages/detail.php, enterprise, docs/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| CONTENT-016 | P2 | PENDING | 索引收录门禁 | `views/pages/detail.php, enterprise, docs/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| CONTENT-017 | P2 | PENDING | 内容审计 CLI | `views/pages/detail.php, enterprise, docs/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| CONTENT-018 | P2 | PENDING | AI 可引用结构 | `views/pages/detail.php, enterprise, docs/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| CONTENT-019 | P2 | PENDING | 来源引用要求 | `views/pages/detail.php, enterprise, docs/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
| CONTENT-020 | P2 | PENDING | 内容回归测试 | `views/pages/detail.php, enterprise, docs/` | 实现真实代码并通过对应测试；可回滚；不执行未确认的破坏性 DDL；有验证证据 |
