# Release Evidence · 第 215 轮

> 目的：记录当前发布门禁与 e2e 实测证据；不替代每次发布前的重跑。

## 1. 门禁状态

| 项 | 结果 |
|---|---|
| `verify.php` | PASS 1348 / FAIL 0 / WARN 0 |
| `release-check` | READY（exit 0） |
| manifest | 2430 files |
| 需求追踪 | REQ-EXC-001..242 全 DONE |

## 2. e2e 实测（9 套，183 项断言）

| 测试 | 结果 |
|---|---|
| file-management-e2e | 125 PASS |
| task-post-e2e | 6 PASS |
| rnd-signoff-e2e | 6 PASS |
| rnd-strict-preflight-e2e | 4 PASS |
| rnd-gate-strict-scan-e2e | 4 PASS |
| rnd-excellence-healthcheck-e2e | 3 PASS |
| rnd-program-schedule-e2e | 14 PASS |
| rnd-final-items-db-e2e | 14 PASS |
| rnd-excellence-db-e2e | 7 PASS |
| **合计** | **183 PASS / 0 FAIL** |

## 3. Caveat

- `regression` 当前为 `SKIP: 8091 未启动`；因此 `release-check` READY **不包含** 8091/8095 live 回归。
- 第 207 轮曾有完整 release READY（含 e2e PASS）；环境恢复后需再跑 `tests/regression.php` 确认 8091/8095。
- MySQL 目标库仍未配置；138 成员表与 R&D 迁移未执行。

## 4. 结论

- 代码级门禁与独立 e2e 均绿；发布前唯一外部依赖是 8091/8095 demo 环境恢复与 MySQL 窗口人工确认。
