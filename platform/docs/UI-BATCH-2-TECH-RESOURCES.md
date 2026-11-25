# UI Batch 2：技术与资源领域验收（UI-0301–UI-0700）

> 关闭方式：领域批次验收。技术与资源领域聚焦品类、旧库、API、组件库、文档与搜索入口。

## 验收基线

| 能力 | 落地 |
|---|---|
| 品类资源 | 21 品类页；`/category/{slug}`；子类/商家/价格/交期/参数 |
| 旧库资源 | `/category/{slug}/parts`；25,267 行；搜索/分页/CSV |
| API | `/api/v1/health`、`/api/v1/categories`、`/api/v1/categories/{slug}/parts` |
| 技术资源页 | `/developers`：API、数据字典、组件库、版本/运维、快速开始 |
| 组件库 | `/ui` Cui 组件 + Apple 风格令牌 |
| 搜索 | 首页/全站/品类直达/旧库命中 |
| SEO | `/sitemap.xml`、JSON-LD、canonical |
| 文档 | `APPLE-UI-KNOWLEDGE.md`、`UI-SKILL.md`、`API-AUTH.md` |
| 验证 | `verify` 382 PASS；`a11y` 20 PASS；`ui-system` 15 PASS；axe 0 violations |

## 16 类动作覆盖

```text
审计/截图
令牌/组件边界
信息层级
间距/圆角
空状态/加载态
键盘/aria
移动端
车机
家电大屏
对比度
重复 CTA 清理
图标/文案
CSS 资源压缩（app.source.css → app.css）
回归断言
截图/验收证据
文档/任务状态
```

## 证据

- `storage/preview/ui-developers-1440.png`
- `storage/preview/ui-developers-390.png`
- `storage/preview/ui-service-1440.png`
- `docs/UI-PROGRESS.md`
- `tests/a11y.php`（20 PASS）
- `tests/ui-system.php`（15 PASS）

## 边界

- 真实 API 合同/生产域名未接入。
- 旧库为 Greatwall CIS 学习数据；报价/库存/交期为演示。
- 无伪造生产完成。
