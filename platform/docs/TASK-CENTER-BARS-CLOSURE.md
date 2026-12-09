# 任务详情 · 双横条与可编辑任务信息闭环

> 页面：`/task-center/task?id=<task_key>&return=<task_center_url>`
> 目标：快速编辑、任务信息改为 Trace 上方两条横条；Trace 区域全宽扩展；任务信息可变更并自动进入 Trace。

## 闭环方案（10 轮）

| 轮次 | 工作项 | 验收 |
|---|---|---|
| R1 | 页面信息架构重排 | 摘要 → 快速编辑横条 → 任务信息横条 → 全宽 Trace |
| R2 | 快速编辑横条 | 标题、状态、等级、进展、截止一行编辑 |
| R3 | 任务信息横条 | 角色、职能、归属、项目、场景一行编辑 |
| R4 | 双表单独立提交 | 提交任一横条不覆盖另一横条字段 |
| R5 | 任务信息覆盖层 | `sc_task_center_task_info` 持久化 |
| R6 | 变更自动 Trace | 角色/职能/归属/项目/场景变化自动生成记录 |
| R7 | Trace 区域扩展 | 去掉右侧栏限制，时间线与媒体全宽展示 |
| R8 | 响应式 | 900px 收窄字段，620px 横条表单单列 |
| R9 | 可访问性 | 双栏 aria-label、Trace 按钮 aria-controls/aria-expanded、进度条 aria |
| R10 | 回归闭环 | 单测、HTTP、i18n、迁移、视觉截图 |

## 数据

```text
sc_task_center_task       标题/状态/等级/进展/归属/截止覆盖
sc_task_center_task_info  角色/职能/项目/场景覆盖
sc_task_center_trace      时间线
sc_task_center_trace_media 多媒体证据
```

新增迁移：

```text
database/140_task_center_info.sql
```

仅 `CREATE TABLE IF NOT EXISTS`，无删除操作。

## Trace 记录格式

```text
角色：买家 → 卖家
职能：采购 → 供应链协同
项目：任务中心演示项目 → 连接器平台项目
场景：全站 → 供应商现场
```

变更即时写入时间线，操作人、时间、变更前后值完整保留。

## 验证

```bash
php material/platform/tests/task-center.php
php material/platform/tests/universal-search.php
php material/platform/tests/php-syntax.php
php material/platform/tests/i18n-ui-residual.php
php material/platform/tests/i18n-locale-coverage.php
php material/platform/bin/verify.php
```

HTTP 实测：

```text
POST /task-center/task action=update  （快速编辑横条）
POST /task-center/task action=update  （任务信息横条）
GET  /task-center/task                （回显与 Trace）
```

桌面 1440px 与移动 390px 均已渲染验证。
