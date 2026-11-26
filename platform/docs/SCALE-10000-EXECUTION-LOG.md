# 规模迭代执行记录（Wave 0）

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
| 已完成（Wave 0） | **38** |
| 待办 | 9,962 |
| 完成度 | 0.38% |

> 说明：Wave 0 只做"数据底座 + 架构决策 + 队列机制"，不冒充后续 9,962 条完成。后续每条按 A01–A10 动作模板推进，状态只能通过 `scale-plan-mark.php` 变更（有审计账本）。

## 1. Wave 0 交付清单

### 1.1 数据库（additive，未执行删除）

| 文件 | 内容 |
|---|---|
| `database/061_party_scale.sql` | `sc_party_role`、`sc_party_role_event`、`sc_buyer_profile`、`sc_seller_profile`、`sc_merchant_profile`、`sc_enterprise_profile`、`sc_shard_map` |
| `database/062_material_scale.sql` | `sc_material_attr_index`、`sc_material_scale_meta`、`sc_material_ref`、`sc_material_import_batch` |

- 已注册进 `bin/schema-rebuild.php` 的 `$addFiles`，可在 `mats_platform_rebuild_*` 空库重建；
- 均为 `CREATE TABLE IF NOT EXISTS`；无 `DROP`/`DELETE`/`TRUNCATE`；
- 已通过 `php -l` 与迁移文件清单检查。

### 1.2 代码

| 文件 | 能力 |
|---|---|
| `app/Domain/GlobalId.php` | Snowflake 全局 ID（41+10+12），跨分片唯一、可按 ID 反推分片 |
| `app/Data/ScaleShardMap.php` | 实体→分片映射（enterprise 4 / material 8 / listing 8 / order 16），数字键取模、文本键 crc32 |
| `app/Domain/PartyRole.php` | 4 角色、profile 表映射、状态机、双角色识别 |
| `app/Repository/PdoPartyRepository.php` | 角色幂等开通、状态迁移、游标分页、档案 upsert（MySQL/SQLite 双兼容） |
| `app/Domain/MaterialCapacityPlanner.php` | 行数→GB/分区/分片/副本成本；目标数据集与主体拆库结论 |
| `app/Data/CrossShardJoinPlan.php` | 跨库取数-归并步骤、SQL 静态拦截（跨库 JOIN/XA）、5 条边界规则 |
| `views/pages/scale.php` + `app/Router.php` 路由 `/scale` | 架构容量看板（分片表、容量表、关联规则、计划进度） |
| `bin/build-scale-plan-10000.php` | 生成 10,000 条队列（CSV + MD，幂等） |
| `bin/scale-plan-status.php` | 队列状态报表（支持 `--module/--wave/--json`） |
| `bin/scale-plan-mark.php` | 状态标记（CSV+MD+审计账本，幂等，只改计划文件） |

### 1.3 测试与集成

| 项 | 结果 |
|---|---|
| `tests/party-scale.php` | **50 PASS / 0 FAIL**（含 `/scale` 页面渲染与关键数字断言） |
| `bin/verify.php` | 已登记新增文件与 `/scale` 路由烟测 |
| `bin/run-domain-tests.php` | 已登记模块 `party-scale` |
| 数据库连接 | 全程无；使用内存 SQLite |
| 生产数据 | 未触碰；未执行任何 DDL/DML/删除 |

## 2. 已完成任务（38 条，按队列 ID）

| 模块 | 任务 ID | 内容 |
|---|---|---|
| M01 | SCALE-00001 / 00011 / 00021 / 00071 / 00091 | 分片键与路由：设计、DDL（sc_shard_map）、路由实现、测试、文档 |
| M01 | SCALE-00101 / 00111 | 分片元数据与注册：设计、注册表 DDL |
| M01 | SCALE-00201 / 00211 / 00231 / 00271 / 00291 | 跨库引用协议：设计、引用账本 DDL（sc_material_ref）、归并服务、测试、文档 |
| M01 | SCALE-00301 / 00331 / 00371 / 00391 | 全局 ID：设计、实现、测试、文档 |
| M01 | SCALE-00401 / 00431 / 00471 / 00491 | 容量模型：设计、实现、测试、文档 |
| M01 | SCALE-00511 | 分区与冷热分层 DDL（sc_material_scale_meta） |
| M01 | SCALE-00951 / 00971 / 00981 | 分片巡查看板页、页面测试、状态报表（可观测） |
| M02 | SCALE-01111 / 01121 / 01171 | 买家角色：DDL、仓储、测试 |
| M02 | SCALE-01211 / 01221 / 01271 | 卖家角色：DDL、仓储、测试 |
| M02 | SCALE-01311 | 商家角色 DDL |
| M02 | SCALE-01411 | 企业主体与资质 DDL |
| M02 | SCALE-01531 / 01571 | 角色切换与合并：服务、测试 |
| M02 | SCALE-01831 | 生命周期与冻结：状态机服务 |
| M03 | SCALE-02211 | 热属性索引 DDL |
| M03 | SCALE-02711 | 批量导入账本 DDL |
| M03 | SCALE-02811 | 冷热归档 DDL |

## 3. 下一批（Wave 1 建议顺序）

1. **M02 主体域**：企业 360 读模型、KYC 字段映射、成员/权限与角色联动（SCALE-011xx–018xx 剩余）。
2. **M03 物料域**：`material` 分区 DDL、属性模板、去重合并、1000 万导入器（分批 + 幂等 + 账本接入）。
3. **M04 搜索域**：OpenSearch 索引文档与同步任务（outbox → 索引）。
4. **M07 网站域**：企业名录/详情的角色筛选与空态（复用 `/scale` 页面模式）。
5. **M08/M09**：慢查询治理、跨库 SQL 拦截接入 CI。

## 4. 阻塞与依赖

| 项 | 状态 | 说明 |
|---|---|---|
| 真实 MySQL 分片实例 | 未配置 | Wave 0 用内存 SQLite 验证逻辑；分片联调需 DBA 建 `*_learning`/分片库（人工确认后） |
| 1000 万物料真实数据 | 无 | 当前库约 2.5 万行；容量为规划口径，压测需独立任务 |
| OpenSearch/Redis | 未部署 | P1 任务依赖，未阻塞 Wave 0 |
| 删除类任务 | 全部未执行 | 遵循 `DATABASE-DELETE-POLICY.md`，本波无删除需求 |

## 5. 回滚

- 代码/文档/队列均为新增文件，删除即回滚（**删除需人工确认**）；
- 迁移 061/062 为 additive，未执行到任何库；如已执行，回滚方式是人工确认后的 `DROP TABLE`（默认拒绝）；
- `/scale` 路由与页面可直接移除，不影响既有路由（已通过 `/`、`/enterprises` 等烟测）。

## 6. 验收对照

| 验收 | 命令 | 期望 |
|---|---|---|
| 规模底座 | `php platform/tests/party-scale.php` | `PASS 50 / FAIL 0` |
| 队列状态 | `php platform/bin/scale-plan-status.php` | `total=10000 DONE=38` |
| 队列一致 | `php platform/bin/build-scale-plan-10000.php` 后重跑 status | 行数仍 10000（生成幂等，但会覆盖状态，需谨慎） |
| 页面 | 浏览器打开 `/scale` | 200，含 10,000,000 / material_id / 跨库 |
| 全站自检 | `php platform/bin/verify.php` | 新增文件与路由项 PASS |
| 删除合规 | 本波无删除 | 账本无删除记录 |
