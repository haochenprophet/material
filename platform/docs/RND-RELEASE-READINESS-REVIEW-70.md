# 发布准备度复核 v2（第 70 轮）

> 对比第 45 轮复核：增量交付 50+ 项（NPI preflight、校验器、电池可更换、逾期焦点、入口审计等）。
> 结论：**仍暂不 bump 版本**（保持 3.70.0），条件与缺口见下；本复核不改运行时行为。

## 1. 证据快照（本轮实测）

| 项 | 结果 |
|---|---|
| `verify.php` | PASS 1308 / FAIL 0 / WARN 0 |
| `release-check` | 仅既有 e2e 基线 BLOCKED，无新增失败 |
| 需求追踪 | REQ-EXC-001..089 全 DONE，契约 7 PASS |
| i18n | UI 中文残留 0 |
| 清单 | manifest 2347 文件；manifest-audit 7 PASS |
| 关键测试 | matrix 38 / repo 40 / pages 91 / hardware 39 / weekly 21 / gate 35 / pagedata 27 / authz 9 / fixtures 9 / validate 7+7 / NPI integration 39 / excellence integration 62 |
| 迁移 | 134 三表、135 ADD COLUMN（均 additive） |
| 发布身份 | `VERSION=3.70.0`、`RELEASE=git-ai-test-v3.70.0` |

## 2. 可发布性检查 v2

| 检查 | 状态 | 说明 |
|---|---|---|
| 0 FAIL / 无新增失败 | ✅ | verify + release-check |
| 全部新增测试 PASS | ✅ | 见关键测试 |
| 需求追踪 | ✅ | 001..089，路径契约 |
| 回滚 | ✅ | 只增表/列，应用回退保留数据 |
| 版本/发布包 | ⚠️ | 仍 3.70.0；计划 1000 轮收口时 bump |
| MySQL 预发 | ⚠️ | 未在真实 MySQL 执行 134/135；需 DBA |
| F3 授权/密级 | ⚠️ | 方案已出（`RND-MATRIX-AUTHZ-PLAN.md`），待四问决策 |
| 预发校验 | ✅ | 硬件/财务离线校验器 + 样例 + 文档命令 |

## 3. 发布前必须完成（与 45 轮一致）

1. F3 四问决策（财务/导出/历史数据/硬件 payload 密级）。
2. 预发 MySQL 执行 134/135 + `healthcheck --json` 全 PASS。
3. 备份/回滚演练。
4. bump 版本并同步 readiness/digest/manifest/发布说明。

## 4. 与 45 轮相比的变化

- 新增：NPI preflight JSON、硬件/财务离线校验器与样例、电池可更换门禁/展示、阶段证据逾期优先、入口可达性、清单完整性守卫、测试边界/顺序断言工具。
- 缺口未变：MySQL 预发、F3 决策、版本 bump；因此仍不能宣布“可发布包已 cut”。

## 5. 结论

系统处于 **GO-WITH-KNOWN-GAPS**：工程证据充分、回归稳定，但发布仍需 DBA/产品决策。继续按 1000 轮目标推进，不提前 complete。
