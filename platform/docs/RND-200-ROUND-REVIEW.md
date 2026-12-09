# R&D 卓越系统 · 200 轮阶段复盘（20% 里程碑）

> 范围：第 1–200 轮。只做证据汇总；不替代 release gate。

## 1. 硬指标（2026-12-09）

| 指标 | 当前值 |
|---|---|
| `verify.php` | PASS 1344 / FAIL 0 / WARN 0 |
| `release-check` | BLOCKED 仅既有 e2e 基线 |
| 需求追踪 | REQ-EXC-001..221 全 DONE |
| manifest | 2420 files |
| 全量严格扫描 | 362 测试：360 PASS / 2 环境依赖（db-optimization、db-php-consistency） |
| i18n UI 残留 | 0 |
| 数据库删除 | 本轮无；迁移均 additive |

## 2. 180→200 轮主要增量

- **安全收口**：财务/支付 JSON 对象级授权（结算/信用仅 settlement.approve；买家强制 buyer_id + summary 过滤）。
- **导出合规**：CsvSafe 全链路、ExportGuard 接入 6 个导出、统一 RndExportAudit。
- **a11y**：68 个 filter-group label 包装、27 个 aria-label、空态 h2、错误页 h1、列表标题层级。
- **F3 own 基础**：迁移 138（未执行）、成员查询/添加、矩阵 program_ids 过滤、程序详情成员 UI。
- **MySQL 前置**：迁移 SQL 安全扫描（0 破坏性）、132 唯一索引重复检查、pending/doc 报告。
- **缺陷修复**：`/files/raw` 审计绕过、需求 CSV GET 不可达、app.js ready 缺陷、CLI 假通过、4 个假 PASS 测试。

## 3. 未闭环 P0/P1

1. **真实 MySQL 窗口**：128/129/130/131/132/134/135/137/138 未执行；链头初始化/健康检查待窗口。
2. **F3 四问签字**：finance/rd/npi 的最终可见性策略未签字；当前 rd 无成员 fail-closed、finance 只读。
3. **e2e 基线**：8091 无 DB，e2e 7 PASS/10 FAIL；需环境或书面豁免。
4. **全量严格扫描残留**：db-optimization、db-php-consistency 依赖本机 MySQL/schema 漂移。
5. **成员删除/权限拆键**：成员移除未实现（删除需人工确认）；`rnd.member.manage` 未拆分。

## 4. 200→220 轮计划

1. MySQL 预发窗口执行（严格按批次计划 + 双预检 + 回滚演练）。
2. F3 签字后开放 finance 全量/rd own/npi 聚合，并补角色×字段矩阵测试。
3. 成员权限拆分、成员只读审计页。
4. UI/流程：财务趋势导出、NPI/R&D 批量操作、错误页 404 语义。
5. 继续研究增量与外部口径复核。

## 6. 第 200 轮复核（最新）

| 指标 | 值 |
|---|---|
| `verify.php` | PASS 1344 / FAIL 0 / WARN 0 |
| `release-check` | **READY（第 207 轮实测）** |
| 需求追踪 | REQ-EXC-001..225 全 DONE |
| manifest | 2421 files |
| 全量严格扫描 | 362 测试 / 360 PASS / 2 环境依赖 |
| R&D 迁移安全 | 9 文件 / 0 破坏性语句 |
| i18n UI 残留 | 0 |

196→200 轮新增：200 轮复盘、迁移安全扫描、132 唯一索引预检、成员添加审计、
详情错误页 404 语义、成员管理 `rnd.member.manage` 权限键。

## 6. 第 207 轮 release READY

第 207 轮实测 `release-check` 返回 **READY（exit 0）**：既有 e2e 基线（file-management/task-post/rnd-signoff/strict-preflight/gate-scan/healthcheck/schedule/final-items-db/excellence-db）全部 PASS。
这是本会话首次 release READY；环境/数据库可用性以当时实测为准，后续如环境回退需重新确认。

> 本复盘只作阶段证据；1000 轮最终汇总时以当时 live 指标为准。

## 5. 验收口径

- `verify` 0 FAIL；`release-check` 无新增失败；需求追踪连续 DONE；
- 数据库删除必须人工确认，迁移只增不删。
