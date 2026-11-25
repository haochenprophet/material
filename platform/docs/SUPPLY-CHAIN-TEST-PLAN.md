# 全功能物料管理平台 · 供应链测试计划（SUPPLY-CHAIN TEST PLAN）

> 基线：v0.85.0 / `git-ai-test-v0.85.0`（2026-11-25）· 本机 PHP 8.4.3 CLI，`pdo_sqlite/pdo_mysql/sqlite3` 均可用
> 范围：从 `database/016_supply_chain_core.sql` 起步的供应链域，覆盖项目/NPI/IPD、需求/RFQ、供应商/采购、库存台账/预留、IQC、生产领退料、成本、履约、权限/审计、API/UI、多端
> 上游：`docs/SUPPLY-CHAIN-PLATFORM-BLUEPRINT.md`（切片与原则）、`docs/TEST-MATRIX.md`（现有矩阵）
> 标记：✅ 已存在且实测通过 · ⏳ 计划新增（测试文件）· 🔒 需 DB_USER 或真机，不作离线门禁

## 0. 范围与边界

- 覆盖：11 个业务域（见 §2.1），断言优先落在**数量守恒、幂等、事务、成本、权限/审计**五类不变量。
- 不在范围：真实支付/清结算、真实 ERP/MES/WMS/物流对接、生产库写入、生产 SLA 压测、真机矩阵（外部依赖保持 demo/sandbox 并显式标注）。
- 判定原则：离线套件（无 MySQL、无 HTTP）是提交/发布门禁；live/真机只做补充证据，不阻塞 `release: READY`。

## 1. 现有测试约定（实测，照此扩展）

### 1.1 文件形态与断言

- 每套件一个 `tests/<kebab>.php`，无测试框架、无 Composer 依赖；所有套件共用同一模板（例：`tests/finance.php`、`tests/order-repo.php`）。
- 首行必须 CLI 守卫：`if (PHP_SAPI !== 'cli') { http_response_code(403); echo 'CLI only'; exit(1); }`；随后 `require dirname(__DIR__) . '/app/bootstrap.php'`，不 require 其它测试文件。
- 自带断言函数：`check()` 输出 `  PASS/FAIL`；`throws(callable)` 捕获 `Throwable`（`tests/finance.php:28`）；浮点用 `abs($a-$b) < 0.001`（`tests/run.php:40-46` 的 `same()`）。
- 结尾固定：`结果：PASS n / FAIL n` + `exit($fail > 0 ? 1 : 0)`；失败必须非零，保证 `release-check` 能识别。
- ⚠ 新文件 `tests/supply-chain.php` 目前缺 CLI 守卫与文件头注释，补测试时应先对齐模板。

### 1.2 SQLite 内存 vs Live MySQL

- 离线默认 `$pdo = new PDO('sqlite::memory:')` + `PDO::ERRMODE_EXCEPTION` + 手写 DDL：`tests/pdo.php:37-39`（加载 `database/dev-schema.sql`）、`tests/order-repo.php:35-37`、`tests/listing-writer.php:39-45`、`tests/api-auth.php:35-38`、`tests/supply-chain.php:15-24`。
- MySQL 只读套件用 `getenv('DB_USER')` 门控：`bin/release-check.php:73-77` 仅在设置时追加 `db-live`/`listing-repo-live`/`auth-db-live`；`tests/db-live.php` 只查询不写；连接诊断用 `php platform/bin/db-check.php --connect`。
- `016_supply_chain_core.sql` 是 MySQL 方言（ENUM/JSON/DATETIME(3)/`ON UPDATE CURRENT_TIMESTAMP`），**不能**在 SQLite 直接执行；SQLite 镜像必须手写并随 016 同步（漂移检测见 §1.4）。
- 现状：`tests/supply-chain.php` 内联 8 表 SQLite DDL，实测 `PASS 16 / FAIL 0`。

### 1.3 引导（bootstrap）与全局副作用

- `app/bootstrap.php` 定义 `PLATFORM_PATH` 等常量、注册 autoload（`app/Domain`、`app/Repository`、`app/Security`、`app/Storage` 等）、启动 session、发送安全头并注册异常处理。新增类无需注册即可 autoload。
- 任何渲染/路由断言必须先 `ob_start()`，否则 header 已发送（`tests/api.php:16`、`tests/security.php:16`、`tests/perf.php:16`）。
- demo 账号：`putenv('AUTH_SOURCE=demo')`（`tests/security.php:32`）；API token 模式：`putenv('API_REQUIRE_TOKEN=1')`（`tests/api-auth.php:34`）。
- **硬编码登记点**（新增文件必须同步，否则不出现在门禁/清单里）：`bin/release-check.php:21-72` 的 `$checks`、`bin/verify.php:58-305` 的必需文件列表 + 第 348 行 `$classes`、`bin/checkpoint.php:25-52` 的套件列表。

