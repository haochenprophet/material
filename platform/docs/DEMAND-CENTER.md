# 需求发布中心（Demand Center）开发方案与实现

版本：v3.44.0 · 2026-11-29

## 0. 相关文档

- 本文：需求中心业务与接口
- [DEMAND-DOCUMENT-IMPORT.md](DEMAND-DOCUMENT-IMPORT.md)：批量导入实现
- [DEMAND-IMPORT-CLOSURE.md](DEMAND-IMPORT-CLOSURE.md)：批量导入闭环验收
- [UI-CUSTOMER-HIT-AUDIT.md](UI-CUSTOMER-HIT-AUDIT.md)：客户命中度审计

## 1. 目标

把“买家有采购需求 → 平台审核 → 供应商发现/承接/报价 → 买家比价与成交 → 关闭与复盘”做成平台内可追溯的完整业务链，而不是散落在聊天、邮件或广告帖中。

核心原则：

1. **真实需求**：字段强制规格、品质、数量、单价/打包价，避免只有一句“求购”的空需求。
2. **信用审查**：平台审核读取买家交易信用分，低于公开门槛必须人工放行并留痕。
3. **内容风控**：手机号、微信号、刷单/返利/广告词、标题外链进入风险队列。
4. **公开与私域分离**：待审需求只有发布方和平台可见；审核通过才进入需求广场。
5. **Trace 优先**：发布、审核、承接、报价、关闭全部写事件流，UI 按 Trace 列表呈现。
6. **additive only**：新增扩展表，不修改/删除既有 RFQ、报价、订单数据。

## 2. 角色与行为

| 角色 | 发布需求 | 查看待审 | 查看广场 | 承接 | 报价 | 审核 | 关闭 |
| --- | --- | --- | --- | --- | --- | --- | --- |
| 买家 / 客户（buyer） | ✓ | 自己的 | ✓ | 可选（同账号也可承接） | ✓ | — | 自己的 |
| 卖家（seller） | ✓ | 自己的 | ✓ | ✓ | ✓ | — | 自己的 |
| 企业（enterprise） | ✓ | 自己的 | ✓ | ✓ | ✓ | — | 自己的 |
| 商家（merchant） | ✓ | 自己的 | ✓ | ✓ | ✓ | — | 自己的 |
| 供应商（seller/supplier） | ✓ | 自己的 | ✓ | ✓ | ✓ | — | 自己的 |
| 平台运营（admin） | — | 全部待审 | ✓ | — | — | ✓ | 任意 |

实现上：

- 发布/承接/报价/关闭只要求登录，不强制 `quote.create`，让卖家、企业、商家都能参与供给。
- 审核要求 `role === 'admin'`，通过 `DemandCenterService::review()` 再校验。
- 需求归属使用 `sc_demand_profile.buyer_id`；关闭校验发布方或 admin。

## 3. 端到端流程

```text
发布方填写需求
  → createDemand：RFQ 头 + 需求行 + 需求扩展档（pending）
  → Trace: submitted
  → 平台审核
      ├─ 信用分 < 550 且未人工放行 → 拒绝公开
      ├─ 命中手机号/微信/广告词/标题外链 → 拒绝公开
      ├─ approved → RFQ open + published_at + Trace: review_approved
      ├─ rejected → RFQ cancelled + Trace: review_rejected
      └─ needs_changes → RFQ draft + Trace: review_needs_changes
  → 需求广场（approved + open）
  → 供应商承接 → Trace: claimed
  → 供应商报价（按行单价）→ sc_rfq_quote + Trace: quoted
  → 买家在现有 RFQ / 比价页面授标，授标成功回写 Trace: awarded
  → 授标自动转换订单，回写 Trace: ordered
  → 发布方关闭需求 → RFQ closed + Trace: closed
```

现有平台已具备 RFQ 比价、授标、合同、订单、支付、结算链路；本需求中心作为**交易前端入口**，不重复实现资金链路。

## 4. 字段设计

需求主档：

| 业务问题 | 字段 |
| --- | --- |
| 需求方是谁 | `buyer_id` / `buyer_name` / `buyer_role` |
| 什么时间 | `deadline`（报价截止）、需求行 `need_date`（到货日）、`created_at` |
| 需要什么东西 | `title`、`category_key`、需求行 `material_part` / `material_name` |
| 需要多少 | 需求行 `quantity` / `unit` |
| 单价 | 需求行 `target_price` |
| 打包价格 | `package_price` |
| 技术规格 | `spec_json.text` |
| 品质要求 | `quality_requirements` |
| 规格书 | `datasheet_file_key` |
| 信用 | `credit_score` / `credit_level`（审核时刷新） |
| 审核 | `review_status` / `review_note` / `reviewed_by` / `reviewed_at` |
| 关闭 | `close_reason` / `closed_at` |

