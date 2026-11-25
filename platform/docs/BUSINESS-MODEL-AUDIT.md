# 商业模型审计（BUSINESS MODEL AUDIT）

> 项目：物格云（MaterialGrid）物料平台 · `material/platform`
> 审计时点：2026-11-25 22:00–22:10（Asia/Shanghai）
> 基线：`VERSION=1.55.0`、`RELEASE=git-ai-test-v1.55.0`、`git HEAD=a8fcd31`
> 审计性质：**只读**。除本文档外未创建、修改、删除任何文件；未连接 MySQL；未执行迁移、写库、删除或测试。

## 0. 审计声明与阅读方式

### 0.1 只读声明

- 本审计只读取代码、路由、页面、迁移、领域类、测试、文档与 Backlog，不修改任何业务文件。
- 未连接真实数据库；数据库对象数量、种子数据等来自 `docs/DB-STATUS.md`、`docs/SYSTEM-AUDIT.md` 等只读文档，未在本轮复核。
- **未运行测试**。文中测试 PASS 数来自 `docs/` 与测试文件自述，已标注为“文档/测试自述”，不等同于本轮实测。
- **本文不提供、不推断、不编造任何实际收入、GMV、订单量或利润数据。** 文中出现的金额只有三种来源：商业计划中的规划值、页面上的演示硬编码、单元测试样例；三者都不是经营数据。

### 0.2 路径约定

- `material/platform/...`：平台代码根（下文简称 `platform/`）。
- `docs/material-platform/...`：商业计划、财务模型、合规文档（下文简称 `bp/`）。
- 为节省表格宽度，表格中的裸文件名/相对路径默认相对 `material/platform/`；`bp/...` 相对 `docs/material-platform/`；`006_seed.sql`、`004_bom_trade.sql` 等核心迁移默认指 `database/generated/mats_platform_next2/` 下的文件，`0xx_*.sql` 增量迁移指 `database/`。
- 行号为 2026-11-25 22:00 左右快照；仓库存在并行修改，引用前应重新核对。

### 0.3 状态口径（全文统一）

| 标签 | 含义 | 判定标准 |
|---|---|---|
| **已实现（L1）** | 可读、可写、可运营的切片 | 有表 + 仓储 + 页面 + 写路由（POST）+ CSRF/权限 + 测试；或核心只读查询链路完整 |
| **部分实现（L2）** | 有页面/有入口，但关键动作不落地 | 页面读 `DemoData`、内存对象、会话；或按钮/toast 无真实动作；或只有 DB 读、无写 |
| **部分实现（L3）** | 只有领域引擎/逻辑，没有产品入口 | 纯数组领域类 + 测试，但 `Router`、`views`、`Api`、仓储均未引用 |
| **规划（L4）** | 只有文档、计划、种子表或空表 | 无可用代码路径；或只有表结构/文档/任务队列 |

> 本审计严格区分“引擎测试通过”和“业务闭环可用”。**引擎 PASS ≠ 功能上线**；**表存在 ≠ 有数据**；**页面存在 ≠ 可交易**。

### 0.4 关键数字快照（来自只读文档，未复核）

| 项 | 文档值 | 来源 |
|---|---:|---|
| 页面 | 51 | `SYSTEM-AUDIT.md:11-15` |
| 路由 | 52（另有 API/动态写路由） | 同上 |
| 迁移文件 | 53 | 同上 |
| 数据库对象 | 141（表 138 / 视图 3） | `SYSTEM-AUDIT.md:19-23` |
| 领域引擎（`app/Data`） | 35 | `BUYER-SELLER-SERVICE-RESEARCH.md:89-102` |
| 领域类（`app/Domain`） | 27 | `MERCHANT-ENTERPRISE-SERVICE-RESEARCH.md:97-109` |
| 仓储 | 37 | 同上 |
| 测试文件 | 104 | `SYSTEM-AUDIT.md:11-15`；但 `TEST-MATRIX.md:67-73` 仍写 51 文件/约 328 断言，口径已漂移 |

---

## 1. 执行摘要

### 1.1 一页结论

**这是一个“页面与服务面很宽、领域引擎很多、数据库表很多，但买家—卖家—平台之间的交易主链路仍未闭库”的平台。**

- **能看的比能办的多。** 51 个页面覆盖买家、卖家、商家、企业、供应商、运营；但订单、支付、结算、发票、物流、售后等关键页面大量使用 `DemoData`、内存对象或无 href 按钮。
- **有引擎没入口。** RFQ、售后、物流、账期、发票、总账、对账、多仓分配、库存计价、订阅、分层、供应商准入等 30 余个领域引擎已有测试，但 `Router`/`views`/`Api` 基本未接线（`BUYER-SELLER-SERVICE-RESEARCH.md:89-102`）。
- **有表没流水。** 业务表大量存在，但应用层没有向 `sales_order`、`settlement`、`payment`、`invoice`、`shipment` 等交易主表写入业务数据（合同仅有项目子表 `sc_contract` 的窄写入）；财务/分析页因此只能读空表或演示值。
- **有价格没计费。** 佣金规则、沙箱分账、报价公式存在，但费率口径互相冲突（2% / 8% / 10% / 20%），且未接入订单/结算/发票。
- **有角色没主体。** `Rbac` 只有 buyer/seller/qc/finance/admin 五个角色；商家、企业、供应商没有独立账号/权限/租户上下文；`merchant`、`enterprise`、`supplier` 更多是页面叙事，不是可登录主体。

### 1.2 维度结论

| 维度 | 结论 | 状态 |
|---|---|---|
| 角色与价值流 | 6 类商业角色有页面/表，只有 5 类 RBAC；商家/企业/供应商主体未闭环 | **部分实现** |
| 收入模型 | 7 条收入线只有佣金规则、线索池、API Token 局部落地；核心“处置/寄售/买断/服务”未形成计费闭环 | **部分实现 / 规划** |
| 交易模型 | RFQ、合同、订单、支付、结算、售后、账期 7 个环节，没有一条端到端落库的真实交易 | **部分实现 / 规划** |
| 供应链模型 | 项目域（需求/收货/库存/检验/领料）可写；通用物料、库存、质检、物流、采购 PO 未闭环 | **部分实现** |
| SaaS/多租户/会员 | 无租户隔离执行、无订阅/权益/计费表、无会员套餐；`TenantGuard`/`SubscriptionEngine`/`PartyTiering` 未接线 | **规划** |
| 系统/数据/UI/测试支撑 | 页面与表多，写入集中在少数域；引擎测试多，真实交易 E2E 与租户隔离测试缺失 | **部分实现** |
| 商业闭环 | 至少 24 项 P0、27 项 P1、8 项 P2 缺口 | **未闭环** |

### 1.3 Go / No-Go

| 场景 | 结论 | 理由 |
|---|---|---|
| 内部评审 / 卖家访谈 / UI 验收 | **GO** | 页面、流程、组件、演示链路可用 |
| 对外演示“平台已能交易” | **NO-GO** | 订单/支付/结算/发票/物流/售后均未真实闭环 |
| 真实收款 / 对外签约交易 | **NO-GO** | 无真实支付、无结算落库、无发票、无租户/权限、无售后执行 |
| 对外披露收入/GMV/财务预测 | **NO-GO** | 无可核验经营数据；现有数字均为规划/演示/测试 |

---

## 2. 平台角色与价值流

### 2.1 角色总表

| 角色 | 定义 | 现有入口 | 账号/权限 | 数据落点 | 状态 |
|---|---|---|---|---|---|
| **买家（buyer）** | 中小企业、研发、维修、工程师，按 BOM/型号采购 | `/account`、`/search`、`/p/{id}`、`/bom`、`/orders/{id}`、`/finance?as=buyer` | `Rbac` 有 `buyer`；可浏览、上传 BOM、创建报价、查看订单、查看信用 | 点评/信用、BOM 上传、会话订单（内存） | **部分实现**：找料/点评可用；下单、订单列表、支付、售后不可用 |
| **卖家（seller）** | 商家在平台的操作账号，负责提报、库存、结算 | `/seller`、`/seller/listings`、`/seller/kyc`、`/seller/images`、`/seller/settlements`、`/finance?as=seller` | `Rbac` 有 `seller`；`MerchantContext` 绑定一个 store | `listing`、`material`、`merchant_kyc`、`material_attachment`、`finance` 只读 | **部分实现**：提报/审核/KYC 可用；报价、订单、履约、结算不可用 |
| **商家（merchant）** | 入驻平台、开店经营的经营主体（企业或个体） | `/merchant`、`/shops`、`/shop/{slug}` | **无 merchant 角色**；`store` 只能靠 seed/测试创建 | `store`、`merchant_profile`、`merchant_kyc`、`merchant_credit` | **部分实现 / 规划**：有店铺展示，无开店、无商家成员、无商家工作台 |
| **企业（enterprise）** | 以企业为主体的采购组织，有成员、项目、合同、账期 | `/enterprise`、`/enterprises`、`/enterprises/{id}`、`/enterprise/materials`、`/enterprise/followup` | **无 enterprise 角色**；`sc_enterprise_member` 有角色枚举但无 UI/路由 | `sc_enterprise`、`sc_enterprise_member`、`sc_enterprise_metric`、物料申请/签核/采购、跟单 | **部分实现**：企业名录只读；采购流程窄且无租户 |
| **供应商（supplier）** | 给平台/企业供货的上游，不等于商家 | `/suppliers` | **无供应商账号/门户**；所有登录用户可新增 | `sc_supplier`、`sc_supplier_qualification` | **部分实现**：档案/资质可录；准入、绩效、报价、PO 未闭环 |
| **平台（platform）** | 运营、审核、质检、财务、客服、仓储 | `/admin/*`、`/qc/{id}`、`/pda`、`/support`、`/messages` | `Rbac` 有 `admin`/`finance`/`qc`；`admin` 通配 | 审核/佣金/沙箱支付/KYC/工单/消息 | **部分实现**：审核/佣金/沙箱可用；无订单/售后/争议/结算运营台 |
| 游客 / 开发者 | 公开浏览、API 接入 | 公开页、`/developers`、`/api/v1/*` | 游客无账号；API Token + 限流 | `api_token`、`api_rate_limit` | **部分实现**：只读/计算 API；无计费、无企业端点 |

### 2.2 角色实现的五个硬事实

1. **RBAC 只有 5 个角色。** `Rbac::PERMISSIONS` 仅 `buyer/seller/qc/finance/admin`（`material/platform/app/Security/Rbac.php:10-16`）；数据库种子虽有 `seller_admin`、`seller_ops`、`buyer_admin`、`warehouse` 等 10 个角色（`database/generated/mats_platform_next2/006_seed.sql:16-27`），但 `PdoAuthRepository::mapRole()` 会把它们折叠成 5 个平台角色（`material/platform/app/Repository/PdoAuthRepository.php:43-52`）。
2. **商家/企业/供应商没有“可登录主体”。** 没有 `merchant`、`enterprise_buyer`、`purchaser`、`approver`、`supplier`、`agent` 权限点；企业成员枚举 `owner/admin/buyer/seller/viewer` 只存在于 `sc_enterprise_member`（`database/032_commercial_enterprise.sql:27-39`），没有邀请/登录/权限路由。
3. **大量商业读页没有权限保护。** `Router` 只为订单、卖家、质检、后台路由配置了 `permission`（`material/platform/app/Router.php:27-45`）；`/finance`、`/leads`、`/customers`、`/suppliers`、`/enterprise/*`、`/inventory`、`/support`、`/messages`、`/supply-chain` 等没有 `permission` 键，登录用户甚至游客可读，写路由多数只校验 `Auth::check()`。
4. **“商家 = 店铺 = 卖家账号”没有统一主体模型。** `store` 只有 seed/测试插入（`bin/seed-reputation.php:44` 等），应用层无 `createStore`；`MerchantContext` 只解析一个 active store（`material/platform/app/Security/MerchantContext.php:12-33`）。
5. **企业数据没有租户边界。** 企业物料申请在 Router 中写死 `enterprise_id=0`（`material/platform/app/Router.php:430`），仓储列表也不按企业过滤（`material/platform/app/Repository/PdoEnterpriseMaterialRepository.php:32-40`）。