### 1.4 发布门禁

- `php platform/bin/verify.php`：PHP 语法（`token_get_all(..., TOKEN_PARSE)`）、必需文件、类存在、路由渲染、API、`manifest.json` SHA-256、旧代码存在性；基线 382 PASS。
- `php platform/bin/release-check.php`：verify + 50 个离线套件共 51 项；设置 `DB_USER` 时追加 3 项 live（`db-live`/`listing-repo-live`/`auth-db-live`）共 54 项，输出 `release: READY`；列表中的文件缺失会打印 SKIP（`bin/release-check.php:82`）。
- `php platform/bin/checkpoint.php --with-tests` 记录各套件 exit；`bin/snapshot.php` 刷新 manifest（verify 只校验 manifest 已有条目，新增文件本身不会让 verify 失败，但发布物清单会缺项）。
- 迁移审计：`SqlMigrationInspector::tables()`（正则解析 `CREATE TABLE`）→ `tests/migration.php` 断言 `REQUIRED_FILES` 7 个文件、无重复表。新增 016 时应在该套件加“016 存在且 8 表、无重复”的只读断言，**不要**把 016 塞进 `REQUIRED_FILES` 后再跑 SQL。
- ⚠ 若把项目/库存/生产状态机并入 `StateMachine::MAP`，两处硬断言会失败并需同步更新：`tests/run.php:67`（实体数 = 6）与 `tests/api.php:80-81`（`/api/v1/state` 返回 6 实体）。

## 2. 分层测试金字塔

| 层 | 形态 | 依赖 | 预算 | 现有 | 新增 |
|---|---|---|---|---|---|
| L0 领域单元 | 纯 PHP，无 PDO/HTTP | `StateMachine`/`Pricing`/`SupplyChainService` 参数校验 | 每套件 <1s | ✅ `tests/run.php`、`tests/trade.php`、`tests/finance.php` | ⏳ `tests/supply-cost.php` |
| L1 仓储集成 | SQLite 内存 + 真 SQL/事务 | 8 表 DDL 镜像 | 每套件 ≤3s | ✅ `tests/pdo.php`、`tests/order-repo.php`、`tests/listing-writer.php`、`tests/api-auth.php`、`tests/supply-chain.php` | ⏳ `tests/supply-slice.php`、`tests/supply-inventory.php`、`tests/supply-iqc.php` |
| L2 服务/契约 | 服务编排 + `Api::withBody()`，无 HTTP | `Api::dispatch`/`Api::fail` 信封 | ≤5s | ✅ `tests/api.php`、`tests/listing-review.php` | ⏳ `tests/supply-api.php`、`tests/supply-permissions.php` |
| L3 HTTP E2E | curl，服务未起则 SKIP | 8091/8095/8096/8097 | 不计入离线预算 | ✅ `tests/e2e.php`、`tests/regression.php` | ⏳ `/projects`、`/supply-chain` 上线后补 |
| L4 非功能/发布 | perf/a11y/security/migration/deploy | 渲染 + 文件预算 | ≤10s | ✅ `tests/perf.php`、`tests/a11y.php`、`tests/security.php`、`tests/migration.php`、`tests/deploy.php` | ⏳ `tests/supply-perf.php`、`tests/ui-supply.php` |

- 配比目标：L0+L1 ≥70%，L2 ≈20%，L3+L4 ≈10%；单套件失败信息必须可定位到“哪个不变量”。
- 禁止：为通过测试而放宽断言（例如把精确计数改 `>=`）；用 sleep 等待；在测试里连生产库或旧 `materiel`。

### 2.1 领域矩阵（域 × 层 × 关键不变量）

