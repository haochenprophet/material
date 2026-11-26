# 全站代码审计与自动修复循环（2026-11-26）

> 目标：在 2026-11-27 10:00 Asia/Shanghai 前，按轮次扫描、修复、验证，不伪造完成。
> 扫描器：`php platform/bin/code-audit.php`
> 原始结果：`storage/audit/code-audit-latest.json`
> 约束：数据库删除仍必须人工确认；DDL/DML 不批量执行；每轮必须有测试/验证证据。

## 1. 扫描基线

```text
PHP 文件：596（app/framework/views/bin）
php -l：0 错误
strict_types：596 / 596
测试：336 个测试文件；全站 verify 1,103 PASS
OpenAPI：135 paths；CSRF 26/26；权限审计通过；删除治理需人工确认
```

扫描统计：

| 类别 | 数量 | 判断 |
|---|---:|---|
| 危险函数（exec/extract 等） | 8 | CLI 发布/快照与 `extract()` 受控，误报 |
| SQL 变量插值 | 27 | 需逐项确认白名单，未发现直接用户输入拼接 |
| 空 catch | 18 | 多数为页面降级；数据层 2 处已修复 |
| `@` 错误抑制 | 30 | 多为缓存/文件/测试；建议逐步替换 |
| 大文件 >100KB | 3 | Router 207KB、RfqEngine 124KB、InvoiceTaxEngine 105KB |
| 重复类名 | 0 | 无 |
| TODO/FIXME | 7 | 仅已有状态名/文案，无真实 TODO |

## 2. 已确认并修复

### F-001 数据层静默吞异常

文件：`app/Repository/PdoInventoryForecastRepository.php`

问题：

- MySQL 保存预测/策略失败时被空 catch 吞掉，调用方误以为成功；
- SQLite 测试需要降级，但不能因此隐藏 MySQL 故障。

修复：

```php
catch (Throwable $e) {
    if ((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite') {
        throw $e;
    }
}
```

验证：`tests/inventory-forecast.php` PASS 12 / 0 FAIL。

### F-002 canonical / OG / sitemap / JSON-LD 相对 URL

文件：`framework/Cui.php`、`framework/CuiLayout.php`、`app/Router.php`、`views/pages/detail.php`

问题：

- `base_url` 为空时 canonical、OG、sitemap、商品 JSON-LD 输出相对 URL；
- Google 结构化数据与 sitemap 需要绝对 URL。

修复：

- 新增 `Cui::absoluteUrl()`；
- canonical/OG/url、sitemap loc、商品 JSON-LD 全部使用绝对 URL；
- 使用请求 Host 与 HTTPS 状态生成，生产不依赖 localhost。

## 3. 待修复队列（按轮次）

