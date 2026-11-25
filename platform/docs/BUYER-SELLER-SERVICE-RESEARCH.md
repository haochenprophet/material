# 买家服务 / 卖家服务 市场与服务调研

> 调研对象：`material/platform`（格物致知物料平台）。**只读调研**，除本文件外未修改任何文件，未连库、未跑测试、未写代码。
> 结论一句话：**服务"面"已经铺得很宽（页面 51 个、迁移到 045、领域引擎 35 个、测试 104 个），但买家/卖家的"交易主链路"仍是演示层——没有下单、没有订单列表、没有发货物流、没有售后入口；35 个领域引擎里有 32 个只被测试引用、没有任何业务接线。下一步不是再造服务，而是把 P0 的 14 条接线做通。**

---

## 0. 调研边界与可信度

### 0.1 时点与版本

| 项 | 值 |
|---|---|
| 调研时点 | 2026-11-25 22:00–22:05（Asia/Shanghai） |
| 平台版本 | `VERSION` = 1.53.0 |
| 证据快照 | 读取时 `/support` 路由与 `045_service_tickets.sql` 刚落地（21:59–22:00），本报告以该快照为准 |
| 统计口径 | 视图 51 个（`views/pages`），已挂路由视图 50 个（`error.php` 为兜底页）；测试 104 个（`tests/*.php`）；`app/Data` 领域类 35 个；增量迁移 `007`–`045` 共 38 个 + `database/generated/*/001–006` |
| 数据库 | 未连接。`docs/DB-STATUS.md` 记录 2026-11-24 只读实测 **139 表**，045 之后未复核 |
| API | `/api/v1/*` 10 个端点 + `/api/messages/poll` 1 个（`app/Api.php`） |

### 0.2 "已具备"的三级判定（全文统一）

本报告不使用"已完成/未完成"的二值判断，而用三级，避免把演示页当能力、也避免把引擎当功能：

| 级别 | 含义 | 判定标准 |
|---|---|---|
| **L1 已落库可写** | 真实可用 | 有表 + 仓储 + 页面 + 写路由（POST）+ CSRF/权限 + 测试 |
| **L2 可读/可演示** | 能看不能办 | 页面读 DB 或 `DemoData`，但关键动作是 toast/无 href/内存态 |
| **L3 仅引擎** | 有逻辑没入口 | 纯领域类 + 测试通过，但 `Router`/`views`/`Api` 均无引用 |
| **L0 缺失** | 无表无页 | 需要新建 |

### 0.3 重要：仓库正在被并行修改

调研期间观测到 `app/Router.php`（21:59:31 新增 `/support`）、`views/pages/account.php`（22:00:55 加"买家服务"按钮）、`database/045_service_tickets.sql`（22:00:55）在持续变更。**本报告所有"缺失"结论都带时点，进入开发前须以当时代码复核；尤其是 P0 清单中涉及订单/支付/物流/售后的条目，可能已被并行任务部分覆盖。**

### 0.4 证据索引约定

路径相对 `material/platform/`。行号为 22:00 快照；文件被并行修改后行号可能漂移，以文件 + 关键文案检索为准。

---

## 1. 平台现状盘点（只列与服务相关的部分）

### 1.1 角色与入口

| 角色 | 主入口 | 后台入口 | 说明 |
|---|---|---|---|
| 买家 | `/account` 买家中心 | `/orders/{id}`、`/finance?as=buyer` | 侧栏"我的订单"指向写死的演示单号 |
| 卖家/商家 | `/seller`、`/merchant` | `/seller/listings`、`/seller/kyc`、`/seller/images`、`/seller/settlements` | 无订单/履约、无库存/价格工作台 |
| 企业采购 | `/enterprise`、`/enterprises` | `/enterprise/materials`、`/enterprise/followup` | 物料申请签核已落库 |
| 运营 | `/admin/orders` 等 10 个 admin 页 | `/admin/listings`、`/admin/credits`、`/admin/kyc`、`/admin/payments`、`/admin/commission` | 无工单运营台、无争议仲裁台 |
| 质检/仓储 | `/qc/{id}`、`/pda`、`/ops/pick/{id}` | — | 演示级 |
| 通用服务 | `/service`、`/support` | — | `/support` 工单 22:00 刚落地 |

导航层（`framework/CuiHeader.php:43`、`framework/CuiSidebar.php:80`）存在两个服务业隐患：

1. 顶部栏**没有消息入口、没有通知铃铛、没有未读计数**——用户必须主动进 `/messages` 才知道有人回复。
2. 侧栏"我的订单 / 订单服务"链接写死为 `/orders/SO-20261124-0081`（演示单），不是订单列表。

### 1.2 服务视角的页面—能力矩阵

| 服务场景 | 页面 | 级别 | 真实可写？ | 关键证据 |
|---|---|---|---|---|
| 找料（品类/搜索/详情） | `/`、`/search`、`/category/{slug}`、`/p/{id}` | L2（搜索读 DB 旧库料号；筛选是静态 chips） | 否 | `views/pages/search.php:57-63` 筛选 chips 全部指向同一 URL |
| 详情页信任与点评 | `/p/{id}` | L1 | 是（点评/回复/评论树） | `views/pages/detail.php:117-209`，008/010 迁移 |
| BOM 上传与匹配 | `/bom`、POST `/bom/upload` | L2 | 上传/解析真，报价不落库 | `views/pages/bom.php:31` 上传真；`:41` 生成报价单仅 toast |
| 报价单 | `/bom/{id}` 即 `/quote` | L2 | 否（全 `DemoData`） | `views/pages/quote.php:4` |
| 下单/支付 | 详情页按钮、`/orders/{id}` | L2 | 否（toast + 会话内存） | `views/pages/detail.php:93`、`:211`；`views/pages/order.php:4` `OrderStore` 内存 |
| 订单列表 | **无此路由** | L0 | — | `app/Router.php` 只有 `/orders/{id}` |
| 履约/发货/物流 | **无此页面** | L3 | — | `ShipmentTracker` 仅 `tests/shipment-tracker.php` 引用 |
| 售后/RMA | 订单页"申请售后"按钮无 href | L3 | — | `views/pages/order.php:16`；`AfterSalesService` 未接线 |
| 开票/对账 | `/seller/settlements` | L2 | 否（`DemoData`，按钮无 href） | `views/pages/settlement.php:3`、`:9` |
| 财务总览 | `/finance`、`/account` | L2 | 只读（读 `sales_order`/`settlement`，全站无写入） | `app/Repository/PdoFinanceRepository.php:26-96`；全仓 grep 无 `INSERT INTO sales_order`（仅测试夹具） |
| 消息/沟通 | `/messages` | L1 | 是（1v1/群/撤回/已读/免打扰） | 041/042 迁移、`PdoMessagingRepository` |
| 客服工单 | `/support` | L1（22:00 新增） | 是（提交/回复/SLA 超时） | `045_service_tickets.sql`、`PdoServiceTicketRepository` |
| 供应链跟单 | `/enterprise/followup` | L1 | 是（阶段推进 + 自动通知 + 时效） | 043 迁移、`PdoSupplyFollowupRepository` |
| 库存政策/预测 | `/inventory` | L1 | 是 | 044 迁移、`PdoInventoryForecastRepository` |
| 商家认证 KYC | `/seller/kyc`、`/admin/kyc` | L1（资料占位，无证件影像） | 是 | `views/pages/seller-kyc.php:48` 明确"真实上传在后续任务" |
| 提报→审核→上架 | `/seller/listings(*)`、`/admin/listings` | L1 | 是（事务 + 审核审计 + 幂等） | `PdoListingWriter`/`PdoListingReview`、`tests/listing-*.php` |
| 点评/信用/申诉 | `/admin/credits`、`/shop/{slug}` | L1（申诉只有运营端，无商家提交入口） | 是 | 008 迁移、`views/pages/admin-credits.php:87-102` |
| 企业物料申请/签核/采购 | `/enterprise/materials` | L1 | 是 | 040 迁移、`PdoEnterpriseMaterialRepository` |
| 供应商准入/资质 | `/suppliers` | L1（资格评分引擎 L3） | 是 | 025 迁移；`SupplierQualification` 未接线 |
| 客户/商机/线索 | `/customers`、`/leads` | L1 | 是 | 024、039 迁移 |
| 沙箱支付/分账/退款/对账 | `/admin/payments` | L1（与订单系统未打通） | 是 | 011 迁移、`PdoSandboxPaymentRepository` |
| 佣金规则版本 | `/admin/commission` | L1 | 是 | 012 迁移 |
| 项目/NPI/任务 | `/projects`、`/projects/{id}` | L2（读 `sc_*` 少量真数据 + 大量演示） | 部分 | `views/pages/projects.php:14` 硬编码 KPI |
| 平台技术资源 | `/developers`、`/trace` | L1 | — | — |

### 1.3 关键发现：35 个领域引擎，32 个没有接线

`app/Data/` 下 35 个纯领域类。**只有 3 个被业务层引用**（`AnalyticsSnapshot`→`/analytics`、`InventoryForecastEngine`→库存仓储、`DemoData`→演示页），其余 32 个只出现在 `tests/` 与 `bin/verify.php` 的类清单里：

```text
AfterSalesService(84 PASS)  RfqEngine(85 PASS)      ShipmentTracker(43 PASS)
CreditTermsEngine           PricingEngine(65 PASS)  WarehouseAllocator(57 PASS)
InvoiceTaxEngine            GeneralLedger           PaymentReconciliation(42 PASS)
PartyTiering                SupplierQualification   ProjectTaskBoard(51 PASS)
InventoryValuation          SubscriptionEngine      EnterpriseSearchIndexer
CostModel                   MetricsRegistry         ApiGateway
```

这意味着：**售后、询价、物流、账期、定价、开票、总账、对账、分层权益、订阅提醒、供应商准入、项目任务、批次计价——这些服务在"逻辑层"已经存在，缺的只是"入口层"。** 任何重新设计这些领域逻辑的开发都是重复建设（见 §6.2）。

### 1.4 三个"演示层陷阱"（最容易误判的地方）

| 陷阱 | 表现 | 后果 |
|---|---|---|
| **按钮陷阱** | 详情页"加入询价/立即购买"、订单页"联系客服/申请售后/查看发票/确认收货"、结算页"申请开票/导出对账单"均为无 href 按钮或 toast | 页面看起来有完整服务，实际一步都走不通；做用户访谈会被直接戳破 |
| **财务空转** | `/finance`、`/account`、`/analytics` 读 `sales_order`/`settlement`，但应用层零写入 | 有 DB 时页面全是 0；被误读为"财务模块坏了"，实际是交易不落库 |
| **双库存/双订单** | `stock_*`（002）与 `sc_inventory_*`（016）并存；`orders`（dev SQLite）与 `sales_order`（004 MySQL）并存 | 新功能若随便挑一套，会制造第三套真相（见 §6.4） |

---

