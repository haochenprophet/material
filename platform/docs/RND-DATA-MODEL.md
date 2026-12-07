# 研发管理数据模型（RND Data Model）

> 契约来源：`docs/RND-MANAGEMENT-SYSTEM.md` 第 3、5 节。
> 迁移：`database/127_rnd_management.sql` · 仓储：`app/Repository/PdoRndRepository.php` · SQLite 测试：`tests/rnd-repository.php`。
> 原则：只做加法；无外键、无级联删除；迁移文件只含建表与索引，不含任何数据变更语句。

## 1. 表结构（7 张，均 `CREATE TABLE IF NOT EXISTS`，InnoDB / utf8mb4 / utf8mb4_0900_ai_ci）

| 表 | 字段（类型） | 唯一键 / 索引 |
|---|---|---|
| `sc_rnd_project` | `id` BIGINT UNSIGNED PK AI；`project_no` VARCHAR(40)；`name` VARCHAR(160)；`project_type`/`stage`/`status` VARCHAR(16)；`owner` VARCHAR(80)；`start_date`/`target_date` DATE NULL；`budget_cents`/`spent_cents` BIGINT UNSIGNED；`created_at`/`updated_at` DATETIME(3) | UNIQUE(`project_no`)；KEY(`status`,`id`)；KEY(`stage`,`id`) |
| `sc_rnd_requirement` | `id` PK AI；`req_no` VARCHAR(40)；`project_id` BIGINT UNSIGNED；`title` VARCHAR(200)；`description` TEXT；`priority` VARCHAR(8)；`status` VARCHAR(16)；`owner` VARCHAR(80)；`acceptance_criteria` TEXT；`estimate_points` DECIMAL(6,1)；`iteration_id`/`release_id` BIGINT UNSIGNED NULL；`due_date` DATE NULL；`created_at`/`updated_at` DATETIME(3) | UNIQUE(`req_no`)；KEY(`project_id`,`status`)；KEY(`release_id`)；KEY(`due_date`) |
| `sc_rnd_defect` | `id` PK AI；`defect_no` VARCHAR(40)；`project_id` BIGINT UNSIGNED；`requirement_id` BIGINT UNSIGNED NULL；`title` VARCHAR(200)；`description` TEXT；`severity`/`status` VARCHAR(16)；`owner` VARCHAR(80)；`found_in_release` VARCHAR(40)；`root_cause` TEXT；`resolved_in_release` VARCHAR(40) NULL；`created_at`/`updated_at` DATETIME(3) | UNIQUE(`defect_no`)；KEY(`project_id`,`status`,`severity`)；KEY(`requirement_id`) |
| `sc_rnd_iteration` | `id` PK AI；`iteration_no` VARCHAR(40)；`project_id` BIGINT UNSIGNED；`name` VARCHAR(160)；`goal` TEXT；`status` VARCHAR(16)；`capacity_points`/`planned_points` DECIMAL(6,1)；`start_date`/`end_date` DATE NULL；`created_at`/`updated_at` DATETIME(3) | UNIQUE(`iteration_no`)；KEY(`project_id`,`status`,`id`) |
| `sc_rnd_release` | `id` PK AI；`release_no` VARCHAR(40)；`project_id` BIGINT UNSIGNED；`version` VARCHAR(40)；`name` VARCHAR(160)；`status`/`gate` VARCHAR(16)；`planned_date` DATE NULL；`released_at` DATETIME(3) NULL；`notes` TEXT；`created_at`/`updated_at` DATETIME(3) | UNIQUE(`release_no`)；KEY(`project_id`,`status`,`id`) |
| `sc_rnd_gate_review` | `id` PK AI；`project_id` BIGINT UNSIGNED；`gate` VARCHAR(16)；`status` VARCHAR(16)；`reviewer` VARCHAR(80)；`decision_note` TEXT；`decided_at` DATETIME(3) NULL；`created_at` DATETIME(3) | UNIQUE(`project_id`,`gate`)；KEY(`project_id`,`id`) |
| `sc_rnd_event` | `id` PK AI；`project_id` BIGINT UNSIGNED；`entity_type` VARCHAR(16)；`entity_id` BIGINT UNSIGNED；`actor` VARCHAR(80)；`action` VARCHAR(32)；`message` VARCHAR(500)；`created_at` DATETIME(3) | KEY(`project_id`,`id`)；KEY(`entity_type`,`entity_id`) |

枚举取值（小写）：project_type `npi/ipd/platform/prestudy`；stage `concept/plan/development/validation/launch`；project status `active/paused/closed`；priority `p0~p3`；requirement status `draft/review/approved/in_dev/verified/released/rejected`；severity `blocker/critical/major/minor`；defect status `open/triage/fixing/verifying/closed/rejected/reopened`；iteration status `planned/active/closed/cancelled`；release status `draft/testing/approved/released/cancelled`；gate review status `pending/approved/rejected`。

