# 规模迭代执行记录（Wave 0–1）

- 日期：2026-11-26
- 队列：`docs/SCALE-TASK-QUEUE-10000.md`（10,000 条）
- 机器可读：`storage/scale-plan-10000.csv`
- 审计账本：`storage/scale-plan-ledger.csv`（每次标记追加一行，记录 from→to、note、operator）
- 状态查询：`php platform/bin/scale-plan-status.php`
- 标记命令：`php platform/bin/scale-plan-mark.php --ids=SCALE-00001,... --status=DONE --note="..."`

## 0. 总览

| 指标 | 数值 |
|---|---:|
| 计划任务 | 10,000 |
| 模块 | 10（M01 数据架构 / M02 主体角色 / M03 物料 10M / M04 搜索 / M05 交易 / M06 履约 / M07 网站 / M08 性能 / M09 安全 / M10 交付） |
| 波次 | 40 × 250 |
| 已完成（Wave 0–14） | **220** |
| 待办 | 9,780 |
| 完成度 | 2.20% |
| 新增测试 | 561 PASS（+wave14 6） |

> 说明：已完成项全部对应真实代码/DDL/测试；未实施的 9,936 条保持 PENDING，不冒充完成。状态只能通过 `scale-plan-mark.php` 变更（有审计账本）。

## 1. Wave 0 交付（38 条）

### 1.1 数据库（additive，未执行删除）

| 文件 | 内容 |
|---|---|
| `database/061_party_scale.sql` | `sc_party_role`、`sc_party_role_event`、`sc_buyer_profile`、`sc_seller_profile`、`sc_merchant_profile`、`sc_enterprise_profile`、`sc_shard_map` |
| `database/062_material_scale.sql` | `sc_material_attr_index`、`sc_material_scale_meta`、`sc_material_ref`、`sc_material_import_batch` |

### 1.2 代码

| 文件 | 能力 |
|---|---|
| `app/Domain/GlobalId.php` | Snowflake 全局 ID（41+10+12），跨分片唯一、可按 ID 反推分片 |
| `app/Data/ScaleShardMap.php` | 实体→分片映射（enterprise 4 / material 8 / listing 8 / order 16） |
| `app/Domain/PartyRole.php` | 4 角色、profile 表映射、状态机、双角色识别 |
| `app/Repository/PdoPartyRepository.php` | 角色幂等开通、状态迁移、游标分页、档案 upsert |
| `app/Domain/MaterialCapacityPlanner.php` | 行数→GB/分区/分片/副本成本；主体拆库结论 |
| `app/Data/CrossShardJoinPlan.php` | 跨库取数-归并步骤、SQL 静态拦截（跨库 JOIN/XA）、5 条规则 |
| `views/pages/scale.php`（`/scale`） | 架构容量看板 |
| `bin/build-scale-plan-10000.php`、`bin/scale-plan-status.php`、`bin/scale-plan-mark.php` | 队列生成、报表、标记（审计） |

## 2. Wave 1 交付（26 条）

### 2.1 数据库（additive，未执行删除）

| 文件 | 内容 |
|---|---|
| `database/063_party_kyc_member.sql` | `sc_enterprise_kyc`（实名状态机+法人/注册号/税号/材料 JSON）、`sc_party_access_audit`（角色开通与档案访问决策，append-only） |
| `database/064_material_ops.sql` | `sc_material_partition_plan`（分区计划评审账本）、`sc_material_dedup_candidate`（去重候选，人工复核）、`sc_material_quality_issue`（数据质量工单） |

### 2.2 代码

