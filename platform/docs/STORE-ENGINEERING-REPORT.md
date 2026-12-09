# 物料商城店铺功能 · 50 轮工程报告

> 状态：第 43/50 轮完成；第 44–50 轮进入发布与验收。
> 范围：`material/platform` 的店铺管理、买家店铺商城、店铺数据与测试。
> 基线：branch `ai-test`，版本 `3.71.1`，release `git-ai-test-v3.71.1`。

## 1. 目标

把抖音小店、闲鱼、淘宝千牛、京东商城的店铺 UI 与商务逻辑，转译为物料商城的 B2B 店铺能力：

```text
店铺门面
  + 商品/库存/价格
  + 订单/履约/售后
  + 评价/关注/信任
  + 活动/营销
  + 成员/权限
  + 数据/API/导出
  + 测试/发布门禁
```

不照搬消费电商的秒杀、直播、达人逻辑；优先服务：

```text
找料、比价、BOM、交期、质检、追溯、对账
```

## 2. 四平台对标结论

| 平台 | 主要优点 | material 转译 |
|---|---|---|
| 抖音小店 | 场景化工作台、商品/订单/售后/店铺管理、数据罗盘 | 店铺运营中心、经营 KPI、待办中心、趋势 |
| 闲鱼 | 发布简单、个人信用、沟通议价 | 评价/关注/信用、站内联系、简化店铺入口 |
| 淘宝/千牛 | 店铺装修、评价 DSR、活动、客服、多店 | 店铺资料/横幅/公告/精选、评价回复、活动、多店、成员 |
| 京东/京麦 | 工作台待办、商品/订单/营销/商智、服务插件 | 店铺待办、履约、收益、KYC、只读 API、CSV 导出 |

50 条对标明细：

```text
docs/STORE-BENCHMARK-50.md
```

## 3. 已落地能力

### 3.1 店铺门面

- `/seller/store` 店铺资料；
- `/merchant/store` 同源入口；
- 店铺名称、标语、简介、Logo、横幅；
- 服务标签、发货政策、售后政策；
- 响应时效、最小起订量、低库存阈值；
- 服务时间、服务电话；
- 休假模式与休假通知；
- 店铺公告；
- 店铺精选；
- 可信标签（认证/信用/响应/评分）；
- KYC 状态；
- 店铺结构化数据（JSON-LD）。

### 3.2 买家店铺商城

- `/shop/{slug}`；
- 店铺横幅、Logo、标语、服务标签、公告、活动；
- 评价分布与商家回复；
- 关注/取消关注；
- 站内联系；
- 店内物料搜索；
- 分类筛选；
- 价格/最新排序；
- 24 件/页分页；
- 商品卡进入物料详情。

### 3.3 商品、库存、价格

- `/seller/store/listings` 物料管理；
- 单条暂停/恢复；
- 批量暂停/恢复（1–100 个，事务）；
- 固定价改价；
- 阶梯价保护（不允许在店铺页改）；
- `/seller/store/inventory` 库存；
- 低库存/售罄；
- 行内库存保存；
- 库存 CSV。

### 3.4 订单、履约、售后

- `/seller/store/orders` 订单聚合；
- 状态筛选；
- 订单 CSV；
- `/seller/store/fulfillment` 物流单；
- 在途/签收；
- `/seller/store/after-sales` 售后工单；
- 售后 CSV；
- 售后状态机复用 M05。

### 3.5 评价与信任

- `/seller/store` 买家评价；
- 商家回复；
- 评价归属校验；
- 评价分布；
- 公开评价回复；
- 商城目录可信标签。

### 3.6 活动与营销

- `/seller/store` 采购活动；
- 样品支持/批量优惠/快速报价/发货保障；
- 发布/暂停/恢复；
- 买家端展示；
- 生效活动进入公开店铺/API。

### 3.7 成员与权限

- 店铺成员；
- 角色：owner / manager / operator / viewer；
- 添加、改角色、停用/启用；
- 店铺级上下文；
- 统一写操作门禁；
- 只读成员无法修改店铺。

### 3.8 多店