### 2.3 价值流（按商业动作拆解）

| # | 价值环节 | 参与角色 | 价值动作 | 规划收入点 | 系统落点 | 现状 |
|---:|---|---|---|---|---|---|
| 1 | 货源获取 | 工厂/机构、平台 BD | 处置/寄售/买断协议、收货、贴码 | 处置服务费、寄售分成、买断差价 | 无处置协议/收货单；`Pricing::consignment` 仅公式（`app/Domain/Pricing.php:48`） | **规划/部分** |
| 2 | 质检与数据化 | 平台质检、外协实验室 | 外观/丝印/电性能/X-ray/开盖、A/B/C/D 分级、报告 | 质检费、数据化费 | `/qc/{id}` 是 `DemoData`（`views/pages/qc.php:4`）；`qc_task/qc_report` 表主要绑定 listing | **部分（演示）** |
| 3 | 上架与定价 | 卖家、平台运营 | 提报、审核、上架、阶梯价、库存 | 交易佣金、服务费 | 提报/审核/上架 L1（`PdoListingWriter`/`PdoListingReview`）；阶梯价表未写 | **已实现（上架）/部分（价格）** |
| 4 | 寻源与 BOM | 买家 | 上传 BOM、匹配、替代、报价 | BOM 配单服务费、佣金 | BOM 上传/解析真实，报价页 `DemoData`（`views/pages/quote.php:4`） | **部分** |
| 5 | 询价与比价 | 买家、卖家、供应商 | RFQ 创建/邀请/报价/比价/授标 | 佣金、线索/会员 | `RfqEngine` 仅引擎（`app/Data/RfqEngine.php`），无 RFQ 表/页面 | **规划（L3）** |
| 6 | 合同与订单 | 买家、企业、卖家 | 合同/PO、下单、拆单、状态 | GMV、佣金、服务费 | `sc_contract` 仅项目表单且恒 `draft`；订单为内存/会话 | **部分/规划** |
| 7 | 支付与分账 | 买家、支付机构、平台 | 支付、分账、退款、回调 | 支付通道费、分润 | 仅沙箱（`sandbox_payment*`），与订单脱钩 | **部分（沙箱）** |
| 8 | 履约与物流 | 卖家、平台仓、承运商 | 拣货、发货、运单、轨迹、签收 | 履约费、仓储费、物流费 | `ShipmentTracker`/`WarehouseAllocator` 仅引擎；无发货页 | **规划（L3）** |
| 9 | 结算与开票 | 平台财务、卖家 | 结算单、对账、发票、放款 | 佣金、服务费、金融分润 | `/seller/settlements` 是 `DemoData`（`views/pages/settlement.php:3`）；`settlement` 无应用写入 | **部分/规划** |
| 10 | 售后与争议 | 买家、卖家、平台客服 | 退货/换货/维修/退款/赔付/仲裁 | 赔付基金、服务费 | `AfterSalesService` 仅引擎；无 RMA 表/页 | **规划（L3）** |
| 11 | 数据与信用 | 平台 | 行为/交易/质检数据、信用、价格指数 | 数据订阅、API、金融分润 | 点评/信用 L1；`CreditTermsEngine`/`AnalyticsSnapshot` 未接线 | **部分/规划** |

### 2.4 角色与价值流的边界问题

- **买家 vs 企业买家**：`/account` 是个人买家中心，`/enterprise` 是企业采购页；两者没有统一组织/成员/审批模型，企业采购无法继承个人买家的订单/地址/发票。
- **卖家 vs 商家**：卖家账号没有商家成员/子账号；商家没有独立角色；KYC 绑定 store，而 store 无创建入口。
- **商家 vs 供应商**：`sc_supplier` 与 `store/merchant_profile` 是两套主体，无关联；供应商不能登录、不能报价、不能看跟单。
- **平台角色**：`admin` 通配所有权限；`finance` 只有只读汇总；`qc` 只能看质检页；没有客服/仓储/审批人角色。
- **游客/API**：公开 API 默认不强制 Token（`docs/API-AUTH.md:7-9`），不能作为商业化 API 产品对外。

---

## 3. 收入模型

> **重要：本章中的“规划口径”来自商业计划，不代表已发生收入；本章不给出任何实际收入数字。**

### 3.1 规划中的 7 条收入线（仅规划）

来源：`docs/material-platform/01-商业计划书.md:273-313`、`docs/material-platform/05-财务模型与单位经济.md:43-54`。

| # | 收入线 | 规划收费对象 | 规划计价 | 规划基准价 | 代码落点 | 状态 |
|---:|---|---|---|---|---|---|
| 1 | 处置服务费 / 寄售分成 | 工厂/机构 | 成交额比例 | 处置 8%–15%；寄售 20%–30% | `Pricing::consignment` 仅 20% 公式 | **部分实现（仅公式）** |
| 2 | 买断转售差价 | 买家 | 价差 | 买断原值 20%–35%，转售毛利 20%–30% | 无采购/自营/成本/库存所有权 | **规划** |
| 3 | 质检 / 数据化 / 仓储 / 履约 | 卖家/买家 | 批次/件/天 | 质检 80–300 元/批；仓储 1.5 元/托/日；履约 5–15 元/单 | `/qc` 演示；Warehouse/Shipment 引擎未接线 | **部分（演示）/规划** |
| 4 | 交易佣金 | 卖家 | GMV 比例 | 1.5%–2.5%，单笔封顶 2,000 元 | `commission_rule` + `CommissionCalculator` + `/admin/commission` | **部分实现（规则可用，未进结算）** |
| 5 | 会员 / 线索 / 推流 | 卖家/品牌 | 年费/CPC/CPM/CPT | 会员 3,880 / 6,880 元/年；CPC 0.5–3 元 | 线索池 L1；会员/广告未实现 | **部分（线索）/规划（会员/广告）** |
| 6 | 数据 / API / SaaS | 企业/开发者 | 订阅/调用量 | SaaS 1,980–29,800 元/年；API 1–10 万元/年 | 只读 API + Token/限流；无计量计费 | **部分实现** |
| 7 | 金融分润 | 买家/卖家 | 利差分成 | 0.5%–1.5%，与持牌机构 | `CreditTermsEngine` 仅引擎 | **规划（L3）** |

### 3.2 现状总表

| 收入线 | 可用系统 | 可用数据 | 可用 UI | 可用测试 | 状态 |
|---|---|---|---|---|---|
| 交易佣金 | `CommissionCalculator`、`PdoCommissionRuleRepository`（版本化规则） | `commission_rule`（种子 2%，连接器 8%） | `/admin/commission` 试算/新增/停用 | `tests/commission.php` 11 条（文档自述） | **部分实现** |
| 寄售/处置分成 | `Pricing::consignment`（20%）、`SettlementService`（内存） | 无处置协议、无结算单、无发票 | `/seller/settlements` 演示 | `tests/trade.php` 17 条（内存） | **部分实现（公式）** |
| 买断差价 | 无采购单/自营库存/成本核算；`InventoryValuation` 仅引擎 | `sc_inventory_lot.unit_cost` 字段，无采购流水 | 无 | `tests/inventory-valuation.php` 仅引擎 | **规划** |
| 质检/仓储/履约 | `qc_task`/`qc_report`；`WarehouseAllocator`/`ShipmentTracker` 引擎 | 质检表主要绑 listing；无服务 SKU/服务订单/计费 | `/qc` 演示；无仓储/物流页 | 引擎测试存在，无服务计费测试 | **部分/规划** |
| 会员/订阅 | `SubscriptionEngine`（纯数组） | 无计划表/订阅表/权益表 | 无 | `tests/subscription-engine.php` 11 条 | **规划（L3）** |
| 广告/线索/推流 | `PdoLeadRepository` + `sc_opportunity`；`ad_slot` 仅种子 | 线索数据可写；无曝光/点击/订单归因/账单 | `/leads`、`/customers` | `tests/lead-model.php` 9 条 | **部分（线索）/规划（广告）** |
| 数据/API/SaaS | `Api.php` 13 个只读/计算端点；`api_token`/`api_rate_limit` | 无用量计费、无租户配额、无数据产品 | `/developers`、`/admin/api-tokens` | `tests/api.php` 23 条、`tests/api-auth.php` 11 条 | **部分实现** |
| 金融/账期 | `CreditTermsEngine`（129 PASS，文档自述） | 无授信/AR/发票/逾期表写入 | 无 | `tests/credit-terms-engine.php` | **规划（L3）** |
| 物流/仓储增值 | `ShipmentTracker`（43 PASS）、`WarehouseAllocator`（57 PASS） | `shipment` 表存在但无写入；无仓租/操作费 | 无 | 引擎测试存在 | **规划（L3）** |

### 3.3 逐条审计

#### 3.3.1 交易佣金：规则有版本，金额没进交易

- **已实现**：`commission_rule` 支持 `rule_key + version`、类目、卖家类型、生效日期；`/admin/commission` 可试算、创建版本、停用；`CommissionCalculator` 计算比例 + 最低/最高费用（`material/platform/docs/COMMISSION.md:5-31`、`app/Domain/CommissionCalculator.php:9-33`、`app/Repository/PdoCommissionRuleRepository.php:19-36`）。
- **未闭环**：订单是内存对象，结算服务默认 20% 而不会读取 `commission_rule`；`SettlementService` 的佣金默认 `0.20`（`app/Domain/SettlementService.php:21-27`），不会调用 `PdoCommissionRuleRepository::resolve()`。因此后台规则与结算金额是两条路。
- **规则维度不足**：只有“类目 + 卖家类型 + 日期”；没有商家/企业/会员等级/活动/单笔封顶业务规则（封顶字段有，但计算只在试算页）。
- **测试**：`tests/commission.php` 覆盖规则版本/最低最高/回退；`tests/trade.php` 覆盖 20% 结算，但都不是 DB 端到端。

#### 3.3.2 处置服务费 / 寄售分成：只有一条公式，没有处置业务

- 规划中处置服务费是第 1 大收入（BP 35%–45%），包含诊断、签约、收货、质检、上架、成交、开票、回款一整套 SOP（`bp/01:179-198`）。
- 代码只有 `Pricing::consignment($gross, 0.20, qc, logistics, refund)` 一条公式（`app/Domain/Pricing.php:44-64`），没有处置协议、收货单、处置报告、服务费账单、发票。
- 寄售/买断/委托处置/竞拍四条供给路径在代码中没有模型区分；`listing.item_condition` 有“全新/散新/翻新/二手”，但没有“委托/寄售/买断”商业属性。
- 结论：**“寄售分成”不能作为已验证收入；目前只有公式级可行。**

#### 3.3.3 买断转售差价：没有采购与自营库存

- 买断需要采购价、库存所有权、跌价准备、销售成本、毛利核算；当前没有采购单/入库单/采购付款，也没有“平台自营库存”与“卖家寄售库存”的区分。
- `InventoryValuation` 有 FIFO/移动加权能力（`app/Data/InventoryValuation.php`），但未接任何页面/仓储；`sc_inventory_lot.unit_cost` 只在项目收货时使用。
- 结论：**买断收入为规划，不具备核算基础。**

#### 3.3.4 质检 / 仓储 / 履约：有作业面，没有可售卖服务

