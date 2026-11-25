# UI Batch 9：可访问性与性能领域验收（UI-4551–UI-4800）

> 关闭方式：领域批次验收。以 Lighthouse、axe、a11y/perf 回归与 CSS 预算共同验收。

## Lighthouse（首页，移动端模拟）

```text
Performance: 99
Accessibility: 100
SEO: 100
LCP: 1.2s
CLS: 0
TBT: 100ms
```

JSON 证据：`storage/logs/lh-home.json`

## axe-core

```text
/                0 violations
/bom             0 violations
/search          0 violations
/service         0 violations
/account         0 violations
/developers      0 violations
/enterprise      0 violations
/merchant        0 violations
```

## 基础能力

- `<html lang="zh-CN">`、viewport、theme-color
- skip-link、focus-visible、aria-current、aria-busy
- 单一 h1；按钮 type；图片 alt；无正 tabindex
- `prefers-reduced-motion` 降低动效
- 表格 `scope="col"` / data-label
- 移动端 390、车机 1280×480、TV 1920 无横向溢出
- CSS 发布版 <64KB；`app.source.css` 可读源

## 证据

- `storage/logs/lh-home.json`
- `storage/logs/axe-ui.json`
- `storage/logs/ui-device-audit.json`
- `tests/a11y.php` 24 PASS
- `tests/perf.php` 9 PASS
- `tests/ui-system.php` 19 PASS
- `verify.php` 382 PASS

## 边界

Lighthouse 为本地模拟环境，非真实 field 数据；真实 CrUX/真机 Vitals 仍需上线后采样。
