# 任务详情 UI 优化 · 10 轮闭环

> 页面：`/task-center/task?id=<task_key>&return=<task_center_url>`
> 目标：简洁、信息层级清晰、操作效率更高；`添加 Trace` 按钮位于「任务 Trace」标题后。

| 轮次 | 优化 | 状态 |
|---|---|---|
| R1 | 页面改为任务摘要 + 左 Trace + 右快速编辑两栏工作区 | 完成 |
| R2 | 摘要区整合状态、等级、进展、来源、角色、职能、人员、项目 | 完成 |
| R3 | 快速编辑收进固定侧栏，状态/等级/进展/归属/截止一屏可改 | 完成 |
| R4 | `＋ 添加 Trace` 移到 `任务 Trace` 标题右侧 | 完成 |
| R5 | Trace 输入改为可折叠 Composer，按需展开，不默认占据时间线空间 | 完成 |
| R6 | Trace 时间线压缩头像、正文、状态变化和媒体网格 | 完成 |
| R7 | 页头增加「快速编辑」锚点，移动端可直接跳转编辑区 | 完成 |
| R8 | 响应式：1050px 两栏转单栏，700px 压缩卡片与编辑行 | 完成 |
| R9 | 无障碍：进度条 aria、Trace 按钮 aria-controls/aria-expanded、details 原生折叠 | 完成 |
| R10 | 回归：编辑 POST、Trace 发布、图片上传、逾期高亮、搜索入口、i18n | 完成 |

## 视觉验证

桌面 1440px 与移动 390px 已用无头浏览器渲染验证，页面无横向溢出，Trace 按钮位于标题右侧，Composer 在时间线下方可展开。

## 验证命令

```bash
php material/platform/tests/task-center.php
php material/platform/tests/universal-search.php
php material/platform/tests/php-syntax.php
php material/platform/tests/i18n-ui-residual.php
php material/platform/tests/i18n-locale-coverage.php
php material/platform/bin/verify.php
```
