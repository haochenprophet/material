# 物料商城店铺功能 · 50 轮验收清单

> 版本：`3.72.0` · Release：`git-ai-test-v3.72.0` · 分支：`ai-test`
> 状态：第 48/50 轮最终验收；第 49–50 轮完成远端同步与目标关闭。

## 1. 目标对照

| 目标 | 交付 | 证据 |
|---|---|---|
| 调研抖音/闲鱼/淘宝/京东店铺 UI 与商务逻辑 | 四平台对标，50 条结论 | `docs/STORE-BENCHMARK-50.md` |
| 提炼优点并转译 B2B | 店铺门面/交易/信任/活动/协作/数据 | `docs/STORE-ENGINEERING-REPORT.md` |
| 商家/企业/卖家店铺管理 | `/seller/store`、`/merchant/store`、企业入口 | 页面 Smoke 200 |
| UI 开发 | 店铺资料/订单/履约/售后/库存/物料/导出/公告 | 店铺页面 7 条路由 200 |
| 代码开发 | `StoreManagementService`、路由、视图、测试 | 代码与测试文件 |
| 流程开发 | 订单→履约→售后→评价→活动→结算 | 服务方法与页面 |
| 数据库开发 | additive 迁移 141–146 | 迁移文件 + migration audit |
| 物料商城店铺完善 | 搜索/分类/排序/分页/关注/联系/服务政策 | `/shop/{slug}` |
| 测试 | 52 项店铺测试纳入 release-check | `store_management PASS 52` |
| 发布 | tag `ai-test-v3.72.0` | 远端 tag + health |

## 2. 能力验收

### 2.1 店铺门面

- [x] 店铺名称/标语/简介；
- [x] Logo/横幅；
- [x] 服务标签；
- [x] 发货/售后政策；
- [x] 响应时效/起订量/低库存阈值；
- [x] 服务时间/电话；
- [x] 休假模式与买家通知；
- [x] 公告发布/编辑/隐藏/显示；
- [x] 店铺精选；
- [x] 可信标签；
- [x] KYC 状态；
- [x] 结构化数据。

### 2.2 交易闭环

- [x] 店铺订单聚合；
- [x] 状态筛选；
- [x] 履约物流；
- [x] 售后聚合；
- [x] 评价分布；
- [x] 商家回复；
- [x] 收益摘要；
- [x] 待办中心。

### 2.3 商品与库存

- [x] 物料列表；
- [x] 单条暂停/恢复；
- [x] 批量暂停/恢复（事务）；
- [x] 固定价改价；
- [x] 阶梯价保护；
- [x] 库存行内维护；
- [x] 低库存/售罄；
- [x] 库存价值与 TOP 物料。

### 2.4 协作与权限

- [x] 店铺成员；
- [x] owner/manager/operator/viewer；
- [x] 添加成员；
- [x] 改角色；
- [x] 停用/启用；
- [x] 统一写操作门禁；
- [x] 只读成员不可写；
- [x] 多店切换与授权。

### 2.5 买家端

- [x] 店铺商城；
- [x] 店内搜索；
- [x] 分类筛选；
- [x] 价格/最新排序；
- [x] 分页；
- [x] 关注/取消关注；
- [x] 买家关注列表；
- [x] 站内联系；
- [x] 服务政策展示；
- [x] 评价分布/回复；
- [x] JSON-LD。

### 2.6 数据与 API

- [x] 经营报表 CSV；
- [x] 订单 CSV；
- [x] 库存 CSV；
- [x] 售后 CSV；
- [x] 评价 CSV；
- [x] 数据导出中心；
- [x] `GET /api/v1/store/overview`；
- [x] API 文档；
- [x] 评价/库存/TOP 物料/财务/KYC 字段。

## 3. 数据库验收

| 迁移 | 内容 | 类型 |
|---|---|---|
| 141 | setting/announcement/featured/staff | additive |
| 142 | promotion | additive |
| 143 | follow（软状态） | additive |
| 144 | vacation | additive |
| 145 | low stock threshold | additive |
| 146 | service hours/phone | additive |

无 DELETE / TRUNCATE / DROP；无删除业务数据。

## 4. 测试验收

```text
store_management： PASS 52 / FAIL 0
verify.php：       PASS 1,361 / FAIL 0 / WARN 0
release-check.php：release: READY
i18n_ui_residual： PASS 5 / FAIL 0
i18n_locale_coverage PASS 32 / FAIL 0
```

店铺测试已加入：

```text
bin/release-check.php
```

## 5. 发布验收

```text
VERSION  = 3.72.0
RELEASE  = git-ai-test-v3.72.0
tag      = ai-test-v3.72.0
tag 指向 = 5b7aa7e1
health   = 3.72.0 / git-ai-test-v3.72.0
```

发布后 Smoke：

```text
7 个店铺页面 200
5 个 CSV 200
API 200
买家店铺 200
商城目录 200
health 200
```

证据：

```text
docs/RELEASE-SMOKE-v3.72.0.md
```

## 6. 已知边界

- 统计数据为数据库快照，不是实时数仓；
- 趋势按订单创建日期聚合；
- 关注只展示店铺，无动态流；
- 活动未接入结算/价格引擎；
- CSV 单次 100/200 条；
- 外部 API 依赖登录会话，不提供公开 API Key；
- 买家端只展示 `listed` 物料。

## 7. 最终判定

```text
PASS（UI / 代码 / 流程 / 数据库 / 测试 / 发布）
```

50 轮目标的核心交付已完成；剩余第 49–50 轮为远端同步与目标关闭。
