# 数据库优化与能力补全执行报告（2026-11-26）

> 目标库：`mats_platform_next2`（MySQL 8.0.28）· PHP 8.4.3
> 范围：研究 `E:\patent-sys\database`、`E:\patent-sys\material\database` 两套历史库目录 + `material/platform` 的 PHP 数据访问层，并在**不删除、不修改既有列、不清理数据**的前提下实施加固。
> 结论：**已执行 3 张登记表、1 个账本自然唯一键、31 条 CHECK、14 条外键、账本覆盖补全（50,000 → 54,060）、4 项能力引擎升级、4 个运维脚本**；项目自检 `verify.php` **633 PASS / 0 FAIL**，回滚 SQL 全部落表。

---

## 1. 代码与库的现状盘点（研究结论）

### 1.1 两套历史数据库目录（只读参考，不导入生产）

| 目录 | 规模 | 内容特征 | 处置 |
|---|---|---|---|
| `E:\patent-sys\database` | 206 个 `.sql`，约 17.3 MB | 每个文件是一个独立库的 dump（`CREATE DATABASE … USE …`）；来源 MySQL 5.7/8.0 混合；`all_db.sql` 302 KB、`all_db_d.sql` 1.07 MB、`bill.sql`/`bookmark.sql` 等大表；典型结构为 5W1H 列（`who/what/when/where/why/how`）、`id<实体>+uuid+time` 三元组、URL 注册表 | **只读参考**：字段域参考、反模式识别；不导入、不建库 |
| `E:\patent-sys\material\database` | 12 个 `.sql`，约 15.0 MB | `hardware.sql` 14.9 MB 为 MS Access（`as_cae_all071229_simp.mdb`）经 Bullzip 导出的硬件/CAE 表；`materiel.sql` 13 KB；`disease/pin/register/request/size/status/table/tcm/test/timeline` 均为小型参考库 | **只读参考**：与 `legacy_part` 同源的物料域数据；导入沿用 `bin/import-legacy-parts.php` 的“影子库”路径，不直连生产 |

两目录的公共风险（与 `docs/DB-AGENT-EXTERNAL.md` §6 一致）：来源与授权不明、含个人信息、字符集/结构不兼容、dump 自带删除语句。因此本轮**不向 `mats_platform_next2` 导入任何历史数据**，只吸收结构经验（5W1H、字典族、URL 注册表），并继续把 `generated/mats_platform_next2/001_master.sql` 的 27 张遗留表当作“双代并表”技术债登记。

### 1.2 平台数据访问层（PHP）

| 事实 | 值 |
|---|---:|
| 数据访问入口 | `app/Infra/Database.php`（PDO 懒连接，`DB_DSN/DB_USER/DB_PASS`） |
| 配置默认库 | `config/database.php` 默认 `mats_platform_dev`，生产由环境变量注入 |
| 仓储实现 | `app/Repository/Pdo*.php` 全部使用预处理语句 |
| 数据访问相关 PHP | `app/` 172 个文件，`verify.php` 覆盖 633 项 |
| 既有完整性基础 | 本轮前已有 **160 条外键 / 14 条 CHECK / 108 张表带唯一索引** |

关键判断：**平台是“schema 驱动 + 仓储层”的结构**，因此提升“广义能力”的最高杠杆是**约束与索引**，而不是改 SQL 写法；本轮据此执行。

### 1.3 查询计划抽查（优化后）

| 查询 | 命中索引 | 扫描 |
|---|---|---|
| `listing(status, deleted_at) ORDER BY published_at` | `idx_listing_status` | 1 行 |
| `legacy_part(part_number LIKE 'ABC%')` | `idx_legacy_part_number` | 1 行 |
| `material(category_key, deleted_at)` | `idx_material_category_key` | 1 行 |
| `sc_followup_case(status, due_at)` | `idx_followup_due` | 1 行 |

结论：存量热点查询均走索引，**无新增索引需求**；本轮索引工作集中在“外键支撑/完整性”而非性能。

---

## 2. 已执行变更（全部为新增，可回放）

