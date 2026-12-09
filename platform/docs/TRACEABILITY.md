# 需求 → 代码 → 验证 追溯矩阵

状态：DONE = 已实现并有验证；PARTIAL = UI 已实现、后端待接；BACKLOG = 未实现。

| 需求 ID | 需求 | 路由 | 页面/模板 | UI class / 组件 | 验证 | 状态 |
|---|---|---|---|---|---|---|
| REQ-UI-001 | 设计令牌/组件库 | `/ui` | `views/pages/ui.php` | `CuiTheme`, `CuiButton`, `CuiBadge`, `CuiField` | `verify.php` 组件断言 + `/ui` 200 | DONE |
| REQ-UI-002 | 一套代码适配手机/平板/桌面 | 全站 | `CuiLayout` | `app.css` 断点 980/760/420 | 1440/500 截图；320 规则 | DONE |
| REQ-UI-003 | 首页/搜索 | `/`, `/search` | `home.php`, `search.php` | `CuiPageHeader`, `CuiChips`, `CuiProductCard` | HTTP 200 + 搜索过滤 | DONE |
| REQ-UI-004 | 物料详情/阶梯价/质检 | `/p/{id}` | `detail.php` | `CuiTable`, `CuiBadge`, `CuiButton` | `/p/p1` 200；静态表 | DONE |
| REQ-UI-005 | BOM 上传/匹配 | `/bom` | `bom.php` | `CuiMatchCard`, `CuiStat` | `/bom` 200 | PARTIAL（上传/解析后端待接） |
| REQ-UI-006 | 报价/订单/履约 | `/bom/{id}`, `/orders/{id}` | `quote.php`, `order.php` | `CuiTable`, `CuiBadge` | 200；金额/时间线渲染 | PARTIAL（支付/物流待接） |
| REQ-UI-007 | 卖家提报向导 | `/seller`, `/seller/listings/new` | `seller.php` | `CuiStepper`, `CuiField`, `CuiUploader` | 200；表单/预览 | PARTIAL（保存/审核待接） |
| REQ-UI-008 | 质检任务/报告 | `/qc/{id}` | `qc.php` | `CuiQcItem`, `CuiUploader` | 200；通过/不通过/N/A | PARTIAL（报告入库待接） |
| REQ-UI-009 | 仓储 PDA | `/ops/pick/{id}` | `pda.php` | `CuiButton`, `CuiIcon` | 200；深色/大按钮 | PARTIAL（离线同步待接） |
| REQ-UI-010 | 运营后台/结算 | `/admin/orders`, `/seller/settlements` | `admin.php`, `settlement.php` | `CuiKpi`, `CuiTable` | 200；表格→卡片 | PARTIAL（权限/导出待接） |
| REQ-UI-011 | 登录/CSRF | `/login` | `login.php` | `CuiField`, `Cui::csrfField` | GET 200；POST 校验 | DONE（演示账号库未接） |
| REQ-TRACE-001 | 版本/清单/回溯 | `/trace` | `trace.php` | `CuiTable`, `CuiStat` | manifest 校验 | DONE |
| REQ-TRACE-002 | 发布快照/回滚 | — | `docs/ROLLBACK.md` | `snapshot.php` | release 可旁路启动 | DONE |
| REQ-TEST-001 | 自检/冒烟 | — | `bin/verify.php` | — | 语法/文件/路由/组件 | DONE |
| REQ-SEC-001 | 输出转义/CSRF/CSP | 全站 | `CuiHtml`, `bootstrap` | `Cui::csrf` | 转义/CSRF 断言 | DONE（CSP 基础） |
| REQ-PERF-001 | 性能预算 | 全站 | `app.css` | 无外部 JS/CSS | 资源体积检查 | DONE |
| REQ-BIZ-001 | 寄售为主模型 | 首页/详情/卖家 | 文案/字段 | — | 与 v1.2 对齐 | PARTIAL（合同/结算后端） |
| REQ-BIZ-002 | 六流合一 | 订单/结算 | timeline/ledger 文案 | — | 页面覆盖 | BACKLOG（账本/对账后端） |
| REQ-DOM-001 | 状态机 | — | `app/Domain/StateMachine.php` | `StateMachine` | `tests/run.php` 10 条 | DONE |
| REQ-DOM-002 | 报价/佣金/节省 | 报价/订单 | `app/Domain/Pricing.php` | `Pricing` | `tests/run.php` 10 条 | DONE |
| REQ-DOM-003 | BOM 成本匹配 | BOM/报价 | `app/Domain/BomMatcher.php` | `BomMatcher` | `tests/run.php` 6 条 | DONE |
| REQ-DOC-001 | 商业/财务/运营对齐 | — | `docs/BUSINESS-ALIGNMENT.md` | — | 人工复核 | DONE |
| REQ-DOC-002 | 闭环报告 | — | `docs/CLOSURE-REPORT.md` | — | 人工复核 | DONE |
| REQ-API-001 | 只读物料/订单 API | `/api/v1/*` | `app/Api.php` | `Api`, `DemoData` | `tests/api.php` 16 条 | DONE |
| REQ-API-002 | 报价/匹配 API | `/api/v1/quotes`, `/api/v1/bom/match` | `app/Api.php` | `Pricing`, `BomMatcher` | HTTP POST + tests | DONE |
| REQ-OPS-001 | 10 小时检查点 | — | `bin/checkpoint.php` | — | checkpoint JSON | DONE |
| REQ-OPS-002 | 10 小时计划 | — | `docs/10H-PLAN.md` | — | 人工复核 | DONE |
| REQ-DATA-001 | 数据层骨架 | — | `app/Infra/Database.php` | `Database` | `tests/db.php` 7 条 | PARTIAL（无 PDO 仓储/迁移） |
| REQ-DATA-002 | 仓储接口 | — | `app/Repository/MaterialRepository.php` | `MaterialRepository`, `DemoMaterialRepository` | `tests/db.php` | DONE |
| REQ-AUTH-001 | 登录/会话/CSRF | `/login` | `app/Security/Auth.php` | `Auth` | `tests/auth.php` 23 条 | DONE（演示账号） |
| REQ-AUTH-002 | 角色权限矩阵 | 全站路由 | `app/Security/Rbac.php` | `Rbac` | `tests/auth.php` + 403 测试 | DONE |
| REQ-AUTH-003 | 路由保护 | 订单/卖家/质检/后台 | `app/Router.php` | `Auth::can` | admin 200 / seller 403 | DONE |
| REQ-BOM-001 | BOM CSV 解析 | `/api/v1/bom/parse` | `app/Domain/BomCsvParser.php` | `BomCsvParser` | `tests/bom.php` 11 条 | DONE |
| REQ-BOM-002 | BOM 解析错误明细 | API | `app/Api.php` | `Api::fail(details)` | `tests/api.php` | DONE |
| REQ-UP-001 | BOM 文件上传 | `/bom/upload` | `app/Storage/BomUploadService.php` | `BomUploadService`, `CuiFileDrop` | `tests/upload.php` 10 条 | DONE |
| REQ-UP-002 | 本地存储抽象 | API | `app/Storage/LocalStorage.php` | `Storage`, `LocalStorage` | `tests/upload.php` | DONE（未接对象存储） |
| REQ-DATA-003 | PDO 仓储 | — | `app/Repository/PdoMaterialRepository.php` | `PdoMaterialRepository` | `tests/pdo.php` 9 条 | DONE（开发表映射） |
| REQ-E2E-001 | HTTP E2E | — | `tests/e2e.php` | — | 登录→上传→报价→下单→结算→trace 17 条 | DONE |
| REQ-UI-012 | 订单页接服务数据 | `/orders/{id}` | `app/Domain/OrderPresenter.php` | `OrderStore`, `OrderPresenter` | `tests/order-presenter.php` 9 条 | DONE（会话级） |
| REQ-DB-001 | 真实库只读检查 | `bin/db-status.php` | `docs/DB-STATUS.md` | — | `tests/db-live.php` 6 条 | DONE（本机） |
| REQ-DB-002 | listing/material 映射 | — | `app/Repository/PdoListingRepository.php` | `PdoListingRepository` | `tests/listing-repo.php` 9 条 | DONE（只读） |
| REQ-DB-003 | DB→HTML 目录开关 | `/` | `app/Repository/CatalogRepositoryFactory.php` | `CatalogRepositoryFactory` | 8095 首页 + `tests/listing-repo-live.php` 5 条 | DONE（本机） |
| REQ-DB-004 | DB 详情页 | `/p/{id}` | `app/Domain/CatalogDetailPresenter.php` | `CatalogDetailPresenter` | `tests/catalog-detail.php` 6 条 | DONE（本机） |
| REQ-PERF-002 | 前端预算 | — | `tests/perf.php` | — | 6 条 | DONE |
| REQ-SEC-002 | 前端安全基线 | — | `tests/security.php` | — | 12 条 | DONE（演示） |
| REQ-REL-001 | 一键发布检查 | `bin/release-check.php` | `docs/RELEASE-CHECKLIST.md` | — | 23 项全部 PASS | DONE |
| REQ-ACC-001 | 切片验收/风险 | — | `docs/ACCEPTANCE.md` | — | 人工复核 | DONE |
| REQ-STATUS-001 | 只读状态汇总 | `bin/status.php` | `docs/STATUS.md` | — | 实测 77 表/7 listing | DONE |
| REQ-EVID-001 | 测试矩阵/旧代码完整性 | — | `docs/TEST-MATRIX.md` | — | 29 文件 / git 只读复核 | DONE |
| REQ-UI-003 | 桌面/500 视觉复核 | `/` `/p/p1` `/bom` `/pda` `/login` | `docs/UI-QA.md` | — | 12 张截图 | DONE（本地） |
| REQ-LIST-008 | 卖家提报状态列表 | `/seller/listings` | `PdoSellerListingRepository` | — | `tests/seller-listings.php` 7 条 + 8095 | DONE（本机） |
| REQ-CLOSE-001 | 10 小时复盘 | — | `docs/10H-REVIEW.md` | — | 人工复核 | DONE |
| REQ-PLAN-002 | 20:00 计划检查点 | — | `docs/10H-PLAN.md` | — | checkpoint 全 0 | DONE |
| REQ-DEPLOY-001 | 生产部署配置 | — | `deploy/nginx.conf.example` | — | `tests/deploy.php` 7 条 | DONE（样例，未上线） |
| REQ-AUTH-004 | DB 账号登录 | `/login` | `app/Repository/PdoAuthRepository.php` | `PdoAuthRepository` | `tests/auth-db.php` 8 条 + live 3 条 | DONE（本机） |
| REQ-AUTH-005 | 登录限流 | `/login` | `app/Security/LoginThrottle.php` | `LoginThrottle` | `tests/throttle.php` 7 条 | DONE（会话级） |
| REQ-LIST-001 | 卖家提报写入 | `/seller/listings` | `app/Repository/PdoListingWriter.php` | `PdoListingWriter` | `tests/listing-writer.php` 8 条 | DONE（本机 DB） |
| REQ-LIST-002 | 公开目录只列 listed | `/` | `PdoListingRepository` | — | `tests/listing-repo.php` 10 条 | DONE |
| REQ-LIST-003 | 运营审核上架 | `/admin/listings` | `app/Repository/PdoListingReview.php` | `PdoListingReview` | `tests/listing-review.php` 7 条 + 8095 | DONE（本机） |
| REQ-LIST-004 | 审核审计/驳回 | `/admin/listings/{id}/reject` | `PdoListingReview` | — | `tests/listing-review.php` 10 条 + 8095 | DONE（本机） |
| REQ-LIST-005 | 审核人身份 | `/admin/listings` | `Auth::id` + `PdoListingReview` | — | reviewer_id=2/actor_id=2（8096） | DONE（DB auth） |
| REQ-LIST-006 | 提报幂等/事务 | `/seller/listings` | `PdoListingWriter` | — | `tests/listing-writer.php` 11 条 + UI 重放 | DONE（本机） |
| REQ-LIST-007 | 提报提交审计 | `/seller/listings` | `PdoListingWriter` | — | `tests/listing-writer.php` 14 条 + listing 7 | DONE（本机） |
| REQ-TRADE-001 | 订单服务 | `/api/v1/orders` | `app/Domain/OrderService.php` | `OrderService` | `tests/trade.php` 17 条 | DONE（内存） |
| REQ-TRADE-002 | 结算服务 | `/api/v1/settlements/preview` | `app/Domain/SettlementService.php` | `SettlementService` | `tests/trade.php` | DONE（内存） |
| REQ-FIN-001 | 支付状态 | — | `app/Domain/PaymentService.php` | `PaymentService` | `tests/finance.php` 21 条 | DONE（内存） |
| REQ-FIN-002 | 复式记账 | — | `app/Domain/LedgerService.php` | `LedgerService` | `tests/finance.php` | DONE（内存） |
| REQ-PERSIST-001 | 订单持久化 | — | `app/Repository/PdoOrderRepository.php` | `OrderRepository`, `PdoOrderRepository` | `tests/order-repo.php` 11 条 | DONE（开发表） |
| REQ-FIN-003 | 支付回调/幂等 | — | `app/Domain/PaymentCallbackService.php` | `PaymentCallbackService`, `IdempotencyStore` | `tests/payment-callback.php` 15 条 | DONE（内存） |
| REQ-FIN-004 | 对账 | — | `app/Domain/ReconciliationService.php` | `ReconciliationService` | `tests/payment-callback.php` | DONE（内存） |
| REQ-MIG-001 | 45 表迁移审计 | — | `app/Domain/SqlMigrationInspector.php` | `SqlMigrationInspector` | `tests/migration.php` 8 条 | DONE（只读） |
| REQ-MIG-002 | 本地迁移演练 | — | `docs/MIGRATION-REHEARSAL.md` | — | 77 表/种子/旧库 13 表 | DONE（本机 mats） |
| REQ-MIG-003 | 目标库 SQL 生成 | — | `app/Domain/MigrationRunner.php` | `MigrationRunner` | `tests/migration-runner.php` 9 条 | DONE（未执行） |
| REQ-MIG-004 | 目标库执行 | `bin/migration-run.php` | `docs/MIGRATION-EXECUTION.md` | — | `mats_platform_next2` 77 表 | DONE（本机） |

