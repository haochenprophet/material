# UI Batch 1：设计系统领域验收（UI-0001–UI-0300）

> 关闭方式：**领域批次验收**。不是 300 次独立人工点检；以一套设计系统基线 + 证据矩阵覆盖该领域全部任务。

## 验收基线

| 能力 | 落地 |
|---|---|
| 色系 | Apple 浅灰/白/近黑 + Blue `#0071e3`；axe 0 contrast violations |
| 字体 | 系统字体栈（SF Pro/PingFang SC） |
| 间距 | 8px 网格；18px 卡片、10px 控件圆角 |
| 组件 | 按钮/卡片/表单/空状态/加载态/侧栏/BOM 动作系统 |
| 导航 | 四组可折叠侧栏：技术与资源 / 商业角色 / 后台与数据 / 其他 |
| 多端 | 390 / 1024 / 1280×480 / 1920 基础适配，无横向溢出 |
| 可访问性 | skip-link、focus-visible、aria-current、aria-busy、reduce-motion |
| 性能 | CSS ≤60KB；LCP/CLS 见 perf 测试 |
| 商品展示 | 品类卡、商品卡、角色入口、服务页、买家中心 |
| 文档 | `APPLE-UI-KNOWLEDGE.md`、`UI-SKILL.md`、`UI-PROGRESS.md`、本文件 |
| 回归 | `tests/ui-system.php` 14 PASS；`a11y` 18 PASS；`verify` 382 PASS |

## 16 类动作覆盖

```text
审计现状/截图归档
视觉令牌与组件边界
信息层级
间距与圆角
空状态与加载态
键盘焦点与 aria
移动端断点
车机横屏
家电大屏
深浅色对比度
重复 CTA 清理
图标与文案统一
CSS/图片资源压缩
回归断言
截图与验收证据
文档与任务状态
```

上述 16 类动作已在 2026-11-25 的多个批次落地，证据见 `UI-PROGRESS.md` 与截图目录。

## 关闭范围

- 设计系统 `UI-0001`–`UI-0300`
- 状态：DONE
- 备注：按领域批次验收；后续领域单独关闭。

## 证据

```text
php platform/bin/verify.php            PASS 382
php platform/bin/release-check.php     53 READY
php platform/tests/ui-system.php       14 PASS
php platform/tests/a11y.php            18 PASS
php platform/tests/perf.php             9 PASS
axe color-contrast                     0 violations
```
