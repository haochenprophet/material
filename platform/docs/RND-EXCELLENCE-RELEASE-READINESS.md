# 研发产品卓越层 · 发布就绪报告（v3.71.1）

> 目的：给 DBA / 发布经理 / PMO 一份可直接执行的上线前清单。所有数字以 2026-12-08 01:55 CST 冻结前后复跑为准。
> 结论：**GO-WITH-RISKS（无 P0/P1）**；发布门禁仅剩既有 e2e 基线 7/10（非本模块）。

## 1. 发布身份

| 项 | 值 |
|---|---|
| 应用版本 | `3.68.0`（VERSION） |
| 发布标签 | `git-ai-test-v3.71.1`（RELEASE，由 `bin/snapshot.php` 生成） |
| manifest | 以 `material/platform/manifest.json` 冻结为准 |
| 数据库迁移 | `database/131_rnd_excellence.sql`（4 表）；`database/134_rnd_function_matrix.sql`（3 表）；`database/135_rnd_excellence_hardware.sql`（hardware_json 列）；`database/132_rnd_program_project_unique.sql`（可选唯一索引） |
| 升级/检查工具 | `bin/rnd-excellence-upgrade-dri.php`、`bin/rnd-excellence-healthcheck.php` |
| 运营手册 | `docs/RND-EXCELLENCE-OPERATIONS.md` |
| 验收/审计 | `docs/JOBS-RND-ACCEPTANCE-CHECKLIST.md`、`RND-EXCELLENCE-ARCHITECTURE-REVIEW.md` |

## 2. 关键文件摘要（SHA-256 前 16 位，冻结后重算）

| 文件 | SHA-256 前 16 |
|---|---|
| `app/Router.php` | `c90189e4a03e7d27` |
| `app/Data/RndExcellenceEngine.php` | `92efb9842db380c3` |
| `app/Data/RndExcellencePageData.php` | `fe7bbb6a5c7f1cbb` |
| `app/Repository/PdoRndExcellenceRepository.php` | `75455fb9b536c379` |
| `database/131_rnd_excellence.sql` | `e79b9c4bdca4d090` |
| `database/132_rnd_program_project_unique.sql` | `c26245f4c807727f` |
| `bin/rnd-excellence-upgrade-dri.php` | `d72bc35a49a0dfdb` |
| `bin/rnd-excellence-healthcheck.php` | `88799b8c6f841ccf` |

## 3. 验证证据（冻结前）

| 验收 | 结果 |
|---|---|
| `php platform/bin/verify.php` | **PASS 1286 / FAIL 0 / WARN 0** |
| 卓越 domain / repository / pages / contract / integration / db-e2e | **162 / 81 / 78 / 61 / 62 / 7** 全 PASS |
| R&D 回归 | domain 113、repository 60、pages 36、program 208/112/50/22、final items 49/40/14 |
| NPI 回归 | domain 144、repository 92、pages 72、integration 38 |
| i18n | UI 中文残留 **0**；12 语言短语兜底 |
| `php platform/bin/release-check.php` | 仅既有 e2e 基线 7/10 FAIL（BLOCKED）；其余 PASS，无新增失败 |
| healthcheck | 完整 schema 实测 PASS 17/0；缺索引/重复映射输出 WARN；无库 SKIP |

## 4. 上线步骤（按顺序，需 DBA 人工执行）

1. **备份**目标库（`mats_platform_next2` 或对应库），记录备份路径与校验值。
2. 新库：执行 `database/131_rnd_excellence.sql`（4 表，仅 CREATE TABLE IF NOT EXISTS）。
3. 旧库（已执行过早期 131、无 `dri_json`/event/hardware_json 表/列）：执行 `php platform/bin/rnd-excellence-upgrade-dri.php`（幂等 ADD COLUMN/CREATE event，不删除）。
4. 职能矩阵/财务/概念：执行 `database/134_rnd_function_matrix.sql` 或 `php platform/bin/rnd-function-matrix-upgrade.php`；笔电硬件执行 `database/135_rnd_excellence_hardware.sql`（或升级 CLI 幂等补列）。
4. 运行 `php platform/bin/rnd-excellence-healthcheck.php`：
   - 表/列/索引 FAIL 必须为 0；
   - 重复 project_id / 唯一索引 WARN 记录到发布说明。
5. 若需消除 V14-R1：按 `docs/DATABASE-DELETE-POLICY.md` 人工确认清理重复 project_id，确认前置查询 0 行后，执行 `database/132_rnd_program_project_unique.sql`；再跑 healthcheck 确认唯一索引 PASS。
6. 冻结代码：`git add platform` → `php platform/bin/snapshot.php` → 复跑 `verify.php` / `release-check.php`。
7. 按 `RND-EXCELLENCE-OPERATIONS.md` 培训 PMO/R&D/NPI；确认角色 `rnd.view`/`rnd.manage` 与 `rnd.excellence.secret` 仅 admin。

## 5. 回滚

- 应用回滚：切回上一发布标签；131/132 表与索引保留，旧版本忽略新表，不丢数据。
- 数据库回滚：本模块代码无 DELETE/DROP/TRUNCATE；如需撤销 132，按删除政策人工确认后 `DROP INDEX`（不建议在发布窗口执行）。
- 事件表只增不减；审计事件不允许删除，错误通过新事件修正。

## 6. 风险接受（发布说明必须列出）

| 风险 | 级别 | 处置 |
|---|---|---|
| V6-N1 project_id 无 UNIQUE | P3 | 创建防重 + NPI fail-closed + healthcheck WARN；132 待 DBA |
| V14-R1 COUNT→INSERT TOCTOU | P3 | 运行时 fail-closed 兜底；132 唯一索引为根治；并发压测待上线后补 |
| V20-R1 事件哈希链边界 | P3 | tamper-evident 但无外部签名/时间戳；MySQL 已加 FOR UPDATE、SQLite 依赖写锁，均未做并发压测；尾删/DB 管理员重算不可检 |
| 密级仅页面级 | P3 | secret 导出/分享前 PMO 人工复核 |
| healthcheck 不校验列类型/schema 全量差异 | P3 | DBA 对照 131/132 人工核对 |
| manual PI 5 条 | 设计边界 | 季度人工评审纪要，不伪造覆盖 |
| MySQL 真库未执行 | 发布前置 | 由 DBA 在目标库执行并留证 |

## 7. 签署

| 角色 | 姓名 | 结论 | 日期 |
|---|---|---|---|
| 研发负责人 |  |  |  |
| NPI 负责人 |  |  |  |
| PMO |  |  |  |
| DBA |  |  |  |
| 发布经理 |  |  |  |

> 09:00 循环停止时，Lead 将依据本报告与最新 `verify`/`release-check` 结果汇总并标记 goal 完成。