## 2. 买家旅程（找料 → 询价 → 下单 → 交付 → 售后 → 复购）

### 2.1 全景

| 阶段 | 买家要的结果 | 现在能拿到吗 | 服务断点 | 主要证据 |
|---|---|---|---|---|
| 找料 | 3 分钟内确认"有没有、多少钱、多久到" | 部分（能搜、能看详情；筛选/比价/库存可信度不足） | 信息 | 静态 chips、`DemoData` 报价、"库存 1,240" 为演示 |
| 询价 | 一次说清需求，拿到可比报价 | 不能（BOM 能传，报价不生成、不落库、卖家收不到） | 响应/工具 | `bom.php:41` toast；`RfqEngine` 未接线 |
| 下单 | 确认价格条款→支付→拿到订单号 | 不能（无订单列表、无结算页、无支付跳转） | 工具 | `detail.php:93`、`order.php:4` |
| 交付 | 知道什么时候发、到哪了、能不能签收 | 不能（无运单、无轨迹、无收货确认） | 物流 | `ShipmentTracker` 未接线；`order.php:36` |
| 售后 | 24h 内有人受理，退换/赔付有规则 | 不能（按钮不可点，无 RMA 表） | 售后 | `order.php:16`；`AFTER-SALES-SYSTEM.md:815` 明确"无售后表" |
| 复购 | 上次买的再买一次、缺料/降价时被提醒 | 不能（无常购清单、无订阅提醒、无 BOM 复用） | 工具/信息 | `SubscriptionEngine` 未接线 |

### 2.2 找料

**买家目标**：型号/参数/封装 → 确认可替代性、库存、价格阶梯、交期、质检等级、卖家信用，然后决定"直接买 / 询价 / 找替代"。

**现在能做什么（真实）**
- 全站搜索：`/search` 支持关键词，且能命中旧库 `legacy_part`（约 2.5 万行，`PdoLegacyPartRepository::searchAll`）。
- 品类页 24 类（`config/category-pages.php` + `MaterialCategory`）。
- 详情页：点评/四维评分/信用分/信用趋势/溯源/评论树（L1，真数据）。
- 物料主数据 `/materials`（026）与阶梯价表 `listing_tier_price`（003）在库中存在。

**断点（按影响排序）**
1. **筛选是假的**：`search.php:57-63` 的"有库存/A 级质检/48h 发货/价格从低到高"四个 chips 的 `href` 完全相同，筛选按钮只弹 toast。买家无法真正缩小范围。
2. **参数检索缺失**：`attr_def`/`material_attr` 表存在，但搜索只做 `title + spec` 的字符串包含（`search.php:7-10`），不支持封装/耐压/温度/生命周期等结构化过滤。
3. **替代料不可见**：`sc_alternative`（018）已有表，但只在企业物料页展示，详情页没有"可替代型号 + 价差 + 交期差"。
4. **生命周期不进筛选**：`material` 有 `lifecycle_status`，`/materials` 页能看到 NRND/EOL 统计，但买家搜索/详情无 EOL/NRND 警示。
5. **库存与价格不可信**：商品卡的"库存 1,240 / ¥18.50 / 48h 发货"来自 `DemoData`，DB 模式下 listing 有真实 `quantity`/`price` 但无库存流水支撑。

**行业常见服务（B2B 元器件/工业品通用形态，不含具体平台数据）**
- 型号/MPN 归一化搜索 + 参数筛选（封装、电压、容差、温度、RoHS）。
- 替代料/交叉参考（Cross Reference）：原厂停产 → 给引脚兼容/参数等效建议。
- 生命周期标记：Active / NRND / EOL / Obsolete，EOL 时推"最后一次购买"（LTB）。
- 价格阶梯 + MOQ + 起订步长；现货/期货分列，交期按仓展示。
- 数据手册/规格书下载、封装图、RoHS/REACH 声明。
- 技术选型支持（FAE/在线工程师）作为付费或会员权益。

**可落地功能（复用现有资产）**
| 功能 | 落点 | 复用 |
|---|---|---|
| 真筛选（库存/质检/交期/价格/生命周期/封装） | `views/pages/search.php` + `PdoListingRepository` 查询参数 | `listing`/`material`/`material_attr` 表已存在 |
| 替代料卡片（含价差/交期差/引脚兼容标记） | `/p/{id}` 新增区块 | `sc_alternative`（018）+ `BomMatcher`（内存） |
| EOL/NRND 警示与"最后购买"提示 | 详情页 badge + 搜索过滤项 | `material.lifecycle_status` |
| 库存可信化（可用量=实物-预留；三档：现货/在途/期货） | 详情页 + `listing_stock` 写入 | `WarehouseAllocator`（L3，57 PASS） |
| 参数筛选与规格对比表（最多 4 个型号） | `/search` 筛选 + `/compare` | `attr_def`/`attr_option` 表 |
| 数据手册与合规文件 | 详情页"资料"区 | `material_attachment`（010 软删已加） |

**指标（口径见 §8）**：搜索→详情转化率、筛选使用率、零结果率、替代料点击率、详情页到询价/下单转化率。

### 2.3 询价

**买家目标**：把"型号 + 数量 + 目标价 + 交期"一次说清，拿到**可比较**的多家报价，并知道报价有效期。

**现在能做什么**
- BOM 上传（真实）：`POST /bom/upload` → `BomUploadService` + `LocalStorage`，`BomCsvParser` 支持中英文表头、≤500 行/1MB。
- 匹配（内存）：`BomMatcher` 按最低总成本选 offer，能区分缺料/替代。
- 报价单页面 `/bom/{id}`：**读 `DemoData::quote()`**，无真实询价单。
- 消息中心可以手填"对方用户ID"建会话（`messages.php:52`）。

**断点**
1. **没有"询价单"这个对象**：BOM 只是上传文件，没有 RFQ 主体（谁在问、问什么、截止时间、报价轮次、状态）。
2. **报价不落库、卖家收不到**：`bom.php:41`"生成报价单"是 toast；`quote`/`quote_line` 表（004）零写入。
3. **卖家没有报价台**：卖家侧栏无"待报价/我的报价"，无法响应询价。
4. **比价不可比**：`quote.php:17-23` 的报价明细是演示行，无"同规格跨供应商横向对比（价格/交期/MOQ/账期/质检等级）"。
5. **报价有效期无机制**：`quote.php` 写"有效期 24 小时"，但无到期失效、无到期提醒。
6. **沟通上下文为零**：从详情页/报价单跳消息中心，必须手动输入用户 ID，且消息里看不到询的是哪个型号/哪张报价单。

**行业常见服务**
- RFQ（询价单）：公开询价 / 定向邀请 / 指定供应商；截止时间；多轮议价；报价附件（规格书、图纸）。
- 横向比价表 + 授标建议（整单授标 / 行级拆分授标）。
- 报价有效期、阶梯价、替代方案（"原型号无货，等效型号 ¥xx，交期 x 天"）。
- 样品申请与打样（先样后批）。
- 技术澄清（工程师答复参数/替代/批次问题）与商务澄清分线。

**可落地功能**
| 功能 | 落点 | 复用 |
|---|---|---|
| 询价单创建（从详情/清单/BOM 生成，含行项、数量、目标价、交期、截止日） | `/rfq/new`、`/rfq/{id}` | `RfqEngine::createRfq`（L3）、`sc_demand`（016） |
| 卖家报价台（待报价/已报价/中标；价格/交期/MOQ/账期/有效期） | `/seller/quotes` | `RfqEngine::validateQuote`、`sc_quote`/`sc_quote_line`（017） |
| 横向比价 + 授标（含拆单与未中标原因） | `/rfq/{id}/compare` | `RfqEngine::compareQuotes`/`award` |
| 报价落库与版本（一份 RFQ 多轮报价，保留 latest-wins 历史） | `quote`/`quote_line` 写入 + 报价单导出 | `Domain/Pricing::quote`（已在用）+ `PricingEngine`（L3） |
| 报价到期失效 + 到期前 N 小时提醒 | 定时任务 + 通知中心 | `outbox`（035）+ 通知中心（P0-11） |
| 消息对象化（询价/报价上下文自动带入） | `/messages?rfq={id}` | `sc_conversation` 扩展 `object_type/object_id` |
| 样品申请（先样后批） | `/samples` | 新表（P2-1） |

**指标**：询价提交率、平均报价数/单、首次响应时长（FRT）、报价有效期覆盖率、报价→下单转化率、中标率、询价漏斗各步流失。

### 2.4 下单

**买家目标**：确认价格、运费、税费、交期、发票抬头、收货地址 → 支付 → 拿到可跟踪的订单。

**现在能做什么**
- 详情页价格/阶梯价/库存/交期/质保展示（部分来自 `DemoData`，部分来自 listing）。
- `OrderService` + `Pricing::quote` 能算出完整金额（商品/质检/履约/运费/服务费/税）。
- `POST /api/v1/orders` 能创建**内存订单**并写入 `OrderStore`（会话，最多 20 条）。
- `/orders/{id}` 用 `OrderPresenter` 展示（会话内有效）。
- 沙箱支付可以创建/捕获/退款/分账/对账（L1，落 `sandbox_payment*` 表）。

**断点**
1. **没有下单入口**：`detail.php:93` "立即购买"是 toast；底栏"询价/立即购买"（`:211`）无 href。
2. **没有结算页**：无地址、发票抬头、运费、优惠、支付方式确认环节。
3. **没有订单列表**：无 `/orders` 路由；买家中心"我的订单"指向写死演示单（`account.php:37`）。
4. **订单不落库**：`OrderStore` 是会话内存；`sales_order` 表无写入（全仓 grep 仅测试夹具）。
5. **支付与订单不挂钩**：沙箱支付只接 `order_no` 字符串，不回写订单 `paid_amount`/`status`。
6. **价格不可复算**：详情页价格与 `Pricing::quote` 两套口径，未验证一致；阶梯价表 `listing_tier_price` 无读写入。

**行业常见服务**
- 购物车 / 直接下单 / 批量下单（Excel、粘贴清单、API）。
- 结算页要素：收货地址、发票类型（普票/专票/电子票）、运费模板、优惠券、支付方式、账期支付。
- 价格锁定（报价有效期内的价格保护）。
- 合同/框架协议下单（企业客户）、采购单（PO）上传与回签。
- 拆单（多仓/多卖家自动拆）、合并支付。

**可落地功能**
| 功能 | 落点 | 复用 |
|---|---|---|
| 订单落库（`sales_order` + `sales_order_line` 写入、状态机、幂等键） | `PdoSalesOrderRepository` 新建 + `POST /orders` | `StateMachine`（order 已定义）、`idempotency_key`、`Domain/OrderService` |
| 买家订单列表（状态筛选、待办计数、分页） | `/orders` | 复用 `PdoFinanceRepository::recentBuyerOrders` 查询 |
| 结算确认页（地址/发票/运费/支付方式/明细） | `/orders/checkout` | `address`（001）、`invoice`（004） |
| 沙箱支付闭环（下单→支付单→捕获→回写订单） | `/orders/{id}/pay` | `PdoSandboxPaymentRepository`、`PaymentCallbackService` |
| 订单状态与金额口径统一（只允许一个金额来源） | `Pricing::quote` 为唯一计算入口 | `Pricing`（已用）+ 删除页面里的硬编码金额 |
| 地址簿 / 发票抬头簿 | `/account/addresses`、`/account/invoices-profile` | `address` 表已存在 |

