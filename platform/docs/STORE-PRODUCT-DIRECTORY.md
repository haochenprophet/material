# 店铺与商品（M04 F06）

- 模块：M04 搜索与发现 · F06 店铺与商品
- 页面：`/shops`（四态 + 语义结构 + 390px 单列卡片）
- API：
  - `GET /api/v1/directory/shops`
  - `GET /api/v1/directory/shops/{slug}/products`
  - `GET /api/v1/directory/products`
  - `GET /api/v1/directory/products/{id}`
  - `POST /api/v1/directory/products`
- 实现：
  - DDL：`database/067_store_product_directory.sql`（仅 CREATE TABLE IF NOT EXISTS）
  - 仓储：`app/Repository/PdoStoreProductDirectoryRepository.php`
  - 领域服务：`app/Domain/StoreProductDirectoryService.php`
  - API 分发：`app/Data/StoreProductDirectoryApi.php`
  - 页面模型：`app/Data/StoreProductDirectoryPageData.php`

## 读模型

`sc_store_product_directory`：店铺 × 商品去规范化发现表，满足百万级商品检索：

| 字段 | 说明 |
|---|---|
| `store_id/store_slug/store_name` | 店铺维度（跨库只存 ID/展示快照） |
| `part_no/title/category/brand` | 商品维度 |
| `price/quantity/grade` | 价格、库存、质检等级 |
| `status` | `listed/delisted/draft` |
| 唯一键 | `(store_id, part_no)` → 幂等 upsert |

索引：`(status,id)` 游标、`(store_slug,status,id)` 店铺商品、`(category,status,id)` 类目、`(brand,status)` 品牌。

## 仓储契约

| 方法 | 说明 |
|---|---|
| `upsert/ingestBatch` | 按 `(store_id, part_no)` 幂等写入（批量 ≤500/批） |
| `listProducts(filters, cursor, limit)` | 商品 keyset 游标（id DESC） |
| `listStores(filters, cursor, limit)` | 店铺分组游标（store_id DESC） |
| `findProduct/findByPart` | 详情/命中查询，未命中返回 null |
| `count/facets/summary` | 统计 + 类目/品牌/店铺分面 |
| `setStatus` | 商品状态流转，无物理删除 |

非法状态/等级/游标/负价格/负库存抛 `InvalidArgumentException`。

## 领域服务契约

- `products/stores/storeProducts/product`：归一化 + 装饰（`price_text/stock_state/url`）。
- `safeProducts/safeStores/safeStoreProducts/safeProduct/safeUpsert`：结构化错误 `{code,message,status}`，固定文案，不泄漏 SQL。
- limit 默认 24、上限 100；关键词 ≤60；游标仅 base64url；状态枚举 `listed/delisted/draft/all`。

## API 契约

### GET /api/v1/directory/shops

参数：`cursor`、`limit`、`status`（默认 `listed`）。返回 `{items:[{store_id,store_slug,store_name,product_count,in_stock_count,min_price,min_price_text,url}],count,total,next_cursor,has_more}`。

### GET /api/v1/directory/shops/{slug}/products

等同商品列表 + `store_slug` 过滤。

### GET /api/v1/directory/products

参数：`q`、`category`、`brand`、`store_slug`、`status`、`cursor`、`limit`。返回 `items`（含 `price_text/stock_state/grade_label/url/store_url`）+ `facets`。

### GET /api/v1/directory/products/{id}

200 商品详情；404 `not_found`。

### POST /api/v1/directory/products

Body：`store_id`、`store_slug`、`store_name`、`part_no`、`title`、`category`、`brand`、`price`、`quantity`、`grade`、`status`。
新建返回 201 `{id,created:true}`；相同 `(store_id,part_no)` 返回 200 `{id,created:false}`。

### 错误码

| HTTP | code | 场景 |
|---:|---|---|
| 401/403/429 | `AUTH_ERROR` | 鉴权/scope/限流（同全局 API） |
| 422 | `invalid_request` | 参数非法 |
| 404 | `not_found` | 商品不存在 |
| 503 | `directory_unavailable` | 读模型暂不可用（固定文案） |
| 405 | `method_not_allowed` | 方法不允许 |
| 404 | `route_not_found` | 未知路由 |

## 页面与状态（`/shops`）

- 优先读新发现读模型；若数据库尚未应用 067 迁移，页面自动回退既有 `PdoStoreRepository`，并提示“读模型未迁移”。
- 四态：ready/loading/empty/error；骨架 + `aria-busy`；结果区预留 320px 高度。
- 语义：`section[aria-labelledby]` + `h2` + 店铺卡片 `article/h3` + 明确链接。
- 390px 单列卡片，点击区 ≥44px。

## 测试

`php platform/tests/batch16-store-products.php`
