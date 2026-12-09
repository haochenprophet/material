# 研发产品卓越层 · 代码冻结与验证策略

> 生效：2026-12-08 03:10 CST，直至 09:00 循环停止。  
> 目的：在交付已验证能力后停止功能变更，把剩余时间用于回归、审计证据与发布收口，避免“临门一脚”引入风险。

## 1. 冻结范围

| 范围 | 变更 |
|---|---|
| `app/Router.php`、`app/Data/*`、`app/Repository/*`、`views/*`、`database/131/132` | **冻结**（只允许 P0/P1 修复，且需 Lead 复核） |
| `bin/verify.php`、`bin/release-check.php`、`bin/snapshot.php` | 冻结清单；仅当新增测试/文档登记时允许登记行 |
| `tests/*` | 冻结用例；仅允许新增证据型测试（不改变业务断言） |
| `docs/*` | 允许**只增补**验证记录、发布说明、冻结策略；不改历史结论 |
| manifest / VERSION / RELEASE | 每次文档变更后重刷 snapshot；不改版本语义 |

## 2. 每轮验证（循环 5）

每轮至少执行并记录：

```powershell
php platform/bin/verify.php
php platform/tests/rnd-excellence-domain.php
php platform/tests/rnd-excellence-repository.php
php platform/tests/rnd-excellence-pages.php
php platform/tests/rnd-excellence-contract.php
php platform/tests/rnd-excellence-integration.php
php platform/tests/rnd-excellence-db-e2e.php
php platform/tests/rnd-excellence-release-readiness.php
php platform/tests/rnd-excellence-healthcheck-json.php
php platform/tests/rnd-excellence-artifact-digest.php
php platform/bin/rnd-excellence-healthcheck.php
```

发布前（至少 09:00 前最后一次）额外执行 `bin/release-check.php`；预期仅既有 e2e 基线 7/10 BLOCKED。

## 3. 回归处置

| 现象 | 处置 |
|---|---|
| 任一专项测试 FAIL | 停止发布，定位最近变更；回滚该变更或修复并重跑全量 |
| verify FAIL/WARN | 必须为 0；定位 stale manifest/类/文件登记 |
| release-check 出现**新增**失败（非 e2e 基线） | 阻断发布，修复后重跑 |
| healthcheck FAIL | 阻断部署；按提示补列/索引/链修复或回滚升级 |
| 哈希链断裂 | 只读取证，禁止删除事件；按运维手册处理 |
| 文档/摘要不一致 | 重跑 snapshot；重算摘要；release-readiness/artifact-digest 必须 PASS |

## 4. 证据留存

- 每轮结果追加到 `RND-EXCELLENCE-VERIFICATION-LOG.md`（时间、命令、PASS/FAIL）；
- 发布冻结时保存：`VERSION`、`RELEASE`、`manifest.json`、artifact digest、release-check 输出摘要；
- 09:00 汇总 1→5 循环，标记 goal 完成，移交发布说明。

## 5. 禁止事项

- 不执行数据库删除（DELETE/TRUNCATE/DROP/ALTER DROP）；132 唯一索引仍需 DBA 人工确认；
- 不伪造评估/manual PI/评审证据；
- 不在冻结期做“顺手重构”；
- 不跳过 release-check 宣布发布。