**指标**：详情→下单转化率、下单成功率、支付成功率、支付失败原因分布、客单价、平均下单时长、弃单率。

### 2.5 交付

**买家目标**：知道"什么时候发、谁在送、到哪了、能不能签收、缺件怎么办"。

**现在能做什么**
- 订单页有 4 步进度条（已下单/已支付/已发货/已收货），但状态由字符串匹配推断（`order.php:19-21`）。
- 供应链跟单（`/enterprise/followup`）有"运输/物流/交付"阶段、时效与自动通知（L1，仅企业侧）。
- 库存预测页有"到货/补货"建议（L1）。

**断点**
1. **无运单对象**：`shipment` 表（004）有、`ShipmentTracker`（43 PASS）有，但全站无发货入口、无运单号、无轨迹。
2. **无收货确认**：`order.php:36` "确认收货"是 toast；无签收动作 → 无法触发"收货→结算"。
3. **无部分发货/缺件处理**：一张单多行、多仓、分批发货无建模。
4. **无异常与延误预警**：`ShipmentTracker` 有异常停留口径与 SLA 判级（`LOGISTICS-SYSTEM.md:150-196`），但没接页面，买家只能靠电话。
5. **无运费规则**：报价里的运费是常量（`Pricing` 内联），无运费模板/包邮规则/多仓拆分计费。

**行业常见服务**
- 发货后自动推送运单号 + 承运商轨迹；异常停留（超 N 小时无更新）自动预警并补偿（催单/补偿券）。
- 承诺时效（如 48h 内发货）与超时赔付。
- 分批发货、缺件补发、部分签收确认。
- 收货质检期（如 30 天质保）+ 到货验收提示。

**可落地功能**
| 功能 | 落点 | 复用 |
|---|---|---|
| 卖家发货（承运商 + 运单号 + 打包信息，支持批量） | `/seller/orders` | `ShipmentTracker`、`shipment` 表 |
| 买家运单页与轨迹（订单页内嵌 + 独立页） | `/orders/{id}/shipment` | `ShipmentTracker::timeline` |
| 收货确认（收货→`received`→进入结算候选） | `POST /orders/{id}/receive` | `StateMachine`（order 已有 `received`） |
| 异常停留/延误预警（触发通知 + 工单建议） | 定时巡检 | `ShipmentTracker` SLA 字段、`sc_followup_notification` 模式 |
| 运费模板（按仓/按重量/按区域/包邮门槛） | 后台运费规则 + 下单计算 | 新表 `freight_rule`；`Pricing` 接入 |

**指标**：发货及时率（OTD）、平均交付时长、轨迹更新及时率、异常停留率、缺件/破损率、签收确认率。

### 2.6 售后

**买家目标**：出问题 24h 内有人受理，规则清楚（退/换/修/赔），进度可查，钱或货有闭环。

**现在能做什么**
- `AfterSalesService`（84 PASS）已实现：资格校验（时间窗/状态白名单/数量额度）、RMA 状态机、退款金额/折旧/重新上架费、换货补发库存建议、SLA 判定与 `slaStats`。
- 客服工单 `/support`（L1）：分类含"质量与售后"，有 SLA（urgent 2h / high 8h / normal 24h / low 72h）。
- 点评/信用会记录质量问题（退换货可关联 `credit_event`）。
- 沙箱退款可用（`PdoSandboxPaymentRepository::refund`）。

**断点**
1. **售后入口不可点**：`order.php:16` "申请售后"无 href；无 `/after-sales` 路由、无 RMA 表（`AFTER-SALES-SYSTEM.md:815` 本人明确"本批不建表"）。
2. **SLA 只写在文案里**：`docs/BUSINESS-ALIGNMENT.md:48` 自述"SLA 审核 4h、质检 72h、发货 48h、退款 72h——页面文案有；无计时/告警"。
3. **退款与结算不联动**：售后算出的退款金额没有回写 `settlement_line`/`refund`，卖家账面不会自动冲减。
4. **退货入库无人管**：`InventoryValuation`/`WarehouseAllocator` 都没接线，退回的货进不了批次台账。
5. **争议无仲裁**：点评有商家申诉，但交易争议（少发/错发/质量）无立案、举证、裁决流程。

**行业常见服务**
- RMA 申请 → 审核 → 寄回 → 收货 → 质检 → 换货/退款/维修 → 关闭，全流程可查。
- 质量问题的费用归属与赔付规则（买家责任折旧、卖家责任全额）。
- 一单一议的赔付额度、券补偿、下次折扣。
- 退货入库与批次隔离（不良品隔离、不可二次销售）。
- 争议仲裁与信用联动（逾期不处理影响卖家信用分/流量）。

**可落地功能**
| 功能 | 落点 | 复用 |
|---|---|---|
| 售后表（`after_sales_request`/`after_sales_item`/`after_sales_event`） | 046 迁移 | 结构已在 `AFTER-SALES-SYSTEM.md:10.2` 给到 |
| 买家售后申请（订单行选择、原因码、数量、凭证图） | `/orders/{id}/after-sales` | `AfterSalesService::submit`（L3） |
| 卖家/运营处理台（审核/收货/质检/解决） | `/seller/after-sales`、`/admin/after-sales` | `AfterSalesService::transition/approve/inspect/resolve` |
| 退款执行（对接沙箱退款 + 回写订单/结算） | 处理台动作 | `PdoSandboxPaymentRepository::refund`、`refund` 表 |
| 退货入库与不良品隔离 | 库存流水 | `InventoryValuation`、`sc_inventory_lot` |
| 售后 SLA 计时与超时告警 | 定时巡检 + 通知 | `AfterSalesService::slaStats` + 通知中心 |

**指标**：售后申请率、24h 受理率、平均解决时长、一次解决率、退款率、退货原因分布、争议率、售后满意度（DSAT）。

### 2.7 复购

**买家目标**：上次买的再买一次；缺料/降价/停产时被提前告知；把 BOM 沉淀成可复用资产。

**现在能做什么**
- `sc_bom`/`sc_bom_line`（023 BOM 版本）表存在；`/bom` 是演示。
- `project`/`bom*`（004）表存在。
- `SubscriptionEngine`（L3）能算套餐/配额，未接线。

**断点**
1. **无常购清单/收藏**：全站无 cart、无 favorites（`grep cart` 无结果）。
2. **BOM 不可复用**：每次上传都是新文件，无版本对比、无借用料、无 ECO。
3. **无补货/降价提醒**：价格变动、库存恢复、EOL 通知都没有触发源。
4. **无会员权益差异**：买家分层（`PartyTiering` L3，10k 规模文档 `PARTY-TIERING.md`）无页面体现。

**行业常见服务**
- 常购清单 / 收藏 / 一键复购 / 历史订单再来一单。
- BOM 复用与版本（同一项目多版 BOM 对比、替代料 ECO）。
- 补货订阅、降价通知、EOL 最后购买提醒。
- 会员分层权益（价格折扣、优先发货、专属客服、账期额度）。
- 客户成功定期回访（Key account）。

**可落地功能**
| 功能 | 落点 | 复用 |
|---|---|---|
| 收藏/常购清单 | `/account/favorites`、`/list`（物料清单） | 新表 `buyer_list`/`buyer_list_item` |
| 一键复购（历史订单 → 购物车/直接下单） | 订单列表动作 | 复用订单落库（P0-01） |
| BOM 版本与复用 | `/bom/{id}/versions` | `sc_bom`/`sc_bom_line`（023） |
| 补货/降价/替代订阅通知 | `/account/subscriptions` | `SubscriptionEngine`、通知中心 |
| 会员等级与权益展示 | `/account/level` | `PartyTiering`（L3） |

**指标**：30/90 天复购率、复购订单占比、常购清单使用率、订阅触发→下单转化、BOM 复用率。

---

## 3. 卖家旅程（入驻 → 上架 → 报价 → 履约 → 结算 → 售后）

### 3.1 入驻

| 维度 | 现状 | 级别 | 断点 |
|---|---|---|---|
| 入驻引导 | `/merchant` 有 4 步图解与权益说明 | L2 | 无进度跟踪（提交到哪一步、卡在谁） |
| KYC 提交 | `/seller/kyc` 表单 + `merchant_kyc` 表 + 运营审核 `/admin/kyc` | L1 | 证件影像/资质文件是占位（`seller-kyc.php:48`）；无受益人/风控字段分级 |
| 保证金/协议 | 有 `deposit_amount`、`agreement_version` 字段与勾选 | L2 | 无扣罚/退还逻辑，无协议版本留痕下载 |
| 店铺开通 | `store`/`merchant_profile` 表 + `/shop/{slug}` 商城 | L1 | 无店铺装修/公告/客服设置 |
| 类目与开票资质 | 无 | L0 | 卖家可卖哪些类目、能开什么票，均未建模 |

**优先功能**：入驻进度页（4 步 + 卡点原因 + 预计时长）、证件上传（复用 `ImageUploadService`）、类目授权与开票资质、保证金台账。

### 3.2 上架

| 维度 | 现状 | 级别 | 断点 |
|---|---|---|---|
| 提报表单 | `seller.php` 五步 stepper：基本信息/规格/物理/媒体/价格 | L2（可视化） | 表单是静态 HTML，`POST /seller/listings` 实际只收部分字段 |
| 落库 | `PdoListingWriter` 事务写 `material` + `listing` + `listing_review` + `audit_log`，幂等键 | L1 | 见下 |
| 审核 | `/admin/listings` 通过/驳回 + 理由 + 审计 | L1 | 无 SLA 计时（承诺 4h）；无驳回原因分类统计 |
| 图片 | `/seller/images` + `ImageUploadService` + `material_attachment` | L1 | 无水印/尺寸规范校验；无视频 |
| 库存 | `listing.quantity` 字段 + `listing_stock` 表 | L2 | 写死 `lead_time_days=3`、`item_condition='surplus'`、`grade='NA'`（`PdoListingWriter.php:63`）；无库存流水 |
| 阶梯价 | 表单有 tier editor（`seller.php:60`） | L0 | `listing_tier_price` 无任何写入 |

**断点汇总**：卖家能"提交"，但提交后的**经营动作**（改价、改库存、下架、复制、批量导入）全部缺失；提报字段与买家看到的商品卡字段不是同一套事实来源。

**优先功能**：提报字段补全（成色/交期/阶梯价/包装/MOQ）、批量导入（Excel/CSV）、我的提报行内操作（改价/改库存/下架/复制）、审核 SLA 与驳回原因分类、库存流水与同步。