采购需求行继续使用 `sc_rfq_line`，与既有 RFQ 比价/报价引擎完全兼容。

## 5. 数据表

新增迁移：[094_demand_center.sql](../database/094_demand_center.sql)

- `sc_demand_profile`：需求扩展档，`rfq_no` 唯一关联 `sc_rfq`。
- `sc_demand_claim`：供应商承接，`(rfq_no,supplier_id)` 唯一幂等。
- `sc_demand_event`：需求 Trace 事件流。

不新增/不删除既有表；不修改既有 RFQ 行结构。

## 6. 代码结构

```text
app/Repository/PdoDemandCenterRepository.php  持久化、信用快照、审核、承接、报价、关闭、Trace
app/Domain/DemandCenterService.php            页面模型 + 业务动作权限
app/Domain/DemandCenterAction.php             POST/CSRF/Flash/跳转
views/pages/demand-center.php                 需求广场 + 发布表单 + 详情 + Trace + 审核/承接/报价/关闭
public/assets/css/app-extra.css                demand-* 样式
database/094_demand_center.sql                 additive migration
tests/demand-center.php                        repo/service 158 项
tests/demand-center-ui.php                     页面渲染 40 项
```

路由：

```text
GET  /demands                       需求中心（广场 / 我发布的 / 平台审核）
POST /demands/publish               发布需求
POST /demands/review                平台审核（approve/reject/needs_changes + override）
POST /demands/claim                 供应商承接
POST /demands/quote                 供应商按行报价
POST /demands/close                 发布方/平台关闭
```

## 7. 风控与业务规则

1. 标题 4–160 字，技术规格/品质要求必填，至少 1 条有效物料行。
2. 数量 > 0，目标单价 ≥ 0，打包价 ≥ 0，到货/截止日期合法。
3. 同一买家、标题、规格、品质、物料行完全一致时，`dedupe_key` 幂等返回原需求。
4. 信用门槛：`score < 550` 不允许直接公开；admin 可勾选“人工放行”并写 Trace。
5. 内容风控：手机号、微信/QQ、刷单/返利/代购/推广/广告/引流、标题外链 → 需修改或人工放行。
6. 承接：仅 approved + open 可承接；同一供应商重复承接幂等。
7. 报价：仅 approved + open 可报价；每行单价必须 > 0；生成标准 `sc_rfq_quote`，后续可比价/授标。
8. 关闭：发布方或 admin；幂等；关闭后供应商不能再承接/报价。
9. 所有状态动作写 `sc_demand_event`，页面按时间正序展示 Trace。

## 8. 页面与交互

```text
面包屑：首页 / 需求中心
标题 + 发布需求 / 我的 RFQ
发布卡片（首屏）：标题、品类、截止日、规格、品质、物料行（第 1 行必填，第 2/3 行折叠）、更多设置（打包价/币种/规格书/说明）
AI / 文档解析：默认折叠，可一键展开；草稿存在时自动展开
KPI：公开需求 / 我发布的 / 待审核 / 累计报价
Tabs：需求广场 / 我发布的 / 平台审核（admin）
需求列表：Trace 风格卡片（编号/发布方/类别/截止/报价/信用/摘要）
详情：元信息、规格、品质、需求行、供应商报价、承接列表、Trace 时间线
动作：关闭需求（发布方）、平台审核（admin）、承接/报价（供应商）
```

无内联脚本，全部表单在无 JS 情况下可用；CSS 与现有 `service-panel`/`kpis`/`CuiTable` 体系一致。
`#demand-publish`、`#demand-ai` 等锚点带 `scroll-margin-top`，不会落到吸顶导航下方。

### 8.2 500+ 行详情分页

需求详情物料行按 100 行/页展示，保留 `rfq_no`、`tab` 与 `line_page`，500+ 行需求不会一次渲染整张超大表格。

### 8.1 需求文档批量导入

```text
CSV / XLSX / DOCX / TXT（≤8MB）
→ 表格优先；正文交 AI 每 30 行分块
→ 标准 CSV 校验
→ 预览需求数/物料行/错误行
→ 确认导入
→ 相同标题合并，批次审计/逐条编辑/回滚
```

上限：

```text
单次 2000 行
单条需求 2000 行物料
```

详见：[DEMAND-DOCUMENT-IMPORT.md](DEMAND-DOCUMENT-IMPORT.md)。

## 9. 与现有交易闭环的衔接

本页完成“需求 → 审核 → 公开 → 承接 → 报价”。下一步在既有页面完成：

```text
/buyer/rfqs          买家查看报价、截止、比价
/buyer/comparisons   授标建议
/buyer/contracts     合同
/buyer/orders        订单与支付
/finance/settlements 结算
```

这样需求中心的 `rfq_no` 可直接进入现有 RFQ 生命周期，不需要复制一套报价/授标代码。

