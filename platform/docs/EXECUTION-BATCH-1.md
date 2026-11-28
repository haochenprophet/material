# 最优执行方案 · 第一批（2026-11-28）

## 决策

不再等待确认，按“先修信任断点，再修交易断点”的顺序启动：

```text
P0-1 真实供给证据：删除商品详情假含税/假交期/假质检报告
P0-2 商品详情 → RFQ：主 CTA 直接创建询价，不再跳客服工单
P0-3 盈利驾驶舱：收入引擎/贡献毛利/基线，先建立经营决策入口
```

不先做首页大改、不先做重资产自营、不先做没有真实数据的支付/发票页面。

## 本批已落地

| 条目 | 状态 | 证据 |
|---|---|---|
| UI-0031 商品详情真实供给证据 | DONE | `CatalogDetailPresenter` / `PdoListingRepository` / `detail.php` |
| UI-0037 商品详情 → RFQ 上下文 | DONE | `/buyer/rfqs/create` 预填一行询价；未登录引导登录 |
| UI-0591 盈利驾驶舱 | DONE | `/admin/profitability` + `PlatformProfitability` + `profitability.php` |
| 千条 UI/流程方案 | READY | `UI-PROCESS-OPTIMIZATION-1000.md` / CSV / 31 Agent 分配 |

## 本批验收

```text
catalog-detail：PASS 8
profitability： PASS 9
a11y：          PASS 88
verify：        PASS 1135
release：       READY
```

- 页面不再出现 `QC-20261124-018` 假报告号；
- 交期/质保/卖家/库存/品牌来自数据库字段，缺失显示“未提供”；
- 未税价明确标注，不再默认“含税”；
- 无真实质检报告时不展示报告编号与“检测报告随货”承诺；
- 询价表单包含 CSRF、7 天截止、物料/价格/数量预填，未登录跳登录。

## 下一批（按 ROI 排序）

1. `UI-0437` 订单详情 → 支付/结算/合同/问题链路；
2. `UI-0101` 独立卖家工作台，替换 `/seller` 演示提报表单；
3. `UI-0531` 对账中心，接入 `PaymentReconciliation`；
4. `UI-0561` 发票税务只读总览，schema 补齐后再开红冲；
5. 再按 1000 条清单按域推进，单写者、共享文件 Lead 合并。

## 架构决策

- 结算新链路以 `sc_trade_settlement` 为主，历史 `settlement` 只读兼容；
- IQC 以 `sc_inspection` 为主，`qc_report` 保留 listing 展示；
- 文件/规格书继续复用 `sc_file` + `sc_file_object_link`，不建重复表；
- 所有新表/列只做 additive migration，禁止删除；
- 每个生产批次必须通过 `verify.php` + `release-check.php` 并更新 manifest。
