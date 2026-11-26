# DB Agent · 查询面与索引/唯一键优化方案（P0/P1）

- 代理：db-query-agent
- 日期：2026-11-26
- 范围：查询面 `list / search / report / export / aggregate / async`，以及索引、唯一键、分页键集、缓存
- 数据库：`mats_platform_next2`（MySQL 8.0.28，本机 127.0.0.1:3306，账号 `patent` 只读使用）
- 约束：**本文件只是方案与验收设计，未执行任何 DDL/DML；未向数据库写入、未删除任何索引或数据、未修改业务代码**（仅本机只读 SELECT 取证）
- 关联台账：`mats_platform_next2.sc_db_optimization_task`（50,000 行；`done=38,899`、`issue=11,101`）

---

## 0. 结论摘要（先看这里）

1. 台账 11,101 条 issue 是 `17 个 surface × 653 个去重后的表级问题`。本代理负责的 6 个查询面共 `6 × 653 = 3,918` 条 issue 行，去重后仍是 **653 个表级问题**；其中与索引直接相关的 `unique_keys` 是 **48 个表**（见 §5）。
2. 当前库共 **156 张基表 + 5 视图、569 个索引名 / 873 个索引列**。查询面最大的真实热点不是缺索引，而是**已有索引没被用上**：
   - `listing`/`material` 已有 `FULLTEXT ... WITH PARSER ngram`，但代码里**没有任何 `MATCH ... AGAINST`**（全站搜“电容/连接器”仍走 `LIKE '%…%'`）。
   - `legacy_part`（24,774 行，全库唯一大表）的搜索/导出/分页都是全表或全索引扫描。
   - 列表页大量 `LIMIT ... OFFSET`（深分页）＋ `Using filesort`。
   - `sc_file` 的 OR 权限条件、`sc_search_index` 的 LIKE、`sc_material` 的 `status + ORDER BY part_no` 都退化为全表扫描。
3. 建议只做**新增索引 + 查询改写 + 缓存 + keyset 分页**，不删任何旧索引（新增索引与旧索引前缀重复时，旧索引保留，写放大与冗余边界见 §10 第 3 条）。
4. 最高价值 5 项：**FULLTEXT 搜索落地（已有索引零 DDL 复用）→ legacy_part 搜索/导出的 ngram 索引 → 卖家提报列表 keyset + 3 个索引 → 品类页 5 次查询合并 + 30s 缓存 → Outbox claim 改写（0 DDL，消除主键倒序全扫）**。
5. 唯一键 48 个表里：**9 个是“复合主键已唯一”的误报**，只有 6 个值得加唯一键（当前重复数均为 0，可安全在线添加），其余属于日志/追加表，接受现状。

---

## 1. 台账口径与已有工作衔接

### 1.1 台账统计（只读查询所得）

| 指标 | 数值 |
|---|---:|
| 总任务 | 50,000 行 |
| `status=done` | 38,899 |
| `status=issue` | **11,101** |
| issue 去重（table_name + capability） | **653** |
| 查询面 issue 行（list/search/report/export/aggregate/async） | **3,918**（653×6） |
| `capability=unique_keys` 的 issue 表 | **48** |

issue 的 capability 分布（去重表数）：`check_constraints 138`、`tenant_scope 122`、`timestamps 103`、`cascade 68`、`foreign_keys 61`、`soft_delete 55`、`unique_keys 48`、`audit 44`、`auto_increment 8`、`comments 5`、`charset 1`。

> 说明：`timestamps/tenant_scope/soft_delete` 等表级问题会直接决定“能不能做时间/租户/软删索引”，本方案在引用到具体表时顺带给出，但**结构类主修复归 schema/安全代理**，本文件不重复其 DDL。

### 1.2 与既有文档的关系

- 索引现状以本文件 §2 的 information_schema 实测为准（比 `docs/QUERY-INDEX-AUDIT.md`、`docs/DB-OPTIMIZATION-STATUS.md` 更新：当前 161 对象、873 索引列，后者基线是 119 对象）。
- 已有 `027/031/038` 批索引（库存流水/订单/支付/结算/搜索等）**全部保留**；本文件新增项已逐条与现有索引比对，未重复。
- `docs/DB-OPTIMIZATION-EXECUTION-REPORT.md` 已声明“查询重写 4,500 条 SKIPPED”，本文件即其可执行的补齐清单。

### 1.3 关于 `E:\patent-sys\php`

该目录是 **PHP 8.6.0 源码包 + php-src/phpt 测试包 + 官方手册镜像**（`php-8.6.0-src`、`php-test-pack-8.6.0`、`php_manual_zh.html`），不含本平台业务 SQL。已扫描其 PDO/MySQL 相关部分，结论：仅驱动实现与语言级测试，**不产生查询面优化点**；本方案所有 SQL 优化点均来自 `material/platform`。

---

## 2. 现有索引盘点（information_schema 实测，节选与本方案相关者）

