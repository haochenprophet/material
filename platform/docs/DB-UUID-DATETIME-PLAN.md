# 数据库记录身份方案：UUID + DATETIME（每库/每表优化）

- 日期：2026-11-27
- 范围：`E:\patent-sys\database`（206 dump）+ `E:\patent-sys\material\database`（12 dump）+ 本机 5 个真实库
- 目标：每条记录可由 **数据库自动生成** 的 `uuid`（唯一）与 `created_at/updated_at`（毫秒时间戳）唯一区分
- 执行原则：只做 additive（ADD COLUMN / ADD UNIQUE INDEX），幂等；外部 dump 只出评审补丁，不导入
- 工具：`platform/bin/db-identity.php`（audit / apply / patches）+ `app/Domain/RecordIdentity.php`

---

## 1. MySQL 官方依据（8.0）

| 能力 | 结论 | 依据 |
|---|---|---|
| 表达式默认值 | MySQL **8.0.13+** 允许 `DEFAULT (expr)`（括号包裹），如 `BINARY(16) DEFAULT (UUID_TO_BIN(UUID()))` | [Data Type Default Values](https://dev.mysql.com/doc/refman/8.0/en/data-type-defaults.html) |
| UUID 生成 | `UUID()` 返回 **v1**（时间+MAC），`UUID_TO_BIN(uuid, swap_flag)` 转 `BINARY(16)`；`swap_flag=1` 交换时间高位，**按时间有序**，利于 InnoDB 聚簇索引 | [Miscellaneous Functions: UUID_TO_BIN](https://dev.mysql.com/doc/refman/8.4/en/miscellaneous-functions.html#function_uuid-to-bin) |
| 时间戳自动初始化 | `DATETIME(3) DEFAULT CURRENT_TIMESTAMP(3)` 插入自动填；`ON UPDATE CURRENT_TIMESTAMP(3)` 行变更自动刷新 | [Automatic Initialization and Updating](https://dev.mysql.com/doc/refman/8.0/en/timestamp-initialization.html) |
| 本机版本 | MySQL **8.0.28**，满足全部特性（表达式默认、毫秒精度、UUID_TO_BIN） | `SELECT VERSION()` |

设计结论：
- **不要**用 `VARCHAR(36)` 存 uuid（索引大、排序随机）；用 `BINARY(16)` + `UUID_TO_BIN(UUID(),1)`。
- uuid 由**数据库默认值自动生成**，应用插入无须赋值；读取用 `BIN_TO_UUID(uuid,1)` 或 `HEX(uuid)`。
- 时间列统一 `DATETIME(3)`（毫秒），`created_at` 不自动更新，`updated_at` 自动更新。

---

## 2. 全盘扫描（两个 dump 目录）

| 指标 | 数值 |
|---|---:|
| 文件 / 表 | 218 / **7,948** |
| 含 `uuid/guid` 列的表 | **110**（115 列，分布在 72 个文件） |
| uuid 列类型 | `varchar(45)` **111 列**（其余 2 列 varchar(20)、2 列无长度） |
| 含 `DATETIME/TIMESTAMP` 列的表 | 558（799 列） |
| 命名 `created_at` / `updated_at` 的表 | 16 / 14 |
| datetime 默认值 | `CURRENT_TIMESTAMP` 521 列；`NOT NULL` 无默认 56 列；`DEFAULT NULL` 222 列 |

结论：
1. 现有 uuid 是**业务字段**（多为 `VARCHAR(45)`），非主键、无默认值、无唯一约束，不能保证唯一区分记录；
2. 绝大多数表没有 `created_at/updated_at` 审计列，`time/when` 是业务语义，不可替代记录时间；
3. 缺少统一 `uuid + datetime` 身份约定 → 这正是本次要补的。

详细逐表清单：`platform/storage/db-identity-scan.json`、`platform/storage/db-identity-report.md`。

---

## 3. 真实库审计（执行前）

| 库 | 表数 | 待治理表 | 现状（uuid 类型 / 时间列） |
|---|---:|---:|---|
| `mats_platform_next2` | 168 | 157 | 15 表有 varchar uuid；121 表有 created_at；58 表有 updated_at |
| `mats_platform_next` | 35 | 32 | 3 表有 uuid |
| `mats` | 77 | 64 | 13 表有 uuid |
| `materiel` | 13 | 13 | 11 表有 `uuid varchar(45)`，0 表有时间审计列 |
| `hardware` | 1 | 1 | `greatwall_cis` 无 uuid/时间列 |

逐表审计报告：`platform/storage/db-identity/audit-<db>.md`。

---

## 4. 统一方案

### 4.1 列定义（数据库自动生成）

```sql
-- 新表 / 缺列的表
`uuid`       BINARY(16) NOT NULL DEFAULT (UUID_TO_BIN(UUID(),1)),
`created_at` DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
`updated_at` DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
UNIQUE KEY `uk_<table>_uuid` (`uuid`)
```

### 4.2 已有 `varchar uuid` 的表（如 `materiel` 11 表、平台 user 等）

保留原业务列不转换（避免数据风险），新增并回填：

```sql
ALTER TABLE t ADD COLUMN `uuid_bin` BINARY(16) NULL;
UPDATE t SET `uuid_bin` = UUID_TO_BIN(UUID(),1) WHERE `uuid_bin` IS NULL;
ALTER TABLE t MODIFY COLUMN `uuid_bin` BINARY(16) NOT NULL DEFAULT (UUID_TO_BIN(UUID(),1));
ALTER TABLE t ADD UNIQUE INDEX `uk_<t>_uuid` (`uuid_bin`);
```

### 4.3 幂等与安全

- 每步先查 `information_schema`，列/索引已存在则跳过；
- 仅 ADD COLUMN / ADD UNIQUE INDEX / UPDATE 回填；脚本内置 `DROP|DELETE|TRUNCATE` 拒绝；
- `apply` 默认 dry-run，`--execute` 才执行；每库输出 JSON 日志到 `storage/db-identity/`；
- 已有数据行在 ALTER 时由表达式默认值/回填自动补齐。

### 4.4 访问约定

```sql
SELECT BIN_TO_UUID(uuid, 1) AS uuid FROM t WHERE id = ?;   -- 读取
SELECT ... WHERE uuid = UUID_TO_BIN(?, 1);                   -- 按 uuid 查
```
应用侧：`RecordIdentity::fromBinHex()` / `toBinHex()` / `v4()`（先取号场景）；常规插入交给数据库默认值。

---

## 5. 每库 / 每表方案

### 5.1 真实库（已执行，additive）

| 库 | 方案 | 执行结果 |
|---|---|---|
| `hardware` | `greatwall_cis`：新增 `uuid`(BIN16)+`created_at/updated_at`(DATETIME(3)) | ✅ 6 DDL，audit needs=0 |
| `mats_platform_next2` | 157 表：缺 uuid 补 `uuid`，已有 varchar uuid 补 `uuid_bin`；缺时间列补 2 列；加唯一索引 | ✅ 816 DDL，refused=0 |
| `mats_platform_next` | 32 表同上 | ✅ 181 DDL |
| `mats` | 64 表同上（77 表全量检查） | ✅ 391 DDL |
| `materiel` | 13 表：11 表原有 varchar uuid → 补 `uuid_bin`；2 表补 `uuid`；全部补时间列 | ✅ 67 DDL |

### 5.2 外部 dump（只出评审补丁，不执行）

- 生成：`material/database/uuid-datetime-patches/<file>.identity.sql`（**213 份**，覆盖外部 206 + material/database 12 中的建表文件）
- 每份包含：每张表 4 条 additive ALTER（uuid + 唯一索引 + created_at + updated_at），文件头标注**未执行**
- 特殊说明：
  - `stock.sql` / `stock_d.sql` 的 3,617/3,619 张"每股一表"也会生成补丁，但按既定方案应改造为 `(symbol_id, trade_date)` 单表分区，**不建议逐表补列**；
  - `all_db*.sql`、`mysql_d.sql` 含系统/聚合结构，补丁仅作参考；
  - 若未来导入 dump，应先跑补丁评审 + 导入影子库，不直接进生产。

---

## 6. 代码与工具改动

| 文件 | 说明 |
|---|---|
| `platform/bin/db-identity.php` | `audit`（只读审计）/ `apply`（幂等 additive 执行，dry-run 默认）/ `patches`（外部补丁生成）；内置破坏性语句拒绝 |
| `platform/app/Domain/RecordIdentity.php` | 列定义 SQL 片段、UUID v4 生成、BIN(16) hex ↔ UUID 转换、规则清单 |
| `platform/tests/record-identity.php` | 14 条断言（SQL 片段/格式/唯一性/往返/非法输入） |

---

## 7. 验证

```powershell
php platform/bin/db-identity.php audit --database=mats_platform_next2   # 实测 needs=0
php platform/bin/db-identity.php apply --database=mats_platform_next2   # 实测 planned=0（幂等）
php platform/tests/record-identity.php                                   # 14 PASS
php platform/bin/verify.php                                              # 全站自检
```

抽样校验（任意已治理表）：

```sql
SHOW COLUMNS FROM <表> LIKE 'uuid%';
SELECT HEX(uuid), created_at, updated_at FROM <表> LIMIT 3;  -- 均为 32 位 hex + 毫秒时间
```

---

## 8. 回滚（需人工确认）

- 回滚 = 删除本次新增列/索引（`ALTER TABLE ... DROP COLUMN/INDEX`）。按项目删除策略属**需人工确认**动作；
- 建议顺序：先 `DROP INDEX uk_<t>_uuid`，再 `DROP COLUMN uuid_bin/uuid/created_at/updated_at`（仅限本次新增）；
- 外部 dump 补丁从未执行，无回滚需求。

## 9. 边界

- 未导入任何外部 dump；未修改 dump 原文件（仅新增补丁目录）；
- 未删除任何表/列/行；未执行 `DROP/DELETE/TRUNCATE`；
- 系统库（mysql/information_schema/performance_schema/sys）不在治理范围；
- 唯一索引在大表上会增加写入成本，执行时按表评估（本次真实表均小，风险低）。

---

## 10. 执行结果（2026-11-27 实测）

| 库 | 表数 | 已执行 DDL | 最终校验 |
|---|---:|---:|---|
| mats_platform_next2 | 168 | 816 + 13（唯一索引补建） | missingBinaryUuid=0，binaryUuidWithoutUnique=0 |
| mats_platform_next | 35 | 181 + 3 | 0 / 0 |
| mats | 77 | 391 + 11 | 0 / 0 |
| materiel | 13 | 67 + 11 | 0 / 0 |
| hardware | 1 | 6 | 0 / 0 |
| **合计** | **294** | **约 1,500 条 additive DDL** | **0 缺口** |

抽样验证：
- `mats_platform_next2.material.uuid_bin`：199 行，NULL=0，`BIN_TO_UUID(uuid_bin,1)` = `65d29bcd-ea15-11f1-8085-0a002700000d`；
- `created_at` 最小值 `2026-11-24 19:20:38.524`、`updated_at` 最大值 `2026-11-27 11:48:24.861`（毫秒精度、自动刷新）；
- `hardware.greatwall_cis` 27,907 行：uuid BINARY(16) 全部生成，时间戳自动初始化。

实现细节补充：
- 已有 `uuid CHAR(36)` 业务列的表（如 material/bom/store）**保留原列**，另建 `uuid_bin BINARY(16)` 回填并加唯一索引 `uk_<table>_uuid_bin_u`（避免与既有 `uk_<table>_uuid` 冲突）；
- 空表（mats.material、bom 等）无数据，列已就绪，插入时由默认值生成；
- 幂等复跑：`apply` dry-run 实测 `planned=0`。

日志与审计：`platform/storage/db-identity/`（audit-<db>.md / apply-<db>-<ts>.json）。