# 商家服务 / 企业服务：市场与服务调研（含开发 Backlog）

> 版本：v1.0 ｜ 日期：2026-11-25 ｜ 范围：`E:\patent-sys\material\platform` 只读调研
> 性质：**调研文档 + 可直接进开发的 Backlog**。本文不改代码、不改数据库、不执行任何删除。
> 对标口径：仅使用行业通行做法（基于常识归纳），**不引用、不编造任何第三方具体数据**；涉及外部市场数字的结论一律标记为"需单独取证"。
> 文中目标值均为**建议值（待业务/财务评审）**，不是承诺。

---

## 0. 一页结论

**结论 1：平台已经"有三样东西"，但没接成"一条旅程"。**
三样东西是：①一条能跑通的交易切片（提报→审核→上架→商城/点评/信用）；②一套真实落库的企业/项目/供应链/跟单/工单表（016–045）；③35 个纯数组领域引擎（RFQ、供应商准入、信用账期、售后、发票、总账、库存计价、多仓分配、物流、对账、订阅、分层……）。
问题不在"缺功能点"，而在**页面是壳、引擎是孤岛、写路径没有租户与权限**。证据见 §2、§8。

**结论 2：P0 不该再写引擎，而是补 6 个旅程断点：**
`开店`（无 store 创建）、`证据链`（KYC 无证件上传/核验/通知）、`组织与权限`（无 merchant/enterprise/approver/supplier 角色，enterprise_id 一律传 0）、`报价—合同—PO`（RFQ 与合同只有引擎/项目内表单，无独立台账与审批）、`结算对账`（结算页仍是 DemoData，无 settlement 写入服务、无发票 UI、无对账差异流程）、`客服运营台`（工单只有用户侧，无分配/回复/关闭/升级）。

**结论 3：服务化收入目前只有"文案 + 引擎"，没有"商品"。**
质检、仓储、拍摄/数据化、代运营、会员、推流、数据订阅这些在业务计划里是收入线（见 `docs/material-platform/README.md` 内部计划），但平台上没有服务目录、服务订单、服务履约与计费，`SubscriptionEngine` 未接线。正确顺序是：先把基础服务可靠的交付出来（SLA 可度量），再把服务做成可售卖 SKU，不要反过来先卖会员。

**结论 4：三条红线必须先处理，否则做越多越难收。**
① 数据隔离：`sc_material_request.enterprise_id` 写死 0（`app/Router.php:430`），企业之间数据不分租户；② 权限：企业物料签核、供应商创建、跟单推进全部只校验"登录"（`app/Router.php:393-443,159-191`），无角色/无审批人/无金额阈值，存在"自己申自己批"；③ 口径混用：`/enterprise`、`/enterprise` 卡片、`/account`、`/seller/settlements`、`/projects` 都是 Demo 数据，与真实库页面并存（见 §2.6）。Demo 与真库混排会让运营和客户都误判"能做"。

**结论 5：对标 B2B 企业服务，我们的差异化不该是"再做一个商城"，而是"可追责的交付服务"。**
行业通行的企业服务分层是：认证准入 → 采购工作台 → 寻源与合同 → 履约协同 → 财务对账与账期 → 客户成功/开放能力。我们能形成差异的是第 4、5 层：批次质检 + 跟单 + 结算对账 + 合同履约留痕；这与平台既有"质检、批次、跟单、信用"资产一致。**不做**资金池、不做无质检非标交易、不做全品类标准品价格战（与既有计划一致）。

**落地顺序（建议）：**
S0 底座（权限/租户/通知/审计，4–5 周）→ S1 商家闭环（开店→认证→上架→结算，6–8 周）→ S2 企业闭环（组织→需求→RFQ→合同→PO→收货，8–10 周）→ S3 服务化收入（服务目录/会员/数据/客服运营台，6–8 周）。

---

## 1. 调研范围与方法

### 1.1 范围

**在范围内：**

- 商家/卖家侧：`/merchant`、`/seller`、`/seller/kyc`、`/seller/listings`、`/seller/images`、`/seller/settlements`、`/shops`、`/shop/{slug}`、`/admin/kyc`、`/admin/credits`、`/admin/commission`、`/admin/listings`；
- 企业侧：`/enterprise`、`/enterprises`、`/enterprises/{id}`、`/enterprise/materials`、`/enterprise/followup`、`/suppliers`、`/projects`、`/projects/{id}`（合同/报价/需求/分配）、`/inventory`、`/finance`、`/orders/{id}`；
- 横切：`/messages`、`/support`、`/customers`、`/leads`、`/analytics`、`/admin/payments`、`/admin/api-tokens`；
- 数据与规则：`database/007–045`、`app/Repository/*`、`app/Domain/*`、`app/Data/*`、`app/Security/*`；
- 文档：`material/platform/docs/*`、`docs/material-platform/*`；
- 对外契约：`api/openapi.json`、`app/Api.php`。

**不在范围内（明确排除）：**

- 旧 `material/`、`website/` 628 个旧页面；`materiel` 库；
- 真实支付通道、税控开票、工商/征信外部核验的商务谈判与资质采购（只留接口边界）；
- 真实数据批量导入与压测（与 `COMMERCIAL-SCALE-SCOPE.md` 一致，作为独立项目）。

### 1.2 方法

1. 读代码与表：页面→路由→仓储→领域类→迁移，逐条对齐"页面显示的"和"数据库真有的"；
2. 读文档并核对：只把"文档写了且代码/表存在"记为已具备；只有文档的记为规划；
3. 实跑离线测试（SQLite 内存，不连 MySQL、不写生产库），作为可复现证据；
4. 对每个断点标注证据文件与行号，便于开发直接核查；
5. 对标部分只用"行业通行服务分层"这一常识框架，不引用外部数字。

**本次实跑结果（2026-11-25，PHP 8.4.3）：**

| 测试 | 结果 | 覆盖的商家/企业能力 |
|---|---|---|
| `tests/merchant-kyc.php` | PASS 9 / FAIL 0 | KYC 提交、重复提交回 pending、审核状态机、保证金校验、多店独立 |
| `tests/enterprise-material-flow.php` | PASS 10 / FAIL 0 | 物料申请→签核→采购、重复采购拒绝、空料号拒绝 |
| `tests/supply-followup.php` | PASS 12 / FAIL 0 | 8 阶段跟单、事件、通知、逾期、推进、空值拒绝 |
| `tests/enterprise-scale.php` | PASS 17 / FAIL 0 | 企业名录/详情、游标分页、待审→激活、成员角色、非法类型拒绝 |
| `tests/service-ticket.php` | PASS 13 / FAIL 0 | 工单创建/回复/状态/分配字段、非法类型拒绝 |

> 这 5 个测试证明"单点能力存在"，不代表"旅程闭环"。例如物料申请签核测试通过，但页面/路由层没有审批人权限，也没有审计（见 §5.2）。

### 1.3 术语与角色（本文统一口径）

| 角色 | 定义 | 现在代码里有没有 |
|---|---|---|
| 商家（merchant） | 入驻平台、开店铺、卖货的经营主体（企业或个体） | 有 `store/merchant_profile/merchant_kyc` 表与卖家页；**无 merchant 角色**（`Rbac` 只有 seller） |
| 卖家（seller） | 商家在平台的操作账号 | 有 `seller` 角色与 `/seller/*` |
| 供应商（supplier） | 给平台/企业供货的上游，不等于商家 | 有 `sc_supplier` 表与 `/suppliers` 页；**无供应商账号/门户** |
| 企业买家（enterprise buyer） | 以企业为主体采购的组织用户 | 有 `sc_enterprise/member` 表与名录；**无 enterprise 角色、无企业工作台** |
| 采购员（purchaser） | 企业内发起需求/询价/下单的人 | 无 |
| 审批人（approver） | 企业内签核合同/申请/超预算的人 | 无（任何登录用户都能点"批准"） |
| 平台运营（ops） | 审核 KYC/提报/合同、处理异常 | 有 `admin`（`admin.view` 通配） |
| 客服（agent） | 处理工单、SLA、升级 | 无角色、无客服台 |
| 财务（finance） | 结算、开票、对账、放款 | 有 `finance` 角色，但页面能力仅只读汇总 |

### 1.4 证据等级

- **A（代码 + 测试/实测）**：可直接视为已具备；
- **B（代码存在、无测试）**：能用但未验证，进 Backlog 前先补测试；
- **C（只有文档/计划/引擎未接线）**：属于"设计资产"，不是能力；
- **D（推断）**：明确标注，供决策参考。

---

## 2. 现状盘点

### 2.1 规模与资产（客观数字）

| 项 | 数量 | 说明 |
|---|---:|---|
| 页面（`views/pages/*.php`） | 51 | 四端布局（buyer/seller/admin/ops+auth） |
| 路由 GET（页面级） | 50+ | `app/Router.php` 中 50 余条视图路由 |
| 迁移（`database/0xx_*.sql`） | 38 | 007–045（缺 030），另有 `dev-schema.sql` |
| 领域类（`app/Domain`） | 27 | 定价/佣金/订单/结算/状态机/信用评分等 |
| 仓储（`app/Repository`） | 37 | 绝大多数 PDO 实现，含 SQLite/MySQL 双轨测试 |
| 领域引擎（`app/Data`） | 35 | 纯数组输入输出、不访问数据库 |
| 测试（`tests/*.php`） | 104 | 含离线、live 守卫、HTTP/CLI |
| 版本 | 1.53.0（`VERSION`） | `CHANGELOG` 已到 1.54.0（客户服务中心），存在版本号漂移 |

### 2.2 商家侧能力矩阵（有 = 代码+表；壳 = 页面在但演示数据/无写入）