执行器：`bin/db-schema-apply.php`（幂等，逐条查 `information_schema` 判重；**重复执行 applied=[]**）。
变更台账：`sc_db_schema_change`，每条含 `rollback_sql`。

### 2.1 登记表（3 张，新表）

| 表 | 用途 | 行数 |
|---|---|---:|
| `sc_db_schema_finding` | 去重发现台账（一行=表+能力，替代 17 surface 重复计数） | 687 |
| `sc_db_cascade_guard` | CASCADE 删除风险登记（81 条，高 12 / 中 17 / 低 52） | 81 |
| `sc_db_schema_change` | 已执行 DDL 台账 + 回滚 SQL | 47 |

### 2.2 约束加固

| 类别 | 数量 | 明细 |
|---|---:|---|
| CHECK | +31（总 45） | 资金域 13：支付/退款/放款/分账/结算/结算行/发票/报价行/订单/订单行/合同/报价/对账；库存生产域 18：批次、库存流水、库存汇总、库存预测、缺料、需求、分配、预测、质检、生产单、领料、BOM 行、推广预算、物料信誉、商家信誉、企业指标、在手余额、盘点行 |
| 外键 | +14（总 174） | 退款→结算（SET NULL）；评论赞→评论、会话成员→会话、文件下载/分享/版本→文件、跟单事件/通知→跟单、物料审批→请购、消息回执→消息、工单回复→工单、任务依赖×2/任务日志→任务（RESTRICT） |
| 唯一键 | +1（总 137） | 账本 `uk_task_natural(table_name,capability,surface)`，消除 seed 按序号写 `task_no` 的漂移 |

执行前逐条校验：**0 违规、0 孤儿、类型一致**；跳过 2 个已存在的唯一键（`uk_listing_media_path`、`uk_payment_split_acct`，由并行任务先行创建）。

### 2.3 账本覆盖补全（50,000 → 54,060 = 完整矩阵）

| 项 | 值 |
|---|---:|
| 完整矩阵（159 张业务表 × 20 能力 × 17 面） | 54,060 |
| 原账本 | 50,000（配额截断） |
| `--missing` 补生成 | **4,060**（8 张从未审计表 2,720 + `store` 缺 320 + 新增表 1,020） |
| worker 复检 | 4,060 checked / 527 issue / 0 pending |
| 补全后 | **54,060 任务 / 3,180 表-能力单元 / 11,628 issue 行 / 0 pending** |

> 账本 P0/P1/P2 原为“生成序号”（P0 = 第 1–500 条）；本轮新增任务按风险赋级（CASCADE/外键 → P1，其余 P2），历史行不改。

### 2.4 能力引擎升级（`app/Data/DatabaseCapabilityEngine.php`）

| 能力 | v1 | v2（本轮） |
|---|---|---|
| `foreign_keys` | 整表有/无外键 | **检出悬空 `*_id` 列**（可发现部分覆盖），输出列名 |
| `unique_keys` | 只看主键外唯一索引 | 识别复合主键/主键即业务键；仅当存在业务键列且缺唯一索引才告警 |
| `check_constraints` | 无 CHECK 即告警 | 仅金额/数量/比例域才要求 CHECK，字典/日志表不再误报 |
| `naming` | 只校验表名 | 同时校验列名 snake_case + MySQL 保留字 |

配套：`app/Data/DatabaseMetadata.php`（元数据采集复用）、`bin/db-capability-report.php`（实时去重报告）、`bin/db-schema-apply.php`（幂等执行器 + 回填）、`bin/db-capability-seed.php --missing`（覆盖补全）。

**升级后实时报告（live schema，非账本）**：527 个 issue 单元 —— 外键 39、CASCADE 71、CHECK 45、租户 134、时间列 112、软删 60、审计 47、注释 5、命名 3、唯一键 2、字符集 1、自增 8。

---

## 3. 验证证据

| 验证 | 结果 |
|---|---|
| `php bin/verify.php` | **PASS 633 / FAIL 0 / WARN 0** |
| `php tests/db-capability.php` | **PASS 16 / FAIL 0** |
| `php bin/db-schema-apply.php` 二次执行 | `applied: []`（幂等） |
| `php bin/db-schema-apply.php --verify` | 162 表全 InnoDB；FK 174；CHECK 45；唯一索引 137；`ok: true` |
| `php bin/db-check.php --connect` | connected MySQL 8.0.28 |
| 账本一致性 | 54,060 任务、0 pending、3,180 单元、唯一键校验通过 |
| 查询计划 | 4 条热点查询均命中索引 |

