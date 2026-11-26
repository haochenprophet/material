# 数据集合规模化方案：10 万买家 / 10 万卖家 / 10 万商家 / 10 万企业 / 1000 万物料

- 版本：v1.0（2026-11-26）
- 目标：回答"这些数据能否各自独立建表、独立建库，以及独立后如何互相关联"，并给出可执行的代码/页面/队列落地。
- 落地物：`database/061_party_scale.sql`、`database/062_material_scale.sql`、`app/Domain/GlobalId.php`、`app/Data/ScaleShardMap.php`、`app/Domain/PartyRole.php`、`app/Repository/PdoPartyRepository.php`、`app/Domain/MaterialCapacityPlanner.php`、`app/Data/CrossShardJoinPlan.php`、`tests/party-scale.php`（50 PASS）、`views/pages/scale.php`（`/scale`）、10,000 条队列 `SCALE-TASK-QUEUE-10000.md`。

---

## 1. 直接回答：哪些能独立建表、哪些能独立建库

| 数据集合 | 独立建表 | 独立建库 | 理由 |
|---|---|---|---|
| 买家 10 万 | ✅ `sc_buyer_profile` | ❌ 与主体同库 | 买家常同时是卖家；独立库会让"同一企业多角色"的唯一性、事务、名录聚合全部跨库 |
| 卖家 10 万 | ✅ `sc_seller_profile` | ❌ 与主体同库 | 同上；供货目录/报价以 `enterprise_id` 归属主体 |
| 商家 10 万 | ✅ `sc_merchant_profile` | ❌（店铺交易域可后续独立） | 店铺名/佣金/结算周期是主体角色属性；交易流水量级到了才独立"商家交易库" |
| 企业主体 10 万 | ✅ `sc_enterprise` + 角色/档案表族 | ⚠️ 逻辑 1 库、物理按 `enterprise_id` 分 4 片 | 100k 主体单表即可（0.41 GB/3 副本）；分片是 100 万级后的容量动作 |
| 物料 1000 万 | ✅ `material` + 属性索引 + 冷热元数据 | ✅ **必须独立**：物料库 8 片 | 10M 主数据 + 80M 属性索引 + 3000 万 listing，写入/DDL/搜索节奏与主体域完全不同 |

一句话：**"表"按数据域独立，"库"按分片键与访问模式拆；不要按业务名词把买家/卖家/商家/企业各建一个库。**

### 1.1 为什么不能拆成 4 个库

1. **同一主体多角色**：`买+卖`、`商+卖`、`企业+买` 是常态；拆 4 库后 `enterprise_id` 唯一性、角色开通事务、企业 360 视图都要跨库。
2. **100k 级体量根本不需要**：每个 10 万集合 3 副本仅约 0.41 GB；4 个库带来的备份、DDL、监控、连接池、账号权限成本是纯负担。
3. **名录/搜索是横切需求**：企业名录要同时展示买家/卖家/商家标签，跨库 JOIN 不可行，只能上读模型，白白多一层。
4. **迁移成本**：`sc_enterprise` 已是现有主体表（100k 规划），角色拆库等于把已跑通的路径推翻。

### 1.2 物理架构（推荐）

```text
                    ┌───────────────────────────────┐
                    │  OpenSearch（企业/物料/店铺检索）│
                    └───────────────▲───────────────┘
                                    │ 索引同步（outbox 事件）
   ┌────────────────────────────────┴──────────────────────────────┐
   │                   应用层（无状态 PHP 集群，SSR + API）           │
   │   ScaleShardMap 路由 · CrossShardJoinPlan 归并 · GlobalId 生成   │
   └──────┬──────────────────────┬──────────────────────┬───────────┘
          │ party 域              │ material 域           │ order 域
   ┌──────▼───────┐       ┌──────▼────────┐      ┌──────▼────────┐
   │ party shard0 │       │ mat shard0    │      │ ord shard0    │
   │ ……shard3     │       │ ……shard7      │      │ ……shard15     │
   │ 4 库 × 10 万主体│     │ 8 库 × 125 万物料│    │ 16 库 × 312 万订单│
   └──────────────┘       └───────────────┘      └───────────────┘
          │                        │                       │
          └──────── outbox / idempotent inbox / saga ──────┘
                                    │
                            OLAP 数仓（企业360/BI）
```

