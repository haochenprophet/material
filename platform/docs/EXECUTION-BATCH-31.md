# 最优执行方案 · 第三十一批（2026-11-28）

## 本批目标

把供应商价格绩效接入真实 RFQ 报价与目标价，完成 5 维评分卡。

## 已落地

| 条目 | 状态 | 说明 |
|---|---|---|
| priceStats | DONE | 按 supplier_code 聚合 sc_rfq_quote.lines_json 与 sc_rfq_line.target_price |
| 价格分 | DONE | 目标价/报价 ≤100%；高于目标价按比例扣分 |
| 评分卡 | DONE | 合规/档案/质量/交期/价格五维均来自真实记录 |
| 样本 0 | DONE | price=N/A |

## 口径

```text
line score = min(100, target_price / quote_unit_price × 100)
price = average(line scores)（有目标价且报价有效）
```

## 验收

```text
supplier-scorecard：      9 PASS
supplier-scorecard-repo： 4 PASS
verify：              1,138 PASS
release：                READY
```

## 边界

- 只使用有 target_price 的 RFQ 行；
- 不把无目标价报价计入价格分；
- 多币种未换算；
- 无迁移。

## 下一批

- 仓库/批次分配；
- 多币种；
- 继续 1000 条清单。