| 能力 | 入口 | 数据/实现 | 状态 | 缺口 |
|---|---|---|---|---|
| 入驻介绍 | `/merchant` | 纯静态营销页，4 步流程文案（`views/pages/merchant.php`） | 壳 | 无真实申请入口，仅跳 `/seller/kyc`；卡片写死 `/shop/hqb-industrial` |
| 企业认证/KYC | `/seller/kyc`、`/admin/kyc` | `merchant_kyc` 表 + `PdoMerchantKycRepository` + 双端页面 | **A（9 PASS）** | 证件无上传（页面自认"占位"）、无 OCR/工商核验、无审核通知/审计、无 SLA、无驳回模板 |
| 开店 | 无 | `store` 表 + `PdoStoreRepository::setStatus` | 无 | **无 store 创建/开通流程**，只能靠 seed/测试造店；无店铺资料维护 |
| 商家协议 | `/seller/kyc` 勾选框 | `merchant_kyc.agreement_version/agreement_signed_at` | 部分 | 无协议正文页、无版本管理、无签署主体/IP/时间留痕 |
| 保证金 | `/seller/kyc` 金额字段 | `merchant_kyc.deposit_amount` | 部分 | 无规则（按类目/风险）、无缴纳/冻结/退还/扣罚 |
| 商家成员/角色 | 无 | 无 | 无 | 无法给运营/财务/客服开子账号；`MerchantContext` 只认单一 seller |
| 物料提报 | `/seller/listings/new`、`/seller/listings` | `PdoListingWriter`（事务+幂等+`audit_log`）+ `PdoSellerListingRepository` | **A** | 表单本身是写死的演示字段（`views/pages/seller.php`），无草稿保存/类目属性模板/批量导入 |
| 提报审核→上架 | `/admin/listings` | `PdoListingReview`（事务+`listing_review`+`audit_log`） | **A** | 无审核通知、无上架前置校验（KYC 未过也能上架）、无审核 SLA |
| 商品/店铺展示 | `/shops`、`/shop/{slug}` | `PdoStoreRepository` + 点评/信用/趋势 | **A** | 无店铺装修/政策配置（MOQ/交期/退换/发票）、无收藏/关注 |
| 点评/信用 | 详情页、`/shop`、`/admin/credits` | `008_reputation` 全套 + 申诉/隐藏/重算 | **A** | 信用未参与搜索排序/佣金折扣（`PartyTiering` 未接线） |
| 佣金规则 | `/admin/commission` | `commission_rule` 版本化 + 试算 | **A** | 仅类目+卖家类型+日期；无商家维度/活动叠加/分层折扣；不生成结算 |
| 结算/发票 | `/seller/settlements` | **`DemoData::settlements()`**（页面写死金额） | 壳 | `settlement/settlement_line` 无写入服务；开票按钮无逻辑；无对账单导出/差异流程 |
| 卖家财务 | `/finance?as=seller` | `PdoFinanceRepository` 读 `sales_order/settlement` | B | 需 `sc_enterprise.org_id` 绑定（无绑定 UI）；`sales_order/settlement` 无生产写入 |
| 商家服务/客服 | `/support` | `045` 工单表 + 用户侧页面 | B（13 PASS） | 无客服运营台（分配/回复/关闭/SLA 看板），`setStatus()` 无路由 |

### 2.3 企业侧能力矩阵

| 能力 | 入口 | 数据/实现 | 状态 | 缺口 |
|---|---|---|---|---|
| 企业名录/详情 | `/enterprises`、`/enterprises/{id}` | `sc_enterprise` + `PdoEnterpriseRepository`（游标分页、搜索、指标） | **A（17 PASS）** | 仅公开档案；无入驻/审核/成员/角色 UI；`createPending/setStatus/addMember` 只在测试用 |
| 企业采购工作台 | `/enterprise` | **DemoData**（KPI/订单写死）；"合同与账期"卡片指向 `/service` | 壳 | 无真实 KPI、无待办、无工作台 |
| 企业物料流程 | `/enterprise/materials` | `040` 三表 + `PdoEnterpriseMaterialRepository` | **A（10 PASS）** | `enterprise_id` 传 0；签核无审批人/权限/阈值；无 `audit_log`；采购无供应商选择/无 PO/无收货 |
| 供应链跟单 | `/enterprise/followup` | `043` 三表 + 8 阶段 + 事件 + 站内通知 | **A（12 PASS）** | 跟单与 PO/订单不联动（手工建）、通知 `recipient_user_id` 为空、无外部渠道、无逾期升级 |
| 供应商档案/资质 | `/suppliers` | `025` + `PdoSupplierRepository/SupplierService` | B | 只有新增与资质录入；无准入评审、暂停/恢复/拉黑动作 UI、无绩效、无供应商账号 |
| 供应商准入规则 | 无 | `SupplierQualification`（32 PASS，纯引擎） | C | 未接页面/仓储 |
| 需求/BOM/报价/匹配/缺口/预测/分配 | `/projects`、`/projects/{id}` | `PdoSupplyChainRepository` + `SupplyChainService` | B | 页面可用；`/projects` 首页与 `/supply-chain` 仍是演示数据；报价为单行录入，无 RFQ |
| RFQ/询价/比价/授标 | 无 | `RfqEngine`（85 PASS，纯内存） | C | **无 RFQ 表、无页面、无受邀供应商报价入口、无授标结果落库** |
| 合同 | `/projects/{id}` 表单 | `022` `sc_contract` + `PdoSupplyChainRepository::saveContract` | B | 无全局合同台账、无审批、无电子签、无履约跟踪；`status` 永远 `draft`；与 `004` 的 `contract` 表重复 |
| 采购单/收货/三单匹配 | 无 | 无 `purchase_order`/`receipt` 采购侧表（`004.receipt` 是销售收货） | 无 | PO、到货、对账基础单据缺失 |
| 库存 | `/inventory` | `044` 预测表 + `InventoryForecastEngine` | B | 只有预测；无出入库/调拨/盘点/预留释放 UI |
| 质检 IQC | `/qc/{id}`（listing 质检） | `qc_task/qc_report` + `sc_inspection` 表 | 部分 | IQC 未绑定 PO/批次；无让步接收/复检/CAPA |
| 财务/对账 | `/finance`、`/admin/payments` | 只读汇总 + 沙箱支付/退款 + `PaymentReconciliation` 引擎 | 部分 | 无发票 UI、无 AR 账龄 UI、对账差异无处理流程 |
| 信用/账期 | 无 | `CreditTermsEngine`（129 PASS，纯引擎） | C | 无额度/账期维护、无逾期看板、无冻结/解冻动作 |
| 客户/商机/线索 | `/customers`、`/leads` | `024/039` + 仓储 | B | 与采购/订单/合同未打通（商机赢单不生成合同/订单） |
| 企业 API/EDI | `/developers` 文案 + `openapi.json` | `Api.php` 实际实现 11 个路径（10 组，含 `categories/{slug}/parts`） | 部分 | **OpenAPI 声明的 `/api/v1/enterprises`、`/api/v1/finance/summary`、`/api/v1/integration/*` 在 `app/Api.php` 中不存在**（契约漂移） |

### 2.4 横切能力

| 能力 | 现状 | 评价 |
|---|---|---|
| 消息中心 | `041/042`：一对一/群聊、轮询、撤回、软删、置顶/免打扰/归档/离开（12+ PASS） | **A**，可直接承载业务通知 |
| 工单 | `045`：用户提交/回复、SLA 截止、超时计算 | B，缺运营台 |
| 权限 | `Rbac` 仅 buyer/seller/qc/finance/admin；`admin` 通配 | 不足，缺商家/企业/审批/供应商/客服角色 |
| 租户隔离 | `MerchantContext` 仅 seller 且有 demo 兜底；企业侧无 `enterprise_id` 过滤 | 不足，企业数据不隔离 |
| 审计 | 仅 listing 提报/审核、点评审核写 `audit_log` | 不足，KYC/签核/合同/供应商/结算均无审计 |
| 幂等 | `idempotency_key` + `PdoListingWriter` + 沙箱支付 | 部分，新写路径未统一 |
| 状态机 | `StateMachine` 6 实体（订单/结算/质检等） | 有，但企业/合同/供应商生命周期未接 |
| 支付 | 沙箱支付/分账/退款 + 内存 `PaymentService`/`LedgerService` | 沙箱可演练，生产未接 |
| 对账 | `PaymentReconciliation` 引擎 + 沙箱页面 `reconcile()` | 部分，差异无处理闭环 |
| 安全 | CSRF 全写路径、CSP/安全头、Argon2id（DB auth）、API Token+限流 | 基本具备；写路径缺权限点 |
| 可观测 | `MetricsRegistry`/`AuthTrail`/`Health`/`manifest` | 引擎级可用，未接业务指标 |

### 2.5 纯数组领域引擎（35 个，必须复用，不要重写）

> 它们都有测试，但**只有少数已接线**：`InventoryForecastEngine`（`/inventory`）、`AnalyticsSnapshot`（`/analytics`）、`BuyerCrmService`（`/customers`，Domain 层）；**下面这些营销/服务关键引擎目前仅被测试与 `bin/verify.php` 引用，尚未接入任何页面或写路径**。这是"避免重复建设"的核心清单。

| 引擎 | 文档/测试 | 可承接的服务 | 当前接线 |
|---|---|---|---|
| `RfqEngine` | `RFQ-SYSTEM.md`，85 PASS | RFQ 创建/邀请/截止/报价校验/比价/授标 | 未接线 |
| `SupplierQualification` | `SUPPLIER-QUALIFICATION.md`，32 PASS | 供应商准入评审/暂停恢复/黑名单 | 未接线 |
| `CreditTermsEngine` | `CREDIT-TERMS-SYSTEM.md`，129 PASS | 授信、账期、AR 账龄、冻结建议 | 未接线 |
| `AfterSalesService` | `AFTER-SALES-SYSTEM.md`，84 PASS | RMA/退货/换货/退款/重新上架费 | 未接线（无表） |
| `InvoiceTaxEngine` | `SYSTEM-AUDIT.md`；`tests/invoice-tax-engine.php` | 发票开具/红冲/三单核对 | 未接线 |
| `GeneralLedger` | `GENERAL-LEDGER.md`，75 PASS | 复式记账/试算/报表 | 未接线 |
| `PaymentReconciliation` | `PAYMENT-SYSTEM.md` | 支付/结算/退款对账差异码 | 未接线 |
| `InventoryValuation` | `INVENTORY-VALUATION.md`，41 PASS | FIFO/移动加权成本 | 未接线 |
| `WarehouseAllocator` | `WAREHOUSE-SYSTEM.md` | 多仓分配/预留建议 | 未接线 |
| `ShipmentTracker` | `LOGISTICS-SYSTEM.md` | 运单状态机/轨迹/SLA | 未接线 |
| `SubscriptionEngine` | `SUBSCRIPTION-MEMBERSHIP.md`，11 PASS | 会员计划/席位/升级降级 | 未接线 |
| `PartyTiering` | `PARTY-TIERING.md`，27 PASS | 买家/卖家分层与权益 | 未接线 |
| `CostModel` | CHANGELOG 1.53.0 | 到岸成本/毛利/TCO | 未接线 |
| `EnterpriseSearchIndexer` | CHANGELOG 1.35.0，47 PASS | 企业/商品增量索引 | 未接线 |
| `ProjectTaskBoard`/`DataConsistencyChecker`/`ReadWriteRouter`/`ShardRouter`/`CircuitBreaker`/`VersionedCache`/`ArchivePlanner`/`DataTierPlanner`/`DegradationManager`/`MetricsRegistry`/`AccessControl`/`TenantGuard`/`AuditTrail`/`SecretBox`/`BackpressureQueue`/`ApiGateway`/`PricingEngine` 等 | CHANGELOG 1.36–1.54 | 基础设施与数据能力 | 多数未接线 |

**结论：** 任何"再写一个 RFQ/供应商评分/账期/发票/对账"的方案都应被否决，先接线。

### 2.6 Demo 页与真库页混排清单（对外演示/内部评估时最容易误判）