| 业务域 | L0/L1 落点（真实对象） | L2/L3 落点 | 关键不变量 |
|---|---|---|---|
| 项目/NPI/IPD 时间线 | `sc_project`、`sc_project_event`；`SupplyChainService::openProject` | ⏳ `/projects` + API | 事件只追加、按 `event_at,id` 排序；非法 project_type 拒绝；Gate 未过不进下一阶段 |
| 需求/RFQ | `sc_demand`；`PdoSupplyChainRepository::projectSummary` | ⏳ RFQ/报价（`quote`、`supplier_offer` 在 `004_bom_trade.sql`） | 需求数量 >0；汇总 = Σ 行；`open→sourcing→quoted→covered→closed` 单向 |
| 供应商/采购 | `supplier`、`supplier_material`（`001_master.sql`）、`supplier_offer`（004） | ⏳ 采购单（需新迁移） | 停用供应商不可下单；同供应商+料号唯一；MOQ/交期非负 |
| 库存台账/预留 | `sc_inventory_lot`、`sc_inventory_txn`（016）；对照 `stock_txn`/`stock_balance`/`stock_reservation`（002） | ⏳ 库存页/API | 任意时刻 `reserved ≥ 0` 且 `reserved ≤ quantity`；txn 是唯一事实源；每笔 txn 有 `ref_type/ref_id` + 幂等键 |
| IQC/品质 | `sc_inspection`；对照 `qc_task`/`qc_report`（003） | ⏳ `/qc/{id}` | `fail` → 批次 quarantine/blocked 且不可预留；`pass` 才 available；`concession` 需缺陷码+备注 |
| 生产领料/退料 | `sc_production_order`、`sc_material_issue` | ⏳ PDA 扫码 | 领料 ≤ 已预留；累计退料 ≤ 累计领料；`quantity` 不为负 |
| 成本 | `sc_inventory_lot.unit_cost`；`Pricing` 舍入规则 | ⏳ 成本报表 | 金额 2 位小数；库存价值 = Σ(数量×成本)；标准/实际差异可解释 |
| 订单履约 | `StateMachine` order 实体（`tests/run.php`）、`OrderService` | ✅ `tests/e2e.php`；⏳ `sales_order`/`shipment`/`receipt`（004） | 仅合法状态迁移；扣库存与发货/收货同事务 |
| 权限/审计 | `Rbac::can`（`app/Security/Rbac.php:10-16`）、`MerchantContext`；`audit_log`/`event_log`/`outbox` | ✅ `tests/security.php`、`tests/data-isolation.php` | 每个写操作 1 条 audit；跨 org 不可见；未登录 302、越权 403 且不泄漏对象 |
| API/UI | `Api::dispatch` 信封 `{data,meta.request_id,error}` | ✅ `tests/api.php`、`tests/api-auth.php` | 422 `VALIDATION_ERROR`、401/403/429、404 `NOT_FOUND`；页面单一 h1 + 表格 `data-label` |
| 多端 | CSS 断点/令牌 | 5 视口审计（`storage/logs/ui-device-audit.json`） | 1440/1024/390/1280×480/1920 无横向溢出、单一 h1、表格卡片化 |

## 3. 第一垂直切片验收（可完全离线执行）

- 切片链路（`docs/SUPPLY-CHAIN-PLATFORM-BLUEPRINT.md:96-109`）：**立项 → 需求 → 收料 → IQC → 入库 → 预留 → 生产领料 → 退料 → 汇总**。
- 现状实现：`app/Domain/SupplyChainService.php`、`app/Repository/PdoSupplyChainRepository.php`、`database/016_supply_chain_core.sql`（8 表）、`tests/supply-chain.php`（实测 PASS 16）。
- 落点：⏳ `tests/supply-slice.php`（SQLite 内存；不连 MySQL、不启 HTTP、不调支付/外部服务），夹具 ⏳ `tests/fixtures/supply-schema.sqlite.sql`（016 的 8 表 SQLite DDL 镜像）。