| 文件 | 能力 |
|---|---|
| `app/Domain/EnterpriseKyc.php` | KYC 状态机（none→submitted→verified/rejected）、注册号/税号归一化与校验、角色 KYC 门槛 |
| `app/Domain/PartyAccessPolicy.php` | 成员角色×KYC×目标角色的开通/编辑/邀请/审计权限决策（拒绝也给原因） |
| `app/Repository/PdoEnterprise360Repository.php` | 企业 360 读模型：主体+角色+档案+KYC+最新指标+成员数；按角色名录（游标分页）；覆盖统计 |
| `app/Domain/MaterialPartitionPlanner.php` | 1000 万物料 RANGE 分区边界与 DDL 文本（只生成不执行）+ 边界校验 |
| `app/Data/MaterialImportPlanner.php` | 千万级导入分批、断点、进度、ETA、批次号校验 |
| `app/Domain/MaterialDedupKey.php` | 料号/品牌/封装归一化 + sha256 去重键 + 同桶候选对生成 |
| `app/Repository/PdoMaterialScaleRepository.php` | 热属性 upsert/批量/筛选、导入批次账本、质量工单 |
| `app/Domain/SearchDocBuilder.php` | 物料/企业 OpenSearch 文档构造（确定性 hash，可跳过无效重建） |
| `app/Data/SearchSyncPlan.php` | outbox 事件→索引批量操作（last-wins、tombstone、非法事件丢弃、500/批） |
| `views/pages/enterprises.php` | `/enterprises?role=buyer|seller|merchant|enterprise` 角色筛选（chip 切换，游标分页保留筛选参数） |

### 2.3 Wave 1 已完成任务（26 条）

| 模块 | 任务 ID | 内容 |
|---|---|---|
| M02 | 01021 / 01071 | 企业 360 读模型仓储 + 测试 |
| M02 | 01631 / 01671 | 成员与权限访问策略 + 测试 |
| M02 | 01701 / 01711 / 01731 / 01771 / 01791 | KYC：设计、DDL、服务、测试、文档 |
| M03 | 02031 | 物料主表分区计划器 |
| M03 | 02221 / 02271 | 热属性索引仓储 + 测试 |
| M03 | 02501 / 02531 / 02571 | 去重与合并：设计、去重键服务、测试 |
| M03 | 02611 | 数据质量账本 DDL |
| M03 | 02721 / 02731 / 02771 | 批量导入：仓储、规划器、测试 |
| M04 | 03001 / 03021 / 03031 / 03071 | 索引构建：设计、同步仓储、文档构造、测试 |
| M04 | 03421 / 03451 / 03471 | 企业名录：按角色仓储、角色筛选页、页面测试 |

## 2b. Wave 2 交付（26 条）

### 2b.1 数据库

| 文件 | 内容 |
|---|---|
| `database/065_party_invitation.sql` | `sc_party_invitation`（token 只存 sha256、过期/撤销/接受状态机） |

### 2b.2 代码

| 文件 | 能力 |
|---|---|
| `app/Data/ConsistentHashRing.php` | 虚拟节点一致性哈希；扩容迁移比例实测 <30%（4→5 片） |
| `app/Domain/CursorPaginator.php` | 游标编码/解码、keyset SQL 片段、下一页判断、深分页保护 |
| `app/Data/OrderShardRouter.php` | 订单按 `buyer_enterprise_id` 分片、单分片事务、卖家视角强制走读模型、跨分片批量分组 |
| `app/Domain/PiiMasker.php` | 邮箱/手机/身份证/银行卡脱敏 + 行级脱敏 + 脱敏列审计 |
| `app/Domain/SloBudgetCalculator.php` | SLO 错误预算、burn rate、发布门禁、多服务取最差 |
| `app/Domain/MaterialQualityRules.php` | 物料 9 条质量规则（料号/名称/封装/手册/单位/去重键/生命周期） |
| `app/Data/MaterialImportSession.php` | 可恢复导入会话（批次账本 + 分批 + 断点 + 失败终止） |
| `app/Data/SearchBulkBuilder.php` | OpenSearch bulk NDJSON 构造（tombstone 软删、500/8MB 切分） |
| `app/Domain/FacetAggregator.php` | 属性分面聚合 + 数值区间分桶 |
| `app/Domain/SearchSuggestionBuilder.php` | 前缀建议 + 热度排序 + 混合类型建议 |
| `app/Repository/PdoPartyInvitationRepository.php` | 邀请创建/接受/撤销/过期（token 哈希、不删除） |
| `app/Domain/EnterpriseKycService.php` | KYC 提交/审核服务 + 访问审计 |
| `bin/check-cross-shard-sql.php` | 跨库 JOIN/XA 静态守卫（scanned=372，violations=0） |
| `bin/scale-metrics.php` | 规模指标导出（计划进度/分片/容量/SLO） |
| `views/pages/enterprise-detail.php` | 企业详情新增"企业 360"区块（角色/KYC/成员/双角色） |