- **party 域（4 片）**：`sc_enterprise`、`sc_party_role`、4 张 profile、成员/权限、KYC。分片键 `enterprise_id`。
- **material 域（8 片）**：`material`、`material_attr`、`sc_material_attr_index`、`listing`、`supplier_offer`。分片键 `material_id`。
- **order 域（16 片，后置）**：`sales_order`、`payment`、`settlement`。分片键 `buyer_enterprise_id`（保证买家侧事务本地化）。
- **不做跨库外键**；`sc_material_ref` 是跨库引用账本（只记 ID 与分片号）。

---

## 2. 表设计（已落地 DDL）

### 2.1 主体与角色（`061_party_scale.sql`）

| 表 | 作用 | 关键约束 |
|---|---|---|
| `sc_enterprise`（已有） | 主体主数据 | `code` 唯一；公开字段与私有字段分离 |
| `sc_party_role` | 主体角色（enterprise/buyer/seller/merchant） | `UNIQUE(enterprise_id, role)`；状态机 pending→active→suspended→closed |
| `sc_party_role_event` | 角色变更审计 | `(enterprise_id, id)` 游标；只追加不改写 |
| `sc_buyer_profile` / `sc_seller_profile` / `sc_merchant_profile` / `sc_enterprise_profile` | 角色差异字段 | 1:1 `UNIQUE(enterprise_id)`；字段白名单写入 |
| `sc_shard_map` | 分片注册表 | `UNIQUE(entity_type, shard_no)`；`hash_min/max` 支持一致性哈希扩容 |

设计要点：
- 角色用 **枚举 + 档案表**，不是每个角色一张宽表（避免 200+ 列）；
- 状态迁移由 `PartyRole::TRANSITIONS` 约束（`closed` 终态，不允许复活）；
- 删除策略：不提供级联删除，关闭走 `status=closed`（符合 `DATABASE-DELETE-POLICY.md`）。

### 2.2 物料规模化（`062_material_scale.sql`）

| 表 | 作用 | 说明 |
|---|---|---|
| `material`（已有，1000 万行） | 主数据 | 按 `material_id` RANGE 分区（5 × 200 万）；属性进 JSON |
| `sc_material_attr_index` | 热属性倒排（80M 行） | 只放可筛选 ~30 个属性；`(attr_code, value_num)` + `(attr_code, value_text)` 支撑聚合 |
| `sc_material_scale_meta` | 冷热分层 | `hot_score/last_access_at/archive_status/detail_shard`；90 天无访问转 cold |
| `sc_material_ref` | 跨库引用账本 | `(ref_type, ref_id, material_id)` 唯一；**无外键**，由应用层校验 |
| `sc_material_import_batch` | 1000 万导入批次账本 | 总/成功/失败行数、报告路径、可回放 |

---

## 3. 独立之后如何互相关联（核心协议）

### 3.1 全局 ID：`GlobalId`

```text
41bit 毫秒 | 10bit 分片 | 12bit 序列 → 19 位十进制，存 BIGINT UNSIGNED
```

- 各分片不再用 `AUTO_INCREMENT` 作为跨域业务主键；
- `GlobalId::shardOf($id, $n)` 直接由 ID 推出分片，路由零查表；
- 保留遗留 `legacy_id`（如 `material.legacy_id = 旧 idmateriel`）做对账。

### 3.2 引用规则：只存 ID，不建跨库外键

| 场景 | 做法 |
|---|---|
| 订单引用物料 | `sales_order_line.material_id`（BIGINT，无 FK）；展示时按 `material_id` 路由取详情 |
| 物料引用企业（供货商） | `supplier_offer.enterprise_id`（无 FK） |
| 档案引用主体 | 同分片内允许 FK（`sc_buyer_profile.enterprise_id → sc_enterprise.id`） |
| 跨域一致性 | outbox（035）+ 幂等消费（036）+ saga（037），禁止 XA |
| 读侧关联 | CQRS 读模型：OpenSearch 索引 / 数仓宽表；不跨库 JOIN |

规则固化在 `CrossShardJoinPlan::rules()`（5 条）与 `inspectSql()`（CI 可扫 SQL）。

### 3.3 跨库查询的三种标准形态

1. **详情页**：主键 → 分片 → 单库查询（1 次索引命中）。
2. **列表/搜索**：OpenSearch 返回 ID 列表 → 按分片批量 `IN` 取详情 → 内存归并（`plan()` 给出分批步骤，默认 500/批）。
3. **报表/企业 360**：数仓 ETL 汇总，不实时跨库。

### 3.4 一致性边界