- 质检：`/qc/{id}` 全部读 `DemoData::qc()`，提交仅为 toast（`views/pages/qc.php:4,16`）；`qc_task`/`qc_report` 表存在且主要绑 listing（`database/generated/.../003_listing.sql:149-166`），没有“质检服务 SKU、报价、订单、报告交付、收费”。
- 仓储：`WarehouseAllocator` 只输出分配计划，不落库（`docs/WAREHOUSE-SYSTEM.md:5,14-15,384`）；没有仓租/操作费/入库费/出库费。
- 履约：`ShipmentTracker` 只做运单/轨迹/SLA 领域逻辑，不接承运商、不写库（`docs/LOGISTICS-SYSTEM.md:14-15,305`）。
- 结论：**质检/仓储/履约是“成本中心 + 引擎”，尚不是收入中心。**

#### 3.3.5 会员 / 订阅：只有一个纯数组引擎

- `SubscriptionEngine` 支持月付/年付、席位、试用、升级差价、取消、报价（`app/Data/SubscriptionEngine.php:13-50`），但构造时必须传入 plans 数组；没有 plans 表、订阅表、权益表、账单、发票。
- 文档明确“纯数组，不落库；与 payment/settlement 对接由上层完成”（`docs/SUBSCRIPTION-MEMBERSHIP.md:22-28`）。
- `/seller`、`/account`、`/pricing` 无会员入口；BP 的 3,880/6,880 元/年只是规划价。
- 结论：**会员收入为规划（L3 引擎原型）。**

#### 3.3.6 广告 / 线索 / 推流：线索可录，广告未建

- **已实现**：`sc_opportunity`（024）扩展了 `source/campaign/score/contact_name/contact_phone/owner`（`database/039_lead_model.sql`）；`PdoLeadRepository` 可创建线索、更新阶段、汇总漏斗；`/leads` 页面可新建线索、看线索池；`/customers` 有客户/商机（`app/Repository/PdoLeadRepository.php:11-45`、`views/pages/leads.php:4-34`）。
- **未实现**：`promotion_campaign`、`ad_slot`、`ad_event`、`ad_bill` 四张表在 004 中存在（`database/generated/.../004_bom_trade.sql:523-578`），种子只插入 4 个广告位（`006_seed.sql:264-269`）；应用层没有任何广告计划、曝光/点击上报、竞价、归因、账单、结算代码。
- 结论：**线索是 CRM 能力，不是“广告/推流收入”；广告计费为规划。**

#### 3.3.7 数据 / API / SaaS：有只读 API，没有数据商品

- API 端点只有物料/品类/报价/BOM/订单（内存）/状态机等 13 个只读或计算型端点（`app/Api.php:33-184`）；`/api/v1/enterprises`、`/api/v1/finance/summary`、`/api/v1/integration/*` 只在 `api/openapi.json` 中声明，实际未实现（`app/Api.php` 全文件）。
- API Token 有 scope/限流/吊销（`database/013_api_auth.sql`、`/admin/api-tokens`），但**没有用量计费、配额套餐、账单**；`api_rate_limit` 只是每 60 秒限流。
- `AnalyticsSnapshot` 只是只读聚合（`app/Data/AnalyticsSnapshot.php`），`EnterpriseSearchIndexer` 未接线；没有价格指数、替代料 API、EOL 预警 API 等数据产品。
- 结论：**API 是技术能力，不是 SaaS/数据收入；SaaS 无订阅、无租户、无计费。**

#### 3.3.8 金融 / 账期：有能力无产品

- `CreditTermsEngine` 覆盖额度/账期/AR 账龄/逾期/风险/冻结建议（`docs/CREDIT-TERMS-SYSTEM.md:7-27,347-375`），但明确“不查询、不回写 sales_order/settlement/ar_invoice/sc_enterprise_metric；只输出建议”（`docs/CREDIT-TERMS-SYSTEM.md:18-27`）。
- 没有客户授信维护页、没有下单额度校验、没有 AR 账龄看板、没有逾期冻结执行、没有发票/应收表写入；`sc_customer.credit_limit` 只在新建客户表单里出现（`views/pages/customers.php:39`）。
- 没有与持牌金融机构的合作/分润协议；BP 的“金融分润 0.5%–1.5%”没有落点。
- 结论：**金融/账期为规划，不能计入收入。**

#### 3.3.9 物流 / 仓储增值：只有引擎

- `ShipmentTracker` 覆盖运单状态机/轨迹/SLA（`app/Data/ShipmentTracker.php`），`WarehouseAllocator` 覆盖多仓分配/预留/调拨建议（`app/Data/WarehouseAllocator.php`），但都没有页面/路由/DB 写入。
- 没有运费模板、仓租规则、操作费规则、保价/保险；没有承运商适配器。
- 结论：**物流/仓储增值为规划。**

### 3.4 收入数据真实性声明

**本审计未发现平台存在可核验的真实收入数据。** 证据与边界如下：

1. **没有订单流水。** `sales_order`/`sales_order_line` 表存在，但应用层没有写入；`grep "INSERT INTO sales_order"` 仅命中测试夹具（如 `tests/finance-summary.php:21-26`），`app/` 下无写入。订单页优先读会话内存 `OrderStore`，否则读 `DemoData`（`views/pages/order.php:4`）。
2. **没有结算流水。** `SettlementService` 是内存对象（`app/Domain/SettlementService.php:4-55`）；`/seller/settlements` 页面直接写死金额 `¥36,200 / ¥28,960 / 2`（`views/pages/settlement.php:12`）；`PdoFinanceRepository` 读 `settlement` 表，但应用层没有写入。
3. **没有发票流水。** `invoice` 表存在（`database/generated/.../004_bom_trade.sql:385`），`InvoiceTaxEngine` 未接线；`/seller/settlements` 的“申请开票”按钮无 href（`views/pages/settlement.php:9`）。
4. **没有真实支付。** 只有 `sandbox_payment*` 沙箱表（`database/011_sandbox_payment.sql`），页面明确“仅沙箱，不接真实资金”（`views/pages/admin-payments.php:20`）；`PAYMENT-SANDBOX.md:38-45` 列出生产边界。
5. **财务/经营页大量零值或演示值。** `/finance` 读 `sales_order/settlement`，无数据时为 0；`/admin` 用 `DemoData::kpis()`（`views/pages/admin.php:3`）；`/enterprise` 写死“年度采购额 ￥1.2M、准时交付率 86%（演示数据）”（`views/pages/enterprise.php:20-23`）；`/projects` 写死“项目库存 ￥212.5K”（`views/pages/projects.php:14`）；`/head` 首页“120+ 源头工厂、1,200+ 活跃买家”是演示文案（`views/pages/home.php:71`）。
6. **财务计划不是实际数据。** BP/财务模型中的 GMV 4,000 万、净收入 540 万、EBITDA −450 万等，是规划/情景模型（`bp/05:68-104`），不是经营结果；`BUSINESS-ALIGNMENT.md:38` 也明确“不能用当前 Demo 数据对外报财务预测”。

> **对外披露规则：** 在真实订单、支付、结算、发票、对账均落库并通过财务复核前，任何页面演示数字、文档预测、测试样例都不得作为收入/GMV/毛利对外披露。

### 3.5 费率与计费口径冲突

| 口径 | 规划值（BP） | 代码/种子值 | 证据 | 风险 |
|---|---|---|---|---|
| 交易佣金（默认） | 1.5%–2.5%，封顶 2,000 元 | 种子 2%（min 1 / max 2,000） | `database/generated/.../006_seed.sql:243-245` | 与 BP 接近，但未接入结算 |
| 交易佣金（回退） | 不应高于 2.5% | 20% | `app/Repository/PdoCommissionRuleRepository.php:35` | 无匹配规则时按 20% 收，远超 BP |
| 交易佣金（连接器） | 1.5%–2.5% | 8%（min 2 / max 50） | `bin/seed-commission.php:20` | 类目规则与 BP/默认值冲突 |
| 寄售分成 | 20%–30% | 20%（硬编码默认） | `app/Domain/Pricing.php:48`、`app/Domain/SettlementService.php:23` | 与 BP 区间部分一致，但无合同/结算 |
| 沙箱分账 | — | 平台 10% / 卖家 90% | `app/Repository/PdoSandboxPaymentRepository.php:51-55` | 与 2%/8%/20% 三套口径都不一致 |
| 报价服务费 | 2%–4% | 默认 3%（可传参） | `app/Domain/Pricing.php:24` | 无最低服务费、无配置页、无发票 |
| 质检费 | 80–300 元/批；货值 ≥5,000 全检 | `qc_fee` 任意入参，无门槛 | `app/Domain/Pricing.php:21`、`bp/01:294-313` | 无法防止小额订单被质检费吃掉 |
| 仓储/物流 | 1.5 元/托/日；5–15 元/单 | 无计费实现 | — | 只有成本，没有收入 |
| 会员 | 3,880 / 6,880 元/年 | 无 | `docs/SUBSCRIPTION-MEMBERSHIP.md` | 规划 |
| 广告 | CPC/CPM/CPT | 无 | `006_seed.sql:264-269`、`004:523-578` | 规划 |
| SaaS/API | 1,980–29,800 元/年；1–10 万元/年 | 无计费 | `bp/01:294-313` | 规划 |
| 税率 | 自营 13%；佣金/服务 6% | 报价默认 13%；无开票/税控 | `app/Domain/Pricing.php:25`、`bp/06:92-110` | 三流不一致风险 |

**结论：** 当前无法从代码中稳定回答“平台按什么费率、向谁、在哪个环节收多少钱”。在统一费率与计费入口之前，不应上线真实收款，也不应对外承诺佣金/服务费比例。

---

## 4. 交易模型

### 4.1 端到端现状

| 环节 | 应有能力 | 现状 | 关键证据 | 状态 |
|---|---|---|---|---|
| 询价/RFQ | 询价单、邀请、截止、报价、比价、授标 | 只有 `RfqEngine`（纯内存） | `app/Data/RfqEngine.php`、`docs/RFQ-SYSTEM.md:7-28` | **规划（L3）** |
| 报价 | 报价单、有效期、阶梯价、税/运费 | `/bom/{id}` 读 `DemoData`；API 可算报价 | `views/pages/quote.php:4`、`app/Domain/Pricing.php:15-42` | **部分** |
| 合同 | 合同台账、审批、电子签、履约 | 仅项目表单写 `sc_contract`，状态恒 `draft` | `app/Repository/PdoSupplyChainRepository.php:415-430` | **部分（窄）** |
| 订单 | 下单、拆单、状态机、订单列表 | `OrderService` 内存；`OrderStore` 会话；无 `/orders` 列表 | `app/Domain/OrderService.php:15-35`、`views/pages/order.php:4` | **部分/规划** |
| 支付/分账 | 支付单、回调、退款、分账、对账 | 仅沙箱；与订单/结算不联动 | `database/011_sandbox_payment.sql`、`views/pages/admin-payments.php` | **部分（沙箱）** |
| 履约/物流 | 发货、运单、轨迹、签收 | 只有 `ShipmentTracker` 引擎；订单页按钮 toast | `app/Data/ShipmentTracker.php`、`views/pages/order.php:36` | **规划（L3）** |
| 结算/对账 | 结算单、账本、对账、放款 | `SettlementService` 内存；页面演示 | `app/Domain/SettlementService.php`、`views/pages/settlement.php:3,12` | **部分/规划** |
| 发票/税务 | 开票申请、开票、红冲、下载 | `invoice` 表 + `InvoiceTaxEngine` 引擎 | `database/generated/.../004_bom_trade.sql:385`、`app/Data/InvoiceTaxEngine.php` | **规划（L3）** |
| 售后/RMA | 退货/换货/维修/退款/争议 | `AfterSalesService` 引擎；无表无页 | `app/Data/AfterSalesService.php`、`docs/AFTER-SALES-SYSTEM.md:24,474,829` | **规划（L3）** |
| 账期/信用 | 授信、账期、AR 账龄、冻结 | `CreditTermsEngine` 引擎；无 UI/无执行 | `app/Data/CreditTermsEngine.php`、`docs/CREDIT-TERMS-SYSTEM.md:18-27` | **规划（L3）** |