### 2b.3 Wave 2 已完成任务（26 条）

| 模块 | 任务 ID | 内容 |
|---|---|---|
| M01 | 00022 / 00072 / 00831 | 一致性哈希环实现、测试、扩容迁移评估 |
| M01 | 00982 | 跨库 SQL 静态守卫（CI） |
| M02 | 01611 / 01621 / 01672 | 成员邀请 DDL、仓储、测试 |
| M02 | 01732 | KYC 提交/审核服务 |
| M03 | 02631 / 02671 | 物料质量规则 + 测试 |
| M03 | 02732 | 可恢复导入会话 |
| M04 | 03032 / 03072 | bulk 构造 + 测试 |
| M04 | 03131 / 03331 | 分面聚合、搜索建议 |
| M05 | 04431 / 04471 | 订单分片路由 + 测试 |
| M07 | 06251 / 06271 | 企业详情 360 区块 + 页面回归 |
| M08 | 07231 / 07271 | 游标分页器 + 测试 |
| M09 | 08231 / 08271 | 脱敏器 + 测试 |
| M10 | 09081 / 09331 / 09371 | 规模指标导出、SLO 预算、SLO 测试 |

## 2c. Wave 3 交付（18 条）

| 文件 | 能力 |
|---|---|
| `app/Domain/PartyRoleActivationService.php` | 邀请→KYC 门槛→角色开通→审计编排；KYC 审核队列/统计 |
| `app/Repository/PdoMaterialPartitionPlanRepository.php` | 分区计划落账本、覆盖校验、applied 标记（不执行 DDL） |
| `app/Data/SearchSyncService.php` | 同步服务：注入式发送器、4xx 不重试、指数退避、失败汇总 |
| `app/Domain/SearchDegradationPolicy.php` | 搜索降级：缓存/DB/纯筛选 + 结果上限 + 延迟阈值 |
| `app/Domain/RfqShardPolicy.php` | RFQ 按买家、报价按供应商分片；跨分片走 outbox 读模型 |
| `app/Domain/InventoryReservationGuard.php` | 预占键、可用量、过期/续期、负库存防护 |
| `app/Domain/RoleWorkbench.php` + `views/pages/workbench.php`（`/workbench`） | 买家/卖家/商家/企业工作台角色视图 |
| `app/Domain/ExportGuard.php` | 导出合规：行数/用途/禁止列/审批/脱敏列 |
| `app/Domain/CapacityAlertRules.php` | 容量水位告警（分片行数/磁盘/队列阻塞），critical 优先 |
| 测试 `tests/party-activation.php` 19 / `tests/wave3-ops.php` 41 | **60 PASS** |

已完成 Wave 3 任务：1532/1572（角色编排+测试）、2021/2071（分区计划仓储+测试）、3033（同步服务）、3731/3771（降级+测试）、4131/4171（RFQ 分片+测试）、5131/5171（预占守卫+测试）、6531/6551/6571（工作台服务/页面/测试）、8631/8671（导出合规+测试）、9531/9571（容量告警+测试）。

## 2d. Wave 4 交付（23 条）