## 业务流程映射

| 流程 | 已有页面 | 后端状态 |
|---|---|---|
| F1 寄售入驻/协议 | 卖家工作台 | 未接合同/KYC |
| F2 提报→审核→质检→上架 | 提报向导、质检 | 未接状态机/入库 |
| F3 BOM→匹配→报价 | BOM、报价 | 未接 Excel 解析/匹配 |
| F4 下单→支付→履约 | 订单 | 未接支付/分账/物流 |
| F5 结算→发票→对账 | 结算 | 未接账本/发票 |
| F6 退货/售后 | 订单入口 | 未接售后状态机 |
| F7 推流/会员 | 无 | BACKLOG |
| F8 开发者 API | `/health`、`/trace` | 只有只读健康检查 |

| REQ-REV-001 | 物料点评/评分 | `/p/{id}` | `PdoReviewRepository` | `CreditScoring` | `tests/credit.php` 9 + live 16 | DONE（本机） |
| REQ-CREDIT-001 | 商家信用/等级 | `/admin/credits` | `PdoCreditRepository` | `CreditScoring` | `tests/reputation-live.php` 16 | DONE（本机） |
| REQ-SHOP-001 | 商家商城/管理 | `/shops` `/shop/{slug}` | `PdoStoreRepository` | — | `tests/storefront.php` 8 + 200 | DONE（本机） |
| REQ-COMMENT-001 | 评论树 | `/p/{id}#comments` | `PdoCommerceRepository` | — | `tests/comment-tree.php` 7 | DONE（本机） |
| REQ-REVIEW-002 | 商家回复/评分分布 | `/reviews/{id}/reply` | `PdoReviewRepository` | — | `tests/review-reply.php` 6 | DONE（本机） |
| REQ-REVIEW-003 | 一单一评/防刷 | `/p/{id}/reviews` | `ReviewPolicy` | — | `tests/review-policy.php` 9 | DONE（本机） |
| REQ-REVIEW-004 | 审核/申诉/审计 | `/admin/credits` | `PdoReviewRepository` | — | `tests/review-moderation.php` 9 | DONE（本机） |
| REQ-CREDIT-002 | 信用历史/曲线 | `/p/{id}` `/shop/{slug}` | `CreditHistory` | — | `tests/credit-history.php` 6 | DONE（本机） |
| REQ-KYC-001 | 商家入驻/KYC | `/seller/kyc` `/admin/kyc` | `PdoMerchantKycRepository` | — | `tests/merchant-kyc.php` 9 + live | DONE（本机） |
| REQ-IMAGE-001 | 物料图片上传/主图/软删 | `/seller/images` | `ImageUploadService` | — | `tests/image-upload.php` 8 | DONE（本机） |
| REQ-ISOLATION-001 | 商家数据隔离 | `/seller/*` | `MerchantContext` | — | `tests/data-isolation.php` 8 | DONE（本机） |
| REQ-MAP-001 | 旧 33 列映射 | — | `FieldMapping` | — | `tests/field-mapping.php` 9 + audit | DONE（本机） |
| REQ-PAY-001 | 沙箱支付/分账/退款/对账 | `/admin/payments` | `PdoSandboxPaymentRepository` | — | `tests/payment-sandbox.php` 10 + 8095 | DONE（沙箱） |
| REQ-COMMISSION-001 | 佣金规则版本化/试算 | `/admin/commission` | `PdoCommissionRuleRepository` | — | `tests/commission.php` 11 | DONE（本机） |
| REQ-API-001 | API token/scope/限流 | `/api/v1/*` | `ApiAuth` | — | `tests/api-auth.php` 11 + live | DONE（本机） |
| REQ-A11Y-001 | 无障碍/性能基线 | `/` `/login` | `tests/a11y.php` | — | 10 条 + 报告 | DONE（静态） |
| REQ-OPS-001 | 健康检查/备份 | `bin/healthcheck.php` | `bin/db-backup.php` | — | 11 条部署测试 + 162KB 备份 | DONE（本机） |
| REQ-MIG-002 | 007–013 重建 92 表 | `bin/schema-rebuild.php` | — | — | 12 条测试 + 新库 92 表 | DONE（本机） |
| REQ-REG-001 | 全链路回归 | `tests/regression.php` | — | — | 18 条 PASS | DONE（本机） |
| REQ-CLOSE-002 | 队列 Q01–Q16 收口 | `TASK-QUEUE.md` | `CLOSURE-REPORT.md` | — | 无 PENDING | DONE |
| REQ-CAT-001 | 13 品类页/500 任务 | `/category/{slug}` | `PdoCategoryCatalogRepository` | `014_category_catalog.sql` | `tests/category-pages.php` 15 + 392/500 | DONE（基础） |
| REQ-RND-001 | 研发项目管理/阶段门 | `/rnd`、`/rnd/projects`、`/rnd/projects/{id}` | `RndDeliveryEngine` | `127_rnd_management.sql` | `tests/rnd-domain.php` + `tests/rnd-pages.php` | DONE（v1） |
| REQ-RND-002 | 需求池与状态机 | `/rnd/requirements` | `RndDeliveryEngine` | `sc_rnd_requirement` | `rnd-domain` 迁移/非法迁移用例 | DONE（v1） |
| REQ-RND-003 | 缺陷闭环与发布就绪 | `/rnd/defects`、`/rnd/releases` | `RndDeliveryEngine` | `sc_rnd_defect` / `sc_rnd_release` | `rnd-domain` readiness 用例 | DONE（v1） |
| REQ-RND-004 | 迭代与研发度量 | `/rnd/iterations`、`/rnd/metrics` | `RndDeliveryEngine` | `sc_rnd_iteration` | `rnd-domain` metrics 用例 | DONE（v1） |
| REQ-RND-005 | 研发数据持久化 | 全部 `/rnd/*` 写操作 | `PdoRndRepository` | `127_rnd_management.sql` | `tests/rnd-repository.php`（SQLite） | DONE（本机） |
| REQ-RND-006 | 四行业全生命周期程序域 | `/rnd/programs`、`/rnd/programs/{id}` | `RndProgramEngine` | `128_rnd_enterprise.sql` | `tests/rnd-program-domain.php` 143 PASS | DONE（v2） |
| REQ-RND-007 | 16 研发职能矩阵 | `/rnd/disciplines` | `RndProgramEngine` / `RndIndustryTemplates` | `sc_rnd_program_discipline` | `rnd-program-domain` 矩阵/覆盖率用例 | DONE（v2） |
| REQ-RND-008 | 阶段门签核与推进 | `/rnd/programs/{id}` 门禁面板 | `RndProgramEngine::gateReadiness` | `sc_rnd_program_review` | `rnd-program-domain` 签核/推进用例 | DONE（v2） |
| REQ-RND-009 | 商业模型/物料系统融合 | `/rnd/integration`、程序详情融合面板 | `RndIntegrationService` | 只读既有 8 表 | `tests/rnd-v2-integration.php` | DONE（v2） |
| REQ-RND-010 | 主菜单企业级研发入口 | 顶部「研发管理」 | `CuiHeader`/`CuiSidebar` | — | `rnd-program-pages` 菜单断言 | DONE（v2） |
| REQ-RND-011 | 笔记本 ODM Final Design Item | `/rnd/final-items`、程序详情 | `RndProgramEngine` | `129_rnd_final_item.sql` | `rnd-program-domain/repository` + 页面测试 | DONE（v2.1） |
| REQ-RND-012 | ODM 清单与 BOM/FT/CA/文件融合 | `/rnd/integration`、程序详情融合面板 | `RndIntegrationService` / evidence_ref | 只读既有表 | `rnd-v2-integration` + 文档映射 | DONE（v2.1） |
| REQ-NPI-001 | 全球多公司画像适配 | `/laptop-npi/templates` | `LaptopNpiTemplates::PROFILES` | `sc_laptop_npi_template` | `laptop-npi-domain/pages` | DONE（v3.0） |
| REQ-NPI-002 | 全生命周期阶段门 | `/laptop-npi/programs/{id}` | `LaptopNpiEngine::gateReadiness` | `sc_laptop_npi_stage/check` | `laptop-npi-domain/repository` | DONE（v3.0） |
| REQ-NPI-003 | 七工作流就绪 | `/laptop-npi/readiness` | `LaptopNpiEngine::workstreamReadiness` | `sc_laptop_npi_check/task/risk` | `laptop-npi-pages` | DONE（v3.0） |
| REQ-NPI-004 | 任务/风险/决策系统 | 项目工作台 | 引擎状态机 | `sc_laptop_npi_task/risk/decision` | `laptop-npi-domain/repository` | DONE（v3.0） |
| REQ-NPI-005 | 全球合规矩阵 | 模板中心/项目 | `COMPLIANCE`/`PLATFORM_CERTS` | 只读模板 | `laptop-npi-pages` | DONE（v3.0） |
| REQ-NPI-006 | 研发/供应链/制造/商务/服务融合 | `/laptop-npi/integration` | 只读聚合 | 既有业务表 | `laptop-npi-integration` | DONE（v3.0） |
| REQ-NPI-007 | 指导能力/SOP | 知识库/工作台指导 | `guidance()` + playbook | — | `laptop-npi-page` | DONE（v3.0） |
| REQ-NPI-008 | 全球适配/多语言/权限 | 全模块 | RBAC npi.* | i18n/locale | verify/i18n | DONE（v3.0） |
| REQ-EXC-001 | 乔布斯理念萃取 | `docs/JOBS-PRINCIPLES-RND.md` | 24 条 PI + 五透镜 | — | 文档审计 | DONE（迭代1） |
| REQ-EXC-002 | 组合专注/WIP/Kill-Defer | `/rnd/excellence` | `RndExcellenceEngine::focusPortfolio` | 演示数据（迭代2持久化） | domain/page | DONE（迭代1） |
| REQ-EXC-003 | DRI/Vision/Craft/Demo/Claim 阻断 | `/rnd/excellence` | 引擎评分与 guidance | 演示数据 | domain/QA | DONE（迭代1） |
| REQ-EXC-004 | 评审日历/Ship/学习 | `/rnd/excellence` | reviewCalendar/shipReadiness | 演示数据 | domain/QA | DONE（迭代1） |
| REQ-EXC-005 | 优化方案与开发计划 | `docs/RND-EXCELLENCE-OPTIMIZATION.md` | 1→5 迭代 | — | 目标校验 | DONE（迭代1） |
| REQ-EXC-006 | 卓越评估持久化 | `/rnd/excellence` 维护表单 | `PdoRndExcellenceRepository` | `131_rnd_excellence.sql` | repository 42 + DB E2E 7 | DONE（迭代2） |
| REQ-EXC-007 | Kill/Defer 组合决策 | 组合专注维护表单 | `PdoRndExcellenceRepository` focus | `sc_rnd_excellence_focus` | repository/DB E2E | DONE（迭代2） |
| REQ-EXC-008 | 评审日历维护 | `/rnd/excellence` 评审表单 | `PdoRndExcellenceRepository` review | `sc_rnd_excellence_review` | integration 28 | DONE（迭代3） |
| REQ-EXC-009 | 卓越门禁联动 | `rnd-program-detail` 面板 + R&D decide guard | Router/RndExcellencePageData | — | integration SQLite E2E | DONE（迭代3） |
| REQ-EXC-010 | 未评估/等级/门禁聚合 | 页面/`gateBlockers` | RndExcellenceEngine | — | domain 128 + integration | DONE（迭代4） |
| REQ-EXC-011 | 评审状态全链路 | 评审状态维护表单 | repo/engine/PageData | `sc_rnd_excellence_review.status` | pages/integration | DONE（迭代4） |
| REQ-EXC-012 | DRI 深度（阶段/检查/任务/风险/决策） | 评估表单/DRI 矩阵 | RndExcellenceEngine/repo | `dri_json` | domain 143/repo 51 | DONE（迭代5） |
| REQ-EXC-013 | NPI 卓越守卫 | NPI decide guard | Router/PageData | project_id 映射 | NPI integration | DONE（迭代5） |
| REQ-EXC-014 | 24 PI 可度量/覆盖 | `/rnd/excellence` PI 覆盖区 | RndExcellenceEngine::principleCoverage | — | domain 162/pages 62 | DONE（迭代6） |
| REQ-EXC-015 | 旧版 131 部署升级 | `bin/rnd-excellence-upgrade-dri.php` | ALTER ADD COLUMN 幂等 | 131 存量库 | 静态/lint | DONE（迭代6） |
| REQ-EXC-016 | 卓越操作审计留痕 | 操作审计区 | `PdoRndExcellenceRepository::events` | `sc_rnd_excellence_event` | repo 69/pages 62 | DONE（迭代7） |
| REQ-EXC-017 | 卓越运营手册 | `docs/RND-EXCELLENCE-OPERATIONS.md` | 权限/流程/人工 PI/门禁/部署 | — | 文档评审 | DONE（迭代7） |
| REQ-EXC-018 | 发布前最终审计/收口 | `docs/JOBS-RND-SYSTEM-SUMMARY.md` + 审计报告迭代8 | verify/release-check 冻结复跑 | — | GO-WITH-RISKS P0/P1=0 | DONE（迭代8） |
| REQ-EXC-019 | 密级可见性 | 工作台/详情页脱敏 | PageData secrecy* / Router secret 守卫 | `secrecy` 列 | pages 78/contract 61/integration 59 | DONE（迭代9，V9-1 关闭） |
| REQ-EXC-020 | 部署健康检查 | `bin/rnd-excellence-healthcheck.php` | 4 表/列只读检查 | 部署环境 | SQLite PASS 13/0 | DONE（迭代10） |
| REQ-EXC-021 | 目标验收清单 | `docs/JOBS-RND-ACCEPTANCE-CHECKLIST.md` | 目标 1→5 证据索引 | — | 文档/发布前清单 | DONE（迭代11） |
| REQ-EXC-022 | NPI 重复映射治理 | NPI decide guard | project_id 多映射 fail-closed | — | integration（QA） | DONE（迭代11） |
| REQ-EXC-023 | 密级能力化 | PageData/Router | `rnd.excellence.secret` 能力 | RBAC 通配符 | pages/contract/integration | DONE（迭代12） |
| REQ-EXC-024 | 映射治理预检 | `bin/rnd-excellence-healthcheck.php` | project_id 重复 WARN | — | 健康检查 | DONE（迭代12） |
| REQ-EXC-025 | 24 PI 实现追踪 | `docs/JOBS-PRINCIPLES-TRACEABILITY.md` | 理念→字段→规则→测试 | — | 文档评审 | DONE（迭代13） |
| REQ-EXC-026 | project_id 防重前置 | R&D 程序创建 Guard | 占用即拒绝 | `sc_rnd_program.project_id` | integration（QA） | DONE（迭代14） |
| REQ-EXC-027 | 增量审计收口 | `RND-EXCELLENCE-ARCHITECTURE-REVIEW.md` 迭代15章 | P0/P1=0、P3 关闭/登记 | — | 审计报告/矩阵 | DONE（迭代15） |
| REQ-EXC-028 | project_id 唯一索引治理 | `database/132_rnd_program_project_unique.sql` | 清理重复后可选唯一索引 | `sc_rnd_program` | healthcheck WARN/PASS | DONE（迭代16，待DBA） |
| REQ-EXC-029 | 健康检查索引校验 | `bin/rnd-excellence-healthcheck.php` | assessment/event 关键索引 WARN | — | SQLite 17/0、缺索引 WARN | DONE（迭代17） |
| REQ-EXC-030 | 发布就绪包 | `docs/RND-EXCELLENCE-RELEASE-READINESS.md` | 发布身份/证据/DBA步骤/回滚/签署 | — | 文档评审 | DONE（迭代18） |
| REQ-EXC-031 | 审计事件防篡改 | event prev/row hash + verifyEventChain | SHA-256 链/legacy 兼容 | `prev_hash/row_hash` | repo 81/healthcheck | DONE（迭代20） |
| REQ-EXC-032 | 数据一致性健康检查 | `bin/rnd-excellence-healthcheck.php` | JSON/secrecy/哈希长度校验 | — | SQLite PASS 24/0 | DONE（迭代21） |
| REQ-EXC-033 | 健康检查 JSON/自动监控 | `bin/rnd-excellence-healthcheck.php --json` | JSON + 退出码 | — | SKIP JSON 实测 | DONE（迭代24） |
| REQ-EXC-034 | RD 职能矩阵工作事项 | `RndFunctionMatrixEngine` + `134` + 仓储 | 12 职能/状态/关键/交付物 | `sc_rnd_function_item` | function-matrix 26 / repo 28 | DONE（1000 轮迭代 2–8） |
| REQ-EXC-035 | 研发财务快照与健康度 | `financeSummary` + `sc_rnd_finance_snapshot` | 预算/实耗/预测/毛利/burn | `hardware`/finance | pages 26 / repo 28 | DONE（1000 轮迭代 2–8） |
| REQ-EXC-036 | 产品概念聚合与门禁 | `conceptReadiness`/`conceptGateBlockers` | 9 职能/关键特性/ready | `sc_rnd_concept_feature` | pages 26 / NPI 38 | DONE（1000 轮迭代 2–10） |
| REQ-EXC-037 | 笔电硬件 6 门禁 payload | 135 + `hardwareReadiness` | 取舍/原型/热/电池/SKU/可维修 | `assessment.hardware_json` | repo 83 / pages 26 | DONE（1000 轮迭代 11–12） |
| REQ-EXC-038 | 134/135 升级与健康检查 | `bin/rnd-function-matrix-upgrade.php` + healthcheck | 双驱动/幂等/巡检 | 134/135 | upgrade 11 / SQLite 实测 | DONE（1000 轮迭代 5） |
| REQ-EXC-039 | NPI 三合一门禁 | Router `npiGateBlockers`/`conceptGateBlockers` | 卓越+概念+硬件 | — | integration 62 / NPI 38 | DONE（1000 轮迭代 10） |
| REQ-EXC-040 | PMO 周报导出 | `weeklyReport`/`weeklyMarkdown` + GET report(.json) | Markdown/JSON + rnd.view | — | pages 30 / i18n 0 | DONE（1000 轮迭代 15–16） |
| REQ-EXC-041 | 硬件门禁审计 | `hardware_saved` 事件（通过数/阻断数/持续负载/可维修/模块化） | SHA-256 哈希链 | assessment/hardware | pages 36 | DONE（1000 轮迭代 21） |
| REQ-EXC-042 | 审计 payload 脱敏 | `sanitizeEventPayload` 敏感键 redacted/长文本截断/8000 字节上限 | 不落 token/password/secret | event.payload | repo 85 | DONE（1000 轮迭代 23） |
| REQ-EXC-043 | 重复录入提示 | `duplicateItemGroups`/`duplicateFeatureGroups` + 面板 | 按程序+职能+标题分组，仅提示不删除 | 134 两表 | repo 31 / pages 41 | DONE（1000 轮迭代 24） |
| REQ-EXC-044 | 财务预警 | `financeSummary.alerts`（超预算/实耗超/毛利薄/缺预算/承诺超） | error/warning 分级 + 状态 | finance snapshot | function-matrix 33 / pages 42 | DONE（1000 轮迭代 25） |
| REQ-EXC-045 | NPI 门禁只读预览 | `RndGatePreview` + NPI 详情面板 | 卓越/硬件/概念计数 + 映射告警 | 134/135/assessment | gate-preview 11 | DONE（1000 轮迭代 26） |
| REQ-EXC-046 | 预览可解释性 | `hardware_failed_keys` + 面板明细 | 门禁键粒度、无敏感文本 | hardware gates | gate-preview 13 | DONE（1000 轮迭代 27） |
| REQ-EXC-047 | 研发驾驶舱四联卡 | `rnd-portfolio-pulse` + `/rnd` 挂载 | 覆盖/硬件/概念/财务 + 周报链接 | 134/135/assessment | pages 45 | DONE（1000 轮迭代 28） |
| REQ-EXC-048 | 只读下一步行动 | `nextActionsFromData` Top 5 + 页面清单 | P1/P2 优先级、不自动执行 | matrix/concept/hardware/finance | pages 49 | DONE（1000 轮迭代 29） |
| REQ-EXC-049 | 工作事项状态流转 | `ITEM_TRANSITIONS` + `updateItemStatus` + `item_status_changed` | 终态不回退、审计哈希链 | sc_rnd_function_item/event | repo 34 / pages 52 | DONE（1000 轮迭代 30） |
| REQ-EXC-050 | 概念特性状态流转 | `FEATURE_TRANSITIONS` + `updateFeatureStatus` + `feature_status_changed` | 终态不回退、审计哈希链 | sc_rnd_concept_feature/event | repo 38 / pages 55 | DONE（1000 轮迭代 31） |
| REQ-EXC-051 | 财务快照趋势 | `financeHistory` + `financeTrendFromHistory` + 面板 | 最新−最旧 Δ/方向，append-only | sc_rnd_finance_snapshot | repo 40 / pages 60 | DONE（1000 轮迭代 32） |
| REQ-EXC-052 | NPI 决策审计 | `npi_gate_decision` / `npi_gate_blocked` 事件 | 决策/拦截原因、三类阻断计数 | NPI/R&D event | gate-preview 17 | DONE（1000 轮迭代 33） |
| REQ-EXC-053 | 决策审计可视化 | `RndGatePreview.decision_audit_rows` + NPI 详情表 | 最近 5 条、摘要不含敏感正文 | NPI event | gate-preview 20 | DONE（1000 轮迭代 34） |
| REQ-EXC-054 | 治理周会一页式周报 | weeklyReport/Markdown 增失败键/趋势/行动/NPI 决策 | 只读、无中文正文 | 134/135/event | weekly-contract 19 | DONE（1000 轮迭代 35） |
| REQ-EXC-055 | 治理周会 SOP | `docs/RND-GOVERNANCE-WEEKLY-SOP.md` | 20 分钟议程/行动规则/134-135 回滚复核 | — | pages 78 | DONE（1000 轮迭代 36） |
| REQ-EXC-056 | 技术债审计与审计提取修复 | `auditRowsFromEvents` + `docs/RND-TECH-DEBT-AUDIT.md` | 三类审计互不截断、待办分级 | event | pages 62 | DONE（1000 轮迭代 37） |
| REQ-EXC-057 | PageData DB 路径测试 | `tests/rnd-pagedata-db.php` inline SQLite | 审计/趋势/重复/周报真实 DB | 134/135/event | pagedata-db 13 | DONE（1000 轮迭代 38） |
| REQ-EXC-058 | 按程序过滤 | `data(?programId)` + 面板 GET 过滤 | 事项/特性/硬件/重复/财务/趋势同步过滤 | 134/135/assessment | pagedata-db 18 / pages 63 | DONE（1000 轮迭代 39） |
| REQ-EXC-059 | 请求内读缓存 | `data()` 静态缓存 + `clearDataCache()` | 同请求复用、不跨请求陈旧 | 134/135/event | pagedata-db 21 | DONE（1000 轮迭代 40） |
| REQ-EXC-060 | 矩阵授权方案 | `docs/RND-MATRIX-AUTHZ-PLAN.md` + 契约测试 | A/B/C 选项、决策问题、本轮不改行为 | — | authz-plan 9 | DONE（1000 轮迭代 41） |
| REQ-EXC-061 | 中期发布准备度复核 | `docs/RND-RELEASE-READINESS-REVIEW.md` | 证据/缺口/发布前清单/暂不 bump 决策 | — | pages 81 | DONE（1000 轮迭代 42） |
| REQ-EXC-062 | 变更影响只读分析 | `impactOfChange` + 面板 Impact preview | 前后/差值、模拟不写库 | 134 事项/特性 | matrix 38 / pages 65 / pagedata 23 | DONE（1000 轮迭代 43） |
| REQ-EXC-063 | 状态变更审计含预期影响 | 状态事件写 `impact_allowed`/`impact_delta` | 审计可回答预期影响 | event payload | pages 66 | DONE（1000 轮迭代 44） |
| REQ-EXC-064 | 审计差值可视化 | 事项/特性最近变更表增 Score Δ/Coverage Δ | 不查 JSON 即可看影响 | event payload | pages 68 | DONE（1000 轮迭代 45） |
| REQ-EXC-065 | 后半程路线图 | `docs/RND-PROGRAM-ROADMAP.md` | 已交付/缺口/主题配比/检查点 | — | pages 82 | DONE（1000 轮迭代 46） |
| REQ-EXC-066 | 研究增量 v3 | S13–S16 + 原则 10–11 + 审计 v3 | 可维修寿命/法规口径分层、caveat | — | pages 83 | DONE（1000 轮迭代 47） |
| REQ-EXC-067 | 服务寿命/法规口径门禁 | `spare_parts_years`/`manual_available`/`key_modules_replaceable`/`regulatory_scope` | 旧 payload 兼容、存在即校验 | hardware payload | hardware 35 / pages 69 | DONE（1000 轮迭代 48） |
| REQ-EXC-068 | 服务寿命可视化 | 硬件表列 + NPI 预览摘要 | 备件/手册/模块/法规状态可见 | hardware payload | gate-preview 22 / pages 70 | DONE（1000 轮迭代 49） |
| REQ-EXC-069 | 50 轮需求审计 | `docs/RND-REQUIREMENT-AUDIT-50.md` + `tests/rnd-requirement-audit.php` | 连续/完成标记/路径存在 | — | requirement-audit 7 | DONE（1000 轮迭代 50） |
| REQ-EXC-070 | NPI 门禁行动清单 | `action_items` + NPI 详情“Suggested gate evidence” | 失败键→证据建议，只读 | hardware/concept/excellence | gate-preview 25 | DONE（1000 轮迭代 51） |
| REQ-EXC-071 | 财务建议排序 | `financeActionItems` + 面板建议列表 | error 优先、最多 5、只读 | finance alerts | pages 74 | DONE（1000 轮迭代 52） |
| REQ-EXC-072 | 周报财务建议 | `weeklyReport.finance_actions` + Markdown 章节 | 会前材料自带处置清单 | finance alerts | weekly-contract 21 | DONE（1000 轮迭代 53） |
| REQ-EXC-073 | NPI 阶段证据焦点 | `npi-stage-evidence-focus` 组件 | 必需/状态排序 Top8、只读 | NPI checks | gate-preview 28 | DONE（1000 轮迭代 54） |
| REQ-EXC-074 | 上轮卡点展示 | `blocked_by`/`hardware_failed_keys` + `last_blocked` | 评审先看历史卡点，不泄 reason | NPI event | gate-preview 31 | DONE（1000 轮迭代 55） |
| REQ-EXC-075 | 测试边界提取 | `tests/support/router_slice.php` | 替代固定 substr，防代码增长误报 | — | NPI integration 39 / excellence 62 | DONE（1000 轮迭代 56） |
| REQ-EXC-076 | 顺序断言防静默通过 | `router_has_ordered` | 锚点缺失即 false，不比较 false 位置 | — | gate 31 / NPI 39 | DONE（1000 轮迭代 57） |
| REQ-EXC-077 | 发布清单完整性 | `release-manifest-audit` + 审计报告 | 目录递归覆盖 manifest、关键文件哈希 | manifest | manifest-audit 7 | DONE（1000 轮迭代 58） |
| REQ-EXC-078 | 财务快照一致性诊断 | `financeConsistency` + 趋势诊断列 | 预算突变/预测骤降/实耗回退 WARN，只读 | finance snapshot | pages 79 / pagedata 25 | DONE（1000 轮迭代 59） |
| REQ-EXC-079 | 交付物缺口 owner 建议 | `ownerSuggestionsFromItems` + 面板只读表 | 复用现有 owner，不写回 | 134 事项 | pages 83 | DONE（1000 轮迭代 60） |
| REQ-EXC-080 | 概念证据动作清单 | `featureActionsFromFeatures` + 面板只读表 | 缺证据/阻断→建议补证/降级/放弃 | 134 特性 | pages 87 / pagedata 26 | DONE（1000 轮迭代 61） |
| REQ-EXC-081 | 硬件 payload 预发校验器 | `bin/rnd-hardware-validate.php` | 文件/stdin、`--json`、0/1/2 退出码 | hardware payload | validate 7 | DONE（1000 轮迭代 62） |
| REQ-EXC-082 | 财务快照离线校验器 | `bin/rnd-finance-validate.php` | 单快照/history、一致性/趋势、0/1/2 | finance snapshot | validate 7 | DONE（1000 轮迭代 63） |
| REQ-EXC-083 | 校验器样例与预发清单 | `docs/fixtures/*.example.json` + 运营手册 | 样例 exit 0、文档引用完整 | fixtures | fixtures 8 | DONE（1000 轮迭代 64） |
| REQ-EXC-084 | NPI preflight JSON | `/laptop-npi/programs/{id}/preflight.json` | npi.view、只读摘要、离线命令 | NPI/R&D preview | gate-preview 33 | DONE（1000 轮迭代 65） |
| REQ-EXC-085 | 研究增量 v4 | S17–S19 + 原则 12 + 审计 v4 | 电池可更换 2027 截止日、法务 caveat | — | pages 85 | DONE（1000 轮迭代 66） |
| REQ-EXC-086 | 电池可更换结构化门禁 | `battery_replaceable_by_user`/`battery_applies_date`/`battery_exception_note` | 显式 yes/no+日期，no 需例外备注 | hardware payload | hardware 39 / pages 88 | DONE（1000 轮迭代 67） |
| REQ-EXC-087 | 电池可更换可视化 | 硬件表 Battery user/Applies + NPI 预览摘要 + 样例 | 只读显示 yes/no/unset 与适用日 | hardware payload | pages 89 / gate 34 / fixtures 9 | DONE（1000 轮迭代 68） |
| REQ-EXC-088 | 阶段证据逾期优先 | `npi-stage-evidence-focus` 逾期/必需/Due 排序 | 只读高亮逾期，不改 NPI 流程 | NPI checks | gate 35 | DONE（1000 轮迭代 69） |
| REQ-EXC-089 | 新能力入口可达性 | `docs/RND-ENTRYPOINT-AUDIT-70.md` + 卓越页直达 | 矩阵/周报入口，无逻辑变更 | — | pages 91 | DONE（1000 轮迭代 70） |
| REQ-EXC-090 | 70 轮发布复核 v2 | `docs/RND-RELEASE-READINESS-REVIEW-70.md` | 证据/缺口/决策，暂不 bump | — | pages 92 | DONE（1000 轮迭代 71） |
| REQ-EXC-091 | 决策↔审计一致性 | `decisionConsistencyFromRows` + 预览告警 | 缺审计/孤儿/不一致 WARN，只读 | NPI stage/event | gate 41 | DONE（1000 轮迭代 72） |
| REQ-EXC-092 | 财务快照缺口诊断 | `financeGapDiagnosticsFromRows` + 面板 | 缺失/零预算有实耗/预测零/缺售价 | finance snapshot | pages 94 / pagedata 28 | DONE（1000 轮迭代 73） |
| REQ-EXC-093 | 职能关注 Top5 | `functionFocusFromItems` + 面板 | 缺口×2+关键阻断×4+owner 缺失，只读 | 134 事项 | pages 97 | DONE（1000 轮迭代 74） |
| REQ-EXC-094 | 批准阶段证据完整性 | `decisionEvidenceGaps` + 预览告警 | reviewer/decided_at/required checks WARN | NPI stage/check | gate 45 | DONE（1000 轮迭代 75） |
| REQ-EXC-095 | 预览纯函数单测与去重 | `tests/rnd-gate-preview-unit.php` + 单次 repo 实例化 | 纯诊断独立覆盖、减少重复构造 | NPI stage/check | unit 9 | DONE（1000 轮迭代 76） |
| REQ-EXC-096 | 周报财务数据质量 | `finance_gaps`/`finance_consistency_warnings` + Markdown 章节 | 缺口/一致性摘要，只读 | finance snapshot | weekly 23 | DONE（1000 轮迭代 77） |
| REQ-EXC-097 | PageData 纯函数单测 | `tests/rnd-pagedata-unit.php` | owner/feature/finance/focus/audit/actions 独立覆盖 | — | pagedata-unit 13 | DONE（1000 轮迭代 78） |
| REQ-EXC-098 | 统一预发校验入口 | `bin/rnd-preflight.php` | hardware/finance 子命令、0/1/2、只读 | fixtures | preflight 7 | DONE（1000 轮迭代 79） |
| REQ-EXC-099 | 预发 all 模式 | `rnd-preflight.php all` | 双文件合并 JSON、一次 CI 调用 | fixtures | preflight 9 | DONE（1000 轮迭代 80） |
| REQ-EXC-100 | 预发人类可读汇总 | `--human` 单行 | 硬件/财务阻断数、告警/一致性计数 | fixtures | preflight 11 | DONE（1000 轮迭代 81） |
| REQ-EXC-101 | 周报预发汇总 | `preflight` 字段 + Markdown 章节 | 与 CI preflight 同口径计数 | fixtures | weekly 25 | DONE（1000 轮迭代 82） |
| REQ-EXC-102 | 多智能体审计与高危修复 | `docs/RND-AGENT-AUDIT-81.md` | P0 DDL/审计顺序/电池日期/preflight 校验 | 134/135 | upgrade 11 / hardware 40 / preflight 12 | DONE（1000 轮迭代 82） |
| REQ-EXC-103 | 评估保存保留硬件证据 | `saveAssessment` 缺省键合并既有 hardware | 防止整列覆盖清空硬件 payload | 135 | repo 86 | DONE（1000 轮迭代 83） |
| REQ-EXC-104 | UI/流程持续优化方案 | `docs/RND-UI-PROCESS-OPTIMIZATION-82.md` + 路线图 | UI 12 项/流程 P0/P1 与阶段路线 | — | pages 99 | DONE（1000 轮迭代 83） |
| REQ-EXC-105 | 未评估门禁可见 + 只读表单隐藏 | `gate_not_evaluated` + `Auth::can` 决策表单 | 未映射/未评估/无硬件/无特性只读告警；只读角色不见决策表单 | NPI/R&D | gate 48 / matrix pages 100 / NPI pages 73 | DONE（1000 轮迭代 84） |
| REQ-EXC-106 | 周报门禁证据缺口 | `gate_not_evaluated` 周报字段 + Markdown 行 | 按程序列出硬件/特性/财务缺失，只读 | 134/135 | weekly 26 | DONE（1000 轮迭代 85） |
| REQ-EXC-107 | U1 写表单权限收口 | NPI check/task/risk + R&D submit/discipline/deliverable/final-item 按权限隐藏 | 只读角色 0 CSRF/0 写 action；管理员不变 | 页面 | NPI pages 74 / R&D pages 51 | DONE（1000 轮迭代 86） |
| REQ-EXC-108 | U2 前端：评估锁定 + CSP 安全确认 | 评估保存 hidden program_id；NPI/R&D `data-confirm` 委托；NPI 决策默认空 | 防跨程序误写、防误点决策；后端版本/密级校验待 REQ-109 | 页面 | excellence 86 / NPI 76 / R&D 52 / integration 63 | DONE（1000 轮迭代 87，后端加固待续） |
| REQ-EXC-109 | U2 后端：程序/版本/密级校验 | session+loaded_program_id 比对、内容哈希版本、受限密级禁止覆盖、redirect 保留程序 | 拒绝跨程序/旧版本/受限覆盖；正常保存回原程序 | Router/PageData | excellence pages 88 / integration 63 | DONE（1000 轮迭代 88） |
| REQ-EXC-110 | 项目管理融合审计 | `docs/RND-PROJECT-MANAGEMENT-AUDIT-87.md` | 计划日期/任务板/门禁链/映射/职能口径 10 项 P1 | — | pages 89 | DONE（1000 轮迭代 88） |
| REQ-EXC-111 | 程序计划日期接线 | `createProgram`/`seedProgram` 生成阶段 planned_*、交付物/Final Item due | 按模板权重 offsets 分摊；缺省 start/target 用 today/+180；不改变门禁 | PdoRndProgramRepository | repo 120（含引擎延期/健康负控） | DONE（1000 轮迭代 89） |
| REQ-EXC-112 | 计划日期页面 E2E | `tests/rnd-program-schedule-e2e.php` | backdated 程序 `/rnd` 延期/健康、`/rnd/final-items` 逾期非 0；fresh 负控 | 页面/DB | schedule-e2e 12 | DONE（1000 轮迭代 90） |
| REQ-EXC-113 | 健康度契约 | `docs/RND-HEALTH-SCORE-CONTRACT.md` | DB 列仅快照/不展示；页面唯一实时口径 | 128 | schedule-e2e / repo | DONE（1000 轮迭代 90） |
| REQ-EXC-114 | 行业健康均值含 0 分 | `/rnd` 行业均值改为全部实时 health | 真实 0 分程序不再被排除 | 页面 | schedule-e2e 14 | DONE（1000 轮迭代 91） |
| REQ-EXC-115 | 任务中心项目关联 | `sc_task.project_id` 过滤/创建透传/深链/`task.view` | `/tasks?project_id` 过滤、创建校验项目存在、RND/NPI 深链 | sc_task | task 16 / wiring 12 | DONE（1000 轮迭代 92） |
| REQ-EXC-116 | 任务创建/更新 E2E | `tests/task-post-e2e.php` | 有效项目落库、未知项目拒绝、更新不受 project 参数影响、缺 CSRF 拒绝 | sc_task | post-e2e 6 | DONE（1000 轮迭代 93） |
| REQ-EXC-117 | 研究增量 v5 | S20–S24 + 原则 13–14 + 审计 v5 | 平台声明条件化、阶段门=版本化决策点（文档范围） | — | pages 90 | DONE（1000 轮迭代 95；代码强化见 REQ-118） |
| REQ-EXC-118 | 阶段门治理差距审计 | `docs/RND-GATE-GOVERNANCE-AUDIT-95.md` | 独立签核/依据快照/账号责任人/三态 G1–G5 | — | pages 90 | DONE（1000 轮迭代 95，审计范围） |
| REQ-EXC-119 | G1 账号责任人与决策依据快照 | reviewer 取登录身份、`reviewer_user_id`、`basis` 审计事件 | R&D/NPI 决策不再信任 POST reviewer | Router | integration 64 | DONE（1000 轮迭代 96，G1 部分） |
| REQ-EXC-120 | 独立签核策略 | `RndSignoffPolicy` 纯函数 + 10 项测试 | 缺签/自签/一人多角色检测；复用引擎签核要求 | 引擎 | signoff-policy 10 | DONE（1000 轮迭代 97，策略层） |
| REQ-EXC-121 | 独立签核端点与决策校验 | `/rnd/programs/signoff` + `recordSignoff/signoffAccounts` + 决策前策略 | 零 DDL；签核落 review flags/event；决策只信库内签核 | 128 | repo 124 / integration 65 | DONE（1000 轮迭代 98） |
| REQ-EXC-122 | 签核 HTTP E2E | `tests/rnd-signoff-e2e.php` | 真实账号分签、自签/缺签拒绝、非法角色、CSRF | Router | signoff-e2e 6 | DONE（1000 轮迭代 99） |
| REQ-EXC-123 | NPI 三态决策映射 | `NpiDecisionPolicy` + 仓储接线 | GO 推进、HOLD 暂停、KILL 取消、RECYCLE 活跃；别名兼容 | NPI repo | policy 9 / repo 92 | DONE（1000 轮迭代 100） |
| REQ-EXC-124 | 第 100 轮里程碑复盘 | `docs/RND-100-ROUND-REVIEW.md` | 证据/能力/缺口/101–250 主题/人工决策 | — | pages 92 | DONE（1000 轮迭代 101） |
| REQ-EXC-125 | G3 门禁严格模式策略+接线 | `RndGateGuard` + `RND_GATE_STRICT` + Router strict 阻断 | 无映射/无评估/空硬件/零特性/状态不可用；默认兼容 | 门禁 | gate-guard 20 / integration 68 | DONE（1000 轮迭代 102/103） |
| REQ-EXC-126 | 审计失败可见告警 | NPI/R&D 决策审计异常写 flash warning 并在详情页渲染 | 决策已记录但审计失败不再静默 | Router/页面 | integration 69 | DONE（1000 轮迭代 105，G4 部分） |
| REQ-EXC-127 | NPI 决策+哈希审计同事务 | `decideStage` 事务回调 + `appendEvent(strict)` | strict 时审计失败回滚决策；非 strict 仍降级 | NPI repo/Router | integration 70 | DONE（1000 轮迭代 107，G4 部分） |
| REQ-EXC-128 | 决策事务回调回滚测试 | `laptop-npi-repository` 回调抛异常/成功用例 | 回调异常整事务回滚；成功回调收到 decision_id | NPI repo | repo 94 | DONE（1000 轮迭代 108，G4 部分） |
| REQ-EXC-129 | R&D 决策+哈希审计同事务 | `decideGate` 事务回调 + Router `rnd_gate_decision` 写入 | strict 审计失败回滚；非 strict 告警 | R&D repo/Router | repo 126 / integration 71 | DONE（1000 轮迭代 109，G4 部分） |
| REQ-EXC-130 | strict 审计缺表回滚夹具 | NPI repo 第二条 SQLite 连接（无事件表） | strict 决策整事务回滚、阶段不变、decision 0 | NPI repo | repo 95 | DONE（1000 轮迭代 110，G4 部分） |
| REQ-EXC-131 | strict 链头失败阻止写入 + R&D 缺表回滚 | `lastEventHash(strict)` + R&D 独立 SQLite 夹具 | 链头读取失败不再退化创世哈希；R&D strict 回滚 | excellence/R&D repo | repo 127 | DONE（1000 轮迭代 111，G4 部分） |
| REQ-EXC-132 | 并发/链头锁方案与 strict 运维 SOP | `RND-AUDIT-CONCURRENCY-PLAN.md` + strict 重试步骤 | 评估稿+上线阻塞清单；**未实现链头锁/未做双连接测试**，不宣称并发已解决 | — | pages 94 | DONE（1000 轮迭代 112，仅文档/审计） |
| REQ-EXC-133 | 哈希链链头行锁 | `137_rnd_excellence_event_head.sql` + `chainHeadHash/advanceChainHead` + 双连接测试 | head 行锁串行、strict 缺链头失败、`verifyChainHead` 检篡改 | database/repo | chain-head 7 | DONE（1000 轮迭代 113/114；MySQL 实库待验证） |
| REQ-EXC-134 | strict 只读预扫 CLI | `bin/rnd-gate-strict-scan.php` | 列出将被 strict 阻断的 NPI 程序与阻断码；--json/--status；只读 | bin | scan 5 | DONE（1000 轮迭代 114/115） |
| REQ-EXC-135 | healthcheck 链头校验 | `rnd-excellence-healthcheck.php` 调用 `verifyChainHead` | head 不一致 FAIL；迁移未应用 WARN；JSON/退出码契约不变 | bin | healthcheck-json 8 | DONE（1000 轮迭代 115） |
| REQ-EXC-136 | strict 部署注入与 MySQL gated 测试 | `RND-STRICT-DEPLOYMENT.md` + `rnd-event-chain-head-mysql` | FPM/systemd 注入/核验/回滚；MySQL 双连接锁等待（无库 SKIP） | docs/tests | mysql gated skip | DONE（1000 轮迭代 116；MySQL 预发待执行） |
| REQ-EXC-137 | F3 授权/密级决策草案 | `RND-F3-AUTHZ-DECISIONS.md` | 四问选项/建议、136 additive 规划、验收清单；未执行 DDL | docs | preflight 5 | DONE（1000 轮迭代 117，待人工确认） |
| REQ-EXC-138 | strict 上线预检 CLI | `bin/rnd-strict-preflight.php` | 开关/137/链/链头/阻断预扫一屏；只读、--json | bin | preflight 5 | DONE（1000 轮迭代 117） |
| REQ-EXC-139 | 签核状态可视化 | 程序详情 gate_review 显示各角色账号/缺失/问题数；PageData 只读代理 | 不新增权限；无库/演示降级；页面不直连仓储 | PageData/页面 | pages 53 | DONE（1000 轮迭代 118） |
| REQ-EXC-140 | 任务中心逾期/到期/无负责人筛选 | `PdoTaskRepository::list(...,$dueFilter)` + 页面快捷筛选 | 逾期排除 done/cancelled；保留项目/状态过滤；无新表 | repo/页面 | task 19 | DONE（1000 轮迭代 119） |
| REQ-EXC-141 | 我的任务/阻塞任务视图 | 页面 `mine`/`blocked` 组合筛选 + `TaskPlanner::blocked` | owner=当前用户；阻塞按依赖计算；与项目/截止组合 | 页面 | task-wiring 13 | DONE（1000 轮迭代 120） |
| REQ-EXC-142 | 任务依赖详情列 | `PdoTaskRepository::dependencyDetails()` + 任务表依赖列 | 显示依赖 ID/状态；缺任务容错；只读 | repo/页面 | task 20 / wiring 14 | DONE（1000 轮迭代 121） |
| REQ-EXC-143 | 研发程序逾期筛选 | `/rnd/programs?overdue=1` 页面过滤 | target_date < today 且 active；保留行业筛选；只读 | 页面 | pages 54 | DONE（1000 轮迭代 122） |
| REQ-EXC-144 | 研发程序健康筛选 | `/rnd/programs?health=risk` 页面过滤 | healthy/watch/risk；保留行业；空值降级 | 页面 | pages 54 | DONE（1000 轮迭代 123） |
| REQ-EXC-145 | 程序列表筛选计数口径 | 筛选时 KPI 程序总数显示筛选后数量 + 提示 | 避免“筛了却看全量数字”误读 | 页面 | pages 54 | DONE（1000 轮迭代 124） |
| REQ-EXC-146 | 筛选视图 KPI 统一 | 逾期/健康筛选时 4 个 KPI 都按筛选集重算 | 活跃/门禁就绪/平均健康不再全量；提示同步 | 页面 | pages 54 | DONE（1000 轮迭代 125） |
| REQ-EXC-147 | 任务依赖可视化增强 | 依赖列未完成 `!` 标记 + 标题 tooltip + 阻塞视图说明 | 区分“依赖未完成”与任务 status=blocked | 页面 | wiring 15 | DONE（1000 轮迭代 126） |
| REQ-EXC-148 | MySQL 预发发布检查清单 | `RND-MYSQL-RELEASE-CHECKLIST.md` | 备份可恢复/131/135/137+链头回填/healthcheck/preflight/gated(SKIP≠PASS)/回滚写窗口；无删除 | docs | pages 108 | DONE（1000 轮迭代 127，待人工窗口执行） |
| REQ-EXC-149 | 链头初始化/回填 CLI | `bin/rnd-event-head-init.php` | 默认只读；`--apply --yes` 才写；空表创世/有事件取末条；幂等 | bin | head-init 5 | DONE（1000 轮迭代 128） |
| REQ-EXC-150 | 移动端职能矩阵 | `CuiTable` wrap_class + `rnd-matrix` CSS 横向滚动 | 手机不把 16×9 矩阵拆成卡片；保留表格语义 | 组件/CSS | pages 55 | DONE（1000 轮迭代 129） |
| REQ-EXC-151 | 决策失败保留评审意见 | Router 写 `rnd_old_input`（JSON）+ 详情页回填 note | 失败后不丢评审意见；提示上次决策未生效 | Router/页面 | pages 56 | DONE（1000 轮迭代 130） |
| REQ-EXC-152 | NPI 决策失败保留输入 | `npi_old_input`（note/evidence/decision）+ 页面回填/选中 | 失败后不丢说明/证据，决策下拉恢复 | Router/页面 | npi-pages 77 | DONE（1000 轮迭代 131） |
| REQ-EXC-153 | 研究增量 S25–S27/原则 15–16 | 研究库 v6：USB-C/维修权/环保声明 | 法规文本+厂商自述 caveat；不单独作强制放行 | docs | excellence-pages 113 | DONE（1000 轮迭代 132） |
| REQ-EXC-154 | 关键筛选/决策表单可访问性 | 任务/程序/ R&D/NPI 表单 aria-label | 无可见文案变化；静态可检查 | 页面 | pages 57 / npi 78 / wiring 16 | DONE（1000 轮迭代 133） |
| REQ-EXC-155 | 对外声明核算契约 | `RndClaimVerification` + `RND-CLAIM-VERIFICATION.md` | source/boundary/verifier 必填；自述/未知验证方/日期非法拒绝；未接 DB | 引擎 | claim 9 | DONE（1000 轮迭代 134，契约层） |
| REQ-EXC-156 | 声明只读接入硬件就绪 | `hardwareReadiness.claim_verification` + 告警 | 不影响 ready/blockers；自述/不完整只告警 | 引擎 | hardware 42 | DONE（1000 轮迭代 135） |
| REQ-EXC-157 | 硬件表展示声明统计 | hardware_rows claims v/i/s + 表格列 | 只读展示；无 payload 时跳过；不影响门禁 | PageData/组件 | matrix-pages 100 | DONE（1000 轮迭代 136） |
| REQ-EXC-158 | 筛选 label 关联控件 | 任务项目/状态、程序行业 `<label for>` + id | 屏幕阅读器可读；无可见布局回归 | 页面 | pages 58 / wiring 17 | DONE（1000 轮迭代 137） |
| REQ-EXC-159 | 任务完成依赖守卫 | Router 完成前查 `incompleteDependencies`，有未完成依赖拒绝 | 防止“依赖没做完就关任务”；错误列出前 3 条 | repo/Router | task 21 / wiring 18 | DONE（1000 轮迭代 138） |
| REQ-EXC-160 | 完成守卫下沉仓储事务 | `PdoTaskRepository::update` 事务内校验依赖 | 直调仓储也不能绕过；失败回滚 | repo | task 23 | DONE（1000 轮迭代 139） |
| REQ-EXC-161 | 硬件页声明证据聚合 | 汇总 claims verified/incomplete/self-reported + 提示 | 只读；无声明不显示；不阻断门禁 | 组件 | matrix-pages 100 | DONE（1000 轮迭代 140） |
| REQ-EXC-162 | strict 预检 SQLite 行为修复 | driver 分支先选 SQL，避免 SQLite prepare information_schema | 修复“预检在 SQLite/无 DB 场景 fatal”；补 e2e | bin | preflight-e2e 4 | DONE（1000 轮迭代 141） |
| REQ-EXC-163 | strict 预扫 SQLite 行为测试 | 无映射 NPI 列出 + `--status` 输出 | 验证扫描 CLI 在 SQLite 可执行、只读 | bin | scan-e2e 4 | DONE（1000 轮迭代 142） |
| REQ-EXC-164 | 研发程序状态筛选 | `/rnd/programs?status=active|paused|closed` + 快捷按钮 | 与逾期/健康/行业可组合；KPI 随之重算 | 页面 | pages 59 | DONE（1000 轮迭代 143） |
| REQ-EXC-165 | healthcheck SQLite 行为测试 | 链头一致 PASS；篡改 FAIL exit 1 | 验证 healthcheck 在 SQLite 可执行、JSON 契约 | bin | healthcheck-e2e 3 | DONE（1000 轮迭代 144） |
| REQ-EXC-166 | 硬件页声明明细表 | claim/verifier/status/issues 行级展示 | 只读；无 claims 不显示 | PageData/组件 | excellence 125 | DONE（1000 轮迭代 145） |
| REQ-EXC-167 | NPI 列表阶段筛选 | `?stage=` + 阶段下拉（英文标签） | 保留画像/状态/搜索；i18n 0 | 页面 | npi-pages 79 | DONE（1000 轮迭代 146） |
| REQ-EXC-168 | NPI 筛选计数提示 | 显示 Showing X of Y programs | 任何筛选生效时提示；无筛选不显示 | 页面 | npi-pages 80 | DONE（1000 轮迭代 147） |
| REQ-EXC-169 | CLI 异常/链头假通过修复 | bootstrap CLI 非 0；链头异常 valid=false；SQLite 缺文件不创建 | 坏库不再 exit 0/假 PASS；只读性 | app/bin | cli-robust 2 / chain-head 8 | DONE（1000 轮迭代 148） |
| REQ-EXC-170 | NPI 详情生命周期异常兜底 | 非法/空 lifecycle_model 回退 global_npi | 旧数据/手工行不再 500 | 页面 | npi-pages 81 | DONE（1000 轮迭代 149） |
| REQ-EXC-171 | 旧测试静默异常治理 | 补 ledger period / rfq line 列 + 严格退出回归 | 4 个假 PASS 测试真实通过；文档记录 | tests/docs | silent-regression 4 | DONE（1000 轮迭代 150） |
| REQ-EXC-172 | 测试严格退出扫描工具 | `bin/test-strict-scan.php` | 指定测试子进程严格退出；JSON/失败码；只读 | bin | strict-scan 4 | DONE（1000 轮迭代 151） |
| REQ-EXC-173 | 批量严格扫描审计 | 31 个核心测试严格退出扫描 | 31 PASS / 0 FAIL；4 个假 PASS 无复发；环境依赖测试排除 | docs | silent-regression 4 | DONE（1000 轮迭代 152） |
| REQ-EXC-174 | 严格扫描 SKIP 判定 + 第二批扫描 | 工具识别 gated SKIP；30+53 测试扫描 | 累计 114 PASS / 0 FAIL；SKIP 不误报 | bin/docs | strict-scan 4 | DONE（1000 轮迭代 153） |
| REQ-EXC-175 | 第三批严格扫描 | batch21+/项目/安全 17 测试 | 累计 131 PASS / 0 FAIL | docs | strict-scan 4 | DONE（1000 轮迭代 154） |
| REQ-EXC-176 | 第四批严格扫描 + 输出格式兼容 | 发布/目录/评论 26 测试；兼容旧 PASS 格式 | 累计 157 PASS / 0 FAIL | bin/docs | strict-scan 4 | DONE（1000 轮迭代 155） |
| REQ-EXC-177 | 第五批严格扫描 + 遗留缺陷登记 | 数据/企业/文件 32 测试 | 29 PASS；2 环境依赖、1 前端候选缺陷已登记 | docs | strict-scan 4 | DONE（1000 轮迭代 156，审计） |
| REQ-EXC-178 | 修复 app.js 全局 ready 未定义 | 最后 IIFE 改用本地 DOM-ready；trade.js 防御回退 | 浏览器测试 23 PASS；页面无未捕获错误 | js | file-preview-browser 23 | DONE（1000 轮迭代 157） |
| REQ-EXC-179 | 第六批严格扫描 | 财务/库存/发票/问题/登录 34 测试 | 34 PASS；累计 220 有效扫描 | docs | strict-scan 4 | DONE（1000 轮迭代 158） |
| REQ-EXC-180 | 第七批严格扫描 | 物料/迁移/订单/支付/权限 42 测试 | 42 PASS；累计 262 有效扫描 | docs | strict-scan 4 | DONE（1000 轮迭代 159） |
| REQ-EXC-181 | 第八批严格扫描 | 项目/质量/推荐/退款/发布/评价/RFQ 22 测试 | 22 PASS；累计 284 有效扫描 | docs | strict-scan 4 | DONE（1000 轮迭代 160） |
| REQ-EXC-182 | 全量严格扫描 | 348 个测试（排除 7 环境依赖） | 346 PASS / 2 环境依赖失败；无新假 PASS | docs | strict-scan 348 | DONE（1000 轮迭代 161） |
| REQ-EXC-183 | DB pending 预检报告 | `bin/db-pending-report.php` | 汇总 pending migration/missing table；只读；JSON | bin | db-pending 4 | DONE（1000 轮迭代 162） |
| REQ-EXC-184 | MySQL 迁移分批计划 | `RND-MYSQL-MIGRATION-BATCH-PLAN.md` + pending 按迁移分组 | R&D 依赖顺序/停止条件/验收；未执行 DDL | docs/bin | db-pending 4 | DONE（1000 轮迭代 163） |
| REQ-EXC-185 | F3 实施方案/136 草案 | `RND-F3-IMPLEMENTATION-PLAN.md` | DDL 草案、代码清单、角色×字段矩阵、回滚/停止条件；未执行 | docs | pages 144 | DONE（1000 轮迭代 164） |
| REQ-EXC-186 | 程序详情逾期提示 | active 且 target_date 过期显示天数 + 逾期列表链接 | 只读；closed/paused 不提示 | 页面 | pages 61 | DONE（1000 轮迭代 165） |
| REQ-EXC-187 | NPI 详情目标上市逾期提示 | active 且 target_launch 过期显示天数 | 只读；无日期/非 active 不提示 | 页面 | npi-pages 82 | DONE（1000 轮迭代 166） |
| REQ-EXC-188 | NPI 列表逾期上市筛选 | `?overdue=1` + 链接；保留画像/状态/阶段/搜索 | 只显示 active 且 target_launch 过期 | 页面 | npi-pages 83 | DONE（1000 轮迭代 167） |
| REQ-EXC-189 | NPI 列表逾期上市 KPI | 筛选集内 active + target_launch 过期计数 | 与列表一致；英文标签 | 页面 | npi-pages 84 | DONE（1000 轮迭代 168） |
| REQ-EXC-190 | R&D 列表逾期 KPI | 筛选集内 active + target_date 过期计数 | 与 overdue=1 一致；英文标签 | 页面 | pages 62 | DONE（1000 轮迭代 169） |
| REQ-EXC-191 | 任务依赖未完成禁用完成按钮 | 前端禁用 + 既有服务端 dependency guard | 不改变后端语义；防误操作 | 页面 | task-wiring 20 | DONE（1000 轮迭代 170） |
| REQ-EXC-192 | 矩阵/周报 fail-closed 收紧 | npi/rd 财务行清空、硬件按密级过滤；导出仅 admin | F3 未签字前默认拒绝；页面/导出同源 | app/js | matrix-authz 6 | DONE（1000 轮迭代 171-172） |
| REQ-EXC-193 | 程序列表/详情预算掩码 | 非 admin 显示 `—` | 关闭 npi/rd 预算列泄漏；F3 后开放 | 页面 | pages 63 | DONE（1000 轮迭代 173） |
| REQ-EXC-194 | 研发财务只读页 | `/rnd/finance` + `rnd.finance.view`；finance/admin | 仅财务字段；不渲染矩阵/硬件；只读 | app/view | rnd-finance 8 | DONE（1000 轮迭代 174） |
| REQ-EXC-195 | 研究增量 v7（电池/服务） | S28–S29、原则 17–18 | 流程可达性+服务四件套；caveat 记录 | docs | excellence 154 | DONE（1000 轮迭代 175） |
| REQ-EXC-196 | 硬件服务就绪只读字段 | `service_kit` 四件套 + 电池更换耗时；矩阵展示 | 不改变硬件门禁 ready；缺失可见 | app/view | hardware 45 / matrix 101 | DONE（1000 轮迭代 176） |
| REQ-EXC-197 | 服务四件套录入 | 硬件表单 4 复选框 + 电池耗时；Router 持久化 | 仅记录不判合规；保存不清空 | app/view | matrix 102 | DONE（1000 轮迭代 177） |
| REQ-EXC-198 | 研发财务 CSV 导出 | `/rnd/finance/report.csv` + `rnd.finance.view` | 仅财务列；不导出硬件/矩阵；审计可后续 | app | rnd-finance 10 | DONE（1000 轮迭代 178） |
| REQ-EXC-199 | 财务导出审计事件 | CSV 导出写 `rnd_export`（行数/scope） | 无库时跳过；失败不阻断导出 | app | rnd-finance 11 | DONE（1000 轮迭代 179） |
| REQ-EXC-200 | CSV 公式注入防护 | `=`/`+`/`-`/`@` 开头文本前缀单引号 | 仅文本列；数字列不变 | app | rnd-finance 12 | DONE（1000 轮迭代 180） |
| REQ-EXC-201 | CSV 安全 helper + 多导出覆盖 | `CsvSafe`；财务/需求/物料/5W2H | 负数保持数字；制表符/回车防护 | app | csv-safe 8 | DONE（1000 轮迭代 181） |
| REQ-EXC-202 | 导出服务接入 helper | 需求行/导入错误/合并/文档/OCR/搜索日志 | 用户输入 CSV 全链路防护 | app | csv-safe 11 | DONE（1000 轮迭代 182） |
| REQ-EXC-203 | 180 轮阶段复盘 | `RND-180-ROUND-REVIEW.md` | 指标/已交付/未闭环/下阶段计划 | docs | pages 162 | DONE（1000 轮迭代 183） |
| REQ-EXC-204 | 统一导出审计 | `RndExportAudit`；财务 CSV/周报 MD/JSON | 无库/失败降级不阻断；scope/format/rows | app | export-audit 6 | DONE（1000 轮迭代 184） |
| REQ-EXC-205 | 需求导出审计 | 需求行/导入错误 CSV 写 `rnd_export` | scope 区分；行数记录 | app | export-audit 7 | DONE（1000 轮迭代 185） |
| REQ-EXC-206 | R&D 可见性策略类 | `RndVisibilityPolicy`：admin/finance all、rd own/none、npi none | 矩阵/导出改用策略；行为保持 fail-closed | app | visibility 8 | DONE（1000 轮迭代 186） |
| REQ-EXC-207 | `/files/raw` 下载审计 | attachment 写 `sc_file_download` + `file.raw` 日志 | 内联预览只记 preview 日志；分享/匿名含 user/share | app | file-raw 3 | DONE（1000 轮迭代 187） |
| REQ-EXC-208 | 需求导出 GET 路由修复 | `/demands/lines-export`、import errors GET 可达 | 跳过 POST CSRF；鉴权/所有者校验保留 | app | export-audit 9 | DONE（1000 轮迭代 187） |
| REQ-EXC-209 | R&D/NPI 移动端与提交态 | filter-actions 换行、移动表格 min-width 归零、cat-filter 加载态 | 390px 不再整页横溢；重复提交有反馈 | css/js | rnd-ui-mobile 4 | DONE（1000 轮迭代 187） |
| REQ-EXC-210 | 财务/支付 JSON 对象级授权 | 结算/信用仅 settlement.approve；买家订单/支付强制 buyer_id + summary 过滤 | 关闭跨卖家/买家金额泄漏 | app | finance-object-authz 6 | DONE（1000 轮迭代 188） |
| REQ-EXC-211 | R&D/NPI 列表表单 a11y 标签 | program 创建 9 控件、NPI 列表 4 控件改 label for/id | axe critical 修复起点；矩阵/详情待续 | view | pages 64 / npi-pages 85 | DONE（1000 轮迭代 189） |
| REQ-EXC-212 | 财务 CSV 接线 ExportGuard | 行数/用途/敏感列/租户范围；finance/rd 角色放行常规导出 | 422 拒绝并给出 reasons | app | export-audit 10 | DONE（1000 轮迭代 190） |
| REQ-EXC-213 | 矩阵/详情页表单 label 包装 | 68 个 filter-group 改为 wrapping label | axe critical 进一步下降；零行为变化 | view | label-a11y 3 | DONE（1000 轮迭代 191） |
| REQ-EXC-214 | 标题层级/错误页 H1 | 空态 h2；R&D/NPI 列表节标题 h2；详情错误页 h1 | 修复 heading-order 与错误页语义 | view | heading-a11y 4 | DONE（1000 轮迭代 192） |
| REQ-EXC-215 | 导出守卫多端点接线 | 周报 MD/JSON、需求看板、物料、问题导出统一 ExportGuard | 422 拒绝；行数/用途/敏感列 | app | export-audit 12 | DONE（1000 轮迭代 193） |
| REQ-EXC-216 | 剩余矩阵/详情控件 aria-label | 27 个复杂 filter-group 控件加 aria-label | 与 label 包装互补；零布局变化 | view | label-a11y 5 | DONE（1000 轮迭代 194） |
| REQ-EXC-217 | F3 own 成员关系基础 | 迁移 138 + 成员查询/添加 + 矩阵按 program_ids 过滤 | 表缺失 fail-closed；未执行 DDL | app/db | program-access 8 | DONE（1000 轮迭代 195） |
| REQ-EXC-218 | 程序成员只读列表/添加 | 详情成员表 + `/rnd/programs/member`（rnd.manage） | 仅 additive 插入；无删除；审计由既有事件 | app/view | program-access 10 | DONE（1000 轮迭代 196） |
| REQ-EXC-219 | NPI 就绪页筛选 a11y | 项目/公司画像改 wrapping label | 无剩余 div-span 控件 | view | label-a11y 6 | DONE（1000 轮迭代 197） |
| REQ-EXC-220 | R&D 迁移 SQL 安全扫描 | `bin/rnd-migration-safety.php` | 只读；9 个 R&D/成员迁移 0 破坏性语句；JSON | bin | migration-safety 4 | DONE（1000 轮迭代 198） |
| REQ-EXC-221 | 132 唯一索引前置检查 | `bin/rnd-unique-preflight.php` | 只读查重复 project_id；无库 SKIP | bin | unique-preflight 3 | DONE（1000 轮迭代 199） |
| REQ-EXC-222 | 200 轮阶段复盘 | `RND-200-ROUND-REVIEW.md` + 362 测试严格扫描 | 360 PASS / 2 环境依赖；下阶段计划 | docs | pages 180 | DONE（1000 轮迭代 200） |
| REQ-EXC-223 | 成员添加审计事件 | `member_added` 写卓越事件表 | 审计失败不阻断成员添加 | app | program-access 11 | DONE（1000 轮迭代 201） |
| REQ-EXC-224 | 详情错误页 404 语义 | R&D/NPI 不存在程序返回 404 | 保留空态与导航；测试同步 | view | pages 65 / npi-pages 85 | DONE（1000 轮迭代 202） |
| REQ-EXC-225 | 成员管理显式权限键 | `rnd.member.manage`（rd/admin）；路由+表单双校验 | 与 rnd.manage 解耦；后续可给 PM 角色 | app/view | program-access 12 | DONE（1000 轮迭代 203） |
| REQ-EXC-226 | 第 200 轮复核 | `RND-200-ROUND-REVIEW.md` 更新 live 指标 | 1344/2421/225；第 196–200 轮增量 | docs | pages 184 | DONE（1000 轮迭代 204） |
| REQ-EXC-227 | MySQL 窗口聚合预检 | `bin/rnd-mysql-window-report.php` 汇总四类预检 | 只读；ready/JSON；单命令预检 | bin | window-report 4 | DONE（1000 轮迭代 205） |
| REQ-EXC-228 | 成员添加输入校验 | 程序存在性 + role 白名单（member/observer） | 防孤儿成员/任意角色；审计记录规范化 | app | program-access 14 | DONE（1000 轮迭代 206） |
| REQ-EXC-229 | 研究增量 v8（评分/服务） | S30–S31、原则 19–20 | 维修评分可解释+服务契约；caveat 记录 | docs | excellence 187 | DONE（1000 轮迭代 207） |
| REQ-EXC-230 | 维修评分证据字段 | `repair_evidence_meta` 只读引擎 + 矩阵展示/录入 + 持久化 | 不改变门禁；score 0-100 钳制；来源/方法/保证年限 | app/view | hardware 47 / matrix 103 | DONE（1000 轮迭代 208） |
| REQ-EXC-231 | 硬件表用户输入转义 | repair source/reg scope/battery date/actor 等 CuiHtml::e | 防存储型 XSS；零布局变化 | view | matrix 104 | DONE（1000 轮迭代 209） |
| REQ-EXC-232 | 硬件保存合并未知字段 | array_replace 现有 hardware + 未提交 tradeoffs 保留 | 防旧表单/未来字段被清空 | app | matrix 105 | DONE（1000 轮迭代 210） |
| REQ-EXC-233 | 周报硬件服务/评分证据 | JSON 增加 service_ready/repair_score_avg；MD 增加两行 | 只读聚合；null 显示 n/a | app | weekly-report 28 | DONE（1000 轮迭代 211） |
| REQ-EXC-234 | release READY 证据 | `RND-200-ROUND-REVIEW.md` 记录第 207 轮 release-check READY | e2e 全 PASS；环境状态实测 | docs | pages 192 | DONE（1000 轮迭代 212） |
| REQ-EXC-235 | 窗口预检 DB 状态门禁 | 无 DB 配置时 `ready=false`，输出 db_configured | 防止 SKIP 被误判为可执行窗口 | bin | window-report 5 | DONE（1000 轮迭代 213） |
| REQ-EXC-236 | 新增测试严格回归 | 17 个新增测试严格退出扫描 | 17 PASS/0 FAIL；无新假通过 | docs | strict-scan | DONE（1000 轮迭代 214） |
| REQ-EXC-237 | 服务/评分汇总提示 | 矩阵硬件区显示 service-ready、repair-score 证据覆盖 | 只读提示，不阻断门禁 | view | matrix 106 | DONE（1000 轮迭代 215） |
| REQ-EXC-238 | F3 状态只读报告 | `bin/rnd-f3-status.php`：DB/成员表/策略矩阵 | 签字前核对；无 DB fail-closed | bin | f3-status 4 | DONE（1000 轮迭代 216） |
| REQ-EXC-239 | 财务导出用途表单 | `/rnd/finance` 提供 purpose 输入并提交 CSV | 与 ExportGuard purpose 必填对齐；不再仅默认值 | view | rnd-finance 13 | DONE（1000 轮迭代 217） |
| REQ-EXC-240 | R&D 程序 CSV 导出 | `/rnd/programs/export.csv` + ExportGuard + 审计 | 非 admin 预算列留空；CSV 安全 | app/view | programs-export 5 | DONE（1000 轮迭代 218） |
| REQ-EXC-241 | 程序导出用途表单 | 程序列表提供 purpose 输入并提交 CSV | 与 ExportGuard 对齐；英文标签 | view | programs-export 6 | DONE（1000 轮迭代 219） |
| REQ-EXC-242 | 并发任务中心集成 | `/issues/tasks` + TaskCenterService + task-center 测试纳入发布 | 与并发改动合并；manifest 冻结 | app/view | task-center 11 | DONE（1000 轮迭代 219） |
| REQ-EXC-243 | 第 215 轮发布证据 | `RND-RELEASE-EVIDENCE-215.md` + 9 套 e2e 实测 | 183 PASS/0 FAIL；regression SKIP caveat | docs | pages 201 | DONE（1000 轮迭代 220） |
| REQ-EXC-244 | F3 签字记录状态 | `RND-F3-DECISIONS.json` + status 读取 approved/pending | 默认 4 pending；不可程序化标记 approved | app/docs | f3-status 5 | DONE（1000 轮迭代 221） |
| REQ-EXC-245 | regression 演示数据漂移容错 | 商城/API 数据缺失时 SKIP；首页只断言产品号 | 避免 demo DB 漂移被误报代码失败 | tests | regression 24 PASS/5 SKIP | DONE（1000 轮迭代 222） |
| REQ-EXC-246 | 发布证据自动化 | `bin/release-evidence.php` 运行 9 套 e2e，JSON/可选写 storage | 183 PASS/0 FAIL；可重复生成证据 | bin | release-evidence 4 | DONE（1000 轮迭代 223） |
| REQ-EXC-247 | DB-backed 8091 live 证据 | `RND-RELEASE-EVIDENCE-219.md` + e2e/regression | e2e 17 PASS；regression 24 PASS/5 SKIP；READY | docs | e2e 17 | DONE（1000 轮迭代 224） |
| REQ-EXC-248 | R&D MySQL 迁移执行 | 128/129/130/131/132/134/135/137/138 + 链头初始化 | healthcheck 56 PASS/0 FAIL；preflight ok；无删除 | db | healthcheck 56 | DONE（1000 轮迭代 225） |
| REQ-EXC-249 | 迁移后 live 只读冒烟 | `rnd-live-db-smoke` 10 表/链头/计数 | 12 PASS；member 表就绪；F3 仍 pending | tests | live-db-smoke 12 | DONE（1000 轮迭代 226） |
| REQ-EXC-250 | live 迁移结构校验 | 132 唯一索引 + 138 成员列只读检查 | live smoke 14 PASS；无写操作 | tests | live-db-smoke 14 | DONE（1000 轮迭代 227） |
| REQ-EXC-251 | F3 签字前成员门禁 | `RndF3Signoff` + Router/页面双锁 | pending 时拒绝成员写入/隐藏表单；fail-closed | app/view | program-access 15 | DONE（1000 轮迭代 227） |
| REQ-EXC-252 | healthcheck MySQL 索引误报 | information_schema 键名大小写归一 | MySQL 0 误报 WARN；3 PASS | bin | hc-mysql 3 | DONE（1000 轮迭代 227） |
| REQ-EXC-253 | 137/138 纳入 verify required | 迁移文件随发布强制存在 | 补齐发布物缺口 | release | verify 1352 | DONE（1000 轮迭代 227） |
| REQ-EXC-254 | 矩阵次级数据可见性/金额单位 | duplicates/audit/focus/actions/owner/impact 按 program_ids；finance 页不再除 100 | 堵跨程序泄漏；金额三处一致 | app/view | matrix-authz 9 / rnd-finance 14 | DONE（1000 轮迭代 228） |
| REQ-EXC-255 | 驾驶舱可见性 | `/rnd` pulse + nextActions 传 program_ids/finance | rd 无成员不泄漏全量指标 | view | matrix-authz 10 | DONE（1000 轮迭代 228） |
| REQ-EXC-256 | 127 R&D v1 迁移 | 7 表 additive 执行 + smoke 扩展 17 表 | R&D pending 清零；全局 pending 6（非 R&D） | db | live-smoke 21 | DONE（1000 轮迭代 229） |
| REQ-EXC-257 | 项目域财务掩码 | `/rnd/projects` 与详情对非 admin/finance 显示 Restricted | 堵 rd/npi 预算实耗泄漏；原单位不变 | view | program-pages 66 | DONE（1000 轮迭代 230） |
| REQ-EXC-258 | DB auth rd/npi 角色映射 | mapRole 支持 rd/rnd/npi | F3 own 端到端前提；既有映射不回归 | app | auth-role 5 | DONE（1000 轮迭代 231） |
| REQ-EXC-259 | 矩阵次级泄漏回归夹具 | SQLite 双程序 fixture：items/features/duplicates/audit/focus/impact 按可见性 | 34 PASS；防回退 | tests | pagedata-db 34 | DONE（1000 轮迭代 232） |
| REQ-EXC-260 | 成员程序级授权/目标用户 | 非 admin 需已是程序成员；目标 user 必须 active | 防自助扩权/孤儿成员；F3 门禁保留 | app | program-access 16 | DONE（1000 轮迭代 233） |
| REQ-EXC-261 | F3 own 逻辑集成 | SQLite 双程序 + 成员：memberProgramIds → data 仅 own | 7 PASS；own/无成员 fail-closed | tests | f3-own 7 | DONE（1000 轮迭代 234） |
| REQ-EXC-262 | live gate（SKIP=UNVERIFIED） | `rnd-live-gate` 聚合 healthcheck/strict/smoke/f3 | 无 DB 明确 UNVERIFIED；有 DB 实测 PASS | bin | live-gate 4 | DONE（1000 轮迭代 235） |
| REQ-EXC-263 | 076/080 迁移收口 | 订单生命周期 + 信用账户 additive 执行 | pending_migration=0；missing_table 40 另列 | db | pending 0 | DONE（1000 轮迭代 236） |
| REQ-EXC-264 | 扫描器停用词/窗口 ready | missing_table 40→0；window ready=true；live gate 增 window 检查 | 误报清理；五项 live 全过 | bin | live-gate 4 / window ready | DONE（1000 轮迭代 237） |
| REQ-EXC-265 | release-check 可选 live gate | `RND_LIVE_DB=1` 时追加 `rnd-live-gate` | 默认离线不跑；显式发布门禁 | release | live-gate 5 | DONE（1000 轮迭代 238） |
| REQ-EXC-266 | 研究增量 v9 | S32–S33、原则 21–22、审计 v9 | 品牌排名仅方向；AI 产出绑评审 | docs | excellence 224 | DONE（1000 轮迭代 239） |
| REQ-EXC-267 | AI 设计证据字段 | `ai_design` 引擎/矩阵展示/录入/持久化 | 只读不改变门禁；评审/证据/迭代次数 | app/view | hardware 49 / matrix 107 | DONE（1000 轮迭代 240） |
| REQ-EXC-268 | F3 own HTTP E2E | SQLite 夹具 + DB auth + rd 登录 + `/rnd/disciplines` | 6 PASS；own 仅 program2、不泄漏 program1 | tests | f3-http 6 | DONE（1000 轮迭代 241） |
| REQ-EXC-269 | 周报 AI 证据 | JSON/MD 增加 AI assisted/reviewed 覆盖 | 只读提示；reviewed≤assisted | app | weekly-report 29 | DONE（1000 轮迭代 242） |
| REQ-EXC-270 | 8091 R&D 页面 live smoke | 8 个 R&D/NPI 页面真实登录/DB/空态 | 8 PASS；无 Fatal/500 | tests | live-pages 8 | DONE（1000 轮迭代 243） |
| REQ-EXC-271 | 成员软撤销 | `revokeMember` 改 member_role=revoked；不删行；可重新激活 | 路由/审计/UI；F3 门禁保留 | app/view | program-access 19 | DONE（1000 轮迭代 244） |
| REQ-EXC-272 | 财务 CSV purpose 必填 | 服务端缺失 purpose 返回 400 purpose_required | 不再依赖默认值；审计用途可追溯 | app | rnd-finance 15 | DONE（1000 轮迭代 245） |
| REQ-EXC-273 | MySQL F3 own HTTP | 真实 MySQL + DB auth rd 登录 + own 页面 | 6 PASS；secret 不泄漏；软清理无删除 | tests | mysql-f3 6 | DONE（1000 轮迭代 246） |
| REQ-EXC-274 | 导出 live smoke | 8091 财务/周报/程序导出 + purpose 400 | 13 PASS；真实 DB/会话 | tests | live-pages 13 | DONE（1000 轮迭代 247） |
| REQ-EXC-275 | 角色矩阵 live | 4 端点 × 5 角色权限边界 | 20 PASS；登录无权限改 403 | tests/app | role-matrix 20 | DONE（1000 轮迭代 248） |
| REQ-EXC-276 | 新增 live/F3 测试严格回归 | 7 个新测试严格模式 | 7 PASS/0 FAIL；SKIP 不误报 | tests | strict 7 | DONE（1000 轮迭代 249） |
| REQ-EXC-277 | 程序详情→矩阵跳转 | `Function matrix` 按 program_id 过滤 | UI 流程打通；英文标签 | view | program-pages 67 | DONE（1000 轮迭代 250） |
| REQ-EXC-278 | 245 轮滚动复盘 | `RND-250-ROUND-REVIEW.md`（面向 250 轮）+ 指标/未闭环 | 220–245 进展与下一阶段 | docs | excellence 235 | DONE（1000 轮迭代 250） |
| REQ-EXC-279 | live 页面扩展 | 新增 5 个 NPI/集成页面 smoke | 18 PASS；真实 DB/会话 | tests | live-pages 18 | DONE（1000 轮迭代 251） |
| REQ-EXC-280 | 关键表格 caption | 职能矩阵/硬件/成员表加 caption | a11y 提升；无布局变化 | view | matrix 108 / program-pages 68 | DONE（1000 轮迭代 252） |
| REQ-EXC-281 | 发布环境漂移/i18n 收口 | 8095 API 401 归为 demo drift；task-center 空态英文化 + 词条 | regression 25 PASS/4 SKIP；i18n 0 | tests/view | i18n 5 | DONE（1000 轮迭代 253） |
| REQ-EXC-282 | F3 决策明细可读 | `RndF3Signoff::decisions()` + status 输出每项 pending | 便于人工签字/最终收尾 | app | f3-status 6 | DONE（1000 轮迭代 254） |
| REQ-EXC-283 | 249 轮 live 证据 | 页面18/角色20/live gate 全 PASS | 260 前收尾基线 | docs | excellence 240 | DONE（1000 轮迭代 255） |
| REQ-EXC-284 | 250 轮里程碑/260 收尾计划 | `RND-250-ROUND-REVIEW.md` + `RND-260-CLOSURE-PLAN.md` | 250/260 状态与 256–260 安排 | docs | excellence 241 | DONE（1000 轮迭代 256） |
| REQ-EXC-285 | 交付物清单 | `RND-DELIVERABLES-INVENTORY.md` | 260 最终汇总索引 | docs | excellence 242 | DONE（1000 轮迭代 257） |
| REQ-EXC-286 | 260 收尾审计工具 | `rnd-final-audit`：manifest/req/F3/哈希 | 只读；ready_for_close 依据签字 | bin | final-audit 4 | DONE（1000 轮迭代 258） |
| REQ-EXC-287 | 260 最终质量扫描 | 11 项专项测试 + live gate | 143 PASS；全绿 | docs | 143 | DONE（1000 轮迭代 259） |
| REQ-EXC-288 | 260 收尾前证据包 | e2e 183/live 18+20/final audit | 255 轮证据归档 | docs | excellence 245 | DONE（1000 轮迭代 260） |
| REQ-EXC-289 | 256 冻结审计 | `RND-256-FREEZE-AUDIT.md` + 哈希/证据索引 | 260 收尾冻结基线 | docs | excellence 246 | DONE（1000 轮迭代 261） |
| REQ-EXC-290 | 财务/程序表 caption | Latest snapshots / trend / programs 三表 | a11y 最后补全 | view | rnd-finance 16 / program-pages 69 | DONE（1000 轮迭代 262） |
| REQ-EXC-291 | 258 最终回归 | live gate 5 项 + 页面18 + 角色20 + strict 8 | 全 PASS；READY | docs | 全绿 | DONE（1000 轮迭代 263） |

## 验证命令

```powershell
php material\platform\bin\verify.php
php material\platform\bin\snapshot.php
php -S 127.0.0.1:8091 -t material\platform\public material\platform\public\router.php
```