### 4.2 RFQ / 询价

- 引擎已覆盖：创建 RFQ、供应商邀请、报价截止、报价校验（资格/币种/MOQ/交期/税率/金额）、横向比价、单授/拆单授标、未中标原因、部分授标（`docs/RFQ-SYSTEM.md:4-28,405-447`）。
- 没有：`rfq`/`rfq_line`/`rfq_invite`/`rfq_quote` 表、RFQ 页面、卖家报价台、受邀供应商入口、授标结果写回、审批、通知。
- 现有“报价”只是项目内单行 `sc_quote` 表单（`views/pages/project-detail.php:225-236`），不是 RFQ。
- 结论：**RFQ 为 L3，不能用于真实询价。**

### 4.3 合同

- 现有合同是项目子表 `sc_contract`，通过 `/projects/{id}/contract` 写入，状态固定 `draft`（`app/Repository/PdoSupplyChainRepository.php:415-430`）。
- 没有全局合同台账、审批、电子签、版本、到期提醒、履约跟踪、附件；`004.contract` 表存在但未使用（`database/generated/.../004_bom_trade.sql:279`）。
- 结论：**合同是项目附注，不是可执行合同。**

### 4.4 订单

- `OrderService::create()` 能校验行、调用 `Pricing::quote()`、生成 `SO-` 编号并置 `pending_payment`（`app/Domain/OrderService.php:15-35`），但只返回数组，不落库。
- API `/api/v1/orders` 把订单写入 `OrderStore` 会话（最多 20 条），刷新即失效（`docs/TRADE.md:49`、`app/Api.php:107-122`）。
- 没有 `/orders` 列表、结算页、地址簿、发票抬头、拆单/部分下单、改价审批、订单状态机落库。
- 结论：**订单是演示对象。**

### 4.5 支付 / 分账

- 只有沙箱：`sandbox_payment`/`sandbox_payment_split`/`sandbox_refund`；创建→捕获→分账→退款→对账（`docs/PAYMENT-SANDBOX.md:11-22`）。
- 分账固定平台 10%/卖家 90%（`app/Repository/PdoSandboxPaymentRepository.php:51-55`），与佣金规则 2%/8%/20% 不一致。
- 内存版 `PaymentService`/`LedgerService`/`PaymentCallbackService` 只用于公式/状态测试（`docs/FINANCE.md:5-71`）；无真实网关、无清算、无分账接收方 KYC、无退款审批。
- 没有把支付结果回写订单 `paid_amount/status`，也没有把支付/结算/账本打通。
- 结论：**支付是演练，不是收款能力。**

### 4.6 结算 / 对账

- `SettlementService::fromOrder()` 以订单 `pricing.goods` 为成交额、默认 20% 佣金、扣质检/物流/退款，生成 `ST-` 编号，状态 `pending`（`app/Domain/SettlementService.php:15-42`）。
- 没有 `settlement`/`settlement_line` 写入、没有结算周期/T+7、没有卖家对账单、没有差异挂起、没有放款。
- `/seller/settlements` 是 `DemoData::settlements()`，金额写死（`views/pages/settlement.php:3,12`）；`/finance?as=seller` 读 `settlement` 表，但表无业务写入（`app/Repository/PdoFinanceRepository.php:57-102`）。
- `PaymentReconciliation` 可对账，但只读、纯内存、输出 findings，不落库、不生成工单（`docs/PAYMENT-SYSTEM.md:17-25,285-295`）。
- 结论：**结算为部分/规划，不能给卖家回款。**

### 4.7 售后 / RMA

- `AfterSalesService` 覆盖四类售后（退货退款/换货补发/维修/仅退款）、资格校验、RMA 状态机、退款/折旧/重新上架费、库存影响建议、SLA（`docs/AFTER-SALES-SYSTEM.md:7-27`）。
- 明确“本批未建表”，RMA 持久化仍建议新增（`docs/AFTER-SALES-SYSTEM.md:24,474,829`）；订单页“申请售后”无 href（`views/pages/order.php:16`）。
- 没有退款执行、结算冲减、退货入库/不良品隔离、争议仲裁。
- 结论：**售后为 L3，不可办理。**

### 4.8 账期 / 信用

- `CreditTermsEngine` 已覆盖额度/账期/AR 账龄/逾期/风险/冻结建议（`docs/CREDIT-TERMS-SYSTEM.md:7-27`）。
- 没有授信主数据维护、没有下单额度校验、没有 AR 账龄页面、没有超额拦截、没有冻结/解冻执行、没有与发票/结算/催收联动。
- 文档明确 `settlement` 是“平台→卖家”的应结，**不能**当客户 AR（`docs/CREDIT-TERMS-SYSTEM.md:313-323`）；当前代码也没有客户应收表。
- 结论：**账期为 L3，不能用于真实赊销。**

### 4.9 发票 / 税务

- `invoice` 表存在（`database/generated/.../004_bom_trade.sql:385`），`InvoiceTaxEngine` 引擎存在，但无申请/开票/红冲/下载/税控适配器页面。
- 结算页“申请开票”按钮无 href（`views/pages/settlement.php:9`）；没有发票状态、票面、抬头、税号、电子发票。
- 结论：**发票为规划，企业客户无法报销/抵扣，B 端交易不完整。**

### 4.10 状态机

- `StateMachine` 定义了 listing/order/payment/settlement/qc_task/after_sales 六类状态机（`app/Domain/StateMachine.php:11-65`），非法流转抛 `DomainException`。
- 实际只有 listing 通过 `PdoListingReview` 改状态并写审计；订单/支付/结算/售后/质检没有 DB 状态机执行。
- 文档与实现有细微不一致：`docs/TRADE.md:40-41` 写结算 `pending → cancelled`，`StateMachine` 只有 `frozen → cancelled`（`app/Domain/StateMachine.php:41-48`）。
- 结论：**状态机是规则资产，不是业务执行层。**

---

## 5. 供应链模型

### 5.1 供应链能力总表

| 能力 | 现状 | 证据 | 状态 |
|---|---|---|---|
| 物料主数据 | `sc_material` + `/materials`；`material` 表 + listing 提报；旧库 `legacy_part` 约 2.5 万条 | `database/026_material_master.sql`、`views/pages/materials.php`、`database/015_legacy_parts.sql` | **部分实现** |
| 替代料 | `sc_alternative` + 企业物料页展示；BOM 匹配在内存区分替代/缺料 | `database/018_material_alternative.sql`、`views/pages/enterprise-materials.php:23-29` | **部分实现** |
| 库存/仓储 | `stock_*`（002）与 `sc_inventory_lot/txn`（016）两套；项目批次/预留/领料可写；无通用出入库/调拨/盘点 | `database/generated/.../002_inventory.sql`、`database/016_supply_chain_core.sql` | **部分实现** |
| 需求/预测/缺口 | `sc_demand`、`sc_forecast`、`sc_shortage`、`sc_allocation`；项目详情页可写 | `database/016`、`database/019`、`database/020`、`database/021`、`views/pages/project-detail.php` | **部分实现** |
| 跟单 | `sc_followup_case/event/notification` + `/enterprise/followup`；8 阶段推进、自动通知 | `database/043_supply_followup.sql`、`views/pages/enterprise-followup.php` | **已实现（窄）** |
| 质检（IQC） | `sc_inspection` 通过 `SupplyChainService::receiveAndInspect()` 写入；无 UI/无让步接收/复检/CAPA | `app/Domain/SupplyChainService.php:31-39` | **部分实现（服务层）** |
| 质检（listing QC） | `qc_task`/`qc_report` 绑 listing；`/qc` 演示 | `database/generated/.../003_listing.sql:149-166`、`views/pages/qc.php:4` | **部分/演示** |
| 物流 | `shipment` 表 + `ShipmentTracker` 引擎；无发货页/轨迹/签收 | `database/generated/.../004_bom_trade.sql:351`、`app/Data/ShipmentTracker.php` | **规划（L3）** |
| 采购/PO | 企业物料申请/签核/采购记录；无 PO 表/收货单/三单匹配 | `database/040_enterprise_material_flow.sql`、`views/pages/enterprise-materials.php` | **部分（窄）** |
| 供应商准入 | `sc_supplier` + 资质；`SupplierQualification` 引擎未接线 | `database/025_supplier_master.sql`、`app/Data/SupplierQualification.php` | **部分（数据）/规划（准入）** |
| 项目/NPI | `sc_project`/`sc_project_event`；项目详情页可写需求/BOM/合同/报价/分配/预测/缺口/替代 | `database/016_supply_chain_core.sql`、`views/pages/project-detail.php` | **部分实现** |

### 5.2 物料与替代料

- `sc_material` 有料号/名称/分类/品牌/单位/规格/生命周期/MOQ/参考价（`database/026_material_master.sql`）；`/materials` 可搜索、可创建（`views/pages/materials.php`）。
- 但买家搜索仍以 `title+spec` 字符串包含为主，未使用 `attr_def/material_attr` 做封装/电压/温度/生命周期等结构化筛选（`views/pages/search.php:7-10`；`BUYER-SELLER-SERVICE-RESEARCH.md:137-142`）。
- 替代料只在企业物料页展示；买家详情页无“替代型号 + 价差 + 交期差 + 验证状态”，BOM 匹配的替代结果不落库。
- 结论：**物料主数据可用，选型/替代能力未产品化。**

### 5.3 库存与仓储

- 两套库存模型并存：`stock_lot/stock_txn/stock_balance/stock_reservation`（002）与 `sc_inventory_lot/sc_inventory_txn`（016）。前者 PHP 基本不用；后者通过 `PdoSupplyChainRepository` 服务项目域（`database/generated/.../002_inventory.sql:48-168`、`database/016_supply_chain_core.sql:61-149`）。
- `/inventory` 只做库存政策与预测（`sc_inventory_policy/sc_inventory_forecast`，044），没有通用入库/出库/调拨/盘点/预留释放页面；`/supply-chain` 是写死演示数字（`views/pages/supply-chain.php:11-39`）。
- `WarehouseAllocator` 只输出计划，不落库（`docs/WAREHOUSE-SYSTEM.md:5,14-15`）；`InventoryValuation` 只计算批次成本，不落库（`docs/INVENTORY-VALUATION.md:6-8`）。
- 结论：**项目批次库存可用；通用库存台账/成本/分配不可运营。**

### 5.4 跟单

- `sc_followup_case` 8 阶段（备料→生产→运输→物流→交付→检验→付款→关闭），`sc_followup_event` 事件，`sc_followup_notification` 通知（`database/043_supply_followup.sql`）。
- `/enterprise/followup` 可建单/推进/看事件/看通知（`views/pages/enterprise-followup.php:12-29`）；`tests/supply-followup.php` 12 条（文档自述）。
- 但跟单是手工建单，`po_ref` 只是文本，不关联 PO/订单；通知 `recipient_user_id` 为空（`app/Repository/PdoSupplyFollowupRepository.php:113-116`）；无外部渠道（邮件/短信/企业微信）、无逾期升级。
- 结论：**跟单可用但“人肉驱动”，不是自动化供应链。**

### 5.5 质检

