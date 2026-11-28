# 最优执行方案 · 第五十三批（2026-11-28）

## 本批目标

把库存账本和预占从后台逻辑变成运营可见页面。

## 已落地

| 条目 | 状态 | 说明 |
|---|---|---|
| 库存账本页 | DONE | `/ops/stock` |
| KPI | DONE | 库存行/在库/预占/可用 |
| 余额明细 | DONE | 料号/名称/仓库/on_hand/reserved/可用/更新时间 |
| 预占列表 | DONE | 来源/状态/到期 |
| 权限 | DONE | admin.view |

## 数据

```text
stock_balance
stock_reservation
material / warehouse 只读名称关联
```

## 验收

```text
/ops/stock：200，无 500
verify：1,138 PASS
release：READY
```

## 边界

- 只读；不提供手工调账；
- 暂无真实库存行时为 0；
- 无迁移。

## 下一批

- 手工盘点/调账单（需人工确认）；
- 仓库/批次分配；
- 继续 1000 条清单。