| 边界 | 保证 |
|---|---|
| 同分片单库 | 本地事务（ACID） |
| 跨分片 | 最终一致：outbox 事件 + 幂等消费；业务侧用状态机兜底 |
| 搜索引擎 | 秒级/分钟级最终一致；写后读用 Redis/主库回源 |
| 迁移 | 双写 + 回放 + 校验（行数/校验和/抽样），不原地改分片键 |

---

## 4. 容量核算（规划口径，`MaterialCapacityPlanner` 实测输出）

| 集合 | 行数 | 模式 | 数据 | 索引 | 3 副本 | 分区 | 规划分片 |
|---|---:|---|---:|---:|---:|---:|---:|
| 买家 | 100,000 | single_table | 0.06 GB | 0.08 GB | 0.41 GB | 1 | 1 |
| 卖家 | 100,000 | single_table | 0.06 GB | 0.08 GB | 0.41 GB | 1 | 1 |
| 商家 | 100,000 | single_table | 0.06 GB | 0.08 GB | 0.41 GB | 1 | 1 |
| 企业主体 | 100,000 | single_table | 0.06 GB | 0.08 GB | 0.41 GB | 1 | 1 |
| 物料 | 10,000,000 | partitioned | 11.18 GB | 10.06 GB | 63.70 GB | 5 | 8 |
| listing 供货 | 30,000,000 | sharded | 19.56 GB | 15.65 GB | 105.61 GB | 15 | 8 |
| 物料属性索引 | 80,000,000 | sharded | 8.94 GB | 4.47 GB | 40.23 GB | 40 | 8 |
| 订单 | 50,000,000 | sharded | 41.91 GB | 29.34 GB | 213.74 GB | 25 | 16 |

- 主体 40 万（4 类互斥的最坏情况）：`partyDecision` 结论 **same_database_multi_role**，2 分片、3 副本 2.21 GB。
- 容量阈值：≤800 万行单表；≤2000 万行分区；>2000 万行分片；>3000 万行必须异步写 + 只读副本 + 游标分页。
- **当前库只有约 2.5 万行**：1000 万级分片是演进能力，不是现在就要拆。

### 4.1 演进路线

| 阶段 | 触发条件 | 动作 |
|---|---|---|
| S0（当前） | <10 万行 | 单库单表 + 索引；角色/物料表族就位 |
| S1 | 主体 10 万、物料 100 万 | 单库 + 分区（物料按类目/ID）；读副本；搜索独立索引 |
| S2 | 物料 1000 万、listing 3000 万 | material 独立库 8 片；party 4 片；OpenSearch 全量 |
| S3 | 订单 5000 万 | order 16 片；异步写；数仓实时化；冷热归档 |

扩容手段：一致性哈希（`sc_shard_map.hash_min/max`）+ 双写迁移 + 校验回放；**禁止**原地改分片键。

---

## 5. 反模式与外部数据经验

- 外部 dump 中 `stock.sql` 用 **3,617 张"每股一表"** 存行情（`sh600000`、`sz300741`…），导致 `information_schema`/备份/DDL 成本爆炸且无法跨标的查询。本方案用 **`(symbol_id, trade_date)` 单表分区** 替代（详见 `DB-AGENT-EXTERNAL.md`）。
- 外部 dump 的 5W1H 信封（`who/what/when/where/why/how`）与 `url` 注册表模式已提炼为平台上下文能力，不直接搬表。
- 分片后**再也不允许**"按业务名词建库/建表"的惯性（如 `buyer_db`、`seller_db`）。

---

## 6. 代码与验收

### 6.1 已交付

| 能力 | 代码 | 验证 |
|---|---|---|
| 全局 ID | `app/Domain/GlobalId.php` | 2000 个唯一、分片可解析、19 位 BIGINT |
| 分片路由 | `app/Data/ScaleShardMap.php` | 1 万键 4 片各 2500、1000 万物料 8 片各 125 万 |
| 角色模型 | `app/Domain/PartyRole.php` | 4 角色、状态机、双角色识别 |
| 角色仓储 | `app/Repository/PdoPartyRepository.php` | 幂等开通、状态迁移、游标分页、档案 upsert |
| 容量模型 | `app/Domain/MaterialCapacityPlanner.php` | 10M 物料分区、30M 分片、40 万主体单表 |
| 跨库规则 | `app/Data/CrossShardJoinPlan.php` | 跨库 JOIN/XA 静态拦截 |
| 页面 | `views/pages/scale.php`（`/scale`） | 20.8 KB、关键数字齐全 |
| 测试 | `tests/party-scale.php` | **50 PASS / 0 FAIL** |