- 项目域 IQC：`receiveAndInspect()` 收货后写 `sc_inspection`，结果 pass/fail（`app/Domain/SupplyChainService.php:31-39`），但无 `/inspection` 页面，无不良代码/复检/让步接收/CAPA。
- Listing 质检：`qc_task`/`qc_report` 表存在（`003_listing.sql:149-166`），但 `/qc/{id}` 读 `DemoData`，提交按钮 toast（`views/pages/qc.php:4,16`）；没有质检报告 PDF/二维码/扫码验真。
- 结论：**质检是“数据字段 + 演示页”，不是可交付的质检服务。**

### 5.6 物流

- `shipment` 表存在（`004_bom_trade.sql:351`），`ShipmentTracker` 有状态机/轨迹/SLA（`app/Data/ShipmentTracker.php`），但全站无发货入口、无运单号、无轨迹页、无签收动作。
- 订单页“确认收货”是 toast（`views/pages/order.php:36`）；没有“收货→结算”的触发。
- 结论：**物流为 L3，交付过程不可见。**

### 5.7 采购 / PO

- 企业物料流程有申请、签核、采购记录（`sc_material_request/sc_material_approval/sc_material_procurement`，040），页面可批准/生成采购单（`views/pages/enterprise-materials.php:32-64`）。
- 但没有 PO 主表/行表、收货单、三单匹配（PO—收货—发票），`sc_material_procurement` 只有数量/单价/金额/状态，无供应商选择、无 PO 号、无行明细（`database/040_enterprise_material_flow.sql:37-51`）。
- 结论：**采购是“申请记录”，不是采购执行。**

---

## 6. SaaS / 多租户 / 会员 / 分层权益

### 6.1 多租户

| 维度 | 现状 | 证据 | 状态 |
|---|---|---|---|
| 租户主数据 | `sc_enterprise` + `sc_enterprise_member` + `sc_enterprise_metric`；企业类型 buyer/seller/both | `database/032_commercial_enterprise.sql` | **部分实现（表）** |
| 租户上下文 | `TenantGuard` 类存在（bind/assert/scope/guardSql），但未被 Router/仓储使用 | `app/Data/TenantGuard.php`、`docs/TENANT-ISOLATION.md:1-26` | **规划（L3）** |
| 数据隔离 | 企业物料申请 `enterprise_id=0`；供应商/跟单/物料列表不按企业过滤；无 RLS | `app/Router.php:430`、`PdoEnterpriseMaterialRepository.php:32-40` | **未实现** |
| 商家隔离 | `MerchantContext` 只解析一个 store；admin 跨店；无 merchant 成员表 | `app/Security/MerchantContext.php` | **部分** |
| 企业成员/角色 | 表有 owner/admin/buyer/seller/viewer，但无邀请/登录/权限 UI | `database/032_commercial_enterprise.sql:27-39` | **部分（表）** |

**结论：平台是“单库单应用 + 企业档案表”，不是多租户 SaaS。** 没有租户级数据隔离，不能把多个企业放到同一生产实例中做真实采购。

### 6.2 SaaS

| 能力 | 现状 | 证据 | 状态 |
|---|---|---|---|
| 套餐/计划 | 无 plans 表；`SubscriptionEngine` 需外部传 plans 数组 | `app/Data/SubscriptionEngine.php:7-10` | **规划** |
| 订阅/续费 | 只有内存 `subscribe/changePlan/cancel/quote`；无订阅单/发票/支付 | `docs/SUBSCRIPTION-MEMBERSHIP.md:22-28` | **规划（L3）** |
| 席位/配额 | 引擎支持 max_seats；无权益执行/超限拦截 | `SubscriptionEngine.php:13-21` | **规划** |
| 计费/用量 | 无计费表、无账单、无用量；`api_rate_limit` 只是限流 | `database/013_api_auth.sql` | **未实现** |
| 租户开通 | 无企业入驻 UI/审核/开通流程 | `PdoEnterpriseRepository::createPending` 只被测试调用 | **规划** |
| 数据导出/API | 只读 API + Token；无企业级 API/EDI/Webhook | `app/Api.php`、`docs/API.md` | **部分** |

**结论：SaaS 目前是“可部署的内部系统”，不是“按企业售卖、按席位数/用量计费”的 SaaS 产品。**

### 6.3 会员 / 订阅

- 商业计划规划卖家会员基础 0 元、专业 3,880 元/年、旗舰 6,880 元/年（`bp/01:294-313`）；代码没有任何会员计划、价格、权益、购买、到期、续费、发票。
- `SubscriptionEngine` 的 features 只是输出字段，没有权益判定函数；`PartyTiering` 的权益（佣金折扣/流量/服务费减免/账期）也没有落地（`docs/PARTY-TIERING.md:6-20,122-145`）。
- 结论：**会员收入为规划；不能把 `SubscriptionEngine` 测试当作会员功能上线。**

### 6.4 买家/卖家分层与权益

- `PartyTiering` 已实现 S/A/B/C/D 分层、RFM+交易额+订单数+信用分、升级/降级缓冲、保护期、风险强制降级、佣金/流量/服务费/账期权益（`docs/PARTY-TIERING.md:6-20`）。
- 但它是纯数组、无数据库、无页面；明确不写 `sc_enterprise`/`commission_rule`/`settlement`（`docs/PARTY-TIERING.md:122-145`）。
- 现有 `commission_rule` 没有会员/分层维度；结算也没有把分层折扣作为参数；信用账期没有按分层授信。
- 结论：**分层权益为 L3；当前佣金、流量、账期均不体现会员等级。**

### 6.5 企业规模化（100k / 1M）

- `sc_enterprise` 表按 10 万企业设计，`enterprises` 公开名录支持游标分页、类型/行业/地区筛选（`database/032_commercial_enterprise.sql`、`views/pages/enterprises.php`）。
- 但没有任何真实企业导入；没有企业入驻/成员/角色/审核 UI；没有企业工作台；没有 100k/1M 数据/压测（`COMMERCIAL-SCALE-BLUEPRINT.md:140-141` 明确 out of scope）。
- 结论：**“10 万企业”是数据模型目标，不是现有运营规模；不得对外宣称已有企业/买家/卖家规模。**

---

## 7. 系统 / 数据 / UI / 测试支撑矩阵

> 说明：本节每个模型给出“系统支撑（代码/表）—数据支撑（是否有真实写入）—UI 支撑（页面是否真实）—测试支撑（是否有专项测试）—状态”。测试 PASS 数均为文档/测试自述，未在本轮运行。

### 7.1 收入模型

| 收入模型 | 系统支撑 | 数据支撑 | UI 支撑 | 测试支撑 | 状态 |
|---|---|---|---|---|---|
| 交易佣金 | `commission_rule`、`CommissionCalculator`、`PdoCommissionRuleRepository` | 规则可写；结算不消费 | `/admin/commission` 可用 | `tests/commission.php` 11；`tests/trade.php` 17（内存） | **部分实现** |
| 寄售/处置分成 | `Pricing::consignment`、`SettlementService` | 无处置合同/结算单 | `/seller/settlements` 演示 | `tests/trade.php` 17 | **部分（公式）** |
| 买断差价 | `InventoryValuation` 引擎 | 无采购/自营/成本流水 | 无 | `tests/inventory-valuation.php` | **规划** |
| 质检/仓储/履约 | `qc_task/qc_report`、`WarehouseAllocator`、`ShipmentTracker` | listing 质检表；项目 IQC；无服务计费 | `/qc` 演示；无仓储/物流页 | `tests/supply-chain.php`、`tests/warehouse-allocator.php` 等 | **部分/规划** |
| 会员/订阅 | `SubscriptionEngine` | 无 plans/订阅/权益表 | 无 | `tests/subscription-engine.php` 11 | **规划（L3）** |
| 广告/线索/推流 | `PdoLeadRepository`、`sc_opportunity`；`ad_*` 空表 | 线索可写；广告无事件/账单 | `/leads`、`/customers` | `tests/lead-model.php` 9 | **部分（线索）/规划（广告）** |
| 数据/API/SaaS | `Api.php`、`api_token`/`api_rate_limit` | 无用量/计费 | `/developers`、`/admin/api-tokens` | `tests/api.php` 23、`api-auth.php` 11 | **部分实现** |
| 金融/账期 | `CreditTermsEngine` | 无授信/AR/发票 | 无 | `tests/credit-terms-engine.php` | **规划（L3）** |
| 物流/仓储增值 | `ShipmentTracker`、`WarehouseAllocator` | 无运费/仓租/账单 | 无 | 引擎测试存在 | **规划（L3）** |

### 7.2 交易模型

| 交易模型 | 系统支撑 | 数据支撑 | UI 支撑 | 测试支撑 | 状态 |
|---|---|---|---|---|---|
| RFQ/询价 | `RfqEngine` | 无 RFQ 表/写入 | 无 | `tests/rfq-engine.php` 85（文档自述） | **规划（L3）** |
| 报价/定价 | `Pricing`、`PricingEngine`、`Api /quotes` | 报价不落库；页面演示 | `/bom/{id}` 演示 | `tests/run.php`、`pricing-engine.php` 65 | **部分** |
| 合同 | `sc_contract`（项目子表） | 仅项目表单写，恒 `draft` | `/projects/{id}` 表单 | `tests/supply-chain.php` 等 | **部分（窄）** |
| 订单 | `OrderService`、`OrderStore`、`sales_order` 空表 | 内存/会话；无 DB 写入 | `/orders/{id}` 会话/Demo | `tests/trade.php` 17 | **部分/规划** |
| 支付/分账 | `sandbox_payment*`、`PaymentService`/`LedgerService` | 沙箱可写；与订单脱钩 | `/admin/payments` | `tests/payment-sandbox.php` 10、`finance.php` 21 | **部分（沙箱）** |
| 结算/对账 | `SettlementService`、`settlement` 空表、`PaymentReconciliation` | 无结算写入；对账只读 | `/seller/settlements` 演示 | `tests/trade.php`、`payment-reconciliation.php` 42 | **部分/规划** |
| 发票/税务 | `invoice` 空表、`InvoiceTaxEngine` | 无开票写入 | 无 | `tests/invoice-tax-engine.php` | **规划（L3）** |
| 售后/RMA | `AfterSalesService` | 无 RMA 表/写入 | 无 | `tests/after-sales-service.php` 84 | **规划（L3）** |
| 账期/信用 | `CreditTermsEngine` | 无授信/AR 表 | 无 | `tests/credit-terms-engine.php` 129 | **规划（L3）** |

### 7.3 供应链模型

| 供应链模型 | 系统支撑 | 数据支撑 | UI 支撑 | 测试支撑 | 状态 |
|---|---|---|---|---|---|
| 物料主数据 | `sc_material`、`material`、`legacy_part` | `sc_material` 可写；legacy 只读 | `/materials`、`/search`、`/category` | `tests/material-master.php` 等 | **部分实现** |
| 替代料 | `sc_alternative`、`BomMatcher` | 表可写（项目/企业页） | `/enterprise/materials`；买家侧无 | `tests/enterprise-material-flow.php` 10 | **部分实现** |
| 库存/仓储 | `sc_inventory_lot/txn`、`WarehouseAllocator` | 项目域可写；通用库存无 | `/inventory` 预测；`/supply-chain` 演示 | `tests/supply-chain.php`、`warehouse-allocator.php` 57 | **部分实现** |
| 需求/预测/缺口 | `sc_demand/forecast/shortage/allocation` | 项目详情可写 | `/projects/{id}` | `tests/supply-chain.php` 等 | **部分实现** |
| 跟单 | `sc_followup_*` | 可写；通知无收件人 | `/enterprise/followup` | `tests/supply-followup.php` 12 | **已实现（窄）** |
| 质检 | `qc_task/qc_report`、`sc_inspection` | listing QC 无写入；项目 IQC 可写 | `/qc` 演示 | 无 UI 测试 | **部分/演示** |
| 物流 | `shipment`、`ShipmentTracker` | 无运单写入 | 无 | `tests/shipment-tracker.php` 43 | **规划（L3）** |
| 采购/PO | `sc_material_request/approval/procurement` | 可写；无 PO/收货 | `/enterprise/materials` | `tests/enterprise-material-flow.php` 10 | **部分（窄）** |
| 供应商准入 | `sc_supplier`、`SupplierQualification` | 档案/资质可写；准入未接 | `/suppliers` | `tests/supplier-master.php` 8、`supplier-qualification.php` 32 | **部分/规划** |

