# R&D 系统交付物清单（260 轮收尾版）

> 用途：260 轮最终汇总的索引；详细证据见各文档与测试。

## 1. 核心代码

| 领域 | 文件 |
|---|---|
| 路由/页面 | `app/Router.php`、`views/pages/rnd-*.php`、`views/pages/laptop-npi-*.php`、`task-center-*` |
| 研发引擎 | `app/Data/RndExcellenceEngine.php`、`RndFunctionMatrixEngine.php`、`RndGateGuard.php`、`RndGatePreview.php` |
| 页面数据 | `app/Data/RndFunctionMatrixPageData.php`、`RndExcellencePageData.php`、`RndProgramPageData.php` |
| 仓储 | `PdoRndProgramRepository`、`PdoRndExcellenceRepository`、`PdoRndFunctionMatrixRepository`、`PdoLaptopNpiRepository` |
| 权限/策略 | `app/Security/Rbac.php`、`RndF3Signoff.php`、`app/RndVisibilityPolicy.php`、`app/Domain/ExportGuard.php` |
| 财务/导出 | `app/RndExportAudit.php`、`CsvSafe`、财务 CSV/周报 MD/JSON |
| 迁移 | `database/127..140_*.sql`（R&D/NPI/task-center）、`076`、`080` |

## 2. 关键测试

| 主题 | 测试 |
|---|---|
| 引擎/仓储 | `rnd-excellence-*`、`rnd-function-matrix-*`、`rnd-pagedata-db` |
| 页面/权限 | `rnd-program-*`、`rnd-excellence-pages`、`rnd-matrix-authz`、`rnd-live-role-matrix` |
| F3/成员 | `rnd-f3-own-integration`、`rnd-f3-http-e2e`、`rnd-mysql-f3-http`、`rnd-program-access` |
| live | `rnd-live-gate`、`rnd-live-pages-smoke`、`e2e`、`regression` |
| 发布 | `verify`、`release-check`、`test-strict-scan`、`release-evidence` |

## 3. 证据文档

- `RND-RELEASE-EVIDENCE-215.md`、`RND-RELEASE-EVIDENCE-219.md`
- `RND-F3-HTTP-E2E.md`、`RND-F3-MYSQL-HTTP-E2E.md`
- `RND-LIVE-PAGES-SMOKE.md`、`RND-LIVE-ROLE-MATRIX.md`
- `RND-MYSQL-WINDOW-EXECUTION-20261209.md`
- `RND-200-ROUND-REVIEW.md`、`RND-250-ROUND-REVIEW.md`、`RND-260-CLOSURE-PLAN.md`
- `RND-ROUND-249-EVIDENCE.md`、`JOBS-LAPTOP-RND-RESEARCH.md`

## 4. 当前指标（250 轮后）

- verify 1360 PASS / 0 FAIL；release-check READY；e2e 17、regression 25/4 SKIP；
- manifest ~2460；需求 REQ-EXC-001..284；
- MySQL pending 0、window ready；F3 4 pending；
- live 页面+导出 18/18、角色矩阵 20/20。

## 5. 260 前待办

1. F3 人工签字（4 项）；
2. 生产 MySQL 窗口/备份回滚人工确认；
3. 8095 demo 漂移修复；
4. 有数据矩阵/导出逐行一致性；
5. 260 轮总汇总与目标完成标记。
