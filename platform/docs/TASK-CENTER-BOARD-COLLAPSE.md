# 任务看板默认折叠闭环

## 目标

把按角色 / 按职能 / 按人员三块看板收进默认折叠区域，将首屏空间优先让给任务列表；需要时展开，并可一键隐藏。

## 交互

```text
默认：任务看板折叠
点击「任务看板」：展开
点击「隐藏任务看板」：收起
再次点击「任务看板」：重新展开
```

KPI「角色 / 职能」点击：

```text
/task-center?board=1#taskBoard
```

自动打开任务看板并滚动到该区域。

## 实现

- 使用原生 `<details id="taskBoard">`，默认不带 `open`；
- 折叠条展示「任务看板 · 按角色 / 职能 / 人员归类统计」；
- 展开后展示原有三块分类看板；
- 展开区提供「隐藏任务看板」按钮；
- 筛选表单在展开状态携带 `board=1`，筛选后保持展开；
- 任务看板折叠时，任务列表上移，首屏聚焦任务列表；
- 原生 `<summary>` 保证无 JavaScript 也能展开/收起。

## 验证

HTTP 已验证：

```text
/task-center            默认折叠，任务列表紧随其后
/task-center?board=1    看板默认展开，含隐藏按钮
KPI 角色/职能链接        指向 board=1#taskBoard
```

测试：

```bash
php material/platform/tests/task-center.php
php material/platform/bin/verify.php
```
