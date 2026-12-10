# 格物致知平台 v3.75.0（MaterialGrid Platform）

`material/platform/` 是物料商城与供应链的 PHP 模块化单体应用，覆盖：
物料目录、BOM、需求/报价、交易、履约、售后、结算、研发/NPI、店铺管理、企业采购、多语言与发布门禁。

- 当前版本：`3.75.0`
- Release：`git-ai-test-v3.75.0`
- 分支：`ai-test`
- 运行时：PHP 8.4 / MySQL 8.0 / PDO，无 Composer 依赖
- 旧 `material/class`、`material/material`、旧页面与 `.git` 未删除

## 快速启动

```powershell
php -d upload_max_filesize=50M -d post_max_size=60M -d max_file_uploads=20 `
  -S 127.0.0.1:8091 -t material\platform\public material\platform\public\router.php
```

打开 `http://127.0.0.1:8091/`。

数据库连接通过环境变量配置（`DB_HOST` / `DB_PORT` / `DB_NAME` / `DB_USER` / `DB_PASS`）。
未配置数据库时，部分页面进入演示/空态，不写入数据库。

## 演示账号

密码统一 `demo123`：

| 账号 | 角色 |
|---|---|
| `buyer@demo` | 买家 |
| `seller@demo` | 卖家 |
| `qc@demo` | 质检 |
| `finance@demo` | 财务 |
| `rd@demo` | 研发 |
| `npi@demo` | NPI 管理 |
| `dbadmin@demo` | 数据库管理员（等价 admin） |
| `admin@demo` | 管理员 |

未登录访问订单/卖家/质检/后台会 302 到登录；无权限返回 403。权限矩阵见 [`docs/RBAC.md`](docs/RBAC.md)。

## 页面

| 路由 | 页面 |
|---|---|
| `/` | 首页 |
| `/search?q=` | 搜索 |
| `/p/p1` | 物料详情 |
| `/bom` | BOM 配单 |
| `/bom/B-1` | 报价 |
| `/orders/SO-20261124-0081` | 订单 |
| `/seller` / `/seller/listings/new` | 卖家工作台 / 提报 |
| `/seller/store` | 店铺管理 |
| `/seller/store/orders` | 店铺订单 |
| `/seller/store/fulfillment` | 店铺履约 |
| `/seller/store/after-sales` | 店铺售后 |
| `/seller/store/inventory` | 店铺库存 |
| `/seller/store/listings` | 店铺物料 |
| `/seller/store/exports` | 数据导出 |
| `/shop/{slug}` | 买家店铺商城 |
| `/shops` | 物料商城目录 |
| `/buyer/stores` | 买家关注店铺 |
| `/merchant/store` | 商家店铺管理入口 |
| `/qc/QC-20261124-018` | 质检 |
| `/ops/pick/P-1024` | PDA 拣货 |
| `/admin/orders` | 运营后台 |
| `/seller/settlements` | 结算/发票 |
| `/ui` | UI 组件库 |
| `/trace` | 版本/回溯 |
| `/login` | 登录/CSRF |
| `/health` | JSON 健康检查 |
| `/api/v1/store/overview` | 店铺概况 API |

API 说明见 [`docs/API.md`](docs/API.md)；店铺 API 见 [`docs/STORE-OVERVIEW-API.md`](docs/STORE-OVERVIEW-API.md)。

## 店铺能力

- 店铺资料、公告、精选、可信标签、KYC；
- 店铺订单、履约、售后、评价回复；
- 库存维护、固定价改价、批量上下架；
- 采购活动、关注、成员/角色、多店切换；
- 买家店铺搜索、分类、排序、分页、服务政策；
- 经营报表、订单/库存/售后/评价 CSV；
- 店铺概况只读 API。

工程报告：

- [`docs/STORE-ENGINEERING-REPORT.md`](docs/STORE-ENGINEERING-REPORT.md)
- [`docs/STORE-BENCHMARK-50.md`](docs/STORE-BENCHMARK-50.md)
- [`docs/STORE-50-ROUND-ACCEPTANCE.md`](docs/STORE-50-ROUND-ACCEPTANCE.md)

### 统一事件时间线

- [`docs/TIMELINE-APPLICATION-MATRIX.md`](docs/TIMELINE-APPLICATION-MATRIX.md)
- [`docs/TIMELINE-DESIGN.md`](docs/TIMELINE-DESIGN.md)
- [`docs/TIMELINE-API.md`](docs/TIMELINE-API.md)
- [`docs/TIMELINE-FINAL-ACCEPTANCE.md`](docs/TIMELINE-FINAL-ACCEPTANCE.md)

### 富文本资源编辑器

