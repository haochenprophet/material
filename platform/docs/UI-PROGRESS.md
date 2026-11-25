# UI 进度与验收证据

## 设计系统领域验收（UI-0001–UI-0300）

- 关闭方式：领域批次验收（300 项）
- 证据：[UI-BATCH-1-DESIGN-SYSTEM.md](<UI-BATCH-1-DESIGN-SYSTEM.md>)
- 下一步：UI-0301 技术与资源领域

## Batch 1（UI-0005–UI-0009）

| 任务 | 验收 |
|---|---|
| UI-0005 空状态/加载态 | 搜索页区分在售/旧库；`form.filter-bar` 与 `form.drop-form` 提交 loading；skeleton 工具类 |
| UI-0006 键盘焦点/aria | 全局 `:focus-visible`、`aria-current`、`aria-busy`、skip-link |
| UI-0007 移动端 | 390×844：`scrollWidth=390`，搜索条重排 |
| UI-0008 车机横屏 | 1280×480：侧栏抽屉化、全宽内容、菜单入口 |
| UI-0009 家电大屏 | 1920×1080：`scrollWidth=1905`，10-foot 字号/宽度 |

截图：

- `storage/preview/ui-home-390.png`
- `storage/preview/ui-bom-390.png`
- `storage/preview/ui-car-1280x480.png`
- `storage/preview/ui-tv-1920.png`

## Batch 2（UI-0010–UI-0015）

| 任务 | 验收 |
|---|---|
| UI-0010 对比度 | axe-core color-contrast：`/`、`/bom`、`/search` 全部 0 violations |
| UI-0011 重复 CTA | 首页移除重复“找料”标题区；BOM 动作保持单一入口 |
| UI-0012 图标/文案 | 旧库 fallback 增加 file 图标；侧栏四组文案统一 |
| UI-0013 CSS 预算 | 删除未使用 `.bom-cta/.bom-card`；CSS ≤60KB |
| UI-0014 回归断言 | `tests/ui-system.php` 11 PASS，加入 release-check |
| UI-0015 证据记录 | 本文件 + 截图 + axe 日志 |

## Batch 3（UI-0016–UI-0020）

| 任务 | 验收 |
|---|---|
| UI-0016 文档/状态 | 本文件更新；队列标记工具 `bin/ui-queue-mark.php` |
| UI-0017 审计/截图 | 1440、390、1280×480、1920 截图；无横向溢出 |
| UI-0018 令牌/组件 | Apple 令牌、四组侧栏、BOM 动作系统 |
| UI-0019 信息层级 | 删除首页重复标题；四类侧栏可折叠 |
| UI-0020 间距/圆角 | 18px 卡片、10px 控件、8px 网格；CSS ≤60KB |

## Batch 4（UI-0021–UI-0030）

| 任务 | 验收 |
|---|---|
| UI-0021–0024 | 空状态/加载态、移动端、车机、家电大屏复验 |
| UI-0025–0030 | 大屏可读性、对比度、CTA、图标、CSS 预算、回归 |
| 商业角色入口 | 首页新增买家/卖家/企业/商家四卡，统一交易系统 |
| 对比度 | axe：首页/BOM/搜索 0 violations |

## Batch 15（UI-4801–UI-5000 QA 与发布）

| 项目 | 结果 |
|---|---|
| 队列 | 5000 / 5000 DONE / 0 PENDING |
| verify / release | 382 PASS / 54 READY |
| a11y / ui / admin | 26 / 21 / 5 PASS |
| Lighthouse | 99 / 100 / 100 |
| axe | 9 页 0 violations |
| 多端 | 40 / 40 |
| 证据 | `UI-BATCH-10-QA-RELEASE.md` |

## Batch 14（UI-4551–UI-4800 可访问性与性能领域）

| 指标 | 结果 |
|---|---|
| Lighthouse Performance | 99 |
| Accessibility | 100 |
| SEO | 100 |
| LCP / CLS / TBT | 1.2s / 0 / 100ms |
| axe 8 页面 | 0 violations |
| 证据 | `UI-BATCH-9-A11Y-PERF.md`、`lh-home.json` |

## Batch 13（UI-4251–UI-4550 服务与支持领域）

| 任务 | 验收 |
|---|---|
| 服务页 | 四角色服务/SLA/流程/FAQ/承诺 |
| 服务矩阵 | 角色·问题·入口·时效 |
| 升级路径 | 一线 → 品类工程师 → 商务履约 |
| 证据 | `UI-BATCH-8-SERVICE.md`、`ui-service-matrix-1440.png` |