| 页面 | 数据来源 | 风险 |
|---|---|---|
| `/enterprise` | `DemoData::orders()` + 写死 KPI（`views/pages/enterprise.php:3,20-23,42`） | 客户会以为有合同审批、年度采购额 |
| `/enterprise` → "合同与账期" | 指向 `/service` | 点击无功能 |
| `/seller/settlements` | `DemoData::settlements()`（`views/pages/settlement.php:3`） | 卖家会以为有结算单/发票/对账 |
| `/account` | `DemoData::orders()`（`views/pages/account.php:3`） | 买家会以为有订单列表 |
| `/orders/{id}` | 会话内存 `OrderStore`，否则 `DemoData` | 刷新即消失 |
| `/projects`、`/supply-chain` | 写死数字（`views/pages/projects.php:14,31-37`；`supply-chain.php:11-39`） | 项目/库存/品质"看板"实为样例 |
| `/seller/listings/new` | 表单字段写死 TE 170364-1/¥18.50（`views/pages/seller.php:10-23`） | 提报内容与用户输入无关 |
| `/admin/orders` | `DemoData` | 运营后台无真实订单列表 |
| `/bom`、`/bom/{id}`、`/quote` | `DemoData` | BOM/报价是样例 |

> 建议：在页面上统一加"演示数据"标记，或在 Sprint 0 建立"页面数据源清单"评审，禁止新增 Demo 页。

---

## 3. 商家旅程（入驻 → 认证 → 店铺 → 商品 → 成交 → 结算 → 客服 → 成长）

### 3.1 旅程表

| # | 阶段 | 用户目标 | 现有入口 | 现有数据流 | 断点（证据） |
|---|---|---|---|---|---|
| M1 | 了解入驻 | 知道要交什么、多久、多少钱 | `/merchant` 静态页 | 无 | 只有文案；"开始认证"直接跳 KYC，跳过开店（`merchant.php:4-14`） |
| M2 | 开店申请 | 建店铺主体 | 无 | 无 | **无 store 创建流程**；运营只能暂停/激活已有店（`admin-credits.php:37-40`） |
| M3 | 认证/KYC | 提交执照与联系人 | `/seller/kyc` | `merchant_kyc` 落库（事务外单条 UPDATE） | 无证件上传、无 OCR/工商核验；无审核通知/审计/SLA；演示卖家固定第一个 active 店（`MERCHANT-KYC.md` 边界） |
| M4 | 协议/保证金 | 签协议、交保证金 | 勾选框 + 金额字段 | 字段落库 | 无协议正文/版本/签署留痕；保证金无缴纳与冻结（`seller-kyc.php:46,48`） |
| M5 | 开店经营 | 维护店铺与账号 | 无 | 无 | 无店铺资料、logo/banner、结算账户、开票信息、子账号 |
| M6 | 商品提报 | 提物料、参数、库存、图片 | `/seller/listings/new` | `material+listing` 事务+幂等+审计 | 表单写死；无草稿；无类目属性校验；无批量导入 |
| M7 | 审核上架 | 通过后可见 | `/admin/listings` | `listing_review+audit_log` | 无通知；无 KYC/资质前置；无 SLA/超时提醒 |
| M8 | 曝光/询价 | 被买家找到、收到询价 | `/shops`、`/shop/{slug}`、`/messages` | 店铺/点评/信用 + 站内信 | 无搜索排序权重（信用/交付未参与）；无询价单（RFQ）承接；买家只能"联系"私信 |
| M9 | 报价/成交 | 报价→订单 | `/quote`（Demo）、`/orders/{id}`（内存/Demo） | `OrderService`（内存）+ 沙箱支付 | **无真实报价单、无订单落库、无合同**；成交流程不可用 |
| M10 | 履约 | 发货、物流、签收 | 无（`qc/pda` 演示） | `shipment` 表存在但无代码 | 无发货单/物流/签收；`ShipmentTracker` 未接线 |
| M11 | 结算 | 看结算单、对账、开票、回款 | `/seller/settlements`（Demo） | `DemoData`；真实 `settlement` 只读 | 无 settlement 写入、无发票、无对账差异、无放款 |
| M12 | 售后 | 退换/退款/纠纷 | `/orders/{id}` 按钮（无逻辑） | `AfterSalesService` 引擎 | 无 RMA 表/页面；退款仅沙箱 |
| M13 | 客服 | 提工单、追问、看进度 | `/support` | `045` 工单 | 无客服回复/分配/关闭台；SLA 只计算不预警 |
| M14 | 成长 | 提额、降佣、拿流量、开会员 | 无 | `PartyTiering`/`CommissionCalculator`/`SubscriptionEngine` | 分层权益、会员套餐、流量位均未接线；信用分不进佣金 |

### 3.2 现状旅程时长（可度量项）

| 指标 | 现在能不能算 | 说明 |
|---|---|---|
| 入驻提交→KYC 审核时长 | 能（`merchant_kyc.created_at/reviewed_at`）但页面未展示 | 建议做成审核台 SLA 列 |
| KYC 一次通过率 | 部分（需加 `resubmit_count` 才能算"首次"） | 现在只能看 rejected 数 |
| 开店→首次上架时长 | **不能** | 无 store 创建时间与 listing 上架时间关联口径 |
| 提报→审核时长 | 能（`listing.created_at` vs `listing_review`） | 无页面展示/SLA |
| 结算周期（T+n） | 不能 | 结算单无真实生成 |
| 客服首响/解决时长 | 部分（回复表有 `created_at`） | 无客服端入口，无法闭环 |

---

## 4. 企业采购旅程（组织 → 需求 → 寻源 → 合同 → 履约 → 对账 → 续约）

### 4.1 旅程表

| # | 阶段 | 用户目标 | 现有入口 | 现有数据流 | 断点（证据） |
|---|---|---|---|---|---|
| E1 | 企业开通 | 注册企业、认领组织、分配角色 | `/enterprises` 只读 | `sc_enterprise`（pending→active 仅测试） | 无企业入驻表单/审核台；无成员邀请/角色（`PdoEnterpriseRepository::createPending/addMember` 无路由） |
| E2 | 需求归集 | 按项目/部门提需求 | `/projects/{id}` 新增需求；`/enterprise/materials` 物料申请 | `sc_demand`、`sc_material_request` | 企业物料申请 `enterprise_id=0`（`Router.php:430`），不隔离；需求与申请两套入口不互通 |
| E3 | BOM/替代料 | 上传 BOM、找替代 | `/bom`（Demo）、`/projects/{id}` BOM、`/enterprise/materials` 替代料 | `bom/bom_line`、`sc_alternative` | BOM 在 `bom` 表未挂 `sc_project`（两套项目模型）；BOM/匹配结果不落 `match_*` |
| E4 | 询价/RFQ | 发起询价、邀请供应商、截止、比价 | 无 | `RfqEngine` 纯内存；`sc_quote` 只有项目内单行录入 | **无 RFQ 单据/页面/受邀报价入口/比价授标落库**；多轮回价、数量拆分不支持 |
| E5 | 授标/定价 | 选定供应商、形成价格 | 无 | 无 | 授标结果无法回写报价状态（引擎只建议）；无审批 |
| E6 | 合同 | 起草、审批、签署、归档 | `/projects/{id}` 表单 | `sc_contract`（status 恒 `draft`） | 无全局台账、无审批、无电子签、无履约跟踪；`004.contract` 重复表未用（`SUPPLY-CHAIN-GAP-ANALYSIS.md`） |
| E7 | 采购下单 | 生成 PO、通知供应商 | `/enterprise/materials` "生成采购单" | `sc_material_procurement`（无供应商选择、无 PO 号、无行明细） | 无 PO 表/单据/审批；不能对供应商发单 |
| E8 | 履约跟单 | 跟踪备料→生产→运输→交付 | `/enterprise/followup` | `043` 8 阶段 + 事件 + 通知 | 手工建单、与 PO/订单不联动；通知不落到人；无外部渠道；逾期不升级 |
| E9 | 收货/质检 | 到货、IQC、让步接收 | 无 | `sc_inspection` 表；`qc_task` 仅 listing | 收货单缺失；IQC 未绑定 PO/批次；无不良代码/复检/CAPA |
| E10 | 对账/发票 | 对账单、开票、三单匹配 | `/finance`（只读）、`/admin/payments`（沙箱） | 只读聚合 + 沙箱支付 | 无对账单、无发票 UI、无 PO-收货-发票三单匹配、无差异挂起流程 |
| E11 | 账期/信用 | 授信额度、账期、逾期管理 | 无 | `CreditTermsEngine` | 无额度维护/逾期看板/冻结解冻；`sc_enterprise.credit_level` 是静态评级 |
| E12 | 供应商管理 | 准入、绩效、分级、淘汰 | `/suppliers` | `sc_supplier` + 资质 | 无准入评审/暂停恢复/拉黑 UI、无绩效评分卡、无供应商账号 |
| E13 | 库存 | 台账、批次、预留、盘点 | `/inventory`（只预测） | `sc_inventory_lot/txn`、`sc_allocation` | 无出入库/调拨/盘点 UI；`002 stock_*` 与 `016 sc_*` 两套台账并存 |
| E14 | 续约/增长 | 年框、复购、扩品类 | 无 | 无 | 无框架协议/目录价/年度计划；无客户成功动作 |
| E15 | 协同 | 消息、文件、变更、审批留痕 | `/messages` | `041/042` | 业务单据不发起会话；审批/变更无群协作；文件只在 listing 图片 |

### 4.2 企业采购"应有的最小闭环"与现状差距

```text
应有：企业开通 → 组织/角色 → 需求/BOM → RFQ（邀请+报价+比价+授标）→ 合同（审批+签署）
     → PO（审批）→ 跟单（自动）→ 收货 → IQC → 对账单 → 发票 → 付款/账期 → 供应商绩效
现状：企业名录(只读) → 物料申请(无租户) → 签核(无权限) → 采购记录(无 PO) → 跟单(手工)
     → 库存预测(无台账) → 财务汇总(只读) → 供应商档案(无准入)
缺口环节：组织/角色、RFQ、合同台账与审批、PO/收货、三单匹配、账期、供应商绩效、协同
```

---

## 5. 服务断点与痛点（7 类，按严重度排序）

严重度：**S1 阻断交易/合规**；**S2 显著增加人工与流失**；**S3 体验/增长**。

### 5.1 准入（S1）

| # | 断点 | 证据 | 影响 |
|---|---|---|---|
| A1 | 无开店流程，店铺只能 seed | `PdoStoreRepository` 无 create；`Router` 无 store 创建路由 | 新商家无法自助入驻，运营手工建店；无法规模化 |
| A2 | KYC 无证据文件 | `seller-kyc.php:48` 明说"占位资料" | 无法做真实审核，合规风险；审核无依据 |
| A3 | 无三方核验与人工复核记录 | `MERCHANT-KYC.md` 边界、`SUPPLIER-QUALIFICATION.md` §6.2 | 假主体/套牌风险；事后无法追溯 |
| A4 | 供应商与商家主体混淆 | `SUPPLIER-QUALIFICATION.md` §6.6；`sc_supplier` vs `merchant_kyc` | 准入结论互相误用，供应商准入等于没做 |
| A5 | 企业入驻/成员无入口 | `enterprise-scale.php` 测试用 `createPending/addMember`，无路由 | 企业客户只能被手工录入，无法自助开通 |

### 5.2 审核（S1）

