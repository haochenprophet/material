# MySQL R&D 迁移执行记录 · 2026-12-09

> 环境：MySQL `127.0.0.1:3306` / `mats_platform_next2`（用户 `patent`）
> 规则：仅执行 additive DDL；**未执行任何 DELETE/DROP/TRUNCATE**。

## 1. 执行前

- 只读预检：`rnd-mysql-window-report` → pending **154**、missing 40、db_configured=true、ready=false。
- schema 备份：`storage/rnd-schema-before-20261209.sql`（`mysqldump --no-data`，343,637 bytes）。
- 迁移安全扫描：9 个 R&D 迁移 0 破坏性语句。

## 2. 执行（按依赖顺序）

| 迁移 | 结果 |
|---|---|
| 127_rnd_management.sql | PASS（7 statements；v1 projects/requirements/defects/iterations/releases/gate reviews/events） |
| 128_rnd_enterprise.sql | PASS（6 statements） |
| 129_rnd_final_item.sql | PASS（1） |
| 130_laptop_npi.sql | PASS（8） |
| 131_rnd_excellence.sql | PASS（4） |
| 132_rnd_program_project_unique.sql | PASS（1，唯一索引；前置无重复） |
| 134_rnd_function_matrix.sql | PASS（3） |
| 135_rnd_excellence_hardware.sql | PASS（1） |
| 137_rnd_excellence_event_head.sql | PASS（1） |
| 138_rnd_program_member.sql | PASS（1） |

所有文件均 `CREATE TABLE IF NOT EXISTS` 或 additive `ALTER ... ADD`；无删除/回填。

链头初始化：`rnd-event-head-init.php --apply --yes` → `applied=true`，head hash 全零创世行。

## 3. 执行后

| 检查 | 结果 |
|---|---|
| `rnd-excellence-healthcheck --json` | ok=true / pass **56** / fail **0** |
| `rnd-strict-preflight --json` | ok=true / event_head ok / blocked 0 |
| `rnd-mysql-window-report` | db_configured=true；R&D pending 已清零；全局 pending **6**（剩余 076 4、080 2，非 R&D） |
| dirty chain | checked=0 |

## 4. 未执行/未改变

- 未执行 076/080 等非 R&D 历史迁移。
- 未插入业务演示数据、未删除任何行。
- F3 签字仍 pending；`hardware_secrecy` 136 未执行。
- 备份为 schema-only；本轮无数据删除，回滚不涉及数据恢复。

## 5. 结论

R&D 域 MySQL 迁移窗口（128/129/130/131/132/134/135/137/138）已完成；R&D 健康检查与链头预检转绿。全局窗口仍被非 R&D pending 与 F3 签字阻断。

## 7. Live gate（SKIP=UNVERIFIED）

```bash
php bin/rnd-live-gate.php --json
```

DB 未配置时输出 `UNVERIFIED` 并 exit 1；DB 已配置时要求 healthcheck / strict-preflight / live-db-smoke / f3-status / window-report 五项全部通过，任一 SKIP 不视为通过。

发布时可显式启用：

```bash
RND_LIVE_DB=1 DB_USER=... DB_PASS=... php bin/release-check.php
```

未设置 `RND_LIVE_DB=1` 时 release-check 不跑 live gate（保持离线可重复）。

## 8. 076/080 收口（第 231 轮）

- 备份：`storage/schema-before-076-080-20261209.sql`（schema-only，376,113 bytes）。
- 076_order_lifecycle：PASS（2 statements，订单单头/事件）。
- 080_credit_account：PASS（2 statements，信用账户/事件）。
- `db-pending-report`：**pending_migration=0**；`missing_table` 40 经核查为扫描器把 SQL 注释/描述中的英文词（in/the/still/legacy/page/message 等）误当表名；已加入停用词过滤，现 **missing_table=0**。
- `rnd-mysql-window-report --json`：**ready=true**（healthcheck/严格预检/迁移安全/132 唯一 全部 PASS）。
- 076/080 均为 additive；无 DELETE/DROP/TRUNCATE。

## 6. 迁移后 live 只读冒烟

- `tests/rnd-live-db-smoke.php`：**21 PASS / 0 FAIL**
  - R&D 17 张关键表可读（127 v1 7 张 + 128/130/131/134/138 等）；
  - 链头校验 valid=true；program 计数 0（未插入演示数据）；
  - 132 project_id 唯一索引存在；138 成员表 program_id/user_id/member_role 列完整；
  - member 表就绪（0 行），F3 仍 pending、fail-closed=true。
- `rnd-f3-status --json`：db_configured=true、members_table_ready=true、f3_signed=false、pending=4。
