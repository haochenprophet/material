# 搜索建议（M04 F04）

- 模块：M04 搜索与发现 · F04 搜索建议
- 页面：`/search/suggest`
- API：`GET /api/v1/search/suggest`
- 实现：`app/Data/SearchSuggestionPageData.php` + `views/pages/search-suggest.php` + `public/assets/js/app.js`（combobox 渐进增强）

## 页面状态

| 状态 | 触发 | 呈现 |
|---|---|---|
| `ready` | 有前缀且有匹配词 | 建议列表（最多 8 条，热度降序） |
| `loading` | 输入变化、等待接口 | 骨架行 + `aria-busy="true"`，列表区预留高度 |
| `empty` | 空前缀或没有匹配 | 空态说明 + 返回全部物料入口 |
| `error` | 索引/接口不可用 | 结构化告警 + 重试链接，保留可搜索输入框 |

列表容器高度固定为 `8 × 44px + 12px = 364px`（`SearchSuggestionPageData::RESERVED_HEIGHT_PX`），异步渲染不改变容器高度，避免布局抖动（CLS）。

## 键盘交互

| 按键 | 行为 |
|---|---|
| `↑` / `↓` | 上/下移动选中项（循环边界收敛） |
| `Home` / `End` | 跳到首项/末项 |
| `Enter` | 打开当前建议的搜索页 |
| `Tab` | 将当前建议填入输入框 |
| `Esc` | 关闭建议列表并将 `aria-expanded` 置为 false |

输入框使用 `role="combobox"` + `aria-autocomplete="list"` + `aria-controls="suggest-listbox"` + `aria-activedescendant`；选项使用 `role="option"` 与 `aria-selected`。

## 移动端（390px）

- 单列列表，选项点击区高度 ≥ 44px（移动 48px）；
- 输入框换行时提交按钮独占一行，避免横向滚动；
- 断点复用 `ViewportBudget`：`ViewportBudget::check(['viewport' => 390, 'columns' => 1, 'tap_target' => 44])` 返回 `ok`。

## API 契约

`GET /api/v1/search/suggest?q=<prefix>&limit=<1..8>`

- 鉴权：默认启用 Bearer Token（`API_REQUIRE_TOKEN=1`），鉴权与限流复用 `ApiAuth`/`ApiRateLimiter`；健康检查与支付回调除外。
- 参数：
  - `q`：前缀，必填校验最大 40 字符，超限 `422 INVALID_PREFIX`；空字符串返回空列表（200）；
  - `limit`：1–8，默认 8，越界自动收敛。
- 成功响应：

```json
{
  "data": {
    "query": {"raw": "电阻", "normalized": "电阻"},
    "items": [{"term": "电阻 0603", "hits": 120, "type": "material", "value": "电阻 0603"}],
    "total": 1,
    "empty": false,
    "mode": "ready",
    "source": "search_index",
    "min_prefix": 1,
    "max_suggestions": 8
  },
  "meta": {"request_id": "...", "version": "...", "release": "..."},
  "error": null
}
```

- 错误码：
  - `401 AUTH_ERROR`：缺少/无效 Bearer Token；
  - `429 AUTH_ERROR`：超过 token 限流窗口；
  - `422 INVALID_PREFIX`：前缀超长；
  - `500 INTERNAL`：未预期异常（不返回 SQL/内部堆栈）。

## 数据与降级

- 优先 `PdoSearchIndexRepository::suggest()`（`sc_search_index` 前缀匹配）；
- 索引不可用或结果为空时降级到内置热词表（`SearchSuggestionPageData::defaultTerms()`），并在 `source` 标记 `fallback_terms` / `demo_terms`；
- 建议不做全表 LIKE，不加前缀不发请求。

## 测试

`php platform/tests/batch16-search-suggest.php`