| # | 断点 | 证据 | 影响 |
|---|---|---|---|
| B1 | 审批无角色/无审批人/无阈值，任何登录用户可批 | `Router.php:420-443`（企业物料签核）、`393-418`（跟单推进）、`159-191`（供应商创建/资质）仅 `Auth::check()`；KYC 审核有 `admin.view`（`Router.php:1088`）但 `admin` 为通配、无细粒度审核岗 | 自己申自己批；内部舞弊；无法审计到岗；KYC 审核权过宽 |
| B2 | 签核无审批链/阈值 | `sc_material_approval` 单 step、无金额规则 | 大额采购无人把关 |
| B3 | KYC 审核无审计、无通知 | `PdoMerchantKycRepository::review` 只 UPDATE；无 `audit_log`/消息 | 审核结果不可追溯；商家不知道结果 |
| B4 | 审核无 SLA/超时提醒/批量 | `admin-kyc.php`、`admin-listings.php` 只有列表与单条按钮 | 审核积压；4h 审核承诺无法度量 |
| B5 | 合同无审批 | `sc_contract` status 默认 `draft`，无 status 变更路由 | 合同不经审批即"存在"，法律与内控风险 |

### 5.3 工具（S2）

| # | 断点 | 证据 | 影响 |
|---|---|---|---|
| C1 | 提报表单硬编码 | `seller.php:10-23` | 商家提报内容不受控；无属性模板/校验 |
| C2 | 无草稿、无批量导入、无图片批传 | `seller.php` 表单；仅单图上传 `seller-images.php` | 大批量商家无法上架，人工成本极高 |
| C3 | 无报价单/RFQ 工具 | `RfqEngine` 未接线；`project-detail.php:225-238` 单行报价 | 采购无法做多供应商比价，只能微信/Excel |
| C4 | 无合同模板/台账检索 | 无 `/contracts` 路由 | 找合同靠翻项目页；无法按供应商/到期日管理 |
| C5 | 无服务目录/报价器 | 无服务 SKU 表/页 | 质检/仓储/代运营无法售卖，只能口头报价 |
| C6 | 无企业/商家看板 | `/enterprise`、`/account` Demo | 客户看不到自己的经营数据，续约无抓手 |

### 5.4 履约（S1）

| # | 断点 | 证据 | 影响 |
|---|---|---|---|
| D1 | 订单不落库 | `OrderService` 内存 + `OrderStore` 会话；`order.php` 读 Demo | 交易无法履约/对账；GMV 不可统计 |
| D2 | 无发货/物流/签收 | `shipment` 表无代码；`ShipmentTracker` 未接线 | 交付过程黑箱，纠纷无证据 |
| D3 | 跟单手工且断链 | `enterprise-followup.php` 手填物料/供应商；`Router.php:402-413` | 跟单覆盖率靠自觉；与 PO/订单脱节 |
| D4 | 无收货/IQC 联动 | `sc_inspection` 无 UI；`qc_task` 绑 listing | 到货质量无记录，退货无依据 |
| D5 | 无库存台账动作 | `/inventory` 只有预测；`supply-chain` Demo | 预留/领料/盘点不可执行，"可用库存"不可信 |

### 5.5 对账（S1）

| # | 断点 | 证据 | 影响 |
|---|---|---|---|
| E1 | 结算页 Demo | `settlement.php:3` | 卖家看不到真实应收，回款争议 |
| E2 | 无 settlement 写入服务 | `SettlementService` 内存；`settlement` 表仅被读取 | 无法生成结算单，佣金规则空转 |
| E3 | 无发票 | `invoice` 表存在；`InvoiceTaxEngine` 未接线；按钮无逻辑 | 企业无法报销/抵扣，B 端成交受阻 |
| E4 | 无三单匹配 | 无 PO/收货单 | 付款无依据，财务不敢付 |
| E5 | 对账差异无流程 | `PaymentReconciliation` 未接线；页面只有差值数字 | 差异靠人查，月结拖延 |
| E6 | 账期/AR 缺失 | `CreditTermsEngine` 未接线 | 大客户无法给账期，或账期无风控 |

### 5.6 协同（S2）

| # | 断点 | 证据 | 影响 |
|---|---|---|---|
| F1 | 业务事件不进消息中心 | 跟单通知写 `sc_followup_notification`（不落 `recipient_user_id`，`PdoSupplyFollowupRepository::notify`） | 通知"发了但没人收到"；无统一收件箱 |
| F2 | 无统一待办 | 各页各自列表 | 审核员/采购员要逐页找待办 |
| F3 | 单据不能发起会话 | `/messages` 独立 | 沟通与单据脱节，证据链断 |
| F4 | 无外部通知渠道 | `SUPPLY-FOLLOWUP.md` 边界 | 供应商不上平台就失联 |
| F5 | 文件/附件不共享 | 仅 listing 图片 | 合同扫描件、图纸、质检报告无归处 |
| F6 | 客服与业务单据不关联 | 工单只有自由文本 | 客诉无法定位订单/合同/批次 |

### 5.7 风控（S1）

| # | 断点 | 证据 | 影响 |
|---|---|---|---|
| G1 | 企业数据不分租户 | `enterprise_id=0`；列表无租户过滤 | 一个企业能看到别家申请/采购 |
| G2 | 无审批权限模型 | 见 B1 | 内控失效，审计不通过 |
| G3 | 信用分不参与交易 | `CreditScoring` 只算展示；`PartyTiering` 未接线 | 信用是"墙上的奖状"，不产生风控价值 |
| G4 | 供应商黑名单不可执行 | `SupplierQualification` 未接线；RFQ 引擎黑名单仅入参 | 黑名单供应商仍可被邀请/下单 |
| G5 | 无交易异常监测 | `RiskRegister` 仅文档；`MetricsRegistry` 未接业务 | 刷单/自买自卖/异常退款无法发现 |
| G6 | 无主体一致性校验 | 商家/供应商/企业三套主体 | 同一实控人多壳套补贴/刷信用 |
| G7 | 写路径缺审计与幂等 | 除 listing/点评/沙箱外，多数写路径无 `audit_log` | 争议时无法举证；重复提交可能重复建单 |

---

## 6. 对标 B2B 平台企业服务（常识归纳，不含外部具体数据）

> 本节只归纳"行业通行的能力分层与做法"，不引用任何第三方统计数字；如需市场规模的对外表述，须另做取证并由法务/财务复核。

### 6.1 行业通行的六层企业服务

| 层 | 服务内容 | 客户为什么付费/留下 | 我们的现状 |
|---|---|---|---|
| L1 身份与准入 | 企业认证、KYC、资质、协议、保证金、主体核验 | 信任与合规，是交易前提 | KYC 半成品；无开店、无核验 |
| L2 采购工作台 | 组织/角色、需求、预算、审批、目录价、年框 | 把零散采购变成可管理流程 | 仅物料申请（无租户/无审批链） |
| L3 寻源与合同 | RFQ、多轮报价、比价、授标、合同、电子签 | 降本可证、条款可控 | 引擎有、流程无 |
| L4 履约协同 | PO、交期、跟单、物流、收货、质检、异常 | 交付确定性，减少催货 | 跟单有（手工）、无 PO/收货 |
| L5 财务与信用 | 对账单、发票、账期、授信、对账差异、结算 | 现金流与合规凭证 | 佣金规则有；结算/发票/账期无 |
| L6 增长与开放 | 会员、广告/流量、数据服务、API/EDI、客户成功 | 复购与增量收入 | 引擎/计划有，未商品化 |

**判断：** 竞品在同质层（L1/L3 的功能清单）已经卷成"标配"，真正的差异在 L4/L5 的**可度量交付**（时效、质检、对账准确率）。这与平台既有的"批次质检 + 跟单 + 信用"资产最匹配，应集中投入，而不是在 L1 拼字段数量。

### 6.2 取舍（明确不做什么）

| 不做 | 原因 |
|---|---|
| 资金池/二清 | 合规红线；货款走持牌机构分账；平台只记账（与 `06-合规与风险管理.md` 一致） |
| 无质检的非标交易 | 平台立身之本是"对这批货是什么负责"（`docs/material-platform/README.md` 判断 2） |
| 全品类标准品价格战 | 巨头主场；参见 README 判断 1 |
| 再写一套 RFQ/评分/账期/发票/对账 | 引擎已存在且有测试，重复建设只会产生第二套口径 |
| 一次性重写旧站 | 绞杀式迁移，保留回滚 |
| 把 Demo 页当能力对外承诺 | 见 §2.6；会直接损害信任 |

### 6.3 服务成熟度自评（L1–L4）

| 能力 | 现状 | 目标（12 个月） |
|---|---|---|
| 准入 | L1（有字段，无证据链） | L3（文件+核验+协议+保证金+可审计） |
| 采购协同 | L1（有表，无流程） | L3（RFQ+合同+PO+跟单+对账闭环） |
| 履约 | L1（有跟单壳） | L3（自动跟单+物流+IQC） |
| 财务 | L1（只读汇总） | L3（结算单+对账+发票接口+账期风控） |
| 服务商品化 | L0 | L2（服务目录+订阅计费） |
| 开放能力 | L1（API 骨架） | L2（企业 API/EDI + Webhook） |

---

## 7. 优先服务清单（P0 / P1 / P2）

> 每一项都给出"可落地功能"与"指标"。指标定义见 §9；目标值是**建议值**，待评审。

### 7.1 P0（不做就无法真实交易/合规）

| # | 服务 | 可落地功能（本次范围） | 指标 | 对应 Backlog |
|---|---|---|---|---|
| P0-1 | 商家入驻与开店 | 开店申请（企业+店铺+结算信息）、运营审核、store 开通、入驻状态页 | 入驻提交→开店时长；入驻转化率 | MER-01/02/06/12 |
| P0-2 | KYC 证据链 | 证件上传（执照/法人/开户许可/授权书）、预览水印、审核台（筛选/预览/模板/批量/SLA）、结果通知、审计 | KYC 一次通过率；P50/P90 审核时长；超时率 | MER-03/04/07/08/09/10 |
| P0-3 | 商家主体与账号 | 商家角色与成员（owner/admin/运营/财务/客服）、店铺上下文校验 | 越权拦截率；多账号商家占比 | MER-05/13 |
| P0-4 | 商品提报与上架 | 提报表单接真数据（属性模板/阶梯价/库存/草稿）、KYC 前置校验、审核通知 | 提报成功率；上架时长；驳回率 | MER-14/15 |
| P0-5 | 结算与对账 | `settlement/settlement_line` 生成服务、卖家结算页接真库、对账单导出、差异挂起 | 结算单生成时效；差异率；对账时长 | MER-16（P0）+ MER-39（P1 差异处理） |
| P0-6 | 企业组织与权限 | 企业入驻/成员邀请/角色（owner/admin/buyer/approver/viewer）、`enterprise_id` 贯穿、审批链与金额阈值 | 企业建档时长；审批合规率；越权告警数 | MER-02/25/26/27 |
| P0-7 | RFQ 与比价 | `rfq/rfq_line/rfq_invite/rfq_quote` 落库、创建/邀请/截止/报价录入/比价/授标、接 `RfqEngine` | RFQ 响应率；比价覆盖率；授标周期 | MER-28/29 |
| P0-8 | 合同台账与审批 | `/contracts` 全局台账、状态机、审批（金额/类目）、附件、关联项目/供应商 | 合同审批周期；状态准确率 | MER-30/31 |
| P0-9 | PO 与收货 | `po/po_line/receipt/receipt_line`、从合同/申请生成、收货触发入库 | PO 到货及时率；收货准确率 | MER-32 |
| P0-10 | 供应商准入 | 接 `SupplierQualification`：准入/条件通过/拒绝/暂停/恢复/拉黑（人工审批+审计）+ 供应商账号 | 准入周期；黑名单拦截数 | MER-05/33 |
| P0-11 | 统一通知与审计 | 业务事件统一收件箱（KYC/提报/签核/合同/跟单/结算/工单）、写路径审计补齐 | 通知到达率；审计覆盖率 | MER-03/04 |