| ID | 优先级 | 问题 | 落点 | 验收 |
|---|---|---|---|---|
| F-003 | P0 | robots.txt Sitemap 仍是 127.0.0.1 | `public/robots.txt` / `bin/render-robots.php` | **DONE**：生成 https://material.example.com/sitemap.xml，seo 11 PASS |
| F-004 | P0 | `sc_search_index` 无 FULLTEXT 且为空 | `search-index-doctor.php` + 083 评审稿 | **PARTIAL**：只读体检 status=needs_review；fulltext=no、0 行；待人工 DDL |
| F-005 | P0 | 搜索零结果无系统放宽容错 | `PdoSearchRepository` / `search.php` | **DONE**：品类过滤全源一致性 + 硬过滤零结果放宽；search-repository 19 PASS |
| F-006 | P1 | 页面空 catch 吞掉 DB 错误 | 13 个 views | **DONE**：AppLog 记录结构化警告，视图/路由 15 处替换；app-log 4 PASS |
| F-007 | P1 | 搜索无 NDGG/零结果基线 | `SearchEvaluator` + `bin/search-eval.php` | **DONE**：19 条代理查询，NDCG@10=0.8934、MRR=0.8947、零结果率=10.53% |
| F-008 | P1 | Router 207KB 单体 | `SitemapBuilder` 抽取 | **PARTIAL**：sitemap 逻辑已抽取，sitemap-builder 9 PASS |
| F-009 | P1 | 30 处 @ I/O 抑制 | `SafeIo` + `VersionedCache` | **DONE**：SafeIo 覆盖缓存/告警/归档/报告；剩余 @ 为测试/CLI 可选写入或日志自身防递归；medium 0 |
| F-010 | P2 | RfqEngine/InvoiceTaxEngine 大文件 | `app/Data` | **DEFERRED**：拆分风险高，先做职责边界分析，不强行拆 |
| F-013 | P1 | sitemap 收录 noindex 页面 | `SitemapBuilder` | **DONE**：移除私有 `/tasks`；sitemap-builder 10 PASS |`n| F-014 | P1 | 库存/质检筛选被非 listing 源绕过 | `PdoSearchRepository` | **DONE**：stock/grade 只保留 listing；search-repository 21 PASS |`n| F-015 | P2 | sitemap 每次请求全量查库 | `Router` | **DONE**：Cache-Control 1h；search-p0 27 PASS |`n| F-016 | P1 | 生产 Nginx 配置缺少静态缓存/目录防护 | `deploy/nginx-material.conf` | **DONE**：assets 30d、storage deny、隐藏文件拒绝；deploy 14 PASS |`n| F-017 | P1 | 私有库存/供应链页可被索引并进 sitemap | `CuiLayout` + `SitemapBuilder` | **DONE**：noindex,nofollow + 移出 sitemap；search-p0 28 PASS |`n| F-018 | P1 | 登录型客户/供应商/工单页可被索引 | `CuiLayout` + `SitemapBuilder` | **DONE**：私有业务页 noindex 并移出 sitemap；search-p0 30 PASS |`n| F-019 | P2 | 登录型物料主数据/架构页可被索引 | `CuiLayout` | **DONE**：/materials、/scale noindex,nofollow；search-p0 31 PASS |`n| F-020 | P1 | 搜索游标只绑定关键词、不绑定筛选 | `PdoSearchRepository` | **DONE**：type/category/stock/grade 纳入 cursor hash；search-repository 22 PASS |`n| F-021 | P1 | API 降级 catch 静默吞异常 | `app/Api.php` | **DONE**：11 个 fallback catch 写 AppLog；api 23 PASS / contract 162 PASS |`n| F-022 | P1 | Product JSON-LD 把所有成色标为 UsedCondition | `views/pages/detail.php` | **DONE**：new/used/refurb/scrap 映射；search-p0 32 PASS |`n| F-023 | P2 | Product BreadcrumbList 使用相对 URL | `views/pages/detail.php` | **DONE**：面包屑 item 使用绝对 URL；search-p0 33 PASS |`n| F-024 | P2 | 品类/企业 JSON-LD 使用相对 URL | `category.php` + `enterprise-detail.php` | **DONE**：schema url 绝对化；search-p0 35 PASS |`n| F-025 | P1 | 品类分页/筛选 canonical 全部指向第一页 | `Router` | **DONE**：分页自 canonical，筛选页 noindex；search-p0 37 PASS |`n| F-026 | P1 | 搜索首屏每次重复查询数据库 | `SearchResultCache` + `search.php` | **DONE**：首屏文件缓存 60s，筛选独立 key；cache 5 PASS |`n| F-027 | P1 | listing 写入后搜索缓存最长 60s 陈旧 | `SearchCacheInvalidator` + `PdoListingWriter` | **DONE**：写后按 s:search: 失效；invalidation 3 PASS |`n| F-028 | P2 | 公开企业名录/无障碍页不在 sitemap | `SitemapBuilder` | **DONE**：补充 /enterprises、/accessibility；sitemap 13 PASS |`n| F-029 | P1 | sitemap 收录已过期 listing | `SitemapBuilder` | **DONE**：排除 expires_at 已过期；sitemap 14 PASS |`n| F-030 | P2 | 首页缺少 Organization 结构化数据 | `views/pages/home.php` | **DONE**：Organization JSON-LD；seo 12 PASS |`n| F-031 | P1 | 审核通过 listing 后搜索缓存不失效 | `PdoListingReview` | **DONE**：审核事务提交后 SearchCacheInvalidator；review 11 PASS / invalidation 4 PASS |`n| F-032 | P1 | 搜索筛选缺少覆盖索引评审 | `database/review/084_search_query_indexes.sql` | **DONE**：additive 评审稿 + 6 PASS 安全测试 |`n| F-033 | P1 | ngram 路径仍用前后通配 LIKE 导致全表扫描 | `PdoSearchRepository` | **DONE**：MATCH + 料号精确/前缀；search-repository 22 PASS |`n| F-034 | P1 | Host 头可注入 canonical/sitemap/JSON-LD | `Cui::absoluteUrl` | **DONE**：严格 Host 正则；search-p0 38 PASS |`n| F-035 | P1 | 企业写入后搜索缓存不失效 | `PdoEnterprise*Repository` | **DONE**：新增/更新/状态变更后失效；enterprise 74/30/17 PASS |`n| F-036 | P1 | 评论审核后搜索缓存不失效 | `PdoReviewRepository` | **DONE**：审核状态变更后失效；review-moderation 9 PASS |`n| F-037 | P2 | 审计器无 CI 阻断门禁 | `bin/code-audit.php --gate` | **DONE**：未解决 critical/high 时退出1；gate 4 PASS |`n| F-038 | P2 | 缓存/告警/报告仍有裸 file_put_contents | `SafeIo::append/write` | **DONE**：FileSearchCache/AlertSink/报告全部走 SafeIo；batch17 60 PASS |`n| F-039 | P0 | 登录/交互跳转可被 /\\evil.com 绕过 | `Cui::safeInternalPath` | **DONE**：拒绝反斜杠/协议相对/控制字符；search-p0 39 PASS |`n| F-040 | P1 | 缓存失效墓碑非原子写 | `FileSearchCache` | **DONE**：临时文件+rename 原子替换；batch17 60 PASS |`n| F-041 | P1 | Session 未启用严格模式/仅 Cookie | `app/bootstrap.php` | **DONE**：use_strict_mode=1、use_only_cookies=1；auth 25 PASS |`n| F-042 | P0 | 登录无失败限流且未知账号计时侧信道 | `LoginThrottle` + `Auth` | **DONE**：5 次/300s account+IP 限流 + dummy bcrypt；throttle 5 PASS / auth 25 PASS |`n| F-043 | P1 | API 固定窗口限流 SELECT→UPDATE 竞态 | `ApiRateLimiter` | **DONE**：条件 UPDATE + INSERT 原子化；rate-limit 6 PASS |`n| F-044 | P1 | API 请求体无大小上限 | `Api::body` | **DONE**：1MB 限制，413/422 映射；api 23 PASS / contract 162 PASS |`n| F-045 | P1 | 单一 sitemap 最多 5 万商品，无法扩展 | `SitemapBuilder` + Router | **DONE**：sitemap index + pages/products 分片；sitemap 17 PASS |`n| F-046 | P2 | CSP 未禁用 object/embed | `app/bootstrap.php` | **DONE**：object-src none；security-hardening 14 PASS |`n| F-047 | P1 | 企业 sitemap 只收录前 100 家 | `SitemapBuilder` | **DONE**：直接查 active 企业上限 5 万并带 lastmod；sitemap 18 PASS |`n| F-048 | P2 | sitemap index 按过期商品也计算分片 | `SitemapBuilder` | **DONE**：只按有效商品计数；sitemap 19 PASS |`n| F-049 | P1 | 商品分片先分页后过滤过期，可漏有效商品 | `SitemapBuilder` | **DONE**：过期条件下推 SQL 再分页；sitemap 20 PASS |`n| F-050 | P1 | 企业 sitemap 无分片，超过 5 万会漏 | `SitemapBuilder` + Router | **DONE**：企业分片 + index 引用；sitemap 22 PASS |`n| F-051 | P1 | HTTPS 下 Session Cookie 可能未设 Secure | `app/bootstrap.php` | **DONE**：检测 HTTPS/443 自动 Secure；auth 26 PASS |`n| F-052 | P1 | 搜索结果 total/游标被限制在 2×limit | `PdoSearchRepository` | **DONE**：全候选排序后再分页；repository 23 PASS |`n| F-053 | P2 | 冷门首屏搜索存在缓存击穿 | `SearchResultCache` | **DONE**：per-key flock + 双重检查；cache 5 PASS |`n| F-054 | P1 | 登录失败计数并发读改写可绕过限流 | `LoginThrottle` | **DONE**：失败计数文件锁内读改写；throttle 5 PASS |`n| F-055 | P1 | 登录限流状态非原子写，读者可见半截 JSON | `SafeIo::writeAtomic` | **DONE**：临时文件+rename；safe-io 7 PASS |`n| F-056 | P2 | 搜索缓存文件无清理，磁盘持续增长 | `FileSearchCache::pruneExpired` | **DONE**：dry-run + 显式 execute；prune 2 PASS |`n| F-057 | P2 | 缓存锁文件不随缓存条目清理 | `FileSearchCache::pruneExpired` | **DONE**：同步删除对应 .lock；prune 3 PASS |`n| F-058 | P1 | DB 认证未知账号跳过 bcrypt，仍可计时枚举 | `PdoAuthRepository` | **DONE**：dummy bcrypt 恒定校验；auth-db 8 PASS |`n| F-059 | P1 | 店铺状态变更后搜索缓存不失效 | `PdoStoreRepository` | **DONE**：状态变更后失效；store-products 73 PASS |`n| F-060 | P2 | storefront 测试 schema 与仓储查询不一致 | `tests/storefront.php` | **DONE**：补 material_attachment.deleted_at；storefront 8 PASS |`n| F-061 | P2 | 企业批量 upsert 每行失效一次搜索缓存 | `PdoEnterpriseDirectoryRepository` | **DONE**：批量结束只失效一次；batch16 74 PASS |`n| F-062 | P2 | 企业批量 upsert 每行重复查 code 两次 | `PdoEnterpriseDirectoryRepository` | **DONE**：内部复用 existed 标志，查询减半；batch16 74 PASS |`n| F-063 | P2 | 店铺商品批量 ingest 每行重复查询 | `PdoStoreProductDirectoryRepository` | **DONE**：内部复用 existed 标志；batch16 73 PASS |`n| F-064 | P2 | 企业/店铺商品批量导入无事务，失败半写 | `Pdo*DirectoryRepository` | **DONE**：own transaction + rollback；batch16 74/73 PASS |`n| F-065 | P2 | 搜索索引回填无事务且失败留半索引 | `bin/search-index-backfill.php` | **DONE**：execute 全量事务 + 回填后失效缓存；dry-run 正常 |`n| F-066 | P2 | API token 每请求写 last_used_at | `ApiTokenRepository` | **DONE**：最多每 60s 更新一次；api-auth 11 PASS |`n| F-067 | P1 | 搜索首页/召回未排除过期 listing | `PdoSearchRepository` | **DONE**：expires_at 条件下推；repository 24 PASS |`n| F-068 | P1 | 过期 listing 详情页仍可访问 | `PdoListingRepository` | **DONE**：目录/详情排除过期；listing-repo 11 PASS |`n| F-069 | P1 | 品类/店铺页仍展示过期 listing | `PdoCategoryCatalogRepository` + `PdoStoreRepository` | **DONE**：过期条件下推；category 23 PASS / storefront 8 PASS |`n| F-070 | P2 | 搜索索引回填会写入过期 listing | `bin/search-index-backfill.php` | **DONE**：回填 SQL 排除过期；dry-run 正常 |`n| F-071 | P2 | 主 sitemap 先 LIMIT 后过滤过期，可漏有效商品 | `SitemapBuilder` | **DONE**：过期条件下推 SQL；sitemap 22 PASS |`n| F-072 | P1 | 过期 listing 仍可点评/评论，信用分含非在售 listing | `Router` + `PdoCreditRepository` | **DONE**：点评/评论/信用统计只算有效在售；credit 129/70 PASS |`n| F-073 | P2 | 搜索建议包含过期 listing 标题 | `PdoSearchRepository::suggestQueries` | **DONE**：建议查询排除过期；repository 25 PASS |`n| F-074 | P2 | 索引体检把过期 listing 算作可回填源 | `bin/search-index-doctor.php` | **DONE**：源计数排除过期；doctor 正常 |`n| F-075 | P2 | 生命周期查询缺少覆盖索引评审 | `database/review/084_search_query_indexes.sql` | **DONE**：新增 idx_listing_live_expiry；review 7 PASS |`n| F-076 | P2 | 信用重算 SQL 字符串插值且多次查询 | `PdoCreditRepository` | **DONE**：准备语句 + 评论聚合一次查询；credit 129/70 PASS |`n| F-077 | P2 | Product JSON-LD 缺少品牌数据 | `PdoListingRepository` | **DONE**：join brand 输出 brand_name；listing-repo 12 PASS |`n| F-078 | P2 | Product JSON-LD 缺少商品主图 | `PdoListingRepository` + detail | **DONE**：image_path 绝对化输出 image；listing-repo 13 PASS |`n| F-079 | P2 | Product JSON-LD 缺少评分聚合 | `PdoListingRepository` + detail | **DONE**：aggregateRating 有条件输出；listing-repo 14 PASS / search-p0 41 PASS |`n| F-080 | P2 | Offer 缺少 priceValidUntil | `PdoListingRepository` + detail | **DONE**：未过期 listing 输出价格有效期；search-p0 42 PASS |`n| F-081 | P2 | 品类 CollectionPage 的 ItemList 为空 | `views/pages/category.php` | **DONE**：前 10 个报价作为 ListItem；search-p0 43 PASS |`n| F-082 | P3 | 企业 Organization schema 缺少 logo | `views/pages/enterprise-detail.php` | **DONE**：有 logo_path 时输出绝对 logo；seo 14 PASS |`n| F-083 | P1 | 生产登录页泄露 DB 测试账号/密码提示 | `views/pages/login.php` | **DONE**：仅 DEMO_MODE/DEBUG 显示；security 15 PASS |`n| F-084 | P1 | /scale 内部架构页仅 noindex、无鉴权 | `Router` | **DONE**：要求 admin.view；permission-audit 8 PASS |`n| F-085 | P1 | /finance/statements 财务报表页无鉴权 | `Router` | **DONE**：要求 settlement.approve；permission-audit 9 PASS |`n| F-086 | P1 | /account 买家中心公开可访问 | `Router` | **DONE**：要求 order.view；a11y 66 PASS / permission-audit 10 PASS |`n| F-087 | P2 | 店铺列表按店铺相关子查询计活跃商品 | `PdoStoreRepository` | **DONE**：聚合子查询一次扫描；storefront 8 PASS |`n| F-088 | P2 | 卖家列表每行相关子查询取驳回原因 | `PdoSellerListingRepository` | **DONE**：聚合 join 最新 review；seller 7 PASS |`n| F-089 | P2 | 搜索埋点表缺失未被体检报告识别 | `bin/search-index-doctor.php` | **DONE**：检测 sc_search_event 缺失；doctor 输出 note |`n| F-090 | P2 | 评论列表每行子查询点赞状态 | `PdoCommentRepository` | **DONE**：LEFT JOIN 点赞表；comment-system 14 PASS |`n| F-091 | P3 | comment-system 测试未纳入发布门禁 | `release-check` | **DONE**：加入 comment_system；release READY |`n| F-092 | P1 | 删除回复后父评论 reply_count 不回减 | `PdoCommentRepository` | **DONE**：事务内回减并幂等；comment-system 15 PASS |`n| F-093 | P2 | 并发点赞唯一键冲突 500 | `PdoCommentRepository` | **DONE**：唯一键冲突视为已点赞；comment-system 15 PASS |`n| F-094 | P1 | 删除有回复的父评论产生孤儿回复 | `PdoCommentRepository` | **DONE**：有回复时禁止删除；comment-system 16 PASS |`n| F-095 | P2 | 并发创建私聊唯一键冲突 500 | `PdoMessagingRepository` | **DONE**：唯一键冲突回查已有会话；messaging 20 PASS |`n| F-096 | P2 | 并发创建企业唯一键冲突 500 | `PdoEnterpriseRepository` | **DONE**：唯一键冲突回查企业；enterprise 74/30 PASS |`n| F-097 | P2 | 并发店铺商品写入唯一键冲突 500 | `PdoStoreProductDirectoryRepository` | **DONE**：冲突回查并转更新；store-products 73 PASS |`n| F-098 | P2 | 并发企业目录 upsert 唯一键冲突 500 | `PdoEnterpriseDirectoryRepository` | **DONE**：冲突回查并转更新；batch16 74 PASS |`n| F-099 | P1 | key-rotation 篡改测试随机失效导致发布门禁抖动 | `tests/key-rotation.php` | **DONE**：确定性替换字符；连续 20 次 PASS |
| F-011 | P2 | SQL 动态表/列审计缺测试 | `PdoMessagingRepository` | **DONE**：动态列改为 match 选择固定 SQL；messaging 20 PASS |
| F-012 | P2 | 危险函数误报无可执行审计白名单 | `config/code-audit-allowlist.php` | **DONE**：白名单 34 项；审计 critical/high 归零，allowlist 6 PASS |

## 4. 自动循环规则

每一轮：

```text
1. 运行 code-audit.php 与全站 verify
2. 从队列取最高优先级 OPEN 项
3. 复现/定位 → 修复 → 加测试
4. 运行相关测试 + verify + release-check
5. snapshot / git commit
6. 更新本文件状态
7. 立即进入下一项；到 2026-11-27 10:00 停止
```

不得：

- 用批量标记/生成文本冒充修复；
- 执行未确认的数据库删除；
- 在没有测试证据时标记完成。

## 5. 当前结论

代码库整体健康：596 个 PHP 文件无语法错误，全站 1,103 项自检通过。
当前风险不在“语法 bug”，而在：

1. 搜索索引/收录链路的真实数据未接通；
2. 若干部署环境配置仍是本地占位；
3. 大量页面级空 catch 会掩盖运行时故障；
4. Router 等超大文件增加后续修改回归风险；
5. 缺少搜索质量评测和错误可观测性。

下一步从 F-003/F-004/F-005 开始。
