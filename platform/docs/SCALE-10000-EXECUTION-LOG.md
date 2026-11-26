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
| 已完成（Wave 0 + Wave 1） | **64** |
| 待办 | 9,936 |
| 完成度 | 0.64% |
| 新增测试 | 130 PASS（party-scale 50 / enterprise-360 30 / material-scale-ops 29 / search-sync 21） |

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

## 3. 测试与集成

| 项 | 结果 |
|---|---|
| `tests/party-scale.php` | 50 PASS |
| `tests/enterprise-360.php` | 30 PASS（含 `/enterprises?role=seller` 渲染） |
| `tests/material-scale-ops.php` | 29 PASS |
| `tests/search-sync.php` | 21 PASS |
| `bin/verify.php` | 新增 15 个必需文件登记；0 FAIL（跑前先 `snapshot.php` 刷新 manifest） |
| `bin/run-domain-tests.php` | 新增 4 个模块（party-scale / enterprise-360 / material-scale-ops / search-sync） |
| 数据库连接 | 全程无；测试用内存 SQLite |
| 生产数据 | 未触碰；未执行任何 DDL/DML/删除 |

## 4. 下一批（Wave 2 建议）

1. **M02 剩余**：企业成员邀请链路落库、KYC 审核接口/后台页、角色冻结与风控联动。
2. **M03 剩余**：`material` 真实分区 DDL 评审与执行（需人工确认）、导入器接入 064 账本、去重复核页。
3. **M04 剩余**：搜索索引实际写入（OpenSearch bulk）、搜索建议、聚合筛选、埋点。
4. **M05/M06**：需求/RFQ/报价、库存预占、物流轨迹（对应既有 service 的规模改造）。
5. **M07**：企业详情 360 区块、买家/卖家工作台角色视图、移动端 390px 适配。
6. **M08–M10**：慢查询治理、跨库 SQL 拦截接入 CI、SLO 与容量水位。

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
| 队列状态 | `php platform/bin/scale-plan-status.php` | `total=10000 DONE=64` |
| 全站自检 | `php platform/bin/verify.php` | 0 FAIL |
| 删除合规 | 本波无删除 | 账本无删除记录 |