### 7.2 P1（决定体验与增购）

| # | 服务 | 可落地功能 | 指标 | Backlog |
|---|---|---|---|---|
| P1-1 | 发票与税务接口 | 开票申请→开票→下载/红冲；税控/电子发票 adapter 占位 | 开票时长；退票率 | MER-17 |
| P1-2 | 客服运营台 | 工单池、分配、回复、关闭、SLA 看板、超时升级 | 首响时长；解决时长；SLA 达成率 | MER-18 |
| P1-3 | 跟单自动化 | 由 PO/订单自动建跟单、阶段自动推进、逾期升级工单、外部通知适配器 | 跟单覆盖率；逾期率 | MER-35 |
| P1-4 | 库存台账 | 出入库/调拨/盘点/预留释放 UI，与 PO/收货/工单一致 | 账实一致率；周转天数 | MER-36 |
| P1-5 | IQC 与让步接收 | `sc_inspection` UI、绑定 PO/批次、fail→隔离、复检 | IQC 覆盖率；不良率；复检及时率 | MER-37 |
| P1-6 | 信用与账期 | 额度/账期维护、AR 账龄看板、冻结/解冻建议（接 `CreditTermsEngine`） | 逾期率；DSO；超额订单拦截数 | MER-38 |
| P1-7 | 供应商绩效 | 交期/质量/价格/响应评分卡、季度评审、与 RFQ 权重联动 | 绩效覆盖率；供应商集中度 | MER-34 |
| P1-8 | 商家经营看板 | 曝光/询价/成交/履约/结算/信用/违规一页 | 商家月活；经营看板使用率 | MER-19 |
| P1-9 | 服务商品化 | 质检/仓储/拍摄/代运营服务 SKU、下单、履约、计费 | 服务收入占比；服务复购率 | MER-20 |
| P1-10 | 会员/订阅 | 接 `SubscriptionEngine`：计划/席位/订阅单/权益/发票 | 会员转化率；ARPU | MER-21 |
| P1-11 | 违规与处罚 | 警告/降级/暂停/清退 + 申诉 | 违规处理时长；复犯率 | MER-22 |
| P1-12 | 支付对账台 | 接 `PaymentReconciliation`：差异单、处理、复核、月结 | 对账差异率；月结时长 | MER-39 |

### 7.3 P2（增长与壁垒）

| # | 服务 | 可落地功能 | 指标 | Backlog |
|---|---|---|---|---|
| P2-1 | 数据服务 | 价格指数/品类报告/供应商画像订阅 | 数据订阅收入；续费率 | MER-23 |
| P2-2 | 供应链金融 | 与持牌机构对接保理/账期，平台不碰资金 | 渗透率；分润收入 | MER-24 |
| P2-3 | 企业 360 | 品类支出/供应商集中度/节降/风险 | 大客户覆盖率；节降可证金额 | MER-40 |
| P2-4 | 开放能力 | 企业 API/EDI（订单/库存/交期/对账）、Token、重试、Webhook | API 调用成功率；对接客户数 | MER-41 |
| P2-5 | 客户成功 | 健康分、续约预测、QBR 报表 | 续约率；NPS | MER-42 |

---

## 8. 已具备 / 缺失对照：避免重复建设

### 8.1 已有资产 → 正确用法

| 已有资产 | 位置 | 正确用法（不要重写） |
|---|---|---|
| KYC 表+仓储+双端页面 | `009`、`PdoMerchantKycRepository`、`/seller/kyc`、`/admin/kyc` | 在现有表上补 `documents` 真实文件、审核台增强、通知与审计；不要新建 KYC 表 |
| 提报→审核→上架（幂等+审计） | `PdoListingWriter`、`PdoListingReview`、`PdoSellerListingRepository` | 直接复用；只改提报表单与前置校验 |
| 店铺/商城/点评/信用/申诉 | `PdoStoreRepository`、`008_reputation`、`/shops`、`/admin/credits` | 复用；补店铺资料维护与信用在排序/佣金中的应用 |
| 佣金版本化规则 | `commission_rule`、`CommissionCalculator`、`/admin/commission` | 复用；只补商家维度/活动叠加/分层折扣输入 |
| 企业名录/详情 | `sc_enterprise*`、`PdoEnterpriseRepository`、`/enterprises` | 复用；补入驻/审核/成员 UI 与 `enterprise_id` 贯穿 |
| 物料申请/签核/采购 | `040`、`PdoEnterpriseMaterialRepository` | 复用表；补租户、审批链、供应商、PO 与审计，不要另起申请流程 |
| 跟单 8 阶段 | `043`、`PdoSupplyFollowupRepository` | 复用；补自动建单、与 PO/订单关联、收件人、外部渠道 |
| 供应商档案/资质 | `025`、`PdoSupplierRepository/SupplierService` | 复用；接入 `SupplierQualification` 做评审，不要重写评分 |
| 项目/需求/BOM/报价/缺口/预测/分配 | `016–023`、`PdoSupplyChainRepository`、`SupplyChainService` | 复用；把 `projects/supply-chain` 演示页换成服务数据；BOM 挂 `sc_project` |
| 消息中心 | `041/042`、`/messages` | 复用为业务通知渠道（站内收件箱+会话），不要另建通知中心表 |
| 工单 | `045`、`PdoServiceTicketRepository`、`/support` | 复用；补运营台（列表/分配/回复/关闭），不要新建工单表 |
| 沙箱支付/退款/对账 | `011`、`PdoSandboxPaymentRepository`、`/admin/payments` | 复用做支付演练；生产接持牌通道 |
| 领域引擎（§2.5） | `app/Data/*` + 各系统文档 | **接线而不是重写**：RFQ/准入/账期/售后/发票/总账/对账/计价/多仓/物流/订阅/分层 |
| CRM/线索 | `024/039`、`/customers`、`/leads` | 复用；补"赢单→合同→订单"转化 |
| 库存预测 | `044`、`InventoryForecastEngine`、`/inventory` | 已接线，作为台账之上的决策层，不要替代台账 |

### 8.2 缺失清单（需要新建，且要说明为什么不能复用）

| 缺失 | 为什么必须新建（而不是复用） | Backlog |
|---|---|---|
| 开店申请/店铺创建 | `store` 只有读与状态更新，无创建语义与审批 | MER-01/06 |
| 证件文件存储与预览 | 现有图片上传只服务 listing 图片，无权限/水印/审核预览 | MER-07 |
| 协议版本与签署记录 | 只有 `agreement_version` 字段，无正文与签署证据 | MER-10 |
| 保证金账务 | 只有金额字段，无缴纳/冻结/退还流水 | MER-11 |
| 商家成员表 | 无 merchant member 概念（`org_member` 是平台账号维度） | MER-13 |
| 企业成员 UI/邀请 | 表在、仓储有、无路由与页面 | MER-26 |
| RFQ 单据 | 引擎不落库，`sc_quote` 是单行报价，语义不同 | MER-28 |
| PO/收货 | 采购侧无单据表（`004.receipt` 是销售收货） | MER-32 |
| 合同台账/审批 | `sc_contract` 是项目子表，无全局视图与审批 | MER-30/31 |
| 对账单/发票单 | 只有 `invoice` 表结构与引擎，无申请/状态/文件 | MER-17 |
| 通知收件箱 | 现有跟单通知不落到人；消息中心是会话不是事件流 | MER-03 |
| 客服运营台 | 只有用户侧页面与仓储 `all()/setStatus()` | MER-18 |
| 服务 SKU/服务订单 | 完全没有服务商品化模型 | MER-20 |
| 企业 API 实现 | OpenAPI 有声明，`Api.php` 无实现 | MER-41 |

### 8.3 明确"禁止重复建设"的 9 条

1. 禁止新写 RFQ/比价/授标算法（用 `RfqEngine`，必要时只补落库适配器）；
2. 禁止新写供应商评分/准入规则（用 `SupplierQualification`）；
3. 禁止新写信用/账期/AR 规则（用 `CreditTermsEngine`）；
4. 禁止新写发票金额/红冲/三单核对逻辑（用 `InvoiceTaxEngine`）；
5. 禁止新写复式记账（用 `GeneralLedger`）；
6. 禁止新写库存计价/多仓分配（用 `InventoryValuation`/`WarehouseAllocator`）；
7. 禁止新写消息/工单/跟单表（扩 `041/042/043/045`）；
8. 禁止新写佣金计算（用 `CommissionCalculator` + 版本化 `commission_rule`）；
9. 禁止用自动生成的任务队列（`DEV-TASK-QUEUE-20000`、`AUTONOMOUS-TASK-BACKLOG` 的 AUT-1501–1600、`FUNCTION-CATALOG-10000`）当设计文档：它们同一关键词重复 100 次，没有验收口径；本文 Backlog 才是可执行口径。

---

## 9. 指标口径（建议，待业务评审）

### 9.1 北极星与分层

| 层 | 指标 | 定义 | 数据来源 | 建议目标 |
|---|---|---|---|---|
| 北极星 | 可履约企业采购 GMV | 完成"合同/PO→收货→对账"的订单金额 | `po`/`sales_order`/`receipt` | 第 1 年按业务计划独立评审 |
| 收入 | 服务收入占比 | 质检+仓储+会员+数据+广告收入 / 净收入 | 服务订单/订阅/发票 | 先做到可统计，再定目标 |
| 商家 | 商家月活 | 30 天内有提报/报价/结算/工单的商家 | 各业务表 | — |
| 企业 | 企业复购率 | 90 天内≥2 次下单企业 / 下单企业 | `sales_order` | — |

### 9.2 漏斗指标（必须能算）

| 指标 | 公式 | 现在能否算 | 补齐条件 |
|---|---|---|---|
| 入驻转化率 | 提交开店申请 / 访问入驻页 | 否 | 开店申请+埋点 |
| KYC 一次通过率 | 首次审核通过 / 首次提交 | 部分 | 增加 `resubmit_count` 统计 |
| 审核时效 | `reviewed_at - created_at`，P50/P90 | 是 | 页面展示+告警 |
| 提报→上架时长 | 首次 `listed_at - submitted_at` | 部分 | `listing_review` 已有时间，需口径 |
| 询价→报价转化 | 有报价 RFQ / 发出 RFQ | 否 | RFQ 落库 |
| 报价→授标 | 授标 RFQ / 有报价 RFQ | 否 | RFQ 落库 |
| 授标→合同→PO | 各阶段转化 | 否 | 合同/PO 落库 |
| PO 到货及时率 | 按承诺日到货 PO 行 / 总 PO 行 | 否 | PO+收货 |
| 三单匹配率 | 自动匹配成功 PO / 应付 PO | 否 | PO+收货+发票 |
| 结算差异率 | 差异金额 / 结算金额 | 否 | 结算单+对账 |
| 工单首响/解决 | 首次客服回复、解决时间 | 部分 | 客服台 |
| SLA 达成率 | 未超时单 / 已结单 | 是（`sla_due_at`） | 客服台 + 告警 |

