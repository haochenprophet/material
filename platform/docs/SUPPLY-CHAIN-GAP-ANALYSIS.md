# 供需 / 全物料平台 · 差距分析（SUPPLY-CHAIN GAP ANALYSIS）

> 审计对象：`E:\patent-sys\material\platform`。**只读审计**；除本文件外未修改/删除任何文件。
> 基线：git `98333a0`，`VERSION=0.85.0`，`RELEASE=git-ai-test-v0.85.0`，审计时间 2026-11-25（Asia/Shanghai）。
> 依据：`database/*.sql`、`database/generated/mats_platform_next2/001–006`、`app/`、`views/pages/`、`tests/`、`docs/DB-STATUS.md`、`docs/TEST-MATRIX.md`、`docs/RISK-REGISTER.md`。
> 审计期间并发落地首切片（已 git add、未 commit）：`016_supply_chain_core.sql`、`SupplyChainService.php`、`PdoSupplyChainRepository.php`、`tests/supply-chain.php`、`views/pages/{projects,supply-chain}.php`，以及并行文档 `docs/SUPPLY-CHAIN-{BLUEPRINT,TEST-PLAN,PROGRAM-STATUS}.md`。第 1–3 节描述已提交基线 + 已存在的 007–015 增量；第 4 节基于该切片给出收敛建议，第 5 节记录审计时点的集成缺口。

## 1. 现有模块 / Schema

### 1.1 数据库（MySQL `mats_platform_next2`，93 表）
运行库 = `database/generated/mats_platform_next2/001–006`（77 表）+ 增量 `007–015`（+16 表）。`database/dev-schema.sql` 只有 3 张 SQLite 开发表（`materials` / `orders` / `order_lines`），不是生产 schema。

| 来源 | 表 | 用途 |
|---|---|---|
| 001_master（27） | user, user_identity, org, role, permission, role_permission, org_member, verification, address, category, attr_def, attr_option, uom, brand, manufacturer, package, material, material_attr, material_alias, material_substitute, material_attachment, supplier, supplier_material, event_log, outbox, idempotency_key, audit_log | 身份/组织/主数据/供应商/事件审计 |
| 002_inventory（8） | warehouse, location, stock_lot, stock_txn, stock_balance, stock_reservation, stocktake, stocktake_line | 库存台账（PHP 未写入） |
| 003_listing（8） | store, listing, listing_media, listing_tier_price, listing_stock, listing_review, qc_task, qc_report | 店铺/提报/质检 |
| 004_bom_trade（30） | project, bom, bom_line, bom_upload, match_run, match_result, supplier_offer, quote, quote_line, sales_order, sales_order_line, order_split, contract, payment, payment_split, refund, shipment, receipt, invoice, ledger_account, ledger_entry, commission_rule, settlement, settlement_line, payout, reconciliation, promotion_campaign, ad_slot, ad_event, ad_bill | BOM/交易/履约/结算/推流 |
| 005 / 005b（4） | stg_materiel, stg_bill, stg_constitute, stg_order | 旧库迁移暂存 |
| 007_commerce（3） | material_provenance, material_comment, merchant_profile | 来源追溯/评论/商家档案 |
| 008_reputation（6） | material_review, material_credit, merchant_credit, credit_event, review_reply, review_appeal | 点评/信用/申诉 |
| 009_merchant_kyc（1） | merchant_kyc | 商家认证 |
| 011_sandbox_payment（3） | sandbox_payment, sandbox_payment_split, sandbox_refund | 沙箱支付/分账/退款 |
| 013_api_auth（2） | api_token, api_rate_limit | API token/限流 |
| 015_legacy_parts（1） | legacy_part | 旧 Greatwall CIS 料号（约 25k 行） |
| 010 / 012 / 014 | ALTER：material_attachment 软删、commission_rule 版本、material 品类键 | 增量列/索引 |

