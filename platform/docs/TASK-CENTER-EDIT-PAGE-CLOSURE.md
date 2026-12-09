# 任务编辑独立页闭环

> 详情：`/task-center/task?id=<task_key>&return=<task_center_url>`
> 编辑：`/task-center/task/edit?id=<task_key>&return=<task_center_url>`

## 需求

- 将原详情页的“快速编辑”“任务信息”两个横条收进一个编辑菜单/入口；
- 点击进入独立修改页面；
- 修改后可以返回详情或关闭回任务中心；
- 详情页只保留摘要与 Trace，降低页面长度和操作干扰。

## 闭环方案

| 轮次 | 内容 | 验收 |
|---|---|---|
| R1 | 详情页移除两个编辑横条 | 只保留摘要与 Trace |
| R2 | 详情页增加“编辑任务”入口 | 指向 `/task-center/task/edit` |
| R3 | 新增编辑页路由与视图 | `task-center-edit` |
| R4 | 合并快速编辑字段 | 标题/状态/等级/进展/截止 |
| R5 | 合并任务信息字段 | 角色/职能/归属/项目/场景 |
| R6 | 编辑页保存并返回详情 | `after=detail` |
| R7 | 编辑页保存并关闭回任务中心 | `after=close` |
| R8 | 取消/关闭/返回详情 | 三种退出路径 |
| R9 | 修改自动写入 Trace | 复用任务信息/任务覆盖层 |
| R10 | 测试、HTTP、视觉、i18n | 全部通过 |

## 页面结构

```text
任务详情
  ├─ 任务摘要
  ├─ [编辑任务]  ← 独立入口
  └─ 全宽 Trace 时间线

任务编辑
  ├─ 返回详情 / 关闭
  ├─ 快速编辑
  ├─ 任务信息
  └─ 保存并返回 / 保存并关闭 / 取消
```

## 验证

```bash
php material/platform/tests/task-center.php
php material/platform/tests/universal-search.php
php material/platform/tests/php-syntax.php
php material/platform/tests/i18n-ui-residual.php
php material/platform/tests/i18n-locale-coverage.php
php material/platform/bin/verify.php
```

实际 HTTP 已验证：

```text
GET  /task-center/task/edit?id=demo%3A1&return=/task-center
POST /task-center/task?page=edit&after=close   → /task-center
POST /task-center/task?page=edit&after=detail  → /task-center/task?id=...
```
