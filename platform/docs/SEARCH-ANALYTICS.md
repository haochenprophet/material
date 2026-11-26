# 搜索埋点（M04 F09）

搜索请求 / 结果点击 / 零结果事件的受理、存储、查询与看板。对应批次 17 的 48 条任务
（仓储 10 + 服务 8 + API 10 + 页面 10 + 交互 10）。

## 分层

| 层 | 类 / 文件 | 职责 |
|---|---|---|
| 仓储 | `app/Repository/PdoSearchEventRepository.php` | `sc_search_event` 幂等写入、keyset 游标分页、汇总聚合；不删除数据 |
| 领域 | `app/Domain/SearchAnalyticsService.php` | 事件受理（PII 清洗/采样/幂等）、查询归一化、结构化错误 |
| API | `app/Data/SearchAnalyticsApi.php` | `method+path → [status, payload]`，被 `App\Api.php` 与测试复用 |
| 页面 | `views/pages/admin-search-analytics.php` + `app/Data/SearchAnalyticsPageData.php` | `/admin/search-analytics` 四态看板 |
| 交互 | `public/assets/js/app.js`（`initSearchAnalytics`） + `app-extra.css` | Tab/行导航、异步翻页、播报、390px |

## 表结构（`database/068_search_event.sql`）

`sc_search_event`：`id`、`event_id`（UNIQUE，幂等键）、`event_type`、`query_text`、
`surface`、`result_id`、`position`、`user_hash`、`shard_key`、`occurred_at`、`created_at`。

- 索引：`uk_sc_search_event_event_id`、`idx_sc_search_event_cursor (id)`、
  `idx_sc_search_event_type (event_type,id)`、`idx_sc_search_event_surface (surface,id)`、
  `idx_sc_search_event_query (query_text(64))`。
- 只新增：`CREATE TABLE IF NOT EXISTS`，无 DROP/TRUNCATE/DELETE/ALTER DROP。
- 保留 90 天，仅归档不自动删除；清理需走数据库删除人工确认流程。

## API 契约（Bearer Token，scope=read/write）

| 方法 | 路径 | 说明 |
|---|---|---|
| GET | `/api/v1/search/analytics/events` | 事件列表：`event`、`surface`、`q`、`window`（1h/24h/7d/30d/all）、`cursor`、`limit`(1–100) |
| POST | `/api/v1/search/analytics/events` | 受理事件；`event_id` 幂等：新建 201，重复 200 同一事件 |
| GET | `/api/v1/search/analytics/summary` | 汇总 + 热词榜 + 零结果榜 |
| GET | `/api/v1/search/analytics/queries` | 高频查询词榜 |
| GET | `/api/v1/search/analytics/zero-results` | 零结果查询榜 |

错误码：`event_rejected`（422 事件字段非法）、`invalid_request`（422 查询/游标非法）、
`analytics_unavailable`（503 存储不可用）、`analytics_error`（503 服务异常）、
`AUTH_ERROR`（401/403/429，由 `ApiAuth` 统一处理）。响应统一 `{data, meta.request_id, error}`。

请求示例：

```bash
curl -X POST /api/v1/search/analytics/events \
  -H 'Authorization: Bearer <token>' -H 'Content-Type: application/json' \
  -d '{"event_id":"evt_20261126_0001","event":"search_query","query":"电阻 0603","surface":"search"}'
```

## 页面与交互

- 路由：`/admin/search-analytics`（权限 `admin.view`）。
- 四态：ready / loading / empty / error，错误态带重试；KPI 4 项（总量、独立查询词、零结果率、点击率）。
- 语义结构：单一 `h1`、`role=tablist/tab`、表格 `caption` + `scope=col`、`aria-busy`、`aria-live`。
- 键盘：`/` 聚焦筛选、`Esc` 退出导航、`↑/↓/Home/End` 行导航聚焦、`Enter` 打开行链接、
  `←/→` 切换事件 Tab（roving tabindex）。
- 390px：KPI 两列、事件表由 CSS 转卡片（`data-label`）、点击区 ≥44px、不横向滚动；
  结果区预留 520px 高度 + 骨架屏，异步翻页无布局抖动。
- 异步翻页：`GET /admin/search-analytics/events.json`（会话 + `admin.view`），
  无脚本时退化为 `?cursor=` 分页链接；失败时恢复降级链接并播报。

## 测试

```bash
php platform/tests/batch17-search-analytics.php     # 仓储/服务/API/页面/前端接线
php platform/bin/verify.php                         # 文件/类/路由/API 烟测
php platform/bin/release-check.php                  # 全量回归
```

## 边界与回滚

- 无数据库时页面/API 返回空数据并标注 `source=demo`，不报 500；
- 前端仅渐进增强：无脚本时筛选、分页、表格仍可用；
- 回滚：页面与 API 为新增路由，下线只需移除路由与菜单入口；DDL 表保留不影响既有功能。