- 基线合计 93 表（`docs/DB-STATUS.md` 实测；`tests/db-live.php:55` 断言 `=== 93`）。**代码真正读写的约 31 张表**：listing/material/store/warehouse/location/merchant_*/material_review|credit|comment|provenance|attachment、legacy_part、audit_log、idempotency_key、api_token/api_rate_limit、sandbox_*、commission_rule、legacy/review、user/role/org/org_member/permission。
- `stock_*`、`bom*`、`quote*`、`sales_order*`、`qc_*`、`settlement*`、`ledger_entry`、`supplier*`、`project` 等只存在于 DB，PHP 层无写入（grep `app/` 仅有 `warehouse`/`location`/`audit_log`/`idempotency_key` 等少量引用）；应用默认仍走 `DemoData`（`CATALOG_SOURCE`/`AUTH_SOURCE` 开关，见 `CatalogRepositoryFactory`、`Auth::source`）。

### 1.2 领域类（`app/Domain/`，基线 23 个；新增 1 个）
- 规则/计算/查询：`Pricing`、`BomCsvParser`、`BomMatcher`、`CommissionCalculator`、`CreditScoring`、`CreditHistory`、`ReviewPolicy`、`FieldMapping`、`MaterialCategory`、`LegacyPartClassifier`、`CatalogDetailPresenter`、`StateMachine`、`MigrationRunner`、`SqlMigrationInspector`。
- 内存编排（不落库）：`OrderService`、`OrderStore`、`OrderPresenter`、`PaymentService`、`PaymentCallbackService`、`LedgerService`、`ReconciliationService`、`SettlementService`、`IdempotencyStore`。
- 新增（并发落地）：`SupplyChainService`（项目/需求/收货/预留/领料/退料/检验编排；当前业务校验与事务在仓储中）。

### 1.3 仓储（`app/Repository/`，基线 22 个；新增 1 个）
listing/目录：`PdoListingRepository`、`PdoListingWriter`、`PdoListingReview`、`PdoSellerListingRepository`、`PdoCategoryCatalogRepository`、`PdoStoreRepository`、`PdoLegacyPartRepository`、`CatalogRepositoryFactory`、`PdoMaterialRepository`（dev SQLite）。
信用/商家：`PdoReviewRepository`、`PdoCreditRepository`、`PdoMerchantKycRepository`、`PdoCommerceRepository`（provenance/comment/profile）、`PdoMaterialImageRepository`。
交易/权限：`PdoOrderRepository`（dev SQLite）、`PdoSandboxPaymentRepository`、`PdoCommissionRuleRepository`、`PdoAuthRepository`、`ApiTokenRepository`。
接口：`MaterialRepository`、`OrderRepository`、`DemoMaterialRepository`。
新增：`PdoSupplyChainRepository`（8 张 `sc_*` 表的 PDO/SQLite 适配）。

### 1.4 路由 / 视图 / 测试
- `app/Router.php`：36 个 GET 页面路由 + `/health` + 25 个 POST 分支（点评/审核/KYC/支付/佣金/API token/listing 提报/BOM 上传/登录）；写操作统一 CSRF + `Auth::can(...)`。新增 2 条：`/projects`、`/supply-chain`（审计开始时尚未接线，后由 lead 加入）。
- `app/Api.php`：13 个 `/api/v1/*` 端点，统一 `{data,meta,error}` 信封；`ApiAuth` Bearer + `ApiRateLimiter`（`API_REQUIRE_TOKEN=1` 启用）。
- `views/pages/`：35 个页面；`framework/` 9 个 Cui 类 + `framework/components/` 17 个组件；四端布局（buyer/seller/admin/ops/pda/auth）。
- `tests/`：53 个已跟踪测试（离线约 48 + DB live 4）；`docs/TEST-MATRIX.md` 记录约 328 断言、`bin/verify.php` 382 PASS、`bin/release-check.php` 约 54 项、`tests/run.php` 31 PASS。
- 新增（并发落地）：`/projects`、`/supply-chain` 两个演示视图 + `tests/supply-chain.php`（SQLite 内存 16 PASS；CLI 守卫已补）。按 `docs/SUPPLY-CHAIN-TEST-PLAN.md` 的模板，后续套件需保留 CLI 守卫、`check()`/`throws()` 与 `exit($fail > 0 ? 1 : 0)` 约定。