### 7.4 SaaS / 多租户 / 会员

| 能力 | 系统支撑 | 数据支撑 | UI 支撑 | 测试支撑 | 状态 |
|---|---|---|---|---|---|
| 多租户隔离 | `TenantGuard`、`sc_enterprise*` | 无租户过滤/无 RLS | `/enterprises` 只读 | `tests/tenant-guard.php` 12（纯类） | **规划（未接线）** |
| 企业账户/成员 | `sc_enterprise_member`、`PdoEnterpriseRepository` | 成员方法只被测试调用 | 无 | `tests/enterprise-scale.php` 17 | **部分（表/仓储）** |
| SaaS 订阅/计费 | `SubscriptionEngine` | 无 plans/订阅/账单 | 无 | `tests/subscription-engine.php` 11 | **规划（L3）** |
| 会员权益 | `PartyTiering` | 无分层快照/权益表 | 无 | `tests/party-tiering.php` 27 | **规划（L3）** |
| 企业规模化 | `sc_enterprise` 表/索引 | 无真实导入 | `/enterprises` 名录 | 同上 | **部分（只读）** |

### 7.5 横切能力

| 能力 | 系统支撑 | 数据支撑 | UI 支撑 | 测试支撑 | 状态 |
|---|---|---|---|---|---|
| 认证/RBAC | `Auth`、`Rbac`、`LoginThrottle` | 演示账号/DB 用户 | 登录页/路由保护 | `tests/auth.php` 24 等 | **部分实现** |
| 审计 | `audit_log` | 仅 listing/点评写入 | `/admin/credits` 部分 | 无全链路审计测试 | **部分** |
| 幂等 | `idempotency_key`、`PdoListingWriter` | listing/沙箱可用 | 提报表单隐藏键 | `tests/listing-writer.php` | **部分** |
| 消息/工单 | `sc_conversation/message`、`sc_service_ticket` | 可写 | `/messages`、`/support` | `tests/messaging.php` 12、`service-ticket.php` 13 | **已实现（用户侧）** |
| 通知 | 仅跟单表 | 无统一收件箱 | 无 | `tests/supply-followup.php` | **部分** |
| API | `Api.php`、`ApiAuth`、`ApiRateLimiter` | token/限流可写 | `/developers`、`/admin/api-tokens` | `tests/api.php` 23、`api-auth.php` 11 | **部分实现** |

---

## 8. 商业闭环缺口清单（P0 / P1 / P2）

> 说明：
> - **P0 = 不修复就不能真实交易/收款/合规**；P1 = 决定体验、复购与增购；P2 = 增长与壁垒。
> - 每条包含“现状与证据”，验收标准写在缺口描述内；不在本审计中给工期与金额（避免伪造）。
> - 共 **59 条**：P0 24 条、P1 27 条、P2 8 条。

### 8.1 P0（24 条）

| ID | 缺口与验收标准 | 现状与证据 |
|---|---|---|
| BM-P0-01 | 统一商业模型与费率口径：明确自营/撮合/寄售/买断边界；佣金、服务费、质检费、仓储费、税率一套口径；文档、后台规则、结算公式、沙箱分账一致 | 2% / 8% / 10% / 20% 四套费率并存：`006_seed.sql:243-245`、`bin/seed-commission.php:20`、`PdoSandboxPaymentRepository.php:51-55`、`Pricing.php:48`、`PdoCommissionRuleRepository.php:35`；BP 为 1.5%–2.5%（`bp/05:43-54`） |
| BM-P0-02 | 订单落库与订单列表：`sales_order`/`sales_order_line` 写入、状态机、幂等键、买家/卖家 `/orders` 列表、订单详情读 DB | `OrderService` 仅内存（`OrderService.php:15-35`）；`OrderStore` 会话（`Api.php:107-122`）；无 `/orders` 列表；应用层无 `INSERT INTO sales_order` |
| BM-P0-03 | 结算落库与结算单：订单完成→生成 `settlement`/`settlement_line`→状态机→卖家结算页读 DB→T+7 规则 | `SettlementService` 内存（`SettlementService.php:15-42`）；`/seller/settlements` 读 `DemoData`（`settlement.php:3,12`）；`PdoFinanceRepository` 只读 `settlement`（`PdoFinanceRepository.php:68`） |
| BM-P0-04 | 支付与订单联动：沙箱支付先回写订单；生产接持牌机构分账/银行存管，货款不落平台自有账户，回调验签/幂等/对账 | 沙箱与订单脱钩（`PAYMENT-SANDBOX.md:38-45`）；无真实网关；`RISK-REGISTER.md:8-9` R4/R12 |
| BM-P0-05 | 佣金规则接入结算：`PdoCommissionRuleRepository::resolve()` → `CommissionCalculator` → `settlement_line`；覆盖类目/卖家类型/日期/min/max，可复算 | 规则只在 `/admin/commission` 试算（`admin-commission.php:10-15`）；结算默认 20% 不读规则（`SettlementService.php:21-27`） |
| BM-P0-06 | RFQ 全链路：`rfq`/`rfq_line`/`rfq_invite`/`rfq_quote` 表、创建/邀请/截止/报价/比价/授标、卖家报价台、授标回写 | 只有 `RfqEngine`（`RFQ-SYSTEM.md:7-28,419-447`）；无表/页/路由；`sc_quote` 仅项目单行录入（`project-detail.php:225-236`） |
| BM-P0-07 | 合同台账与审批：`/contracts` 全局台账、状态机、金额/类目审批、附件、电子签、关联项目/供应商、到期提醒 | 仅 `sc_contract` 项目表单，状态恒 `draft`（`PdoSupplyChainRepository.php:415-430`）；`004.contract` 未用（`004_bom_trade.sql:279`） |
| BM-P0-08 | 售后 RMA：售后表/页面、审核/收货/质检/换货/退款/关闭、退款回写支付/结算、退货入库/不良品隔离 | 只有 `AfterSalesService`（`AFTER-SALES-SYSTEM.md:24,474,829`）；订单页“申请售后”无 href（`order.php:16`） |
| BM-P0-09 | 账期/授信/AR：客户授信维护、账期主数据、下单额度校验、AR 账龄、逾期冻结/解冻、催收 | 只有 `CreditTermsEngine`（`CREDIT-TERMS-SYSTEM.md:18-27`）；`sc_customer.credit_limit` 只在新建客户表单（`customers.php:39`） |
| BM-P0-10 | 物流履约：卖家发货、运单/承运商、轨迹、签收、异常/SLA、收货触发结算；部分发货/缺件处理 | 只有 `shipment` 表和 `ShipmentTracker` 引擎；无页面/写入；订单“确认收货”是 toast（`order.php:36`） |
| BM-P0-11 | 商家开店：开店申请（企业+店铺+结算信息）、运营审核、`store` 创建、入驻状态页、店铺资料维护 | 无 `createStore`；`store` 仅 seed/测试（`bin/seed-reputation.php:44`）；`/merchant` 是静态页（`merchant.php:16-44`） |
| BM-P0-12 | KYC 证据链：营业执照/法人/开户许可/授权书上传、预览水印、审核筛选/模板/批量/SLA、结果通知、审计；三方核验/OCR 适配 | `merchant_kyc` 可提交/审核（`MERCHANT-KYC.md`）；`documents` 为占位（`Router.php:1075`）；无通知/审计/SLA（`MERCHANT-ENTERPRISE-SERVICE-RESEARCH.md:115-118`） |
| BM-P0-13 | 企业入驻/成员/角色：企业入驻表单、运营审核、成员邀请、owner/admin/buyer/approver/viewer 角色、企业工作台 | `PdoEnterpriseRepository::createPending/addMember` 只被测试调用（`tests/enterprise-scale.php:54-58`）；无路由/页面；`/enterprise` 是 Demo（`enterprise.php:3,20-23`） |
| BM-P0-14 | 租户隔离：所有商业写路径贯穿 `enterprise_id`/`store_id`；列表按租户过滤；跨租户访问 0 行/403；RLS 或应用层强校验 | `enterprise_id=0`（`Router.php:430`）；仓储无企业过滤（`PdoEnterpriseMaterialRepository.php:32-40`）；`TenantGuard` 未接线（`TENANT-ISOLATION.md`） |
| BM-P0-15 | RBAC 角色扩展：新增 merchant、enterprise_buyer、purchaser、approver、supplier、agent；所有写路由用 `Auth::can()`；403 矩阵测试 | `Rbac` 仅 5 角色（`Rbac.php:10-16`）；企业签核/供应商/跟单等写路由只校验 `Auth::check()`（`Router.php:159-191,393-443`） |
| BM-P0-16 | 商业写路径审计：KYC/提报审核/签核/合同/供应商/结算/售后写 `audit_log`（actor、前后值、request_id） | 仅 listing 提报/审核、点评审核写审计（`PdoListingReview.php`、`PdoListingWriter.php`）；其余无 |
| BM-P0-17 | 统一通知/待办：业务事件统一收件箱（KYC/提报/签核/合同/跟单/结算/工单），未读数、跳转单据、外部渠道适配 | 只有 `sc_followup_notification`，且 `recipient_user_id` 为空（`PdoSupplyFollowupRepository.php:113-116`）；无统一通知中心 |
| BM-P0-18 | 单一金额口径、去 Demo 硬编码：`Pricing` 为唯一计算入口；页面只展示计算结果；所有演示数字明确标注并逐步删除 | `/settlement` 写死 ¥36,200/¥28,960（`settlement.php:12`）；`/enterprise` ￥1.2M（`enterprise.php:23`）；`/projects` ￥212.5K（`projects.php:14`）；`/admin` DemoData（`admin.php:3-4`） |
| BM-P0-19 | 发票/税务/收入确认：开票申请→开票→红冲/下载；税控/电子发票 adapter；6%/13% 税率；收入确认与递延规则 | `invoice` 表存在（`004_bom_trade.sql:385`）；`InvoiceTaxEngine` 未接线；无开票页（`settlement.php:9` 按钮无 href）；`bp/06:92-110` 税务要求未落系统 |
| BM-P0-20 | 支付对账差异闭环：对账 findings→差异单→处理/复核→月结；支付/退款/结算/账本三方一致 | `PaymentReconciliation` 只读输出 findings（`PAYMENT-SYSTEM.md:17-25,285-295`）；`reconciliation` 表未写；无差异处理页 |
| BM-P0-21 | PO/收货/三单匹配：采购申请→合同→PO→收货→发票→付款；PO 行/收货行/差异挂起 | 只有 `sc_material_procurement`（`040:37-51`），无 PO/收货表；`004.receipt` 是销售收货（`004:369`）；无三单匹配 |
| BM-P0-22 | 合规资质与资金路径：EDI/ICP、支付分账/银行存管、拒绝二清/资金池、等保定级、涉税报送、KYC/出口管制 | `bp/06:63-89,301-345` 列出全部 P0 合规动作；当前只有文档，无资质/协议/配置证据；`RISK-REGISTER.md:8-9` |
| BM-P0-23 | 生产部署/监控/备份/演练：Nginx+PHP-FPM、HTTPS、日志/APM、备份/恢复、回滚、容量演练 | 当前内置服务器/演示环境；`BASELINE.md:74-78` 明确未做生产；`RISK-REGISTER.md` R11/R12 |
| BM-P0-24 | 真实交易 E2E 验收：从提报→上架→RFQ/报价→订单→支付→发货→收货→结算→发票→售后，全链路 DB 落库、权限、审计、对账通过 | 目前无一条 DB 端到端交易；`tests/trade.php` 是内存；`tests/payment-sandbox.php` 与订单脱钩；不能以领域引擎测试替代 |

