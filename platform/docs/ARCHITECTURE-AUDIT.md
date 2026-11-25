# material/platform 代码架构审计（只读）

> 审计方式：只读代码/文档，未改业务代码、未连库、未执行迁移与删除。
> 本文件是本次审计**唯一新增产物**。

## 0. 快照与范围

| 项 | 值 |
|---|---|
| 仓库 | `E:\patent-sys\material\platform`（旧 `material/` 未在范围内） |
| 分支 / 提交 | `ai-test` / `48df92c` "AI test: 40k realtime presence and scale model" |
| 版本 | `VERSION` = 1.56.0，`RELEASE` = `git-ai-test-v1.56.0` |
| 实测时间 | 2026-11-25 21:50–22:20 +08:00 |
| 排除目录 | `storage/`、`public/uploads/`、`storage/qa-tools/node_modules/` |

**重要前提（影响可复现性）**：审计期间工作树被并发修改（VERSION 1.54.0 → 1.56.0，`app/Router.php` 两次被改、`tests/` 一度被移走又恢复、`manifest.json` 于 22:07:35 重新生成、并新增 `PdoCommentRepository`/`comments.php`/`047_universal_comments.sql`）。本文所有数字均为上述提交下的一次性测量（命令见 §16）；`app/Router.php` 行数在 **1,281–1,310** 之间波动，正文统一按 1,281 记录。结构性问题（未接线代码、鉴权缺口、CSP 冲突等）在快照前后均成立。

---

## 1. 分层与模块地图

### 1.1 实际分层（与命名不完全一致）

```text
public/index.php                入口（仅 require bootstrap + CuiRouter::dispatch）
  └─ app/bootstrap.php          常量 / 9 目录手写自动加载 / session / 安全头 / 全局异常
      ├─ app/Router.php         路由表(53 GET) + 45 个内联 POST"控制器" + 6 个特判路径
      │   ├─ app/Security/*     会话认证 Auth / RBAC / 限流 / 商家上下文
      │   ├─ app/Domain/*       部分纯领域服务（27 类）
      │   ├─ app/Repository/*   38 个 PDO 仓储（19 个 PdoXxx）
      │   ├─ app/Storage/*      本地文件/BOM/图片上传
      │   └─ framework/*        Cui UI 类库（26 个）+ components（17 个）
      ├─ views/pages/*.php      51 个页面：既是视图、也是数据加载器（32 个直连 DB）
      └─ app/Api.php            13 个 /api/v1 端点（JSON 外壳，非 REST 资源层）
```

### 1.2 名义分层 vs 实际职责

| 名义层 | 目录 | 文件 | 行数 | 实际职责 |
|---|---|---:|---:|---|
| 入口/框架 | `public/` | 2 | 17 | 仅转发 |
| 启动/路由 | `app/*.php` | 3 | ≈1,600 | `Router.php` 1,281 行（快照），事实上的 Controller 层 |
| Domain | `app/Domain/` | 27 | 1615 | 纯计算（`Pricing`、`StateMachine`、`BomCsvParser`），无框架依赖 |
| Repository | `app/Repository/` | 38 | 3548 | PDO 仓储 + 可靠性组件（Outbox/Saga/Inbox，**未被调用**） |
| Data（引擎） | `app/Data/` | 35 | 19860 | 22 个"业务引擎" God 类，**74.9% 不可达**（见 §3.6） |
| Security | `app/Security/` | 8 | 373 | Auth/Rbac/限流/租户上下文/删除守卫 |
| Storage | `app/Storage/` | 6 | 176 | 本地文件、BOM、图片上传 |
| Infra | `app/Infra/` | 1 | 35 | 仅 `Database`（懒连接） |
| View | `views/pages/` | 51 | 2749 | **视图 + 控制器 + 数据访问**（32 个直接 `Database::pdo()`） |
| UI 框架 | `framework/` | 26 | 1005 | `Cui*` 类与 17 个组件 |
| 运维/自动化 | `bin/` | 74 | 4236 | 74 个 CLI（40 个是 markdown 任务队列工具） |
| 测试 | `tests/` | 105 | 11630 | 独立进程脚本，自带断言 helper |
| 配置 | `config/` | 3 | 286 | app/database/category-pages |
| API 契约 | `api/openapi.json` | — | 55 行 | **与实现不一致**（见 §12） |

**关键结论：项目不存在真正的 Controller 层与 Service 装配层。** 写操作全部内联在 `app/Router.php::run()`；读操作 32/51 直接写在 `views/pages/*.php` 里。`app/Data` 里的大量"领域引擎"既没有被 Router 调用，也没有被视图调用。

### 1.3 模块清单（按业务域）

| 域 | 层文件 | 是否接线到请求路径 |
|---|---|---|
| 目录/搜索/详情 | `views/pages/{search,category,detail,shop,shops,legacy-parts}.php`、`app/Repository/Pdo{Catalog,Listing,LegacyPart}*` | 是 |
| BOM/报价 | `views/pages/{bom,quote}.php`、`app/Domain/{Pricing,BomCsvParser,BomMatcher}`、`app/Storage/BomUploadService` | 是 |
| 订单/结算/支付 | `app/Domain/{OrderService,SettlementService,OrderStore}`、`app/Repository/PdoSandboxPaymentRepository` | 部分（`PaymentService`/`PaymentCallbackService` 未接线） |
| 点评/信用 | `app/Repository/Pdo{Review,Credit}Repository`、`app/Domain/{CreditScoring,ReviewPolicy,CreditHistory}` | 是 |
| 消息/在线 | `app/Repository/Pdo{Messaging,Presence}Repository`、`views/pages/messages.php` | 是 |
| 供应链 RFQ/总账/售后 | `app/Data/{RfqEngine,GeneralLedger,AfterSalesService,InvoiceTaxEngine,...}` | **否（0 调用）** |
| 可靠性 | `app/Repository/{Outbox,Saga,IdempotentConsumer}`、`app/Data/{CircuitBreaker,DegradationManager,...}` | **否（仅测试引用）** |
| 安全 | `app/Security/*` | 部分 |
| 企业/CRM/供应商 | `views/pages/{enterprise*,customers,suppliers}.php`、`Pdo{Enterprise,BuyerCrm,Supplier}*` | 是 |
| 自动化/项目治理 | `bin/*-queue-{mark,status}.php` + `docs/*QUEUE*.md` | 仅 CLI |

---

## 2. 代码规模与结构指标（一次快照）

| 指标 | 数值 | 说明 |
|---|---:|---|
| PHP 文件 | **379** | 排除 node_modules/vendor/storage |
| PHP 代码行 | **47,132** | |
| 类 / 接口 / 抽象类 | **141 / 4 / 0** | 接口仅 `MaterialRepository`、`OrderRepository`、`Storage`、`ImageStorage` |
| 命名空间 | **0** | 全库零 `namespace`、零 `use`，纯全局类名 |
| 页面（view 文件） | **51** | 路由表引用 50 个，`error.php` 由 403/404 复用 |
| 路由表 GET 条目 | **53** | 其中 `/health` 是死条目（在遍历前已 return） |
| 内联 POST 处理块 | **45** | 全部写在 `Router::run()` 内 |
| `/api/v1` 端点 | **13** | `app/Api.php` |
| 特判路径 | **6** | `sitemap.xml`、`/enterprises/sitemap.xml`、`parts.csv`、`/api/messages/poll`、`/api/presence/online`、`/logout` |
| HTTP 入口合计 | **≈117** | 53+45+13+6 |
| 测试文件 | **105** | 纯领域 59 / SQLite 内存 40 / 依赖真库 6 |
| 测试断言调用点 | **1,860** | 但 115 处自定义 helper 声明重复（见 §12.2） |
| CLI 脚本 | **74** | 项目管理类 40、审计类 6、DB 操作 9、种子 7、其他 12 |
| SQL 文件 | **54** | `database/*.sql` 39 个（007–045 + dev-schema）+ `database/generated/*` 15 个 |
| 文档 | **173 个 md / 22.0 MB** | 其中 15 个任务队列 md 占 **20.6 MB（93.3%）** |
| 最大单文件 | `app/Data/RfqEngine.php` **2,748 行** | 见 §4 |
| 最大单方法 | `app/Router.php::run()` **≈1,200 行** | 见 §4 |
| 不可达类 | **46 个 / 20,315 行** | 占 `app/` 行数 **74.9%** |

---

## 3. 依赖方向与耦合

### 3.1 依赖方向（实际）

```text
public → bootstrap → Router ─┬→ Security(Auth/Rbac) ─→ Infra(Database)
                             ├→ Domain（少量）        ─→ Repository ─→ PDO
                             ├→ Repository（直接 new，45 处）
                             └→ CuiPage::render → views/pages/* ─→ Repository（直接 new，40 处）
                                                                  └→ Data/*（22 个引擎，0 处）
Api → Domain + DemoData + Repository(ApiToken) + Security(ApiAuth)
bin → 任意层（含 Database/Repository 直连）
tests → 任意层（含 app/Data 死代码）
```

**违规方向**：视图（表现层）→ 仓储/PDO（数据层）反向依赖 40 处，使视图无法脱离 MySQL 测试；`app/Router.php` 直接 `new Pdo*` 45 处，绕过装配层并与视图重复实例化。

### 3.2 耦合热点（按证据量化）

| 热点 | 证据 |
|---|---|
| `app/Router.php` 集中所有写逻辑 | 43 处 `Database::configured()`、101 处 `Cui::flash()`、44 处 CSRF 校验、38 处 `catch (Throwable)`、5 处内联 `prepare()` |
| 视图直连数据库 | 32/51 视图出现 `Database::pdo()/configured()`；40 处 `new Pdo*Repository` |
| 单页多仓储 | `views/pages/detail.php` 在视图内实例化 6 个仓储（`Commerce`/`Review`/`Credit`×2/`Store`/`Comment`）+ 1 个 Presenter；`shop.php` 3 个（`Store`/`Review`/`Credit`） |
| 全局静态访问器 | `Auth`/`Rbac`/`Cui`/`Database` 全部静态调用，无注入点（`Database::pdo()` 单例 + `Auth` 读 `$_SESSION`） |
| 演示数据耦合 | 11 个视图直接调用 `DemoData::`（15 处），替换真实数据源时必须改视图 |
| 表结构耦合 | 84 处 `SELECT *`；14 处 `listing JOIN material` 片段散落在 9 个文件 |