## 10. 第二轮迭代能力

本轮在需求中心上补齐：

1. **供应商推荐**：按需求料号匹配在售商品，关联供应商主数据，回退到高评分合格供应商；详情展示匹配料号、评分与交期。
2. **报价附件与在线对比**：报价可带规格书/证书/图纸文件 key，写入 `sc_demand_quote_attachment`；详情按需求行展示各供应商单价与目标价偏差。
3. **合同模板一键生成**：发布方按某份报价生成合同草稿，自动带入标题、金额、来源 RFQ、买卖双方，写 `contracted` Trace；依赖 `075_contract.sql`。
4. **关闭后复盘评分**：需求关闭后，发布方/承接供应商可按 1–5 星 + 意见复盘，写入 `sc_demand_feedback`。
5. **信用下降自动冻结**：信用分低于门槛时，`freezePendingByCredit` 把该买家 `pending` 需求改为 `needs_changes` 并写 `credit_frozen` Trace；信用状态/还款更新后自动触发。
6. **到期自动下架与提醒**：`bin/demand-sweep.php` 巡检 3 天内截止需求；`--execute` 关闭已过截止日需求并写 `expired` Trace，页面顶部展示即将截止提醒。
7. **供应商资格/保证金门禁**：承接时校验 `sc_supplier` 状态与有效资质；包价 ≥ 5 万的需求按 5% 生成保证金记录，平台确认前不允许报价，admin 在详情确认。

新增表在 `095_demand_iteration2.sql`：

```text
sc_demand_quote_attachment
sc_demand_feedback
sc_demand_deposit
```

新增路由：

```text
POST /demands/deposit     平台确认保证金
POST /demands/feedback    关闭后复盘评分
POST /demands/contract    一键生成合同草稿
```

到期巡检：

```text
php platform/bin/demand-sweep.php
php platform/bin/demand-sweep.php --execute
```

## 11. 第三轮迭代：运营化能力

本轮继续补齐“可运营”能力：

1. **通知中心**：发布、审核、承接、报价、保证金、合同、议价、到期通知写入 `sc_demand_notification`，支持未读/已读、角色广播、Outbox 事件；新增 `/demands/notifications` 页面。
2. **保证金在线支付/退款**：复用 `PaymentIntentService` 与 `sc_trade_payment`，沙箱/微信/支付宝通道创建支付单，支付成功自动确认保证金；需求关闭后退款，写 `sc_demand_deposit_payment` 与 Trace。
3. **需求模板**：发布方把需求保存为 `sc_demand_template`，发布表单可从模板预填标题、规格、品质、价格和物料行。
4. **多轮议价**：买家对报价还价，供应商接受/拒绝/反报价，写 `sc_demand_negotiation` 并进入 Trace；支持轮次记录。
5. 新增路由：

```text
GET  /demands/notifications
POST /demands/notifications/read
POST /demands/notifications/read-all
POST /demands/template
POST /demands/negotiate/counter
POST /demands/negotiate/respond
POST /demands/deposit/pay
POST /demands/deposit/refund
```

新增迁移：

```text
096_demand_operations.sql
  sc_demand_notification
  sc_demand_template
  sc_demand_negotiation
  sc_demand_deposit_payment
```

依赖支付表 `077_payment_intent.sql`、合同表 `075_contract.sql`。

## 12. 第四轮迭代：P0 收口

本轮完成三件 P0 收口能力：

1. **报价版本化**：新增 `sc_demand_quote_version`。首报为 v1；议价接受后生成 v2 并保留 v1；旧版本置 `superseded`。合同金额取最新 active 版本，详情展示版本链。
2. **保证金回调/对账/台账**：
   - 新增 `sc_demand_deposit_callback` 与 HMAC 回调接口 `POST /demands/deposit/callback`；
   - 回调校验 provider/event_id 幂等、签名、金额、支付单状态；
   - 支付/退款写 `sc_demand_deposit_payment`；
   - 支付与退款记账到 `ledger_voucher/ledger_entry`（借：支付机构备付金 / 贷：应付账款-卖家，退款反向）；
   - 新增 `bin/demand-deposit-reconcile.php` 三方对账，只读报告，不自动修数据。
3. **通知外发 + 偏好中心**：
   - `sc_demand_notification_pref` 保存邮箱、手机号、IM Webhook 和开关；
   - 站内通知为事实源，Outbox 分发邮件/短信/IM；
   - `NotificationTemplate` 新增 `demand_notice` 与 `im` 渠道；
   - 新增 `bin/demand-notify-worker.php`，通过 `DEMAND_NOTIFY_WEBHOOK` 通用网关发送，未配置时明确报告 `gateway_not_configured`，不伪造发送。

新增路由：

```text
POST /demands/deposit/callback   保证金渠道回调（HMAC，不走登录/CSRF）
POST /demands/notifications/prefs 通知偏好保存
```