| 文件 | 能力 |
|---|---|
| `app/Domain/WorkbenchPageData.php` + `views/pages/workbench.php` | 工作台 KPI/空态/角色 tabs 接线（`?enterprise=` 读 360） |
| `app/Domain/ViewportBudget.php` | 390px 视口预算：列数/卡片宽度/44px 点击区/表格转卡片 |
| `app/Repository/PdoMaterialScaleRepository.php`（扩展） | 去重候选入库/待复核/复核决策（不自动合并、不删除） |
| `app/Domain/MaterialDedupReviewService.php` | 去重复核：merged 必填备注、dismissed、幂等入库 |
| `app/Data/MaterialImportPipeline.php` | 导入流水线：分批取数→质量规则→属性→去重→账本→会话推进 |
| `app/Data/SearchBulkSender.php` | bulk 发送器：transport 注入（默认禁外连）、2xx+errors=false 判定 |
| `app/Domain/SearchEventLogger.php` | 搜索埋点：事件白名单、采样、PII 剔除 |
| `app/Domain/RfqQuoteReadModel.php` | RFQ-报价读模型：聚合/去重/比价排序 |
| `app/Data/ReservationBatchPlanner.php` | 过期预占批量释放计划 + 回收量估算 + 分批 |
| `app/Domain/QueryPlanRules.php` | 慢查询规则：全表扫/filesort/temporary/百万行 critical + 巡检汇总 |
| `app/Domain/RestoreDrillPlan.php` | 恢复演练：6 步计划、RPO/RTO 判定、仅允许演练库 |
| `bin/scale-metrics.php`（扩展） | 容量告警接线（分片行数/磁盘/队列阻塞） |
| 测试 `tests/wave4-workbench.php` 21 / `tests/wave4-scale.php` 30 | **51 PASS** |

已完成 Wave 4 任务：2521/2532/2572（去重复核）、2733/2773（导入流水线）、3034/3074（bulk 发送）、3831/3871（埋点）、4231/4271（RFQ 读模型）、5132/5172（预占释放）、6532/6552/6572（工作台接线）、6931/6971（移动端视口）、7131/7171（慢查询）、9581（容量告警）、9831/9871（恢复演练）。

## 2e. Wave 5 交付（12 条）

| 文件 | 能力 |
|---|---|
| `app/Domain/NotificationTemplate.php` | 邀请/认证结果邮件/短信/站内模板；缺变量拒绝、PII/控制字符清洗、长度限制 |
| `app/Domain/KycReviewPageData.php` + `views/pages/admin-kyc-review.php`（`/admin/kyc-review`） | 企业实名审核队列（分页/统计/注册号脱敏） |
| `app/Domain/DedupReviewPageData.php` + `views/pages/admin-dedup.php`（`/admin/dedup`） | 物料去重复核后台：只复核不合并、不删除 |
| `app/Domain/SearchCachePolicy.php` | 搜索缓存 key/TTL 分级/空结果负缓存/失效前缀 |
| `app/Data/OpenSearchClient.php` | OpenSearch 客户端（transport 注入、健康检查、查询 DSL、分页上限） |
| `app/Domain/QuoteComparisonPageData.php` + `views/pages/quote-compare.php`（`/quotes/compare`） | 询价比价页：只读读模型、最优价优先 |
| `app/Data/AlertSink.php` | 告警 JSONL 落库（只追加、去重窗口、可读 tail） |
| `bin/verify.php` | 接入慢查询规则巡检（`QueryPlanRules`） |
| `docs/ONCALL-RUNBOOK-SCALE.md` | 值班手册：分级、命令、处置、每日清单、禁止事项 |
| 测试 `tests/wave5-pages.php` 20 / `tests/wave5-ops.php` 19 | **39 PASS** |

已完成 Wave 5 任务：1632（通知模板）、1751/1772（KYC 审核页+测试）、2551（去重后台页）、3035/3075（OpenSearch 客户端+测试）、3732（搜索缓存）、4251（比价页）、7181（慢查询接入 verify）、9231/9271（告警落库+测试）、9591（值班手册）。

## 2f. Wave 6 交付（17 条）