## 2. 可复用资产

| 资产 | 可复用点 | 限制 |
|---|---|---|
| 物料/目录 | material, listing, category, uom, brand, manufacturer, package, material_attachment；`PdoListingRepository`/`PdoCategoryCatalogRepository`/`PdoStoreRepository`；`CuiProductCard`/详情/商城页 | 页面默认 DemoData；DB 仅 1 条测试 listing（R7） |
| 品类/旧库 | `config/category-pages.php`（24 类）、`MaterialCategory`、`legacy_part` + `PdoLegacyPartRepository`（分页/搜索/CSV/API）、`LegacyPartClassifier` | 旧库仅有分类/描述/封装，无库存/成本/供应商 |
| BOM | `BomCsvParser`（中英文表头、≤500 行/1MB）、`BomMatcher`（最低总成本）、`BomUploadService` + `LocalStorage`；bom/bom_line/bom_upload/match_run/match_result 表已建 | 仅内存结果，不写 match_*；无 BOM 版本/ECO/借用料 |
| 订单/支付/结算 | `Pricing`（报价/寄售/节省）、`OrderService`/`SettlementService`/`PaymentService`/`LedgerService`/`CommissionCalculator`、`StateMachine`（6 实体）、sandbox 支付仓储、commission 版本化 | 订单/支付/结算均为内存对象；sales_order*/payment/settlement 表未落库 |
| 商家/KYC/信用 | store, merchant_profile, merchant_kyc, merchant_credit, material_credit, review_*；`PdoStoreRepository`/`PdoMerchantKycRepository`/`PdoCreditRepository`/`MerchantContext` | 无供应商准入/评分卡；商家与供应商是两套概念 |
| API/认证/权限 | `Api` 信封、`ApiAuth`/`ApiRateLimiter`/api_token/api_rate_limit、`Auth`（demo/db）、`LoginThrottle`、`Rbac`、CSRF、CSP/安全响应头 | 角色仅 buyer/seller/qc/finance/admin；无 warehouse/planner/enterprise-buyer 权限点 |
| UI/多端 | 26 个 Cui 类、35 页面、四套 layout、PDA 大按钮/扫描交互、响应式 CSS（手机/平板/桌面/PDA） | BOM/QC/PDA 为演示；无报表/BI/大屏 |
| 数据/运维 | `Database` 懒连接、`idempotency_key`/`IdempotencyStore`、`audit_log`（listing/review 已写）、`event_log`/`outbox`（有表未用）、`MigrationRunner`/`SqlMigrationInspector`/`schema-rebuild`、`db-backup`/`healthcheck`/`verify`/`release-check`/manifest | 无迁移版本表；应用未切 DSN（R6） |

## 3. 缺口清单（对照目标域）