新增迁移：

```text
097_demand_p0_hardening.sql
  sc_demand_quote_version
  sc_demand_deposit_callback
  sc_demand_notification_pref
```

运维命令：

```text
php platform/bin/demand-deposit-reconcile.php
php platform/bin/demand-notify-worker.php --dry-run
php platform/bin/demand-notify-worker.php --limit=50
```

## 13. 第五轮迭代：金额统计与财务生态融合

本轮完成“需求金额统计 + 需求财务桥”：

1. **单需求金额**：`sc_demand_profile.estimated_total = Σ(数量 × 目标单价)`；列表/详情同时展示物料目标合计与打包价。
2. **全部需求合计**：需求中心顶部汇总条展示当前视图的需求数、物料目标合计、打包价合计、单需求均值；列表增加金额汇总表并带合计行。
3. **财务桥**：新增 `sc_demand_finance`，按需求聚合：
   - 需求预算 `demand_amount`
   - 打包价 `package_amount`
   - 合同金额/合同号
   - 订单数与订单金额
   - 保证金应缴/已确认/已退
   - 状态：`draft / contracted / ordered / settled`
4. **财务系统整合**：
   - 需求详情增加“财务视图”；
   - 新增 `/demands/finance` 财务桥页面，汇总 KPI + 明细；
   - 一键同步需求财务；
   - 入口直连既有 `/finance/statements`、`/finance/settlements`、`/finance/reconciliation`、`/finance/invoices`；
   - 合同生成、报价、保证金确认、关闭需求后自动回写财务桥。
5. 新增路由：

```text
GET  /demands/finance
POST /demands/finance/sync
```

新增迁移：

```text
099_demand_finance.sql
  ALTER sc_demand_profile ADD estimated_total
  CREATE sc_demand_finance
```

## 14. 第六轮迭代：供应商匹配 v2

本轮执行“供应商匹配 v2”建议：

- 料号覆盖率 40%
- 在售库存覆盖 20%
- 报价竞争力 20%
- 供应商评分 10%
- 交期 10%
- 输出 0–100 匹配分、分项得分、库存数量、需求数量、可解释原因；
- 旧目录字段缺失时自动回退基础匹配，不影响需求中心可用性。

页面展示：

```text
匹配分 / 供应商评分 / 交期 / 料号覆盖 / 库存覆盖 / 报价偏差
```

## 15. 第七轮迭代：效率三件套

本轮执行推荐的“最快产生价值”三件事：

1. **批量导入需求**
   - 支持粘贴 CSV / 上传 CSV / 原生 XLSX（Excel 直接上传）；
   - 标准 XLSX 模板下载；
   - Excel 日期序列号自动转换；
   - 一行一条物料，相同“需求标题”自动合并为一条需求；
   - 先预览、确认后写入；失败行回执；
   - 写入 `sc_demand_import_batch` / `sc_demand_import_item`；
   - 支持按批次回滚未审核需求（只取消状态，不删除数据）。

2. **报价与授标建议 + 授标执行**
   - 综合评分：价格 50% + 交期 20% + 供应商评分 20% + 有效性 10%；
   - 输出最低价、最快交期、综合最优、风险提示；
   - 人工确认后生成合同草稿 + 授标订单 + RFQ 授标状态；
   - 支持按物料行拆单授标：多供应商、多合同、多订单、行级分配审计；
   - 不自动授标。

3. **平台级需求经营驾驶舱**
   - 需求总数、审核通过、待审、公开中、关闭；
   - 需求预算、打包价、报价数、承接数；
   - 合同数/合同额、订单数/订单额、需求→合同转化率；
   - 需求转化漏斗、每日趋势、品类分布、最新需求；
   - 支持日期/品类/审核状态筛选；
   - 支持导出 CSV；
   - 仅 admin 可见。

4. **推荐引擎**
   - `DemandRecommendationService` 基于真实指标（需求量、报价覆盖、合同转化、导入/拆单使用量）对候选迭代做商业/技术/体验三维评分；
   - CLI：`php platform/bin/demand-recommend.php [--json]`；
   - 推荐只排序、不自动执行。

新增路由：

```text
POST /demands/import
POST /demands/import/preview
POST /demands/import/rollback
GET  /demands/import/template
POST /demands/award
POST /demands/award/split
GET  /demands/dashboard
GET  /demands/dashboard/export
```

新增迁移：

```text
100_demand_import.sql
  sc_demand_import_batch
101_demand_import_items.sql
  sc_demand_import_item
102_demand_split_award.sql
  sc_demand_award_allocation
```

## 16. 第八轮迭代：反馈学习 + 财务多单匹配