### 6.1b Wave 1 追加交付（企业 360 / KYC / 物料运维 / 搜索同步）

| 能力 | 代码 | 验证 |
|---|---|---|
| 企业 360 读模型 | `app/Repository/PdoEnterprise360Repository.php` | 主体+角色+档案+KYC+指标+成员数；按角色名录 |
| KYC 状态机 | `app/Domain/EnterpriseKyc.php` + `database/063_party_kyc_member.sql` | 注册号/税号校验、角色 KYC 门槛 |
| 成员访问策略 | `app/Domain/PartyAccessPolicy.php` | owner/admin 才能开通角色；buyer/seller 只能改自己档案 |
| 物料分区计划 | `app/Domain/MaterialPartitionPlanner.php` | 1000 万行 → 5 区，DDL 只生成不执行 |
| 千万级导入规划 | `app/Data/MaterialImportPlanner.php` | 2000 批、进度、ETA、断点 |
| 去重键 | `app/Domain/MaterialDedupKey.php` | 归一化 + sha256 + 同桶候选对（不自动合并） |
| 物料运维仓储 | `app/Repository/PdoMaterialScaleRepository.php` + `database/064_material_ops.sql` | 属性索引、导入账本、质量工单 |
| 搜索文档/同步 | `app/Domain/SearchDocBuilder.php`、`app/Data/SearchSyncPlan.php` | 确定 hash、last-wins、tombstone、500/批 |
| 名录角色筛选 | `views/pages/enterprises.php`（`?role=`） | chip 切换 + 游标分页保留筛选 |
| 测试 | `tests/enterprise-360.php` 30 / `material-scale-ops.php` 29 / `search-sync.php` 21 | **合计 130 PASS** |

### 6.1c Wave 2 追加交付（基础设施 / 搜索规模化 / 运维工具）

| 能力 | 代码 | 验证 |
|---|---|---|
| 一致性哈希扩容 | `app/Data/ConsistentHashRing.php` | 4→5 片迁移 <30% |
| 游标分页 | `app/Domain/CursorPaginator.php` | keyset 片段、游标编解码、深分页保护 |
| 订单分片路由 | `app/Data/OrderShardRouter.php` | 买家分片本地事务；卖家强制读模型 |
| 敏感数据脱敏 | `app/Domain/PiiMasker.php` | 邮箱/手机/证件/银行卡 + 行级 |
| SLO 预算 | `app/Domain/SloBudgetCalculator.php` | burn rate + 发布门禁 |
| 物料质量规则 | `app/Domain/MaterialQualityRules.php` | 9 条规则 + 批量汇总 |
| 可恢复导入 | `app/Data/MaterialImportSession.php`（接 064 导入账本） | 断点/进度/失败终止 |
| 搜索 bulk/分面/建议 | `app/Data/SearchBulkBuilder.php`、`app/Domain/FacetAggregator.php`、`app/Domain/SearchSuggestionBuilder.php` | NDJSON、区间分桶、前缀建议 |
| 成员邀请 | `app/Repository/PdoPartyInvitationRepository.php`、`database/065_party_invitation.sql` | token 哈希、过期/撤销/接受 |
| KYC 服务 | `app/Domain/EnterpriseKycService.php` | 提交/审核 + 访问审计 |
| 跨库 SQL 守卫 | `bin/check-cross-shard-sql.php` | scanned=372，violations=0 |
| 规模指标 | `bin/scale-metrics.php` | 计划/分片/容量/SLO 输出 |
| 企业详情 360 | `views/pages/enterprise-detail.php` | 角色/KYC/成员/双角色区块 |
| 测试 | `tests/scale-infra.php` 34 / `material-quality.php` 20 / `search-scale.php` 21 / `party-invitation.php` 29 | **合计 234 PASS** |

### 6.1d Wave 3 追加交付（编排 / 分区账本 / 同步与降级 / 预占 / 工作台 / 合规 / 告警）

