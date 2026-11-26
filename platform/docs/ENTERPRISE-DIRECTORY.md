# 企业名录（M04 F05）

- 模块：M04 搜索与发现 · F05 企业名录
- 页面：`/enterprises`（四态 + 键盘可达 + 390px 卡片列表）
- API：`GET/POST /api/v1/directory/enterprises`、`GET /api/v1/directory/enterprises/{id}`
- 实现：
  - 仓储：`app/Repository/PdoEnterpriseDirectoryRepository.php`
  - 领域服务：`app/Domain/EnterpriseDirectoryService.php`
  - API 分发：`app/Data/EnterpriseDirectoryApi.php`
  - 页面模型：`app/Data/EnterpriseDirectoryPageData.php`

## 仓储契约

| 方法 | 说明 |
|---|---|
| `upsert(array): int` | 以 `code` 为业务唯一键幂等写入；重复返回同一 id |
| `upsertBatch(array): array` | 批量幂等写入（≤500/批，服务层限制），返回 inserted/updated |
| `list(array, ?string $cursor, int $limit): array` | keyset 游标分页（id DESC），limit 1–100 |
| `count/facets/summary/byScale` | 列表统计、行业/地区/类型/规模分面、公开汇总 |
| `findById/findByCode` | 命中/未命中查询（未命中返回 null） |
| `setStatus(int, string): bool` | 状态流转（pending/active/paused/closed），无物理删除 |

- 非法类型/规模/状态/游标/关键词抛 `InvalidArgumentException`；
- 不提供物理删除方法，避免误删企业数据。

## 领域服务契约

- `directory()`：归一化查询 + 分页 + 分面 + 装饰（`url/type_label/scale_label/summary_short`）。
- `safeDirectory()/safeDetail()/safeUpsert()`：结构化错误 `{code,message,status}`，不泄漏 PDO/SQL/堆栈。
- limit 默认 24、上限 100；关键词 ≤60 字符；游标仅接受 base64url 字符集。
- 页面/API 只调用服务，SQL 仅在仓储层。

## API 契约

### GET /api/v1/directory/enterprises

参数：`q`、`type`（buyer/seller/both）、`industry`、`region`、`scale`（micro/small/medium/large/key）、`status`（默认 active；`all` 关闭过滤）、`cursor`、`limit`（1–100，默认 24）。

成功（200）：

```json
{
  "data": {
    "items": [{"id": 1, "code": "E0001", "name": "深圳智能终端", "enterprise_type": "both", "scale": "large", "type_label": "买卖一体", "url": "/enterprises/1"}],
    "count": 1, "total": 1, "next_cursor": null, "has_more": false,
    "facets": {"industries": [{"value": "电子", "count": 1}], "regions": [], "types": [], "scales": []},
    "query": {"q": "", "type": "", "industry": "", "region": "", "scale": "", "status": "active", "cursor": "", "limit": 24},
    "source": "sc_enterprise"
  }
}
```

### GET /api/v1/directory/enterprises/{id}

- 200：企业公开详情；404 `not_found`；non-active 企业视为不存在。

### POST /api/v1/directory/enterprises

- Body：`code`（必填，≤64）、`name`（必填，≤200）、`enterprise_type`、`status`、`industry`、`region`、`scale`、`employee_count`、`credit_level`、`public_summary`、`logo_path`。
- 新建返回 201 `{id, created: true}`；相同 `code` 重复写入返回 200 `{id, created: false}`（幂等）。

### 错误码

| HTTP | code | 场景 |
|---:|---|---|
| 401 | `AUTH_ERROR` | 缺少/无效 Bearer Token |
| 403 | `AUTH_ERROR` | token 无 scope |
| 429 | `AUTH_ERROR` | 超出 token 限流窗口 |
| 422 | `invalid_request` | 参数非法（类型/规模/状态/游标/关键词） |
| 404 | `not_found` | 企业不存在或未公开 |
| 503 | `directory_unavailable` | 仓储/DB 暂不可用（固定文案，不含 SQL） |
| 405 | `method_not_allowed` | 方法不允许 |
| 404 | `route_not_found` | 未知路由 |

鉴权与限流由 `Api::dispatch` → `ApiAuth`/`ApiRateLimiter` 统一执行；`/api/v1/health` 与支付回调除外。

## 页面与交互（`/enterprises`）

- 四态：`ready`（有结果）/`loading`（骨架 + `aria-busy`）/`empty`（空态提示）/`error`（告警 + 重试，保留筛选条件）。
- 语义：`h1` + `section[aria-labelledby]` + 表单 `label` 绑定 + 结果区 `aria-busy`/`aria-live` 计数。
- 键盘：`/` 聚焦搜索，`Esc` 清空筛选，`↑/↓`/`Home`/`End` 切换企业，`Enter` 打开详情。
- 390px：单列卡片（表格窄屏转卡片），点击区 ≥44px；结果区预留 520px 高度，异步刷新不抖动。

## 测试

`php platform/tests/batch16-enterprise-directory.php`（SQLite 内存库覆盖仓储/服务/API/页面）