### 9.3 服务质量指标

- **准入**：KYC 审核 P90（建议 ≤3 个工作日）、一次通过率、驳回原因分布；
- **响应**：RFQ 供应商响应率、报价完整率、跟单逾期率；
- **履约**：准时交付率、IQC 不良率、异常闭环时长；
- **财务**：开票及时率、对账差异率、AR 逾期率、DSO；
- **客服**：首响（建议 ≤30 分钟）、解决时长、一次性解决率、SLA 达成率、升级率；
- **风控**：审批越权拦截、黑名单拦截、异常退款、主体关联告警。

### 9.4 数据质量指标（运营看板必备）

- 字段完整率（KYC/供应商/合同：必填项非空比例）；
- 主体一致性（商家=企业=店铺=结算账户一致率）；
- 单据关联率（合同↔PO↔收货↔发票 关联覆盖）；
- 重复主体/重复料号检出数；
- 审计覆盖率（写操作有 `audit_log` / 总写操作）。

---

## 10. 开发 Backlog（42 条，可直接进 Sprint）

### 10.1 使用说明

- **优先级**：P0 = 不做无法真实交易/合规；P1 = 决定体验与增购；P2 = 增长与壁垒；
- **Definition of Ready**：有页面入口、有表/字段、有权限点、有指标口径；
- **Definition of Done**：代码 + 迁移（如需）+ 单测（SQLite 内存）+ 权限与 CSRF + 审计 + 文档 + `verify`/`release-check` 通过；敏感动作（删除）遵循 `DATABASE-DELETE-POLICY.md`（本文不含任何删除类需求）；
- **估算**为粗口径（人日，单人实现 + 联调 + 测试），仅供排期参考。

### 10.2 P0 批次（S0 底座 + S1 商家 + S2 企业主干）

| ID | P | 服务域 | 功能条目 | 实现要点（复用/新建） | 验收标准 | 指标 | 依赖 | 估 |
|---|---|---|---|---|---|---|---|---|
| MER-01 | P0 | 权限底座 | 扩展角色与权限点：`merchant`、`enterprise_buyer`、`purchaser`、`approver`、`supplier`、`agent`；所有写路径改 `Rbac::can()` | 改 `app/Security/Rbac.php` + `Router.php` 写分支；新增权限点 `kyc.review`/`request.approve`/`contract.approve`/`supplier.qualify`/`ticket.handle` | 每个写路由有明确权限点；无权限返回 403；矩阵测试覆盖 6 角色 | 越权拦截率 100%；权限矩阵测试 PASS | — | 3 |
| MER-02 | P0 | 租户底座 | 写路径贯穿 `enterprise_id`/`store_id`，列表按租户过滤；去掉 `enterprise_id=0` | 改 `PdoEnterpriseMaterialRepository`、`PdoSupplyFollowupRepository`、`PdoSupplierRepository` 调用；新增 `TenantScope` 辅助 | 两个企业账号交叉访问返回 0 行/403；`sc_material_request.enterprise_id` 非空 | 数据隔离测试 PASS；越权 0 | MER-01 | 4 |
| MER-03 | P0 | 通知底座 | 业务事件统一收件箱：事件类型、收件人、渠道、已读；页面 `/notifications` | 新建 `sc_notification` 或复用 `041`；事件写入点：KYC/提报/签核/合同/跟单/结算/工单；提供 `NotificationService` | 7 类事件均有通知；未读数正确；点击跳转对应单据 | 通知到达率；未读清零率 | MER-01 | 4 |
| MER-04 | P0 | 审计底座 | KYC/申请/签核/合同/供应商/结算动作写 `audit_log`（前后值、actor、request_id） | 复用 `audit_log`；抽 `AuditWriter`；统一在仓储事务内写 | 6 类动作各有用例；审计可按对象回溯 | 审计覆盖率 100% | MER-01 | 3 |
| MER-05 | P0 | 主体绑定 | 供应商账号与 `sc_supplier`/`org` 关联；商家账号与 `store`/`org` 关联；企业成员与 `sc_enterprise_member` 关联 | 扩 `org_member` 或新增 `supplier_user`；`MerchantContext` 支持 merchant 角色 | 供应商能登录看到自己的邀约/跟单；商家能看到自己店铺 | 供应商平台激活率 | MER-01/02 | 4 |
| MER-06 | P0 | 商家入驻 | 开店申请：企业信息 + 店铺信息 + 结算信息，`store.status=pending`；运营审核开通 | 新增 `store` 创建服务（`PdoStoreRepository::create`）；页面 `/merchant/apply`；审核 `/admin/merchants` | 新商家可自助申请→审核→开店；重复提交幂等；店铺不可重复 | 入驻→开店时长；入驻转化率 | MER-01/03/04 | 6 |
| MER-07 | P0 | KYC 证据 | 证件上传：营业执照、法人身份证、开户许可证、授权书；类型/大小/水印/预览 | 扩 `merchant_kyc.documents` JSON；新增 `KycDocumentStorage`（复用 `ImageStorage` 模式）；上传页改造 | 4 类文件可传/可删（软删）/可预览；超限拒绝；审核台可见 | 材料完整率；退件率 | MER-04/06 | 5 |
| MER-08 | P0 | KYC 审核 | 审核台 2.0：状态/关键词/时间筛选、证据预览、驳回原因模板、批量、SLA 倒计时 | 改 `admin-kyc.php` + `PdoMerchantKycRepository::all(filters)`；新增 `kyc_reject_reason` 模板 | 运营 4h 内处理完 20 单不切页；驳回必填模板原因 | P50/P90 审核时长；超时率 | MER-03/04/07 | 4 |
| MER-09 | P0 | KYC 闭环 | 审核结果通知（站内+待办）；驳回后重提引导；协议版本变化重签提示 | 接 `MER-03`；`merchant_kyc` 增 `resubmit_count` | 商家收到通知并可直接改；重提次数可统计 | 一次通过率；重提率 | MER-03/08 | 2 |
| MER-10 | P0 | 商家协议 | 协议正文页 + 版本管理 + 签署记录（版本/时间/IP/操作人） | 新增 `agreement_template`/`agreement_signature`；页面 `/merchant/agreement` | 签署可追溯；换版后强制重签；未签不得提报 | 签署率；换版重签完成率 | MER-06 | 3 |
| MER-11 | P0 | 保证金 | 保证金规则（类目/风险档）、沙箱缴纳、冻结/退还/扣罚流水 | 扩 `merchant_kyc` + 新增 `merchant_deposit_txn`；复用沙箱支付 | 规则可配；每笔变动有流水与凭证；不可删除 | 保证金覆盖率；扣罚合规率 | MER-06/10 | 3 |
| MER-12 | P0 | 店铺经营 | 店铺资料维护：名称/logo/banner/简介/发货地/退货地址/开户行/开票信息 | 扩 `merchant_profile`；页面 `/seller/store` | 资料齐全才允许上架；修改有审计 | 资料完整率 | MER-06 | 3 |
| MER-13 | P0 | 商家成员 | 商家成员与角色（owner/admin/运营/财务/客服）；子账号绑定 `store_id` | 新增 `store_member`；`MerchantContext` 按成员解析 | 5 类角色权限正确；越权 403 | 多账号商家占比；越权 0 | MER-01/06 | 4 |
| MER-14 | P0 | 商品提报 | 表单接真数据：类目属性模板、阶梯价、库存、图片、草稿保存（幂等） | 重写 `seller.php` 表单；扩 `listing`（草稿状态）；复用 `PdoListingWriter` | 任意类目可提报；草稿可续填；重复提交幂等 | 提报成功率；平均填写时长 | MER-12 | 5 |
| MER-15 | P0 | 上架校验 | 上架前置：KYC verified、必要资质、价格/库存合法、类目必填属性；审核结果通知 | 改 `PdoListingReview` + `/admin/listings`；接 `MER-03` | 不合规提报被拦截并给原因；上架有通知 | 驳回率；上架时长 | MER-08/14 | 3 |
| MER-16 | P0 | 结算落库 | `SettlementService` 增加持久化：`settlement`/`settlement_line` 生成、状态机、幂等 | 新建 `PdoSettlementRepository`；复用 `CommissionCalculator`/`Pricing` | 订单完成→结算单生成→状态流转；重复调用幂等；金额可复算 | 结算单生成时效；金额差错率 | MER-04 | 6 |
| MER-25 | P0 | 企业工作台 | 企业工作台：真实 KPI（项目/需求/RFQ/合同/PO/待办）+ 待办列表 | 重写 `enterprise.php`；新增聚合仓储；接 `MER-03` | 4 类 KPI 来自 DB；待办可点击处理；空态清晰 | 工作台周活；待办处理时长 | MER-02/26 | 5 |
| MER-26 | P0 | 企业组织 | 企业入驻/成员邀请/角色（owner/admin/buyer/approver/viewer）/加入审批 | 复用 `sc_enterprise_member` + 新增邀请页 `/enterprise/members`；运营审核 `/admin/enterprises` | 邀请-加入-角色变更全流程；成员变更审计 | 建档时长；成员激活率 | MER-01/04 | 5 |
| MER-27 | P0 | 采购签核 | 签核 2.0：审批链（金额/类目/部门）、审批人绑定、超时提醒、驳回原因、审计 | 扩 `sc_material_approval`（多 step 已有 `step`）；新增审批策略表；改 `enterprise-materials.php` | 大额自动升级审批；越权不可批；超时提醒 | 审批周期；合规率 | MER-01/04/26 | 5 |
| MER-28 | P0 | RFQ | RFQ 落库与页面：创建（需求行）/邀请供应商/截止/报价录入/比价/授标/状态机 | 新增 `rfq`/`rfq_line`/`rfq_invite`/`rfq_quote`/`rfq_quote_line`；接 `RfqEngine`；页面 `/enterprise/rfq` | 5 家供应商 20 行需求可跑完比价与授标；结果可追溯；授标回写报价状态 | RFQ 响应率；比价覆盖率；授标周期 | MER-02/05/27 | 10 |
| MER-29 | P0 | 供应商报价 | 供应商报价入口：受邀链接/登录、逐行报价、截止前修改、附件 | 新增供应商端页面 `/supplier/rfq`；接 `MER-05` | 受邀供应商可独立报价；晚交/未受邀有明确拒绝码（复用引擎） | 报价完成率；响应时长 | MER-05/28 | 6 |
| MER-30 | P0 | 合同台账 | 全局合同：列表/详情/检索、状态机（draft→approved→active→closed/cancelled）、附件、关联项目/供应商 | 扩 `sc_contract`（审批字段/文件）；页面 `/contracts`；状态变更走服务 | 合同可检索；状态合法流转；附件可存/预览 | 合同台账完整率；状态准确率 | MER-01/04 | 6 |
| MER-32 | P0 | PO/收货 | `po/po_line/receipt/receipt_line`：从合同/申请生成、审批、收货、入库联动 | 新增 4 表 + 服务；接 `SupplyChainService::receive`；页面 `/enterprise/po` | PO 生成→收货→库存增加；数量守恒；重复收货拒绝 | PO 到货及时率；收货准确率 | MER-30 | 8 |
| MER-33 | P0 | 供应商准入 | 接 `SupplierQualification`：评审结论、条件通过、暂停/恢复/拉黑（人工审批+审计） | 新增 `/suppliers/{id}/qualify` 页面与路由；结论写 `sc_supplier.status` + `note` | 准入结论可解释（缺失项/阻断项）；暂停后不可被邀请（RFQ 拦截） | 准入周期；黑名单拦截数 | MER-01/04/05 | 5 |

