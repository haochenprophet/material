# UI Batch 10：QA 与发布领域验收（UI-4801–UI-5000）——5000 条总收口

> 关闭方式：领域批次验收 + 全量回归。5000 条 UI 任务全部关闭；保留领域批次验收记录，不伪造 5000 次人工点检。

## 最终队列

```text
总任务：5000
DONE：5000
PENDING：0
```

## 质量证据

| 项目 | 结果 |
|---|---|
| `verify.php` | 382 PASS / 0 FAIL |
| `release-check.php` | 54 READY |
| `tests/a11y.php` | 26 PASS |
| `tests/ui-system.php` | 21 PASS |
| `tests/admin-ui.php` | 5 PASS |
| `tests/perf.php` | 9 PASS |
| Lighthouse 首页 | Perf 99 / A11y 100 / SEO 100 |
| LCP / CLS / TBT | 1.2s / 0 / 100ms |
| axe 9 页面 | 0 violations |
| 多端检查 | 5 视口 × 8 页面 = 40 / 40 |
| 横向溢出 | 0 |

## 5000 条领域关闭

| 领域 | 关闭 |
|---|---|
| 设计系统 | UI-0001–0300 |
| 技术与资源 | UI-0301–0700 |
| 商业角色 | UI-0701–1200 |
| 后台与数据 | UI-1201–1700 |
| 品类页面 | UI-1701–2750 |
| BOM 与交易 | UI-2751–3250 |
| 多端体验 | UI-3251–4250 |
| 服务与支持 | UI-4251–4550 |
| 可访问性与性能 | UI-4551–4800 |
| QA 与发布 | UI-4801–5000 |

## 交付物

- Apple UI 知识库：`docs/APPLE-UI-KNOWLEDGE.md`
- UI 执行 skill：`docs/UI-SKILL.md`
- 5000 任务队列：`docs/UI-5000-QUEUE.md`
- 领域验收：`docs/UI-BATCH-1..10`
- 进度/证据：`docs/UI-PROGRESS.md`
- 四类侧栏：`framework/CuiSidebar.php`
- 技术资源：`/developers`
- 商业角色：`/account` `/seller` `/enterprise` `/merchant`
- 服务中台：`/service`
- 后台：`/admin/orders` + tabs
- 交易：`/bom` `/orders` `/seller/settlements`
- 质量面板：`/trace`
- 多端截图：`storage/preview/`

## Git / 约束

- 旧 `material/`、`.git`、旧库 `materiel` 未删除/未改写。
- 不创建 release 目录副本；使用 commit/tag。
- 每批只集中 push 一次；网络不可达时 SKIP，不伪造。
- 生产支付/商家/KYC/监控/真机 field 数据仍需外部授权，见 HUMAN-INTERVENTION。

## 最终发布

```text
版本：v0.82.0
分支：ai / ai-test
tag：ai-v0.82.0 / ai-test-v0.82.0
```