1. **匹配反馈学习**
   - `sc_demand_recommendation_event` 记录曝光/点击/承接/报价/授标；
   - 推荐曝光按“需求+供应商+用户+日期”幂等；
   - 供应商反馈分进入匹配 v2：反馈权重 15%；
   - 驾驶舱展示曝光→承接→报价→授标转化；
   - 用反馈分排序，不改变人工决策权。

2. **财务多单匹配**
   - `sc_demand_finance_match` 对每个需求核对：
     - 需求预算
     - 合同金额
     - 订单金额
     - 支付金额
   - 输出 `matched / mismatch / incomplete` 与差异说明；
   - 财务页面展示多单匹配结果；
   - 只读核对，不自动修改账单。

3. **导入批次批量编辑**
   - 批次页展示导入明细；
   - 支持统一修改标题、品类、截止日；
   - 仅修改待审/待补充需求；
   - 已审核/已授标自动跳过；
   - 写 Trace 与审计。

新增路由：

```text
POST /demands/import/batch/update
```

新增迁移：

```text
103_demand_feedback_match.sql
  sc_demand_recommendation_event
  sc_demand_finance_match
```

## 17. 第九轮迭代：推荐实验 + 账单发票闭环

1. **推荐点击与权重 A/B**
   - 推荐卡片新增“关注该推荐”，记录 `click`；
   - `sc_demand_match_assignment` 记录用户权重分组；
   - A/B 两套权重 profile；
   - 曝光 metadata 记录 variant；
   - 匹配反馈统计曝光→点击→承接→报价→授标。

2. **账单 / 发票闭环**
   - `sc_demand_billing`：订单生成账单；
   - 账单状态：`draft → issued → paid`；
   - 财务/平台可开票、登记发票号/抬头/税号；
   - 同步 `sc_trade_payment` 支付金额；
   - 需求财务页展示账单、发票、支付状态；
   - 与多单匹配、财务桥共用金额口径。

3. **导入批次批量编辑**
   - 批次明细页；
   - 统一修改标题、品类、截止日；
   - 仅更新待审/待补充；
   - Trace `import_batch_updated`；
   - 导入回执支持回滚。

新增路由：

```text
POST /demands/recommend/click
POST /demands/billing/issue
POST /demands/billing/invoice
POST /demands/billing/sync
POST /demands/import/batch/update
```

新增迁移：

```text
104_demand_experiment_billing.sql
  sc_demand_match_assignment
  sc_demand_billing
```

## 18. 第十轮迭代：逐条编辑 + AR/AP + 自动调权

1. **导入逐条编辑与差异预览**
   - 批次内逐条编辑标题/品类/截止日；
   - 先预览 old → new，差异确认后写库；
   - 仅待审/待补充可编辑；
   - 保留统一批量更新入口。

2. **应收/应付子账**
   - `sc_demand_receivable` / `sc_demand_payable`；
   - 账单自动生成 AR/AP；
   - 支持部分收款、退款/红冲、应付付款；
   - 状态：open / partial / settled / overdue / void；
   - 交易流水 `sc_demand_finance_txn`。

3. **A/B 自动调权**
   - `sc_demand_match_config` 保存当前生效 variant；
   - `stats()` 按 variant 统计曝光/点击/承接/报价/授标；
   - `autoTune()` 样本达标后按多维得分切换；
   - CLI：`php platform/bin/demand-match-tune.php [--execute]`；
   - 驾驶舱展示 A/B 实验表。

新增路由：

```text
POST /demands/import/batch/preview
POST /demands/import/batch/apply
POST /demands/ar/receipt
POST /demands/ar/refund
POST /demands/ap/pay
```

新增迁移：

```text
105_demand_ar_ap.sql
  sc_demand_receivable
  sc_demand_payable
  sc_demand_finance_txn
106_demand_match_config.sql
  sc_demand_match_config
```

## 19. 第十一轮迭代：总账、账龄、物料行编辑、统计调权

1. **AR/AP 总账凭证**
   - 收款：借支付机构备付金，贷应收账款；
   - 退款/红冲：反向；
   - 应付付款：借应付账款-卖家，贷支付机构备付金；
   - 使用 `ledger_voucher/ledger_entry`；
   - 新增科目：`1122 应收账款-需求`（缺失时自动创建）。

2. **账龄与催收**
   - 应收按到期日分桶：未到期 / 1–30 / 31–60 / 61–90 / 90+；
   - 财务页展示账龄；
   - 逾期催收通知写入需求通知中心；
   - 路由：`POST /demands/ar/remind`。

3. **逐物料行导入编辑**
   - 批次内物料行编辑：料号/名称/数量/单位/目标单价/到货日；
   - 行级差异预览后确认写库；
   - 自动重算 `estimated_total`；
   - 同步需求财务桥；
   - 路由：
     - `POST /demands/import/batch/lines/preview`
     - `POST /demands/import/batch/lines/apply`

