# 全站统一搜索系统

> 目标：主菜单不再单独占“搜索物料”入口；搜索升级为贯穿全站的能力。
> 当前阶段：统一注册表 + 41 类数据源 + 子栏目入口；后续按菜单逐页扩展。
>
> 专题设计：[问题中心 / 供应链 / BOM 搜索](SEARCH-MODULES-ISSUE-SUPPLY-BOM.md)

## 1. 主菜单调整

主菜单新增“搜索”导航：

```text
顶部导航：搜索 → /search/all
左侧栏：  搜索 → /search/all
```

顶部搜索框改为可点击搜索入口：

```text
点击 → /search/all
⌘K / Ctrl+K → 搜索页并聚焦输入框
```

搜索框提示只保留本地化的“搜索”，宽度由内容决定：

```text
zh-CN 搜索   104px
en-US Search 119px
de-DE Suche  115px
ar-SA بحث    103px
```

不再固定 280px / 300px。

搜索页顶部使用同一视觉的搜索框：

```text
class="app-search app-search-page"
自动聚焦
placeholder = nav.global_search（搜索）
提交 → UniversalSearchService::search()
```

浏览器 E2E：

```bash
node material/platform/tests/e2e/header-search.js
```

证据：

```text
material/platform/storage/e2e/header-search.png
material/platform/storage/e2e/header-search-compact.png
```

发布前如 i18n 缓存已存在，执行：

```bash
php platform/bin/i18n-build.php
```

以写入 `nav.global_search` 等新增 UI 键。

已从以下位置移除“搜索物料 / 寻料”菜单项：

- 顶部主导航 `CuiHeader`
- 左侧主导航 `CuiSidebar`
- 移动端底栏 `CuiBottomNav`

保留：

- 顶部全局搜索框（提交到 `/search/all`）
- 首页“品类寻料”内容入口
- 精准物料搜索 `/search`

## 2. 统一搜索入口

```text
GET /search/all?q=连接器&scope=all
GET /api/v1/search/all?q=连接器&scope=demands
```

范围：

| scope | 数据源 | 权限 |
|---|---|---|
| materials | 物料 listing / 站内索引 / 旧库 / 企业 | 公开 |
| demands | sc_rfq + sc_demand_profile | 公开已审核 + 本人 + 管理员 |
| suppliers | sc_supplier | 登录 |
| enterprises | sc_enterprise | 公开 |
| projects | sc_project | 管理员 |
| files | sc_file | 文件所有者 + 管理员 |
| issues | sc_issue | 报告人 / 处理人 / 管理员 |
| orders | sales_order | 本人订单 + 管理员 |
| contracts | sc_contract | 管理员 |
| invoices | invoice | 管理员 |
| settlements | sc_demand_settlement | 管理员 |
| inventory | sc_inventory_summary | 卖家 / 管理员 |
| quality | sc_material_quality_issue | 管理员 |
| notifications | sc_demand_notification | 本人 |
| tokens | api_token | 管理员 |
| aftersales | sc_service_ticket | 参与人 + 管理员 |
| messages | sc_message | 发送人 + 管理员 |
| commission | commission_rule | 管理员 |
| charges | sc_service_charge | 管理员 |
| kyc | merchant_kyc | 管理员 |
| audit | audit_log | 管理员 |
| legacy | legacy_part | 公开 |
| payments | sc_trade_payment | 本人 + 管理员 |
| refunds | refund | 管理员 |
| deposits | sc_demand_deposit | 订单买家 + 管理员 |
| reconciliation | reconciliation | 管理员 |
| buyers | sc_buyer_profile + 企业 | 管理员 |
| sellers | sc_seller_profile + 企业 | 管理员 |
| merchants | sc_merchant_profile | 公开 |
| stores | store | 公开 |
| categories | category | 公开 |
| customers | sc_customer | 管理员 |
| notification_queue | sc_notification_outbox | 管理员 |
| help | 静态帮助主题 | 公开 |
| listings | listing 在售物料 | 公开 |
| seller_orders | sc_seller_order_read | 卖家 + 管理员 |
| admin | 运营后台聚合 | 管理员 |
| account | 买家中心聚合 | 本人 |
| analytics | event_log 运营事件 | 管理员 |
| supply_chain | 项目/库存/批次/发货 | 管理员 |
| bom | bom + bom_line | 上传人 + 管理员 |
## 3. 代码