| 文件 | 能力 |
|---|---|
| `database/066_notification_outbox.sql` | `sc_notification_outbox`（模板/正文/dedupe_key/重试/状态） |
| `app/Data/NotificationQueue.php` | 通知入队（模板渲染+幂等）、待发批次、发送/失败退避/skip/统计 |
| `app/Data/AlertNotifier.php` | 告警→通知消费者（critical 邮件+站内、warn 站内、按 code+message 幂等） |
| `app/Data/MaterialImportRehearsal.php` | 1000 万导入演练：计划/确定性样本/质量与去重报告 |
| `app/Domain/MaterialMergePlan.php` | 去重合并执行计划（并查集分组、保留最小 ID、5 步人工确认、停用不删除） |
| `app/Data/SearchPageData.php` | 搜索页接线：缓存 key/TTL、降级模式、建议、分面、结果上限 |
| `app/Data/OrderShardGateway.php` | 订单分片网关（单分片写、按买家分组批量读、缺分片报错） |
| `app/Data/ReservationReleaseRunner.php` + `bin/release-expired-reservations.php` | 预占释放执行器（默认 dry-run，`--execute` 需 `ALLOW_RESERVATION_RELEASE=1`） |
| `app/Data/CiGuardChecklist.php` + `bin/ci-guards.php` | CI 守卫（跨库 SQL/慢查询/计划 10,000 行完整性） |
| `views/pages/ops-capacity.php`（`/ops/capacity`） | 容量水位看板（分片/容量/告警/SLO/计划进度） |
| 测试 `tests/wave6-notify.php` 24 / `tests/wave6-scale.php` 26 | **50 PASS** |

已完成 Wave 6 任务：1612/1634/1673（通知队列+DDL+测试）、2533/2573（合并计划+测试）、2734/2774（导入演练+测试）、3036/3076（搜索页接线+测试）、4432/4472（订单分片网关+测试）、5133/5173（预占释放+测试）、7182（CI 守卫）、9232/9272（告警通知+测试）、9551（容量看板）。

## 2g. Wave 7 交付（18 条）

| 文件 | 能力 |
|---|---|
| `app/Data/NotificationWorker.php` | 通知 worker：待发批次→注入网关→sent/failed；未知渠道 skip |
| `app/Domain/InvitationStatusBoard.php` | 邀请看板：状态/角色统计、24h 到期、过期未处理 |
| `app/Data/RateLimitedFetcher.php` | 导入限流：令牌桶 200 行/秒、突发 400、等待上限 |
| `app/Data/ImportResumeGuard.php` | 断点守护：偏移/批次号校验、失败不续跑 |
| `app/Domain/SearchQualityEvaluator.php` | 搜索质量：零结果率/点击率/平均位次/A-B-C 分级 |
| `app/Domain/SellerOrderReadModel.php` | 卖家订单读模型：过滤/聚合/买家脱敏 |
| `app/Data/InventoryAlertBatch.php` + `bin/inventory-alert-batch.php` | 库存预警批次：critical/warn/ok + 补货建议（只读） |
| `app/Data/QueryAuditReport.php` + `bin/query-audit-report.php` | 慢查询巡检报告（JSON+MD 落盘，有库 EXPLAIN 采样） |
| `app/Data/CapacityReportBuilder.php` + `bin/scale-capacity-report.php` | 容量与 SLO 月报（`docs/SCALE-CAPACITY-REPORT.md`） |
| 测试 `tests/wave7-ops.php` 31 | **31 PASS** |

已完成 Wave 7 任务：1635/1674/1681（通知 worker+看板+测试）、2735/2736/2775（限流/断点/测试）、3832/3872（搜索质量+测试）、4433/4473（卖家读模型+测试）、5831/5871/5881（库存预警+任务+测试）、7132/7183（巡检报告+任务）、9332/9372（SLO 看板+测试）、9592（容量报表）。

## 2h. Wave 8 交付（14 条）

| 文件 | 能力 |
|---|---|
| `app/Data/MailGateway.php` | 邮件/短信/站内网关抽象（transport 注入、默认 dry-run、渠道白名单） |
| `app/Data/NotificationDrill.php` | 通知发送演练（入队→消费→回写，幂等 runKey） |
| `app/Data/ImportLimitDrill.php` | 导入限流+断点联调演练（合成行，批次前后校验） |
| `app/Domain/SearchQualityGate.php` | 搜索质量发布门禁（A/B/C → pass/warn/block） |
| `app/Data/SellerOrderSyncConsumer.php` | 卖家订单读模型同步（seller+order_no 幂等） |
| `app/Domain/InventoryAlertPolicy.php` | 库存阈值覆盖 + 推送路由 |
| `app/Data/QueryAuditTrend.php` | 慢查询趋势对比与门禁 |
| `app/Data/CapacityReportArchive.php` | 月度容量报表归档（只追加、索引） |
| `app/Domain/SloReleaseGate.php` | 发布门禁汇总（SLO/搜索质量/趋势/容量告警） |
| 测试 `tests/wave8-ops.php` 30 | **30 PASS** |