### 3.3 报价

| 维度 | 现状 | 断点 |
|---|---|---|
| 待报价任务 | 无 | 卖家不知道有谁在问什么 |
| 报价提交 | 无 | 无价格/交期/MOQ/账期/有效期录入 |
| 报价历史与中标 | 无 | 无中标率、无丢单原因 |
| 价格策略 | 无 | 无底价/毛利红线校验（`PricingEngine` L3 有成本毛利能力） |

**这是卖家旅程中最空的一段。** 平台宣称"30 分钟报价"（`home.php:41`、`service.php:16`），但卖家侧没有任何报价入口。这条不补，"响应"类指标全部不可测。

**优先功能**：卖家报价台（待报价/已报价/中标/未中标 + 未中标原因）、报价模板（按品类预填参数与条款）、报价毛利红线校验（接线 `PricingEngine`）、报价 SLA 计时（30min/4h）。

### 3.4 履约

| 维度 | 现状 | 断点 |
|---|---|---|
| 待发货订单 | 无页面 | 无订单视图 |
| 拣货/打包 | `/pda`、`/ops/pick/{id}` 演示 | 与真实订单无关联 |
| 发货/运单 | 无 | `shipment` 表与 `ShipmentTracker` 闲置 |
| 库存扣减 | 无 | 发货不扣库存，超卖不可控 |
| 履约时效 | 只在企业跟单侧有 | 平台承诺"48h 发货"无度量 |

**优先功能**：卖家订单列表（待发货/已发货/售后中）、发货录入与打印面单（先做运单号+承运商，后接电子面单）、发货扣库存（复用 `WarehouseAllocator`）、超时未发货告警。

### 3.5 结算

| 维度 | 现状 | 级别 | 断点 |
|---|---|---|---|
| 结算单 | `/seller/settlements` 展示 `DemoData::settlements()` | L2 | 无真实结算单 |
| 财务累计 | `/finance?as=seller` 读 `settlement`/`sales_order` | L2 | 表无写入 → 全 0 |
| 佣金/服务费 | 佣金规则版本化 `/admin/commission`（L1）+ `Pricing::consignment`（20%） | L1 | 规则与结算未串联 |
| 对账 | 无 | L0 | 无对账单、无差异挂起/复核 |
| 开票 | "申请开票"按钮无 href | L0 | 无发票申请、无开票状态、无票面下载 |
| 结算周期 | 文案"T+7" | L2 | 无到期计算、无放款动作 |

**优先功能**：结算单生成（订单完成 → 按周期聚合 → 扣佣金/服务费/退款）、卖家对账单（明细 + 差异 + 导出 CSV）、开票申请与开票状态、结算状态机（pending→frozen→approved→paid→reconciled，`StateMachine` 已定义 settlement 流转）。

### 3.6 售后

| 维度 | 现状 | 断点 |
|---|---|---|
| 售后工单接收 | 无 | 卖家不知道有售后待处理 |
| 责任判定 | `AfterSalesService` 已定义原因码与责任归属（L3） | 无入口 |
| 补发/换货 | 引擎有库存建议（L3） | 无执行 |
| 申诉（对点评） | 仓储支持（`PdoReviewRepository::appeals`），运营端可裁决 | 卖家侧无提交入口（`grep 申诉` 仅命中 `admin-credits.php`） |
| 售后信用影响 | 有 `credit_event` 机制 | 售后结果不回写信用 |

**优先功能**：卖家售后处理台、售后责任判定与费用归属、申诉提交入口、售后结果回写信用（`credit_event`）与流量（后续）。

---

## 4. 服务断点与痛点总表

按用户给的七类归档。影响等级：**A**＝阻断交易、**B**＝显著影响体验/效率、**C**＝体验瑕疵。

| 类别 | 编号 | 断点 | 影响 | 证据 |
|---|---|---|---|---|
| 信息 | B-01 | 搜索筛选是静态链接，无法按库存/质检/交期/价格真正过滤 | A | `views/pages/search.php:57-63` |
| 信息 | B-02 | 不支持结构化参数检索（封装/电压/温度/生命周期） | B | `views/pages/search.php:7-10` 仅 `title+spec` 子串 |
| 信息 | B-03 | 替代料/交叉参考买家侧不可见 | A | `sc_alternative`（018）仅企业物料页使用 |
| 信息 | B-04 | EOL/NRND 不进搜索与详情警示 | B | `material.lifecycle_status` 未用于买家页 |
| 信息 | B-05 | 库存/交期/价格在 DB 模式下仍是演示值或不完整 | A | `DemoData` 兜底；`PdoListingWriter.php:63` 硬编码 |
| 信息 | B-06 | 无数据手册/合规文件下载入口 | C | `material_attachment` 未在详情页作为"资料"区 |
| 响应 | B-07 | 卖家无报价入口 → "30 分钟响应"无法兑现 | A | `RfqEngine` L3；`views/pages/seller.php` 无报价区 |
| 响应 | B-08 | 消息需手填对方用户 ID，且无业务上下文 | A | `views/pages/messages.php:52-55` |
| 响应 | B-09 | 无通知中心/未读计数/站外通道（邮件、短信、企业微信） | A | `framework/CuiHeader.php:43` 无铃铛；无 notification 表 |
| 响应 | B-10 | SLA 只有文案，无计时/告警/升级 | A | `docs/BUSINESS-ALIGNMENT.md:48` 自述 |
| 信任 | B-11 | 详情页"检测报告可扫码验真"未实现（无验真页/无报告关联） | B | `views/pages/detail.php:62`、`:101` 文案 |
| 信任 | B-12 | 质检报告与 listing/订单无关联（`qc_report` 仅 listing QC） | B | 003 表结构 `listing_id NOT NULL` |
| 信任 | B-13 | 保证金/KYC 只有字段，无扣罚与公示 | B | `merchant_kyc.deposit_amount` 无业务使用 |
| 信任 | B-14 | 商家申诉只有运营端，卖家无法提交 | B | `grep 申诉` 仅 `admin-credits.php` |
| 信任 | B-15 | 评价真实性/刷单防护无机制 | C | `verified_purchase` 是自填勾选（`detail.php:177`） |
| 账期 | B-16 | 授信/账期/AR 账龄全是 L3 引擎，无下单校验、无页面 | A | `CreditTermsEngine` 未接线；`sc_customer.credit_limit` 仅字段 |
| 账期 | B-17 | 买家看不到应付/逾期，卖家看不到应收账龄 | A | `/finance` 只汇总已付/待付，无账龄桶 |
| 账期 | B-18 | 发票申请/开票/票面下载全链路缺失 | A | `views/pages/settlement.php:9` 按钮无 href |
| 物流 | B-19 | 无发货/运单/轨迹/签收 | A | `ShipmentTracker` L3；`order.php:36` toast |
| 物流 | B-20 | 无部分发货、缺件补发、分批发货建模 | B | `shipment` 表存在但无行级模型 |
| 物流 | B-21 | 无运费模板/多仓计费/包邮规则 | B | `Pricing` 内联常量运费 |
| 物流 | B-22 | 无异常停留/延误预警与自动催办 | B | `ShipmentTracker` SLA 口径已有未接 |
| 售后 | B-23 | 售后入口不可点、无 RMA 表与页面 | A | `order.php:16`；`AFTER-SALES-SYSTEM.md:815` |
| 售后 | B-24 | 退款不联动订单/结算/库存 | A | `refund`/`settlement_line` 无售后来源 |
| 售后 | B-25 | 无争议仲裁（少发/错发/质量）流程 | B | 无表无页 |
| 售后 | B-26 | 退货入库/不良品隔离无执行 | B | `InventoryValuation` L3 |
| 工具 | B-27 | 无订单列表（买家/卖家都没有） | A | `app/Router.php` 仅 `/orders/{id}` |
| 工具 | B-28 | 无购物车/清单/收藏/一键复购 | A | `grep cart` 无结果 |
| 工具 | B-29 | BOM 只能上传不能用（无版本、无复用、无报价） | A | `views/pages/bom.php:41` toast |
| 工具 | B-30 | 卖家无批量导入/导出、无改价改库存、无面单打印 | A | `views/pages/seller-listings.php` 只读表格 |
| 工具 | B-31 | 无地址簿/发票抬头簿 | B | `address` 表存在，无页面 |
| 工具 | B-32 | 无 ERP/API 写入侧对接（只有读 API 与 BOM 计算端点） | C | `app/Api.php` 10 端点均为读或内存计算 |
| 工具 | B-33 | 运营无工单台、无售后台、无争议台，服务无法闭环 | B | `/admin/*` 无对应路由 |

---

## 5. 对标：B2B 元器件与工业品平台常见服务形态

> 说明：本节为**行业通行服务形态的归纳**，用于判断本平台服务覆盖度与优先级，**不引用任何具体平台的数据、费率或条款**；不同平台细节差异大，落地条款须以自身商业设计为准，不可照抄。

### 5.1 五类服务型平台形态

| 形态 | 典型服务组合 | 对本平台的含义 |
|---|---|---|
| **目录分销/授权代理型** | 参数化选型、数据手册、替代与交叉参考、现货+期货、价格阶梯、报价、订单跟踪、账期、EDI/API | 本平台的"找料 + 询价 + 报价"对标对象；强调**数据质量**与**可承诺交期** |
| **现货/尾料交易型** | 型号搜索、批次与成色、验货/质检、担保交易、退货、争议裁决 | 本平台的"寄售 + 撮合 + 质检分级"对标对象；强调**信任**与**售后兜底** |
| **工业品 MRO 型** | 目录商城、企业协议价、采购审批、多地址配送、账期与月结、发票集中开具、VMI/寄售 | 本平台的"企业采购"对标对象；强调**采购流程化**与**对账** |
| **代采/供应链服务型** | BOM 一站式配单、代采、缺料替代、报关/物流、组装/贴片、金融 | 本平台可做成**服务产品化收入**（服务 SKU） |
| **企业采购 SaaS 型** | 需求归集、审批流、多供应商比价、合同、供应商管理、支出分析 | 本平台的"项目/BOM/企业物资审核"可延伸方向 |

### 5.2 服务形态与本平台对照