4. **A/B 统计调权**
   - 两比例 z 检验，|z| ≥ 1.96 才允许切换；
   - 支持按品类配置 `active_variant:{category}`；
   - CLI：`php platform/bin/demand-match-tune.php --category=connector [--execute]`；
   - 驾驶舱展示 variant 实验统计。

新增迁移：

```text
105_demand_ar_ap.sql
  sc_demand_receivable
  sc_demand_payable
  sc_demand_finance_txn
106_demand_match_config.sql
  sc_demand_match_config
```

## 20. 第十二轮迭代：发票生命周期 + 支付核销 + 期间结账

1. **发票生命周期**
   - `sc_demand_invoice` 蓝票/红票/作废；
   - 红冲生成负数发票并关联原票；
   - 作废清空账单当前发票号；
   - 禁止重复发票号。

2. **部分退款分摊**
   - `sc_demand_billing_refund`；
   - 退款金额不得超过已支付；
   - 回写账单已支付金额与状态；
   - 财务页面登记。

3. **支付核销**
   - `sc_demand_payment_allocation`；
   - `sc_trade_payment` 按订单号分摊到账单；
   - 支持一张支付单顺序分摊多张账单；
   - 幂等唯一键。

4. **总账试算与期间结账**
   - `sc_ledger_period`；
   - 试算平衡：借方 = 贷方；
   - AR/AP 子账与总账 1122/2202 核对；
   - 期间结账写入 closed；
   - CLI：`php platform/bin/demand-gl-close.php --period=2026-11 [--execute]`。

新增路由：

```text
POST /demands/invoice/red
POST /demands/invoice/void
POST /demands/billing/refund
POST /demands/payment/allocate
POST /demands/gl/close
```

新增迁移：

```text
107_demand_gl_invoice_allocation.sql
  sc_ledger_period
  sc_demand_invoice
  sc_demand_billing_refund
  sc_demand_payment_allocation
```

## 21. 第十三轮迭代：期间锁定、信用控制、自动对账

1. **期间锁定**
   - `PdoLedgerRepository::post()` 自动检查当前会计期间；
   - 已结账期间禁止记账；
   - 反结账申请/审批：
     - 财务发起；
     - 管理员审批；
     - `sc_ledger_reopen_request` 留痕。

2. **信用控制**
   - 发布需求、单笔授标、拆单授标前检查买家信用；
   - 额度不足/存在逾期/账户冻结时阻断；
   - 自动冻结逾期买家；
   - 坏账准备按账龄分桶：
     - 未到期 1%
     - 1–30 天 5%
     - 31–60 天 10%
     - 61–90 天 30%
     - 90+ 天 50%

3. **银行流水自动对账**
   - `sc_demand_bank_statement`；
   - 金额 + 方向匹配 `sc_trade_payment`；
   - 唯一匹配自动核销；
   - 无匹配/多匹配进入差异池；
   - 防止同一支付单重复匹配。

4. **自动化流水线**
   - `DemandAutomationRunner` 一次执行：
     - 逾期信用冻结；
     - 银行流水对账；
     - 支付核销。
   - CLI：
     ```powershell
     php platform/bin/demand-automation.php --buyer=7
     php platform/bin/demand-automation.php --buyer=7 --execute
     ```

新增路由：

```text
POST /demands/gl/reopen
POST /demands/gl/reopen/decide
POST /demands/automation/run
```

新增迁移：

```text
108_demand_automation.sql
  sc_ledger_reopen_request
  sc_demand_credit_event
  sc_demand_bank_statement
```

## 22. 第十四轮迭代：自动化调度、模糊对账、坏账凭证

1. **自动化调度与审计**
   - `sc_demand_automation_run`；
   - 每次运行记录：
     - run_no
     - trigger_type
     - success/failed
     - duration_ms
     - metrics_json
     - error_message
   - 失败自动通知管理员；
   - CLI：
     ```powershell
     php platform/bin/demand-automation-schedule.php --buyer=7 --execute
     ```

2. **银行模糊匹配与差异池**
   - 精确金额匹配；
   - 金额容差 ≤1%、日期窗口 ±3 天；
   - 唯一匹配标记 matched；
   - 无匹配/多匹配进入 `sc_demand_bank_exception`；
   - 差异可分配、处理、关闭；
   - 防止同一支付单重复匹配。

3. **坏账准备自动凭证**
   - `sc_demand_bad_debt_provision`；
   - 按账龄计提；
   - 生成总账凭证：
     - 借 6702 信用减值损失；
     - 贷 1231 坏账准备；
   - 支持冲回凭证；
   - 幂等：同一期间/买家只允许一笔。

新增路由：

```text
POST /demands/bank/assign
POST /demands/bank/resolve
POST /demands/bad-debt/post
POST /demands/bad-debt/reverse
```

新增迁移：