| 表 | 行数（估算） | 已有索引（关键） | 与本方案关系 |
|---|---:|---|---|
| `legacy_part` | 24,774 | PK(id)、`uk_legacy_source_key`、`idx_legacy_category(category_key,subcategory_key)`、`idx_legacy_part_number(part_number)`、`idx_legacy_type` | 无 FULLTEXT；无“品类+料号排序”复合索引 → P0-1 |
| `listing` | 199 | `idx_listing_store(store_id,status)`、`idx_listing_material`、`idx_listing_category(category_id,status)`、`idx_listing_status(status,published_at)`、`idx_listing_category_status_time`、`FULLTEXT ft_listing(title,description) WITH PARSER ngram` | 缺 `(store_id, deleted_at, id)`；已有 ngram FULLTEXT 但代码未用 → P0-2/P1-1 |
| `material` | 199 | `uk_material_part`、`idx_material_category_key`、`idx_material_subcategory_key`、`idx_material_lifecycle_category`、`FULLTEXT ft_material(name,description) WITH PARSER ngram` | 缺 `(category_key, deleted_at, subcategory_key, id)` → P0-3；FULLTEXT 未用 → P1-1 |
| `listing_review` | 2 | `idx_listing_review(listing_id,created_at)` | 子查询 `ORDER BY id DESC` 仍 filesort → P0-2 |
| `sc_material` | 0 | `uk_sc_material_part(part_no)`、`idx_sc_material_category(category,lifecycle)`、`idx_sc_material_name` | 缺 `(status, part_no)` → P1-3 |
| `sc_search_index` | 0 | `uk_search_entity`、`idx_search_status(status,entity_type,id)`、`idx_search_title` | 无 FULLTEXT；缺 `(status,entity_type,updated_at,id)` → P1-2 |
| `sales_order` | 0 | `idx_order_status_created`、`idx_order_buyer_user_status`、`idx_order_seller` 等 | 财务 SUM 需覆盖索引 + 时间窗 → P1-4 |
| `integration_outbox` | 0 | PK(id)、`uk_outbox_event_key`、`idx_outbox_claim(status,available_at,id)` | **索引已够，改查询即可** → P0-5 |
| `sc_file` | 0 | `uk_file_key`、`idx_file_owner(owner_user_id,status,id)`、`idx_file_category`、`idx_file_sha` | OR 条件导致不走索引 → P1-5 |
| `sc_service_ticket` / `sc_followup_case` / `sc_opportunity` | 0 / 0 / 0 | 分别有用户/范围类复合索引，但**无 `(status,id)`/`(status,score,id)`** | 后台列表 ORDER BY id/score → P1-6 |
| `sc_audit_chain` | 0 | PK(seq)、`idx_audit_action(action,seq)`、`idx_audit_actor(actor,seq)` | `SELECT * ORDER BY seq` 无 LIMIT → P1-7 |
| `sc_enterprise` | 0 | `idx_sc_enterprise_public(status,enterprise_type,id)`、`idx_sc_enterprise_name`、`FULLTEXT ft_sc_enterprise`（**默认 parser，非 ngram**） | 中文 MATCH 不可用 → P1-9（P2） |

已确认存在的 ngram FULLTEXT（可零 DDL 复用）：
```text
listing.ft_listing(title,description)        WITH PARSER ngram
material.ft_material(name,description)       WITH PARSER ngram
sc_enterprise.ft_sc_enterprise(name,public_summary,industry)  -- 默认 parser，中文分词不可用
```

---

## 3. P0 方案（本轮优先落地）

### 3.1 P0-1 旧库 `legacy_part` 搜索/列表/导出：补 ngram FULLTEXT + 品类复合索引

**位置**
- `material/platform/app/Repository/PdoLegacyPartRepository.php:22-47`（`where()` 里 `LIKE '%kw%'` × 3 列 × N 关键词）
- 同文件 `:56`（`search()`：`ORDER BY part_number LIMIT/OFFSET`）
- 同文件 `:68`（`searchAll()`：4 列 `OR ... LIKE '%q%'`）
- 同文件 `:78`（`export()`：`LIMIT 1000` 全表扫）
- 同文件 `:97-111`（虚拟品类 `subCounts()` 把所有命中行 `fetchAll` 回 PHP 分类）
- 调用方：`views/pages/search.php:34`、`views/pages/legacy-parts.php:20-24`、`views/pages/category.php:23`、`app/Api.php:55-57`、`app/Router.php:1340`

**现状证据（只读 EXPLAIN）**

| 查询 | type | key | Extra |
|---|---|---|---|
| `searchAll('CAP')`（4 列 OR LIKE） | `index` | `idx_legacy_part_number` | `Using where`（全索引扫描 24,774 行） |
| 品类列表 `WHERE category_key=? ORDER BY part_number` | `index` | `idx_legacy_part_number` | `Using where`（走错索引，按 part_number 扫后再过滤品类） |
| `search(category,sub,q)`（含 q 的 LIKE OR） | 推断同上 | — | 同 pattern；单字/模糊词无法用普通索引，容量到千万行即秒级 |

**建议 DDL（仅新增）**
```sql
ALTER TABLE legacy_part
  ADD KEY idx_legacy_cat_part  (category_key, subcategory_key, part_number),
  ADD KEY idx_legacy_cat_only  (category_key, part_number),
  ADD FULLTEXT KEY ft_legacy_search (part_number, component_name, description, value)
    WITH PARSER ngram,
  ALGORITHM=INPLACE, LOCK=NONE;
```
> `idx_legacy_cat_part` 尾部未写 `id`：InnoDB 二级索引隐式追加主键，已可支撑 `(part_number, id)` keyset 排序。

**建议查询改写（要点）**
1. `where()`：`$q` 长度 ≥ 2 时改用
   ```sql
   MATCH(part_number, component_name, description, value)
     AGAINST (? IN BOOLEAN MODE)
   ```
   长度 < 2（含单字）或含 `%`/`_` 时保留 LIKE 兜底；虚拟品类的关键词 OR 也改为「MATCH 主查询 + 少量 LIKE 兜底」。
2. `search()`：`ORDER BY part_number, id` + 键集
   ```sql
   WHERE category_key=? AND subcategory_key=? AND (part_number, id) > (?, ?)
   ORDER BY part_number, id LIMIT ?;
   ```
3. `count()`/`subCounts()`：非虚拟品类走 `(category_key, subcategory_key)` 覆盖索引；虚拟品类改为 SQL 端 `CASE` 分组或 30s 缓存（见 P0-3）。
4. `export()`：分块 500 行 keyset 拉取、直接 `fputcsv(php://output)`，不 `fetchAll`（见 P0-4）。

**预期收益**
- 当前：一次旧库搜索 ≈ 全索引扫 24,774 行；目标 50M 行时线性恶化到秒级。
- 改后：FULLTEXT 命中级检索；品类列表走 `idx_legacy_cat_part`，无 filesort；导出内存从「1000 行数组」降为 O(500) 固定。
- 以当前数据量预估：旧库搜索 20–40ms → <5ms；数据涨到 10M 行时仍可控。

**风险**
- FULLTEXT ngram 对 1 字查询召回差：保留 LIKE 兜底即可；`ngram_token_size` 默认 2，不满足可只在会话级评估（不全局改参数）。
- 新增 2 个二级索引 + 1 个 FULLTEXT 增加导入/写入成本；`legacy_part` 是导入型只读表，写入主要在 `bin/import-legacy-parts.php` 的批量 upsert，可接受。
- MATCH 与 LIKE 的排序/命中口径差异：需在 `tests/legacy-parts.php` 增补同义词/短词用例。

**验收**
- `EXPLAIN` 旧库搜索 `key=ft_legacy_search`，不再出现 `type=index` 全索引扫。
- 单测 `php material/platform/tests/legacy-parts.php` 全 PASS（含 CSV 导出 2 条断言）。
- 手工比对：`component_name/description/value` 中任一命中仍能搜到（抽样 20 个历史关键词）。
- `bin/db1-runner.php` 记录的索引数增加 3，对象数不变。

