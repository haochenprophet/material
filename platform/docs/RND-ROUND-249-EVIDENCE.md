# 第 249 轮 live 证据快照

> 日期：2026-12-09；目标 260 轮，当前 249。

## 1. 门禁

| 项 | 结果 |
|---|---|
| `verify.php` | PASS 1360 / FAIL 0 / WARN 0 |
| `release-check` | READY（exit 0） |
| e2e | 17 PASS |
| regression | 25 PASS / 0 FAIL / 4 SKIP |
| manifest | 2456 |

## 2. live（8091 DB-backed）

| 检查 | 结果 |
|---|---|
| R&D/NPI 页面 + 导出（18 项） | 18 PASS |
| 角色×端点矩阵（20 项） | 20 PASS |
| live gate（5 项） | PASS（health 62/strict/smoke 21/f3/window ready=1） |

## 3. 未闭环（260 前收尾）

1. F3 四问仍 pending；成员写能力锁定；
2. 8095 demo 漂移（4 SKIP）；
3. 生产 MySQL 窗口/备份回滚需人工确认；
4. 有数据矩阵/导出逐行一致性；
5. 最终 260 轮汇总与证据归档。

## 4. 结论

代码/离线门禁与 8091 live 均绿；剩余为人工签字/生产环境确认与最终汇总。
