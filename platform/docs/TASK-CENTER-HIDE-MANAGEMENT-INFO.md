# 任务中心顶部管理信息隐藏

## 变更

默认隐藏以下两块内容：

```text
当前任务计划 / 研发 / 历史任务源较少…演示快照提示
全站任务视图 / 管理员视角…来源计数（demo · 11 / issue · 6）
```

页面现在直接从搜索条开始：

```text
任务中心标题
搜索条
筛选区
KPI
任务看板（默认折叠）
任务明细
```

## 代码清理

- 删除 `task-center-demo` 提示条渲染；
- 删除 `task-center-intro` 视图说明与来源计数渲染；
- 删除相关 CSS：
  - `.task-center-intro`
  - `.task-center-sources`
  - `.task-center-demo`
- 删除未使用的 `$isAdmin` 变量；
- 保留来源筛选功能，但不再在顶部暴露管理视角说明；
- 保留搜索、KPI、筛选、任务看板、任务明细的真实数据来源。

## 结果

- 首屏有效信息密度提高；
- 不再向普通用户展示演示数据/管理视角说明；
- 来源过滤能力仍保留在筛选区；
- 任务列表在折叠任务看板后直接进入首屏。

## 测试

```bash
php material/platform/tests/task-center.php
php material/platform/bin/verify.php
```
