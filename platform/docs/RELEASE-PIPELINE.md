# 发布流水线（M10 F07）

构建 → 测试 → 预发 → 灰度 → 生产的发布通道。对应 Wave 39 的 21 条任务
（API 1 + 页面 10 + 交互 10）；本页与 `/api/v1/ops/release-pipeline` 同源共用
`ReleasePipelineService`。

## 分层

| 层 | 类 / 文件 | 职责 |
|---|---|---|
| 仓储 | `app/Repository/PdoReleasePipelineRepository.php` | 批次（`run_key` 幂等）、事件（`dedupe_key` 幂等）、门禁（`(run_key, gate_key)` 幂等）；列表 keyset 游标分页 |
| 领域 | `app/Domain/ReleasePipelineService.php` | 阶段推进、门禁判定、Canary 指标阈值、回滚；结构化错误，不泄露 SQL |
| API | `app/Data/ReleasePipelineApi.php` | 10 个 `/api/v1/ops/release-pipeline` 路由 |
| 页面 | `views/pages/admin-release-pipeline.php` + `app/Data/ReleasePipelinePageData.php` | `/admin/release-pipeline`，10 个语义区块、四态齐备 |
| 交互 | `public/assets/js/app.js`（`initReleasePipeline`） | 10 个键盘交互 + 抽屉焦点陷阱 + 异步刷新/灰度提交 |
| 表格 | `database/070_release_pipeline.sql` | `sc_release_pipeline_run / _event / _gate`，只新增 |

## 表结构（`database/070_release_pipeline.sql`）

- `sc_release_pipeline_run`：`run_key` UNIQUE；`version / environment / stage / status /
  canary_percent / gates_json / created_by / finished_at / rollback_reason`。
- `sc_release_pipeline_event`：`dedupe_key` UNIQUE；`event_type / stage / message / actor / occurred_at`。
- `sc_release_pipeline_gate`：`UNIQUE(run_key, gate_key)`；`status / detail / checked_at`。

索引：`idx_sc_release_pipeline_cursor (id)`、`(status,id)`、`(stage,id)`、`(environment,id)`、
`idx_sc_release_pipeline_event_run (run_key,id)`、`idx_sc_release_pipeline_gate_run (run_key)`。
只新增，不删除；保留策略 `keep_days=180` 仅声明，清理需人工确认。

## 阶段与门禁

| 阶段 | 进入前门禁 | 说明 |
|---|---|---|
| `build` | `ci` | 构建与单测 |
| `test` | `ci` + `security` | 集成测试与安全扫描 |
| `staging` | `ci` + `security` | 预发验证 |
| `canary` | `ci` + `security` + `canary_slo` | 灰度 ≥1%，指标阈值内 |
| `production` | `ci` + `security` + `canary_slo` + `approval` | 发布审批 |

门禁状态：`pending / passed / failed / waived`。推进时目标阶段门禁未通过：
批次转 `BLOCKED`，接口返回 200 + `blocked=true` + `missing_gates`（不抛 5xx，便于页面提示）。

Canary 阈值：错误率 ≤1.0%、P95 延迟 ≤800ms、样本量 ≥50；超阈值自动 `BLOCKED` 且不改变原灰度比例。

## API 契约

统一响应 `{data,error}`，鉴权由 `Api` 层 `ApiAuth`（Bearer Token + scope `read/write/admin` +
`ApiRateLimiter` 每分钟限流）统一处理。10 个路由：

| 方法 | 路径 | 参数 | 成功 | 错误码 |
|---|---|---|---|---|
| GET | `/api/v1/ops/release-pipeline/status` | — | 200 状态 + 最近批次 + 门禁 | 503 `release_unavailable` |
| GET | `/api/v1/ops/release-pipeline/summary` | — | 200 统计 + 阶段/门禁定义 | 503 |
| GET | `/api/v1/ops/release-pipeline/stages` | — | 200 阶段定义（5 段） | — |
| GET | `/api/v1/ops/release-pipeline/gates` | — | 200 门禁定义（4 项） | — |
| GET | `/api/v1/ops/release-pipeline/runs` | `status,stage,environment,q,cursor,limit` | 200 `items+next_cursor` | 422 `invalid_request` |
| POST | `/api/v1/ops/release-pipeline/runs` | `run_key?,version,environment?,created_by?` | 201 新建 / 200 幂等 | 422 |
| GET | `/api/v1/ops/release-pipeline/runs/{run_key}` | — | 200 批次 + 门禁 + 事件 | 404 `release_not_found` |
| POST | `/api/v1/ops/release-pipeline/runs/{run_key}/advance` | `actor?,force?` | 200 `advanced/blocked/missing_gates` | 409 `release_conflict` |
| POST | `/api/v1/ops/release-pipeline/runs/{run_key}/canary` | `percent,metrics{error_rate,p95_latency_ms,samples}` | 200 比例 + 判定 | 422 / 409 |
| POST | `/api/v1/ops/release-pipeline/runs/{run_key}/rollback` | `reason,actor?` | 200 已回滚批次 | 422 / 404 / 409 |

通用错误码：`invalid_request(422)`、`release_not_found(404)`、`release_conflict(409)`、
`release_unavailable(503)`、`route_not_found(404)`、`method_not_allowed(405)`。

## 页面与交互

- 路由：`/admin/release-pipeline`（权限 `admin.view`），支持
  `?q=&status=&stage=&environment=&cursor=&run=` 筛选与游标翻页。
- 10 个语义区块（对应 SCALE-09651–09660）：概览、阶段进度、质量门禁、批次列表、
  批次筛选、Canary 灰度、事件时间线、空错加载态、键盘操作、规则与契约；
  每个区块有 `aria-labelledby`，表格 `caption` + `scope`，状态 `role=status/alert`。
- 四态：`ready / loading（骨架 + aria-busy）/ empty（CuiEmpty 指引）/ error（alert + 重试链接）`。
- 10 个键盘交互（对应 SCALE-09661–09670）：`↑/↓` 行导航、`Home/End`、`Enter` 详情抽屉、
  `r` 异步刷新、`/` 聚焦筛选、`Esc` 关闭抽屉/清筛选、`g` 跳门禁、`c` 聚焦灰度、
  `?` 快捷键帮助、`Tab/Shift+Tab` 抽屉内焦点陷阱（关闭后焦点回到触发行）。
- 无脚本降级：筛选为 GET 表单、详情为带 `?run=` 的链接、灰度/推进/回滚为原生 POST 表单
  （服务端 CSRF + 302 + flash）；JS 增强时异步提交，网络失败回退原生提交。
- 390px：两列卡片、表格转卡片、点击区 ≥44px、结果区预留 520px 防布局抖动；
  `prefers-reduced-motion` 关闭骨架动画。

## 测试

```bash
php platform/tests/batch45-release-pipeline.php
php platform/bin/verify.php
php platform/bin/release-check.php
```

## 边界与回滚

- 仓储可空注入：无数据库时页面/API 返回 `source=demo` 的只读样例，写操作返回 503；
- 回滚：新增路由/页面/API/表，不影响既有链路；表保留不删除，若需清理必须人工确认。
