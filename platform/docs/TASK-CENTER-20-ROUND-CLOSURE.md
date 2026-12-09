# 任务中心 20 轮闭环记录

> 入口：`/task-center` · 详情：`/task-center/task?id=<task_key>&return=<task_center_url>`
> 目标：任务详情、状态/等级/进展/归属编辑、Trace 时间线、多媒体证据、逾期高亮、搜索联动。

| 轮次 | 交付 | 验收 |
|---|---|---|
| R1 | 任务详情路由与返回任务中心 | `/task-center/task` 可打开，return 保留筛选 |
| R2 | 任务标题/状态/等级编辑 | 详情表单 + POST 覆盖层 |
| R3 | 进展百分比与归属编辑 | 覆盖层 + 列表进度条 |
| R4 | 截止日期编辑与逾期计算 | 逾期布尔值 + 天数提醒 |
| R5 | `sc_task_center_task` 覆盖层 | 不修改来源业务表 |
| R6 | `sc_task_center_trace` 时间线 | 更新/进展/状态记录 |
| R7 | 编辑自动 Trace | 状态、等级、进展、归属、截止变化自动记录 |
| R8 | 多媒体 Trace | 图片、视频、文件渲染 |
| R9 | 上传安全 | CSRF、MIME/魔数/尺寸/大小校验 |
| R10 | Trace 附件持久化 | `sc_task_center_trace_media` |
| R11 | 任务中心逾期高亮 | 红色截止、红色逾期徽标、红色状态 |
| R12 | 列表任务详情深链 | 标题/查看进入详情 |
| R13 | 任务搜索“李工” | 搜索任务中心人员字段 |
| R14 | 搜索返回任务中心 | return 参数贯穿搜索/分页/范围切换 |
| R15 | 搜索进入任务详情 | tasks scope URL 指向详情页 |
| R16 | 任务中心搜索入口 | `/search/all?scope=tasks` |
| R17 | i18n | 中文残留 0，语种覆盖通过 |
| R18 | 单元/页面测试 | `tests/task-center.php` |
| R19 | HTTP 实测 | 编辑、文字 Trace、图片 Trace、逾期列表 |
| R20 | 回归与提交 | `verify.php`、迁移测试、git commit |

## 数据表

```text
sc_task_center_task
sc_task_center_trace
sc_task_center_trace_media
```

迁移：`database/139_task_center_trace.sql`（仅 CREATE TABLE IF NOT EXISTS，无删除）。

## 本轮命令

```bash
php material/platform/tests/task-center.php
php material/platform/tests/universal-search.php
php material/platform/tests/php-syntax.php
php material/platform/tests/i18n-ui-residual.php
php material/platform/tests/i18n-locale-coverage.php
php material/platform/bin/verify.php
```

## 实际 HTTP 验收

```text
GET  /task-center/task?id=demo%3A1&return=%2Ftask-center
POST /task-center/task  action=update
POST /task-center/task  action=add_trace（文字）
POST /task-center/task  action=add_trace（图片）
GET  /task-center  → 逾期红色标记 / 进度条 / 更新时间
```

## 提交

```text
de120a30 feat(tasks): add task detail trace and overdue highlights
df908eb3 fix(tasks): route task search results to task detail
```