| 能力 | 现状（文件/表） | 缺口 |
|---|---|---|
| 需求/RFQ | `sc_demand`（016，未提交）；`quote`/`quote_line`/`supplier_offer`（004，无代码）；`BomMatcher`（内存） | RFQ 询价单/邀请供应商/多轮回价/比价/授标；需求归集与预测；需求↔BOM/订单/项目关联；需求状态机持久化 |
| 供应商/采购 | `supplier`/`supplier_material`（001，无代码）、`supplier_offer`（004） | 准入/资质/评分卡/绩效；PR 请购、PO 采购单、到货、补货、委外；采购审批与三单匹配（无 purchase_order/receipt 采购表） |
| 库存台账/预留 | `stock_lot`/`stock_txn`/`stock_balance`/`stock_reservation`/`stocktake`（002，PHP 未用）；`warehouse`/`location` 只读；`sc_inventory_lot`/`txn`（016） | 两套库存模型并存；入库/出库/调拨/报废单据；批次成本层/移动加权；预留过期与释放；盘点过账；库存与订单/WO 的关联 |
| 入/出库/领退料 | `receipt`（004，销售收货）；`sc_material_issue`（016 领/退） | 采购入库单、销售出库单、调拨单、报废单；条码/PDA 实过账；库存事务统一编号与打印 |
| IQC/质量 | `qc_task`/`qc_report`（003，仅 listing QC，`listing_id NOT NULL`）；`sc_inspection`（016，IQC/IPQC/FQC/OQC 记录） | 来料检验绑定 PO/批次；抽样方案/AQL、不良代码、CAPA/8D、让步接收、复检；质检与库存 hold 联动；无 inspection 状态机（仅 `qc_task` 在 `StateMachine`） |
| 生产工单 | `sc_production_order`/`sc_material_issue`（016，未提交） | BOM 展开/工艺路线/工作中心/排产/报工/良率/返工；生产状态机；工单↔销售订单/项目联动 |
| 项目/NPI/IPD | `project`/`bom`（004，无代码）；`sc_project`/`sc_project_event`（016） | Gate 定义、必交付物、评审审批；项目↔物料↔BOM↔需求↔工单↔成本；里程碑/风险/任务（现仅事件流） |
| 成本 | `stock_lot.unit_cost`、`listing.price`、`Pricing`、`LedgerService`、`sc_inventory_lot.unit_cost` | 标准成本/实际成本/差异/项目核销/毛利；`ledger_entry`/`settlement` 未落库；成本中心/费用分摊；成本回写 |
| MRP | 无 | BOM 展开、毛/净需求、采购建议、交期倒排、替代料、产能校验、缺料预警 |
| 审批 | `listing_review`、`merchant_kyc`、`review_appeal`、`review_appeal` 为专用审核；`review_appeal`（008） | 通用审批流（模板/节点/会签/委托/超时）；审批与状态机/审计绑定；NPI Gate 与采购/生产放行审批 |
| 审计 | `audit_log`（仅 listing/review 写入）、`event_log`/`outbox`（有表未用）、`idempotency_key` | 需求→收货→IQC→领料→完工→成本全链路事件；前后值/actor/request_id；不可篡改与导出；库存/成本变更审计 |
| 订单履约/售后 | `sales_order*`/`shipment`/`receipt`/`invoice`（004，无代码）；after_sales 状态机有、表无 | 发货/物流轨迹/签收/退货入库/退款回补库存；发票/对账仅沙箱演示 |
| 数据/BI/多端 | `/health`、manifest、verify/release-check；PDA 演示页 | KPI/看板/指标表、告警；手机/平板/PDA/大屏真实数据；离线同步与冲突合并 |

## 4. 推荐第一条垂直切片（与 016 对齐）

范围：**NPI 项目 → 需求 → 收料 → IQC → 批次库存 → 预留 → 生产工单/领料 → 退料 → 项目时间线与成本汇总**。已在 `database/016_supply_chain_core.sql` 落 8 表，本文件不新增表。

### 4.1 Schema（8 表上限，已存在）
| 表 | 关键列 | 说明 |
|---|---|---|
| sc_project | code UK, project_type(npi/ipd/trade/internal), stage, status, owner, customer, target_cost, start_date, target_date, metadata | 项目/NPI/IPD 主表 |
| sc_project_event | project_id FK, event_type, title, event_at, actor, status, ref_type/ref_id, payload | 只追加时间线 |
| sc_demand | project_id FK, material_part, material_name, quantity, need_date, source, status(open→…→closed) | 项目需求行 |
| sc_inventory_lot | project_id, material_part, warehouse, lot_no, quantity, reserved, unit_cost, status(available/quarantine/blocked/scrapped)，UK(part,warehouse,lot_no) | 批次+预留+成本 |
| sc_inventory_txn | lot_id FK, project_id, txn_type(receive/reserve/release/issue/return/adjust/scrap), quantity, ref_type/ref_id, idempotency_key UK | 唯一库存流水事实源 |
| sc_inspection | lot_id FK, project_id, inspection_type(IQC/IPQC/FQC/OQC), quantity, result(pending/pass/fail/concession), inspector, defect_code | 检验记录 |
| sc_production_order | project_id FK, code UK, material_part, quantity, status(draft→…), planned_start/end | 生产工单 |
| sc_material_issue | production_order_id FK, lot_id FK, issue_type(issue/return), quantity, idempotency_key UK, operator | 领料/退料 |