变更前备份：`storage/backups/mats_backup_20261126_110506.sql`（19.8 MB + manifest JSON）。

---

## 4. 未执行 / 待人工决定的项（明确边界）

| 项 | 原因 | 下一步 |
|---|---|---|
| 12 条高风险 CASCADE 改 RESTRICT/软删 | 改删除规则会改变现有业务删除路径，且属 `ALTER … DROP FOREIGN KEY`（删除类 DDL） | 仅登记在 `sc_db_cascade_guard`（high=12），按 `DATABASE-DELETE-POLICY.md` 人工确认后执行 |
| `stock_balance/stock_reservation/stocktake_line/listing_stock.lot_id` 外键 | 列为 `NOT NULL DEFAULT 0` 哨兵值，加 FK 会使 `lot_id=0` 写入失败 | 先改应用层“无批次”语义（NULL 或真实批次），再加 FK |
| 第二批 16 条 sc_* 关联外键（企业/项目/供应商/请购链路） | 应用层允许写入 0/空关联，加 FK 可能中断现有写入路径，无法在无人工确认下回滚 | 先跑影子流量验证，登记为候选 |
| CHAR 集 `stg_materiel`、5 张表注释、`stg_*` 保留字列改名 | `ALTER … CONVERT/COMMENT/CHANGE` 属修改类 DDL；`stg_*` 为遗留 ETL 落地表 | 排入跨系统迁移，不自动执行 |
| 迁移文件历史非幂等（027/031/034/038/039/046/054/055） | 属历史迁移文本，重跑会 1061；本项目已用 `056` + 幂等执行器接管 | 新环境用 `056` + `bin/db-schema-apply.php` |
| 历史库数据导入 | 来源/授权/隐私风险（`DB-AGENT-EXTERNAL.md` §6） | 维持只读参考 + 影子库路径 |

---

## 5. 回滚指引

1. `SELECT change_no, change_type, object_name, rollback_sql FROM sc_db_schema_change ORDER BY id;`
2. 逐条人工确认后执行 `rollback_sql`（均为 `DROP TABLE/INDEX/CONSTRAINT`，属删除类操作，**必须人工确认**）；
3. 数据回滚：`storage/backups/mats_backup_20261126_110506.sql`（恢复前先在隔离库演练）；
4. 账本新增的 4,060 行如需撤销，按 `sc_db_schema_change` 之外的业务决策处理，不建议回退（覆盖完整是净收益）。

---

## 6. 变更清单（文件）

| 文件 | 类型 | 说明 |
|---|---|---|
| `bin/db-schema-apply.php` | 新增 | 幂等 DDL 执行器 + 回填 + 校验 |
| `bin/db-capability-report.php` | 新增 | 实时去重能力报告 |
| `app/Data/DatabaseMetadata.php` | 新增 | 元数据采集复用 |
| `app/Data/DatabaseCapabilityEngine.php` | 修改 | 4 项能力规则升级（测试 16/16） |
| `bin/db-capability-seed.php` | 修改 | `--missing` / 上限 100,000 / 工具表排除 |
| `bin/db-capability-worker.php` | 修改 | 元数据带外键列，支持悬空列检测 |
| `database/059_schema_constraint_hardening.sql` | 新增（原 056，因编号冲突由并行任务重编号） | 本轮 DDL 的人类可读镜像（登记表 + 唯一键 + 31 CHECK + 14 外键） |
| `database/058_schema_audit_registries.sql` | 并行任务新增 | 登记表镜像（与 056 第 1 节重复，`IF NOT EXISTS` 幂等，二者可任选其一重放） |
| `docs/DB-OPTIMIZATION-EXECUTION-2026-11-26.md` | 新增 | 本报告 |
| `manifest.json` | 刷新 | `bin/snapshot.php` 更新哈希（873 文件） |