### 10.3 P1 批次（S2 后半 + S3）

| ID | P | 服务域 | 功能条目 | 实现要点 | 验收标准 | 指标 | 依赖 | 估 |
|---|---|---|---|---|---|---|---|---|
| MER-17 | P1 | 发票 | 开票申请→开票→下载/红冲；税控/电子发票 adapter 占位 | 扩 `invoice`；新增 `invoice_request`；接 `InvoiceTaxEngine` 校验 | 申请-开票-红冲全流程；三单核对可跑 | 开票及时率；退票率 | MER-16/32 | 6 |
| MER-18 | P1 | 客服台 | 工单池：队列/筛选/分配/回复/关闭/SLA 看板/超时升级 | 扩 `045`；新增 `/admin/tickets`；接 `MER-03` | 客服可分配并回复；超时自动升级；SLA 达成可统计 | 首响/解决时长；SLA 达成率 | MER-03 | 5 |
| MER-19 | P1 | 商家看板 | 经营看板：曝光/询价/成交/履约/结算/信用/违规 | 新增聚合视图；页面 `/seller/insights` | 7 个指标可查且可下钻 | 商家月活；看板使用率 | MER-14/16 | 4 |
| MER-20 | P1 | 服务商品化 | 服务目录（质检/仓储/拍摄/代运营）+ 服务下单 + 履约 + 计费 | 新增 `service_sku`/`service_order`；页面 `/services`；接 `MER-16` 计费 | 可下单并生成服务单；服务单可履约与结算 | 服务收入占比；服务复购 | MER-16 | 8 |
| MER-21 | P1 | 会员/订阅 | 接 `SubscriptionEngine`：计划/席位/升配降配/权益/订阅单/发票 | 新增订阅表；页面 `/membership`；权益接佣金/流量（`PartyTiering`） | 订阅可下单、可续费、可降级；权益生效可验证 | 会员转化率；ARPU | MER-16/17 | 6 |
| MER-22 | P1 | 违规处罚 | 商家违规：警告/降级/暂停/清退 + 申诉 + 执行记录 | 扩 `store`/`merchant_credit`；新增 `merchant_penalty`；页面 `/admin/merchants` | 处罚有依据/有申诉/有执行；不可删除历史 | 违规处理时长；复犯率 | MER-08/18 | 4 |
| MER-31 | P1 | 合同审批/签署 | 合同审批流（金额/类目）+ 电子签 adapter + 模板变量 | 新增 `contract_approval`；接 e-sign 服务（可先沙箱）；页面 `/contracts/{id}` | 审批通过才可签署；签署文件回存；换版可重签 | 审批周期；签署完成率 | MER-30 | 6 |
| MER-34 | P1 | 供应商绩效 | 评分卡：交期/质量/价格/响应/配合；季度评审；与 RFQ 权重联动 | 新增 `supplier_scorecard`；数据来自 PO/收货/IQC/RFQ；页面 `/suppliers/performance` | 每家供应商有可解释评分；季度报告可导出 | 绩效覆盖率；供应商集中度 | MER-28/32/33 | 5 |
| MER-35 | P1 | 跟单自动化 | PO/订单自动建跟单；阶段自动推进（收货/发货事件）；逾期升级工单；外部通知适配器 | 扩 `043`；新增事件订阅；接 `MER-03/18` | 新建 PO 自动生成跟单；超期自动建工单；邮件/短信适配器可插拔 | 跟单覆盖率；逾期率 | MER-32/18 | 6 |
| MER-36 | P1 | 库存台账 | 出入库/调拨/盘点/预留释放 UI，与 PO/收货/工单一致 | 扩 `016`；页面 `/inventory/ledger`；接 `SupplyChainService` | 每笔库存变动有单据与幂等键；账实一致 | 账实一致率；周转天数 | MER-32 | 10 |
| MER-37 | P1 | IQC | `sc_inspection` UI：绑定 PO/批次、结论、让步接收、复检 | 扩 `016`；页面 `/qc/incoming`；fail→批次隔离 | IQC 记录可追溯到 PO；让步接收需审批与备注 | IQC 覆盖率；不良率 | MER-32/36 | 5 |
| MER-38 | P1 | 信用/账期 | 授信额度、账期、AR 账龄看板、冻结/解冻建议 | 接 `CreditTermsEngine`；新增 `credit_limit`/`credit_terms`；页面 `/enterprise/credit` | 额度可维护；超额下单拦截；逾期可冻结 | 逾期率；DSO；超额拦截数 | MER-26/32 | 6 |
| MER-39 | P1 | 对账台 | 接 `PaymentReconciliation`：差异单/处理/复核/月结导出 | 新增 `recon_case`；页面 `/admin/reconciliation`；接 `MER-16` | 差异自动生成工单；处理有复核；月结报表可导出 | 差异率；月结时长 | MER-16 | 5 |

### 10.4 P2 批次（增长与壁垒）

| ID | P | 服务域 | 功能条目 | 实现要点 | 验收标准 | 指标 | 依赖 | 估 |
|---|---|---|---|---|---|---|---|---|
| MER-23 | P2 | 数据服务 | 价格指数/品类报告/供应商画像订阅 | 复用 `AnalyticsSnapshot`/`EnterpriseSearchIndexer`；新增订阅与权限 | 报告可按订阅权限访问；有下载与到期控制 | 数据订阅收入；续费率 | MER-21/40 | 8 |
| MER-24 | P2 | 供应链金融 | 与持牌机构对接保理/账期（平台不碰资金） | 需商务/合规前置；接口预留 `financing_apply` | 申请可流转到合作方；平台只做数据与状态 | 渗透率；分润收入 | MER-38 | 10 |
| MER-40 | P2 | 企业 360 | 品类支出/供应商集中度/节降/风险看板 | 复用 `sc_enterprise_metric`+聚合；页面 `/enterprise/360` | 高层可一页看支出与风险；可导出 QBR | 大客户覆盖率；节降可证金额 | MER-28/36/38 | 8 |
| MER-41 | P2 | 开放能力 | 企业 API/EDI：订单/库存/交期/对账，Token、限流、重试、Webhook | 补齐 `Api.php` 缺失端点（企业/财务/集成），修 `openapi.json` 漂移；接 `ApiGateway`/`BackpressureQueue` | 契约与实际一致；Webhook 可重试；有沙箱 | API 成功率；对接客户数 | MER-02/30/32 | 10 |
| MER-42 | P2 | 客户成功 | 健康分/续约预测/QBR 报表/分层服务 | 复用 `PartyTiering`；新增 `customer_health`；页面 `/admin/success` | 每个大客户有健康分与动作记录 | 续约率；NPS | MER-19/40 | 6 |

### 10.5 批次与依赖

```text
S0（4–5 周）：MER-01 权限 → MER-02 租户 → MER-04 审计 → MER-03 通知 → MER-05 主体绑定
S1（6–8 周）：MER-06/07/08/09/10/11/12/13（开店+KYC+主体）→ MER-14/15（提报）→ MER-16（结算）→ MER-17/18（发票/客服台）
S2（8–10 周）：MER-25/26/27（企业工作台+组织+签核）→ MER-28/29（RFQ）→ MER-30/31（合同）→ MER-32（PO/收货）→ MER-33/34（供应商）→ MER-35/36/37（跟单/库存/IQC）→ MER-38/39（信用/对账）
S3（6–8 周）：MER-19/20/21/22（商家看板/服务/会员/处罚）→ MER-40/41/42/23/24（企业360/API/客户成功/数据/金融）
```

**关键依赖顺序（不可颠倒）：**

1. 先 `MER-01/02`，否则后续所有写路径都要返工；
2. 先 `MER-16`（结算落库），否则 `MER-17/39` 无数据基础；
3. 先 `MER-32`（PO/收货），否则 `MER-35/36/37/38` 无单据可依；
4. 先 `MER-28/29`（RFQ），否则合同/PO 的"价格来源"无法证明。

### 10.6 总量与排期

| 批次 | 条目（ID） | 条目数 | 估（人日） | 建议人力 |
|---|---|---:|---:|---|
| S0 底座 | MER-01–05 | 5 | 18 | 后端 2 + 前端 1 + 测试 1 |
| S1 商家 | MER-06–18 | 13 | 55 | 后端 2 + 前端 2 + 测试 1 |
| S2 企业 | MER-25–39 | 15 | 93 | 后端 3 + 前端 2 + 测试 1 |
| S3 服务化 | MER-19–24、40–42 | 9 | 64 | 后端 2 + 前端 2 + 数据 1 |
| **合计** | — | **42** | **约 230** | 6–8 人并行约 4–6 个月（含联调与外部依赖等待） |

> 估算为"单人实现 + 联调 + 测试"的粗口径，不含外部核验/支付/税控的商务与联调周期；实际排期以团队容量与依赖顺序（§10.5）为准。

---

## 11. 风险与合规边界

| # | 风险 | 必须守住的做法 |
|---|---|---|
| R1 | KYC 只做表单=假认证 | 生产必须接工商/征信核验或人工双人复核；文件存证、不可篡改；结论留痕 |
| R2 | 支付二清 | 货款走持牌机构分账，平台只记账不碰资金；沙箱不得对外宣称可收款 |
| R3 | 发票/税控 | 不自行开票；接服务商；红冲按 `InvoiceTaxEngine` 规则；金额以结算单为准 |
| R4 | 数据删除 | 遵守 `DATABASE-DELETE-POLICY.md`：任何 `DELETE/TRUNCATE/DROP` 及级联删除须人工确认、备份、SQL 与回滚方案；本文所有需求默认"软删/状态流转"，不设计物理删除 |
| R5 | 隐私 | KYC 文件仅授权角色可见；预览水印；导出留痕；遵循最小必要 |
| R6 | 主体与资质 | 商家（`merchant_kyc`）≠ 供应商（`sc_supplier`）≠ 企业（`sc_enterprise`）；不得互相顶替 |
| R7 | 双库存/双合同/双项目模型 | `002 stock_*` 与 `016 sc_*`、`004 contract` 与 `022 sc_contract`、`004 project` 与 `016 sc_project` 必须明确唯一事实源，避免月结对不上 |
| R8 | 契约漂移 | `openapi.json` 与 `app/Api.php` 必须一致；契约测试应校验"路由存在"，不只校验 JSON 结构 |
| R9 | Demo 冒充能力 | 对外演示页面必须有"演示数据"标识；Sprint 0 建立页面数据源清单 |
| R10 | 自动生成队列误导 | `DEV-TASK-QUEUE-20000`、`FUNCTION-CATALOG-10000`、`AUTONOMOUS-TASK-BACKLOG` 是生成的重复条目，不作为验收依据 |

