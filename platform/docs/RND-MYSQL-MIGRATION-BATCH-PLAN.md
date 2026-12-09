# MySQL 迁移分批计划（只读预检产物，未执行）

> 来源：`bin/db-pending-report.php --json`（2026-12-09 本地 `mats_platform_next2` 扫描：pending 149、missing 40）。
> **本文件不执行任何 DDL**；只给 DBA/发布负责人排序与验收口径。

## 1. 现状（本机 demo 库）

- pending migration：149 条（代码引用、库里未建）；
- missing table：40 条（无迁移记录/非本仓库表）；
- 分组明细由 `db-pending-report` 的 `by_migration` 输出。

## 2. R&D 域优先批次（P0）

按依赖顺序执行，全部 additive：

1. `128_rnd_enterprise.sql`（sc_rnd_program/phase/discipline/deliverable/review/event）
2. `130_laptop_npi.sql`（8 张 NPI 表）
3. `131_rnd_excellence.sql`（卓越评估/焦点/评审/事件）
4. `132_rnd_program_project_unique.sql`（唯一索引；**执行前先查重复 project_id**）
5. `134_rnd_function_matrix.sql`（职能/概念/财务三表）
6. `135_rnd_excellence_hardware.sql`（硬件列）
7. `137_rnd_excellence_event_head.sql`（链头表）
8. 链头初始化：`php bin/rnd-event-head-init.php --json --apply --yes`

每步后跑：

```bash
php bin/rnd-mysql-window-report.php --json
```

单命令汇总 healthcheck / pending / migration-safety / unique-132；全部通过才进入执行窗口。

```bash
php bin/rnd-excellence-healthcheck.php --json
php bin/rnd-strict-preflight.php --json
php bin/db-pending-report.php --json
php bin/rnd-migration-safety.php --json
php bin/rnd-unique-preflight.php --json
```

## 3. 非 R&D 批次（P2）

076/080 等历史订单/信用表按业务模块单独排期；不在本计划窗口内。

## 4. 停止条件

- 唯一索引 132 前置重复查询 >0 → 停止，按 `DATABASE-DELETE-POLICY.md` 人工确认清理；
- healthcheck 链头 FAIL / pending 未按预期下降 → 停止；
- 任何非 additive 语句（DELETE/DROP/TRUNCATE）出现 → 停止并升级。

## 5. 验收

- `db-pending-report` 中 R&D 批次对应 pending 归零；
- `rnd-strict-preflight` `ok=true`、`event_head.ok=true`；
- `verify`/`release-check` 无新增失败。