**回滚**：`DROP INDEX`（属 AGENTS 规定的删除类 DDL，需人工确认后执行）；代码改动可单独回退，不依赖索引。

---

### 3.2 P0-2 卖家提报列表：OFFSET 改 keyset + listing/listing_review 索引

**位置**
- `material/platform/app/Repository/PdoSellerListingRepository.php:27-34`（`WHERE l.store_id=? AND l.deleted_at IS NULL ORDER BY l.id DESC LIMIT ? OFFSET ?`，含逐行相关子查询 `ORDER BY lr.id DESC`）
- 同文件 `:43-50`（无 store 的全量列表，`SELECT` 全表倒序）
- 调用：`views/pages/seller-listings.php:8`（`all($storeId)` 固定 limit=50、offset=0，但仓库签名允许 offset，后续必然用于翻页）

**现状证据（EXPLAIN）**
```text
l   ref  idx_listing_store   Extra=Using where; Using filesort        -- 命中了 (store_id,status)，但 deleted_at 不在索引里
lr  ref  idx_listing_review  Extra=Using filesort                     -- 子查询 ORDER BY id DESC 与 (listing_id,created_at) 不匹配
```

**建议 DDL（仅新增）**
```sql
ALTER TABLE listing
  ADD KEY idx_listing_store_live (store_id, deleted_at, id),
  ADD KEY idx_listing_live       (deleted_at, id),
  ALGORITHM=INPLACE, LOCK=NONE;

ALTER TABLE listing_review
  ADD KEY idx_listing_review_latest (listing_id, id),
  ALGORITHM=INPLACE, LOCK=NONE;
```

**建议查询改写**
```sql
-- 1) 列表：keyset（首屏 beforeId 为空则去掉 id 条件）
SELECT l.id,l.title,l.status,l.price,l.quantity,l.created_at,m.part_number,
       (SELECT lr.reason FROM listing_review lr
         WHERE lr.listing_id=l.id ORDER BY lr.id DESC LIMIT 1) AS review_reason
FROM listing l JOIN material m ON m.id=l.material_id
WHERE l.store_id=? AND l.deleted_at IS NULL AND l.id<?
ORDER BY l.id DESC LIMIT ?;
```
- 子查询保持 `ORDER BY lr.id DESC` 即可，新索引 `(listing_id,id)` 让它是 ref 且无 filesort；也可改 `LEFT JOIN (SELECT listing_id, MAX(id) …)`。
- 对「无 store 的全量列表」保留 `idx_listing_live(deleted_at,id)`，但需增加 LIMIT/keyset。

**预期收益**
- 深分页：page N 从「OFFSET 扫描 N×50 行 + filesort」变为「索引定位 1 行 + 顺序读取 50 行」，第 1000 页从约 5 万行扫描降到 50 行。
- 子查询由 filesort → ref，单行成本从 O(审核记录数) 降到 O(1)。

**风险**
- 两个 `listing` 索引增加写入成本（listing 写少读多，可接受）；`listing_review` 新增索引会让旧 `(listing_id,created_at)` 冗余，按规则保留旧索引，仅记录为后续单独评估。
- keyset 不提供 `total`/跳页；卖家列表本来没有总数分页，给前端 `next_before_id` 即可；如需页码，另走缓存 count。

**验收**
- `EXPLAIN`：`type=ref`、`key=idx_listing_store_live`、`Extra` 不含 `Using filesort`。
- 单测 `php material/platform/tests/seller-listings.php`、`tests/listing-repo-live.php`（只读）全 PASS。
- 翻页一致性：新增/删除中间行时 keyset 不重不漏（构造 3 行数据手工验证，或仅用现有 199 行验证首屏与第二页 id 递减）。

---

### 3.3 P0-3 品类页：5 次查询合并 + 30s 缓存（含 offers 深分页与索引）

**位置**
- `material/platform/views/pages/category.php:19-33`：一次页面渲染串行 5 条查询
  - `stats()`：`app/Repository/PdoCategoryCatalogRepository.php:66-79`（1 条聚合 + 1 条 subcategory GROUP BY）
  - `merchants()`：同文件 `:92-95`（1 条 GROUP BY + AVG/MIN）
  - 旧库 `count()`：`PdoLegacyPartRepository.php:86`
  - `offers()`：`PdoCategoryCatalogRepository.php:39-52`（3 表 JOIN + `LIMIT 24 OFFSET ?` + 5 种排序）
- `views/pages/legacy-parts.php:20-24`：旧库列表页又是 `count()+search()+subCounts()` 3 条

**现状证据（EXPLAIN，`category_key='resistor'`）**
```text
m   ref   idx_material_category_key   Extra=Using where; Using temporary; Using filesort
l   ref   idx_listing_material        Extra=Using where
s   eq_ref PRIMARY
```
即：先按品类取 material，再逐 material 取 listing，最后为 `ORDER BY s.rating DESC, l.price ASC` 建临时表排序。

**建议 DDL（仅新增）**
```sql
ALTER TABLE material
  ADD KEY idx_material_cat_live (category_key, deleted_at, subcategory_key, id),
  ALGORITHM=INPLACE, LOCK=NONE;

ALTER TABLE listing
  ADD KEY idx_listing_material_live (material_id, status, deleted_at, price, id),
  ALGORITHM=INPLACE, LOCK=NONE;
```

**建议查询/代码改写**
1. `stats()` 合并为 1 条：
   ```sql
   SELECT COUNT(*) offers, COUNT(DISTINCT l.store_id) merchants,
          MIN(l.price) min_price, AVG(l.lead_time_days) avg_lead,
          SUM(m.subcategory_key = ?) AS sub_hits
   FROM listing l JOIN material m ON m.id=l.material_id
   WHERE l.status='listed' AND l.deleted_at IS NULL AND m.deleted_at IS NULL
     AND m.category_key=?;
   ```
2. `offers()` 的 `recommended` 排序（`s.rating DESC` 跨表排序无法靠索引消除）：
   - **P1 阶段**：默认排序改为 `l.price ASC, l.id ASC`（或 `l.id DESC`），即可用 `idx_listing_material_live` 顺序 + keyset；`rating` 排序仅在侧栏「按商家」场景保留，并限制候选集 ≤ 500。
   - 若要保留 rating 默认排序，则需将 `store.rating` 反范式到 listing（结构变更，**不在本方案**，仅记录）。