建议仅改列不改表数：`sc_project` 增 `bom_id`/`gate`（或复用 `metadata`），`sc_demand`/`sc_inventory_lot` 预留 `material_id BIGINT`（后续 FK `material(id)`），`sc_inventory_txn` 增 `unit_cost` 快照。8 表之外的内容（供应商、PO、MRP、成本）留到后续批次。

### 4.2 领域服务（4 个，从现有 `SupplyChainService` 拆分）
1. `ProjectTimelineService`：`openProject` / `advanceStage`（Gate 校验）/ `appendEvent` / `timeline`；项目编码与阶段合法性在此校验。
2. `DemandService`：`addDemand` / `coverage(projectId)`（需求 − 库存 − 在途）→ 缺口清单/状态流转。
3. `InventoryService`：`receive` → `reserve` → `issueToProduction` → `returnFromProduction`；维护 `quantity/reserved/unit_cost` 不变量、幂等与事务（把现仓储里的规则上移）。
4. `QualityService`：`inspect`（IQC/IPQC/FQC/OQC）、`disposition`（pass/fail/concession→available/quarantine/scrap）、异常计数与复检。
`PdoSupplyChainRepository` 保留为纯持久化适配器；`SupplyChainService` 可保留为聚合门面（dashboard），不再承载业务规则。

### 4.3 路由（3 条）
- `GET /projects`：项目列表 + 时间线（现有 `views/pages/projects.php` 改为读 service，去掉硬编码 KPI）。
- `GET /supply-chain`（或 `/projects/{id}`）：驾驶舱：需求/库存/预留/检验/工单（现有视图改数据源）。
- `POST /projects/{id}/demand`：新建需求；CSRF + `project.edit` 权限 + 写 `audit_log` + 303。等价方案：`POST /api/v1/supply-chain/demand`（复用 `ApiAuth('write')` 信封），**二选一，不双开写入口**。
需同步：`Router.php` 路由 `permission` 键、`Rbac::PERMISSIONS` 增 `project.view/project.edit`（`seller`/`buyer`/`qc` 只读，`admin` 通配）。

### 4.4 测试（2 个文件）
1. `tests/supply-chain.php`（已存在，16 PASS）：扩展为 4 服务域测试——数量守恒、成本、幂等重复、库存不足、超量退料拒绝、IQC fail→quarantine；SQLite 内存 schema 必须与 016 列对齐。
2. `tests/supply-chain-http.php`（新增）：CLI dispatch Router——未登录 302、无 `project.edit` 403、缺 CSRF 403、happy path 200/303、`audit_log` 恰 1 行、重复幂等键不重复扣减；无 `DB_USER` 时 SKIP。
另需**更新而非新增**：`tests/db-live.php`（93→101 表）、`tests/migration-extended.php`（9→10 增量文件）、`bin/schema-rebuild.php`（`addFiles` 加 016、修 `$tables === 92`）、`bin/verify.php`（必需文件/路由烟测/类清单）、`bin/release-check.php`（checks 加 supply-chain）、`docs/TEST-MATRIX.md`。

