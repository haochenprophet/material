# PHP 全栈逐文件优化循环（2026-11-28 → 2026-11-30 09:00）

## 目标

逐个扫描、研究、分析 `material/platform` 下每一个 PHP 文件，针对：

- 代码逻辑；
- 代码响应/性能；
- 业务逻辑；
- 全栈源码可维护性与安全边界；

完成可验证的 PHP 源码扫描、研究、分析、排错与优化；完成一个继续下一个，直到 **2026-11-30 09:00（Asia/Shanghai）** 停止。

> 本循环只做 PHP 代码任务，不做数据库迁移、建表、删表、数据清理或数据库运维。

## 扫描基线

```text
全部 PHP 文件：1,059
总行数：138,342
函数/方法：4,273
网站生产代码：546 文件 / 97,947 行
```

生产代码范围：

```text
app / views / framework / public / config
```

测试与工具（tests/bin）单独统计，避免把 SQLite fixture 的 `DELETE`/SQL 字符串误判为生产风险。

## 审计方法

工具：

```text
php platform/bin/php-audit.php --include-tests
```

输出：

```text
storage/audit/php-audit.json
docs/PHP-AUDIT-INVENTORY.csv
```

逐文件指标：

- 行数/字节；
- 函数数量；
- 最长函数行数；
- 高风险模式：eval/shell/unserialize/可变 include/header 注入/SQL 拼接/硬编码密钥；
- 中风险模式：`$_REQUEST`、`md5`、直接 superglobal、裸 echo；
- 人工复核假阳性（如 SQL 片段 `{$where}` 由内部白名单构建、`selected` 等词误匹配）。

## 进度