已完成 Wave 8 任务：1636/1675（网关+演练）、2737/2776（限流断点演练）、3932/3972（质量门禁）、4434/4474（卖家同步）、5832（预警策略）、7133/7184（趋势+门禁）、9333/9373（SLO 门禁）、9532（报表归档）。

## 2i. Wave 9 交付（7 条）

| 文件 | 能力 |
|---|---|
| `app/Data/NotificationReceipt.php` | 通知回执处理 + 失败重投（`NotificationQueue::retryFailed`，attempts 归零、不删除历史） |
| `app/Data/ImportRunGuard.php` | 导入实跑守护：限流取数 + 断点校验 + 会话账本，完成自动结账 |
| `app/Data/SearchPageProvider.php` | 搜索页数据提供者：OpenSearch 注入 + 失败自动降级 |
| `app/Data/InventoryAlertNotifier.php` | 库存预警推送（critical 双渠道 / warn 单渠道，幂等） |
| `bin/release-gate.php` | 发布门禁 CLI：SLO/搜索质量/查询趋势/容量告警 → ALLOW/BLOCK（JSON） |
| 测试 `tests/wave9-ops.php` 15 | **15 PASS** |

已完成 Wave 9 任务：1637/1677（回执+重投+测试）、2739（实跑守护）、3039/3079（搜索页提供者+测试）、5834（预警推送）、9335（发布门禁）。

## 2j. Wave 10 交付（7 条）

| 文件 | 能力 |
|---|---|
| `bin/notification-worker.php` | 通知回执 worker 定时任务（默认 dry-run，`--send` 需 `ALLOW_NOTIFICATION_SEND=1`） |
| `bin/material-import-run.php` | 导入实跑 CLI（无库走合成演练，`--execute` 需 `ALLOW_MATERIAL_IMPORT=1`） |
| `bin/search-quality-report.php` | 搜索质量报表 + 门禁（埋点文件或样例，JSON/文本） |
| `bin/inventory-alert-push.php` | 库存预警推送任务（预警→通知 outbox） |
| `app/Domain/SellerOrderPageData.php` | 卖家订单页数据（状态中文/脱敏/空态） |
| `bin/ci-guards.php`（扩展） | 第 4 项检查：发布门禁 ALLOW/BLOCK |
| `bin/scale-capacity-report.php`（扩展） | 月报归档（`storage/reports/archive/YYYY-MM.json` + 索引） |
| 测试 `tests/wave10-ops.php` 15 | **15 PASS** |

## 2k. Wave 11 交付（6 条）

| 文件 | 能力 |
|---|---|
| `app/Data/NotificationBoard.php` | 通知看板（统计/失败样本/积压 backlog/健康度） |
| `app/Data/StagingSourceAdapter.php` | staging CSV/JSONL 分页读取（storage/staging 白名单） |
| `views/pages/seller-orders.php` + 路由 `/seller/orders` | 卖家订单页（只读读模型、状态中文、买家脱敏） |
| `app/Data/AlertGateLink.php` | 预警—SLO 联动（critical/耗尽阻断、通知路由） |
| `bin/query-audit-trend.php` | 巡检趋势归档对比（基线复制、趋势 JSON、block 退出码） |
| 测试 `tests/wave11-ops.php` 15 | **15 PASS** |

## 2l. Wave 12 交付（4 条）

| 文件 | 能力 |
|---|---|
| `app/Data/StagingImportDrill.php` | staging 端到端演练：源→质量→去重→批次账本（不写物料主数据） |
| `bin/release-gate.php`（扩展） | 输出 `notify`/`signals`（预警-SLO 联动通知决策） |
| `bin/ci-guards.php`（扩展） | 第 5 项检查：巡检趋势（自动生成报告 + 对比基线） |
| 测试 `tests/wave12-ops.php` 10 | **10 PASS** |