## Batch 12（UI-3251–UI-4250 多端体验领域）

| 视口 | 结果 |
|---|---|
| 1440 / 1024 / 390 / 1280×480 / 1920 | 8 页 × 5 视口 = 40 检查 |
| 横向溢出 | 0 |
| 平板 | 981–1200 断点：品类 5 列，角色/服务 2 列 |
| 证据 | `UI-BATCH-7-MULTI-DEVICE.md`、`ui-device-audit.json` |

## Batch 11（UI-2751–UI-3250 BOM 与交易领域）

| 任务 | 验收 |
|---|---|
| BOM | 上传/解析/匹配/报价/空状态 |
| 报价 | 明细、费用、合计、下单 |
| 订单 | 商品、时间线、应付、收货 |
| 订单进度 | 已下单/已支付/已发货/已收货四步 |
| 结算 | T+7、佣金/服务费、差异 |
| 证据 | `UI-BATCH-6-BOM-TRADE.md`；bom11/trade17/finance21 |

## Batch 10（UI-1701–UI-2750 品类页面领域）

| 任务 | 验收 |
|---|---|
| 24 品类页 | 全部 200；hero/筛选/报价/侧栏/分页 |
| 品类测试 | 22 PASS；a11y 24 PASS |
| 响应式 | 1440 两列、390 单列；无横向溢出 |
| 证据 | `UI-BATCH-5-CATEGORY-PAGES.md` + 品类截图 |

## Batch 9（UI-1201–UI-1700 后台与数据领域）

| 任务 | 验收 |
|---|---|
| 后台 tabs | 订单/审核/信用/KYC/支付/佣金/品类/运维 |
| 订单/异常 | KPI + 订单表 + 异常提示 |
| 权限 | 仅 admin.view 可访问；admin-ui 5 PASS |
| 证据 | `UI-BATCH-4-BACKEND-DATA.md` |

## Batch 8（UI-0701–UI-1200 商业角色领域）

| 任务 | 验收 |
|---|---|
| 买家 | `/account` 买家中心 |
| 卖家 | `/seller` 工作台/KYC/结算 |
| 企业 | `/enterprise` 采购、合同、对账 |
| 商家 | `/merchant` 入驻、权益、商城 |
| 证据 | `UI-BATCH-3-COMMERCIAL-ROLES.md`、4 张角色截图 |

## Batch 7（UI-0301–UI-0700 技术与资源领域）

| 任务 | 验收 |
|---|---|
| 技术资源页 | `/developers`：API/数据字典/组件/运维/快速开始 |
| 旧库/API | 21 品类、25,267 料号、CSV、v1 API |
| 性能 | app.source.css → app.css（≤64KB）；axe 0 violations |
| 证据 | `UI-BATCH-2-TECH-RESOURCES.md`、`ui-developers-1440/390.png` |

## Batch 6（UI-0032）

| 任务 | 验收 |
|---|---|
| UI-0032 文档/状态 | 新增 `/account` 买家中心；服务页/买家中心入口打通 |
| 买家中心 | BOM/订单/选型/人工支持四卡 + 最近订单；1440/390 截图 |
| 对比度 | axe `/account` 0 violations；`a11y` 18 PASS |

截图：

- `storage/preview/ui-account-1440.png`
- `storage/preview/ui-account-390.png`

## Batch 5（UI-0031）

| 任务 | 验收 |
|---|---|
| UI-0031 证据记录 | 新增 `/service` 服务页：买家/卖家/企业/商家服务、流程、FAQ、承诺 |
| 服务页 | 1440/390 截图；`tests/a11y.php` 16 PASS；axe 0 violations |

截图：

- `storage/preview/ui-service-1440.png`
- `storage/preview/ui-service-390.png`

截图：

- `storage/preview/ui-role-portals-1440.png`

截图：

- `storage/preview/ui-final-home-1440.png`
- `storage/preview/ui-final-bom-1440.png`
- `storage/preview/ui-sidebar-collapsible-1440.png`
- `storage/preview/apple-sidebar2-1440.png`
- `storage/preview/ui-home-390.png`
- `storage/preview/ui-car-1280x480.png`
- `storage/preview/ui-tv-1920.png`

## 自动化验证

```text
tests/ui-system.php       40 PASS
tests/a11y.php            66 PASS
tests/perf.php             9 PASS
tests/category-pages.php  22 PASS
tests/regression.php      31 PASS / 1 SKIP
verify.php               574 PASS
release-check.php         59 READY
```

## 队列

```text
总任务：5000
DONE：300
PENDING：4700
下一项：UI-0301
```