### 3.3 自动加载的脆弱性

`app/bootstrap.php` 注册的自动加载是**按类名的 9 目录线性探测**（`framework/`、`framework/components/`、`app/`、`app/Data/`…`app/Storage/`）：

- 同一类名在不同目录会静默命中第一个，**无命名空间隔离**；
- 类名与文件名必须完全一致，`PdoPresenceRepository` 这类新增类必须手动落在已知目录；
- 目前 141 个类全部共享全局命名空间，`Auth`、`Api`、`Database`、`Storage` 这类名字一旦与将来引入的第三方库冲突，会直接 fatal。

### 3.4 死代码（最严重的结构问题）

从 `app/Router.php`、`app/Api.php`、`app/bootstrap.php` 做可达性 BFS（按类名引用）：

- 可达类 **71 个**，不可达 **46 个**，不可达代码 **20,315 行 = `app/` 的 74.9%**；
- 不可达且体量最大的：`RfqEngine` 2,748、`InvoiceTaxEngine` 2,285、`AfterSalesService` 2,150、`CreditTermsEngine` 1,740、`GeneralLedger` 1,407、`InventoryValuation` 1,333、`ProjectTaskBoard` 1,044、`EnterpriseSearchIndexer` 942、`WarehouseAllocator` 908、`SupplierQualification` 905；
- 可靠性组件全部不可达：`OutboxRepository`、`IdempotentConsumer`、`SagaCoordinator`、`CircuitBreaker`、`DegradationManager`、`BackpressureQueue`、`MetricsRegistry`、`VersionedCache`、`AuditTrail`、`TenantGuard`、`SecretBox`、`ReadWriteRouter`、`ShardRouter`、`ApiGateway`、`AccessControl`、`DatabaseDeleteGuard`。

> 这些类的唯一调用者是 `tests/*.php` 与 `bin/verify.php`（后者只是 `class_exists()` 点名）。**43/105 个测试文件测的是不可达代码**，因此 1,860 条断言对现网行为几乎没有保护力。

### 3.5 依赖注入现状

- 无容器、无配置装配；构造函数注入只出现在少数仓储/服务（`SagaCoordinator(PDO)`、`ImageUploadService(PDO, ImageStorage, Repo)`）；
- 唯一工厂 `app/Repository/CatalogRepositoryFactory.php` 只解决"演示/真实目录数据源"一个开关（`CATALOG_SOURCE`）；
- 其余 37 个仓储全部在调用点 `new Pdo*(Database::pdo())`。

### 3.6 循环/双向依赖

未发现类级循环（全局类名 + 无命名空间使引用方向单一）。真正的环路在**层间**：`Router → Repository → PDO` 与 `View → Repository → PDO` 并存，同一个查询逻辑在 Router 与 View 中可能各写一遍（如点评列表 / 信用重算）。

---

## 4. 上帝类 / 超长文件

### 4.1 超长文件（>800 行）

| 文件 | 行数 | 方法数 | 公开方法 | 问题 |
|---|---:|---:|---:|---|
| `app/Data/RfqEngine.php` | 2748 | 49 | 10 | 询价/比价/账期/合同全塞一个类；不可达 |
| `app/Data/InvoiceTaxEngine.php` | 2285 | 55 | 15 | 发票+税+校验；不可达 |
| `app/Data/AfterSalesService.php` | 2150 | 63 | 33 | 售后/RMA/退款状态机；不可达 |
| `app/Data/CreditTermsEngine.php` | 1740 | 43 | 10 | 账期/授信；不可达 |
| `app/Data/GeneralLedger.php` | 1407 | 35 | 20 | 复式记账；不可达 |
| `app/Data/InventoryValuation.php` | 1333 | 33 | 5 | 计价；含 510 行 `value()` |
| **`app/Router.php`** | **1281** | **5** | **2** | **`run()` 单方法 ≈1,200 行**，含 45 个 POST 分支 |
| `app/Data/ProjectTaskBoard.php` | 1044 | 47 | 33 | 项目看板；不可达 |
| `app/Data/EnterpriseSearchIndexer.php` | 942 | 32 | 19 | 搜索索引；不可达 |
| `app/Data/WarehouseAllocator.php` | 908 | 23 | 5 | 仓库分配；不可达 |
| `app/Data/SupplierQualification.php` | 905 | 33 | 13 | 供应商资质；不可达 |
| `app/Data/PricingEngine.php` | 828 | 30 | 8 | 价格引擎；不可达 |
| `app/Data/ShipmentTracker.php` | 812 | 24 | 20 | 物流；不可达 |

### 4.2 超长方法（>250 行）

| 方法 | 行数 | 备注 |
|---|---:|---|
| `Router::run()` | ≈1200 | 单方法 45 个 POST 分支 + 53 路由匹配 + 权限 + 错误处理 |
| `InventoryValuation::value()` | 510 | |
| `RfqEngine::buildQuoteModel()` | 501 | |
| `InvoiceTaxEngine::match()` | 388 | |
| `AfterSalesService::evaluateNormalized()` | 306 | |
| `PaymentReconciliation::reconcile()` | 295 | |
| `WarehouseAllocator::plan()` | 274 | |
| `PricingEngine::priceLine()` | 256 | |
| `GeneralLedger::validateEntry()` | 253 | |

**评价**：`app/Data` 的引擎类普遍是"一个业务域一个类"，方法多、分支深、无子协作对象；`Router::run()` 则是典型 God Method，任何写路径改动都要动同一个方法与同一个文件，代码评审与冲突成本最高（审计期间该文件确被并发修改）。

---

## 5. 重复实现

| 重复对象 | 证据 | 影响 |
|---|---|---|
| CSRF 校验样板 | `Router.php` 44 处 `!is_string($token) \|\| !hash_equals(Cui::csrf(), $token)` | 改校验策略要改 44 处 |
| "配置了 DB 才写" 样板 | 43 处 `if (Database::configured()) { try { ... } catch (Throwable) { Cui::flash('x_error', ...) } }` | 未配置 DB 时写操作**静默丢弃**（无提示），用户以为已保存 |
| 错误闪现 | 72 处 `Cui::flash('<域>_error', ...)`，键名各写一套 | 无统一错误通道，前端无法一致提示 |
| 测试脚手架 | 105 个测试文件里 **115 处** `function check()/same()/ob_check()/xx_check()` 重复声明 | 无法同进程聚合运行（函数重声明直接 fatal），只能一文件一进程 |
| 队列工具 | `bin/` 中 markdown 队列脚本共 17 个（`*-mark.php` 7 个、`*-status.php` 10 个）；行级 Jaccard ≥0.4 的有 9 对（如 `dev-queue-mark` vs `ui-queue-mark` = 0.54、`com-queue-mark` vs `dbx-queue-mark` = 0.48） | 同一份"读 md 表格→统计→取 next"逻辑复制十余次 |
| 金额格式化 | `Cui::money()` 实现完整但**调用 0 次**；同时 45 个文件 **146 处** 各自 `number_format()`（`views/pages/finance.php` 31 次、`project-detail.php` 13 次） | 分/元、保留位数、¥ 前缀各处不一 |
| 目录查询片段 | 14 处 `listing JOIN material` 分散在 9 个文件（`PdoCategoryCatalogRepository`、`PdoCreditRepository`、`PdoListingRepository`、`PdoListingReview`、`PdoSellerListingRepository`、`PdoStoreRepository`、`bin/category-alerts.php`、`bin/category-data-audit.php`、`views/pages/admin-category-quality.php`） | 口径易漂移（哪张表带 `deleted_at`、哪个状态算在售） |
| 信用重算流程 | `Router.php` 三处相同块（`/p/{id}/reviews`、`/admin/reviews/(approve\|reject)`、`/admin/reviews/{id}/hide`）：查 review → `recalculateMaterial` → 条件 `recalculateMerchant` | 任一处漏改即信用户数不一致 |
| 视图内仓储实例化 | 40 处 `new Pdo*`（`detail.php` 7、`shop.php` 7…） | 与 Router 重复装配 |
| 项目管理文档 | `docs/` 15 个队列 md，合计 20.6 MB（`DB-OPTIMIZATION-KNOWLEDGE-QUEUE-50000.md` 9.93 MB、`DEV-TASK-QUEUE-20000.md` 2.67 MB） | 每次 `bin/snapshot.php` 全量 hash 这些文件 |

---

## 6. 路由一致性

### 6.1 三种路由机制并存

1. **路由表**：`app/Router.php::__construct()` 的 `$routes`（53 条 GET，带 `permission`/`layout` 元数据）；
2. **内联分支**：`run()` 顶部的 45 个 `if ($path === … && $method === 'POST')`，权限/错误处理各写各的；
3. **正则分支**：25 处 `preg_match('#^/…$#')`（`/projects/{id}/*`、`/reviews/*`、`/admin/*`、`/seller/images/*`）。

同一 URL 空间的规则分散在 3 处，无法静态生成"路由清单"。`bin/verify.php` 因此维护了 **338 条硬编码路径清单**（含已不存在的旧 `class/*.php`），与代码无机械一致性校验。

### 6.2 方法语义不一致

- `method !== 'GET' && !== 'HEAD'` 时统一返回 **405 `仅支持 GET`**（`Router.php` 末尾），因此对任何未注册的 POST 路径也报 405 而非 404；
- `if ($path === '/logout')` **不判断方法**：GET/POST/任意方法都会退出登录；
- `/health` 同时存在于 `$routes`（`'json' => true`）和前置分支，前者永不可达；
- 特判 JSON 接口（`/api/messages/poll`、`/api/presence/*`）不在 `/api/v1` 下，也不经过 `Api::dispatch()`，既无 API Token 鉴权也无速率限制。