3. 价格/交期排序用 keyset：`(price,id)`、`(lead_time_days,price,id)`，对应索引见上。
4. 缓存（安全、可失效）：`VersionedCache`（`app/Data/VersionedCache.php`）键 `cat:{key}:{sub}:{filters-hash}:{sort}:{page}`，TTL 30–60s；listing 上架/下架时按 `category:{key}` 主动失效（`PdoListingWriter` 已有写入口可挂）。`stats/merchants/legacyCount` 可缓存 60s。

**预期收益**
- 品类页 DB 往返从 5 条降到 1–2 条（缓存命中为 0 条）。
- 去掉一条 `COUNT(DISTINCT)` + 一条 GROUP BY 的重复扫描；旧库 `COUNT(*)` 与 `search()` 复用同一索引。
- 目标 50M 行下，品类页是最高频 SEO 页面，收益按 QPS 线性放大。

**风险**
- 缓存 30–60s 会产生「新上架延迟可见」，需产品确认；用主动失效可缩短到秒级。
- 默认排序从 rating 改为价格/id 会改变页面观感，需 UI/产品确认（先灰度到 `sort` 参数默认值）。
- `COUNT(DISTINCT store_id)` 在 50M 行仍较重：保留 60s 缓存，必要时改为汇总表（已有 `sc_inventory_summary` 模式可参照）。

**验收**
- 品类页 SQL 条数：5 → ≤2（缓存命中 0），可用 `Database` 层临时 query 计数器或 `general_log`（只读）核对。
- `EXPLAIN`：`offers` 不再出现 `Using temporary`（rating 排序除外）；`type=ref`，`key=idx_listing_material_live`。
- 单测 `php material/platform/tests/category-pages.php` 全 PASS；页面输出与现有断言一致。

---

### 3.4 P0-4 导出 CSV：keyset 分块流式 + 明确截断

**位置**
- `material/platform/app/Router.php:1334-1348`（`/category/{slug}/parts.csv`）：先 `export(...,1000)` 拿全量数组，再 `fputcsv` 输出；无 `LIMIT` 语义说明，超 1000 行静默截断。
- `material/platform/app/Repository/PdoLegacyPartRepository.php:74-81`（`export()` 硬上限 1000，`fetchAll`）

**建议改写**
```php
// Router：分块 keyset 流式
$out = fopen('php://output', 'w');
fputcsv($out, [...表头...]);
$last = 0; $total = 0; $truncated = false;
do {
    $rows = $repo->exportChunk($key, $sub, $q, $last, 500); // WHERE id>? ORDER BY id LIMIT 500
    foreach ($rows as $r) { fputcsv($out, [...]); $last = (int) $r['id']; }
    $total += count($rows);
} while ($rows !== [] && $total < 20000);
if ($total >= 20000) { $truncated = true; }
header('X-Export-Truncated: ' . ($truncated ? '1' : '0'));
```
同时给 `exportChunk()` 增加 `id` 选择列与索引 `PRIMARY`（`id>?` 天然走主键）。

**预期收益**：内存从「1000 行数组 + 拼接」降为常量；大导出不再 OFFSET 翻页；用户可见是否截断（数据完整性）。

**风险**：导出上限从隐式 1000 变为显式 20,000，需确认业务需求；超限行为从静默变显式（更安全）；导出仍走主键范围扫，属可接受。

**验收**：`X-Export-Truncated` 头存在；10,000 行导出时 `memory_get_peak_usage` 增量 < 2MB；CSV 行数 = min(命中数, 20000)；单测 `tests/legacy-parts.php` 的 CSV 断言改为按 chunk 逻辑断言。

---

### 3.5 P0-5 Async Outbox claim：改写排序字段，消除主键倒序全扫（0 DDL）

**位置**
- `material/platform/app/Repository/OutboxRepository.php:30-45`（`claim()`：`WHERE status IN ('pending','failed') AND available_at<=? ORDER BY id ASC LIMIT ?`，事务内逐行 `prepare` UPDATE）
- 相关：`bin/query-audit.php:10` 也是 `ORDER BY id`

**现状证据（EXPLAIN）**
```text
-- 现状
integration_outbox  index  PRIMARY  Using where          -- 为了 ORDER BY id，优化器改走主键全索引扫描
-- 改为按 available_at,id 排序后
integration_outbox  range  idx_outbox_claim  Using index condition   -- 命 (status,available_at,id)，无 filesort
```

**建议改写（不改表）**
```sql
-- 分别取 pending / failed，避免 IN 列表破坏排序
SELECT * FROM integration_outbox
 WHERE status='pending' AND available_at<=?
 ORDER BY available_at ASC, id ASC LIMIT ?;
-- failed 重试同理（status='failed'）
```
并把循环内逐行 `prepare + UPDATE` 合并为一次批量条件更新：
```sql
UPDATE integration_outbox SET status='processing', attempts=attempts+1
 WHERE id IN (?,?,...) AND status IN ('pending','failed');
```
保留事务 + 条件更新（`rowCount()===1` 判定）保证并发不重复领取；如启多 worker，再加 `FOR UPDATE SKIP LOCKED`（MySQL 8 可用）。

**预期收益**：抢占查询从「主键全表倒序扫 + 过滤」变为「索引范围扫 + 无 filesort」；outbox 积压到百万级时，单次 claim 从 O(表行数) 降到 O(待处理行数)。批量 UPDATE 把 N+1 次往返降为 1 次。

**风险**：排序从 id 改为 `(available_at,id)` 后，弱时序 FIFO 语义变化（同时到期的按 id 次序仍稳定）；批量 UPDATE 的 `id IN` 列表需 ≤ 100（与现有 limit 上限一致）。兼容 SQLite 测试：`FOR UPDATE SKIP LOCKED` 需像现有代码一样按 `PDO::ATTR_DRIVER_NAME === 'mysql'` 分支。

**验收**
- `EXPLAIN` 不再 `key=PRIMARY`，`Extra` 无 `Using filesort`。
- `php material/platform/tests/outbox.php` 全 PASS（幂等、失败重试、次数累加）。
- 压测脚本 `bin/load-test.php`/`bin/failure-drill.php` 中 outbox 相关指标不回归。

---

## 4. P1 方案（第二轮）