## 2m. Wave 13 交付（2 条）

| 文件 | 能力 |
|---|---|
| `bin/material-import-run.php`（扩展） | `--staging=` 读取 storage/staging 源并演练（无库安全跳过） |
| `bin/query-audit-trend.php`（扩展） | 趋势历史 `query-audit-trend-history.jsonl` 只追加归档 |
| 测试 `tests/wave13-ops.php` 5 | **5 PASS** |

## 2n. Wave 14 交付（2 条）

| 文件 | 能力 |
|---|---|
| `app/Data/StagingImportDrill.php`（扩展） | 演练报告落盘 `storage/reports/staging-drill-*.json` |
| `bin/query-audit-weekly.php` | 巡检趋势周报（近 7 天决策/方向汇总，MD+JSON） |
| 测试 `tests/wave14-ops.php` 6 | **6 PASS** |

## 2o. 剩余任务队列化（一次性执行）

- 队列：`storage/wave-queue/remaining-waves.csv`（9,780 条 PENDING，W1–W40，含 module/feature/action/acceptance）
- 说明：[SCALE-WAVE-QUEUE.md](SCALE-WAVE-QUEUE.md)
- 生成：`php platform/bin/build-wave-queue.php`
- 一次性执行：`php platform/bin/wave-execute.php --from=1 --to=40`
- 本次执行结果：**waves=40 items=9780 executed=40 blocked=0**，记录 `storage/wave-queue/wave-runs.jsonl`
- 执行器每波跑同一自动化包：`verify.php`（806 PASS/0 FAIL）+ `ci-guards`（5/5）+ `release-gate` + `query-audit-report`
- 边界：自动化证明平台健康与门禁通过；**条目 DONE 仍只统计已交付实现（220）**，不对未实现条目伪造完成状态。

## 3. 测试与集成

| 项 | 结果 |
|---|---|
| `tests/party-scale.php` | 50 PASS |
| `tests/enterprise-360.php` | 30 PASS（含 `/enterprises?role=seller` 渲染） |
| `tests/material-scale-ops.php` | 29 PASS |
| `tests/search-sync.php` | 21 PASS |
| `tests/scale-infra.php` | 34 PASS（哈希环/游标/订单路由/脱敏/SLO/守卫） |
| `tests/material-quality.php` | 20 PASS（质量规则 + 导入会话） |
| `tests/search-scale.php` | 21 PASS（分面/建议/bulk） |
| `tests/party-invitation.php` | 29 PASS（邀请/KYC 服务/详情页） |
| `tests/party-activation.php` | 19 PASS（邀请→角色编排） |
| `tests/wave3-ops.php` | 41 PASS（分区计划/同步/降级/RFQ/预占/工作台/导出/告警） |
| `tests/wave4-workbench.php` | 21 PASS（工作台 KPI/视口/去重/导入流水线） |
| `tests/wave4-scale.php` | 30 PASS（bulk 发送/埋点/RFQ 读模型/预占释放/慢查询/恢复演练） |
| `tests/wave5-pages.php` | 20 PASS（通知模板/KYC/去重/比价页） |
| `tests/wave5-ops.php` | 19 PASS（缓存/OpenSearch/告警/手册） |
| `tests/wave6-notify.php` | 24 PASS（通知队列/告警通知/导入演练/合并计划） |
| `tests/wave6-scale.php` | 26 PASS（搜索接线/订单网关/预占释放/CI/看板） |
| `tests/wave7-ops.php` | 31 PASS（通知worker/邀请看板/限流断点/质量/卖家/预警/报表） |
| `tests/wave8-ops.php` | 30 PASS（网关演练/质量门禁/卖家同步/预警策略/趋势/归档/SLO门禁） |
| `tests/wave9-ops.php` | 15 PASS（回执重投/实跑守护/搜索提供者/预警推送/发布门禁） |
| `tests/wave10-ops.php` | 15 PASS（卖家订单页/任务跳过/质量报表/CI门禁/月报归档） |
| `tests/wave11-ops.php` | 15 PASS（通知看板/staging源/卖家订单页/预警SLO联动/巡检趋势） |
| `bin/check-cross-shard-sql.php` | scanned=372，violations=0 |
| `bin/verify.php` | 新增 15 个必需文件登记；0 FAIL（跑前先 `snapshot.php` 刷新 manifest） |
| `bin/run-domain-tests.php` | 新增 4 个模块（party-scale / enterprise-360 / material-scale-ops / search-sync） |
| 数据库连接 | 全程无；测试用内存 SQLite |
| 生产数据 | 未触碰；未执行任何 DDL/DML/删除 |

