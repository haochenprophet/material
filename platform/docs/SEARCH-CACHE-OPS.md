# 搜索缓存运维（M04 F08 交互）

搜索缓存的真实文件后端 + `/admin/search-cache` 运维面板。对应批次 17 的 6 条交互任务
（键盘可达、390px 可用、无布局抖动），并补齐支撑交互所需的真实读写实现。

## 分层

| 层 | 类 / 文件 | 职责 |
|---|---|---|
| 存储 | `app/Data/FileSearchCache.php` | 文件缓存：JSON 条目 + TTL、墓碑前缀失效、统计；不删除文件 |
| 视图模型 | `app/Data/SearchCachePageData.php` | 四态、KPI、条目/策略表、390px 预算、键盘映射 |
| 页面 | `views/pages/admin-search-cache.php` | `/admin/search-cache`：预热、失效、条目、策略 |
| 交互 | `public/assets/js/app.js`（`initSearchCache`） + `app-extra.css` | Tab 键盘、异步提交、统计刷新、播报、防抖动 |
| 路由 | `app/Router.php` | 页面 + `POST /admin/search-cache/prewarm` / `invalidate` + `GET /admin/search-cache/stats.json` |

缓存 key 由 `SearchCachePolicy::key()` 生成（`s:` + sha256 前 32 位），磁盘文件名为
`sha1(key).json`，避免路径穿越；值上限 256KB。

## TTL 策略（与 `SearchCachePolicy` 一致）

| 类型 | TTL | 场景 |
|---|---|---|
| 热词结果 | 10s | 高命中查询保持新鲜 |
| 普通结果 | 60s | 默认搜索读缓存 |
| 空结果负缓存 | 30s | 防缓存穿透 |
| 降级结果 | 5s | `db_fallback` 结果短暂缓存 |
| 仅筛选 | 不缓存 | `filters_only` 不落缓存 |

失效采用**墓碑前缀**（`s:search:` / `s:suggest:` / `s:category:`）：写入 `_invalidations.json`，
命中判断比对时间戳，不删除任何文件；过期条目只统计，清理需人工审批。

## 页面与交互

- 路由：`/admin/search-cache`（权限 `admin.view`）。
- 预热表单：查询词 + 场景 + 角色 → 真实调用 `SearchCachePolicy::key()` 与 `FileSearchCache::set()`，
  返回 key / TTL / 结果数；空结果走负缓存并标注。
- 失效表单：选择前缀 → 墓碑失效并返回受影响条目数。
- 统计 KPI：条目数 / 可用 / 过期 / 占用空间；条目表含 TTL、存活、剩余、大小、状态。
- 渐进增强：无脚本时表单 `POST` 原样提交并由服务端重定向 + flash；有脚本时拦截为
  `fetch`（`Accept: application/json`、`credentials: same-origin`、CSRF 字段），
  按钮 `aria-busy`、`aria-live` 播报、失败恢复提示。
- 键盘：`←/→/Home/End` 切换「条目/策略」Tab（roving tabindex）、`r` 刷新统计、
  `Esc` 清空表单、`Enter` 提交。
- 390px：KPI 两列、条目表转卡片（`data-label`）、点击区 ≥44px、不横向滚动；
  结果区预留 420px + 骨架屏，异步刷新无布局抖动。
- 异步端点（会话 + `admin.view`）：`GET /admin/search-cache/stats.json`。

## 测试

```bash
php platform/tests/batch17-search-cache.php
php platform/bin/verify.php
php platform/bin/release-check.php
```

测试覆盖：文件缓存写读/过期/墓碑失效/统计、视图模型四态与 390px、页面 200 与语义结构、
CSRF 预热与失效真实落盘、异步前端接线、`node --check`。

## 边界与回滚

- 无缓存目录写权限时页面显示错误态（503 语义），不抛 500；
- 缓存不存 PII：预热只写入公开检索结果 ID/标题/分数；
- 回滚：移除页面路由与表单即停用；`platform/storage/cache/` 已被 `.gitignore` 忽略，
  目录可整目录人工清理（非数据库删除）。