### 4.5 业务流与不变量
```text
立项(NPI) → 需求行 → 收货(receive, idem) → IQC(pass→available / fail→quarantine)
→ 预留(reserve) → 生产工单 → 领料(issue，扣 quantity+reserved) → 退料(return，回 quantity)
→ 完工/项目汇总(需求 vs 库存 vs 成本 vs 不良) → 事件写 sc_project_event + audit_log
```
- 数量守恒：Σreceive − Σissue + Σreturn = lot.quantity；`reserved ≤ quantity`；领料前必须预留；退料累计 ≤ 领料累计。
- 金额：unit_cost×qty 用 DECIMAL/整数分；SQLite REAL 只允许测试用 0.01 误差。
- 幂等：每笔库存事务 `idempotency_key` UNIQUE；重复请求返回原结果或明确业务异常，不重复扣减。
- 追溯：`sc_project_event` + `audit_log`（actor、request_id、前后值）只追加。

## 5. 风险 / 冲突（SQLite/MySQL 测试与部署）

### 5.1 硬编码测试/脚本（加表加文件必改）
| 位置 | 现状 | 影响 |
|---|---|---|
| `tests/db-live.php:55` | `tables === 93` | 016 后应 101，否则 live 测试 FAIL |
| `bin/schema-rebuild.php:24` | `$addFiles` 无 016；:75 打印 expected 93 | 重建库不含新表 |
| `bin/schema-rebuild.php:84` | `exit($tables === 92 ? 0 : 1)` 与 :75 的 93 自相矛盾 | 重建脚本必 FAIL（历史遗留） |
| `tests/migration-extended.php:24,33` | 固定 007–015 共 9 文件、无 DROP/DELETE | 016 未被审计；需改 10 |
| `bin/verify.php:58,348,365` | 必需文件/类/路由烟测清单 | 新增文件/路由不在清单 |
| `bin/release-check.php:72` | 已加入 `supply_chain`；无 http/迁移相关新套件 | 后续切片测试仍未进门禁 |
| `docs/TEST-MATRIX.md` / `docs/DB-STATUS.md` | 51 文件/93 表 | 与现状漂移（实际 54 测试文件、93→101 表） |
| `manifest.json`（`bin/snapshot.php` 生成） | 全文件 SHA-256 | 审计收尾时 `verify` = 381 PASS / 1 FAIL（manifest SHA-256: 2）；最终改动后必须重跑 snapshot 并复跑到 0 FAIL |

### 5.2 SQLite/MySQL 双轨
- 007–016 全为 MySQL 8 专有 DDL（AUTO_INCREMENT / ENUM / JSON / InnoDB / FULLTEXT ngram / CHECK / ON UPDATE）；SQLite 不能执行迁移，54 个测试里约 20 个手写 SQLite schema → 新表需在测试里再写一遍，易漂移。
- `PdoOrderRepository` 用 `ON CONFLICT(...) DO UPDATE`（SQLite 语法），MySQL 会报错；当前只被 SQLite 测试使用。
- 金额 `DECIMAL(18,4)` vs SQLite `REAL`；`utf8mb4_0900_ai_ci` vs TEXT 排序差异。
- `config/database.php` 仅 MySQL DSN；`Database::configured()` 以 `DB_USER` 是否为空判断；Web 无 SQLite 路径，测试直接 new PDO。

### 5.3 一致性与并发
- `PdoSupplyChainRepository` 每个写方法**无条件** `beginTransaction()`；若在外层事务（订单/批处理）中调用会抛 “already active transaction”。应复用 `PdoListingWriter:32` 的 `$own = !$pdo->inTransaction()` 模式或 savepoint。
- 幂等为 check-then-act（`txnExists` 再插入 UNIQUE）：并发重复会抛 PDOException 而非业务异常；无 `SELECT ... FOR UPDATE` / 乐观版本列。
- `returnFromProduction` 未校验累计退料 ≤ 累计领料；`issue` 要求 `reserved >= qty`（必须先预留），与“直接领用”场景冲突。
- 016 的 `sc_inventory_*` 与 002 的 `stock_*` 并存 → 两套台账/余额/成本，月结无法闭合。必须声明 `sc_*` 仅为项目域首切片，或把 002 表降级为汇总/汇报层。
- `project`（004）与 `sc_project`（016）两套项目主表，且 BOM 未挂到 `sc_project` → 需求无法从 BOM 展开，需尽早定主数据归属。