### 8.2 P1（27 条）

| ID | 缺口与验收标准 | 现状与证据 |
|---|---|---|
| BM-P1-25 | 服务 SKU/服务订单/计费：质检、仓储、拍摄/数据化、代运营、履约按次/按批售卖；服务目录、报价、履约、计费、发票 | 无服务目录/服务订单表；`/qc` 演示；BP 质检/仓储/履约收入（`bp/01:294-313`）无商品化 |
| BM-P1-26 | 会员/订阅：计划/价格/权益/席位/试用/升级降级/续费/账单/发票；接 `SubscriptionEngine` 与支付 | 只有纯数组引擎（`SUBSCRIPTION-MEMBERSHIP.md:22-28`）；无表/页/账单 |
| BM-P1-27 | 分层权益：S/A/B/C/D 接入佣金折扣、流量权重、服务费减免、账期；分层快照/事件落库 | `PartyTiering` 纯引擎（`PARTY-TIERING.md:122-145`）；`commission_rule` 无分层维度；结算不消费 |
| BM-P1-28 | 广告/推流：campaign、广告位、预算/出价/时段、曝光/点击/转化归因、反作弊、账单/结算 | `ad_slot` 仅 4 个种子（`006_seed.sql:264-269`）；`promotion_campaign/ad_event/ad_bill` 空表（`004:523-578`）；无代码/页面 |
| BM-P1-29 | 线索计费：CPL/年费/归属规则、线索去重、转化回写订单/合同、结算/发票 | `/leads` 只有线索池（`leads.php:4-34`）；无计费/归属/转化链 |
| BM-P1-30 | 数据/API 计量计费：调用量/数据包/价格指数/替代料 API 的套餐、用量、账单、续费 | 只读 API + Token/限流（`API-AUTH.md:1-43`）；无计量/账单/数据产品 |
| BM-P1-31 | API 契约修正：`openapi.json` 与实际 `Api.php` 对齐；补齐 enterprises/finance/integration 端点；统一错误码/鉴权 | `openapi.json` 声明 `/api/v1/enterprises`、`/finance/summary`、`/integration/*`（`api/openapi.json`），`Api.php` 无实现 |
| BM-P1-32 | 企业 360/BI：企业采购额、品类结构、供应商集中度、交付/质量、节降、风险；按租户看板 | `AnalyticsSnapshot` 只读聚合（`AnalyticsSnapshot.php`）；`/analytics` 读空表（`analytics.php:4-13`）；无企业 360 页面 |
| BM-P1-33 | 买家常购/收藏/清单/一键复购/BOM 版本复用/补货降价提醒 | 无 cart/favorites；BOM 上传后不留版本；`sc_bom`/`sc_bom_line` 表（023）未接买家流程 |
| BM-P1-34 | 供应商门户/绩效：供应商登录、邀约/报价/跟单、交期/质量/价格/响应评分卡、分级/淘汰 | 无供应商账号；`SupplierQualification` 未接线（`SUPPLIER-QUALIFICATION.md`）；`/suppliers` 只录档案/资质 |
| BM-P1-35 | RFQ 进阶：多轮议价、同行数量拆分、报价附件、技术/商务澄清、授标审批 | 引擎明确不做数量拆分/多轮（`RFQ-SYSTEM.md:437-447`） |
| BM-P1-36 | 合同模板/到期/履约：模板库、条款、到期提醒、履约节点、变更/续签 | 只有项目合同表单（`project-detail.php:133-150`）；无模板/到期/履约 |
| BM-P1-37 | 承运商/运费/SLA：承运商适配器、运费模板（仓/重量/区域/包邮）、轨迹聚合、异常停留/超时赔付 | 只有 `ShipmentTracker` 引擎；无运费/承运商/赔付（`LOGISTICS-SYSTEM.md:305`） |
| BM-P1-38 | 库存台账：通用入库/出库/调拨/盘点/预留释放/批次成本/库存计价；与 PO/订单/工单一致 | 002 与 016 两套库存并存；`/inventory` 只有预测；`WarehouseAllocator` 未接线 |
| BM-P1-39 | 质检报告：报告 PDF/二维码/扫码验真、报告跟货、AQL/抽检、复检/CAPA/让步接收 | `qc_report` 绑 listing；`/qc` 演示；无报告验真/复检/CAPA |
| BM-P1-40 | 搜索/选型：结构化参数筛选（封装/电压/温度/生命周期）、替代型号/价差/交期差、EOL/NRND 警示 | 搜索只做 `title+spec` 子串（`BUYER-SELLER-SERVICE-RESEARCH.md:137-142`）；替代料买家侧不可见 |
| BM-P1-41 | 需求预测/MRP：BOM 展开、毛/净需求、采购建议、交期倒排、替代料、产能校验、缺料预警 | 只有项目 `sc_forecast/sc_shortage`；无 MRP/BOM 挂项目（`SUPPLY-CHAIN-GAP-ANALYSIS.md:67-79`） |
| BM-P1-42 | 商家子账号/店铺资料：owner/admin/运营/财务/客服、店铺 logo/banner/发货地/退货地址/开户行/开票信息 | 无 store_member；`merchant_profile` 仅 seed；`MerchantContext` 单店 |
| BM-P1-43 | 企业审批/预算：多级审批、金额阈值、预算/部门、PO 审批、审批留痕/委托 | `sc_material_approval` 单 step、无金额规则（`040:23-35`）；`Router.php:432-434` 任何登录用户可批 |
| BM-P1-44 | 电子发票/税务报送：电子发票/税控 adapter、开票状态、红冲、季度涉税信息报送 | 无开票 UI/税控；`bp/06:102-108` 的报送义务未落系统 |
| BM-P1-45 | 退款/赔付/争议：退款审批、赔付基金、退货入库/不良品隔离、争议立案/举证/裁决、信用联动 | 只有沙箱退款；无 RMA/赔付/争议表/页 |
| BM-P1-46 | 客户成功/QBR/续约：健康分、续约预测、QBR 报表、Key account 服务包 | 无客户成功模块；`/customers` 只 CRM 基础 |
| BM-P1-47 | 数据合规：PIPL 告知同意/PIA、BOM 加密/隔离/禁入索引、出口管制筛查、二手/翻新标注、信息保存 ≥3 年 | `bp/06:188-257,326-345` 要求；当前无 PIA/BOM 保护/筛查流程；`RISK-REGISTER.md` R13/R14 |
| BM-P1-48 | 经营指标/看板：GMV、净收入、变现率、毛利、履约时效、复购、DSO、对账差异；口径与财务对齐 | `/analytics` 只读空表（`analytics.php:4-13`）；`/finance` 只读汇总（`finance.php:8-18`）；无指标字典 |
| BM-P1-49 | 财务月结/总账：`ledger_entry` 落库、凭证、试算、利润表/资产负债表、月结/关账、与支付/结算对账 | `GeneralLedger` 纯引擎（`GENERAL-LEDGER.md:247,302-309,342`）；`ledger_entry` 无应用写入；`FINANCE.md` 仅内存 |
| BM-P1-50 | 客服运营台：工单分配/回复/关闭/SLA 看板/超时升级/与订单/合同/批次关联 | `/support` 只有用户侧提交/回复（`SERVICE-CENTER.md`）；`setStatus` 无路由；无运营台 |
| BM-P1-51 | 文档/Backlog/API 契约治理：统一状态字典与“DONE”定义；修正计数/版本/路由/接口契约；禁止把引擎测试当业务上线 | `AUTONOMOUS-TASK-BACKLOG.md:4` 写 64/936，实际 227 DONE/1473 PENDING；`COMMERCIAL-CLOSURE-REPORT.md:14-25` 与 `COMMERCIAL-BLOCKER-RESOLUTION.md:10-25` 冲突；`TEST-MATRIX.md` 与 `SYSTEM-AUDIT.md` 计数不一致 |

### 8.3 P2（8 条）

| ID | 缺口与验收标准 | 现状与证据 |
|---|---|---|
| BM-P2-52 | 供应链金融：订单贷/库存贷/保理/设备分期；与持牌机构分润；平台不碰资金、不担保 | `CreditTermsEngine` 只有账龄基础；无金融产品/机构合作（`bp/01:515-520`） |
| BM-P2-53 | 竞拍/拍卖：整批非标竞价、保证金、延时、成交确认、持牌拍卖合作 | 无竞拍模型；BP 有“竞拍”处置路径（`bp/01:179-198`） |
| BM-P2-54 | 跨境/出口：报关、免抵退、跨境支付、CE/REACH/GPSR、出口管制 | 无跨境模型；`bp/06:117-121,227-257` 有合规要求 |
| BM-P2-55 | 保险/赔付产品：产品责任险、物流险、质检责任、赔付基金 | 无保险/基金模块；BP 有赔付基金（`bp/01:257`） |
| BM-P2-56 | 价格指数/行业数据：价格指数、品类报告、EOL 预警、供应商画像订阅 | `AnalyticsSnapshot` 只读；无数据产品/订阅/API（`DATA-SERVICE-SNAPSHOT.md:1-39`） |
| BM-P2-57 | 开发者应用市场：应用注册、分成、Webhook、沙箱、应用市场 | 只有 API Token/只读 API；无应用/分成/Webhook（`bp/01:261-267`） |
| BM-P2-58 | AI 选型/替代/质检：BOM 自动匹配、替代推荐、丝印/外观识别、报告生成 | `BomMatcher` 规则型；无 AI 模型/数据管道 |
| BM-P2-59 | ESG/碳/社会价值：再利用重量、碳减排、职校/创客基金、社会企业认证 | BP 有目标（`bp/01:524-568`）；无数据采集/核算/披露系统 |

---

## 9. 路线图与验收门槛

### 9.1 分阶段建议

| 阶段 | 周期（建议） | 目标 | 必须产出 |
|---|---|---|---|
| S0 真实化底座 | 0–4 周 | 先把“什么能对外说”讲清楚；补权限/租户/审计/通知底座 | 统一费率口径；Demo 页标注/下线；RBAC 角色扩展；租户字段贯穿；审计/通知基础；单一口径金额 |
| S1 交易主链路 | 4–10 周 | 一笔真实交易从下单到结算跑通（沙箱资金） | 订单落库/列表/结算页；支付回写；结算落库；发票申请；售后 RMA；物流发货/签收；商家开店/KYC 证据链 |
| S2 企业采购/供应链 | 10–18 周 | 企业采购可运营、供应链可跟单 | 企业入驻/成员/审批；RFQ→合同→PO→收货→对账；库存台账/质检报告；供应商门户/绩效；开票接口 |
| S3 收入多元化 | 18 周+ | 服务/会员/广告/数据/金融逐步商品化 | 服务 SKU/订单/计费；会员订阅；分层权益；广告/线索计费；数据 API 套餐；财务月结/总账 |

### 9.2 Go / No-Go 门槛

| 门槛 | 必须满足 | 当前 |
|---|---|---|
| G0 演示 | 页面可用、数据标注演示、无对外收款 | **PASS** |
| G1 内部真实订单 | 订单/结算/支付沙箱 DB 落库，能对账 | **NO-GO** |
| G2 真实收款 | 持牌支付/银行存管、分账不碰货款、退款审批、对账 | **NO-GO** |
| G3 发票/账期 | 开票/红冲、AR 账龄、授信执行 | **NO-GO** |
| G4 收入确认 | 总账/结算/发票/银行流水一致，可出财务报表 | **NO-GO** |
| G5 多租户 | 企业/商家数据隔离、权限矩阵、审计通过 | **NO-GO** |

