# 搜索降级与兜底（M04 F10）

主搜索不可用时的逐级降级：`normal → cache_only → db_fallback → filters_only`。
对应批次 17 的 46 条任务（仓储 10 + 服务 9 + API 10 + 页面 10 + 交互 7）。

## 分层

| 层 | 类 / 文件 | 职责 |
|---|---|---|
| 仓储 | `app/Repository/PdoSearchFallbackRepository.php` | 健康探针快照（`snapshot_id` 幂等）+ 最近可用结果快照（`cache_key` 幂等 upsert，TTL 读时过期） |
| 领域 | `app/Domain/SearchFallbackService.php` | 健康判定、逐级降级执行、探针记录、结构化错误；复用 `SearchDegradationPolicy` / `SearchCachePolicy` |
| API | `app/Data/SearchFallbackApi.php` | 降级状态/历史/快照/探针/带降级搜索 |
| 页面 | `views/pages/admin-search-degradation.php` + `app/Data/SearchDegradationPageData.php` | `/admin/search-degradation` 模式预览 + 健康矩阵 + 快照/探针 |
| 交互 | `public/assets/js/app.js`（`initSearchDegradation`） | 模式 Tab 键盘切换、`r` 刷新、异步加载快照、播报 |

## 表结构（`database/069_search_degradation.sql`）

`sc_search_health_snapshot`：`snapshot_id`（UNIQUE 幂等）、`search_ok/cache_ok/db_ok`、
`index_lag_seconds`、`mode`、`notice`、`shard_key`、`captured_at`。

`sc_search_fallback_result`：`cache_key`（UNIQUE）、`query_text`、`mode`、`payload`(TEXT)、
`result_count`、`expires_at`、`updated_at`。

- 索引：`uk_sc_search_health_snapshot`、`idx_sc_search_health_cursor (id)`、
  `uk_sc_search_fallback_result (cache_key)`、`idx_sc_search_fallback_cursor (id)`、
  `idx_sc_search_fallback_expiry (expires_at)`。
- 只新增；过期快照只统计不删除，清理需人工确认。

## 降级规则

| 模式 | 触发条件 | 行为 | TTL |
|---|---|---|---|
| `normal` | 主搜索可用且延迟 ≤60s | 全量关键词搜索 | — |
| `cache_only` | 主搜索不可用，缓存可用 | 返回 `sc_search_fallback_result` 快照 | 30s |
| `db_fallback` | 搜索与缓存不可用，DB 可用 | 关键词直查 MySQL，结果可能不完整 | 10s |
| `filters_only` | 全部不可用 | 仅分类/属性筛选，空结果 + notice，页面不白屏 | 0 |

主搜索失败会自动写入健康探针（`search_ok=false`），下次请求直接进入缓存模式。

## API 契约

| 方法 | 路径 | 说明 |
|---|---|---|
| GET | `/api/v1/search/degradation/status` | 当前模式 + 依赖健康 + 快照统计 |
| GET | `/api/v1/search/degradation/history` | 健康探针历史（`cursor`/`limit`） |
| GET | `/api/v1/search/degradation/snapshots` | 结果快照列表（`mode`/`q`/`cursor`/`limit`） |
| POST | `/api/v1/search/degradation/snapshots` | 快照幂等 upsert（`cache_key` 唯一，TTL 1–3600） |
| POST | `/api/v1/search/degradation/probe` | 健康探针（`snapshot_id` 幂等） |
| GET | `/api/v1/search/fallback` | 按降级链执行搜索，降级结果仍 200 |

错误码：`invalid_request`（422 参数/游标/TTL/payload 非法）、
`degradation_unavailable`（503 快照或探针存储不可用）、`degradation_error`（503 服务异常）、
`fallback_unavailable`（503 降级执行异常）。降级结果恒为 200，携带
`mode / degraded / source / notice / attempts`，便于前端提示与排障。

## 页面与交互

- 路由：`/admin/search-degradation`（权限 `admin.view`）。
- 模式预览：`?preview=normal|cache_only|db_fallback|filters_only`，仅影响展示、不写库；
  无脚本时链接直达，有脚本时原地切换 + `history.replaceState`。
- 健康矩阵：搜索 / 缓存 / DB 三卡 + 索引延迟（warn 30s / critical 300s）。
- 四态齐备；快照表 `caption`+`scope`，探针历史 `time` 语义；错误态重试。
- 键盘：`←/→/Home/End` 切换模式 Tab（roving tabindex）、`r` 刷新状态、`Esc` 清除预览。
- 390px：健康卡两列、表格转卡片、点击区 ≥44px；结果区预留 460px + 骨架屏防抖动。
- 异步端点（会话 + `admin.view`）：`/admin/search-degradation/status.json`、
  `/history.json`、`/snapshots.json`；失败时恢复降级链接并 `aria-live` 播报。

## 测试

```bash
php platform/tests/batch17-search-degradation.php
php platform/bin/verify.php
php platform/bin/release-check.php
```

## 边界与回滚

- 仓储可空注入：CLI/演示/无数据库环境自动跳过读写，来源标记 `default`；
- 快照 `payload` ≤64KB，`cache_key` 必须为 `SearchCachePolicy::key()` 输出；
- 回滚：路由/页面/API 均为新增；表保留不删除，不影响既有搜索链路。
