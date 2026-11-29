# 需求发布中心（Demand Center）开发方案与实现

版本：v3.44.0 · 2026-11-29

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
tests/demand-center.php                        repo/service 15 项
tests/demand-center-ui.php                     页面渲染 6 项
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
KPI：公开需求 / 我发布的 / 待审核 / 累计报价
Tabs：需求广场 / 我发布的 / 平台审核（admin）
发布表单：标题、类别、截止日、打包价、币种、规格书 key、规格、品质、最多 3 行物料、补充说明
需求列表：Trace 风格卡片（编号/发布方/类别/截止/报价/信用/摘要）
详情：元信息、规格、品质、需求行、供应商报价、承接列表、Trace 时间线
动作：关闭需求（发布方）、平台审核（admin）、承接/报价（供应商）
```

无内联脚本，全部表单在无 JS 情况下可用；CSS 与现有 `service-panel`/`kpis`/`CuiTable` 体系一致。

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

## 10. 验收

```text
php platform/tests/demand-center.php     17 PASS
php platform/tests/demand-center-ui.php   6 PASS
php platform/bin/verify.php               全量资产/质量门禁
php platform/bin/release-check.php        release 全量测试
```

部署前执行：

```sql
-- additive only
SOURCE database/094_demand_center.sql;
```

在未执行迁移的开发库中，页面会降级到演示视图并在页面提示读取失败；迁移后自动使用真实数据。