### 6.3 响应约定不一致

| 场景 | 行为 | 证据 |
|---|---|---|
| CSRF 失败（大多数） | `http_response_code(403); return;` → **空响应体** | 40 处 |
| CSRF 失败（`/login`、`/seller/listings`、`/bom/upload`、`/p/{id}/reviews`） | flash + 302 | 4 种不同文案 |
| 无权限（路由表路径） | 302 到登录 / 403 错误页 | `CuiPage::render('error', …)` 1 处 |
| 无权限（`/admin/listings/*`） | `Cui::json(['error'=>…], 403)` → 表单页面直接显示裸 JSON | 2 处 |
| 演示模式无 DB | 部分分支 flash 提示，部分**静默 no-op** | 43 处 `configured()` 无 else |
| 未捕获异常 | 全局 handler 写 `storage/logs/error.log`；`APP_DEBUG=true` 时回显文件路径与堆栈 | `app/bootstrap.php` |

---

## 7. 视图一致性

- **转义总体良好**：51 个视图共 **418 处 `CuiHtml::e()`**，仅 5 处裸 `echo $var`，未发现未转义的用户输入直接输出（抽查 `$_GET`/`$_POST` 参与输出的行）。
- **但视图承担控制器职责**：32/51 直接连库；`views/pages/analytics.php` 甚至用 `$pdo->query()` 跑两条 5000 行的全表聚合；`views/pages/admin-category-quality.php` 用 `$pdo->query()` 做 `JSON_EXTRACT` 统计。
- **CSP 与内联脚本冲突（功能性缺陷）**：`app/bootstrap.php` 下发 `script-src 'self'`（无 `'unsafe-inline'`、无 nonce），但 3 个视图输出内联 `<script>`：`views/pages/messages.php`（3 秒轮询 + presence 心跳）、`views/pages/category.php`、`views/pages/enterprise-detail.php`。**在真实浏览器中这些脚本会被 CSP 拦截**，即消息轮询/在线心跳/品类交互在启用 CSP 后不工作——说明未做过浏览器端验证（`storage/qa-tools` 有 Puppeteer 环境，但无 CI 证据）。
- 布局一致性尚可：全部视图经 `CuiPage::render()` → `CuiLayout::start/end`，四套外壳（app/pda/auth/print 预留）。
- 未发现近似重复的视图（两两 Jaccard < 0.5），页面本身是各自独立的，问题在数据访问方式而非拷贝。

---

## 8. 权限一致性（重点缺口）

### 8.1 GET 路由：53 条中仅 19 条声明 `permission`

无任何权限声明的 34 条包含敏感运营页：

`/finance`、`/analytics`、`/leads`、`/customers`、`/suppliers`、`/materials`、`/inventory`、`/supply-chain`、`/projects`、`/projects/{id}`、`/enterprise/materials`、`/enterprise/followup`、`/support`、`/messages`、`/account`、`/enterprises`…

这些页面在视图中才做**局部**判断（15 个视图出现 `Auth::check()`/`Auth::can()`），且大多只是"未登录则提示"，不是拒绝。示例：`views/pages/finance.php` 未登录也能渲染页面骨架并调用 `PdoFinanceRepository`（`Auth::id()` 为 null）；`views/pages/analytics.php` 完全无 `Auth` 调用，DB 配置后任何匿名访客都能看到平台 GMV、Top 买家/卖家。

### 8.2 POST：45 个处理块中 23 个没有 `Auth::can()`（只有 `Auth::check()` 或更弱）

仅要求"已登录"即可写的操作（任意 buyer 账号都能调用）：

| 处理块 | 影响 |
|---|---|
| `POST /materials` | 建/改物料主数据 |
| `POST /suppliers`、`POST /suppliers/qualification` | 建供应商、录资质 |
| `POST /customers`、`POST /customers/opportunity` | 建客户/商机 |
| `POST /leads` | 建线索 |
| `POST /inventory` | 改库存政策并触发预测生成 |
| `POST /enterprise/followup`、`POST /enterprise/materials` | 建跟单、提物料申请、**签核审批**（`action=approve`） |
| `POST /projects/{id}/demand\|bom\|contract\|allocate\|forecast\|shortages/refresh\|alternative\|quote` | 项目需求/BOM/合同/分配/预测/报价全链路 |
| `POST /messages`（含建群、撤回） | 消息 |

`POST /enterprise/materials` 的 `action=approve` 允许任何登录用户为自己提交的申请做签核（无审批人/角色校验），是明确的越权路径。

### 8.3 权限模型本身

`app/Security/Rbac.php` 只有 5 角色 × 11 权限的静态矩阵（`admin` 为 `*`），无资源级/数据级授权；`app/Data/AccessControl.php`（RBAC+ABAC）存在但不可达。`app/Security/MerchantContext.php` 只在图片上传两处使用（`/seller/images/*`），是少见的"资源归属校验"，但未推广到订单、结算、消息、BOM。

### 8.4 一致性小结

| 维度 | 结论 |
|---|---|
| 认证 | 统一走 `Auth`（session），登录后 `session_regenerate_id(true)` ✔ |
| 授权 | **无单一执行点**：19 条路由元数据 + 15 个视图内判断 + 23 个"仅登录"POST |
| 租户/商家隔离 | 基本缺失（仅 1 处 `MerchantContext::canAccessStore`） |
| 审计 | 无落库审计（见 §10.6） |

---

## 9. 错误处理一致性

| 维度 | 现状 | 证据 |
|---|---|---|
| 全局兜底 | `set_exception_handler` 写 `storage/logs/error.log`（追加、无轮转、`@` 抑制失败） | `app/bootstrap.php` |
| 调试泄漏 | `APP_DEBUG` 硬编码 `true`；500 页输出 message+file+line；`Api.php` 500 返回 `$e->getMessage()` | `config/app.php`、`app/Api.php` |
| 局部捕获 | 243 个 `catch`；其中 **16 处空 catch / 静默吞掉**（8 个视图 + 6 个仓储 + `SagaCoordinator` 补偿失败） | 见 `views/pages/analytics.php`、`views/pages/finance.php`、`SagaCoordinator::compensate` |
| 用户可见错误 | 72 处 `flash(...error...)` + 40 处空 403 + 2 处裸 JSON | 无统一错误码 |
| 校验 | 各 handler 内手写 `throw new InvalidArgumentException('…')`，错误文案直接透传前端 | 无 Validator/规则表 |
| 事务失败 | 9/38 仓储使用 `beginTransaction`；多写仓储多数无事务 | 见 §10.4 |
| 观测 | 无 correlation 之外的上下文（有 `X-Request-Id`、`APP_REQUEST_ID` ✔），无结构化日志/指标 | `app/Data/MetricsRegistry` 不可达 |

---

## 10. 可靠性现状与缺口

### 10.1 已有代码（质量尚可但全未接线）

| 能力 | 实现 | 接线状态 | 关键缺陷 |
|---|---|---|---|
| 事务性 Outbox | `app/Repository/OutboxRepository.php`（`integration_outbox`，event_key 幂等） | **0 处生产调用** | `markFailed()` 把状态置 `failed`，而 `claim()` 只取 `status='pending'` → **失败事件永不重试**；无 `SKIP LOCKED`/租约、无最大重试、无死信表、无 worker 脚本 |
| 幂等消费者 Inbox | `app/Repository/IdempotentConsumer.php`（`integration_inbox`） | 0 处 | `processing` 状态无租约/超时回收，进程崩溃即永久卡死；无清理任务 |
| Saga | `app/Repository/SagaCoordinator.php`（`saga_instance/saga_step`，逆序补偿） | 0 处 | 无中断恢复（`running` 永不推进）；补偿失败被 `catch (Throwable) {}` 静默 |
| 熔断 | `app/Data/CircuitBreaker.php`（closed/open/half-open，可注入时钟） | 0 处 | 状态在对象内存中；PHP-FPM 每请求新实例 → 无跨请求意义，必须接共享存储 |
| 降级 | `app/Data/DegradationManager.php`（normal/degraded/read_only/offline） | 0 处 | 无配置来源、无 HTTP 层开关（`canWrite()` 无人调用） |
| 背压队列 | `app/Data/BackpressureQueue.php`（有界/重试/死信/重投） | 0 处 | 纯内存数组 |
| 指标 | `app/Data/MetricsRegistry.php`（Prometheus 文本） | 0 处 | 无 `/metrics` 路由；进程内数据 |
| 缓存 | `app/Data/VersionedCache.php`（文件原子替换 + 版本失效） | 0 处 | 未用于任何热点页 |
| 读写分离/分片 | `app/Data/{ReadWriteRouter,ShardRouter}.php` | 0 处 | 仅测试 |
| 一致性校验 | `app/Data/DataConsistencyChecker.php` | 仅 `bin/data-validate.php` | 无定时执行 |

### 10.2 真实请求链路的可靠性现状

- **写操作基本是"单条 SQL + try/catch + flash"**，没有事务边界、幂等键、重试、补偿；
- 只有两处幂等：`PdoListingWriter`（`idempotency_key`）、`PdoSandboxPaymentRepository`（`create(idempotency_key)`）；
- 支付/分账是**内存模拟**（`docs/RISK-REGISTER.md` R4 已登记），`PaymentService`/`PaymentCallbackService` 不可达；
- 没有任何后台 worker / crontab / 队列消费进程（`bin/` 里 `integration_outbox|saga_instance|integration_inbox` 只出现在 `bin/query-audit.php` 与 `bin/verify.php` 的字符串中）。

### 10.3 并发与竞态

- `OutboxRepository::claim()` 用"事务内 SELECT + 逐行 UPDATE ... WHERE status='pending'"（依赖 `rowCount()`），无 `FOR UPDATE SKIP LOCKED`，多进程会做重复 SELECT 且串行争锁；
- `PdoMessagingRepository::markRead()` 每次轮询都 `MAX(id)` + 全量 update + 逐条 receipt 写入（N+1），而 `/api/messages/poll` 每 3 秒被调用一次（`views/pages/messages.php` 内联脚本），写放大明显；
- 点评防刷：`hasReviewed` + `recentCount` 先查后插，**非原子**，并发可绕过"一人一评"。