| # | 主题 | 位置（文件:行） | 建议 | 预期收益 | 风险 | 验收 |
|---|---|---|---|---|---|---|
| P1-1 | 全站搜索落到 SQL（复用已有 ngram FULLTEXT） | `views/pages/search.php:5-22`（`CatalogRepositoryFactory->make()->all()` 后 PHP `array_filter`）；`app/Repository/PdoListingRepository.php:14-27`（无 LIMIT 全量 listing）；`PdoEnterpriseRepository.php:19-28`（`LIKE '%q%'`） | 新增 `PdoListingRepository::search($q)`：`WHERE status='listed' AND deleted_at IS NULL AND MATCH(title,description) AGAINST (? IN BOOLEAN MODE)` + `ORDER BY id DESC LIMIT ?`；材料同理用 `ft_material`；短词/单字保留 LIKE。**0 DDL**（索引已存在） | 搜索从「加载全表 + PHP 过滤」变为索引检索；199 行数据下 P95 降低有限，50M 行下避免 OOM/秒级 | 中文分词口径（ngram 2-gram）与人工期望有差异；需保留 LIKE 兜底并比对结果集 | `EXPLAIN key=ft_listing`；`tests/search-index-persistence.php`/`tests/listing-repo-live.php` 通过；抽样 20 个关键词结果不减少 |
| P1-2 | `sc_search_index` 搜索索引 | `app/Repository/PdoSearchIndexRepository.php:27-37`（`LIKE '%q%'` on title/body/tags）；`:46-51` count | `ADD FULLTEXT ft_search_doc (title,body,tags) WITH PARSER ngram; ADD KEY idx_search_active_time (status,entity_type,updated_at,id);` 查询改 MATCH + 无 q 时按新索引排序 | 目标 50M 文档时消除全表 LIKE；分页稳定 | FULLTEXT 构建占空间；tags 为 varchar(500) 可入 FULLTEXT | `EXPLAIN` 不再 `Using filesort`；`tests/search-index-persistence.php` PASS |
| P1-3 | `sc_material` 企业物料列表 | `app/Repository/PdoEnterpriseMaterialRepository.php:16-20` | `ADD KEY idx_sc_material_status_part (status, part_no);` 查询改 keyset `(part_no,id)`；`LIKE '%q%'` 改前缀 `q%` 或 FULLTEXT | 现状 `type=ALL + Using filesort`（EXPLAIN 已验证）→ ref 有序读取 | 前缀搜索会改变“模糊匹配”语义，需产品确认；FULLTEXT 可替代 | `EXPLAIN key=idx_sc_material_status_part`；`tests/material-master.php` PASS |
| P1-4 | 财务/分析聚合 | `views/pages/analytics.php:8-9`；`bin/analytics-snapshot.php:6-7`；`views/pages/finance-statements.php:11-16`；`app/Repository/PdoFinanceRepository.php:22-29,60-68` | ① 去掉 `COALESCE((SELECT SUM(l.qty) …),0)` 逐行子查询，改 `LEFT JOIN (SELECT order_id,SUM(qty) … GROUP BY order_id)`；② 报表加时间窗 `created_at >= ? AND created_at < ?`；③ `ADD KEY idx_order_finance (status, created_at, total, paid_amount, refund_amount); ADD KEY idx_settlement_status_net (status, net_amount);` | 分析页从「5000 行 × 逐行子查询」降为 1 次哈希连接；财务报表从全表 SUM 变为覆盖索引范围扫；50M 行下从不可用到可用 | 覆盖索引宽（5 列）写放大；时间窗需前端/业务提供区间默认值；报表口径需财务确认 | `EXPLAIN` 无逐行子查询、无 `ALL`；`tests/finance-summary.php` PASS；报表数字与改前一致（对同一时间窗） |
| P1-5 | 文件列表 OR 权限条件 | `app/Repository/PdoFileRepository.php:37-45,44` | 改 `UNION ALL` 三分支（owner / public / tenant），配合 `ADD KEY idx_file_visibility (visibility, status, enterprise_id, id);`（owner 索引已有） | 现状 `type=index（主键倒序全表扫）`；改后三分支均 ref | UNION 去重语义需用 `UNION ALL` + 应用层保证（owner/public/tenant 三条件互斥场景），若重叠需外层 `DISTINCT` | `EXPLAIN` 三分支均 `ref`；`tests/file-management.php` PASS |
| P1-6 | 后台列表索引补齐 | `PdoServiceTicketRepository.php:39,43`；`PdoSupplyFollowupRepository.php:57-58`；`PdoLeadRepository.php:24-28` | `ADD KEY idx_ticket_status_id (status,id); ADD KEY idx_followup_status_id (status,id); ADD KEY idx_opp_status_score (status,score,id);` | 实测 `sc_service_ticket ... WHERE status='open' ORDER BY id DESC` 走主键全索引扫描 + `Using where`；`sc_opportunity` 无过滤分支为 `type=ALL + Using filesort`；目标 1M 工单/商机时排序成本高 | 三表各多一个索引；写少 | `EXPLAIN` 不再 `Using filesort`；对应 tests 通过 |
| P1-7 | 无 LIMIT 的全量列表 | `PdoSupplierRepository.php:40`；`PdoBuyerCrmRepository.php:47,75`；`PdoAuditChainRepository.php:34`；`PdoStoreRepository.php:14-26`；`PdoTaskRepository.php:27-31`（limit 300 已有） | 统一加 `LIMIT`/keyset；`sc_audit_chain` 必须加（审计链无限增长）；`PdoStoreRepository::all()` 的逐店 `COUNT(*)` 子查询改 `LEFT JOIN (SELECT store_id,COUNT(*) …)` | 防止单次请求返回全表（日志/供应商/客户在 50M 目标下会 OOM） | 页面可能少显示行，需要“加载更多”；审计链需保留归档查询入口 | 每列表 SQL 含 LIMIT；`tests/` 相关断言不依赖全量 |
| P1-8 | PHP 端 N+1/重复 COUNT 合并 | `PdoMaterialMasterRepository.php:53-59`（4 条 COUNT）；`PdoEnterpriseRepository.php:84-86`（3 条）；`PdoSupplierRepository.php:64-67`（4 条）；`PdoCreditRepository.php:102-108`（7 条 COUNT）；`PdoReviewRepository.php:18`（逐行 reply_count）；`PdoStoreRepository.php:19`（逐店 COUNT） | 改成 1 条 `SUM(CASE WHEN …)` 条件聚合；子查询改 `LEFT JOIN` 聚合 | 每页 DB 往返 4–7 次 → 1 次；商城/商家页最明显 | 改动纯 PHP，SQL 结果需逐字段比对；`SUM(bool)` 在 MySQL 返回 decimal，需 `(int)` 转换 | 同一数据下改前/改后 JSON 相等；对应 tests 通过 |
| P1-9 | 企业名录中文搜索 | `PdoEnterpriseRepository.php:19-28`；`sc_enterprise.ft_sc_enterprise` 为默认 parser | `ADD FULLTEXT ft_sc_enterprise_ngram (name, public_summary) WITH PARSER ngram;` 查询 `<2 字` 用 LIKE，`>=2 字` 用 MATCH（现有 `ft_sc_enterprise` 保留） | 企业名录是 B 端入口页，当前 `LIKE '%q%'` 全表扫 + keyset 仍 filesort | 已有默认 parser FULLTEXT 与新 ngram 索引并存，需在文档标注，不删旧 | `EXPLAIN` MATCH 生效；`tests/enterprise-*.php` 通过 |
| P1-10 | API / 品类页深分页 keyset | `app/Api.php:55-57`（`OFFSET (page-1)*50`）；`views/pages/category.php:16-33`；`PdoCategoryCatalogRepository.php:46-52` | API 增加 `cursor`（`after_part_number, after_id`），保留 `page` 兼容；品类页排序键对应索引见 P0-3 | 深页 O(offset) → O(1)；API 大页码不再拖库 | 需同步 OpenAPI（`api/openapi.json`）与前端；`total` 仍需 COUNT（可缓存） | 同一筛选下第 1/100 页返回不重不漏；openapi-audit 通过 |
| P1-11 | `sc_task` 排序 | `PdoTaskRepository.php:27-31`（`ORDER BY CASE priority …`） | 该 CASE 与 enum 顺序等价（low<normal<high<urgent），可改 `ORDER BY priority DESC, due_date IS NULL, due_date ASC, id DESC`；再评估 `ADD KEY idx_task_rank (status, priority, due_date, id)` 或功能索引 | 去掉 CASE 表达式后优化器可用索引；当前 0 行，收益在 1M 任务时体现 | `due_date IS NULL` 排序与普通 ASC 不同，不能单靠 `(priority,due_date)`；功能索引需 MySQL 8.0.13+（当前 8.0.28 支持），但表达式匹配脆弱 | `EXPLAIN` 尽量 `Using index`；`tests/task-management.php` PASS |
| P1-12 | 汇总快照（长线） | `views/pages/admin-category-quality.php:10,14`；`bin/category-alerts.php:12-19`；`bin/category-data-audit.php:26-36` | 这些报表做 `GROUP BY category_key` 全表聚合；建议按 `sc_inventory_summary` 模式建汇总表 + 事件刷新（结构变更，归 VIEW 代理，本文件只登记） | 后台报表从全表聚合 → 读汇总表 | 需要事件/刷新与回填；属结构变更 | 报表行数与明细聚合一致 |

