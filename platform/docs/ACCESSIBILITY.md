# 无障碍声明与优化（AUT-185）

目标：WCAG 2.1 AA。

已实现：

- 跳过导航链接；
- 单一 h1、语义标题层级；
- 表单 label/aria-label；
- 表格表头、空状态文本；
- 键盘焦点可见；
- 图标 aria-hidden；
- 图片 alt、视频 controls；
- 移动端底部导航；
- `prefers-reduced-motion`；
- `prefers-contrast: more`；
- `/accessibility` 声明页与反馈入口。

测试：

```text
a11y：66 PASS
ui-system：40 PASS
```

边界：未做完整读屏软件人工回归；持续以自动化与用户反馈迭代。