### 10.4 事务覆盖

- 38 个仓储中仅 **9 个**出现 `beginTransaction`（`PdoEnterpriseMaterialRepository`、`PdoListingReview`、`PdoListingWriter`、`PdoMaterialImageRepository`、`PdoMessagingRepository`、`PdoSandboxPaymentRepository`、`PdoSupplyChainRepository`、`PdoSupplyFollowupRepository`、`OutboxRepository`）；
- 多写入但无事务：`PdoReviewRepository`（6 处写）、`PdoEnterpriseRepository`（7 处）、`PdoCreditRepository`、`PdoMerchantKycRepository`、`PdoServiceTicketRepository`、`PdoBuyerCrmRepository`、`PdoSupplierRepository`、`ApiTokenRepository`、`IdempotentConsumer`、`SagaCoordinator`；
- 典型不一致：`/p/{id}/reviews` 先插点评，再 `recalculateMaterial` + `recalculateMerchant`，三步无事务；`/admin/reviews/*` 审核后同样分步重算。

### 10.5 容量/性能风险

- `/admin/credits/recalculate` → `PdoCreditRepository::recalculateAll()`：`SELECT id FROM material` 全表 + 对每个物料/店铺 N+1 upsert，请求内同步执行；
- `views/pages/analytics.php`、`views/pages/admin-category-quality.php`：请求内全表聚合（`LIMIT 5000` + `JSON_EXTRACT`）；
- 84 处 `SELECT *`，无字段裁剪；
- 仅品类页设置 `Cache-Control: public, max-age=60`（`Router.php` 路由循环内），其余页面无缓存/ETag。

### 10.6 审计链

`app/Data/AuditTrail.php`（哈希链 + PII 脱敏）实现完整但**不可达**；`audit_log` 表无任何请求路径写入；登录成功/失败、权限变更、KYC 审核、支付/退款、review 隐藏均无审计记录。`docs/SECURITY-PERF.md` 的"已知缺口"也未列此项。

---

## 11. 安全现状

| 主题 | 现状 | 证据 / 风险 |
|---|---|---|
| 认证来源 | 默认 **demo 模式**：5 个内存账号共用 `demo123` 的 bcrypt 哈希；仅当 `AUTH_SOURCE=db` 才走 `PdoAuthRepository`（`password_verify`） | `app/Security/Auth.php::source()`。默认装配下任何环境都是演示账号 |
| 密码哈希 | DB 路径用 `password_verify`，无 `password_needs_rehash`/Argon2id | `app/Repository/PdoAuthRepository.php` |
| 会话 | `Wuge_sid`，`HttpOnly` + `SameSite=Lax` ✔；`secure=false` **硬编码** | `config/app.php` |
| CSRF | 全部 44 个 POST 分支校验 ✔；token 每会话固定、登录后不轮换；`/logout` 无校验 | `framework/Cui.php::csrf()` |
| 登录限流 | `LoginThrottle` 存在（5 次/15 分钟），但**状态存在 `$_SESSION`**，清 cookie 即绕过；无 IP/设备维度 | `app/Security/LoginThrottle.php` |
| MFA | 无 | — |
| 越权 | 见 §8：23/45 POST 仅登录即可写；34/53 GET 无权限声明 | — |
| 租户隔离 | 无 `tenant_id/org_id` 过滤；`TenantGuard` 不可达 | `app/Data/TenantGuard.php` |
| 数据暴露 | `/analytics`、`/finance` 等页面把平台级聚合数据暴露给匿名/任意登录用户 | `views/pages/analytics.php` |
| API 鉴权 | `ApiAuth` 存在（Bearer + scope + `ApiRateLimiter`），但 `API_REQUIRE_TOKEN` 默认未设置 → **13 个端点全开放**，含 `POST /api/v1/bom/upload`（写盘） | `app/Security/ApiAuth.php::enabled()` |
| API 限流 | 仅 token 维度、且默认关闭；`/api/messages/poll`、`/api/presence/*` 完全绕过 | `Router.php` 特判分支 |
| 输出转义 | 418 处 `CuiHtml::e()`，HTML 属性统一 `CuiHtml::attrs()` ✔ | `framework/CuiHtml.php` |
| CSP | `default-src 'self'; script-src 'self'` ✔，但被 3 个视图的内联脚本破坏（§7）；`style-src 'unsafe-inline'` 保留 | `app/bootstrap.php` |
| 安全头 | `nosniff`/`X-Frame-Options: SAMEORIGIN`/`Referrer-Policy`/`Permissions-Policy`/HSTS(仅 HTTPS) ✔ | `app/bootstrap.php` |
| 上传 | 图片 `finfo` MIME + `getimagesize` + 5MB + 扩展名白名单；BOM 仅 csv/txt + 1MB；BOM 存 `storage/uploads`（非 public）✔ | `app/Storage/{ImageUploadService,BomUploadService}.php` |
| 上传风险 | 图片落 `public/uploads/materials/`，无独立 `.htaccess`/nginx 禁执行；`mkdir(..., 0777)`；无病毒扫描/对象存储 | `app/Storage/LocalImageStorage.php` |
| 加密 | `SecretBox`（AES-256-GCM + base64 信封）实现良好但**零调用**；KYC 的 `license_no/tax_no`、联系人电话明文入库 | `app/Data/SecretBox.php`、`PdoMerchantKycRepository` |
| 审计 | 无落库审计（§10.6）；`docs/SECURITY-PERF.md` 宣称的"审计"仅指 UI 回溯页 | — |
| 删除治理 | `app/Security/DatabaseDeleteGuard.php` 能识别 DELETE/TRUNCATE/DROP/CASCADE，但只有 `bin/db-delete-guard.php` 使用；`AGENTS.md` 的人工确认流程无代码强制 | 见 `docs/DATABASE-DELETE-POLICY.md` |
| 调试 | `APP_DEBUG=true` 硬编码 → 生产泄漏堆栈/文件路径 | `config/app.php` |
| 依赖 | 零第三方依赖（无 `composer.json`），供应链面小 ✔ | — |

---

## 12. 可维护性 / 测试覆盖缺口

### 12.1 可维护性

| 项 | 现状 |
|---|---|
| 代码规范 | 379/379 文件 `declare(strict_types=1)` ✔；但零命名空间、零 `use`、无静态分析（无 phpstan/psalm/php-cs-fixer 配置） |
| 文档-代码一致性 | `docs/CODE-MAP.md` 只列 16 条路由（实际 53+45）；`api/openapi.json` 声明 6 个路径（`/api/v1/enterprises`、`/finance/summary`、`/integration/outbox`、`/integration/sagas/{key}`），**Api.php 一个都没实现**；`docs/API.md` 列 11 个端点，缺 `/api/v1/categories*`；`docs/DATA-LAYER.md` 说"没有连接任何数据库"，但 32 个视图直接连库；`docs/SECURITY-PERF.md` 说"无 API 鉴权/限流"，实际有 `ApiAuth`+`ApiRateLimiter`（只是默认关） |
| 清单维护 | `bin/verify.php` 硬编码 338 条文件路径 + 136 个类名，新增文件必须手改，否则"自检"形同虚设；`releases` 目录不存在但 README/deploy 文档都指向它 |
| 仓库体积 | `docs/` 22 MB（20.6 MB 是任务队列 md）；`storage/` 239 MB（`qa-tools` 149.6 MB、`backups` 41.1 MB、`preview` 32.8 MB、46 个 `migration-test-*` 残留目录） |
| 发布机制 | `manifest.json` 对 634 个文件逐一 SHA-256（含 20 MB 队列 md），`bin/verify.php` 每次全量重算；`RELEASE` 单一文件无签署 |
| 命名分散 | flash 键 20+ 种（`login_error`/`review_error`/`seller_error`/`kyc_error`/`msg_error`/`sv_error`/`inv_error`/`fu_error`/`em_error`/`project_error`/`supplier_error`/`crm_error`/`lead_error`/`pay_error`/`api_error`/`commission_error`/`credit_error`/`image_error`/`bom_error`/`category_admin_error`） |

### 12.2 测试

| 指标 | 数值 |
|---|---:|
| 测试文件 | 105 |
| 断言调用点 | 1,860 |
| 重复的断言 helper 声明 | 115（每文件自带 `check()`/`same()`/`xx_check()`） |
| 聚合运行器 | `bin/run-domain-tests.php` 只跑 **11** 个（其余 94 个需逐个手工执行） |
| 纯领域测试 | 59 |
| SQLite 内存测试 | 40（好实践 ✔） |
| 依赖真库测试 | 6（`auth-db-live`、`listing-repo-live`、`db-live`、`reputation-live`、`catalog-source` 等） |
| 触达 Router/Api 的集成测试 | 5（`security.php`、`api.php`、`a11y.php`、`perf.php`、`admin-ui.php`） |
| 测试不可达代码的文件 | **43**（`rfq-engine`、`invoice-tax-engine`、`general-ledger`、`circuit-breaker`、`outbox`、`saga`…） |

**测试质量问题（已核实）**：

1. `tests/security.php` 的"CSP 校验"是**读 `app/bootstrap.php` 源码做字符串包含判断**，不是断言 HTTP 响应头；同理 `X-Frame-Options`、`HSTS` 也是源码 grep。改头不发测试会假绿。
2. `tests/e2e.php` 在服务未启动时打印 `SKIP` 并 `exit(0)` → CI 中等于不跑却报成功。
3. `tests/access-control.php` 测的是不可达的 `AccessControl` 类，与线上 RBAC（`Rbac::can`）无关。
4. 权限矩阵无测试：没有任何测试断言"buyer POST /materials 应 403"这类真实规则。
5. CSRF 只有"token 长度 ≥32""登录页含 `_csrf`"正向断言，**无负例**（错误 token 应 403）。
6. 路由覆盖：53 条 GET + 45 个 POST，`bin/verify.php` 只烟测 20 条 GET、0 个 POST 分支。

