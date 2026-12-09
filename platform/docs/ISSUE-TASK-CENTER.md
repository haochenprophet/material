# 问题中心 · 任务中心

> 入口：`/issues/tasks`
> 目标：把全站与任务相关的所有事务，按角色、职能、人员统一梳理。

## 1. 数据来源

| 来源 | 表 | 字段映射 |
|---|---|---|
| 平台任务计划 | `sc_task` | title/description → what；owner_user_id → who；role → role；due_date → when；project_id → where |
| 研发 Final Item | `sc_rnd_final_item` | name → what；owner → who；owner_discipline → function；due_date → when |
| 研发需求 | `sc_rnd_requirement` | title/description → what；owner → who；status/priority → state |
| 研发缺陷 | `sc_rnd_defect` | title/description → what；owner → who；severity/status |
| 研发交付物 | `sc_rnd_deliverable` | name → what；owner → who；discipline → function |
| 问题中心 | `sc_issue` | issue_no/title → what；assignee/reporter → who；sla_due_at → when；source_ref → where |
| task.sql `tasks` | `tasks` | content → what；owner/sponsor → who；start/end → when |
| task.sql `sequence` | `sequence` | name → what；owner → who；start/end → when；depend/manpower |
| task.sql `schedule` | `schedule` | what → what；who → who；when → when；where → where |

## 2. task.sql 接入

支持两种方式：

### 2.1 同库读取

把 `database/task.sql` 的目标表放到平台数据库同一连接可访问的位置，任务中心会自动读取。

### 2.2 独立 `task` 库

通过环境变量指向独立库，避免与平台业务表混用：

```text
TASK_DB_DSN=mysql:host=127.0.0.1;port=3306;dbname=task;charset=utf8mb4
TASK_DB_USER=...
TASK_DB_PASS=...
```

只读查询，不执行 `DELETE / TRUNCATE / DROP`，不修改 task.sql 表。

## 3. 角色 / 职能 / 人员

任务统一规范：

```text
role      买家 / 卖家 / 商家 / 企业 / 研发 / 平台 / 质量 / 财务 / ...
function  采购 / EE / ME / 质量 / 财务 / 项目管理 / 问题处理 / ...
person    负责人、处理人、提交人
```

页面提供三组聚合：

- 按角色：每个角色的任务总数、未完成、逾期、涉及人数；
- 按职能：EE、ME、采购、质量、财务、项目管理等职能负载；
- 按人员：每个人的任务数、未完成、逾期，点击进入个人筛选。

## 4. 权限

```text
路由权限：issue.view
管理员：全站任务
其他用户：自己角色 + 本人相关任务（按 person_id / role 匹配）
```

## 5. 筛选

```text
q          任务 / 项目 / 人员 / 职能关键词
source     来源
role       角色
function   职能
person     人员
status     状态
due        overdue / today / week
```

## 6. 兜底

- 单个任务源表缺失时只跳过该源，不影响其它来源；
- 所有来源为空时显示演示快照，并在页面标记“演示数据”；
- 任务状态统一为待办、进行中、阻塞、待验收、完成、取消等；
- 逾期排序优先，其次截止日期和优先级。

## 6.1 任务详情与 Trace 协作

任务明细标题进入：

```text
/task-center/task?id=<task_key>&return=<task_center_url>
```

可编辑：

```text
任务标题
状态
等级 / 优先级
进展 %
归属
截止日期
```

修改写入 `sc_task_center_task` 覆盖层，不修改来源业务表；每次修改自动生成一条 Trace 更新记录。

Trace 时间线支持：

```text
文字进展
图片
视频
PDF / ZIP / DOCX / XLSX / TXT / CSV
```

附件写入：

```text
public/uploads/tasks/YYYY/MM/
```

Trace 数据表：

```text
sc_task_center_task
sc_task_center_trace
sc_task_center_trace_media
```

迁移：

```text
database/139_task_center_trace.sql
```

逾期任务在任务中心列表和详情页都会红色标记，列表状态列追加“逾期”徽标，详情页顶部显示逾期天数提醒。

## 7. 测试


```bash
php material/platform/tests/task-center.php
```

覆盖：多来源聚合、按角色、按职能、按人员、逾期、来源统计、筛选、非管理员可见性、页面入口。

## 8. 任务搜索引擎

任务中心已接入全站搜索引擎，新增 `tasks` 搜索范围：

```text
/task-center                任务中心搜索框
/search/all?scope=tasks     全站搜索中的任务范围
/issues/tasks               问题中心内任务入口
```

检索字段覆盖任务中心全部内容：

```text
任务标题 / 内容
角色
职能
人员
项目 / 场景
来源
状态
优先级
截止时间
```

支持多关键词（空格分词，全部命中），并按标题相关度排序；权限沿用 `issue.view`：

```text
管理员：全站任务
普通用户：自己角色 + 本人相关任务
未登录：不返回任务结果
```

任务中心页面顶部搜索框提交到：

```text
/search/all?scope=tasks
```

搜索结果可直接进入对应任务、研发、问题或任务计划页面。

搜索页会保留来源入口：

```text
返回任务中心
```

范围标签、建议词和分页都会携带 `return` 参数，返回时回到进入搜索前的任务中心页面；任务中心内部的筛选链接也保持在 `/task-center`，不会跳回问题中心。