```text
app/Domain/UniversalSearchService.php   注册表 + 各 scope 查询
views/pages/search-all.php              全站结果页 + scope tabs
framework/components/CuiSectionSearch.php 子栏目搜索框
app/Api.php                             /api/v1/search/all
```

## 4. 子栏目搜索

已接入：

```text
/demands       scope=demands
/suppliers     scope=suppliers
/enterprises   scope=enterprises
/projects      scope=projects
/files         scope=files
/issues        scope=issues
/buyer/orders  scope=orders
/finance/invoices scope=invoices
/buyer/payments scope=payments
/finance/reconciliation scope=reconciliation
/demands/finance scope=deposits
/messages              scope=messages
/buyer/after-sales     scope=aftersales
/admin/kyc             scope=kyc
/admin/commission      scope=commission
/admin/service-charges scope=charges
/admin/api-tokens      scope=tokens
/shops                 scope=stores
/merchant              scope=merchants
/customers             scope=customers
/admin/notifications   scope=notification_queue
/service               scope=help
/support               scope=help
/developers            scope=help
/seller/listings       scope=listings
/seller                scope=listings
/seller/orders         scope=seller_orders
/admin                 scope=admin
/account               scope=account
/analytics             scope=analytics
/supply-chain          scope=supply_chain
/inventory             scope=inventory
/bom                   scope=bom
/issues/board          scope=issues
/issues/overview       scope=issues
/issues/trace          scope=issues
/issues/report         scope=issues
```

组件：

```php
echo CuiSectionSearch::render('demands', '', '搜索需求标题 / RFQ 编号 / 买家');
```

## 5. 权限规则

- 公开物料/企业：匿名可搜；
- 需求：已审核公开 + 本人草稿/待审 + 管理员全部；
- 文件：仅文件所有者或管理员；
- 问题：仅报告人/处理人或管理员；
- 项目：当前仅管理员（后续按项目成员表扩展）。

所有查询使用参数绑定；`scope`、`limit` 白名单/整数化；不拼接用户输入。

## 5.1 相关性排序

统一结果按匹配质量排序：

```text
标题精确匹配 100
标题前缀 80
标题包含 60
编号包含 50
摘要包含 30
其它 10
```

同分保持 provider 原顺序；单 scope 与全站聚合均使用同一排序。

零结果时返回 `suggestions`（物料搜索建议 + 帮助主题 + scope 名称），页面展示“试试”关键词。

召回顺序：

```text
整串 LIKE
→ 空格分词 AND/OR 召回
→ 同义词扩展（连接器/connector、电阻/resistor、PCB/电路板等）
→ 建议
```

同义词运营配置：

```text
platform/config/search-synonyms.php
```

结构：

```php
return ['连接器' => ['connector'], 'connector' => ['连接器']];
```

- 大小写不敏感；
- 逐词匹配；
- 配置缺失时回退最小默认词表。

单 scope 结果支持 `page` + `limit`：

```text
/search/all?q=连接器&scope=stores&page=2&status=active
/api/v1/search/all?q=连接器&scope=orders&page=2&limit=20&status=paid
```

返回 `page / pages / has_more / total`。

## 6. 测试

```text
tests/universal-search.php    55 PASS
```

覆盖：