## 2. 与 `RndDeliveryEngine` 的字段映射

`RndPageData::fromRepository()` 将仓储行装配为引擎构造输入；仓储返回原始行，字段名与引擎输入别名一致：

| 引擎快照键 | 仓储来源 | 规整说明（引擎侧） |
|---|---|---|
| `projects` | `projects()` | `id` 数字→字符串；`stage` 须在 STAGES；补 `stage_label`、`health` |
| `requirements` | `requirements()` | `project_id`/`iteration_id`/`release_id` 归一为字符串；`estimate_points`→float；`due_date`→`Y-m-d` |
| `defects` | `defects()` | `requirement_id` 可空；`severity`/`status` 小写；`found_in_release` 字符串 |
| `iterations` | `iterations()` | `capacity_points`/`planned_points`→float；`start_date`/`end_date`→`Y-m-d` |
| `releases` | `releases()` | `version`/`gate` 必填；`planned_date`→`Y-m-d`；`released_at`→`Y-m-d H:i:s` |
| `reviews` | 逐项目 `gateReviews($projectId)` 合并 | `(project_id,gate)` 唯一；`status` 与引擎 gateReadiness 一致 |
| `events` | `events(null, 50)` | 按 `created_at DESC,id DESC`；`entity_type/entity_id/action/message/actor` 原样 |

- 迁移状态表与引擎常量一致：`REQ_TRANSITIONS`、`DEFECT_TRANSITIONS`、`ITERATION_TRANSITIONS`、`RELEASE_TRANSITIONS` 在仓储内以私有常量重复定义，不依赖引擎文件。
- 仓储写入的 `req_no/defect_no/iteration_no/release_no/project_no` 为 `PREFIX-Ymd-XXXXX`（5 位大写十六进制），引擎将其作为业务编号展示。
- 仓储 `summary()` 的 11 个计数键与 `RndDeliveryEngine::metrics()` 同名同口径：`wip`=在研需求+分诊/修复中缺陷；`release_ready`=满足「发布内需求均已 verified/released、无与发布关联的未关闭 blocker/critical 缺陷、发布阶段门评审 approved」的发布数；`overdue_requirements` 用 `now` 字符串参数比较。

## 3. MySQL ↔ SQLite 兼容

- 仓储全部使用 PDO 预处理语句；不使用 MySQL 专有语法（无 `INSERT ... ON DUPLICATE`、`INSERT IGNORE`、`LAST_INSERT_ID()`、`ENUM`、外键）。
- 阶段门 upsert 采用「先 SELECT 再 UPDATE/INSERT」，两种数据库语义一致；SQLite 测试内联唯一键 `(project_id,gate)` 兜底。
- 表结构映射：`BIGINT UNSIGNED`→`INTEGER`（主键 `INTEGER PRIMARY KEY AUTOINCREMENT`）；`DATETIME(3)`→`TEXT`；`DECIMAL(6,1)`→`REAL`；`DATE`→`TEXT`；VARCHAR/TEXT→`TEXT`。
- 日期以 `Y-m-d` / `Y-m-d H:i:s` 字符串写入与比较（SQLite 文本序即时间序；MySQL 自动做 DATE/DATETIME 转换）。
- MySQL 返回的 BIGINT/DECIMAL 可能是字符串，调用方按需 `(int)`/`(float)` 转换；SQLite 返回原生整数/浮点。
- SQLite 测试 `tests/rnd-repository.php` 内联 schema 与 127 字段逐一对应，覆盖创建、筛选、合法/非法迁移、upsert、事件、summary 与空库全 0。

## 4. 生命周期与安全边界

- 生命周期只做新增与状态更新（INSERT/UPDATE）；关闭语义由状态表达：需求 `released/rejected`、缺陷 `closed/rejected`、迭代 `closed/cancelled`、发布 `released/cancelled`。
- 本模块不提供、迁移不含任何数据库删除能力；数据归档/清理属于后续独立评审，须遵循 `docs/DATABASE-DELETE-POLICY.md` 的人工确认流程。
- 所有写操作在同一业务动作内追加 `sc_rnd_event`（`project_id` 取所属项目，`message` 中文），作为可追溯时间线。

## 5. 迁移 127 的应用方式

- 本设计只交付 SQL 文件，**不连接 MySQL、不执行 DDL**。
- 评审通过后由具备迁移权限的账号按 `database/README.md` 流程执行；可先用 `bin/db-migrations-apply.php --dry-run` 核对将执行的语句，执行前完成备份。
- 全部为 `CREATE TABLE IF NOT EXISTS`，可重复执行、幂等；执行只新增 7 张 `sc_rnd_*` 表，不改动既有 `sc_*` 业务表。
