# UI Batch 7：多端体验领域验收（UI-3251–UI-4250）

> 关闭方式：领域批次验收。5 个视口 × 8 个关键页面 = 40 项自动审计，0 横向溢出。

## 视口

| 端 | 视口 | 重点 |
|---|---|---|
| 电脑 | 1440×900 | 侧栏 + 内容，品类/角色/服务完整 |
| 平板 | 1024×768 | 侧栏收窄，品类 5 列，角色/服务 2 列 |
| 手机 | 390×844 | 底部导航，单列卡片，搜索置顶 |
| 车机 | 1280×480 | 侧栏抽屉，全宽内容，菜单入口 |
| 家电/大屏 | 1920×1080 | 10-foot 字号，260px 侧栏，1600px 内容 |

## 审计页面

`/` `/category/resistor` `/bom` `/service` `/developers` `/enterprise` `/merchant` `/account`

## 结果

```text
checks: 40
overflow: 0
```

- 无横向滚动
- 单一 h1 维持
- 移动端搜索条/表单可用
- 车机侧栏抽屉化
- 大屏 8 列品类 / 加大字号
- 平板新增 981–1200 断点：品类 5 列、角色/服务/技术/账户 2 列

## 证据

- `storage/logs/ui-device-audit.json`
- `storage/preview/ui-home-390.png`
- `storage/preview/ui-tablet-1024.png`
- `storage/preview/ui-car-1280x480.png`
- `storage/preview/ui-tv-1920.png`
- `tests/a11y.php` 24 PASS
- `tests/perf.php` 9 PASS
- `verify.php` 382 PASS

## 边界

车机/家电为响应式 Web 与 10-foot UI 目标，不是真实车机 SDK/家电整机接入；后续可扩展语音/遥控焦点/设备能力适配。