### 9.3 指标（口径先定，目标值由业务/财务评审）

- **交易**：下单成功率、支付成功率、订单取消率、退款率、履约时效（付款→发货）、签收确认率。
- **收入**：GMV、净收入、变现率、佣金率、服务收入占比、会员 ARPU、广告/数据收入、毛利、贡献毛利。
- **供应链**：RFQ 响应率、报价→授标率、OTD、IQC 不良率、库存周转、缺料率。
- **财务**：结算差异率、对账差异率、开票及时率、DSO、逾期率、坏账率。
- **客户**：复购率、NPS、工单首响/解决时长、SLA 达成率、商家留存/活跃。
- **合规**：KYC 通过率、审计覆盖率、越权拦截数、数据访问告警数。

> 本审计不建议在 P0 未关闭前设定对外收入目标；先建立可核验的统计口径。

### 9.4 文档/Backlog 口径治理（必须与商业模型同步）

| 文档 | 声明 | 审计发现 | 影响 |
|---|---|---|---|
| `AUTONOMOUS-TASK-BACKLOG.md` | 1,700 条；头部写 `DONE 64 / PENDING 936` | 实际扫描 227 DONE / 1,473 PENDING；商业/定价（AUT-244+）与 UI/多端仍 PENDING | 把“引擎 DONE”误读为“业务 DONE” |
| `COMMERCIAL-CLOSURE-REPORT.md` | DONE 227 / SKIPPED 773 / PENDING 0；商业场景、供需/RFQ、履约/供应链、BI 均为 0 DONE | 与 `COMMERCIAL-BLOCKER-RESOLUTION.md` 的“1,000 全部 DONE”冲突；后者用本地替代/基线关闭 | 对外/对内均可能误判商业化完成度 |
| `COMMERCIAL-SCALE-TASK-QUEUE-1000.md` | 1,000 条当前全部 DONE | 与关闭报告 227 DONE/773 SKIPPED 同日冲突 | 任务状态不可作为验收证据 |
| `TEST-MATRIX.md` | 51 测试文件、约 328 断言 | `SYSTEM-AUDIT.md` 写 104 测试 | 质量口径漂移 |
| `BUSINESS-ALIGNMENT.md` | “45 表 / 0 张（DemoData）” | 当前文档称 141 对象；代码已有大量表/仓储 | 商业对齐文档过期 |
| `api/openapi.json` | 声明 enterprises/finance/integration 端点 | `app/Api.php` 未实现 | API 契约漂移，不能对外承诺 |
| `CODE-MAP.md` | 15 路由 | `Router.php` 现有 50+ 视图路由 + 多条写路由 | 架构文档过期 |

**建议：** 所有 Backlog 文档统一“DONE”定义：**代码+迁移+页面+写路由+权限+审计+测试+文档**；禁止用“引擎类+测试”或“本地替代”关闭商业任务；每次发布前用脚本校验状态计数。

---

## 10. 证据索引（便于复核）

### 10.1 入口、路由与页面

- 路由表：`material/platform/app/Router.php:18-70`
- 写路由：`Router.php:159-570`（供应商/客户/线索/跟单/企业物料/项目）、`816-1102`（审核/支付/佣金/KYC）、`1104`（提报）
- 首页/角色入口：`views/pages/home.php:36-52`
- 买家：`views/pages/account.php`、`views/pages/order.php`
- 卖家：`views/pages/seller.php`、`views/pages/seller-listings.php`、`views/pages/seller-kyc.php`
- 商家：`views/pages/merchant.php`、`views/pages/shops.php`、`views/pages/shop.php`
- 企业：`views/pages/enterprise.php`、`views/pages/enterprises.php`、`views/pages/enterprise-detail.php`、`views/pages/enterprise-materials.php`、`views/pages/enterprise-followup.php`
- 供应商：`views/pages/suppliers.php`
- 平台：`views/pages/admin.php`、`views/pages/admin-listings.php`、`views/pages/admin-kyc.php`、`views/pages/admin-payments.php`、`views/pages/admin-commission.php`
- 交易相关：`views/pages/bom.php`、`views/pages/quote.php`、`views/pages/settlement.php`、`views/pages/qc.php`、`views/pages/pda.php`
- Demo 页：`views/pages/enterprise.php:3`、`settlement.php:3`、`account.php:3`、`admin.php:3-4`、`quote.php:4`、`qc.php:4`、`pda.php:3`、`projects.php:14`、`supply-chain.php:11-39`

### 10.2 领域/仓储

- 定价/佣金/结算：`app/Domain/Pricing.php`、`app/Domain/CommissionCalculator.php`、`app/Domain/SettlementService.php`、`app/Repository/PdoCommissionRuleRepository.php`
- 订单/支付/账本：`app/Domain/OrderService.php`、`app/Domain/PaymentService.php`、`app/Domain/LedgerService.php`、`app/Domain/PaymentCallbackService.php`
- 状态机：`app/Domain/StateMachine.php`
- 企业/供应商/CRM：`app/Repository/PdoEnterpriseRepository.php`、`PdoEnterpriseMaterialRepository.php`、`PdoSupplierRepository.php`、`PdoBuyerCrmRepository.php`、`PdoLeadRepository.php`
- 供应链：`app/Domain/SupplyChainService.php`、`app/Repository/PdoSupplyChainRepository.php`
- 财务：`app/Repository/PdoFinanceRepository.php`
- 领域引擎：`app/Data/RfqEngine.php`、`CreditTermsEngine.php`、`AfterSalesService.php`、`ShipmentTracker.php`、`WarehouseAllocator.php`、`InventoryValuation.php`、`InvoiceTaxEngine.php`、`GeneralLedger.php`、`PaymentReconciliation.php`、`SubscriptionEngine.php`、`PartyTiering.php`、`SupplierQualification.php`、`TenantGuard.php`

### 10.3 数据库

- 核心主数据：`database/generated/mats_platform_next2/001_master.sql`
- 库存：`002_inventory.sql`
- 提报/店铺/质检：`003_listing.sql`
- 交易/支付/结算/发票/推流：`004_bom_trade.sql:203-578`
- 商家 KYC：`009_merchant_kyc.sql`
- 沙箱支付：`011_sandbox_payment.sql`
- 佣金版本：`012_commission_version.sql`
- API Token：`013_api_auth.sql`
- 供应链项目域：`016_supply_chain_core.sql`
- 报价/替代/缺口/预测/分配：`017-021`
- 合同/BOM/CRM/供应商/物料主数据：`022-026`
- 企业/多租户：`032_commercial_enterprise.sql`
- 线索：`039_lead_model.sql`
- 企业物料流程：`040_enterprise_material_flow.sql`
- 跟单：`043_supply_followup.sql`
- 库存预测：`044_inventory_planning.sql`
- 客服工单：`045_service_tickets.sql`

### 10.4 文档

- 商业计划/财务/合规：`docs/material-platform/01-商业计划书.md`、`05-财务模型与单位经济.md`、`06-合规与风险管理.md`
- 商业对齐：`material/platform/docs/BUSINESS-ALIGNMENT.md`
- 佣金/交易/支付/账本：`COMMISSION.md`、`TRADE.md`、`FINANCE.md`、`PAYMENT-SANDBOX.md`、`PAYMENT-CALLBACK.md`
- 领域引擎：`RFQ-SYSTEM.md`、`CREDIT-TERMS-SYSTEM.md`、`AFTER-SALES-SYSTEM.md`、`LOGISTICS-SYSTEM.md`、`WAREHOUSE-SYSTEM.md`、`INVENTORY-VALUATION.md`、`GENERAL-LEDGER.md`、`PAYMENT-SYSTEM.md`、`SUBSCRIPTION-MEMBERSHIP.md`、`PARTY-TIERING.md`、`SUPPLIER-QUALIFICATION.md`
- 当前状态/差距：`SUPPLY-CHAIN-GAP-ANALYSIS.md`、`BUYER-SELLER-SERVICE-RESEARCH.md`、`MERCHANT-ENTERPRISE-SERVICE-RESEARCH.md`
- 风险/验收：`RISK-REGISTER.md`、`ACCEPTANCE.md`、`COMMERCIAL-CLOSURE-REPORT.md`、`COMMERCIAL-BLOCKER-RESOLUTION.md`
- Backlog：`AUTONOMOUS-TASK-BACKLOG.md`、`AUTONOMOUS-OPTIMIZATION-LOOP.md`、`COMMERCIAL-SCALE-TASK-QUEUE-1000.md`

### 10.5 测试（仅存在性/文档自述，本轮未运行）

- 交易/财务：`tests/trade.php`（17）、`tests/finance.php`（21）、`tests/payment-sandbox.php`（10）、`tests/payment-callback.php`（15）、`tests/payment-reconciliation.php`（42）
- 佣金：`tests/commission.php`（11）
- 提报/审核/KYC：`tests/listing-writer.php`（14）、`tests/listing-review.php`（11）、`tests/merchant-kyc.php`（9）
- 企业/供应链：`tests/enterprise-scale.php`（17）、`tests/enterprise-material-flow.php`（10）、`tests/supply-followup.php`（12）、`tests/supply-chain.php`（44 文档自述）
- 服务/消息/预测：`tests/service-ticket.php`（13）、`tests/messaging.php`（12）、`tests/inventory-forecast.php`（12）
- 领域引擎：`tests/rfq-engine.php`（85）、`tests/credit-terms-engine.php`（129）、`tests/pricing-engine.php`（65）、`tests/after-sales-service.php`（84）、`tests/shipment-tracker.php`（43）、`tests/warehouse-allocator.php`（57）、`tests/general-ledger.php`（65）、`tests/subscription-engine.php`（11）、`tests/party-tiering.php`（27）、`tests/supplier-qualification.php`（32）、`tests/tenant-guard.php`（12）
- 线索/供应商/CRM：`tests/lead-model.php`（9）、`tests/supplier-master.php`（8）

---

## 11. 审计限制与后续复核

1. **未连库**：没有复核真实表行数、索引、种子、企业/订单/结算数据；`DB-STATUS.md` 的 141 对象为文档值。
2. **未运行测试**：所有 PASS 数为文档/测试自述；并行修改可能使测试状态变化。
3. **未执行外部核验**：支付、KYC、工商、税务、物流承运商、电子签均无外部接入，无法验证生产可行性。
4. **代码并行修改**：审计期间 `BUYER-SELLER-SERVICE-RESEARCH.md`、`MERCHANT-ENTERPRISE-SERVICE-RESEARCH.md`、`OPTIMIZATION-MASTER-PLAN.md` 等文档仍在生成；行号/状态可能漂移。
5. **收入数据缺失**：无真实交易流水、无财务账套、无发票、无银行对账；本审计不能、也不应给出任何实际收入结论。

**下一步建议（只读→可执行）：**

1. 由产品/财务/法务共同确认 **BM-P0-01 费率与交易结构**，形成一页“商业模型口径表”，作为后续所有代码/页面的唯一真源。
2. 按 S0 先补 **RBAC/租户/审计/通知/单一金额口径**，再动交易功能；否则新功能会继续制造第二套数据。
3. S1 只选 **一个角色 × 一个品类 × 一条交易链**（例如“认证卖家—连接器—寄售—订单—沙箱支付—结算—发票—售后”）做真实 DB 闭环，验收通过后再复制。
4. 在 G1 之前，所有对外材料删除/标注 Demo 金额；在 G2 之前，不签真实收款合同；在 G4 之前，不对外披露收入/GMV。