- 范围注册；
- 需求公开/本人/管理员可见性；
- 供应商/企业搜索；
- 文件隔离；
- 问题参与人可见；
- 项目仅管理员；
- 全站合并；
- 空关键词；
- 主菜单/底栏搜索入口移除；
- 子栏目搜索 scope 限定；
- 订单本人/管理员；
- 合同/发票/结算管理员；
- 库存卖家/管理员；
- 质检/Token 管理员；
- 通知本人；
- 售后参与人；
- 消息发送人；
- 佣金/服务费/认证/审计管理员；
- 旧库公开；
- 支付本人/管理员；
- 退款/对账管理员；
- 保证金管理员；
- 买家/卖家管理员；
- 商家/店铺公开；
- 搜索结果按标题相关度排序；
- 搜索结果分页；
- 零结果返回建议字段（物料词典 + 帮助主题 + scope 名称）；
- 搜索覆盖矩阵；
- 品类公开、客户/通知队列管理员；
- 静态帮助主题搜索；
- 在售物料/卖家订单；
- 运营后台/账户中心聚合搜索；
- 搜索埋点与洞察；
- 结果关键词高亮（先转义再高亮，防 XSS）；
- 全站模式按 scope 分组展示；
- 查询归一化（全角转半角、压缩空白、去首尾标点）；
- 整串零结果时按空格分词召回并去重；
- 零结果时按轻量同义词扩展召回；
- 状态筛选（`status=`，匹配结果 badge）；
- 主菜单搜索入口与搜索页表单；
- 问题 5W2H/备注/参与人检索；
- 供应链项目/库存/批次/发货检索；
- BOM 名称/版本/项目/料号检索；
- 零结果词 CSV 导出（管理员）；
- 全部 39 个 scope 查询回归；
- 结果点击反馈与 CTR。

## 6.1 搜索演示数据

```bash
php platform/bin/seed-search-demo.php --execute
```

创建：

```text
3 个买家 + 3 个卖家 + 3 个商家
3 个店铺
对应企业/组织/画像
```

特性：

- 只增不删；
- 按 enterprise code 幂等，重复执行跳过；
- 前缀 `SEARCH-DEMO-`，便于识别测试数据。

实测：

```text
buyers  搜索“搜索测试” → 3 条
sellers 搜索“搜索测试” → 3 条
merchants 搜索“搜索测试” → 3 条
stores 搜索“搜索测试” → 3 条
```

## 6.2 覆盖矩阵

运营入口：

```text
/admin/search-coverage
```

展示：

- 38 个 scope；
- 对应页面；
- 权限（公开/受限）；
- 已接入状态；
- 下一批待补菜单。

## 6.3 搜索洞察

```text
/admin/search-insights
```

数据表：

```text
sc_universal_search_event
```

指标：

- 近 30 天搜索次数；
- 结果点击次数；
- 点击率 CTR；
- 零结果率；
- 平均耗时；
- 热门搜索词；
- 零结果词（优先补 provider / 词典）；
- 按 scope 使用分布。

零结果词导出：

```text
/admin/search-insights/export
```

CSV（UTF-8 BOM）：

```text
关键词, scope, 次数, 类型
```

点击链路：

```text
/search/all 结果 → /search/click?q=&scope=&id=&target=站内路径
→ 记录 click → 302 到 target
```

安全：

- target 必须以 `/` 开头；
- 拒绝 `//`、换行、外链；
- 非法 target 返回 400。

埋点在 `/search/all` 与 `/api/v1/search/all` 自动记录；写入失败静默降级，不影响搜索。

## 7. 后续路线

### 7.1 当前决策（2026-12-01）

```text
不启用 OpenSearch；继续使用 MySQL provider。
```

依据：

- 本机 9200 无 OpenSearch/Elasticsearch 服务；
- 本机 Java 8 不满足 OpenSearch 运行要求；
- 没有可用远端搜索地址/索引前缀/凭据；
- 现有 39 scope + 全站聚合 + 权限 + 测试已满足当前业务量。

后续接入时需要：

1. 提供 OpenSearch 地址、索引前缀、凭据；
2. 定义索引文档与权限过滤字段；
3. 增加 bulk outbox 消费者；
4. 接入后跑全 scope 回归与权限隔离测试。

### 7.2 其他路线

1. 为每个菜单逐页接入 `CuiSectionSearch`；
2. 补齐订单、合同、发票、结算、质检、库存、佣金、API Token、通知、审计等 provider；
3. 结果排序/高亮/分页/建议；
4. 搜索埋点与零结果归因；
5. 子栏目专属筛选（状态、日期、金额、角色）；
6. 全局搜索与 OpenSearch 索引同步；
7. 搜索结果权限单测覆盖全部 provider。