| 服务形态 | 行业普遍做法 | 本平台现状 | 建议 |
|---|---|---|---|
| 参数化选型 | 结构化参数 + 筛选 + 对比 | 仅关键词搜索（L2） | P1-03 选型助手 |
| 交叉参考/替代料 | 原厂停产给等效型号 | 表存在（018），无买家入口（L3） | P1-16 替代推荐 |
| 生命周期管理 | Active/NRND/EOL/LTB | 字段存在，未用于买家决策 | P0 找料补 EOL 警示 |
| RFQ 多轮询价 | 询价单 + 邀请 + 比价 + 授标 | 引擎 85 PASS 未接线（L3） | P1-01/02/03 |
| 报价有效期 | 到期失效 + 提醒 | 文案 24h，无机制 | P1-05 |
| 样品服务 | 先样后批、样品费抵扣 | 无 | P2-01 |
| 技术澄清（FAE） | 工程师答复参数/替代 | 无（只有工单） | P1-14 工单分类承接 + P2-10 服务包 |
| 质检与验货 | 报告随货、扫码验真、抽检规则 | 有等级/文案，无报告关联与验真页 | P1-09 |
| 价格与库存可信 | 现货/在途/期货分层、价格有效期 | 字段存在，写入不全 | P0-13/P1-10/P1-11 |
| 账期与授信 | 额度 + 账期 + 逾期冻结 | 引擎 L3、字段占位 | P1-06/P1-07 |
| 发票与对账 | 申请开票、票面下载、对账单 | 按钮无 href | P1-08/P0-12 |
| 物流与轨迹 | 运单号推送、异常预警、时效赔付 | 引擎 L3 | P0-07/P0-08 |
| 售后 RMA | 全流程 + 责任判定 + 赔付 | 引擎 L3 | P0-09/P0-10 |
| 争议仲裁 | 立案/举证/裁决/执行 | 无 | P2-11 |
| 会员/协议价 | 分层权益、协议价 | 分层引擎 L3 | P2-05 |
| 采购审批 | 多级审批、预算、PO | 仅物料申请签核（L1，窄） | P1-17 |
| 复购与订阅 | 常购、补货订阅、降价提醒 | 无 | P1-12/P1-13 |
| API/EDI | 订单/库存/价格双向同步 | 只读 API + BOM 计算（L1 partial） | P2-08 |
| 供应链金融 | 应收保理、提前回款 | 无（有账龄基础） | P2-07（合规先行） |
| 卖家成长 | 流量、培训、数据看板 | 无 | P2-02 |
| 服务商品化 | 质检/代采/仓配/贴片 按次收费 | 无服务 SKU | P2-06/P2-10 |

### 5.3 明确不做/缓做（避免服务膨胀）

| 不做/缓做 | 理由 |
|---|---|
| 真实资金清算与持牌支付 | `PAYMENT-SYSTEM.md:285` 与沙箱页已声明生产边界；先接持牌机构，不自建 |
| 自建物流与仓配网络 | 先用第三方运单 + 轨迹聚合 |
| 完整 ERP/MRP/生产排程 | 已有 `sc_*` 供应链骨架，但不做全量 ERP；按项目单点补 |
| AI 客服替代人工 | 先做工单 + 知识库 + SLA，AI 只做"分类建议/摘要" |
| 全站多币种结算 | 先做展示与报价（`PricingEngine` 有汇率能力），结算仍单币种 |
| 大宗竞价/拍卖 | 与当前寄售为主模式冲突，先不做 |

---

## 6. 已具备 vs 缺失（避免重复建设）

### 6.1 L1 已有能力：**不要重建**

| 能力 | 落点 | 复用方式 |
|---|---|---|
| 认证与权限（6 角色 RBAC、CSRF、登录限流） | `app/Security/*`、`docs/RBAC.md` | 新页面直接挂 `permission` |
| 消息（1v1/群/撤回/已读/免打扰/归档） | 041/042、`PdoMessagingRepository` | 通知、询价上下文复用会话模型 |
| 客服工单 + SLA 字段 | 045、`PdoServiceTicketRepository` | 售后/争议可挂工单；运营台在此基础上做 |
| 供应链跟单（阶段 + 时效 + 自动通知） | 043、`PdoSupplyFollowupRepository` | 交付阶段的"通知"模式可抽成通知中心事件源 |
| 库存政策/预测（周/月/季/半年/年） | 044、`PdoInventoryForecastRepository` | 卖家补货提醒、买家到货预测 |
| 商家 KYC 与审核 | 009、`PdoMerchantKycRepository`、`/admin/kyc` | 入驻进度页复用状态 |
| 提报 → 审核 → 上架（事务 + 审计 + 幂等） | `PdoListingWriter`/`PdoListingReview` | 批量导入/改价复用 |
| 点评/信用/申诉/信用事件 | 008、`PdoReviewRepository`/`PdoCreditRepository` | 售后结果回写信用 |
| 沙箱支付/分账/退款/对账 | 011、`PdoSandboxPaymentRepository` | 下单支付与退款直接接 |
| 佣金规则版本化 | 012、`/admin/commission` | 结算计算读取 |
| 企业物料申请/签核/采购 | 040、`PdoEnterpriseMaterialRepository` | 采购审批流在其上泛化 |
| 客户/商机/线索 | 024/039 | 买家档案与信用复用 |
| 供应商主档/资质 | 025、`PdoSupplierRepository` | 准入评分接线 |
| 物料主数据/品类/旧库料号 | 026/014/015、`/materials`、`/category` | 找料数据源 |
| 财务汇总（买家/卖家口径） | `PdoFinanceRepository` | 只等订单/结算落库即有数 |
| 审计/幂等/Outbox/Inbox/Saga | `AuditTrail`、`idempotency_key`、035/036/037 | 交易链路直接套 |
| 对外 API（信封 + Token + 限流） | `app/Api.php`、`ApiAuth`、`ApiRateLimiter` | 新增写端点沿用信封 |

### 6.2 L3 已测试未接线：**第一优先级是接线，不是重写**

| 引擎 | 测试规模（文档自述） | 接线后解决 | 对应 Backlog |
|---|---|---|---|
| `RfqEngine` | 85 PASS（`RFQ-SYSTEM.md:405`） | 询价/比价/授标 | P1-01/02/03 |
| `AfterSalesService` | 84 PASS（`AFTER-SALES-SYSTEM.md:792`） | 售后/RMA/退款/换货 | P0-09/10 |
| `ShipmentTracker` | 43 PASS（`DOMAIN-ROADMAP.md:15`） | 运单/轨迹/SLA | P0-07 |
| `CreditTermsEngine` | 见 `CREDIT-TERMS-SYSTEM.md:347` | 授信/账期/AR/冻结 | P1-06/07 |
| `PricingEngine` | 65 PASS（`DOMAIN-ROADMAP.md:15`） | 价格簿/客商价/毛利红线/汇率 | P1-11、P2-09 |
| `WarehouseAllocator` | 57 PASS（`DOMAIN-ROADMAP.md:15`） | 多仓分配/预留/调拨 | P1-10、P0-06 |
| `InventoryValuation` | 见 `INVENTORY-VALUATION.md` | 批次成本/移动加权/退货入库 | P0-10、P1-10 |
| `InvoiceTaxEngine` | 见 `tests/invoice-tax-engine.php`（无独立文档） | 发票/税率/开票校验 | P1-08 |
| `GeneralLedger` | 见 `GENERAL-LEDGER.md` | 总账/凭证/月结 | P1-08 之后 |
| `PaymentReconciliation` | 42 PASS（`DOMAIN-ROADMAP.md:15`） | 三方对账/差异 | P0-12、P1-07 |
| `PartyTiering` | 见 `PARTY-TIERING.md:154` | 买家/卖家分层与权益 | P2-05 |
| `SupplierQualification` | 见 `SUPPLIER-QUALIFICATION.md:162` | 准入/资质/风险评分 | P1-16 之后 |
| `ProjectTaskBoard` | 51 PASS（`DOMAIN-ROADMAP.md:15`） | 项目/任务/里程碑/健康度 | P1-17 之后 |
| `SubscriptionEngine` | 见 `tests/subscription-engine.php` | 套餐/订阅/补货提醒 | P1-13 |
| `EnterpriseSearchIndexer` | 见 `SEARCH-INDEX-EXPORT.md` | 规模化搜索 | P2-03 |
| `CostModel`/`MetricsRegistry` | 见对应测试 | 成本/指标口径 | P0-13 之后 |

### 6.3 L0 真正缺失：必须新建

| 缺失 | 影响 | 说明 |
|---|---|---|
| 订单列表（`/orders`）与订单落库 | 买家/卖家都无交易视图 | 全站唯一 `sales_order` 写入在测试夹具 |
| 发货/运单/轨迹页面 | 交付不可见 | 引擎在，入口无 |
| 售后 RMA 表与页面 | 售后不可办 | 引擎在，表无 |
| 通知中心（表 + 页 + 头部铃铛 + 未读） | 服务被动、无触达 | 仅跟单内有 `sc_followup_notification` |
| 发票申请/开票/票面下载 | 企业采购卡在开票 | `invoice` 表存在无页面 |
| 账期/AR 账龄页面 | 账期业务无法运营 | 引擎在 |
| 购物车/清单/收藏/一键复购 | 复购断 | 无表 |
| 地址簿/发票抬头 | 下单前置缺失 | `address` 表存在 |
| 运费模板 | 运费不可算 | 无表 |
| 卖家报价台/订单台/售后台 | 卖家经营无工作台 | 无页面 |
| 运营工单台/售后台/争议台 | 服务无法闭环 | 无路由 |
| 服务 SKU（质检/代采/仓配/贴片） | 服务收入无法商品化 | 无表 |

### 6.4 冲突与收敛建议（不做会越接越乱）

| 冲突 | 现状 | 收敛建议 |
|---|---|---|
| **两套库存** | `stock_*`（002）与 `sc_inventory_*`（016） | 交易链路统一走 `sc_inventory_lot/txn`；`stock_*` 标记为历史表，不再新增写入；`InventoryValuation` 作为唯一计价实现 |
| **两套订单** | `orders`/`order_lines`（dev SQLite，`PdoOrderRepository`）与 `sales_order*`（004 MySQL） | 生产唯一 `sales_order`；dev SQLite 仅测试；新增 `PdoSalesOrderRepository`，不扩 `PdoOrderRepository` |
| **两套信用** | `material_credit`/`merchant_credit`（008）与 `CreditTermsEngine`（客户授信） | 两者不合并：008 是"口碑信用"，CreditTerms 是"金融信用"；页面上必须分名（信用分 vs 授信额度），避免用户误解 |
| **两套点评** | `material_review`（结构化四维）与 `material_comment`（评论树） | 保留双通道，但详情页需明确"点评/讨论"分区与用途 |
| **两条通知路径** | `sc_followup_notification`（跟单内）与未来通知中心 | 通知中心为唯一出口；跟单通知写通知中心事件，保留原表做业务留痕 |
| **两套金额口径** | 页面硬编码金额 vs `Pricing::quote` | `Pricing` 唯一计算入口；页面只展示计算结果 |
| **两套 SLA** | 工单 SLA（045）、跟单 SLA（043）、售后 SLA（引擎）、文案 SLA（4h/48h/72h） | 建统一 SLA 配置表 + 计时器，各业务引用同一口径 |

---

## 7. 优先服务清单

排序原则：**先让交易跑通（P0），再让服务可度量可运营（P1），最后做增长与服务产品化（P2）**。P0 不完成，任何服务指标都不可信。