---

## 5. 唯一键专项（台账 `capability=unique_keys` 的 48 个表）

判定方法：先用 `information_schema.STATISTICS` 看是否已有唯一索引（含复合主键），再看代码是否依赖唯一性（`INSERT … ON DUPLICATE KEY`、`SELECT-then-INSERT` 幂等）。**当前全部候选表重复数为 0，故可在线加唯一键。**

### 5.1 误报（复合主键本身已唯一，不需要加）

| 表 | 现有唯一来源 | 判定 |
|---|---|---|
| `api_rate_limit` | PK(token_id,window_start) | 已唯一 |
| `idempotency_key` | PK(key,scope) | 已唯一 |
| `material_credit` | PK(material_id) | 已唯一 |
| `merchant_credit` | PK(store_id) | 已唯一 |
| `org_member` | PK(org_id,user_id) | 已唯一 |
| `role_permission` | PK(role_id,permission_id) | 已唯一 |
| `sc_inventory_summary` | PK(material_part,warehouse) | 已唯一 |
| `stock_balance` | PK(material_id,warehouse_id,lot_id) | 已唯一 |
| `sc_audit_chain` | PK(seq) | 已唯一（哈希链完整性应走应用校验，不建唯一） |

### 5.2 建议新增唯一键（6 个，需先跑重复校验）

| 表 | 建议唯一键 | 代码写入点 | 重复校验 SQL | 风险/说明 |
|---|---|---|---|---|
| `settlement_line` | `UNIQUE(settlement_id, order_id)` | `app/Repository/PdoPaymentSettlementRepository.php:72`、`app/Data/OrderLifecycleService.php:103` | `SELECT COUNT(*) c,COUNT(DISTINCT settlement_id,order_id) d FROM settlement_line;` 当前 0/0 | 重复结算行会让结算金额翻倍；加唯一后重复写入报 1062，需在仓储层捕获并幂等跳过 |
| `sc_bom_line` | `UNIQUE(bom_id, component_part)` | `app/Repository/PdoSupplyChainRepository.php:456` | 当前 2/2 | 同一 BOM 同一料号重复行会放大用量；如业务允许多行同料号（按位置区分）则改为 `(bom_id, component_part, note)` |
| `sc_quote_line` | `UNIQUE(quote_id, material_part)` | `PdoSupplyChainRepository.php:229` | 当前 0/0 | 已有 `idx_sc_quote_line_cover(quote_id,material_part,unit_price)` 前缀相同；需业务确认“同报价单同料号是否允许多行” |
| `payment_split` | `UNIQUE(payment_id, account_type)` | 支付分账写入（`app/Repository/PdoPaymentSettlementRepository.php`） | 当前 0/0 | 分账重复会导致重复打款 |
| `sandbox_payment_split` | `UNIQUE(payment_id, account_type)` | 沙箱支付 | 当前 2 行 / 2 唯一 | 同上，沙箱数据已满足 |
| `stg_bill` | 评估 `UNIQUE(idbill)` | 迁移/导入脚本 | 当前 0/0 | 该表主键是 `(idbill,uuid)`，语义错位；建议 P2 由导入代理评估（不改生产数据） |