- `MerchantContext::stores()`；
- 授权店铺列表；
- `active_store_id` 会话切换；
- 切换目标必须授权；
- 所有店铺数据按上下文隔离。

### 3.9 数据与 API

- `/seller/store/report.csv` 经营报表；
- `/seller/store/orders.csv` 订单；
- `/seller/store/inventory.csv` 库存；
- `/seller/store/after-sales.csv` 售后；
- `/seller/store/reviews.csv` 评价；
- `/seller/store/exports` 导出中心；
- `GET /api/v1/store/overview` 店铺概况 API；
- API 文档：`docs/STORE-OVERVIEW-API.md`。

## 4. 数据库

新增 additive 迁移：

| 文件 | 内容 |
|---|---|
| `141_store_operations.sql` | setting / announcement / featured / staff |
| `142_store_promotion.sql` | 采购活动 |
| `143_store_follow.sql` | 店铺关注（软状态） |
| `144_store_vacation.sql` | 休假模式 |
| `145_store_inventory_threshold.sql` | 低库存阈值 |
| `146_store_service_contact.sql` | 服务时间/电话 |

约束：

- 全部 additive；
- 无 DELETE / TRUNCATE / DROP；
- 关注使用 `active/removed` 软状态；
- 公告/活动/物料暂停均保留历史；
- 不删除业务数据。

## 5. 关键路由

| 路由 | 说明 |
|---|---|
| `/seller/store` | 店铺运营中心 |
| `/seller/store/orders` | 店铺订单 |
| `/seller/store/fulfillment` | 店铺履约 |
| `/seller/store/after-sales` | 店铺售后 |
| `/seller/store/inventory` | 店铺库存 |
| `/seller/store/listings` | 店铺物料 |
| `/seller/store/exports` | 数据导出 |
| `/seller/store/announcement/edit` | 公告编辑 |
| `/shop/{slug}` | 买家店铺商城 |
| `/buyer/stores` | 关注店铺 |
| `/api/v1/store/overview` | 店铺概况 API |

## 6. 安全边界

- 全部写路由 CSRF；
- 店铺归属校验；
- 角色写权限；
- 只读成员不能写；
- 多店切换必须授权；
- 评价回复只能本店；
- API 只读、当前店铺；
- 不返回买家姓名/电话/地址；
- 所有店铺查询按 store/org 限定。

## 7. 测试与门禁

`tests/store-management.php` 已纳入 `bin/release-check.php`。

当前：

```text
store_management： PASS 52 / FAIL 0
verify.php：       PASS 1,361 / FAIL 0 / WARN 0
release-check.php：release: READY
i18n_ui_residual： PASS 5 / FAIL 0
i18n_locale_coverage PASS 32 / FAIL 0
```

覆盖：

- 路由/页面/服务/迁移；
- 公告/活动/精选；
- 库存/价格/批量；
- 订单/售后/履约；
- 成员/权限/多店；
- 关注/评价/标签；
- 导出/API；
- additive 约束。

## 8. 已知边界

- 店铺统计基于当前数据库快照，不是实时数仓；
- 趋势仅按订单创建日期聚合；
- 关注列表只展示店铺，不做关注动态流；
- 活动不自动参与结算，需后续接价格/订单引擎；
- CSV 单次最多 100/200 条；
- 公开店铺只展示已上架物料；
- 外部 API 依赖登录会话，不提供公开 API Key。

## 9. 发布计划

```text
第 44 轮：工程报告/文档定稿
第 45 轮：版本号与发布文档
第 46 轮：发布检查与 tag
第 47 轮：推送与远端验证
第 48 轮：发布后 smoke
第 49 轮：50 轮验收清单
第 50 轮：目标完成
```

## 10. 结论

物料商城的店铺能力已经从“单一卖家工作台”升级为：

```text
店铺门面 + 商品/库存/价格 + 订单/履约/售后
+ 评价/关注/信任 + 活动 + 成员/权限
+ 多店 + 数据/API/导出 + 发布门禁
```

已经是可运营、可协作、可导出、可验证的 B2B 店铺管理闭环。
