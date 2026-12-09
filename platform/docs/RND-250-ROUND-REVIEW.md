# 第 250 轮里程碑复盘（目标 260）

> 范围：第 220–250 轮；260 轮最终汇总前的中期里程碑。

## 1. 最新指标

| 指标 | 值 |
|---|---|
| `verify.php` | PASS 1360 / FAIL 0 / WARN 0 |
| `release-check` | READY（exit 0） |
| e2e | 17 PASS |
| regression | 25 PASS / 0 FAIL / 4 SKIP |
| manifest | 2461 files |
| 需求 | REQ-EXC-001..283 全 DONE |
| MySQL pending | 0；window ready=true |
| live | 页面+导出 18/18、角色矩阵 20/20、live gate PASS |
| F3 签字 | 4 pending |

## 2. 阶段完成（220→250）

- R&D MySQL 迁移全量执行（127–138 + 076/080）；pending 清零；
- 扫描器误报清理（missing 40→0）；window ready；
- F3：门禁、DB auth rd/npi、SQLite/MySQL HTTP own E2E、决策明细；
- 成员：程序级授权、目标用户校验、软撤销（不删行）；
- 财务/导出：矩阵次级泄漏、金额单位、CSV purpose、ExportGuard/审计；
- live：9 套 e2e 183 PASS、18 页面/导出、20 角色矩阵、live gate；
- 研究 v9（33 来源/22 原则）、AI 设计证据与周报覆盖；
- UI/a11y：caption、矩阵跳转、a11y 测试。

## 3. 250/260 状态

- 已完成 250 轮，剩余 **10 轮**；最后 5 轮（256–260）进入全面收尾；
- 代码/离线门禁与 8091 live 均绿；
- 仍未闭环：F3 签字、生产 MySQL 人工窗口、8095 4 SKIP、有数据矩阵/导出逐行一致性、最终汇总。

## 4. 结论

里程碑达标（代码、测试、live 证据与追踪完整）；后续 10 轮聚焦闭环与最终汇总，不再引入大范围功能变更。