- [`docs/ISSUE-MEDIA-DESIGN.md`](docs/ISSUE-MEDIA-DESIGN.md)
- [`docs/RICH-INPUT-INVENTORY.md`](docs/RICH-INPUT-INVENTORY.md)
- [`docs/RICH-RESOURCE-AUTH.md`](docs/RICH-RESOURCE-AUTH.md)
- [`docs/RICH-EDITOR-FINAL-ACCEPTANCE.md`](docs/RICH-EDITOR-FINAL-ACCEPTANCE.md)
- [`docs/RELEASE-NOTES-v3.80.0.md`](docs/RELEASE-NOTES-v3.80.0.md)\n- [`docs/RELEASE-NOTES-v3.79.0.md`](docs/RELEASE-NOTES-v3.79.0.md)\n- [`docs/RELEASE-NOTES-v3.78.0.md`](docs/RELEASE-NOTES-v3.78.0.md)\n- [`docs/RELEASE-NOTES-v3.77.0.md`](docs/RELEASE-NOTES-v3.77.0.md)\n- [`docs/RELEASE-NOTES-v3.76.0.md`](docs/RELEASE-NOTES-v3.76.0.md)\n- [`docs/RELEASE-NOTES-v3.75.0.md`](docs/RELEASE-NOTES-v3.75.0.md)

## 代码结构

```text
platform/
  public/        入口、CSS、JS
  app/           bootstrap / Router / Domain / Repository / Data
  framework/     Cui UI 类 + components
  views/pages/   页面
  database/      additive SQL 迁移
  i18n/          13 语言 UI/短语
  bin/           verify / snapshot / release-check / 审计工具
  tests/         smoke / domain / 发布门禁测试
  docs/          架构、发布、店铺、回滚、追踪
  storage/       运行时/生成物（gitignored）
```

## 验证 / 发布

```powershell
# 1. 全量自检
php material\platform\bin\verify.php

# 2. 发布检查（含店铺测试）
php material\platform\bin\release-check.php

# 3. 生成 manifest
php material\platform\bin\snapshot.php

# 4. Git tag 发布
php material\platform\bin\git-release.php

# 5. 启动
php -S 127.0.0.1:8091 -t material\platform\public material\platform\public\router.php
```

发布流程、回滚与证据：

- [`docs/RELEASE-SMOKE-v3.80.0.md`](docs/RELEASE-SMOKE-v3.80.0.md)\n- [`docs/RELEASE-SMOKE-v3.79.0.md`](docs/RELEASE-SMOKE-v3.79.0.md)\n- [`docs/RELEASE-SMOKE-v3.78.0.md`](docs/RELEASE-SMOKE-v3.78.0.md)\n- [`docs/RELEASE-SMOKE-v3.77.0.md`](docs/RELEASE-SMOKE-v3.77.0.md)\n- [`docs/RELEASE-SMOKE-v3.76.0.md`](docs/RELEASE-SMOKE-v3.76.0.md)\n- [`docs/RELEASE-SMOKE-v3.75.0.md`](docs/RELEASE-SMOKE-v3.75.0.md)
- [`docs/RELEASE-SMOKE-v3.74.0.md`](docs/RELEASE-SMOKE-v3.74.0.md)
- [`docs/RELEASE-SMOKE-v3.73.0.md`](docs/RELEASE-SMOKE-v3.73.0.md)
- [`docs/RELEASE-SMOKE-v3.72.0.md`](docs/RELEASE-SMOKE-v3.72.0.md)
- [`docs/STORE-50-FINAL-VERIFICATION.md`](docs/STORE-50-FINAL-VERIFICATION.md)
- [`docs/ROLLBACK.md`](docs/ROLLBACK.md)

## 当前边界（不要误读）

- 数据库删除一律需人工确认；禁止用脚本绕过；
- 店铺活动目前只展示，不自动接入结算/价格引擎；
- 店铺统计是数据库快照，不是实时数仓；
- CSV 单次导出上限 100/200 条；
- 店铺 API 为只读且依赖登录会话；
- `DemoData` 仅用于未接库/演示；真实数据走 Repository；
- 新平台需要独立 vhost 指向 `platform/public`，不要覆盖旧系统。

## 追溯

- 环境与 Git 基线：`docs/BASELINE.md`
- 需求→代码→验证：`docs/TRACEABILITY.md`
- 变更记录：`docs/DEVLOG.md`
- 类/路由地图：`docs/CODE-MAP.md`
- 回滚：`docs/ROLLBACK.md`
- 变更协议：`docs/CHANGE-PROTOCOL.md`
- 数据库删除策略：`docs/DATABASE-DELETE-POLICY.md`