| # | 步骤 | 调用 | 期望不变量 |
|---|---|---|---|
| S1 | 立项 | `openProject('NPI-2026-001','智能网关 NPI','npi','pm01')` | 返回 id>0；timeline 恰好 1 条 `project_created`；`project_type='xx'` 抛 `InvalidArgumentException`；重复 code 拒绝 |
| S2 | 需求 | `addDemand($pid,'TE-170364-1','4Pin 连接器',100,'2026-12-10')` | summary `demand_count=1`、`demand_qty=100.0`；qty=0 抛错；timeline 恰好 +1（精确计数，不用 `>=`） |
| S3 | 收料+IQC | `receiveAndInspect($pid,...,'WH-A','LOT-001',100,2.5,'RCV-001','pass')` | `lot.quantity=100`、`reserved=0`、`unit_cost=2.5`、`status='available'`；`txn('receive')` 1 条 +100；`sc_inspection` IQC/pass；timeline 恰好 +2 |
| S4 | IQC 失败门槛 | `receiveAndInspect(..., result:'fail')` 后 `reserve()` | 目标契约：批次 `status` 变 quarantine/blocked，`reserve()` 抛错，`failed_inspections=1`（现状缺口，先写失败测试再补实现） |
| S5 | 预留 | `reserve($lotId,30,'RSV-001',$pid)` | `reserved=30`、可用 70；再预留 71 抛 `RuntimeException`；qty≤0 抛错；`txn('reserve')` 1 条 |
| S6 | 生产领料 | `createProduction(...,'WO-001',...,20)` + `issue($po,20,'ISS-001')` | `quantity=80`、`reserved=10`；issue 超 reserved 抛错且无部分写入 |
| S7 | 退料 | `returnMaterial($issueId,5,'RET-001')` | `quantity=85`、`reserved` 不变；退料 > 领料量抛错（目标契约，现状缺口） |
| S8 | 守恒（属性断言） | 遍历全部 lot | `quantity == Σ 带符号 txn`；`reserved == Σ active 预留`；`received−issued+returned == on_hand`；`projectSummary.stock_value == Σ quantity×unit_cost`（±0.001） |
| S9 | 幂等重放 | receive/reserve/issue/return 各同 key 调 2 次 | 不得出现第 2 条 txn/issue、不得重复扣减；只写 1 条业务行；重放语义在套件内固定为“返回原结果”或“抛 Duplicate 异常”之一 |
| S10 | 事务回滚 | 构造必失败调用 | 数值不变、无 txn、无 issue；失败与成功后 `$pdo->inTransaction() === false`（无悬挂事务） |

运行（当前证据 + 目标）：

```powershell
php platform\tests\supply-chain.php    # 现状 PASS 16 / FAIL 0
php platform\tests\supply-slice.php    # 目标 PASS >= 40 / FAIL 0（⏳）
php platform\bin\release-check.php     # 登记 $checks 后纳入门禁
```

### API/UI 与多端切片（路由落地后）

- ⏳ `tests/supply-api.php`：路由按蓝图第 107 行落地 `/projects`、`/supply-chain` 后，用 `Api::withBody()` 注入请求体、`ob_start()` 捕获 `Api::dispatch()` 输出（对齐 `tests/api.php:46-57`）；断言成功响应 `error === null` 且 `meta.request_id` 存在、422 `VALIDATION_ERROR`、未知路径 404、`API_REQUIRE_TOKEN=1` 下 401/403/429（对齐 `tests/api-auth.php:47-60`）。
- ⏳ `tests/ui-supply.php`：服务端渲染断言单一 h1、viewport、无内联 script、表格 `data-label`、无外部资源（对齐 `tests/a11y.php:36-43`、`tests/perf.php:52`）；新页面必须纳入 `tests/perf.php` 的 HTML 预算与 `tests/a11y.php` 的语义检查清单。
- 多端：真实视口审计沿用 `storage/logs/ui-device-audit.json` 的 5 视口格式（1440/1024/390/1280×480/1920），脚本化后作为发布证据；真机（iPhone/Android/微信/PDA）标 🔒 非门禁。

## 4. 数据夹具、幂等与事务测试

### 4.1 夹具

- 一档一夹具：SQLite DDL 放 `tests/fixtures/*.sqlite.sql`，用 `$pdo->exec((string) file_get_contents(...))` 加载（沿用 `tests/pdo.php:39`）；禁止在测试中读生产库/旧 `materiel`。
- 最小种子：1 项目 + 2 需求 + 2 批次（含 1 不合格）+ 1 生产单 + 3 条领退料；金额取可精确表示值（2.50、0.10），避免浮点噪声。
- 引用完整性：新套件建议 `PRAGMA foreign_keys = ON`（SQLite 默认关闭、MySQL 默认开启），提前暴露悬空外键。
- 时间可复现：固定日期字符串或注入 clock；禁止 `sleep()`、禁止依赖 `date()` 当前值做断言（现有 `OrderService` 用时间戳生成 ID，测试只断言前缀）。
- 迁移一致性：016 只做只读解析（`SqlMigrationInspector::tables()`），SQLite 侧靠夹具镜像；⏳ 可加 `tests/supply-schema.php` 断言“016 表名集合 == 夹具表名集合”，防止 DDL 漂移。

### 4.2 幂等