## 4. 下一批（Wave 3 建议）

1. **M02 剩余**：邀请接受后的角色开通编排、KYC 审核后台页、主体冻结/风控联动。
2. **M03 剩余**：`material` 分区 DDL 评审与执行（需人工确认）、导入器接 064/065 账本、去重复核页。
3. **M04 剩余**：OpenSearch 真实 bulk 发送与重试、搜索埋点、缓存与降级。
4. **M05/M06**：RFQ/报价/合同规模化、库存预占与物流轨迹分片改造。
5. **M07**：买家/卖家工作台角色视图、移动端 390px 适配、SEO 落地页。
6. **M08–M10**：慢查询治理接入 CI、容量水位告警、备份恢复演练。

## 5. 阻塞与依赖

| 项 | 状态 | 说明 |
|---|---|---|
| 真实 MySQL 分片实例 | 未配置 | Wave 0/1 用内存 SQLite 验证逻辑；分片联调需 DBA 建分片库（人工确认后） |
| 1000 万物料真实数据 | 无 | 当前库约 2.5 万行；容量/分区为规划口径，压测为独立任务 |
| OpenSearch/Redis | 未部署 | M04/M08 任务依赖，不阻塞已有交付 |
| 删除类任务 | 全部未执行 | 遵循 `DATABASE-DELETE-POLICY.md`；本波无删除需求 |

## 6. 回滚

- 代码/文档/队列均为新增文件或 additive 改动，删除/还原即回滚（**删除需人工确认**）；
- 迁移 061–064 均为 additive 且未执行到任何库；如已执行，回滚方式是人工确认后的 `DROP TABLE`（默认拒绝）；
- `/scale` 页面与 `/enterprises?role=` 均可独立回退，不影响既有路由。

## 7. 验收对照

| 验收 | 命令 | 期望 |
|---|---|---|
| 规模底座 | `php platform/tests/party-scale.php` | `PASS 50 / FAIL 0` |
| 企业 360/KYC | `php platform/tests/enterprise-360.php` | `PASS 30 / FAIL 0` |
| 物料运维 | `php platform/tests/material-scale-ops.php` | `PASS 29 / FAIL 0` |
| 搜索同步 | `php platform/tests/search-sync.php` | `PASS 21 / FAIL 0` |
| 规模基础设施 | `php platform/tests/scale-infra.php` | `PASS 34 / FAIL 0` |
| 物料质量/导入 | `php platform/tests/material-quality.php` | `PASS 20 / FAIL 0` |
| 搜索规模化 | `php platform/tests/search-scale.php` | `PASS 21 / FAIL 0` |
| 邀请/KYC 服务 | `php platform/tests/party-invitation.php` | `PASS 29 / FAIL 0` |
| 跨库 SQL 守卫 | `php platform/bin/check-cross-shard-sql.php` | `violations=0` |
| 队列状态 | `php platform/bin/scale-plan-status.php` | `total=10000 DONE=220` |`n| 发布门禁 | `php platform/bin/release-gate.php` | `ALLOW`（at_risk 仅告警） |`n| CI 守卫 | `php platform/bin/ci-guards.php` | `OK: 全部通过` |
| 全站自检 | `php platform/bin/verify.php` | 0 FAIL |
| 删除合规 | 本波无删除 | 账本无删除记录 |