### 5.4 部署/环境约束
- PHP 8.4.3 CLI / MySQL 8.0.28（`docs/BASELINE.md`；生产要求 ≥8.2）；无 Composer，`app/bootstrap.php` 手写 autoload → 新类只能放既有目录（Domain/Repository/Infra/Security/Storage）。
- Nginx `root` 只指向 `platform/public`；`storage/` 不在 public；独立 vhost，不覆盖旧站点；禁 mod_php；上传 ≤12m，BOM ≤1MB/500 行（`deploy/nginx.conf.example`）。
- DSN/账号只从 env；只允许 `mats*` 库名（`MigrationRunner`/`tests/db-live` 校验）；禁止 `materiel`。旧 `material/` 与 `.git` 不动（verify 第 7 段检查）。
- 未关闭 P0：真实支付/分账（R4）、45 表字段映射（R5）、应用未切 DSN（R6）、无监控（R11/R12）、无对象存储/病毒扫描（R8）；真机矩阵未跑（R9）。

### 5.5 审计收尾时工作区（合并前必须处理）
- 首切片已 `git add`（Router、CuiHeader、CuiSidebar、app.css/app.source.css + 新迁移/服务/仓储/测试/视图/文档）；仅本审计文档未跟踪。共享文件写入需先锁定写域。
- 审计中曾出现 `framework/CuiHeader.php:11` / `framework/CuiSidebar.php:23` 字面量 `\n` 导致 PHP 语法错误与 500 页面；已被 lead 修复。当前 `php bin/verify.php` = **381 PASS / 1 FAIL（manifest SHA-256: 2）**——发布前重跑 `bin/snapshot.php` 并复跑 verify 到 0 FAIL。
- `bin/verify.php` 在异常处理器路径下**仍可能以退出码 0 结束**（审计中已复现一次），门禁会漏报；建议在 exception handler 末尾补 `exit(1)`，并在 release-check 后再人工查看 PASS/FAIL 行。
- 新路由 `/projects`、`/supply-chain` 未带 `permission` 键（未登录也可看演示页）；写操作前必须补 `project.view/project.edit` 权限点。
- 新视图 KPI 为硬编码演示数字（100/85/10、¥212.5K 等），未调用 service；接线后删除。
- `tests/supply-chain.php` 已补 CLI 守卫；`tests/db-live.php`、`tests/migration-extended.php`、`bin/schema-rebuild.php`、`bin/verify.php` 尚未纳入 016（见 5.1），需在切片合并提交前同步。

## 6. 证据与复现命令
```powershell
git -C E:\patent-sys\material log --oneline -1      # 98333a0（基线）
php material\platform\bin\verify.php                # 审计收尾 381 PASS / 1 FAIL（manifest SHA-256: 2）
php material\platform\tests\run.php                 # 31 PASS / 0 FAIL
php material\platform\tests\supply-chain.php        # 16 PASS / 0 FAIL（SQLite 内存）
php material\platform\bin\migration-audit.php       # 001–006 共 77 唯一表
# DB live（只读，需 DB_USER/DB_PASS，库名限 mats*）：
php material\platform\tests\db-live.php             # 断言 93 表
```

结论：现有平台是**可用的交易/目录 UI + 财务公式 + 商家/信用/API 外围**；制造/供应链（需求、供应商采购、库存单据、IQC、生产、MRP、成本、NPI Gate、通用审批）基本为绿地。首切片方向正确（8 表 + 4 服务 + 3 路由 + 2 测试），关键风险是测试/脚本硬编码、SQLite/MySQL 双轨、双库存/双项目模型、事务与幂等实现，以及 manifest/验证清单未同步、演示页未接 service。切片合并前按 §5.1/§5.5 逐项收口。