---

## 13. 数据 / 迁移 / 发布一致性

| 项 | 现状 | 风险 |
|---|---|---|
| 迁移源 | `database/*.sql` 只有 **007–045**（39 个）；**001–006 缺失**，仅存在于 `database/generated/mats_platform_next/` 与 `.../next2/` 两份副本（各 77 张表） | 从零建库需手工拼两处；两份副本易分叉 |
| 硬编码库名 | generated 目录内 9 处硬编码 `mats_platform_next(2)` 库名；5 处 DROP/TRUNCATE/DELETE | 误连/误删风险（RISK-REGISTER R1 已登记） |
| 幂等性 | 68 条 `CREATE TABLE IF NOT EXISTS` ✔；但 **7 个文件、8 条** `ALTER TABLE ... ADD COLUMN/INDEX` **无幂等保护**（`010`×2、`012`、`014`、`033`、`034`、`039`、`042`×2） | 重跑迁移即失败 |
| 版本账本 | 无 `schema_migrations` 表；`app/Domain/MigrationRunner.php` 不可达 | 无法判断库当前版本 |
| 表定义覆盖 | PHP 引用约 100 张表，`database/` 内仅 68 条 `CREATE TABLE IF NOT EXISTS`（67 张不同表）；核心表 `user/role/org/org_member/store/material/listing/sales_order/sales_order_line/settlement` **在 `database/` 内无 DDL**（只在 generated 001–006） | 新环境 `CATALOG_SOURCE=db` 必挂 |
| 演示/dev schema | `database/dev-schema.sql` 只建 `materials/orders/order_lines`（3 表），与真实仓储用表完全不同 | `bin/dev-db.php` 只能跑 3 个测试 |
| 目录残留 | `database/fixtures/category-samples.json` 80 KB 仅为 `admin-category-quality` 对账 | 可接受 |
| 发布 | `docs/RELEASE-CHECKLIST.md`/`deploy/README.md` 要求 `releases/<id>` 副本，但 `platform/releases/` 不存在 | 文档与现状不符 |
| 备份 | `storage/backups/` 41 MB 存在备份产物 ✔，`bin/db-backup.php` 可用 | 无恢复演练证据 |

---

## 14. 值得保留的做法（避免只挑毛病）

1. **零第三方依赖 + 零 Composer**，攻击面小、部署简单；对纯演示/内网原型是合理取舍。
2. **`declare(strict_types=1)` 100% 覆盖**，类型标注（`array{...}`/`list<...>`）密度较高。
3. **HTML 输出纪律好**：所有组件经 `CuiHtml`；418 处 `e()`；`attrs()` 转义属性；无内联事件处理器。
4. **安全响应头齐全**，`CSP`/`nosniff`/`Referrer-Policy`/`Permissions-Policy`/HSTS 条件发送。
5. **SQL 参数化彻底**：动态拼接只出现在白名单列/整数 LIMIT（`PdoCategoryCatalogRepository` 的 `$order` 为 `match` 白名单、`PdoMessagingRepository::setMemberState` 的 `$k` 走 `in_array` 白名单）；未发现用户输入直接拼接。
6. **上传校验严**：`finfo` MIME + `getimagesize` + 扩展名白名单 + 大小上限 + 随机文件名；BOM 原件存到 `storage/`（非 public）。
7. **删除治理有意识**：`docs/DATABASE-DELETE-POLICY.md` + `AGENTS.md` + `DatabaseDeleteGuard` + `bin/db-delete-guard.php`，代码里确实没有运行时 DELETE（仅 `ArchivePlanner` 生成 SQL 文本）。
8. **风险登记册（`docs/RISK-REGISTER.md`）** 对资金/迁移/演示账号等 P0 风险有清楚登记（R1–R16）。
9. **可靠性组件的接口设计**（outbox/inbox/saga/熔断/降级/背压/指标/缓存）基本正确，只差装配与运维化；一旦接线可复用。
10. **SQLite 内存测试** 40 个，仓储层可离线验证。

---

## 15. 改进清单

> 说明：每条都给出「证据 → 动作 → 验收」，验收尽量用可执行命令/可观察指标。工作量标注 S（≤0.5 人日）/ M（1–3 人日）/ L（≥5 人日）。
> 顺序建议：P0 全部 → P1-01~06（架构止血）→ 其余 P1 → P2。

### 15.1 P0（阻塞生产/安全/正确性，共 16 条）

#### P0-01 生产禁止调试输出（S）
- 证据：`config/app.php` `'debug' => true` 硬编码；`app/bootstrap.php` 500 页输出 message/file/line；`app/Api.php` 500 返回 `$e->getMessage()`。
- 动作：`debug` 改为 `filter_var(getenv('APP_DEBUG') ?: '0', FILTER_VALIDATE_BOOL)`；新增 `APP_ENV`；500/异常只回 `request_id`。
- 验收：`APP_ENV=production php -S 127.0.0.1:8099 -t public public/router.php` 后 `curl -s -X POST localhost:8099/api/v1/quotes -d 'notjson'` 响应不含 `E:\`、`#0 `、`.php:`；`grep -n "'debug'" config/app.php` 不含 `true`。

#### P0-02 生产禁用演示认证（S）
- 证据：`app/Security/Auth.php::source()` 默认 `demo`；5 账号共用 `demo123` 哈希。
- 动作：`APP_ENV=production` 时 `AUTH_SOURCE!=db` 直接抛异常；`bin/seed-auth.php` 增加强密码校验；启动自检（`bin/healthcheck.php`）报告认证模式。
- 验收：生产模式无 `AUTH_SOURCE=db` 时 `/login` POST 返回 503 且日志有明确错误；`bin/healthcheck.php --url=...` 输出 `auth_source=db`。

#### P0-03 补齐写接口授权（M）
- 证据：45 个 POST 块中 23 个无 `Auth::can()`；`POST /materials`、`/suppliers`、`/customers`、`/leads`、`/inventory`、`/enterprise/*`、`/projects/{id}/*` 仅要求登录。
- 动作：为每个写路由补权限点（`material.write`、`supplier.write`、`crm.write`、`inventory.write`、`project.write`、`enterprise.approve`…），并可依 `Rbac::PERMISSIONS` 配置；`admin.view` 不得作为万能写权限。
- 验收：新增 `tests/authz-matrix.php`：buyer 对上述每个 POST 断言 403、对应角色断言非 403；`php tests/authz-matrix.php` 全 PASS。

#### P0-04 补齐敏感 GET 路由权限（M）
- 证据：53 条 GET 中 34 条无 `permission`，含 `/finance`、`/analytics`、`/leads`、`/customers`、`/suppliers`、`/materials`、`/inventory`、`/supply-chain`、`/enterprise/*`。
- 动作：路由表补 `permission`（如 `finance.view`、`analytics.view`、`crm.view`、`catalog.write`、`supply.view`）；未登录统一 302，登录无权限统一 403 错误页。
- 验收：匿名 `curl -s -o /dev/null -w '%{http_code}' localhost:8099/analytics` = 302；buyer 访问 `/finance?as=seller` = 403（或仅返回自身数据）。

#### P0-05 消除视图直连数据库（L）
- 证据：32/51 视图含 `Database::pdo()/configured()`；`analytics.php`、`admin-category-quality.php` 内直接 `$pdo->query()`；40 处视图内 `new Pdo*`。
- 动作：为每个页面引入 Controller/Presenter（`app/Http/Controller/*` 或 `views` 只接收 `$data`）；把 SQL 移入仓储（如新增 `AnalyticsRepository`、`CategoryQualityRepository`）。
- 验收：`grep -rn "Database::pdo\|Database::configured" views/ | wc -l` = 0；`grep -rn "new Pdo" views/ | wc -l` = 0；`views/pages/analytics.php` 只做渲染。

#### P0-06 统一错误响应通道（M）
- 证据：40 处空 403、2 处 JSON 403、1 处错误页、72 处 flash 文案各自一套。
- 动作：新增 `app/Http/Responder.php`（`HtmlResponder`/`JsonResponder`）+ 错误码常量表；CSRF/权限/校验/演示模式统一走它；403 一律渲染 `error` 页或 JSON `{error:{code,request_id}}`。
- 验收：`grep -c "http_response_code(403)" app/Router.php` 降到 ≤3（仅响应器内）；`tests/security.php` 新增断言：错误 CSRF 返回 403 且 body 含 `request_id`。

#### P0-07 CSP 与内联脚本冲突（S）
- 证据：`app/bootstrap.php` `script-src 'self'`；`views/pages/{messages,category,enterprise-detail}.php` 输出内联 `<script>`（消息 3 秒轮询、presence 心跳、交互）。
- 动作：把 3 段脚本移入 `public/assets/js/`（`messages.js`、`category.js`、`enterprise-detail.js`）并以 `<script src>` 引入；或改为 nonce（每次请求生成并注入 CSP）。
- 验收：`grep -rn "<script" views/` 无无 `src` 的 script；用浏览器（或 Puppeteer）加载 `/messages` 断言控制台无 `Refused to execute inline script`；`tests/a11y.php` 增加 CSP 头断言。

#### P0-08 会话与 CSRF 硬化（M）
- 证据：`config/app.php` `secure=false`、`samesite=Lax`；CSRF token 登录后不轮换；`/logout` 无方法限制、无 CSRF（`Router.php`）。
- 动作：`secure` 由 `APP_ENV`/请求协议推导；登录成功后 `$_SESSION['_csrf'] = bin2hex(random_bytes(32))`；`/logout` 仅 POST + CSRF。
- 验收：HTTPS 场景 `curl -I` 看到 `Set-Cookie: ...; Secure`；GET `/logout` 返回 405；POST 无 token 返回 403；登录前后 `_csrf` 不同（测试断言）。