---

## 12. 下一步（30 / 60 / 90 天）

**0–30 天（S0 开工）：**

1. 评审本文 §7 与 §10，确认 P0 范围与人力；
2. 落 `MER-01/02/04/03/05`，先让"谁能做什么、数据属于谁、做了什么有记录"成立；
3. 建立"页面数据源清单"（Demo vs DB），给 Demo 页加标识；
4. 修 `openapi.json`/`Api.php` 漂移，补契约测试；
5. 现有引擎接线计划（RFQ → 准入 → 信用 → 发票）排期，禁止重复实现。

**31–60 天（S1 商家闭环）：**

1. 开店 + KYC 证据链 + 协议 + 保证金；
2. 提报表单接真数据 + 上架校验 + 通知；
3. 结算单落库 + 卖家结算页接真库 + 对账单导出；
4. 客服运营台（工单池）上线。

**61–90 天（S2 企业主干）：**

1. 企业组织/成员/角色 + 签核链；
2. RFQ 落库 + 供应商报价入口 + 比价授标；
3. 合同台账/审批 + PO/收货；
4. 供应商准入接 `SupplierQualification`；
5. 跟单自动建单与逾期升级。

**验收口径：** 每一批完成必须同时满足——真实数据、权限点、审计、单测、页面可操作、指标可算；否则不算完成（与 `BUSINESS-ALIGNMENT.md` 的 Go/No-Go 一致：UI 切片 GO，真实交易需补齐 DB/支付/分账/上传/权限）。

---

## 附录 A：现有页面/路由清单（与本调研相关）

| 路由 | 页面 | 数据来源 | 归属旅程 |
|---|---|---|---|
| `/merchant` | `merchant.php` | 静态 | 商家入驻 |
| `/seller`、`/seller/listings/new` | `seller.php` | 静态表单 | 商家提报 |
| `/seller/listings` | `seller-listings.php` | `PdoSellerListingRepository` | 商家提报 |
| `/seller/kyc` | `seller-kyc.php` | `PdoMerchantKycRepository` | 商家认证 |
| `/seller/settlements` | `settlement.php` | `DemoData` | 商家结算 |
| `/shops`、`/shop/{slug}` | `shops.php`、`shop.php` | `PdoStoreRepository` | 商家店铺 |
| `/admin/kyc` | `admin-kyc.php` | `PdoMerchantKycRepository` | 平台审核 |
| `/admin/listings` | `admin-listings.php` | `PdoListingReview` | 平台审核 |
| `/admin/credits` | `admin-credits.php` | `PdoCreditRepository`/`PdoReviewRepository` | 平台治理 |
| `/admin/commission` | `admin-commission.php` | `PdoCommissionRuleRepository` | 平台结算规则 |
| `/enterprises`、`/enterprises/{id}` | `enterprises.php`、`enterprise-detail.php` | `PdoEnterpriseRepository` | 企业名录 |
| `/enterprise` | `enterprise.php` | `DemoData` | 企业工作台（壳） |
| `/enterprise/materials` | `enterprise-materials.php` | `PdoEnterpriseMaterialRepository` | 企业物料 |
| `/enterprise/followup` | `enterprise-followup.php` | `PdoSupplyFollowupRepository` | 企业跟单 |
| `/suppliers` | `suppliers.php` | `PdoSupplierRepository` | 供应商 |
| `/projects`、`/projects/{id}` | `projects.php`、`project-detail.php` | 前者静态，后者 `PdoSupplyChainRepository` | 采购/项目 |
| `/inventory` | `inventory.php` | `PdoInventoryForecastRepository` | 库存 |
| `/finance` | `finance.php` | `PdoFinanceRepository` | 财务 |
| `/support` | `support.php` | `PdoServiceTicketRepository` | 客服 |
| `/messages` | `messages.php` | `PdoMessagingRepository` | 协同 |
| `/customers`、`/leads` | `customers.php`、`leads.php` | `PdoBuyerCrmRepository`、`PdoLeadRepository` | 商家获客 |
| `/admin/payments` | `admin-payments.php` | `PdoSandboxPaymentRepository` | 支付/对账 |

## 附录 B：引擎与测试证据（用于评审"是否已具备"）

| 能力 | 引擎 | 文档 | 测试结果（文档/CHANGELOG 记载） | 是否接线 |
|---|---|---|---|---|
| RFQ | `app/Data/RfqEngine.php` | `RFQ-SYSTEM.md` | 85 PASS | 否 |
| 供应商准入 | `app/Data/SupplierQualification.php` | `SUPPLIER-QUALIFICATION.md` | 32 PASS | 否 |
| 信用/账期 | `app/Data/CreditTermsEngine.php` | `CREDIT-TERMS-SYSTEM.md` | 129 PASS | 否 |
| 售后/RMA | `app/Data/AfterSalesService.php` | `AFTER-SALES-SYSTEM.md` | 84 PASS | 否 |
| 发票/税务 | `app/Data/InvoiceTaxEngine.php` | `SYSTEM-AUDIT.md`；测试 `tests/invoice-tax-engine.php` | 154 PASS（CHANGELOG 1.35.0） | 否 |
| 总账 | `app/Data/GeneralLedger.php` | `GENERAL-LEDGER.md` | 75 PASS | 否 |
| 对账 | `app/Data/PaymentReconciliation.php` | `PAYMENT-SYSTEM.md` | 见测试 | 否 |
| 库存计价 | `app/Data/InventoryValuation.php` | `INVENTORY-VALUATION.md` | 41 PASS | 否 |
| 多仓分配 | `app/Data/WarehouseAllocator.php` | `WAREHOUSE-SYSTEM.md` | 见测试 | 否 |
| 物流 | `app/Data/ShipmentTracker.php` | `LOGISTICS-SYSTEM.md` | 见测试 | 否 |
| 订阅/会员 | `app/Data/SubscriptionEngine.php` | `SUBSCRIPTION-MEMBERSHIP.md` | 11 PASS | 否 |
| 买卖家分层 | `app/Data/PartyTiering.php` | `PARTY-TIERING.md` | 27 PASS | 否 |
| 库存预测 | `app/Data/InventoryForecastEngine.php` | `INVENTORY-MANAGEMENT.md` | 见测试 | **是**（`/inventory`） |

> 本次实跑（§1.2）只覆盖 KYC/企业物料/跟单/企业名录/工单 5 个仓储/页面级测试；引擎测试请用 `php tests/<name>.php` 复跑，结果以实际为准。

## 附录 C：证据文件索引（按争议点）

| 争议点 | 文件与位置 |
|---|---|
| 入驻是静态页 | `views/pages/merchant.php:4-14,20-45` |
| KYC 无证件上传 | `views/pages/seller-kyc.php:30-48`；`docs/MERCHANT-KYC.md:24,31-34` |
| KYC 审核只更新状态 | `app/Repository/PdoMerchantKycRepository.php`（`review()`）；`app/Router.php:1086-1100` |
| 提报表单写死 | `views/pages/seller.php:10-23,56-63` |
| 结算页 Demo | `views/pages/settlement.php:3,9,18` |
| 企业页 Demo | `views/pages/enterprise.php:3,20-23,29,42` |
| 企业物料无租户/无权限 | `app/Router.php:420-443`；`app/Repository/PdoEnterpriseMaterialRepository.php:42-52` |
| 签核单 step、无审批链 | `database/040_enterprise_material_flow.sql`；`app/Repository/PdoEnterpriseMaterialRepository.php:54-73` |
| 跟单手填/通知不落人 | `views/pages/enterprise-followup.php:12-20`；`app/Repository/PdoSupplyFollowupRepository.php::notify` |
| 合同仅项目内表单 | `views/pages/project-detail.php:133-152`；`app/Router.php:465-480`；`database/022_contract.sql` |
| RFQ 只是引擎 | `app/Data/RfqEngine.php`；`docs/RFQ-SYSTEM.md:19-28,419-448` |
| 供应商无准入 UI | `views/pages/suppliers.php:30-55`；`app/Data/SupplierQualification.php` |
| 权限只有 5 角色 | `app/Security/Rbac.php:10-16` |
| 店铺上下文只有 seller | `app/Security/MerchantContext.php:12-33` |
| 卖家财务需 enterprise.org_id | `app/Repository/PdoFinanceRepository.php:104-115`；`views/pages/finance.php:46-48` |
| 消息中心已可用 | `views/pages/messages.php`；`database/041,042` |
| 工单只有用户侧 | `views/pages/support.php`；`app/Repository/PdoServiceTicketRepository.php`；`app/Router.php:346-371` |
| 企业仓储能力仅测试 | `app/Repository/PdoEnterpriseRepository.php:49,64,115`；`tests/enterprise-scale.php` |
| OpenAPI 与实现不一致 | `api/openapi.json`（6 组路径）vs `app/Api.php`（11 个路径 / 10 组：health/categories/materials/state/orders/settlements/bom/quotes） |
| 双库存/双项目/双合同 | `docs/SUPPLY-CHAIN-GAP-ANALYSIS.md:67-70,148-153` |
| 真实交易 NO-GO 依据 | `docs/BUSINESS-ALIGNMENT.md:81-85` |
| 自动生成队列不可当设计 | `docs/AUTONOMOUS-TASK-BACKLOG.md`（AUT-1501–1600 同词重复）；`docs/FUNCTION-CATALOG-10000.md`；`docs/DEV-TASK-QUEUE-20000.md` |

## 附录 D：假设与未验证项

1. **市场数字**：本文不含外部市场规模/份额/增长率数据；如需对外使用，必须另行取证（来源、时间、口径）并法务复核。
2. **目标值**：§9 中的目标均为建议，需结合真实运营数据校准；当前平台尚无真实交易数据，任何 KPI 目标只能作为首版约束。
3. **企业角色命名**：`Rbac` 未定义 merchant/enterprise 角色，本文的角色命名是建议；落地时以 `MER-01` 评审结果为准。
4. **`enterprise_id=0` 的成因**：代码层面确认为页面调用传 0（`Router.php:430`），业务上是否因为"暂无企业上下文"需产品确认。
5. **合同状态恒 draft**：确认无状态变更路由；是否有外部脚本改状态未在本次检索中发现。
6. **供应商账号绑定**：`SUPPLY-FOLLOWUP.md` 提到"供应商用户绑定后可直接进入消息中心"，但代码中未找到绑定实现，视为未实现。
7. **测试数量**：`tests/` 下 104 个 PHP 文件；本文只实跑 5 个，其余数字来自文档/CHANGELOG，未逐一复跑。
8. **版本号**：`VERSION`=1.53.0，`CHANGELOG` 最新为 1.54.0，存在漂移；本文不以此判断功能是否存在。
