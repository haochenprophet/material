# 回滚演练（M10 F08）

按 5 步回滚剧本执行演练：冻结变更 → 切流量 → 回滚版本 → 校验指标 → 恢复流量。
对应 Wave 39 的 50 条任务（仓储 10 + 服务 10 + API 10 + 页面 10 + 交互 10）。

## 分层

| 层 | 类 / 文件 | 职责 |
|---|---|---|
| 仓储 | `app/Repository/PdoRollbackDrillRepository.php` | 演练（`drill_key` 幂等）、步骤（`(drill_key, step_no)` 幂等）、校验点（`checkpoint_key` 幂等）；列表 keyset 游标分页 |
| 领域 | `app/Domain/RollbackDrillService.php` | 计划/创建/开始/推进/校验点/中止/完成/看板/报告/诊断；结构化错误，不泄露 SQL |
| API | `app/Data/RollbackDrillApi.php` | 10 个 `/api/v1/ops/rollback-drills` 路由 |
| 页面 | `views/pages/admin-rollback-drill.php` + `app/Data/RollbackDrillPageData.php` | `/admin/rollback-drill`，10 个语义区块、四态齐备 |
| 交互 | `public/assets/js/app.js`（`initRollbackDrill`） | 10 个键盘交互 + 抽屉焦点陷阱 + 异步刷新/推进/校验点提交 |
| 表格 | `database/071_rollback_drill.sql` | `sc_rollback_drill / _step / _checkpoint`，只新增 |

## 表结构（`database/071_rollback_drill.sql`）

- `sc_rollback_drill`：`drill_key` UNIQUE；`service / target_version / rollback_version /
  status / steps_total / steps_done / reason / finished_at`。
- `sc_rollback_drill_step`：`UNIQUE(drill_key, step_no)`；`name / status / detail / started_at / finished_at`。
- `sc_rollback_drill_checkpoint`：`checkpoint_key` UNIQUE；`metric / baseline / observed /
  tolerance / ok / captured_at`。

索引：`idx_sc_rollback_drill_cursor (id)`、`(status,id)`、`(service,id)`、
`uk_sc_rollback_drill_step (drill_key,step_no)`、`idx_sc_rollback_drill_checkpoint_cursor (id)`。
只新增，不删除；`keep_days=90` 仅声明保留策略，清理需人工确认。

## 演练状态与校验规则

| 状态 | 说明 |
|---|---|
| `PLANNED` | 已创建，未开始 |
| `RUNNING` | 演练中，可推进步骤 |
| `BLOCKED` | 校验点超阈值自动阻塞 |
| `COMPLETED` | 步骤全部完成且校验点全部通过 |
| `ABORTED` | 人工中止（需原因） |

校验公式：`observed ≤ baseline × (1 + tolerance%)` 视为通过；`tolerance` 默认 20%（0–100）。
指标枚举：`error_rate / p95_latency_ms / throughput_rps / cache_hit_rate / latency_ms`。

## API 契约

统一响应 `{data,error}`，鉴权由 `Api` 层 `ApiAuth`（Bearer Token + scope `read/write/admin` +
`ApiRateLimiter` 每分钟限流）统一处理。10 个路由：

| 方法 | 路径 | 参数 | 成功 | 错误码 |
|---|---|---|---|---|
| GET | `/api/v1/ops/rollback-drills` | `status,service,cursor,limit` | 200 `items+next_cursor` | 422 `invalid_request` |
| POST | `/api/v1/ops/rollback-drills` | `service,target_version,rollback_version,drill_key?,reason?` | 201 新建 / 200 幂等 | 422 |
| GET | `/api/v1/ops/rollback-drills/summary` | — | 200 汇总 + 状态/指标定义 | 503 `drill_unavailable` |
| GET | `/api/v1/ops/rollback-drills/{drill_key}` | — | 200 详情 + 步骤 + 校验点 | 404 `drill_not_found` |
| GET | `/api/v1/ops/rollback-drills/{drill_key}/steps` | — | 200 步骤列表 | 404 |
| GET | `/api/v1/ops/rollback-drills/{drill_key}/checkpoints` | — | 200 校验点列表 | 404 |
| POST | `/api/v1/ops/rollback-drills/{drill_key}/checkpoints` | `metric,baseline,observed,tolerance?,checkpoint_key?` | 201 新建 / 200 幂等 | 422 / 409 |
| POST | `/api/v1/ops/rollback-drills/{drill_key}/start` | `actor?` | 200 状态 RUNNING | 404 / 409 |
| POST | `/api/v1/ops/rollback-drills/{drill_key}/advance` | `step_no,detail?,actor?` | 200 推进结果（重复幂等） | 422 / 404 / 409 |
| POST | `/api/v1/ops/rollback-drills/{drill_key}/finish` | `action=complete\|abort,reason?,actor?` | 200 完成/中止 | 409 未满足条件 |

通用错误码：`invalid_request(422)`、`drill_not_found(404)`、`drill_conflict(409)`、
`drill_unavailable(503)`、`route_not_found(404)`、`method_not_allowed(405)`。

## 页面与交互

- 路由：`/admin/rollback-drill`（权限 `admin.view`），支持 `?q=&status=&service=&cursor=&drill=`。
- 10 个语义区块（对应 SCALE-09751–09760）：概览、步骤进度、校验点、演练记录、筛选、
  判定、演练日志、空错加载态、键盘操作、规则与契约；区块 `aria-labelledby`、
  表格 `caption` + `scope`、状态 `role=status/alert`。
- 四态：`ready / loading（骨架 + aria-busy）/ empty（CuiEmpty 指引）/ error（alert + 重试链接）`。
- 10 个键盘交互（对应 SCALE-09761–09770）：`↑/↓`、`Home/End`、`Enter`、`r` 刷新、
  `/` 聚焦筛选、`Esc` 关闭/清筛选、`s` 聚焦推进表单、`k` 聚焦校验表单、
  `?` 帮助、`Tab/Shift+Tab` 抽屉焦点陷阱。
- 无脚本降级：筛选 GET、详情链接 `?drill=`、推进/校验点/开始/中止为原生 POST 表单
  （服务端 CSRF + 302 + flash）；JS 增强时异步提交，网络失败回退原生提交。
- 390px：两列卡片、表格转卡片、点击区 ≥44px、结果区预留 480px；`prefers-reduced-motion` 关闭骨架动画。

## 测试

```bash
php platform/tests/batch45-rollback-drill.php
php platform/bin/verify.php
php platform/bin/release-check.php
```

## 边界与回滚

- 仓储可空注入：无数据库时页面/API 返回 `source=demo` 只读样例，写操作返回 503；
- 回滚：新增路由/页面/API/表，不影响既有链路；表保留不删除，清理需人工确认。