#### P0-09 API 鉴权默认安全（M）
- 证据：`ApiAuth::enabled()` 仅当 `API_REQUIRE_TOKEN` 为真才启用；默认 13 个端点全开放，含 `POST /api/v1/bom/upload` 写盘。
- 动作：改为默认启用（显式 `API_ALLOW_ANONYMOUS=1` 才关闭，且仅在 `APP_ENV != production` 生效）；`/api/messages/poll`、`/api/presence/*` 迁入 `/api/v1` 并复用 `ApiAuth`/`ApiRateLimiter`。
- 验收：默认启动 `curl -s -o /dev/null -w '%{http_code}' -X POST localhost:8099/api/v1/bom/upload` = 401；`bin/verify.php` 的 API 段仍 PASS（测试内注入 token）。

#### P0-10 迁移单一事实源 + 版本账本（L）
- 证据：`database/` 只有 007–045；001–006 仅在 `database/generated/{next,next2}/` 两份副本；无 `schema_migrations`；`MigrationRunner` 不可达。
- 动作：`database/migrations/001–045` 合并为唯一序列（从 generated 拷入并去硬编码库名）；新增 `schema_migrations(version, checksum, applied_at, applied_by)`；接线 `MigrationRunner`；`bin/migration-plan.php` 依据账本 diff。
- 验收：空库执行 `php bin/migration-run.php --apply` 一次建出 77 张表且写入 45 行账本；重复执行输出 `0 pending`，退出码 0。

#### P0-11 可靠性组件接线（L）
- 证据：`OutboxRepository`/`IdempotentConsumer`/`SagaCoordinator`/`CircuitBreaker`/`DegradationManager` 全部 0 生产调用（仅 tests/verify 引用）。
- 动作：先接 1 条真实链路（下单→支付捕获→分账→通知）：事务内 `outbox.enqueue`，`bin/worker-outbox.php` 消费并 `IdempotentConsumer` 去重；支付外部调用包 `CircuitBreaker` + `DegradationManager` fallback；`/health` 暴露熔断/outbox 水位。
- 验收：新增 `tests/integration-outbox-e2e.php`（SQLite）断言"业务提交与事件入队同事务、失败注入后 3 次重试成功、重复事件只处理一次"；`bin/worker-outbox.php --once` 可跑并有指标输出。

#### P0-12 修复 Outbox 重试与死信（M）
- 证据：`OutboxRepository::markFailed()` 置 `status='failed'`，而 `claim()` 只取 `status='pending'` → 失败事件永久停滞；无最大重试、无死信、无租约。
- 动作：`claim()` 改为取 `pending` 或（`failed` 且 `attempts < max_attempts`）；`markFailed` 保留 `status='failed'` 但保留 `available_at` 可再取；新增 `attempts >= max_attempts` → `dead_letter` 状态与表；`claim` 用 `FOR UPDATE SKIP LOCKED`（MySQL 8）。
- 验收：`tests/outbox.php` 新增 3 条：失败后被再次 claim、达到上限进死信、并发 claim 不重复（模拟两连接）；全 PASS。

#### P0-13 写路径事务边界（M）
- 证据：38 仓仅 9 个用事务；`Router.php` 三段"插点评 + 重算物料 + 重算商家"无事务；`PdoReviewRepository`(6 写)/`PdoEnterpriseRepository`(7 写) 无事务。
- 动作：为多点写操作定义服务方法并包事务（点评发布、review 审核/隐藏、KYC 提交+文档、工单创建+回复、CRM 商机）；移动复杂逻辑出 Router。
- 验收：向 `PdoReviewRepository` 注入"重算失败"后，点评记录不落库（测试断言）；`grep -c beginTransaction app/Repository/*.php` 覆盖所有多写仓储。

#### P0-14 审计落库（L）
- 证据：`AuditTrail` 不可达；`audit_log` 表无请求路径写入；登录/权限/KYC/支付/审核均无审计。
- 动作：新增 `database/046_audit_log.sql`（`audit_log(id, at, actor_id, actor_role, action, resource_type, resource_id, ip, request_id, payload_json, prev_hash, hash)`）；接线 `AuditTrail` 持久化实现；在登录、角色变更、KYC 审核、支付/退款、review 审核、删除类操作写入；`bin/audit-verify.php` 校验哈希链。
- 验收：执行一次 `admin@demo` 审核 KYC 后，`SELECT action FROM audit_log` 出现 `kyc.review`；`php bin/audit-verify.php` 输出 `chain ok, n=N`。

#### P0-15 敏感字段加密（M）
- 证据：`SecretBox` 零调用；KYC `license_no`/`tax_no`/`contact_phone` 明文入库（`PdoMerchantKycRepository::submit`）。
- 动作：用 `SecretBox` 加密 KYC 证照号/税号（`*_enc` 列 + 指纹列用于检索）；密钥来自环境变量 `APP_SECRET_KEY`（`bin/seed-secret.php` 生成）；文档记录轮换流程（`SecretBox::rotate`）。
- 验收：`SELECT license_no FROM merchant_kyc` 无明文（测试用 SQLite 断言列值为 base64 信封且可解密）；缺密钥时启动自检失败并给出提示。

#### P0-16 删除治理代码化（S）
- 证据：`DatabaseDeleteGuard` 仅 `bin/db-delete-guard.php` 使用；运行时无拦截；`AGENTS.md` 流程靠人。
- 动作：在 `Database` 增加 `executeGuarded()`（默认走 `DatabaseDeleteGuard::inspect`，非 `ALLOW_DELETE=1` 且非人工令牌即抛异常）；`bin/db-backup.php` 与删除脚本强制串联；CI 扫描新增含 DELETE/DROP 的 PHP。
- 验收：新增 `tests/delete-guard-runtime.php` 断言 `Database::executeGuarded('DELETE FROM x')` 抛异常；`grep -rn "DELETE FROM\|TRUNCATE\|DROP TABLE" app/ --include=*.php` 仅剩守卫与 `ArchivePlanner`（生成 SQL 文本）。

### 15.2 P1（架构止血与一致性，共 22 条）

#### P1-01 拆分 Router 上帝方法（L）
- 证据：`app/Router.php` 1,281 行、`run()` ≈1,200 行、45 个 POST 分支。
- 动作：抽出 `app/Http/Controller/{Material,Supplier,BuyerCrm,Lead,Project,Review,Admin,Message,Support,Inventory,Enterprise,Kyc,Listing,Payment,Token,Commission,Auth}Controller.php`，每个 `handle(...)`；Router 只做"路径→控制器"映射与中间件（CSRF/权限/错误）。
- 验收：`app/Router.php` ≤300 行；每个 Controller ≤250 行；`bin/verify.php` 路由烟测仍 PASS。

#### P1-02 引入路由元数据单一事实源（M）
- 证据：路由信息散在 `$routes`、45 个内联分支、26 个 `preg_match`；`bin/verify.php` 硬编码 338 条路径。
- 动作：定义 `app/Http/Routes.php` 返回 `[method, pattern, handler, permission, layout]`；由它生成权限清单与文档表；`verify.php` 改为遍历该表。
- 验收：`php bin/routes.php --json` 输出 ≥104 条且与 `Router` 实际分发一致（测试遍历）；`verify.php` 删除硬编码路径数组。

