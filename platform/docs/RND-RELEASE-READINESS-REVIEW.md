# 中期发布准备度复核（迭代 42）

> 时间点：1000 轮目标第 41 轮（约 4%）。当前版本 `3.70.0`；候选下一版本 `3.71.0`。
> 结论：**暂不 bump 版本**，继续循环；满足“只是可发布”而非“已经发布”。理由见第 4 节。

## 1. 证据快照（本轮实测）

| 项 | 结果 |
|---|---|
| `php platform/bin/verify.php` | PASS 1301 / FAIL 0 / WARN 0 |
| `php platform/bin/release-check.php` | 仅既有 e2e 基线 BLOCKED；其余 PASS |
| 新增测试 | function-matrix 33、repo 40、pages 63、weekly-contract 19、gate-preview 20、pagedata-db 21、authz-plan 9、hardware 31 |
| 迁移 | 131/132 既有；134 三表、135 hardware_json（均 additive） |
| 巡检 | healthcheck 覆盖 131/134 表列索引、哈希链、重复 project_id WARN |
| i18n | UI 中文残留 0 |
| 需求追踪 | REQ-EXC-001..060 全登记 |
| manifest | 2331 文件（snapshot 冻结） |

## 2. 可发布性检查

| 检查 | 状态 | 说明 |
|---|---|---|
| 0 FAIL | ✅ | verify 0 FAIL；release-check 无新增失败 |
| 全部测试 PASS | ✅ | 新增模块测试全 PASS；既有模块无回归 |
| 需求追踪完整 | ✅ | 001..060 |
| 数据库变更可回滚 | ✅ | 只增表/列；回滚应用保留数据 |
| 真实 MySQL 验证 | ⚠️ | 仅 SQLite/DDL 静态；需 DBA 在预发执行 134/135 并跑 healthcheck |
| 权限/密级 | ⚠️ | F3 方案已出，未决策；当前仍按 `rnd.view`/`rnd.manage` |
| 版本号/CHANGELOG | ⚠️ | 仍 3.70.0；发布前统一 bump 并更新 readiness/digest 哈希 |

## 3. 发布前必须完成（清单）

1. F3 产品决策（财务/导出/历史数据/硬件 payload 密级四问）。
2. 预发 MySQL 执行 134/135 + 升级 CLI，`healthcheck --json` 全 PASS。
3. 备份与回滚演练（应用回退标签；保留表/列）。
4. bump `VERSION=3.71.0`、`RELEASE=git-ai-test-v3.71.0`，同步 readiness/digest/manifest。
5. 更新发布说明与验收清单结论。

## 4. 决策：为什么暂不 bump

- 目标要求跑到 1000 轮；中途 bump 会导致版本/哈希/文档反复漂移，增加回归噪音。
- 优先继续补能力与审计（每轮新增价值），在中后段再做一次“冻结—bump—发布包”集中收口。
- 本复核只作 checkpoint，不改任何运行时行为、不删除数据。