```text
109_demand_automation_schedule.sql
  sc_demand_automation_run
  sc_demand_bank_exception
  sc_demand_bad_debt_provision
```

## 23. 第十五轮迭代：支付宝 / 微信 / 银联模拟支付

### 接口学习结论

| 渠道 | 主流程 | 回调验签 | 关键校验 |
|---|---|---|---|
| 支付宝 | `alipay.trade.page.pay` 电脑网站支付 | RSA2 验签 | `app_id`、`out_trade_no`、`total_amount`、`trade_status` |
| 微信支付 | APIv3 Native/JSAPI 下单 | 平台证书验签 + 回调头签名 | `mchid`、`out_trade_no`、金额、事件类型 |
| 银联全渠道 | 网关支付表单 | 商户证书/签名验签 | `orderId`、`txnAmt`、`respCode` |

参考：
- 支付宝电脑网站支付：<https://opendoc.alipay.com/open/270/105899>
- 微信支付签名验证：<https://pay.weixin.qq.com/doc/global/v3/zh/4012354989>
- 银联全渠道接口规范：<https://open.unionpay.com/>

### 已实现（模拟）

- 统一接口 `PaymentProviderInterface`：
  - create / query / refund / notifyPayload / verifyNotify / parseNotify
- 三个模拟适配器：
  - `MockAlipayProvider`
  - `MockWechatProvider`
  - `MockUnionPayProvider`
- 模拟收银台：
  - 支付宝表单参数 + 签名；
  - 微信 `code_url` + 回调头签名；
  - 银联表单参数 + 签名；
- 支付结果：
  - 模拟成功 → 支付意图 authorize/capture；
  - 自动账单支付回写；
  - 自动应收收款；
  - 回调验签失败拒绝；
  - 模拟失败 → 支付单 failed。
- 退款：
  - 部分退款；
  - 支付意图退款；
  - 账单已支付回写。
- 回调入口：
  ```text
  POST /demands/pay/notify/alipay
  POST /demands/pay/notify/wechat
  POST /demands/pay/notify/unionpay
  ```
- 真实接入预留：
  - `config/payment.php`
  - `PAYMENT_MODE=mock|live`
  - 真实私钥、证书、APIv3 Key 只允许部署环境注入。
- 智能路由：
  - `PaymentRoutingService` 按费率、成功率、失败率排序；
  - 收银台“智能路由”自动选择渠道；
  - 单渠道失败自动切换备用渠道；
  - 验收：支付路由与失败降级可测试。
- 真实支付宝适配器：
  - `LiveAlipayProvider` 已实现电脑网站支付 RSA2 签名、回调验签、查询/退款；
  - `PaymentLiveReadinessService` 检查配置/证书，不输出密钥；
  - CLI：`php platform/bin/payment-live-check.php`；
- 真实微信支付适配器：
  - `LiveWechatProvider` 已实现 APIv3 请求 RSA-SHA256 签名；
  - 平台证书回调验签；
  - AES-256-GCM resource 解密；
  - Native 下单/查询/退款网关请求；
- 真实银联全渠道适配器：
  - `LiveUnionPayProvider` 已实现网关支付表单签名；
  - 后台通知 RSA-SHA256 验签；
  - 查询/退款网关请求；
  - 证书密码只从部署环境读取。
- 渠道切换：
  - `PaymentProviderFactory` 按 `PAYMENT_MODE=mock|live` 选择真实/模拟适配器；
  - 模拟收银台在 live 模式禁止“模拟支付”；
  - 上线前运行 `payment-live-check.php` 检查证书与配置。

新增路由：

```text
POST /demands/pay/create
POST /demands/pay/simulate
POST /demands/pay/refund
POST /demands/pay/notify/{provider}
```

新增迁移：

```text
110_mock_payment_gateway.sql
  sc_payment_gateway_order
  sc_payment_gateway_notify
  sc_payment_gateway_refund
```

## 24. 第十六轮迭代：AI 需求解析

1. **统一 AI 适配器**
   - `RequirementAiProviderInterface`；
   - `MockRequirementAiProvider` 本地规则，离线可用；
   - `LiveRequirementAiProvider` OpenAI 兼容接口；
   - `DemandAiParseService` 按 `AI_MODE` 选择。

2. **解析能力**
   - 标题；
   - 品类；
   - 料号/型号；
   - 数量与单位；
   - 目标单价；
   - 到货日；
   - 交期；
   - 置信度；
   - 待补充警告。