### 7.1 P0（0–6 周）：交易与服务闭环（14 条）

| ID | 服务 | 为什么是 P0 | 可落地功能 | 指标 |
|---|---|---|---|---|
| BS-P0-01 | 下单 | 全平台没有一笔真实订单 | 订单落库 + 状态机 + 幂等键 | 下单成功率 |
| BS-P0-02 | 下单 | 买家无处查单 | `/orders` 列表 + 状态筛选 + 待办计数 | 订单列表访问率 |
| BS-P0-03 | 下单 | 无结算确认环节 | 结算页（地址/发票/运费/支付方式） | 弃单率 |
| BS-P0-04 | 支付 | 沙箱支付与订单脱钩 | 支付单→捕获→回写订单金额与状态 | 支付成功率 |
| BS-P0-05 | 找料/下单 | 详情页按钮是假的 | 询价/立即购买/加入清单真实动作 | 详情→动作转化 |
| BS-P0-06 | 履约 | 卖家无法发货 | 卖家订单台 + 发货录入（承运商/运单号） | 发货及时率 |
| BS-P0-07 | 物流 | 买家看不到货在哪 | 运单页 + 轨迹（接线 `ShipmentTracker`） | 轨迹更新及时率 |
| BS-P0-08 | 交付 | 无法确认收货，结算无起点 | 确认收货→`received`→结算候选 | 签收确认率 |
| BS-P0-09 | 售后 | 售后按钮不可点 | 售后申请页 + RMA 表 + 24h 受理 SLA | 24h 受理率 |
| BS-P0-10 | 售后 | 退款不联动订单/结算/库存 | 卖家/运营售后台 + 退款执行 | 售后解决时长 |
| BS-P0-11 | 响应 | 服务被动、无触达 | 通知中心（站内 + 铃铛 + 未读） | 通知到达率 |
| BS-P0-12 | 结算 | 卖家无对账单 | 对账单生成 + 差异 + CSV 导出 | 对账差异率 |
| BS-P0-13 | 财务 | 财务页全 0，口径空转 | 订单/结算写入后口径对齐 + 一致性校验 | 财务口径一致率 |
| BS-P0-14 | 沟通 | 消息必须手填用户 ID | 消息对象化（订单/报价/物料上下文） | 会话建立成功率 |

### 7.2 P1（6–14 周）：体验与效率（18 条）

| ID | 服务 | 可落地功能 | 指标 |
|---|---|---|---|
| BS-P1-01 | 询价 | 询价单创建/列表（接线 `RfqEngine`） | 询价提交率 |
| BS-P1-02 | 询价 | 卖家报价台 | 报价响应率 |
| BS-P1-03 | 询价 | 横向比价 + 授标建议 | 中标率 |
| BS-P1-04 | 询价 | BOM 报价落库与版本 + 导出 | 报价复用率 |
| BS-P1-05 | 询价 | 报价有效期与到期提醒 | 报价失效率 |
| BS-P1-06 | 账期 | 授信额度 + 账期 + 下单校验 | 账期订单占比 |
| BS-P1-07 | 账期 | AR 账龄与逾期视图 | 逾期率 |
| BS-P1-08 | 开票 | 发票申请/开票/下载（接线 `InvoiceTaxEngine`） | 开票时长 |
| BS-P1-09 | 信任 | 质检报告关联 + 扫码验真页 | 报告覆盖率 |
| BS-P1-10 | 上架 | 卖家库存/价格工作台（批量改价/改库存） | 上架活跃率 |
| BS-P1-11 | 上架 | 阶梯价真实生效 | 阶梯价使用率 |
| BS-P1-12 | 复购 | 常购清单 + 一键复购 | 复购率 |
| BS-P1-13 | 复购 | 补货/降价/替代订阅提醒 | 订阅转化 |
| BS-P1-14 | 服务 | 客服工单运营台（分派/关闭/SLA 看板） | 工单解决时长 |
| BS-P1-15 | 信任 | 卖家申诉入口 | 申诉处理时长 |
| BS-P1-16 | 找料 | 替代料/缺料推荐（买家侧） | 替代采纳率 |
| BS-P1-17 | 采购 | 企业采购审批流（泛化签核） | 审批时长 |
| BS-P1-18 | 下单 | 地址簿 + 发票抬头簿 | 下单完成率 |

### 7.3 P2（14 周后）：增长与服务产品化（14 条）

| ID | 服务 | 可落地功能 | 指标 |
|---|---|---|---|
| BS-P2-01 | 服务 | 样品服务（先样后批） | 样品转订单率 |
| BS-P2-02 | 卖家成长 | 卖家经营看板 | 卖家留存 |
| BS-P2-03 | 找料 | 选型助手（参数/封装/相似料） | 选型转化率 |
| BS-P2-04 | 信息 | 价格/库存历史曲线 | 询价决策时长 |
| BS-P2-05 | 会员 | 分层权益（接线 `PartyTiering`） | 高价值客占比 |
| BS-P2-06 | 服务商品化 | 质检/代采/仓配/贴片 服务 SKU | 服务收入占比 |
| BS-P2-07 | 金融 | 应收保理/提前回款（合规先行） | 金融渗透率 |
| BS-P2-08 | 工具 | ERP/API 双向对接（订单/库存/价格） | API 客户数 |
| BS-P2-09 | 外贸 | 多币种展示与报价 | 海外订单占比 |
| BS-P2-10 | 服务 | SLA 服务包（加急/全检/专属 FAE） | 服务包收入 |
| BS-P2-11 | 售后 | 争议仲裁流程 | 争议率/仲裁时长 |
| BS-P2-12 | 服务 | 帮助中心/知识库 | 自助解决率 |
| BS-P2-13 | 客户成功 | Key account 专属分派与健康度 | NPS |
| BS-P2-14 | 数据 | 质量/售后数据看板（PPM、退货原因） | 不良率 |

---

## 8. 指标与埋点

### 8.1 指标体系（四层）

| 层 | 指标 | 用途 |
|---|---|---|
| 北极星 | 买家"需求→收货"闭环订单数、卖家"上架→结算"闭环订单数 | 判断交易是否真跑通 |
| 服务效率 | FRT（首次响应）、解决时长、SLA 达成率、审核时长 | 服务承诺是否兑现 |
| 质量信任 | 质检通过率、退货率、争议率、好评率、信用分布 | 信任是否可持续 |
| 商业 | GMV、客单价、复购率、卖家活跃/留存、服务收入 | 增长 |

### 8.2 指标字典（关键 12 项）

| 指标 | 口径 | 数据来源 | 当前可得性 |
|---|---|---|---|
| 询价提交率 | 提交询价单会话数 ÷ 浏览详情页会话数 | 埋点 + `rfq` 表 | ❌ 需新建 |
| 首次响应时长 FRT | 卖家首条有效回复时间 − 询价创建时间 | `sc_message` × `rfq` 关联 | ❌ 需字段 |
| 报价有效期覆盖率 | 带有效期的报价行 ÷ 全部报价行 | `sc_quote_line` | ❌ 需字段 |
| 报价中标率 | 中标行数 ÷ 有效报价行数 | `RfqEngine` 授标结果 | ❌ 需持久化 |
| 发货及时率 OTD | SLA 内发货订单 ÷ 应发货订单 | `shipment` + `sales_order` | ⚠ 表有，无数据 |
| 平均交付时长 | 签收时间 − 支付时间 | `shipment`/`receipt` | ⚠ 同上 |
| 24h 受理率 | 24h 内受理售后 ÷ 全部售后 | `after_sales_request` | ❌ 需建表 |
| 退款率 | 退款金额 ÷ 成交金额 | `refund`/`sales_order` | ⚠ 表有，无数据 |
| 对账差异率 | 差异单数 ÷ 结算单数 | `settlement` + 对账结果 | ⚠ 部分可得 |
| 复购率（90 天） | 90 天内 ≥2 单买家 ÷ 90 天内 ≥1 单买家 | `sales_order` | ❌ 需落库后可得 |
| 卖家 30 天留存 | 30 天内二次提报/报价卖家 ÷ 上月活跃卖家 | `listing` + `sc_quote` | ❌ 需新建 |
| 工单 SLA 达成率 | 按期解决工单 ÷ 全部工单 | `sc_service_ticket` | ✅ 现表可得 |

### 8.3 必须新增的埋点与表

| 类型 | 名称 | 说明 |
|---|---|---|
| 埋点 | `page_view`（详情/搜索/结算） | 转化漏斗基础，需 session 级去重 |
| 埋点 | `action_click`（询价/下单/联系卖家/复制型号） | 按钮级事件 |
| 埋点 | `search_query`（关键词 + 结果数 + 是否零结果） | 找料优化依据 |
| 表 | `notification` | 通知中心（recipient/type/object/read_at） |
| 表 | `rfq` / `rfq_line` | 询价单主体（或扩展 `sc_demand`） |
| 表 | `after_sales_request/item/event` | 售后（结构见 `AFTER-SALES-SYSTEM.md:10.2`） |
| 表 | `buyer_list` / `buyer_list_item` | 常购/收藏清单 |
| 表 | `freight_rule` | 运费模板 |
| 表 | `sla_policy` + `sla_timer` | 统一 SLA 口径与计时 |
| 字段 | `sc_conversation.object_type/object_id` | 消息对象化 |
| 字段 | `sc_quote.valid_until`、`rfq.deadline` | 有效期与截止 |
| 字段 | `sales_order.channel`、`buyer_note` | 下单来源与备注 |

---

## 9. 可直接进入开发 Backlog 的条目（46 条）

> 约定：**估点**为粗估（S ≤ 1 人日、M = 2–3 人日、L = 4–8 人日、XL > 8 人日），含自测不含联调；**依赖**指必须先完成的条目；**验收**为可执行判定。所有条目默认要求：仅新增/接线、不删除数据、写操作带 CSRF + 权限 + 幂等、涉及清理/归档须按 `docs/DATABASE-DELETE-POLICY.md` 人工确认。

### 9.1 P0 条目（14 条）