| 批次 | 文件 | 结论 | 优化 | 测试 |
|---|---|---|---|---|
| 1 | `app/Repository/PdoLegacyPartRepository.php` | 旧库只读搜索；LIMIT/OFFSET 原为字符串插值 | LIMIT/OFFSET 全部改为绑定参数；4 处 SQL 插值消除 | legacy-parts 13 PASS |
| 2 | `app/Repository/PdoIssueRepository.php` | SLA 扫描会把已关闭问题继续升级 | 查询只取 `state='open'` 的问题；LEFT JOIN 改 JOIN，避免孤儿 SLA 行被升级 | issue-operations 24 PASS |
| 3 | `app/Data/EntityInteractionService.php` | 非数字 BOM ID 一律视为存在，任意 code 可互动 | 非数字 BOM 改为按 `sc_bom.code` 校验；显式保留 `demo-bom` 演示页 | entity-interactions 33 PASS |
| 4 | `framework/components/IssueFeedbackFab.php` | 全站反馈 FAB 把原始 query 写入 `source_ref_id`，外部 return URL 也会被反射进页面 | 只使用规范化 path，不再回显 query | file-management-e2e 117 PASS |
| 5 | `app/Repository/PdoSearchEventRepository.php` | `q` 过滤的 LIKE 转义依赖 MySQL 反斜杠，SQLite/其他驱动通配符行为不一致 | 改用 `ESCAPE '!'` 跨驱动转义 `! % _` | batch17-search-analytics 94 PASS |
| 6 | `app/Repository/PdoSearchRepository.php` | 空查询忽略 `type`，`type=enterprise/doc` 会混入 listing 推荐；游标 hash 漏 industry/region/entity_type | 空查询按 type 分流；hash 纳入全部筛选维度 | search-repository 27 PASS |
| 7 | `app/Repository/PdoReviewRepository.php` | `recentCount` 使用 MySQL `DATE_SUB(NOW())`，SQLite/测试与跨驱动失效 | 改为 PHP 计算 since + 绑定参数 | review-rate-limit 3 PASS |
| 8 | `app/Repository/PdoIssueRepository.php` | `dailyMetrics` 使用 MySQL `DATE_SUB(CURDATE())`，SQLite 下静默返回空 | 改为 PHP 计算日期 + 绑定参数 | issue-operations 25 PASS |
| 9 | `app/Data/DataConsistencyChecker.php` | Outbox/Inbox 卡死检查使用 MySQL `DATE_SUB(NOW())`，SQLite/跨驱动被 skip | `add()` 支持参数绑定，截止时间由 PHP 计算 | data-consistency 8 PASS |
| 10 | `app/Repository/PdoInventoryForecastRepository.php` | `usageHistory` 使用 MySQL `DATE_SUB(NOW())`，SQLite/测试驱动失效 | 截止时间由 PHP 计算 + 绑定参数 | inventory-forecast-repo 6 PASS |
| 11 | `app/Repository/PdoSearchFallbackRepository.php` | `q` 过滤依赖 MySQL 反斜杠转义；`countSnapshots()` 完全忽略 `q`，计数与列表不一致 | 改用 `ESCAPE '!'`；`countSnapshots()` 支持 `q` | batch17-search-degradation 107 PASS |
| 12 | `app/Data/DataTierPlanner.php` / `ArchivePlanner.php` | 非法 `now`/`cutoff` 被静默当成 1970 时间，冷热分层/归档统计错误 | 显式校验时间格式并抛 InvalidArgumentException | tier-planner 9 PASS / archive-planner 9 PASS |
| 13 | `app/Repository/PdoSearchEventRepository.php` | `since/until` 用 `createFromFormat` 接受溢出日期（如 2 月 30 日）并自动归一，查询窗口被静默改写 | 增加格式化回读校验，非法日期拒绝 | batch17-search-analytics 95 PASS |
| 14 | `app/Repository/PdoEnterpriseDirectoryRepository.php` | `both` 型企业不计入 buyers/sellers，名录 KPI 少算 | summary 将 `both` 同时计入买卖家 | batch16-enterprise-directory 75 PASS |
| 15 | `app/Data/DataTierPlanner.php` | 冷热分层用 4 次全表 COUNT 查询 | 合并为 1 次条件聚合查询 | tier-planner 9 PASS |
| 16 | `app/Data/ArchivePlanner.php` | 归档计划用 2 次全表 COUNT 查询 | 合并为 1 次条件聚合查询 | archive-planner 9 PASS |
| 17 | `app/Repository/PdoEnterpriseDirectoryRepository.php` | 企业名录 summary 用 4 次 COUNT 查询 | 合并为 1 次条件聚合查询 | batch16-enterprise-directory 75 PASS |
| 18 | `app/Repository/PdoStoreProductDirectoryRepository.php` | 店铺商品 summary 用 4 次 COUNT 查询 | 合并为 1 次条件聚合查询 | batch16-store-products 73 PASS |
| 19 | `app/Repository/PdoSearchFallbackRepository.php` | 降级仓储 summary 用 3 次 COUNT 查询 | 合并为 1 次聚合 + 子查询 | batch17-search-degradation 107 PASS |
| 20 | `app/Repository/PdoFinanceRepository.php` | 买家汇总 orders 与 items 分 2 次查询 | 合并为 1 次，items 用子查询 | finance-summary 14 PASS |
| 21 | `app/Repository/PdoCanonicalMaterialRepository.php` | 列表每行 2 个相关子查询取最新 listing | 改为 LEFT JOIN + NOT EXISTS 单次连接 | canonical-materials 7 PASS |
| 22 | `app/Data/DataConsistencyChecker.php` | 关键检查 SQL 执行失败被降级为 warning，数据一致性仍可能显示 ok | 保留原 severity；关键检查 skipped 计入 critical，不再误报通过 | data-consistency 9 PASS |
| 23 | `app/Repository/PdoCanonicalMaterialRepository.php` | 物料覆盖率 summary 分 3 次查询 | 合并为 1 次聚合 + 子查询 | canonical-materials 7 PASS |
| 24 | `app/Repository/PdoInventoryForecastRepository.php` | SQLite/测试下 `savePolicy` 的 `ON DUPLICATE KEY` 失败被静默吞掉，策略不落库 | MySQL 保留 upsert；其他驱动显式查询-更新/插入 | inventory-forecast-repo 8 PASS |
| 25 | `app/Repository/PdoInventoryForecastRepository.php` | `generate` 同样依赖 `ON DUPLICATE KEY`，SQLite 下预测不落库 | 按驱动分流：MySQL upsert；其他驱动查询-更新/插入 | inventory-forecast-repo 10 PASS |
| 26 | `app/Repository/PdoFileRepository.php` | 文件名只去 NUL/反斜杠，CR/LF 等控制字符可进入 Content-Disposition/HTML | 归一化时移除全部控制字符 | file-management 81 PASS |
| 27 | `app/Repository/PdoFileRepository.php` | 秒传命中时刷新元数据会改变已有文件名称/可见性，E2E 证明原内容寻址语义正确 | 回滚该“优化”，保留秒传幂等语义 | file-management-e2e 125 PASS |
| 28 | `app/Repository/PdoReviewRepository.php` | 点评列表每条 row 一个回复数相关子查询 | 改为 LEFT JOIN 聚合一次 | review-reply 7 PASS |
| 29 | `app/Repository/PdoFinanceRepository.php` | 买家 GMV / 卖家成交包含 cancelled 订单，财务看板虚高 | 汇总排除 cancelled；件数/已付同步排除 | finance-summary 16 PASS |
| 30 | `app/Domain/PlatformProfitability.php` | 盈利驾驶舱 GMV 仍包含 cancelled 订单 | 快照查询排除 cancelled | profitability 12 PASS |
| 31 | `app/Repository/PdoFinanceRepository.php` | 卖家汇总 orders 与 settlement 分 2 次聚合查询 | settlement 存在时合并为 1 次 LEFT JOIN；缺表回退订单查询 | finance-summary 16 PASS |
| 32 | `app/Repository/PdoIssueRepository.php` | sweepSla 选择后问题可能已关闭，apply 仍会落升级 | UPDATE 增加 state='open' EXISTS 条件，rowCount 后才写事件 | issue-operations 26 PASS |
| 33 | `app/Repository/PdoStoreProductDirectoryRepository.php` | 商品 upsert/批量导入/上下架未失效搜索缓存，目录可能继续显示旧状态 | 写成功后失效 search 缓存 | batch16-store-products 73 PASS |
| 34 | `app/Repository/PdoEnterpriseDirectoryRepository.php` | 企业分面 4 次查询（行业/地区/类型/规模） | 合并为 1 次 UNION ALL，PHP 侧每组截断 12 条 | batch16-enterprise-directory 75 PASS |
| 35 | `app/Repository/PdoStoreProductDirectoryRepository.php` | 店铺商品分面 3 次查询（品类/品牌/店铺） | 合并为 1 次 UNION ALL，PHP 侧每组截断 12 条 | batch16-store-products 73 PASS |
| 36 | `app/Repository/PdoFinanceRepository.php` | 卖家订单+结算合并查询后，无订单但有结算的卖家 KPI 归零 | 无订单时单独取结算汇总，保留历史结算 | finance-summary 17 PASS |
| 37 | `app/Repository/PdoIssueRepository.php` | `sla=at_risk` 先 LIMIT 再 PHP 过滤，排在后面的临期问题会漏掉 | at_risk 下推到 SQL 时间窗口，过滤在 LIMIT 前生效 | issue-operations 27 PASS |
| 38 | `app/Repository/PdoIssueRepository.php` | `completeness` 也是先 LIMIT 再 PHP 过滤，缺失/不完整问题可能被截断 | completeness 下推到 SQL 子查询（无表时保持缺失语义） | issue-5w2h 11 PASS |
| 39 | `app/Repository/PdoFileRepository.php` | 重复关联对象时更新已有行，`lastInsertId()` 为 0，调用方误判关联失败 | 插入 id 为 0 时回查关联行 id | file-management 82 PASS |
| 40 | `app/Repository/PdoFileRepository.php` | `linkObject` 接受任意 object_url，javascript:/data: 可写入关联地址 | 只允许站内绝对路径或 http(s)，危险协议抛错 | file-management 83 PASS |
| 41 | `app/Repository/PdoFileRepository.php` | 下载审计、文件计数、分享计数分 3 次写，无事务，失败会半写 | 包进事务，失败整体回滚 | file-management 84 PASS |
| 42 | `app/Repository/PdoFileRepository.php` | 关联行未变化时 rowCount=0，`lastInsertId()` 可能是旧值，返回错误 link id | 关联写入后统一回查实际 id，失败显式抛错 | file-management 84 PASS |
| 43 | `app/Repository/PdoSearchFallbackRepository.php` | `latestHealth` 时间损坏时 age_seconds=0，监控误判为刚刚探活 | 严格校验时间，损坏时 age_seconds=null | batch17-search-degradation 108 PASS |
| 44 | `app/Repository/PdoRfqQuoteRepository.php` | RFQ 汇总 RFQ 状态 + 报价统计分 2 次查询 | UNION ALL 合并为 1 次查询 | rfq 相关 85/133 PASS |
| 45 | `app/Repository/PdoIssueRepository.php` | `resumeSla` 无条件结算，并发恢复会重复累计暂停时长/重复事件 | 事务 + `paused_at IS NOT NULL` 条件更新，rowCount 才结算 | issue-operations 28 PASS |
| 46 | `app/Repository/PdoIssueRepository.php` | `transition` 只按 id 更新，并发流转会覆盖状态并重复事件 | WHERE 加 from 状态/state 条件，rowCount 才写事件；事务按外层复用 | issue 相关 28/11 PASS |
| 47 | `app/Repository/PdoRfqQuoteRepository.php` | RFQ/报价状态更新只按编号，并发流转会覆盖并可能重复计数 | 目标状态变化时 WHERE 加 from 状态，冲突抛错；同状态保留幂等 | rfq 133/7 PASS |
| 48 | `app/Repository/PdoCanonicalMaterialRepository.php` | 并发创建同料号时唯一键异常直接冒泡为 PDOException | 唯一键冲突映射为“料号已存在”业务异常 | canonical-materials 7 PASS |
| 49 | `app/Repository/PdoIssueRepository.php` | 创建问题先提交事务再写 watcher/事件；并发同幂等键直接 PDOException | watcher/事件并入创建事务；唯一键冲突回查幂等键返回既有问题 | issue-operations 29 PASS |
| 50 | `app/Repository/PdoRfqQuoteRepository.php` | RFQ 主表与需求行分批插入无事务；报价唯一键冲突只回查编号，不回查 dedupe_key | RFQ+行事务化；报价冲突回查编号或 dedupe_key | rfq 133/7 PASS |
| 51 | `app/Repository/PdoIssueRepository.php` | 强制关闭事件在事务外先写；assign 无条件 begin 事务，嵌套调用会失败 | 强制事件移入事务成功后写；assign 按外层事务复用 | issue 29/11 PASS |
| 52 | `app/Repository/PdoIssueRepository.php` | `addNote` 无条件 begin 事务；附件插入/事件/更新时间不在同一事务 | addNote 复用外层事务；附件写入/事件/更新时间事务化 | issue 29/11 PASS |
| 53 | `app/Repository/PdoCommentRepository.php` | 评论新增无条件 begin 事务，嵌套调用失败；幂等命中会误 commit 外层事务 | 按外层事务复用，只有自持事务才 commit/rollback | comment 17/14 PASS |
| 54 | `app/Repository/PdoCommentRepository.php` | 点赞先插 like 行再更新计数，无事务，更新失败会留下无计数点赞 | 插入+计数同一事务；唯一键冲突按幂等返回 | comment 17/14 PASS |
| 55 | `app/Repository/PdoReviewRepository.php` | 审核只按 id 更新，并发覆盖；更新失败仍写 audit_log | WHERE 加 from 状态，成功后才写审计/失效缓存 | review 9/9 PASS |
| 56 | `app/Repository/PdoIssueRepository.php` | `rebuildDailyMetrics` 批量写无事务，失败返回 0 但留下部分指标 | 重建设为原子事务，失败整体回滚 | issue-operations 29 PASS |
| 57 | `app/Repository/PdoSearchFallbackRepository.php` | `summary` 强依赖 health 表，health 未迁移时整个快照统计 500 | health 缺失时回退只统计快照，health=0 | batch17-search-degradation 108 PASS |
| 58 | `app/Repository/PdoFileRepository.php` | 并发上传同一 sha 时“查重→插入”存在窗口，可能产生重复文件与重复配额 | INSERT ... WHERE NOT EXISTS 原子插入；未插入则回读既有文件 | file 84/125 PASS |
| 59 | `app/Repository/PdoFileRepository.php` | 并发编辑同一基线时版本唯一键冲突直接冒泡为 PDOException | 唯一键冲突映射为“版本冲突”业务异常并回滚 | file-management 85 PASS |
| 60 | `app/Repository/PdoIssueRepository.php` | SLA 扫描逐条升级/事件无整体事务，中途失败部分升级；返回值含未落库候选 | apply 模式整体事务化，仅成功升级项进入返回列表 | issue 29/11 PASS |
| 61 | `app/Data/EnterpriseSearchIndexer.php` | `normalizeTimestamp` 接受 tomorrow/now 等相对时间，重复导出时间戳漂移 | 索引时间必须含绝对日期，相对表达式拒绝 | enterprise-search-indexer 48 PASS |
| 62 | `app/Repository/PdoFileRepository.php` | material/listing 关联 ID 可为 `123abc`，MySQL 与数字主键比较时可能隐式截断 | 关联 material/listing 时要求 object_id 为纯数字 | file-management 86 PASS |
| 63 | `app/Repository/PdoSearchIndexRepository.php` | SQLite 下 LIKE 通配符未跨驱动转义；并发 upsert 唯一键冲突直接抛错 | 统一 `ESCAPE '!'`；唯一键冲突回读更新保持幂等 | search-index-persistence 16 PASS |
| 64 | `app/Repository/PdoSearchIndexRepository.php` | `suggest` 与 `facets` 仍用反斜杠转义，SQLite 下 `_`/`%` 放大结果 | 两处统一 `ESCAPE '!'` 转义 | search-index-persistence 18 PASS |
| 65 | `app/Repository/PdoCanonicalMaterialRepository.php` | 物料列表 q 直接拼 `%q%`，`%`/`_` 被当通配符放大结果 | 统一 `ESCAPE '!'` 转义通配符 | canonical-materials 8 PASS |
| 66 | `app/Repository/PdoIssueRepository.php` | 问题列表与相似问题搜索 LIKE 未转义，`%`/`_` 放大结果 | 两处统一 `ESCAPE '!'` 转义 | issue-operations 30 PASS |
| 67 | `app/Repository/PdoEnterpriseDirectoryRepository.php` `PdoStoreProductDirectoryRepository.php` | 企业名录/店铺商品关键词 LIKE 未转义 | 统一 `ESCAPE '!'` 转义 | 企业 76 / 店铺 74 PASS |
| 68 | `app/Repository/PdoAfterSalesCaseRepository.php` `PdoContractRepository.php` | 售后单/合同关键词仍用反斜杠转义，SQLite 下放大结果 | 统一 `ESCAPE '!'` 转义 | 售后 113 / 合同 128 PASS |
| 69 | `app/Repository/PdoRfqQuoteRepository.php` `PdoCreditAccountRepository.php` | RFQ/信用账户关键词仍用反斜杠转义，SQLite 下放大结果 | 统一 `ESCAPE '!'` 转义 | RFQ 134 / 信用 71 PASS |
| 70 | `app/Data/SearchQueryParser.php` 及搜索/旧件仓储 | LIKE 模式用反斜杠转义，SQLite 不识别；SQL 也未声明 ESCAPE | 模式改为 `!` 转义，搜索/旧件全部 LIKE 加 `ESCAPE '!'` | parser 15 / search 27 / legacy 13 PASS |
| 71 | 物料主数据/企业物料/企业公开名录仓储 | 关键词 LIKE 未转义通配符 | 统一 `ESCAPE '!'` 转义 | 物料 8 / 企业物料 14 / 企业 18 PASS |
| 72 | 多仓余额/订单生命周期/结算计划仓储 | 关键词仍用反斜杠转义，SQLite 下放大结果 | 统一 `ESCAPE '!'` 转义 | 多仓 64 / 订单 84 / 结算 63 PASS |
| 73 | 采购要求/发布流水线/风控事件仓储 | 最后 3 处关键词 LIKE 仍未转义 | 统一 `ESCAPE '!'` 转义 | 采购 125 / 发布 115 / 风控 113 PASS |
| 74 | `app/Repository/PdoIssueRepository.php` | `watch`/`todo` 吞掉所有异常，非唯一键故障被静默忽略 | 仅忽略重复键，其它异常写 warning 日志 | issue-operations 30 PASS |
| 75 | `app/Repository/PdoCanonicalMaterialRepository.php` | draft listing 先插入，审核队列失败被忽略，商品 pending 但不进审核 | listing + listing_review 同事务；审计失败仅记 warning | canonical-materials 8 PASS |
| 76 | `app/Repository/PdoSalesOrderRepository.php` | 下单预留写入 stock_balance 失败被吞，订单成功但库存预留不一致 | 表存在时失败即回滚订单；表缺失才跳过 | sales-order-persistence 13 PASS |
| 77 | `app/Domain/OrderSettlementActionService.php` | 支付后库存核销/服务费失败被静默吞掉，无补偿线索 | 失败写 warning 日志留痕，不误回滚已支付资金 | order-lifecycle 12 PASS |
| 78 | `app/Domain/CommissionSettlementService.php` | 结算幂等命中时返回 commission/service_fee=0，与真实结算不一致 | 回读既有 settlement 的佣金/服务费/净额返回 | order-fulfillment 6 PASS |
| 79 | `app/Data/OrderLifecycleService.php` | 订单已完成后再结算直接抛错，无幂等返回 | 先按订单查既有 settlement_line，命中返回真实结算值 + duplicate | order-lifecycle 13 PASS |
| 80 | `app/Domain/InvoiceActionService.php` | 作废/红冲 UPDATE 不校验影响行数，并发重复操作可静默成功/重复红冲 | UPDATE 带原状态与 red_amount 条件，rowCount=0 抛状态已变化 | invoice-action 5 PASS |
| 81 | `app/Repository/PdoReviewRepository.php` | 同一点评可重复提交多条 pending 申诉 | 已有 pending 申诉时返回既有 id，保持幂等 | review-moderation 10 PASS |
| 82 | `app/Repository/PdoSalesOrderRepository.php` | 订单号唯一键冲突直接冒泡 PDOException | 唯一键冲突映射为“订单号已存在”业务异常 | sales-order-persistence 14 PASS |
| 83 | `app/Repository/PdoFileRepository.php` | 公开规格书/对象文件/反查关联异常被静默吞掉，页面只显示空 | 失败写 warning 日志，保留空结果降级 | file-management 86 PASS |
| 84 | `app/Repository/PdoSalesOrderRepository.php` | MySQL 同状态更新 rowCount=0 被误判为“订单不存在” | rowCount=0 时回查订单，存在即视为幂等成功 | sales-order-persistence 14 PASS |
| 85 | `app/Repository/PdoTradeRiskRepository.php` | 风控规则同状态启停时 MySQL rowCount=0 被误判“规则不存在” | rowCount=0 时回查规则，存在即幂等成功 | batch22-risk-control 114 PASS |
| 86 | 企业名录/店铺商品 `setStatus` | MySQL 同状态更新 rowCount=0 返回 false，后台重复点击报失败 | rowCount=0 时回查并比对目标状态，存在即幂等成功 | 企业 77 / 店铺 75 PASS |
| 87 | 企业名录/店铺商品分面 | UNION 各分组无 LIMIT，PHP 再截断，分面值多时传输/内存偏大 | 每个派生分面内 LIMIT 12 后再 UNION | 企业 77 / 店铺 75 PASS |
| 88 | `app/Repository/PdoSearchEventRepository.php` | 搜索埋点汇总分 2 次查询（事件分组 + 独立词数） | UNION ALL 合并为 1 次查询 | batch17-search-analytics 95 PASS |
| 89 | `app/Repository/PdoEnterpriseMaterialRepository.php` | 企业物料汇总请求统计与采购额分 2 次查询 | 采购额改为聚合子查询，合并为 1 次 | enterprise-material-flow 14 PASS |
| 90 | `app/Repository/PdoBuyerCrmRepository.php` `PdoSupplierRepository.php` | 买家 CRM/供应商汇总各 4 次 COUNT/SUM 查询 | 改为 1 次多子查询聚合 | buyer-crm 8 / supplier-qualification 32 PASS |
| 91 | `app/Repository/PdoPriceComparisonRepository.php` | 比价汇总把全部比价行拉回 PHP 逐行累加 | 改为 SQL GROUP BY 聚合后只处理少量分组 | batch18-price-comparison 69 PASS |
| 92 | `app/Repository/PdoMaterialMasterRepository.php` | 物料主数据汇总 4 次 COUNT 查询 | 改为 1 次多子查询聚合 | material-master 8 PASS |
| 93 | `app/Repository/PdoReleasePipelineRepository.php` | 发布流水线汇总状态计数与 canary 数分 2 次查询 | canary 改为聚合子查询，合并为 1 次 | batch45-release-pipeline 115 PASS |
| 94 | `app/Repository/PdoRollbackDrillRepository.php` | 回滚演练汇总状态计数与检查点统计分 2 次查询 | UNION ALL 合并为 1 次（最新演练仍单独查询） | batch45-rollback-drill 121 PASS |
| 95 | `app/Repository/PdoBuyerCrmRepository.php` | saveCustomer 先查后插，并发首次创建撞唯一键直接抛 PDOException | 唯一键冲突回读并更新，保持保存语义幂等 | buyer-crm 8 PASS |
| 96 | `app/Repository/PdoSupplierRepository.php` | saveSupplier 同样先查后插，并发首次创建撞唯一键冒泡；supplier-master 测试表缺 org_id/store_id | 唯一键冲突回读并更新；测试表补列，恢复 supplier-master | supplier-master 8 / qualification 32 PASS |
| 97 | `bin/release-check.php` | 离线测试继承 DB_USER/DB_PASS 等 live 环境，SQLite 测试误切 MySQL，17 个测试显示 Internal Server Error | 离线检查前清除 DB_* 环境，live 检查后再恢复；拆分 offline/live 两段执行 | verify 1142；原 500 测试恢复：batch17 95/108/60、batch45 115/121、batch18 125/134 等 |
| 98 | `tests/listing-repo.php` `tests/throttle.php` `bin/release-check.php` | listing-repo 测试表缺 store 及 listing 新列；throttle 测试仍调用旧 LoginThrottle API；db-optimization 为 live 测试却放在离线段 | 补表结构、按当前 API 重写 throttle 7 条、db-optimization 移入 liveChecks | release 全量无 Internal Server Error：listing 14、throttle 7、db_optimization 24 PASS |
| 99 | `app/Repository/PdoLeadRepository.php` | updateStage 对不存在线索静默成功 | rowCount=0 时回查，不存在抛“线索不存在” | lead-model 9 PASS |
| 100 | `app/Repository/PdoBuyerCrmRepository.php` `PdoSupplierRepository.php` | 联系人/商机可挂到不存在客户；资质可挂到不存在供应商 | 写入前校验父记录存在，缺失抛业务异常 | buyer-crm 9 / supplier-master 9 PASS |
| 101 | `app/Repository/PdoLeadRepository.php` | createLead 可绑定不存在客户 | customerId 非空时校验客户存在 | lead-model 10 PASS |
| 102 | `app/Repository/PdoTaskRepository.php` | update 在 MySQL 同秒同值更新 rowCount=0 时误报“任务不存在” | rowCount=0 时回查任务，存在即视为无变化 | project-task-board 51 / task-management 13 PASS |
| 103 | `app/Repository/PdoTaskRepository.php` | addDependency 把任意 Throwable 都映射成“依赖已存在”，掩盖连接/表结构错误 | 仅 SQLSTATE 23000 映射；其他异常继续上抛；新增重复依赖回归 | task-management 14 PASS |
| 104 | `app/Repository/PdoIssueRepository.php` | saveView 异常消息拼接底层 SQL 原文返回给调用方，泄露数据库细节 | 统一抛“保存视图失败”，原始异常写 warning 日志 | issue-operations 30 PASS |
| 105 | `app/Repository/SagaCoordinator.php` | saga 失败异常拼接步骤异常原文，可能泄露 SQL；仅落库未留日志 | 对外统一“saga 失败并已补偿”，原始异常写 warning 日志并保留在 saga_step.error | saga 9 PASS |
| 106 | `app/Router.php` | 在线编辑读取失败、搜索缓存操作失败把异常原文直接回显 | 统一为业务提示，原始异常写 warning 日志 | file-management-e2e 125 PASS |
| 107 | `app/Infra/UserError.php` `app/Router.php` | 大量路由 catch 直接回显 `$e->getMessage()`，PDO 异常会泄露 SQL/路径 | 新增 UserError：PDO 异常生产环境回退业务提示并记日志，业务异常原样保留；Router 75 处接入 | file-management-e2e 125 / issue-center-ui 53 / material-datasheet 72 PASS |
| 108 | `app/Repository/MaterialDatasheetRepository.php` | 物料/listing/品牌查询异常静默返回 null/空串，规格书页面只显示空 | 保留降级，同时写 warning 日志 | material-datasheet 72 PASS |
| 109 | `MaterialRepository::all` `PdoListingRepository` `views/pages/home.php` | 首页调用 all() 拉取全部真实 listing 并逐条渲染，商品多时响应体线性膨胀 | all(int $limit=0) 支持上限；首页只取 12 条推荐，Demo 同步切片 | listing-repo 14 / catalog-source 6 / ui-system 46 / a11y 92 PASS |
| 110 | `app/Repository/PdoBuyerCrmRepository.php` `views/pages/customers.php` | 商机管道一次拉全表并全部渲染，商机多时页面线性膨胀 | opportunities 默认 LIMIT 200（上限500），页面标注“最近” | buyer-crm 9 / ui-system 46 PASS |
| 111 | `app/Repository/PdoSupplierRepository.php` `views/pages/suppliers.php` | 供应商页全量拉取，且每个供应商再查资质/质量/交付/价格统计，N+1 放大 | suppliers 默认 LIMIT 100（上限500），页面标注“最近” | supplier-master 9 / supplier-qualification 32 PASS |
| 112 | 供应商资质/评分卡批量查询 | 供应商列表每个 4 次统计查询，最坏 1+4N | 新增 qualificationsBatch / qualityStatsBatch / deliveryStatsBatch / priceStatsBatch，页面固定 6 次查询 | supplier-scorecard-repo 7 / supplier-master 10 / ui-system 46 PASS |
| 113 | `views/pages/files.php` | 文件页 summary 已含 active/trashed 字节，仍额外调用 usedBytes 重复统计 | 配额已用空间直接取 summary 两字段之和，少 1 次查询 | file-management-e2e 125 / ui-system 46 PASS |
| 114 | 11 个 views 页面/组件 | 页面 catch 直接把 `$e->getMessage()` 渲染到错误提示，PDO 异常会泄露 SQL/路径 | 统一改为 UserError::message，PDO 异常回退“数据读取失败”并记日志 | ui-system 46 / finance-trace 7 / quality-page 8 PASS |
| 115 | `app/Repository/PdoBuyerCrmRepository.php` `views/pages/customers.php` | 客户档案/下拉一次拉全表，客户增长后页面与下拉线性膨胀 | customers 默认 LIMIT 500（上限1000），页面标注“最近” | buyer-crm 9 / ui-system 46 PASS |
| 116 | `app/Repository/PdoServiceTicketRepository.php` | setStatus 对不存在工单静默成功 | rowCount=0 时回查，不存在抛“工单不存在” | service-ticket 14 PASS |
| 117 | `app/Repository/PdoStoreRepository.php` `PdoEnterpriseRepository.php` | 店铺同状态更新 MySQL 返回 false；企业状态更新对不存在企业静默成功 | 店铺 rowCount=0 回查同状态幂等；企业不存在抛异常 | storefront 9 / enterprise-scale 19 PASS |
| 118 | `app/Repository/PdoShardRegistryRepository.php` | 分片同状态更新 MySQL 返回 false；不存在分片静默 false | rowCount=0 回查状态：同状态幂等，不存在抛异常 | batch6-shard 13 PASS |
| 119 | `app/Repository/PdoQualityInspectionRepository.php` | AQL/供应商/规格书更新同值 MySQL 返回 false，页面误报失败 | rowCount=0 时回查记录：存在即幂等 true，不存在 false | quality-inspection-persist 10 PASS |
| 120 | `app/Repository/PdoCommissionRuleRepository.php` | disable 重复停用返回 false，后台重复点击报失败 | rowCount=0 时回查：已 disabled 即幂等 true | commission 12 PASS |
| 121 | `app/Repository/PdoTaskRepository.php` | hasPath 每访问一个依赖节点都重新 prepare 同一 SQL | prepare 移到循环外复用 | task-management 14 / project-task-board 51 PASS |
| 122 | `app/Repository/PdoIssueRepository.php` | transition/tracking/ensureTraceSeed 已加载 issue，再调 w5h2 重复 find | 抽出 w5h2For(id, issue)，三条路径复用已加载行；批量 seed 每个少 1 次查询 | issue-5w2h 11 / issue-trace 21 / issue-operations 30 PASS |
| 123 | `app/Repository/PdoIssueRepository.php` | 批量 ensureTraceSeeds 逐条 find/exists/查 5W2H/insert，最多 500×(4+) 查询 | 批量预加载 issue 与 5W2H 行，复用 seedTraceFor；仅插入/事件按条执行 | issue-trace 22 / issue-center-ui 53 PASS |
| 124 | `app/Repository/PdoEnterprise360Repository.php` | 角色查询与成员计数分 2 次；上次直接 UNION 又因测试库无成员表回退 | 先探测成员表：存在时角色+成员 UNION 合并，缺失时只查角色；角色顺序用子查询保留 | enterprise-360 30 PASS |
| 125 | `app/Repository/PdoMerchantKycRepository.php` | 后台 KYC 列表全量拉取并渲染，认证记录增长后页面膨胀 | all() 增加默认 LIMIT 500（上限1000） | merchant-kyc 9 PASS |

## 队列（按审计风险/体量排序，逐批推进）

1. `app/Repository/PdoIssueRepository.php`（1,398 行，11 high）
2. `app/Data/RfqEngine.php`（3,049 行，最长函数 493 行）
3. `app/Data/EntityInteractionService.php`（9 high）
4. `app/Repository/PdoSearchEventRepository.php`
5. `app/Data/EnterpriseSearchIndexer.php`
6. `app/Domain/RollbackDrillService.php`
7. `app/Repository/PdoFileRepository.php`
8. `app/Router.php`（4,959 行；先做只读拆分评估，避免大爆炸重构）
9. 其余 538 个生产 PHP 文件

## 每文件验收

```text
1. php -l
2. 相关 tests
3. verify.php
4. release-check.php
5. git commit
```

## 约束

- 不执行数据库删除；
- 不做无测试的大重构；
- 保持现有路由/接口/权限行为；
- 每个优化必须说明“改了什么、为什么、如何验证”。
