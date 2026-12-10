# 统一时间线 API（只读）

> 版本：v3.72.0 · 2026-12-10
> 仅返回当前会话可见实体的事件，不写数据库。

## 1. 问题 Trace

```http
GET /api/v1/timeline/issue/{id}
```

权限：`issue.view`，并通过问题可见范围校验。

响应：

```json
{
  "ok": true,
  "generated_at": "2026-12-10T12:00:00+08:00",
  "entity": "issue",
  "entity_id": 1,
  "count": 2,
  "events": [
    {
      "id": "issue-trace-1",
      "at": "2026-11-28 15:59:00.000",
      "title": "test",
      "description": "Why do this",
      "actor": "",
      "type": "已完成",
      "tone": "ok",
      "meta": ["行动", "P1"]
    }
  ]
}
```

## 2. 任务 Trace

```http
GET /api/v1/timeline/task?key=issue%3A3
GET /api/v1/timeline/task/issue%3A3
```

权限：`issue.view`。

响应：

```json
{
  "ok": true,
  "entity": "task",
  "entity_id": "issue:3",
  "count": 4,
  "events": []
}
```

## 3. 错误

| HTTP | error |
|---:|---|
| 400 | `task_key_required` |
| 403 | `forbidden` |
| 404 | `not_found` |
| 500 | `internal_error` |
| 503 | `database_not_configured` |

## 4. CSV 导出

```text
GET /issues/{id}/trace.csv
GET /task-center/task.csv?id={task_key}
```

- 权限：`issue.view`；
- 只读；
- UTF-8 BOM；
- 任务 CSV 字段：时间、类型、内容、状态从/到、进度从/到、操作人。

## 5. 店铺动态

```http
GET /api/v1/timeline/store
```

权限：`listing.view`，需要当前店铺上下文。

返回当前店铺聚合动态：

- 订单；
- 售后；
- 物流；
- 评价；
- 公告；
- 活动。

## 6. 买家动态

```http
GET /api/v1/timeline/buyer
```

权限：登录会话。

返回当前买家的订单和支付动态。

## 7. 商家入驻里程碑

```http
GET /api/v1/timeline/merchant
```

权限：`listing.view`，需要当前店铺上下文。

返回店铺创建、认证、物料提报/上架等里程碑。

## 8. 项目 / 供应链

```http
GET /api/v1/timeline/project/{id}
```

权限：`admin.view`。

返回：

- `events`：`sc_project_event` 项目事件；
- `inventory`：`sc_inventory_txn` 库存流水；
- `count`：两者合计。

## 9. 与页面一致

- 问题事件由 `TimelineEvent::fromIssueTrace()` 生成；
- 任务事件由 `TimelineEvent::fromTaskTrace()` 生成；
- 与页面时间线共用同一字段模型；
- 不返回附件二进制，只返回事件摘要；
- 不改变原 Trace 数据。