#### P1-03 命名空间 + PSR-4（L）
- 证据：0 处 `namespace`/`use`；`bootstrap.php` 9 目录线性探测自动加载；141 类共享全局命名空间。
- 动作：引入 `composer.json`（仅 autoload，不必引第三方），命名空间 `App\`；分批迁移（Data→Domain→Repository→Security→Http），保留过渡期兼容层。
- 验收：`composer dump-autoload` 后全站烟测通过；`grep -rn "^namespace" app/ | wc -l` ≥ 文件数；`bin/verify.php` 类检查改为 `class_exists('App\...')`。

#### P1-04 依赖注入/服务容器（L）
- 证据：85 处 `new Pdo*(Database::pdo())`（Router 45 + views 40）；仅 1 个工厂。
- 动作：最小容器 `app/Kernel/Container.php`（`singleton`/`factory`/懒加载）；注册仓储与服务；控制器构造函数注入。
- 验收：`grep -rn "new Pdo" app/ views/ | wc -l` ≤ 容器注册文件内的数量（目标 <10）；新增测试可注入内存 SQLite 仓储。

#### P1-05 幂等键全覆盖写接口（M）
- 证据：仅 listing 与 sandbox payment 支持 `idempotency_key`。
- 动作：写接口统一支持 `Idempotency-Key` 头或 `_idempotency` 字段，落 `integration_inbox`/`idempotency_key` 表；重复请求返回首次结果。
- 验收：同一 key 连续 POST `/projects/{id}/demand` 两次，`SELECT count(*) FROM project_demand` 只增 1；测试断言第二次返回与第一次 body 一致。

#### P1-06 测试基础设施（M）
- 证据：105 个测试各自声明 helper（115 处），无聚合 runner；`bin/run-domain-tests.php` 只跑 11 个。
- 动作：抽 `tests/bootstrap.php`（提供 `test()`/`assertSame()`/`skip()`，不再重声明）；`bin/test.php` 自动发现 `tests/*.php` 并以子进程运行、汇总；支持 `--filter`/`--json`。
- 验收：`php bin/test.php` 一次跑完 105 个文件并输出 总数/失败/耗时；单文件内不再出现 `function check(`；CI 脚本调用它。

#### P1-07 死代码治理（L）
- 证据：46 个类 / 20,315 行不可达（74.9%）。
- 动作：按"接线 / 移出 / 删除"三分：把 `PricingEngine`、`CostModel`、`InventoryValuation` 等有业务价值的接入报价/成本页；其余移到 `archive/`（不进 autoload、不进 manifest）；在 `docs/CODE-MAP.md` 标注状态。
- 验收：可达性脚本（§16）输出不可达行数 < 5%；`bin/verify.php` 不再对不可达类做 `class_exists` 点名。

#### P1-08 集成/E2E 门禁（M）
- 证据：`tests/e2e.php` 服务未启动即 `exit(0)`；仅 5 个测试触达 Router。
- 动作：`bin/test.php --e2e` 自动拉起 `php -S 127.0.0.1:8099`（临时端口）+ 结束后关闭；服务未起来则 FAIL 而非 SKIP；补 POST 分支的冒烟（每类至少 1 条：登录、提报、点评、审核、消息、支付创建）。
- 验收：CI 中故意不启动服务时 `bin/test.php --e2e` 返回非 0；正常时覆盖 ≥20 条 HTTP 用例。

#### P1-09 安全测试改为真实断言（M）
- 证据：`tests/security.php` 用源码字符串判断 CSP/HSTS；无 CSRF 负例；无权限矩阵测试。
- 动作：改为起服务后读响应头断言 `Content-Security-Policy`/`X-Frame-Options`/`Strict-Transport-Security`；补 CSRF 错误 token → 403；补 §P0-03 的权限矩阵。
- 验收：`grep -c "file_get_contents(PLATFORM_PATH . '/app/bootstrap.php')" tests/security.php` = 0；测试对每个安全头都有 `get_headers()` 断言。

#### P1-10 权限点细化 + 数据级授权（L）
- 证据：`Rbac` 11 权限 + `admin` 通配；无资源归属校验（仅图片 1 处）。
- 动作：权限点拆到资源粒度（`listing.write.own`、`order.view.any`）；抽象 `Authorization`（`can(permission, resource)`）+ `MerchantContext` 推广到订单/结算/消息/BOM；`TenantGuard` 或等价实现接入。
- 验收：卖家只能看到自己 store 的订单/结算/消息（新增测试 3 条：同 store 200、他 store 403）；`/orders/{id}` 跨店铺访问返回 403。

#### P1-11 登录限流服务端化 + MFA 预留（M）
- 证据：`LoginThrottle` 状态在 `$_SESSION`，清 cookie 绕过；无 IP 维度。
- 动作：改存 MySQL/Redis（`login_attempt(account_hash, ip, at, ok)`）；账号 + IP 双维度；管理员/财务角色预留 TOTP 字段与开关。
- 验收：清 cookie 后连续失败 5 次仍被锁（测试模拟不同 session）；`docs/SECURITY-PERF.md` 更新"限流已服务端化"。

#### P1-12 观测性接线（L）
- 证据：`MetricsRegistry` 不可达；无 `/metrics`；日志无轮转。
- 动作：接线 `MetricsRegistry` 到请求生命周期（请求数/耗时/错误率/DB 耗时）、outbox 水位、熔断状态；新增 `/metrics`（仅内网/令牌）；`error.log` 加轮转（`logrotate` 或按日文件）。
- 验收：`curl localhost:8099/metrics` 返回 Prometheus 文本且含 `http_requests_total`；`storage/logs/` 有按日滚动文件。

#### P1-13 Outbox/Inbox/Saga 运维化（L）
- 证据：无 worker；saga `running` 无恢复；inbox `processing` 无回收。
- 动作：`bin/worker-outbox.php`/`bin/worker-saga.php`（`--once`/常驻、优雅退出、SIGTERM）；租约字段 `locked_until/locked_by`；超时回收；`/health` 暴露积压。
- 验收：kill -9 worker 后重启能继续处理（测试或演练记录）；`/health` 含 `outbox.pending`、`saga.running`。

#### P1-14 迁移幂等（M）
- 证据：8 个文件 `ALTER TABLE ADD COLUMN/INDEX` 无保护。
- 动作：改为 `ADD COLUMN IF NOT EXISTS`/存储过程判断，或由账本跳过已应用版本；`bin/migration-run.php` 支持 `--dry-run`。
- 验收：连续执行两次 `bin/migration-run.php --apply` 均退出码 0 且表数不变。

#### P1-15 文档-实现对齐（M）
- 证据：`CODE-MAP.md` 16 路由 vs 实际 98；`api/openapi.json` 6 路径 0 实现；`API.md` 缺 categories；`DATA-LAYER.md`/`SECURITY-PERF.md` 描述过期。
- 动作：以路由表生成 `docs/CODE-MAP.md` 路由段；`openapi.json` 由 `app/Api.php` 的端点表生成或补齐实现；删除/改写过期断言；`docs/INDEX.md` 标注每篇的"最后校验版本=1.56.0"。
- 验收：`bin/verify.php --check-docs` 校验 CODE-MAP 路由条数与 `routes.php --json` 一致；openapi 路径与 Api 端点 diff 为空。

#### P1-16 仓库瘦身（M）
- 证据：`docs/` 22 MB（队列 md 20.6 MB）；`storage/` 239 MB（qa-tools 149.6、backups 41.1、preview 32.8、46 个 migration-test-*）。
- 动作：任务队列迁到独立目录/仓库（或 `.gitignore`），`manifest.json` 排除 `docs/**QUEUE**`；`storage/` 不入版本库、按需清理（**清理前按 AGENTS.md 走人工确认**）。
- 验收：`du -sh docs` < 3 MB；`git ls-files | grep -c QUEUE` = 0；manifest 文件数下降 ≥ 10%。

#### P1-17 发布产物可复现（M）
- 证据：`platform/releases/` 不存在但文档要求；`bin/snapshot.php` 生成 manifest+副本；`RELEASE` 单文件。
- 动作：`bin/snapshot.php` 生成 `releases/<version>-<commit>/` + `manifest.json`（含 `commit`/`built_at`/`php`）+ 校验和签名；`bin/release-check.php` 校验产物完整性。
- 验收：执行 `php bin/snapshot.php` 后 `releases/` 出现目录，`php bin/release-check.php` 退出码 0；`docs/ROLLBACK.md` 的回滚步骤可执行。

#### P1-18 缓存与性能（M）
- 证据：仅品类页 60s 缓存；84 处 `SELECT *`；analytics/credit 全表聚合在请求内。
- 动作：热门读（首页/品类/详情）接 `VersionedCache`（版本键失效）；关键列表明确字段并加覆盖索引；重操作（信用全量重算、库存预测）改异步任务 + 结果表。
- 验收：`bin/perf.php`（或新增压测）在 100 并发下 P95 不劣化；`/admin/credits/recalculate` 改为入队后立即返回（202）。

#### P1-19 上传安全强化（M）
- 证据：图片落 public 目录、无禁执行配置、`mkdir 0777`、无病毒扫描。
- 动作：`public/uploads/` 加 `.htaccess`/nginx 禁执行；目录权限 0755；图片重编码（`imagecreatefrom*`）剥离 EXIF/元数据；接入对象存储与扫描（可选）。
- 验收：`curl localhost:8099/uploads/materials/.../x.php` 不执行（404/403）；上传含 PHP 代码的伪图片被拒（测试）。

#### P1-20 环境与配置治理（S）
- 证据：`config/app.php` 硬编码 base_url/debug/session；`deploy/README.md` 说 `APP_ENV` 但代码未读。
- 动作：`config/app.php` 全部从环境变量读并做启动校验（缺关键项即 500+ 明确提示）；`.env.example` 补齐 `APP_ENV/APP_DEBUG/APP_SECRET_KEY/SESSION_SECURE`。
- 验收：`APP_ENV=production` 与 `APP_ENV=local` 下 `/health` 回显不同 `env` 字段；`.env.example` 覆盖所有读取的变量（脚本 diff 校验）。

#### P1-21 静态分析与 CI 门禁（M）
- 证据：无 phpstan/psalm/php-cs-fixer/CI 配置。
- 动作：加 `phpstan.neon`（level 5 起步，排除 `app/Data` 未接线类）、`php-cs-fixer` 配置、`bin/ci.php`（语法 + verify + test + 静态分析）。
- 验收：`vendor/bin/phpstan analyse` 0 error（基线允许列表逐步减少）；CI 脚本作为提交前门禁。

#### P1-22 演示数据解耦（M）
- 证据：11 个视图直接 `DemoData::`（15 处）；`CATALOG_SOURCE` 只覆盖目录域。
- 动作：把所有 demo 数据访问收敛到 `DemoMaterialRepository`/新增 `DemoOrderRepository` 等，视图只依赖接口；`/trace` 页显式标注 `data_source=demo|db`。
- 验收：`grep -rn "DemoData::" views/ | wc -l` = 0；页面响应头或 HTML meta 含 `data-source`。

### 15.3 P2（性能/债务/体验，共 18 条）

#### P2-01 金额格式化统一（S）
- 证据：`Cui::money()` 0 调用；146 处 `number_format`（`finance.php` 31 处）。
- 动作：统一用 `Cui::money()`（并支持分/元、整数金额、千分位策略）；补充 `Cui::percent()`。
- 验收：`grep -rn "number_format(" views/ | wc -l` = 0；新增 `tests/ui-money.php` 覆盖 0/小数/大额/单位。

#### P2-02 `SELECT *` 收敛（M）
- 证据：84 处。
- 动作：仓储按用途列名；`SELECT *` 仅保留在 `OutboxRepository` 等内部工具。
- 验收：`grep -rn "SELECT \*" app/Repository | wc -l` ≤ 5。

#### P2-03 目录查询片段收敛（M）
- 证据：14 处 `listing JOIN material` 散落 9 文件。
- 动作：抽 `CatalogQuery`/视图（DB view）统一口径（`deleted_at IS NULL`、`status='listed'`）。
- 验收：`grep -rn "JOIN material" app/ views/ bin/ | wc -l` ≤ 3（集中在 1–2 个仓储）。

#### P2-04 队列脚本合并（S）
- 证据：`bin/` 中 markdown 队列脚本 17 个（`*-mark.php` 7、`*-status.php` 10），9 对行级 Jaccard ≥0.4（`dev-queue-mark` vs `ui-queue-mark` = 0.54）。
- 动作：合并为 `bin/task-queue.php --queue=dev|ui|fin --mark|--status`（配置化队列文件与 ID 正则）。
- 验收：`ls bin/*-mark.php bin/*-status.php | wc -l` = 1；新旧行为 diff 为空。

#### P2-05 CLI 脚本分区（S）
- 证据：`bin/` 74 个脚本混放（项目管理 40 / 审计 6 / DB 9 / 种子 7 / 其他）。
- 动作：`bin/` 只留运维脚本；项目管理脚本移 `tools/`；`bin/README.md` 写清用途、参数、危险级别。
- 验收：`ls bin/*.php | wc -l` ≤ 30；`bin/README.md` 覆盖全部脚本。

#### P2-06 静态资源与 HTTP 缓存（S）
- 证据：仅 `?v=VERSION` 指纹；无 ETag/Last-Modified；assets 未压缩（`app.css` 63 KB、`app.source.css` 64 KB 同时存在）。
- 动作：加内容哈希指纹、ETag；部署侧 gzip/brotli；源码 css 移出 `public/`。
- 验收：`curl -I /assets/css/app.css` 含 `ETag`；`public/assets/css/app.source.css` 不存在。

#### P2-07 presence/在线数据暴露（S）
- 证据：`/api/presence/online` 公开返回在线总数/角色分布（`Router.php` 特判分支）。
- 动作：迁入 `/api/v1` 并要求鉴权/限流，或仅返回自身可见范围。
- 验收：匿名请求返回 401；限流生效（第 N+1 次 429）。

#### P2-08 日志结构化与轮转（S）
- 证据：`storage/logs/error.log` 追加写、无轮转、无字段结构。
- 动作：JSON line（`ts, level, request_id, route, user, ms, code`）；按日分割；保留 N 天。
- 验收：日志首行为合法 JSON；`storage/logs/` 出现按日期文件。

#### P2-09 健康检查增强（S）
- 证据：`/health` 只返回版本/manifest 摘要；不含 DB/outbox/熔断状态。
- 动作：分级 `/health/live`、`/health/ready`（DB ping、outbox 积压、磁盘空间、认证模式）。
- 验收：停掉 DB 后 `/health/ready` 返回 503 且 body 指明 `db` 失败。

#### P2-10 manifest 增量与范围（S）
- 证据：634 个文件全量 SHA-256（含 20 MB 队列 md）。
- 动作：排除 `docs/**QUEUE**`、`tests/**`；支持 `--changed-since`。
- 验收：`manifest.json` 文件数下降 ≥10%；`bin/verify.php` manifest 段仍 PASS。

#### P2-11 分页与 LIMIT 统一（M）
- 证据：硬编码 LIMIT 分散（50/60/200/1000/5000），无统一游标。
- 动作：统一 `Paginator`（cursor/offset 双模），API 返回 `meta.next_cursor`。
- 验收：列表接口响应含 `meta.next_cursor`；`grep -rn "LIMIT [0-9]" app/ | wc -l` 显著下降。

#### P2-12 错误码目录（M）
- 证据：错误 code 散落（`AUTH_ERROR`/`VALIDATION_ERROR`/`NOT_FOUND`/`INTERNAL`/`BOM_PARSE_FAILED`/`UPLOAD_ERROR`…）。
- 动作：`app/Http/ErrorCode.php` 常量 + 文档表；API 与 HTML 共用。
- 验收：`grep -rn "error.*code" docs/` 有完整码表；测试断言每个码仅一处定义。

#### P2-13 文案集中（M）
- 证据：中文字符串硬编码在 51 视图 + Router + Data 各处。
- 动作：抽 `resources/lang/zh-CN.php`（或至少抽高频文案 50 条）；预留多语言。
- 验收：新增文案无需改视图/Router；`grep -c "中文"` 在视图内下降。

#### P2-14 表单/CSRF 中间件化（M）
- 证据：44 处 CSRF 样板。
- 动作：`RequireCsrf` 中间件接管所有非幂等方法；控制器不再手写。
- 验收：`grep -c "hash_equals(Cui::csrf" app/ | wc -l` ≤ 1（中间件内）。

#### P2-15 HTTP 方法语义修正（S）
- 证据：未注册 POST 返回 405；`/logout` 任意方法。
- 动作：未匹配 → 404，匹配路径但方法不符 → 405 + `Allow` 头；`/logout` 仅 POST。
- 验收：`POST /search` 返回 404；`DELETE /materials` 返回 405 且含 `Allow: GET`。

#### P2-16 视图组件化（M）
- 证据：`detail.php`/`project-detail.php` 200+ 行，内联拼 HTML 较多。
- 动作：把重复区块（列表行、表单字段组、KPI 行）抽为 `framework/components/*`。
- 验收：`views/pages` 中 `echo '<div class="'` 计数下降 ≥30%；单视图 ≤150 行。

#### P2-17 代码风格统一（S）
- 证据：几乎无命名空间/use；同文件中 `if {...}` 与多行 `if\n{` 并存；单行压缩代码（`views/pages/analytics.php`）。
- 动作：`php-cs-fixer` 规则（PSR-12 + 声明顺序），一次性 format commit；CI 校验 `--dry-run`。
- 验收：`php-cs-fixer fix --dry-run` 0 diff；后续 CI 阻断。

#### P2-18 文档有效期机制（S）
- 证据：`docs/` 173 篇，含与实现冲突的描述（§12.1）。
- 动作：每篇头部加 `最后校验: vX.Y.Z`；`bin/verify.php --check-docs` 校验声明版本 = `VERSION`，过期即 WARN/FAIL。
- 验收：新增/修改代码时 CI 提示更新对应文档；过期文档清单可查。

### 15.4 清单汇总

| 优先级 | 条数 | 代表问题 |
|---|---:|---|
| P0 | 16 | 调试泄漏、演示认证、23 个越权写接口、34 个无权限页面、视图直连 DB、CSP 冲突、API 默认开放、迁移无源、可靠性组件未接线、Outbox 不重试、无事务、无审计、敏感字段明文 |
| P1 | 22 | Router 上帝类、无命名空间/DI、幂等、测试基础设施、死代码、E2E 门禁、权限粒度、限流、观测、worker、迁移幂等、文档对齐、仓库瘦身 |
| P2 | 18 | 金额格式、`SELECT *`、查询片段、脚本合并、缓存、日志、健康检查、错误码、文案、分页、风格 |
| **合计** | **56** | |

---

## 16. 审计方法与复现命令

以下命令均为只读（PowerShell，工作目录 `E:\patent-sys\material\platform`）。

```powershell
# 1) 规模与类数（注意使用 -cnotmatch，避免 PowerShell 大小写不敏感误排 app/Storage）
$all = Get-ChildItem -Recurse -File . -Filter *.php |
  Where-Object { $_.FullName -cnotmatch '\\node_modules\\|\\vendor\\|\\storage\\' }
"files=$($all.Count)"
($all | ForEach-Object { (Get-Content $_.FullName -Encoding UTF8 | Measure-Object -Line).Lines } |
  Measure-Object -Sum).Sum
($all | ForEach-Object { ([regex]::Matches((Get-Content $_.FullName -Encoding UTF8 -Raw),
  '(?m)^\s*(?:final\s+)?class\s+\w')).Count } | Measure-Object -Sum).Sum

# 2) 路由/入口
$r = Get-Content app/Router.php -Encoding UTF8 -Raw
"GET=$(([regex]::Matches($r,"(?m)^\s*'/[^']*'\s*=>")).Count) " +
"POST=$(([regex]::Matches($r,'method === .POST.')).Count) " +
"perm=$(([regex]::Matches($r,"'permission' =>")).Count) " +
"csrf=$(([regex]::Matches($r,'hash_equals\(Cui::csrf\(\)')).Count)"

# 3) 死代码可达性（BFS：Router + Api + bootstrap 为根，按类名引用扩散）
#    完整脚本见本文件 §3.4 说明；输出应为：可达 71 / 不可达 46 / 不可达 20,315 行

# 4) 视图直连 DB
(Get-ChildItem views/pages -Filter *.php |
  Where-Object { (Get-Content $_.FullName -Encoding UTF8 -Raw) -match 'Database::(configured|pdo)\(' }).Count   # = 32

# 5) CSP 内联脚本
Get-ChildItem views -Recurse -Filter *.php |
  Where-Object { (Get-Content $_.FullName -Encoding UTF8 -Raw) -match '<script(?![^>]*\bsrc=)' }               # 3 个

# 6) 迁移源
(Get-ChildItem database -Filter '00[1-6]*.sql').Count          # = 0（缺失）
(Get-ChildItem database/generated -Recurse -Filter '00*.sql').Count  # = 14+

# 7) 文档体积
(Get-ChildItem docs -Filter *.md | Measure-Object Length -Sum).Sum / 1MB
```

辅助脚本：`bin/verify.php`（语法/类/路由烟测/manifest/旧代码保护）、`bin/status.php`、`bin/system-audit.php`、`bin/run-domain-tests.php`（仅 11 个测试）。

---

## 17. 审计局限

1. **未运行任何会写文件的脚本**：未执行 `bin/snapshot.php`、`bin/verify.php`（后者会写 `storage/logs/error.log`）、未执行测试；所有判断来自静态阅读 + 只读统计命令。
2. **未连接数据库**：DB 相关结论来自 SQL/仓储代码与迁移文件，未验证线上库实际表结构；`CATALOG_SOURCE=db` 路径的运行时行为未实测。
3. **未做浏览器验证**：CSP 内联脚本拦截、响应式/无障碍结论来自代码与测试文件（`tests/a11y.php`、`tests/perf.php`），未跑 Puppeteer/真机。
4. **快照非冻结**：审计期间工作树被并发修改（见 §0），个别数字（行数、文件数）可能随提交继续变化；结构性问题已按"代码语义"而非"行号"定位。
5. **不可达判定基于静态引用**：通过反射/字符串拼接类名的动态调用（未发现，但框架/未来插件可能引入）不会被 BFS 捕获；因此"46 个不可达类"是**保守估计**（宁少勿多）。
6. 本文不含对旧 `material/` 遗留系统的审计（不在任务范围）。

---

*审计人：arch-auditor（只读审计）· 快照提交 `48df92c` / VERSION 1.56.0 · 2026-11-25*