| ID | 条目 | 现状/证据 | 落点与复用 | 验收（Done） | 依赖 | 估点 |
|---|---|---|---|---|---|---|
| BS-P0-01 | 订单落库写链路 | 全仓无 `sales_order` 写入（仅测试夹具）；`PdoOrderRepository` 写 dev SQLite | 新建 `PdoSalesOrderRepository`；`POST /orders` 走 `Pricing::quote` + `StateMachine` + `idempotency_key` | 下单后 `sales_order`/`sales_order_line` 有行；同幂等键重放不重复；非法状态流转 409；`tests/order-persist.php` PASS | — | L |
| BS-P0-02 | 买家订单列表 `/orders` | 只有 `/orders/{id}`；买家中心指向写死演示单（`account.php:37`） | 新视图 + 复用 `PdoFinanceRepository::recentBuyerOrders` 查询思路；侧栏/买家中心改用 `/orders` | 列表按状态筛选、分页、显示待付/待收/售后计数；空态有引导；无权限不越权 | BS-P0-01 | M |
| BS-P0-03 | 结算确认页 | 详情页无购买路径（`detail.php:93`） | `/orders/checkout`：明细 + 地址 + 发票 + 运费 + 支付方式；金额唯一来源 `Pricing::quote` | 可从详情/清单进入；地址必填校验；金额与报价单一致（差异 0 分）；提交成功跳订单页 | BS-P0-01、BS-P1-18 | M |
| BS-P0-04 | 沙箱支付闭环 | `PdoSandboxPaymentRepository` 只认 `order_no`，不回写订单 | `/orders/{id}/pay`；捕获后回写 `paid_amount`/`status=paid`；回调幂等 | 支付成功订单状态变 `paid`；重复捕获不再加钱；`sandbox_payment` 与订单金额一致；对账差 0 | BS-P0-01 | M |
| BS-P0-05 | 详情页真实动作 | `detail.php:93`、`:211` 均 toast 或无 href | 询价（跳 `/rfq/new`）、立即购买（跳结算）、加入清单；未登录引导登录并回跳 | 三个按钮均有真实跳转；未登录不丢上下文；库存为 0 时禁用并提示替代料 | BS-P0-01、BS-P1-01、BS-P1-12 | S |
| BS-P0-06 | 卖家订单台 + 发货录入 | 卖家无订单页 | `/seller/orders`：待发货/已发货/售后；发货录承运商 + 运单号（支持批量） | 发货后订单状态 `shipped`；`shipment` 有行；重复运单号拒绝；非本店订单 403 | BS-P0-01 | L |
| BS-P0-07 | 运单页与轨迹 | `ShipmentTracker` 43 PASS 未接线 | `/orders/{id}/shipment` 读 `ShipmentTracker` 轨迹；卖家/运营同页可见 | 轨迹按时间排序；SLA 状态（on_track/at_risk/breached）展示；无运单时友好空态 | BS-P0-06 | M |
| BS-P0-08 | 收货确认 | `order.php:36` 确认收货是 toast | `POST /orders/{id}/receive`：`shipped→received`；写签收时间 | 状态流转合法；重复确认幂等；确认后进入结算候选列表 | BS-P0-06、BS-P0-01 | S |
| BS-P0-09 | 售后申请 + RMA 表 | `order.php:16` 无 href；`AFTER-SALES-SYSTEM.md:815` 明确无表 | 046 迁移建三表；`/orders/{id}/after-sales` 接线 `AfterSalesService::submit` | 提交后生成 RMA 号；时间窗/数量/状态校验生效；24h 受理倒计时可见；越界申请被拒并给原因码 | BS-P0-01 | L |
| BS-P0-10 | 售后处理台 + 退款执行 | 售后无入口；退款与订单/结算/库存不联动 | 卖家/运营处理台；`approve/inspect/resolve`；退款调 `PdoSandboxPaymentRepository::refund` | 处理可见状态机全流转；退款后订单 `refund_amount` 增加；结算冲减可见；非法流转 409 | BS-P0-09 | L |
| BS-P0-11 | 通知中心 | `CuiHeader.php:43` 无铃铛；无 notification 表 | 新表 `notification` + `/notifications` + 头部未读数；事件源：订单/支付/发货/售后/工单/报价 | 6 类事件均能产生通知；未读数准确；标记已读/全部已读；按类型筛选 | — | L |
| BS-P0-12 | 卖家对账单 | `/seller/settlements` 全 `DemoData`；按钮无 href（`settlement.php:9`） | 结算单生成（完成订单按周期聚合，扣佣金/服务费/退款）+ 明细页 + CSV 导出 | 结算净额 = 成交 − 佣金 − 服务费 − 退款（分位四舍五入）；可下载 CSV；差异条目标"待复核" | BS-P0-13、BS-P0-01 | L |
| BS-P0-13 | 财务口径对齐 + 一致性校验 | `/finance` 表无写入 → 全 0 | 订单/结算写入后验证 `PdoFinanceRepository` 各口径；接线 `DataConsistencyChecker` 为定时巡检 | 买家/卖家/运营三视角金额互相勾稽一致；不一致时输出可定位差异清单；`tests/finance-summary.php` 扩展 PASS | BS-P0-01、BS-P0-12 | M |
| BS-P0-14 | 消息对象化 | `messages.php:52` 手填用户 ID；消息无业务上下文 | `sc_conversation` 增 `object_type/object_id`；详情/订单/报价入口一键建会话并带引用 | 从物料/订单/询价可一键建会话且无需输入用户 ID；会话头显示对象摘要；越权访问对象 403 | — | M |

### 9.2 P1 条目（18 条）

| ID | 条目 | 现状/证据 | 落点与复用 | 验收（Done） | 依赖 | 估点 |
|---|---|---|---|---|---|---|
| BS-P1-01 | 询价单创建与列表 | `bom.php:41` 生成报价是 toast | `/rfq/new`、`/rfq`、`/rfq/{id}`；接线 `RfqEngine::createRfq`；落库 | 询价单含行项/数量/目标价/交期/截止；状态机可流转；列表按状态筛选 | BS-P0-14 | L |
| BS-P1-02 | 卖家报价台 | 卖家侧无报价入口 | `/seller/quotes`；`RfqEngine::validateQuote` | 报价含价格/交期/MOQ/账期/有效期；校验拒绝（超截止/缺行/无效价）有原因码；报价可改单 | BS-P1-01 | L |
| BS-P1-03 | 横向比价与授标 | `quote.php` 报价明细是演示 | `/rfq/{id}/compare`；`compareQuotes`/`award` | 生成横向比价表；支持整单/拆单授标；未中标有原因；授标后报价状态回写 | BS-P1-02 | L |
| BS-P1-04 | BOM 报价落库与版本 | `/bom/{id}` 读 `DemoData` | `quote`/`quote_line` 写入；`/bom/{id}` 读 DB；导出 CSV/PDF | 同一 BOM 多版本可对比；报价金额与 `Pricing::quote` 一致；导出可下载 | BS-P0-01 | M |
| BS-P1-05 | 报价有效期 | 文案 24h，无机制 | `valid_until` 字段 + 到期失效 + 到期前提醒 | 过期报价不可下单；到期前 24h 产生通知；过期后状态自动 `expired` | BS-P1-02、BS-P0-11 | S |
| BS-P1-06 | 授信与账期校验 | `CreditTermsEngine` L3；`credit_limit` 仅字段 | 下单前校验额度/账期；客户档案显示可用额度；冻结拦截 | 超额下单被拒并给原因码；账期订单进入 AR；冻结客户不可下账期单 | BS-P0-01、BS-P0-13 | L |
| BS-P1-07 | AR 账龄与逾期 | 无账龄视图 | 买家应付/卖家应收账龄桶；逾期提醒；接线 `CreditTermsEngine` aging | 账龄桶（未到期/1-30/31-60/61-90/90+）准确；逾期触发通知；可导出 | BS-P1-06、BS-P0-11 | L |
| BS-P1-08 | 发票申请与开票管理 | 开票按钮无 href；`invoice` 表无页面 | 买家申请、卖家/财务开票、票面下载；接线 `InvoiceTaxEngine` 校验 | 申请→开票→下载闭环；税率/金额校验失败给原因；开票与订单/结算可追溯 | BS-P0-13 | L |
| BS-P1-09 | 质检报告与扫码验真 | `detail.php:62`"可扫码验真"未实现 | `qc_report` 关联列表/批次；`/verify/{code}` 公开验真页；详情页展示报告 | 报告可上传关联；验真页可查批次/结论/时间；伪造码提示不存在 | — | M |
| BS-P1-10 | 卖家库存/价格工作台 | `seller-listings.php` 只读；`PdoListingWriter.php:63` 硬编码 | 行内改价/改库存/下架/复制；批量改价；低库存预警；`listing_stock` 写入 | 改价后买家侧立即生效；库存改动有流水；低库存有预警；下架不出现在公开目录 | BS-P0-06 | L |
| BS-P1-11 | 阶梯价生效 | `listing_tier_price` 无写入；表单 tier 是静态 | 提报/改价写入阶梯价；详情页与报价按阶梯计算 | 数量跨档价格正确；与 `Pricing::quote` 口径一致；阶梯缺失时回落基础价 | BS-P1-10、BS-P0-01 | M |
| BS-P1-12 | 常购清单与一键复购 | 无 cart/收藏（grep 无结果） | `buyer_list`/`buyer_list_item` + `/list`；订单"再来一单" | 可加/删/改量；一键复用生成新订单草稿；清单可分享 | BS-P0-01 | M |
| BS-P1-13 | 补货/降价/替代订阅 | `SubscriptionEngine` L3 | `/account/subscriptions`；订阅物料 + 触发通知（库存恢复/降价/EOL） | 订阅可增删；触发产生通知；频率可配置（防打扰） | BS-P0-11 | M |
| BS-P1-14 | 工单运营台 | 045 只有用户侧；`PdoServiceTicketRepository::all/setStatus` 未用 | `/admin/support`：筛选/分派/回复/关闭/SLA 看板 | 运营可接待与关闭；超时标红；工单可关联订单/售后；SLA 达成率可见 | — | M |
| BS-P1-15 | 卖家申诉入口 | `grep 申诉` 仅运营端；仓储支持 appeals | `/seller/appeals`：对点评申诉、查看裁决 | 可提交申诉并带理由/凭证；状态可见；裁决结果通知卖家 | BS-P0-11 | S |
| BS-P1-16 | 替代料/缺料推荐 | `sc_alternative` 仅企业物料页用 | 详情页/询价页替代推荐（价差/交期差/引脚兼容） | 有替代时展示并按价差排序；一键加入询价；无替代时提示"可定制/找料" | — | M |
| BS-P1-17 | 企业采购审批流 | 仅物料申请签核（`040`），无采购单审批 | 泛化 `sc_material_approval` 为采购审批：申请人→审批人→下单 | 多级审批可配置；驳回需原因；审批通过可下单；全程审计 | BS-P0-01 | L |
| BS-P1-18 | 地址簿与发票抬头 | `address` 表存在无页面 | `/account/addresses`、`/account/invoice-profile`；结算页可选 | 增删改查 + 默认地址；下单自动带入；抬头与税号校验 | — | S |

### 9.3 P2 条目（14 条）

