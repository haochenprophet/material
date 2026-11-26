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
| 已完成（Wave 0–4） | **131** |
| 待办 | 9,869 |
| 完成度 | 1.31% |
| 新增测试 | 345 PASS（130 + 104 + 60 + 51） |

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
| 队列状态 | `php platform/bin/scale-plan-status.php` | `total=10000 DONE=131` |
| 全站自检 | `php platform/bin/verify.php` | 0 FAIL |
| 删除合规 | 本波无删除 | 账本无删除记录 |
