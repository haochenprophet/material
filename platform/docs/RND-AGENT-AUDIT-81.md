# 多智能体审计与修复记录（第 81 轮）

> 本轮按用户要求启动 3 个只读子智能体（team-arch-auditor / team-db-auditor / team-test-architect），并行审计架构、数据库与测试覆盖。子智能体未修改文件、未执行数据库写/删除；根 Agent 负责修复与回归。

## 1. 子智能体结论摘要

| 子智能体 | 结论 | 高价值发现 |
|---|---|---|
| team-db-auditor | 134/135 纯加法、无删除；但 135 DDL 在 MySQL 8.0.28 不可执行 | P0：`TEXT NOT NULL DEFAULT ''` 需表达式默认；P1：`hardware_json` 整列覆盖、审计链并发/非原子 |
| team-test-architect | 新增测试/CLI/清单登记完整；但多为静态断言 | 高：决策一致性按旧审计覆盖、preflight 财务校验弱于单校验器；中：电池非法日历日、周报非空分支零覆盖 |
| team-arch-auditor | （另见其报告）路由鉴权/只读边界总体成立 | 待其结论合并 |

## 2. 本轮已修复（根 Agent）

| 严重度 | 问题 | 修复 | 证据 |
|---|---|---|---|
| P0 | 135 `TEXT ... DEFAULT ''` 在 MySQL 8.0.28 非法 | 改 `DEFAULT ('')`；升级 CLI 同步；SQLite 实测默认值 `''` | upgrade 11 PASS |
| 高 | 同阶段多条审计时取“最旧”而非最新 | 按 event id 取最大；补同阶段倒序用例 | gate-preview-unit 11 PASS |
| 高 | 电池适用日 `2027-02-30` 被 `strtotime` 归一化放行 | `DateTimeImmutable::createFromFormat('!Y-m-d')` 回比对 | hardware 40 PASS |
| 高 | preflight 财务分支缺非负/数字校验 | 复用 finance-validate 规则（含 volume） | preflight 12 PASS |
| 高 | NPI UI 提交 `go` 时三合一守卫用 `approved` 判定，守卫成死代码 | 入口归一化 `DECISION_ALIASES`，守卫/事件/写库统一用 `$decisionCode` | integration 62 PASS |
| P1 | 保存卓越评估会整列覆盖 `hardware_json`，静默清空硬件证据 | 未提交 `hardware` 键时先读取既有 payload 合并；显式提交仍可覆盖 | repository 86 PASS |
| 中 | `missing_price`/`forecast_zero` 无正向断言 | 新增正向样本 | pagedata-unit 15 PASS |

## 3. 待办（后续轮次）

1. P1：`hardware_json` 整列覆盖（保存评估时保留既有硬件 payload），补回归。**已修复（迭代 82）**
2. P1：审计链“取链尾+插入”同事务/重试；业务写入与事件同事务。
3. P2：healthcheck 校验 `hardware_json` JSON 合法性与剩余索引；134 升级 CLI 漂移对账。
4. 中：三个 CLI 的执行级 e2e（当前仅静态断言）；周报非空分支 fixture。
5. 中：`RndGatePreview::forNpiProgram` SQLite 接线集成测试。

## 4. 边界

- 未连接真实 MySQL；P0 修复只证明 DDL 语法与 SQLite 行为，仍需 DBA 预发执行留证。
- 未做数据库删除；135/134 仍为加法变更。
- 子智能体报告中的行号以当时快照为准，后续修改可能漂移。