| ID | 条目 | 落点与复用 | 验收（Done） | 依赖 | 估点 |
|---|---|---|---|---|---|
| BS-P2-01 | 样品服务 | `/samples`：申请→审核→寄样→转订单；样品费可抵扣 | 样品单状态机；寄样产生运单；转订单可抵扣样品费 | BS-P0-06 | L |
| BS-P2-02 | 卖家经营看板 | `/seller/analytics`：曝光/询盘/报价/中标/履约/退货 | 指标口径与 §8 一致；数据来自真实表；可按周对比 | BS-P1-02、BS-P0-06 | L |
| BS-P2-03 | 选型助手 | 参数筛选 + 相似料推荐；接线 `EnterpriseSearchIndexer`（规模化时） | 按封装/电压/温度筛选；相似料 Top5 可解释 | BS-P1-16 | L |
| BS-P2-04 | 价格/库存历史曲线 | 价目快照表 + 详情页趋势图 | 记录每日价/库存；图表可交互；缺数据时明确"数据不足" | BS-P1-10 | M |
| BS-P2-05 | 分层权益 | 接线 `PartyTiering`；等级/权益页；权益在报价与结算生效 | 等级计算可复算；权益可配置；降级保护期生效 | BS-P0-13 | L |
| BS-P2-06 | 服务 SKU（质检/代采/仓配/贴片） | 服务商品表 + 下单 + 履约；复用订单链路 | 服务可下单、可计价、可开票；服务单与物料单可关联 | BS-P0-01、BS-P1-08 | XL |
| BS-P2-07 | 应收保理/提前回款 | 基于账龄与授信数据；先做资格与额度评估，资金端接持牌机构 | 合规评审通过；额度评估可解释；放款/回款台账平衡 | BS-P1-07 | XL |
| BS-P2-08 | ERP/API 双向对接 | 写端点 + Webhook + 重试；复用 `035` outbox/`036` inbox/`037` saga | 订单/库存/价格三类同步；失败重试与死信可见；对账一致 | BS-P0-01、BS-P1-10 | XL |
| BS-P2-09 | 多币种展示与报价 | 复用 `PricingEngine` 汇率能力；报价单显示币种 | 币种与汇率可配置；金额分位正确；结算仍单币种并明确提示 | BS-P1-04 | M |
| BS-P2-10 | SLA 服务包（加急/全检/专属 FAE） | 服务包定价 + 订单加购；与履约时效联动 | 服务包可购买；加急单在履约池有优先级；全检单自动生成质检任务 | BS-P1-09 | L |
| BS-P2-11 | 争议仲裁 | 立案/举证/裁决/执行；与工单、售后、信用联动 | 争议全流程可查；裁决结果影响信用/退款；超时自动升级 | BS-P0-10、BS-P1-14 | L |
| BS-P2-12 | 帮助中心/知识库 | 结构化 FAQ + 搜索 + 工单转知识 | 可搜索；工单解决后一键沉淀；文章可统计有用/无用 | BS-P1-14 | M |
| BS-P2-13 | 客户成功分派与健康度 | Key account 分派、健康度评分（下单/履约/售后/活跃） | 健康度可复算；分派可变更；预警触发跟进任务 | BS-P2-02 | L |
| BS-P2-14 | 质量/售后数据看板 | PPM、退货原因分布、赔付率、供应商质量对比 | 指标口径固定；可按品类/卖家/时间段切分；异常可下钻 | BS-P0-10 | M |

### 9.4 建议排序（关键路径）

```text
P0-01 订单落库
  ├→ P0-02 订单列表 → P0-03 结算页 → P0-04 支付
  │        └→ P0-06 发货 → P0-07 轨迹 → P0-08 收货 → P0-12 结算单 → P0-13 财务口径
  ├→ P0-09 售后 → P0-10 售后台
  ├→ P0-11 通知中心（可并行，越早越好：其他条目都依赖它触达）
  └→ P0-14 消息对象化 → P1-01 询价 → P1-02 报价台 → P1-03 比价授标 → P1-04/05
                                          └→ P1-06/07 账期 → P1-08 开票
P0-05 详情页动作（等 P1-01/P1-12 就绪后一次性接）
```

**并行建议（3 条泳道）**
- 泳道 A（交易）：P0-01 → 02 → 03 → 04 → 13 → 12
- 泳道 B（履约与售后）：P0-06 → 07 → 08 → 09 → 10
- 泳道 C（服务与触达）：P0-11 → 14 → P1-14 → P1-15 → P1-09

---

## 10. 风险与服务边界

| 风险 | 说明 | 应对 |
|---|---|---|
| **假闭环风险** | 页面看起来全会，实际一步不通；对外演示/访谈易失信 | 每个 P0 条目必须有"能走通一次真数据"的验收；禁止用 toast 冒充动作 |
| **重复建设风险** | 32 个引擎未接线，容易被新需求重写成第二套逻辑 | 需求评审第一问："现有哪个引擎/表能做？"；L3 清单作为接线台账 |
| **双写不一致** | 两套库存/两套订单并存，接错表就制造第三套真相 | 先做 §6.4 收敛，再接线 |
| **金额口径风险** | 页面硬编码金额与 `Pricing` 双口径，对账必出差异 | `Pricing` 唯一计算入口；金额变更必须过它 |
| **SLA 不可信** | 文案承诺 4h/48h/72h 但无计时 | 统一 `sla_policy` + `sla_timer`，先度量再承诺 |
| **合规风险** | 账期/保理/开票涉及金融与税务 | P2-07 前置合规评审；发票以税务规则为准；数据加密复用 `SecretBox` |
| **数据删除风险** | 售后/归档/清理可能触发删除 | 一律按 `docs/DATABASE-DELETE-POLICY.md` 人工确认；本报告与 Backlog 均不含删除动作 |
| **并发变更风险** | 调研期间仓库在改（`/support`、`045`） | 开发前重跑一次本报告的 §1.2 盘点，先对差异再排期 |

**服务边界（明确不承诺）**
- 不对买家承诺"全部型号现货"：无库存时给替代或询价，不虚构交期。
- 不对卖家承诺"必出单"：只承诺提报审核时效与流量规则透明。
- 不在 P0/P1 阶段承诺账期与金融：先积累履约数据，再授信。
- 不以 Demo 数据对外报价或披露财务（延续 `docs/BUSINESS-ALIGNMENT.md:83-85` 的 No-Go 结论）。

---

## 11. 附录：证据索引

### 11.1 本报告引用的一手文件

| 主题 | 文件 | 关键位置 |
|---|---|---|
| 路由/页面 | `app/Router.php` | 路由表（`/support` 于 21:59 新增）；仅 `/orders/{id}` 无列表 |
| 买家中心 | `views/pages/account.php` | `:15` 买家服务入口；`:37` 我的订单写死演示单；`:3` 订单来自 `DemoData` |
| 找料 | `views/pages/search.php` | `:7-10` 子串搜索；`:57-63` 静态筛选 chips |
| 详情/信任 | `views/pages/detail.php` | `:62` 检测报告随货；`:93`/`:211` 购买动作 toast；`:101` 质检文案；`:150-153` 商家回复 |
| BOM/报价 | `views/pages/bom.php`、`views/pages/quote.php` | `bom.php:31` 真实上传；`:41` 报价 toast；`quote.php:4` 全 DemoData |
| 订单 | `views/pages/order.php` | `:4` `OrderStore` 内存；`:16` 售后/客服无 href；`:36` 确认收货 toast |
| 卖家 | `views/pages/seller.php`、`seller-listings.php`、`seller-kyc.php` | `seller.php:60` 静态阶梯价；`seller-listings.php` 只读；`seller-kyc.php:48` 影像占位 |
| 结算 | `views/pages/settlement.php` | `:3` DemoData；`:9` 开票/导出无 href |
| 财务 | `views/pages/finance.php`、`app/Repository/PdoFinanceRepository.php` | `finance.php:10-18` 读库；`PdoFinanceRepository:26-96` 只读 `sales_order`/`settlement` |
| 消息 | `views/pages/messages.php` | `:52-55` 手填用户 ID；`:65` 轮询 |
| 通知缺失 | `framework/CuiHeader.php` | `:43-45` 头部只有头像 |
| 导航 | `framework/CuiSidebar.php` | `:80` 订单指向演示单 |
| 提报落库 | `app/Repository/PdoListingWriter.php` | `:63-64` 硬编码交期/成色/等级；不写阶梯价 |
| 工单 | `views/pages/support.php`、`app/Repository/PdoServiceTicketRepository.php` | SLA 2/8/24/72h；`all()`/`setStatus()` 无页面调用 |
| 跟单 | `views/pages/enterprise-followup.php`、`database/043_supply_followup.sql` | 阶段/SLA/自动通知 |
| 库存 | `views/pages/inventory.php`、`database/044_inventory_planning.sql` | 政策 + 5 档预测 |
| 支付 | `app/Repository/PdoSandboxPaymentRepository.php`、`views/pages/admin-payments.php` | 创建/捕获/退款/对账（沙箱） |
| 信用/点评 | `views/pages/admin-credits.php`、`database/008_reputation.sql` | 信用重算/点评审核/申诉（仅运营端） |

### 11.2 本报告引用的项目文档

| 文档 | 用途 |
|---|---|
| `docs/BUSINESS-ALIGNMENT.md` | `:48` SLA 只有文案无计时；`:83-85` 交易/财务 No-Go 边界 |
| `docs/AFTER-SALES-SYSTEM.md` | `:10.2` 售后表结构建议；`:14` 已知限制（无表、未接线）；`:792` 84 PASS |
| `docs/RFQ-SYSTEM.md` | `:405` 85 PASS；`:11-12` 流程边界与未做事项（多轮/数量拆分） |
| `docs/CREDIT-TERMS-SYSTEM.md` | `:7` 定位与硬边界；`:347` 测试 |
| `docs/LOGISTICS-SYSTEM.md` | `:150-196` SLA 与异常停留口径 |
| `docs/SUPPLY-CHAIN-GAP-ANALYSIS.md` | `:63-79` 缺口清单（库存/售后/审批/MRP） |
| `docs/DOMAIN-ROADMAP.md` | `:15` 已交付引擎与测试数 |
| `docs/COMMERCIAL-SCALE-BLUEPRINT.md` | 规模化服务与门户规划（S2 可交易） |
| `docs/PARTY-TIERING.md`、`SUPPLIER-QUALIFICATION.md`、`GENERAL-LEDGER.md`、`INVENTORY-VALUATION.md` | L3 引擎的商业口径与映射边界 |
| `docs/DATABASE-DELETE-POLICY.md` | 任何清理/归档动作的前置流程 |

### 11.3 本报告的局限

1. **未连库**：所有"表有数据/无数据"结论来自代码读写痕迹，不等于线上库实测；`DB-STATUS.md` 的 139 表为 11-24 快照。
2. **未跑测试**：测试规模引用文档自述（如 85 PASS / 84 PASS），不是本次执行结果。
3. **并发变更**：调研窗口内 `/support`、`045`、`account.php` 正在变更，§1.2 中工单相关条目按 22:00 快照。
4. **未做用户访谈**：断点优先级依据"代码可验证的阻断"排序，不是真实用户声量排序；建议 P0 排期前补 5 个买家 + 5 个卖家的 30 分钟访谈，校准 §4 的影响等级。
5. **外部对标不含数据**：§5 只做服务形态归纳，不含任何平台的具体费率、时效或份额数据，落地前需自行调研目标客群的实际服务预期。