| 能力 | 代码 | 验证 |
|---|---|---|
| 邀请→角色开通编排 | `app/Domain/PartyRoleActivationService.php` | KYC 门槛 + 访问策略 + 审计；KYC 审核队列 |
| 分区计划账本 | `app/Repository/PdoMaterialPartitionPlanRepository.php` | 计划落库/覆盖校验/applied 标记（不执行 DDL） |
| 搜索同步与降级 | `app/Data/SearchSyncService.php`、`app/Domain/SearchDegradationPolicy.php` | 重试/退避/4xx 不重试；缓存/DB/纯筛选降级 |
| RFQ 分片 | `app/Domain/RfqShardPolicy.php` | 需求按买家、报价按供应商；跨分片 outbox 读模型 |
| 库存预占 | `app/Domain/InventoryReservationGuard.php` | 预占键/可用量/过期续期/负库存防护 |
| 角色工作台 | `app/Domain/RoleWorkbench.php` + `/workbench` | 4 角色 × 5 模块，角色切换 |
| 导出合规 | `app/Domain/ExportGuard.php` | 行数/用途/禁止列/审批/脱敏 |
| 容量告警 | `app/Domain/CapacityAlertRules.php` | 分片行数/磁盘/队列阻塞，critical 优先 |
| 测试 | `tests/party-activation.php` 19 / `wave3-ops.php` 41 | **合计 294 PASS** |

### 6.1e Wave 4 追加交付（工作台接线 / 移动端 / 导入去重 / 搜索实发与埋点 / 交易履约 / 慢查询 / 恢复演练）

| 能力 | 代码 | 验证 |
|---|---|---|
| 工作台接线 | `app/Domain/WorkbenchPageData.php` + `/workbench?enterprise=` | KPI/空态/角色 tabs |
| 移动端视口 | `app/Domain/ViewportBudget.php` | 390px 2 列、44px 点击区、表格转卡片 |
| 去重复核 | `app/Domain/MaterialDedupReviewService.php` | 候选幂等、merged 必填备注、不删除 |
| 导入流水线 | `app/Data/MaterialImportPipeline.php` | 取数→质量→属性→去重→账本 |
| 搜索实发/埋点 | `app/Data/SearchBulkSender.php`、`app/Domain/SearchEventLogger.php` | transport 注入、PII 剔除、采样 |
| RFQ 比价读模型 | `app/Domain/RfqQuoteReadModel.php` | 聚合/去重/排序 |
| 预占批量释放 | `app/Data/ReservationBatchPlanner.php` | 过期释放、回收量、500/批 |
| 慢查询治理 | `app/Domain/QueryPlanRules.php` | full_scan/filesort/rows_critical + 巡检汇总 |
| 恢复演练 | `app/Domain/RestoreDrillPlan.php` | 6 步、RPO/RTO、仅演练库 |
| 容量告警接线 | `bin/scale-metrics.php` + `CapacityAlertRules` | healthy/告警输出 |
| 测试 | `tests/wave4-workbench.php` 21 / `wave4-scale.php` 30 | **合计 345 PASS** |

### 6.2 验收标准

1. `php platform/bin/verify.php` 通过（含 `/scale` 路由烟测）；
2. 规模域测试合计 434 PASS（130+104+60+51+39+50）；
3. `php platform/bin/scale-plan-status.php` 输出 `DONE ≥ 160 / PENDING ≤ 9840`；`php platform/bin/ci-guards.php` 通过；
4. 迁移 `061`–`064` 为纯 additive，可在 `mats_platform_rebuild_*` 空库重建；
5. 未触碰生产库、未执行任何删除。

### 6.3 风险与对策

| 风险 | 对策 |
|---|---|
| 分片键选择错误 | 上线前用 `ScaleShardMap` 做分布校验；`enterprise_id`/`material_id` 不变更 |
| 跨库查询退化为 N+1 | 强制 `plan()` 分批 + 只读副本 + 搜索兜底；SQL 审计拦截跨库 JOIN |
| 角色扩展成宽表 | profile 表按角色独立，字段白名单写入 |
| 1000 万导入失败 | `sc_material_import_batch` 记账 + 分批 + 幂等 upsert |
| 删除误操作 | 状态机关闭代替删除；删除走人工确认策略 |

---

## 7. 与 10,000 条计划的关系

- 队列：`docs/SCALE-TASK-QUEUE-10000.md`（10 模块 × 10 功能 × 10 动作 × 10 批次 = 10,000）
- 机器可读：`storage/scale-plan-10000.csv`
- 状态工具：`php platform/bin/scale-plan-status.php`、`php platform/bin/scale-plan-mark.php`
- 已完成 160 条（Wave 0–6）：主体/物料/搜索/交易/工作台/基础设施/通知/CI，详见 `SCALE-10000-EXECUTION-LOG.md` 2a–2f；
- 执行记录：`docs/SCALE-10000-EXECUTION-LOG.md`。