DDL 统一模板（在线、可回滚）：
```sql
ALTER TABLE settlement_line
  ADD UNIQUE KEY uk_settlement_order (settlement_id, order_id),
  ALGORITHM=INPLACE, LOCK=NONE;
```
> MySQL 8 加唯一索引通常 `INPLACE` 且允许并发 DML；若表数据量大，先用 `pt-online-schema-change`/`gh-ost` 演练（本机不需要）。执行前必须备份并重跑重复校验；失败即终止。

### 5.3 接受现状（日志/追加/多变体表，不建唯一）

`ad_event`、`audit_log`、`credit_event`、`event_log`、`listing_review`、`match_result`、`match_run`、`qc_report`、`qc_task`、`reconciliation_item`、`review_appeal`、`review_reply`、`sc_comment`、`sc_contact`、`sc_demand`（业务上可能同项目同料号多需求）、`sc_file_download`、`sc_followup_event`、`sc_followup_notification`、`sc_inspection`、`sc_material_procurement`、`sc_message`、`sc_opportunity`、`sc_project_event`、`sc_recommendation_event`、`sc_service_reply`、`sc_supplier_qualification`、`sc_task_log`、`bom_upload`、`listing_media`、`material_attachment`、`promotion_campaign`、`address`、`outbox`（遗留表，代码未使用；唯一性由 `integration_outbox.uk_outbox_event_key` 承担）。

> 结论：48 个 `unique_keys` issue 中，真正需要 DDL 的只有 6 个；其余为误报或业务上不成立，建议在台账中标记 `skipped` 并附本文件 §5 作为证据。

---

## 6. 分页 / 导出 / 缓存 专项结论

### 6.1 分页

| 位置 | 现状 | 建议 |
|---|---|---|
| `PdoSellerListingRepository.php:34,50` | `LIMIT ? OFFSET ?` | keyset `id<last_id`（P0-2） |
| `PdoCategoryCatalogRepository.php:52` | `LIMIT ? OFFSET ?`（5 种排序） | 价格/交期/id 排序改 keyset；rating 排序见 P0-3 |
| `PdoLegacyPartRepository.php:56` | `LIMIT ? OFFSET ?` | `(part_number,id)` keyset（P0-1） |
| `app/Api.php:57` | `OFFSET (page-1)*50` | 增加 cursor 参数，保留 page 兼容（P1-10） |
| `views/pages/legacy-parts.php:23` | 页码 + OFFSET | keyset + 上一页缓存 |
| `PdoEnterpriseRepository.php:14-37` | **已是 keyset（`id< beforeId`）** | 保持，作为其他列表的参考实现 |

### 6.2 导出

- 仅发现 1 处导出：`Router.php:1334` 的 legacy CSV。**没有发现其他“无 LIMIT 导出”**（这不是遗漏，是现状；`bin/` 下报表脚本都是聚合输出）。风险点在于：硬编码 `LIMIT 1000` 会静默截断且 `fetchAll` 缓冲；按 P0-4 改流式 + 显式截断头。
- 大数据量报表（`bin/capacity-report.php`、`bin/analytics-snapshot.php`）均为固定 `LIMIT 5000` 或 `information_schema` 聚合，无全表导出。

### 6.3 缓存

- 首选 `app/Data/VersionedCache.php`（已有版本号失效能力）；缓存对象：品类页统计/商家列表（60s）、`legacy_part` 品类计数（60s）、`stats()` 聚合（30–60s）。
- 失效触发：`PdoListingWriter`（listing 上架/下架）、`PdoLegacyPartRepository` 导入完成后 bump `legacy` 版本号。
- 不做：库存可用量缓存（已有 `sc_inventory_summary` + 事件刷新，不再叠加一层）。

---

## 7. 两个安全代码补丁建议（不改其他文件，仅为建议）

### 补丁 A：4 条 COUNT 合并为 1 条（`PdoMaterialMasterRepository::summary()`）

```php
// material/platform/app/Repository/PdoMaterialMasterRepository.php:51-60
public function summary(): array
{
    $row = $this->pdo->query(
        "SELECT COUNT(*) total,
                COALESCE(SUM(lifecycle='active'),0) active,
                COALESCE(SUM(lifecycle='nrnd'),0) nrnd,
                COALESCE(SUM(lifecycle IN ('eol','obsolete')),0) eol
           FROM sc_material"
    )->fetch(PDO::FETCH_ASSOC) ?: [];
    return [
        'total'  => (int) ($row['total'] ?? 0),
        'active' => (int) ($row['active'] ?? 0),
        'nrnd'   => (int) ($row['nrnd'] ?? 0),
        'eol'    => (int) ($row['eol'] ?? 0),
    ];
}
```
- 收益：`/materials` 页 4 次表扫描 → 1 次。
- 风险：低。`SUM(bool)` 返回 decimal，已 `(int)` 归一；SQLite 测试兼容（SQLite 的 `SUM(cond)` 同样返回整数）。
- 验收：`tests/material-master.php` 通过；同一数据下 4 个数值与改前一致。

### 补丁 B：搜索索引 upsert 改为原子 upsert（`PdoSearchIndexRepository::upsert()`）

```php
// material/platform/app/Repository/PdoSearchIndexRepository.php:11-25
$stmt = $this->pdo->prepare(
    "INSERT INTO sc_search_index (entity_type,entity_id,title,body,tags,status)
     VALUES (?,?,?,?,?,'active')
     ON DUPLICATE KEY UPDATE title=VALUES(title),body=VALUES(body),tags=VALUES(tags),
                             status='active',updated_at=CURRENT_TIMESTAMP"
);
$stmt->execute([$entityType, $entityId, $title, $body, $tags]);
return (int) ($this->pdo->lastInsertId() ?: $this->findId($entityType, $entityId));
```
- 收益：把「SELECT + UPDATE/INSERT」2–3 次往返、并发下的重复键异常，改为 1 次原子写入；`uk_search_entity` 已存在，无需 DDL。
- 风险：低。`lastInsertId` 在 UPDATE 分支不为 0 时可能返回旧值，需补一次按 `(entity_type,entity_id)` 的查询（已在片段中体现）；SQLite 不支持 `ON DUPLICATE KEY`，测试用 pdo mock 或按驱动分支。
- 验收：`tests/search-index-persistence.php` 通过；并发两条同实体 upsert 只留 1 行。

---

## 8. 建议执行顺序（不执行，仅排期）

