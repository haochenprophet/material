# 任务中心 KPI 点击筛选闭环

## 需求

任务中心统计卡片不只是展示，还可点击后自动筛选对应任务。

## 交互

| 卡片 | 点击行为 |
|---|---|
| 任务总数 | 清空筛选，查看全部任务 |
| 未完成 | `?state=open`，只显示 open 状态任务 |
| 已逾期 | `?due=overdue`，只显示逾期任务 |
| 涉及人员 | `?assigned=1`，只显示已指派任务 |
| 角色 / 职能 | 跳转 `#task-groups`，聚焦角色/职能/人员归类面板 |

## 实现

- 卡片改为可访问的 `<a class="kpi kpi-link">`；
- 当前生效的 KPI 使用 `is-active`、`aria-current="page"`；
- 筛选表单携带 `state` / `assigned` 隐藏字段，继续筛选时不丢上下文；
- `TaskCenterService::collect()` 新增：
  - `state=open`
  - `state=overdue`
  - `assigned=1`
- 数据源、任务列表、统计数字、分类面板同步使用过滤后的结果；
- 桌面 5 等分 KPI，移动端 2 列，点击区域完整。

## 验证

```bash
php material/platform/tests/task-center.php
php material/platform/tests/php-syntax.php
php material/platform/tests/i18n-ui-residual.php
php material/platform/tests/i18n-locale-coverage.php
php material/platform/bin/verify.php
```

HTTP 已验证：

```text
/task-center?state=open
/task-center?due=overdue
/task-center?assigned=1
/task-center#task-groups
```

KPI 卡片均返回 200，筛选条件生效，当前卡片高亮。