3. **需求中心交互（UI 2.0：标题行工具条 + 业务流指引）**
   - 标题行右侧即工具条：`选择需求文档`（附文件框）+ `AI 解析`，文件选择与解析入口不再分散在表单底部；
   - 标题下方给出业务流方向：`填写或上传 → 解析预览 → 确认发布 → 平台审核 → 供应商承接报价`，
     草稿存在时第 3 步高亮，并提示“草稿确认前不会创建需求 / 文档批次可整批回滚”；
   - 左侧“文字描述（可选）”带字数统计，右侧“上传需求文档”卡片列出格式、上限、自动处理与产出（信息型，不是纯输入指引）；
   - 文档草稿：标题 + `草稿` 徽标 + 置信度/需求/物料行/合并行/待修正 摘要 + 明细表（多需求带“需求”分组列，仅预览前 20 行）；
   - 文本文稿：解析预览表 → 确认发布需求 → 丢弃；
   - 文档草稿只提供「批量发布 N 条需求（可回滚）」：复用需求导入批次
     （`sc_demand_import_batch`），支持同文档重复上传幂等与整批回滚；
   - 交互增强：选择/拖拽文件后按钮显示文件名与大小；提交时按钮进入 loading；进度条（步骤条）实时反映当前阶段。

4. **CLI**
   ```powershell
   php platform/bin/demand-ai-parse.php --text="采购 TE 170364-1 连接器 5000 个，目标价 1.75 元"
   ```

5. **配置**
   ```text
   config/ai.php
   AI_MODE=mock|live
   AI_ENDPOINT / AI_API_KEY / AI_MODEL
   ```
   未配置真实 Key 时明确报错，不伪造大模型结果。

6. **文档草稿入口（AI 面板内批量发布）**
   - `DemandAiDocumentImportService::fromPath()`：磁盘文档 → `DemandDocumentReader` → `DemandImportService::parse()` → AI 草稿（含批量发布所需 `csv_b64`）；
   - `DemandAiParseService::parseDocument()`：结构化结果 → 与文本解析同构的草稿（`source=document`、`groups`、`rows`、`merged`、`errors`、分组标题）；
   - 表单动作：`POST /demands/ai/parse`（multipart，字段 `ai_file`）→ 草稿；
     `POST /demands/ai/publish-batch` → `DemandImportService::import()` 批量发布；
   - 限制与文档导入一致：单文件 ≤8MB、单次 ≤2000 行、单条需求物料 ≤2000 行；
   - 文本文稿仍走 `POST /demands/ai/publish`（单条多行需求），避免把多条需求误合并为一条。

## 25. 验收

```text
php platform/tests/demand-center.php     158 PASS
php platform/tests/demand-center-ui.php  40 PASS
php platform/tests/payment-live.php      14 PASS
php platform/bin/verify.php               全量资产/质量门禁
php platform/bin/release-check.php        release 全量测试
php platform/bin/demand-ai-parse.php      AI 需求解析
php platform/bin/demand-gl-close.php      总账试算/结账
php platform/bin/demand-automation-schedule.php  自动调度
```

部署前执行：

```sql
-- additive only
SOURCE database/073_rfq_quote.sql;
SOURCE database/075_contract.sql;
SOURCE database/077_payment_intent.sql;
SOURCE database/094_demand_center.sql;
SOURCE database/095_demand_iteration2.sql;
SOURCE database/096_demand_operations.sql;
SOURCE database/097_demand_p0_hardening.sql;
SOURCE database/098_notification_im_channel.sql;
SOURCE database/099_demand_finance.sql;
SOURCE database/100_demand_import.sql;
SOURCE database/101_demand_import_items.sql;
SOURCE database/102_demand_split_award.sql;
SOURCE database/103_demand_feedback_match.sql;
SOURCE database/104_demand_experiment_billing.sql;
SOURCE database/105_demand_ar_ap.sql;
SOURCE database/106_demand_match_config.sql;
SOURCE database/107_demand_gl_invoice_allocation.sql;
SOURCE database/108_demand_automation.sql;
SOURCE database/109_demand_automation_schedule.sql;
SOURCE database/110_mock_payment_gateway.sql;
SOURCE database/111_demand_collection.sql;
SOURCE database/112_demand_settlement.sql;
SOURCE database/113_payment_readiness_audit.sql;
SOURCE database/114_payment_certification.sql;
SOURCE database/115_demand_automation_lock.sql;
SOURCE database/116_payment_route_decision.sql;
SOURCE database/117_legacy_part_lifecycle.sql;
SOURCE database/118_legacy_alternative_feedback.sql;
SOURCE database/119_demand_line_standardization.sql;
SOURCE database/120_demand_import_idempotency.sql;
SOURCE database/121_demand_import_mapping.sql;
SOURCE database/122_universal_search_event.sql;
SOURCE database/123_demand_import_job.sql;
SOURCE database/124_demand_import_job_attempts.sql;
SOURCE database/125_demand_import_job_progress.sql;
SOURCE database/126_universal_search_click.sql;
```

在未执行迁移的开发库中，页面会降级到演示视图并在页面提示读取失败；迁移后自动使用真实数据。