```text
阶段 0（0.5 天）  备份：bin/backup-create.php；只读复核 §2 索引清单与重复校验
阶段 1（0.5 天）  P0-5 Outbox 改写（0 DDL，可先上线）
阶段 2（1 天）    P0-1 legacy_part 索引 + 查询改写（先建索引、再切代码，代码保留 LIKE 开关）
阶段 3（0.5 天）  P0-2 listing/listing_review 索引 + seller 列表 keyset
阶段 4（1 天）    P0-3 品类页查询合并 + 缓存（先缓存后合并，灰度 sort 默认值）
阶段 5（0.5 天）  P0-4 导出流式
阶段 6（2–3 天）  P1-1/2/3、P1-6/7/8 等低风险项，逐项上线
阶段 7（1 天）    §5 唯一键（重复校验 → 备份 → 在线加 → 幂等捕获）
```

每阶段门禁：
1. 备份完成且可校验（`bin/backup-create.php`）；
2. 只读重复/前置校验通过（§5.2 校验 SQL）；
3. DDL 用 `ALGORITHM=INPLACE, LOCK=NONE`，逐条执行并记录 `SHOW INDEX` 前后；
4. 功能测试：`php material/platform/bin/verify.php` + 对应 `tests/*.php`；
5. 对比指标：`EXPLAIN` key/Extra、`long_query_time=1` 慢查询数、页面 P95（`bin/load-test.php` 本机口径）。

---

## 9. 验收清单（可勾选）

- [ ] P0-1：`legacy_part` 搜索 `EXPLAIN key=ft_legacy_search`；品类列表 `key=idx_legacy_cat_part` 且无 filesort；`tests/legacy-parts.php` PASS
- [ ] P0-2：`listing` 列表 `key=idx_listing_store_live`、无 filesort；`listing_review` 子查询 ref；`tests/seller-listings.php` PASS
- [ ] P0-3：品类页 SQL 条数 ≤2；`offers` 无 `Using temporary`（rating 排序除外）；`tests/category-pages.php` PASS
- [ ] P0-4：导出返回 `X-Export-Truncated`；内存峰值增量 <2MB；CSV 行数正确
- [ ] P0-5：outbox claim `key=idx_outbox_claim`、无 filesort；`tests/outbox.php` PASS
- [ ] P1：上述各项 `EXPLAIN` 与单测通过；`bin/query-audit.php` 无新增全表扫描
- [ ] §5：6 个唯一键的重复校验均为 0；`SHOW INDEX` 存在；重复写入被幂等捕获（返回原记录而非 500）
- [ ] 全程：未删除任何旧索引、未修改生产数据；所有 DDL 有备份与回滚记录

---

## 10. 边界与未做

1. **未执行任何 DDL/DML**：本文件所有 SQL 仅是方案；索引/唯一键需受控窗口 + 人工确认（`AGENTS.md`、`docs/DATABASE-DELETE-POLICY.md`：`DROP INDEX` 属删除类，回滚也要确认）。
2. **未做基准压测**：本机数据量小（`legacy_part` 24,774 行；`listing`/`material` 各 199 行；绝大多数目标表 0 行），EXPLAIN 的 `rows` 只是估算；收益结论按目标规模（50M 行 / 1M 在线）的算法复杂度推算，不冒充实测。
3. **不删除旧索引**：新增索引与旧索引前缀重复处（`listing(material_id,…)` vs `idx_listing_material`、`sc_search_index(status,…)` vs `idx_search_status`、`legacy_part(category_key,…)` vs `idx_legacy_category`）保留旧索引，写放大成本已在各条风险项标注。
4. **结构类问题未在本文件展开**：`tenant_scope`（122 表）、`timestamps`（103 表）、`soft_delete`（55 表）、`cascade`/`foreign_keys` 等属于 schema 代理范围；本文件只在需要其列时才引用。
5. **50M 容量、Redis、ProxySQL、只读副本**：超出单机范围，未在本方案承诺。
6. **`E:\patent-sys\php`**：PHP 源码/手册镜像，无业务 SQL，不产出查询优化项（见 §1.3）。

---

## 附录 A：证据命令（只读，可复现）

```powershell
# 1) 台账口径（只读）
$env:DB_USER='patent'; $env:DB_PASS='patent'; $env:DB_NAME='mats_platform_next2'
php material/platform/bin/db-status.php      # 对象/表计数（只读）
# 本代理其余证据统一用 PHP PDO 只读连接执行下方 SQL，未连接生产写库
# 2) 索引盘点
SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA='mats_platform_next2'
ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX;
# 3) 关键 EXPLAIN（已验证，节选结论）
EXPLAIN SELECT ... FROM listing l WHERE l.store_id=1 AND l.deleted_at IS NULL ORDER BY l.id DESC LIMIT 50;
#   -> ref idx_listing_store, Extra=Using where; Using filesort
EXPLAIN SELECT * FROM integration_outbox WHERE status IN ('pending','failed')
        AND available_at<=NOW(3) ORDER BY id ASC LIMIT 10;
#   -> index PRIMARY, Using where（主键倒序全扫）
EXPLAIN SELECT * FROM integration_outbox WHERE status='pending'
        AND available_at<=NOW(3) ORDER BY available_at, id LIMIT 10;
#   -> range idx_outbox_claim, Using index condition（无 filesort）
EXPLAIN SELECT ... FROM legacy_part
 WHERE part_number LIKE '%CAP%' OR component_name LIKE '%CAP%' OR description LIKE '%CAP%' OR value LIKE '%CAP%';
#   -> index idx_legacy_part_number, Using where（全索引扫 24,774 行）
EXPLAIN SELECT * FROM sc_material WHERE status='published' ORDER BY part_no LIMIT 100;
#   -> ALL + Using filesort
```

## 附录 B：与台账的对应关系

- 查询面 issue（3,918 行）→ 本文件 §3/§4 的查询改写与索引；台账中表级 `timestamps/tenant_scope/soft_delete` 由 schema 代理处理。
- `unique_keys`（48 表 / 多条 surface 行）→ §5：9 误报、6 建议、其余接受。
- `async` surface → §3.5 Outbox、§4 P1-7（审计/长列表）。
- 台账状态更新建议：对 §5.3 的 33 个表在 `sc_db_optimization_task.finding_json` 中补 `"triage":"accepted"`，对 §5.1 的 9 个补 `"triage":"false_positive"`，对 §3/§4 落地项补 `"triage":"planned"` + 本文档路径（需人工确认后由台账工具执行，本文件不改库）。