- 固定契约：同一幂等键 → 单条业务行 + 单条 txn；重放返回首次结果或类型化重复异常（层间语义见 §3 S9）；键格式 `<scope>:<ref_type>:<ref_id>:<line_no>`，与 `stock_txn.uk_txn_ref`、`idempotency_key(key,scope)` 对齐。
- 兜底：`sc_inventory_txn.idempotency_key` 唯一键（`016:93`）、`sc_material_issue.idempotency_key` 唯一键（`016:145`）；测试必须断言“唯一键冲突时整体回滚、不双写”。
- 参照实现：✅ `tests/listing-writer.php:61-68`（同键同 id、只写 1 条、不重复审计）、✅ `tests/payment-callback.php:54-57`（`replayed=true`、store 1 条）。
- ⚠ 现状缺口：`PdoSupplyChainRepository::txnExists()` 在事务外预检（TOCTOU），并发下只能靠唯一键兜底；测试要覆盖“预检通过后插入冲突”的顺序交错场景。

### 4.3 事务

- 对齐 `PdoListingWriter`（`app/Repository/PdoListingWriter.php:32-113`）：`$own = !$pdo->inTransaction()`；仅自持事务时 commit/rollback；catch 后 rollback 再决定幂等重读。
- 必测四类：成功提交；失败回滚无部分写；外层已开启事务时内层不提前提交；异常后无悬挂事务。
- 并发：SQLite 单写 → 用顺序交错模拟（A 预检后、插入前插入 B）；MySQL 行锁/死锁测试标 🔒，仅作补充证据，不进离线门禁。

## 5. 性能目标与非目标

| 指标 | 目标 | 测法 |
|---|---|---|
| 单套件耗时 | L0/L1/L2 ≤5s | `microtime(true)` 或 PowerShell `Measure-Command` |
| release-check 全量 | ≤120s（含 verify） | 计时命令，写入 checkpoint |
| 库存流水写入 | 1,000 笔 p95 ≤50ms（SQLite 内存） | ⏳ `tests/supply-perf.php` |
| 预留/领料正确性 | 1,000 次预留 ≤2s；超卖 0 | 同上（顺序交错，非真并发） |
| 项目驾驶舱汇总 | 100 项目 × 1,000 行 ≤300ms | 同上 |
| 页面/资源预算 | CSS ≤64KB、JS ≤120KB、首页 HTML <120KB、无内联 script（`tests/perf.php:34-53`） | ✅ 已存在 |
| 多端 | 5 视口 × 关键页 0 横向溢出（`docs/UI-BATCH-7-MULTI-DEVICE.md`） | ⏳ 脚本 + 人工，参照 `storage/logs/ui-device-audit.json` 格式 |
| 既有 Lighthouse 基线 | 99/100/100、LCP 1.2s、CLS 0（`docs/UI-BATCH-9-A11Y-PERF.md:7-14`） | 本地模拟，不作门禁 |

非目标（明确不做）：真实支付/清结算与资金对账；真实 ERP/MES/WMS/物流对接；生产库压测与容量规划；10k+ 并发、MySQL 主从/分片、锁竞争基准；真机矩阵（iPhone/Android/微信/PDA）、屏幕阅读器、视觉回归基线；100% 覆盖率/变异测试/混沌工程；用 mock 伪装外部依赖的“全链路通过”。

## 6. 落地顺序与完成定义

Top 5 优先级（按依赖排序，每项独立可验收）：

1. **P0 切片验收**：⏳ `tests/supply-slice.php`（S1–S10），先跑通现状 16 条 + 补齐 S4/S7/S8/S9/S10；登记进 `bin/release-check.php` 与 `bin/verify.php`。
2. **P0 幂等与事务**：⏳ `tests/supply-inventory.php`，覆盖四类事务 + TOCTOU 交错 + 唯一键兜底。
3. **P0 守恒与成本**：S8 属性断言 + 加权平均成本（见 `tests/supply-cost.php` ⏳），固定舍入策略（当前 `receive` 覆盖 `unit_cost`，需明确“加权平均 vs 最新成本”决策并测试）。
4. **P1 权限/审计**：⏳ `tests/supply-permissions.php`，扩充 `Rbac` 权限点（`project.view`/`inventory.reserve`/`production.issue` 等）并断言 audit_log 一条写操作一条记录、跨 org 隔离。
5. **P1 门禁与登记**：新测试加入 `bin/release-check.php:21-72`、`bin/verify.php:58-305` 与 `$classes`（第 348 行）；`bin/checkpoint.php:25-52` 同步；`php platform/bin/snapshot.php` 刷新 manifest；`tests/migration.php` 增加 016 只读审计。

任务 DONE 定义沿用蓝图第 147–155 行：代码/迁移/页面 + 测试（至少 SQLite/单元）+ 权限/审计/异常路径 + 文档/队列 + 可回滚（不删除旧数据）。测试证据必须包含：命令、PASS/FAIL 数、失败态复现步骤。
