# 物料平台数据库只读审计（DATABASE-AUDIT）

> **审计性质**：只读。本次未执行任何 `INSERT/UPDATE/DELETE/TRUNCATE/DROP/ALTER/GRANT`，未创建/删除索引，未修改账号。
> 全部证据来自 `information_schema` / `sys` / `SHOW` / `EXPLAIN` / `SELECT COUNT(*)`，连接账号使用现成的 `patent@%`（仅提交读语句）。
> **删除红线**：本文件提出的所有清理/收敛建议（含删索引、删 staging 表、删库、`ON DELETE CASCADE` 相关）都**必须按 `docs/DATABASE-DELETE-POLICY.md` 走人工确认 + 备份 + 回滚方案**，本文不代表授权。

---

## 0. 快照口径

| 项 | 值 |
|---|---|
| 审计时间 | 2026-11-25 22:01–22:10（Asia/Shanghai），指标快照取样于 22:06:25 |
| 实例 | MySQL **8.0.28** Community（`patent@%`，本机 127.0.0.1:3306） |
| 主审计库 | `mats_platform_next2` |
| 迁移目录 | `platform/database/`（`007`–`046`）+ `platform/database/generated/mats_platform_next2/`（`001`–`006`） |
| 代码范围 | `platform/app/{Repository,Data,Domain,Infra}`、`platform/tests/*`、`platform/bin/{migration-*,db-*,query-audit,archive-plan,tier-report}.php` |
| 只读证据 | §11 附录列出全部复现查询 |

**注意（重要）**：审计进行中检测到**并行的外部 DDL**：`platform/database/046_realtime_presence.sql` 与 `sc_user_presence` 表在 22:05:53–22:06:13 之间出现（`information_schema.tables.create_time = 2026-11-25 22:05:55`），另有 `app/Repository/PdoPresenceRepository.php` 同时落地；审计收尾时又出现 `platform/database/047_universal_comments.sql`（`sc_comment`/`sc_comment_like`，已落库，基表数 139 → 141）。这既说明仓库在快速演进，也说明**存在绕过迁移流程直接改库的路径**（见 P0-14）。本文结构数字以 **22:06:25 快照（139 表 + 3 视图）** 为准，凡与当前库不一致处（如 047）均在正文单独标注，不参与统计口径。

---

## 1. 结论摘要（先看这 12 条）

1. **库结构现状**：`mats_platform_next2` = **139 张 InnoDB 基表 + 3 个视图 + 1 个定时事件**，505 个索引、160 个外键、14 个 CHECK；数据 8.86 MB / 索引 13.59 MB / 合计 22.45 MB；26,072 行，97 张空表。**体量极小，"高并发问题"目前是设计问题而非容量问题**。
2. **最大单表是 `legacy_part`**（25,267 行、14.58 MB，占全库 65%），且**没有全文索引**，代码里全是 `LIKE '%关键词%'` 全扫描 → 300k+ 行后目录/搜索页必然崩。
3. **迁移不可重放**：11 个迁移文件用了非幂等 `ALTER TABLE ADD COLUMN` / `CREATE INDEX`（010/012/014/027/031/033/034/038/039/042/046），**重跑整个目录会在 010 处报错中断**；且**没有 `schema_migrations` 账本表**，无法判定"已应用到哪一版"。
4. **迁移脚本内含删除语句**：`005_migration_legacy.sql`、`005b_migration_templates.sql` 里的 `DROP TABLE IF EXISTS stg_*` 与 `028` 事件体的 `REPLACE INTO`，与本项目"删除必须人工确认"的策略直接冲突（`tests/database-delete-policy.php` 明确把 `DROP`/`REPLACE INTO` 判为需要确认）。
5. **库存写入存在超预留风险**：`PdoSupplyChainRepository::reserve()`（第 100–119 行）与 `autoAllocate()`（第 368–405 行）都是"先 PHP 读数量 → 再 `SET reserved=reserved+?`"，**UPDATE 无 `quantity-reserved>=?` 条件、无 `FOR UPDATE`**，并发下 `reserved` 可超过 `quantity`；而 `sc_inventory_lot` 上**没有** `reserved<=quantity` 的 CHECK（只有 `stock_balance` 有 `chk_balance_reserved`）。
6. **两级库存账本打架**：`listing.quantity` 合计 **395,692**，而 `listing_stock` **0 行**，199/199 条 listing 全部对不上（`listing.quantity` 是展示快照，没有落到批次/仓维度）。同时 `listing.warehouse_id` 192/199 为 NULL。
7. **级联删除面过大**：81 个 `ON DELETE CASCADE`。`material` 被 21 个外键引用（**11 个 CASCADE**：评论/信用/溯源/评分/附件/别名/替代料/供应商报价…），`sc_project` 被 14 个引用（10 个 CASCADE），并存在**三级级联链**（`project → bom → match_run → match_result`、`store → promotion_campaign → ad_bill`、`listing → qc_task → qc_report`、`category → attr_def → material_attr`）。物理删除一条物料=连带删除评论/信用/溯源，与"禁止未确认删除"策略不可调和 → **只能软删**。
8. **租户隔离字段覆盖不足，且 `TenantGuard` 指向不存在的列**：`TenantGuard::guardSql()` 追加 `tenant_id = ?`（`app/Data/TenantGuard.php:44`），但**全库 0 个 `tenant_id` 列**；实际租户键是 `org_id`(9 表)/`enterprise_id`(6)/`store_id`(10)/`seller_org_id`(3)/`buyer_org_id`(1)。核心库存表 `stock_txn`/`stock_balance`/`stock_lot` **无任何租户列**（只能经 `warehouse.org_id` 间接归属），`legacy_part` 完全无租户维度。
9. **冗余索引 18 个 + 全表/全索引扫描热点 6 处**；索引总长 13.59 MB > 数据 8.86 MB（因空表占页，比值仅供参考），但 `material` 16 个索引、`listing` 11 个、`sales_order` 9 个、`stock_txn` 9 个，写放大已成事实。
10. **可靠性组件有静默丢失**：outbox `markFailed()` 写 `status='failed'`，但 `claim()` 只捞 `status='pending'` → **失败事件永不重试**；inbox 的 `processing` 无租约/超时回收 → 崩溃后该事件**永久被跳过**。
11. **账号与实例安全**：`patent@%` 具备 `ALL PRIVILEGES ... WITH GRANT OPTION`（含 `SUPER`/`FILE`/`SHUTDOWN`/`DROP`）且为 `mysql_native_password`，口令是弱口令并**已明文写在 `docs/DB-STATUS.md`**；另有 `EE@%` 同插件账号。实例 `max_connections=151`、`buffer_pool=1 GiB/1 instance`、`gtid_mode=OFF`、`require_secure_transport=OFF`。
12. **一致性现状是"绿"的但没被测到**：订单/支付/结算/总账/库存流水表**基本为空**（0 行），所以 `DataConsistencyChecker` 的 9 项检查全 PASS 并没有证明力；真正有数据的路径（listing↔listing_stock、legacy_part、目录页 join）**没有被任何一致性检查覆盖**。

---

## 2. 对象统计

### 2.1 库级

| 库 | 对象 | 表 | 视图 | 数据+索引 | 说明 |
|---|---|---:|---:|---:|---|
| `mats_platform_next2` | 142 | 139 | 3 | 22.45 MB | **当前主库** |
| `mats` | 77 | 77 | 0 | 4.17 MB | 首次演练库（含 `stg_*`、`greatwall cis`） |
| `mats_platform_next` | 35 | 35 | 0 | 1.84 MB | 003 BOM 事故现场（部分迁移，见 `docs/MIGRATION-EXECUTION.md`） |
| `materiel` | 13 | 13 | 0 | — | 旧库只读，`materiel.materiel` **0 行** |

### 2.2 `mats_platform_next2` 对象

| 类别 | 数量 | 备注 |
|---|---:|---|
| InnoDB 基表 | 139 | 全部 `ENGINE=InnoDB`、`ROW_FORMAT=Dynamic` |
| 视图 | 3 | `v_sc_inventory_available`、`v_sc_open_shortages`、`v_sc_enterprise_360`（均 `DEFINER=patent@%`） |
| 索引（不含 FK 隐含） | 505 | 索引列 762；唯一索引 252（=139 PK + **113 个非 PK 唯一键**） |
| 外键 | 160 | CASCADE **81** / NO ACTION 64 / SET NULL **12** / RESTRICT **3** |
| CHECK 约束 | 14 | 只在 6 张表（listing / listing_stock / listing_tier_price / material_review / merchant_kyc / sandbox_* / stock_balance / stock_reservation） |
| 定时事件 | 1 | `ev_sc_inventory_summary_refresh`（每 5 分钟，`ENABLED`，最近执行 22:03:05） |
| 触发器 / 存储过程 / 函数 | 0 | 业务逻辑全在 PHP 层 |
| 列 | 1,469 | |
| 空表 | 97 / 139（70%） | 有数据 42 张，合计 26,072 行 |

### 2.3 列类型分布（1,469 列）

| 类型 | 列数 | 关注点 |
|---|---:|---|
| `varchar` | 415 | `VARCHAR(191)` 高频（utf8mb4 单列索引边界） |
| `bigint` | 357 | 主键/外键统一 `BIGINT UNSIGNED` ✔ |
| `datetime` | 223 | **215 个 `DATETIME(3)` ✔**；8 个 `DATETIME(0)` 全部在 `stg_*` 临时表 |
| `enum` | 156 | 见 §6.3 |
| `decimal` | 147 | **17 种精度**，`DECIMAL(18,4)` 占 112 |
| `int` | 52 | |
| `char` | 34 | `CHAR(36)` uuid、`CHAR(3)` 币种、`CHAR(64)` sha256/token_hash |
| `json` | 23 | 见 §6.2 |
| `date` | 22 | 账期/计划日期 |
| `tinyint` | 17 | 布尔位 |
| `text` | 9 | 全为 `TEXT`，无 `MEDIUMTEXT/BLOB` ✔ |
| `smallint` / `double` | 6 / 3 | `double` 只在 `stg_bill/stg_order`（旧模板） |

### 2.4 体量 Top 10

| 表 | 行数（精确） | 数据 | 索引 | 合计 | 占库 |
|---|---:|---:|---:|---:|---:|
| `legacy_part` | 25,267 | 6.52 MB | 8.06 MB | **14.58 MB** | **65%** |
| `material` | 199 | 0.13 | 0.23 | 0.36 | 1.6% |
| `listing` | 199 | 0.09 | 0.16 | 0.25 | 1.1% |
| `stock_txn` | 0 | 0.02 | 0.13 | 0.14 | 空表占页 |
| `sales_order` | 0 | 0.02 | 0.11 | 0.13 | 空表占页 |
| `sc_enterprise` | 0 | 0.02 | 0.11 | 0.13 | 空表占页 |
| `material_review` | 19 | 0.02 | 0.09 | 0.11 | |
| `payment` | 0 | 0.02 | 0.08 | 0.09 | 空表占页 |
| `sc_inventory_lot` | 1 | 0.02 | 0.08 | 0.09 | |
| `match_result` | 0 | 0.02 | 0.08 | 0.09 | 空表占页 |

> 结论：**唯一的真实"大数据表"是 `legacy_part`**，其余为演示/种子数据（199 物料、199 listing、25 权限、87 角色权限、69 信用事件、5 审计日志）。任何"分区/冷热"讨论在当前数据量下都是**为未来设计**，不能拿空表 EXPLAIN 当容量结论（空表 `rows=1` 会误导优化器选择）。
>
> 时效提示：上表为 22:06:25 快照；审计收尾复核时基表已 **141**（+`sc_comment`/`sc_comment_like`，源自 `047_universal_comments.sql`），视图仍 3、事件仍 1。引用"表数"类断言（如 `tests/db-live.php` 的 141 对象）时务必先重跑下文 SQL。

---

## 3. 核心域表清单与关系

### 3.1 域 → 表 映射（含行数）

| 域 | 主表 | 关联表 | 当前行数 |
|---|---|---|---|
| **企业/组织** | `org`(6)、`user`(2)、`role`(10)、`permission`(25)、`org_member`(1) | `user_identity`、`role_permission`(87)、`verification`、`address`、`sc_enterprise`、`sc_enterprise_member`、`sc_enterprise_metric`、`merchant_profile`(2)、`merchant_kyc`(2)、`merchant_credit`(2) | 小 |
| **物料** | `material`(199)、`category`(14)、`brand`(8)、`manufacturer`(6)、`package`(10)、`uom`(7) | `material_attr`(0)、`material_alias`、`material_substitute`、`material_attachment`(8)、`material_provenance`(7)、`material_credit`(7)、`material_comment`(10)、`sc_material`(0)、`legacy_part`(25,267) | **25,267** |
| **提报/商品** | `listing`(199)、`store`(3) | `listing_media`、`listing_tier_price`、`listing_stock`(0)、`listing_review`(3)、`qc_task`、`qc_report`、`material_review`(19)、`review_reply`(2)、`review_appeal`(1)、`credit_event`(69) | 199 |
| **项目/NPI** | `sc_project`(0)、`project`(1) | `sc_project_event`(14)、`sc_demand`(2)、`sc_forecast`(2)、`sc_shortage`(2)、`sc_alternative`(1)、`sc_contract`(1)、`sc_quote`(1)/`sc_quote_line`(2)、`sc_customer`、`sc_contact`、`sc_opportunity` | 小 |
| **BOM** | `bom`(0)、`sc_bom`(1) | `bom_line`、`bom_upload`、`match_run`、`match_result`、`sc_bom_line`(2) | 小 |
| **订单** | `sales_order`(0)、`quote`(0) | `sales_order_line`、`quote_line`、`order_split`、`contract`、`shipment`、`receipt`、`invoice`、`promotion_campaign`、`ad_slot`(4)/`ad_event`/`ad_bill` | **0** |
| **支付** | `payment`(0)、`sandbox_payment`(1) | `payment_split`、`refund`、`sandbox_payment_split`(2)、`sandbox_refund`(1) | 1 |
| **结算/财务** | `settlement`(0) | `settlement_line`、`payout`、`reconciliation`、`ledger_account`(14)、`ledger_entry`(0)、`commission_rule`(2) | 0 |
| **库存/仓储** | `stock_txn`(0)、`stock_balance`(0)、`stock_lot`(0)、`warehouse`(3)、`location`(3) | `stock_reservation`、`stocktake`/`stocktake_line`、`sc_inventory_lot`(1)、`sc_inventory_txn`(4)、`sc_allocation`、`sc_inspection`(2)、`sc_production_order`(1)、`sc_material_issue`(2)、`sc_inventory_policy`、`sc_inventory_forecast`、`sc_inventory_summary`(0) | 小 |
| **消息** | `sc_conversation`(0)、`sc_message`(0) | `sc_conversation_member`、`sc_message_receipt`、`sc_user_presence`(0) | 0 |
| **跟单** | `sc_followup_case`(0) | `sc_followup_event`、`sc_followup_notification` | 0 |
| **服务工单** | `sc_service_ticket`(0) | `sc_service_reply` | 0 |
| 平台横切 | `event_log`、`outbox`、`integration_outbox`、`integration_inbox`、`saga_instance`/`saga_step`、`idempotency_key`(2)、`audit_log`(5)、`api_token`(1)、`api_rate_limit`(25) | | 小 |

### 3.2 关系主干（文本 ER）

```
org ─┬─ store ─┬─ listing ─┬─ listing_stock / listing_tier_price / listing_media
     │         │           ├─ qc_task ── qc_report
     │         │           └─ material_review ─┬─ review_reply
     │         └─ merchant_profile / merchant_kyc / merchant_credit / promotion_campaign ─ ad_event/ad_bill
     ├─ org_member ─ user ─ user_identity
     ├─ warehouse ─ location ─ stock_lot ─ stock_txn
     ├─ quote ─ sales_order ─┬─ sales_order_line
     │                       ├─ payment ─┬─ payment_split
     │                       │           └─ refund
     │                       ├─ shipment / receipt / contract
     │                       └─ settlement_line ─ settlement ─ payout
     └─ project ─ bom ─┬─ bom_line ─ match_result
                       └─ bom_upload / match_run
material ─┬─ material_attr / alias / substitute / attachment / provenance / credit / comment / review
          ├─ supplier_material / supplier_offer
          ├─ listing（多对一） / bom_line / quote_line / sales_order_line / stock_lot / stock_balance
          └─ sc_material（另一套「标准物料」：与本表重复建模，见 P1-21）

sc_enterprise ─┬─ sc_enterprise_member ─ user
               ├─ sc_enterprise_metric
               └─ sc_material_request ─┬─ sc_material_approval（无 FK）
                                       └─ sc_material_procurement（无 FK）
sc_project ─┬─ sc_project_event / sc_demand / sc_forecast / sc_shortage / sc_alternative
            ├─ sc_inventory_lot / sc_inventory_txn / sc_inspection / sc_allocation
            ├─ sc_quote ─ sc_quote_line / sc_contract / sc_bom ─ sc_bom_line
            └─ sc_production_order ─ sc_material_issue
sc_conversation ─ sc_conversation_member / sc_message ─ sc_message_receipt   （三者间无 FK）
sc_followup_case ─ sc_followup_event / sc_followup_notification              （无 FK）
sc_service_ticket ─ sc_service_reply                                          （无 FK）
```

### 3.3 三套并行建模（结构性风险）

| 概念 | 实现 A（001–004 基座） | 实现 B（016+ 供应链） | 实现 C（026/015） |
|---|---|---|---|
| 物料 | `material`（199 行，有 21 个外键引用） | `sc_material`（0 行） | `legacy_part`（25,267 行，无 FK） |
| 项目 | `project`（1） | `sc_project`（0） | — |
| BOM | `bom`/`bom_line` | `sc_bom`/`sc_bom_line` | — |
| 订单 | `sales_order`/`sales_order_line` | — | `stg_order`（迁移残留） |
| 支付 | `payment`/`payment_split`/`refund` | `sandbox_payment`/`sandbox_payment_split`/`sandbox_refund` | — |
| 库存 | `stock_txn`/`stock_balance`/`stock_lot` | `sc_inventory_lot`/`sc_inventory_txn`/`sc_allocation` | — |
| 供应商 | `supplier` | `sc_supplier` | — |
| 客户 | —（buyer 用 `org`） | `sc_customer`/`sc_contact` | — |
| 品类键 | `category`(id) + `material.category_key` | `sc_material.category`（文本） | `legacy_part.category_key`（文本） |

→ **同一业务概念至少两套表且互不关联**（无外键、无同步作业、无映射表）。当前靠 `PdoListingRepository` / `PdoSupplyChainRepository` / `PdoLegacyPartRepository` 各查各的。这是最贵的结构性债务，详见 P1-21。

---

## 4. 主键 / 唯一键 / 外键 / 级联删除风险

### 4.1 主键与唯一键

- **139 张表 100% 有主键**；无主键表 = 0（`information_schema` 校验）。粒度分两类：单列 `id BIGINT UNSIGNED AUTO_INCREMENT`（绝大多数）与业务复合主键（`stock_balance(material_id,warehouse_id,lot_id)`、`org_member(org_id,user_id)`、`role_permission(role_id,permission_id)`、`api_rate_limit(token_id,window_start)`、`idempotency_key(key,scope)`、`sc_inventory_summary(material_part,warehouse)`）。
- **非 PK 唯一键 113 个**，覆盖面较好：单号类（`order_no`/`payment_no`/`settlement_no`/`case_no`/`ticket_no`）、幂等类（`idempotency_key`、`event_key`、`sc_inventory_txn.idempotency_key`）、业务版本类（`uk_bom_version(project_id,version)`、`uk_sc_enterprise_metric(enterprise_id,metric_date)`）。
- 唯一键的**语义缺口**（重复语义无约束）：`sc_material.part_no` 是唯一但 `legacy_part.part_number` 与 `material.part_number` 之间无映射表；`sc_quote_line` 无 `(quote_id,material_part)` 唯一（同料可重复报价行）；`sc_inventory_lot` 唯一键 `(material_part,warehouse,lot_no)` **不含 `project_id`**，跨项目同料同批号会互相覆盖。

### 4.2 外键总览（160）

| 规则 | 数量 | 典型位置 |
|---|---:|---|
| `ON DELETE CASCADE` | **81** | 明细表/子表、`sc_*` 全系、`material` 的 11 个从表 |
| `NO ACTION`（默认 RESTRICT 语义） | 64 | 主数据被引用侧（`material` 10 处、`user` 9 处、`warehouse` 6 处） |
| `ON DELETE SET NULL` | 12 | `material_review`(listing/store/user)、`sc_inventory_lot`/`sc_inventory_txn`(project)、`sc_quote_line`(demand) 等 |
| `RESTRICT`（显式） | 3 | `material_comment.parent_id`、`sc_allocation.lot_id`、`sc_material_issue.lot_id` |

**被引用最多的父表**

| 父表 | 入向 FK | CASCADE | SET NULL | NO ACTION/RESTRICT |
|---|---:|---:|---:|---:|
| `material` | 21 | **11** | 0 | 10 |
| `sc_project` | 14 | **10** | 4 | 0 |
| `org` | 12 | 3 | 1 | 8 |
| `listing` | 11 | 6 | 2 | 3 |
| `user` | 11 | 1 | 1 | 9 |
| `store` | 9 | 4 | 3 | 2 |
| `sales_order` | 9 | 5 | 0 | 4 |
| `warehouse` | 7 | 1 | 0 | 6 |

### 4.3 级联删除风险（本项目禁止未确认删除）

**单条 `DELETE FROM material WHERE id=?` 会原子地连带删除：**

| 被级联删除的表 | 业务后果 |
|---|---|
| `material_alias` / `material_attachment` / `material_attr` / `material_substitute`(×2) | 附件/图纸/属性/替代料全丢 |
| `material_comment` | 买家评论（含其 `parent_id` RESTRICT 子树） |
| `material_credit` | 信用评分历史被清零 |
| `material_provenance` | **溯源记录（合规/审计证据）直接消失** |
| `material_review` → `review_reply` / `review_appeal` | 评价、商家回复、申诉（二级链） |
| `supplier_material` / `supplier_offer` | 供应商报价历史 |

**三级级联链（一次删除跨三层）**

| 链 | 影响 |
|---|---|
| `project → bom → match_run → match_result` | 删项目删掉匹配结果与报价依据 |
| `project → bom → bom_line → match_result` | 同上 |
| `listing → qc_task → qc_report` | 删提报删掉质检报告 |
| `store → promotion_campaign → ad_event/ad_bill` | 删店铺删掉广告账单（财务凭证） |
| `category → attr_def → material_attr/attr_option` | 删类目删掉属性值 |
| `material → material_review → review_reply/review_appeal` | 删物料删评价链 |

**判定**：在"删除必须人工确认 + 默认拒绝"的项目规则下，这些 CASCADE **不是便利，而是不可控的数据销毁面**。一旦仓储层出现批量删（当前 `DatabaseDeleteGuard` 只拦 SQL 文本，拦不住 ORM/存储过程/运维工具），或运维直接 `DELETE`，就会**无提示地连环删除合规数据**。

**12 个 `SET NULL` 的审计断链**：`material_review.listing_id/store_id/user_id` 被删后变 NULL → 评分无法追溯来源；`sc_inventory_txn.project_id` 变 NULL → 库存流水失去项目归属（`stock_txn` 反而没有这种风险，因为它用 NO ACTION）。

**应做的只读核查 SQL（建议加入 `DataConsistencyChecker`）**

```sql
-- 1) 任一父表被 CASCADE 的子表清单（改动前必须核对）
SELECT rc.referenced_table_name AS parent, rc.table_name AS child, rc.constraint_name
FROM information_schema.referential_constraints rc
WHERE rc.constraint_schema = 'mats_platform_next2' AND rc.delete_rule = 'CASCADE'
ORDER BY 1,2;

-- 2) 软删除是否被物理删除绕过：存在 deleted_at 的表
SELECT table_name FROM information_schema.columns
WHERE table_schema='mats_platform_next2' AND column_name='deleted_at';
-- 实测 5 张：user / material / listing / material_attachment / sc_message
```

---

## 5. 索引审计

### 5.1 总量与分布

- 505 个索引 / 762 个索引列 / 139 表 → 平均 3.6 个/表。
- **索引多于 6 个的表**：`material`(16)、`listing`(11)、`sales_order`(9)、`stock_txn`(9)、`sc_enterprise`(8)、`material_review`(7)、`payment`(7)、`match_result`(6)、`quote`(6)、`sc_allocation`(6)、`sc_inventory_lot`(6)、`sc_shortage`(6)、`user`(6)。
- 无二级索引的表仅 3 张：`api_rate_limit`、`idempotency_key`、`stg_bill`（复合主键查询足够）。

### 5.2 冗余索引（前缀被更长索引覆盖，**20 处命中，剔除 2 个全文误报后 18 个真实冗余**）

| 表 | 被覆盖索引 | 覆盖索引 | 处置建议 |
|---|---|---|---|
| `bom` | `idx_bom_project(project_id)` | `uk_bom_version(project_id,version)` | 删除（唯一键左前缀可用） |
| `project` | `idx_project_org(org_id)` | `uk_project_code(org_id,code)` | 删除 |
| `stock_balance` | `idx_balance_material(material_id)` | `PRIMARY(material_id,warehouse_id,lot_id)` | 删除 |
| `stock_txn` | `idx_txn_ref(ref_type,ref_id)` | `uk_txn_ref(ref_type,ref_id,line_no,txn_type)` | 删除 |
| `stock_txn` | `idx_txn_lot(lot_id)` | `idx_txn_lot_type_time(lot_id,txn_type,occurred_at)` | 删除 |
| `listing` | `idx_listing_category(category_id,status)` | `idx_listing_category_status_time(category_id,status,published_at)` | 删除 |
| `material` | `idx_material_lifecycle(lifecycle_status)` | `idx_material_lifecycle_category(lifecycle_status,category_id)` | 删除 |
| `material_attachment` | `idx_attachment_material(material_id,type)` | `idx_attachment_live(material_id,type,deleted_at)` | 删除 |
| `payment` | `idx_payment_order(order_id)` | `idx_payment_order_time(order_id,status,created_at)` | 删除 |
| `sc_allocation` | `idx_sc_alloc_project(project_id,status)` | `idx_sc_alloc_project_status(project_id,status,demand_id,lot_id)` | 删除 |
| `sc_bom_line` | `idx_sc_bom_line(bom_id)` | `idx_sc_bom_line_cover(bom_id,component_part,quantity_per)` | 删除 |
| `sc_demand` | `idx_sc_demand_part(material_part)` | `idx_sc_demand_material_status(material_part,status,project_id)` | 删除 |
| `sc_inventory_lot` | `idx_sc_lot_part(material_part,status)` | `idx_sc_lot_available(material_part,status,quantity,reserved,id)` | 删除 |
| `sc_message` | `idx_message_conversation(conversation_id,id)` | `idx_message_fanout(conversation_id,id,sender_user_id)`（046 新增） | 删除 |
| `sc_opportunity` | `idx_sc_opp_customer(customer_id,status)` | `idx_sc_opportunity_pipeline(customer_id,status,amount)` | 删除 |
| `sc_project_event` | `idx_sc_event_project(project_id,event_at)` | `idx_sc_event_timeline(project_id,event_at,id)` | 删除 |
| `sc_quote` | `idx_sc_quote_project(project_id,status)` | `idx_sc_quote_project_date(project_id,status,created_at)` | 删除 |
| `sc_quote_line` | `idx_sc_quote_line(quote_id)` | `idx_sc_quote_line_cover(quote_id,material_part,unit_price)` | 删除 |

> 交叉验证：`sys.schema_redundant_indexes` 对 `mats_platform_next2` 给出 20 条，与本表一致（含上述 18 + `stg_*` 的 3 条 + 2 个全文误报）。
> **全文索引不是覆盖关系**：`material.idx_material_name(name)` 不能被 `ft_material(name,description)` 替代（FULLTEXT 不支持等值/前缀范围查找），`sc_enterprise.idx_sc_enterprise_name` 同理——**这两条不删**。

**冗余的代价**：`material` 每次写入维护 16 个索引；按 50M 行目标估算，每多一个二级索引约增加 8–15% 写放大与 5–10% 缓冲池占用。18 个冗余索引是低成本可回收项（**但删索引同样受 `DATABASE-DELETE-POLICY.md` 约束：`DROP INDEX` 需人工确认 + 备份 + 回滚 SQL**）。

### 5.3 缺失索引（按真实查询路径实测）

| # | 查询路径（代码位置） | 现状（EXPLAIN） | 建议索引 |
|---|---|---|---|
| M1 | 归档：`WHERE created_at < cutoff`（`app/Data/ArchivePlanner.php` → `sales_order`/`payment`） | `type=index` 全索引扫描（无时间列左前缀） | `sales_order(created_at)`、`payment(created_at)` 或按 `created_at` 分区 |
| M2 | 归档：`stock_txn WHERE occurred_at < ?` | 同上（`idx_txn_material_time`/`idx_txn_lot_type_time` 均非 occurred_at 左前缀） | `stock_txn(occurred_at)` |
| M3 | 归档：`sc_project_event WHERE event_at < ?` | 同上 | `sc_project_event(event_at)` |
| M4 | 归档：`integration_outbox WHERE created_at < ?` | **`type=ALL` 全表扫描** | `integration_outbox(created_at)` 或 `(status,created_at)` |
| M5 | 目录页：`listing WHERE status='listed' AND deleted_at IS NULL` | **`type=ALL`（199 行全扫）** | `listing(status,deleted_at,published_at)` |
| M6 | 目录页：`material WHERE category_key=? AND deleted_at IS NULL`（`PdoCategoryCatalogRepository`） | `ref` 命中 `idx_material_category_key`，`deleted_at` 只能回表过滤 | `material(category_key,deleted_at)` |
| M7 | 审计查询：`audit_log WHERE org_id=? AND created_at>?` | **`type=ALL`** | `audit_log(org_id,created_at)` |
| M8 | 库存预测：`sc_inventory_txn WHERE txn_type='issue' AND created_at>=? GROUP BY DATE(created_at)`（`PdoInventoryForecastRepository:36`） | 走 `idx_sc_txn_lot_time(lot_id,...)`，`DATE()` 导致临时表+filesort | 生成列 `txn_date DATE AS (DATE(created_at))` + `(txn_date,txn_type)` |
| M9 | 消息未读：`sc_message` 按会话+游标读 | `Using filesort`（`idx_message_status(conversation_id,status,id)` 与排序不匹配） | 改为 `(conversation_id,id)` 覆盖（已有 `idx_message_fanout`，去掉 `status` 过滤条件中的排序依赖） |
| M10 | 分类页排序：`ORDER BY s.rating DESC, l.price ASC` | `Using temporary; Using filesort` | `listing(category_id,status,price)`（排序仍跨表，需改为冗余 `store_rating` 或应用层缓存） |
| M11 | 幂等/事务查询 `txnExists()`（`sc_inventory_txn`） | 已有 `uk_sc_txn_idem` ✔ | 无需 |
| M12 | 外键列 | **160/160 全部被某个索引左前缀覆盖**（MySQL 自动建索引）✔ | 无缺失，但自动索引命名不规范（见 P2-11） |

### 5.4 索引设计问题

- `idx_sc_lot_available(material_part,status,quantity,reserved,id)` 把 `id` 显式写进二级索引——InnoDB 二级索引本就隐含 PK，**多余**；且 5 列宽索引对写放大明显。
- **所有含时间列的索引都以业务维度开头**（`(material_id,occurred_at)`、`(lot_id,created_at)`、`(buyer_org_id,status,created_at)`），因此**所有按时间归档/分区的查询都无法用 range**——这正是 §9 归档方案落不了地的根因。
- 空表统计信息使优化器选择异常（实测 `rows=1`），`ANALYZE TABLE` 已在 027/031 执行过，但**数据量太小时 EXPLAIN 不可作为最终依据**（`tests/db-optimization.php` 仅断言"用了索引"，并不能证明高效）。

---

## 6. 字段与类型审计

### 6.1 大字段

| 列 | 类型 | 风险 |
|---|---|---|
| `material.description` | `TEXT` | 列表页 `all()` 与详情页 `find()` 都取 `m.description`（`PdoListingRepository.php:16-17,35-36`）→ 大字段进热点列表查询 |
| `listing.description` | `TEXT` | 目录/详情展示，列表查询未裁剪（当前无索引覆盖，需回表） |
| `store.description` / `merchant_profile.description` | `TEXT` | |
| `sc_message.body` / `sc_service_reply.body` / `sc_service_ticket.description` | `TEXT` | 消息/工单列表若 `SELECT *` 会带来全部正文（`PdoMessagingRepository` 有 `SELECT *` 风险点） |
| `stg_order.status` / `stg_order.remark` | `TEXT` | 迁移残留表用 TEXT 存状态，**无法索引** |

建议：热点列表查询显式列裁剪（已有部分实现），`description` 拆到 `material_doc`/`listing_doc` 附随表，或加 `description_excerpt VARCHAR(300)` 供列表用。

### 6.2 JSON（23 列）

`api_token.scopes_json`、`audit_log.before_json/after_json`、`bom_upload.mapping/errors`、`credit_event.metadata`、`event_log.payload`、`idempotency_key.response`、`integration_outbox.payload`、`listing.certifications`、`match_run.stats`、`material.attributes_summary`、`material_provenance.certifications/metadata`、`material_review.images`、`merchant_kyc.documents`、`qc_report.items/photos`、`saga_instance.payload`、`sc_project.metadata`、`sc_project_event.payload`、`user_identity.meta`、`verification.files`。

问题：
- **无 JSON Schema 校验、无生成列索引**。`material.attributes_summary` 是物料检索的核心（`PdoCategoryCatalogRepository` 把它 `json_decode` 后塞进返回体），但**无法按属性过滤/排序**（电阻值、封装、精度都埋在 JSON 里）。
- `audit_log.before_json/after_json` 保存全行快照 → 单行可达数十 KB，审计表会膨胀；建议只存 diff 或压缩（`JSON` 存在 `utf8mb4_bin` 下不压缩，需 `ROW_FORMAT=COMPRESSED`/表压缩策略）。
- `integration_outbox.payload` 与 `saga_instance.payload` 是**消息正文**，与事件表 `event_log.payload` 重复存储。

建议 SQL（只读评估，执行需确认）：

```sql
-- 哪些 JSON 列体积最大（评估拆分/压缩必要性）
SELECT table_name, column_name,
       ROUND(SUM(CHAR_LENGTH(CAST(`payload` AS CHAR)))/1024/1024,2) AS mb
FROM event_log GROUP BY 1,2;
-- 生成列 + 索引（示例：按封装过滤物料属性）
ALTER TABLE material
  ADD COLUMN package_key VARCHAR(64)
    GENERATED ALWAYS AS (JSON_UNQUOTE(JSON_EXTRACT(attributes_summary,'$.package'))) VIRTUAL,
  ADD KEY idx_material_package_key (package_key);
```

### 6.3 枚举（156 列）与 CHECK（14）

- 枚举是**schema 内硬编码状态机**：`listing.status`(8 值)、`sales_order.status`(8)、`settlement.status`(6)、`payment.status`(6)、`sc_followup_case.stage`(8)、`sc_service_ticket.status`(5)、`stock_txn.txn_type`(11)…… 好处是强校验，代价是**加状态必须 DDL**（需要停机窗口/在线 DDL），且跨表状态码没有任何字典表统一。
- 只有 14 个 CHECK，且集中在小范围。**缺失的关键 CHECK**：
  - `sc_inventory_lot`：无 `reserved <= quantity`、无 `quantity >= 0`（`stock_balance` 有，`sc_inventory_lot` 没有）
  - `sales_order`：无 `total = subtotal + tax + shipping - discount`、无 `paid_amount >= 0`、`refund_amount <= paid_amount`
  - `settlement`：无 `net_amount = gross - commission - service_fee - refund`
  - `sc_enterprise_metric`：无 `response_rate BETWEEN 0 AND 100`
  - `payment`：无 `amount > 0`

```sql
-- 建议（MySQL 8.0.28 支持 CHECK 且已强制）：
ALTER TABLE sc_inventory_lot
  ADD CONSTRAINT chk_sc_lot_qty CHECK (quantity >= 0 AND reserved >= 0 AND reserved <= quantity);
ALTER TABLE sales_order
  ADD CONSTRAINT chk_order_total CHECK (ABS(total-(subtotal+tax+shipping-discount)) < 0.01),
  ADD CONSTRAINT chk_order_paid CHECK (paid_amount >= 0 AND refund_amount >= 0 AND refund_amount <= paid_amount);
ALTER TABLE settlement
  ADD CONSTRAINT chk_settle_net CHECK (ABS(net_amount-(gross_amount-commission-service_fee-refund_amount)) < 0.01);
```
> 注意：加 CHECK 前必须先在**备份副本**上跑一遍存量校验（当前数据为空，是最好时机）；存量违规会让 `ALTER` 失败，必须先修数据。

### 6.4 金额/数量精度（147 列，17 种精度）

| 精度 | 列数 | 位置 |
|---|---:|---|
| `DECIMAL(18,4)` | 112 | 主流 ✔（数量/单价/金额统一 4 位） |
| `DECIMAL(5,2)` | 7 | 税率、置信度 |
| `DECIMAL(3,2)` | 7 | 评分 |
| `DECIMAL(4,2)` / `(6,3)` / `(18,2)` / `(18,6)` / `(8,4)` / `(5,4)` / `(6,4)` | 18 | 各种评分/废品率/精度 |
| `DECIMAL(65,10)`、`(40,2)`、`(20,2)`、`(19,4)`、`(12,2)`、`(8,6)`、`(10,7)` | 10 | **全部来自 `stg_*` 残留表与视图推导**（`stg_constitute.amount/price` 为 `(65,10)`） |

问题：
- `DECIMAL(65,10)` 是 MySQL 最大精度，任何 SUM/乘法极易溢出或触发隐式转换；`stg_constitute` 已无数据但不该留在业务库。
- 金额 `(18,4)` 与 `(18,2)` 混用（`merchant_kyc.deposit_amount`、`sc_enterprise_metric.gmv`、`(20,2)` 在 stg）→ 跨表 SUM 精度不一致。
- 建议：金额统一 `DECIMAL(18,2)`（人民币分位）或统一 `(18,4)` 并在应用层四舍五入；数量统一 `(18,4)`；比率统一 `(9,6)`。

### 6.5 时间精度与审计列

| 项 | 实测 | 结论 |
|---|---|---|
| `DATETIME(3)` | 215 列 | ✔ 全链路毫秒对齐 |
| `DATETIME(0)` | **8 列，全在 `stg_materiel/stg_bill/stg_constitute/stg_order`** | 迁移残留表，导出时精度丢失 |
| `DATE` | 22 列 | 账期/计划日期 ✔ |
| `TIMESTAMP` / `TIME` | 0 | ✔ 不用 TIMESTAMP（避免 2038/时区隐式转换） |
| 时区 | 全部 `DATETIME(3)` naive，无 `TIMESTAMP` | ✔ 但**应用层必须统一 Asia/Shanghai**；`PdoOrderRepository` 写 `date('c')`（含 `+08:00`）进 `DATETIME` 列 → **隐式转换/截断风险**（dev 表） |
| 缺 `created_at` | **42 张表**（含 4 张 `stg_*`，业务表 38 张） | 无法做增量同步/审计/归档 |
| 有 `created_at` 无 `updated_at` | 53 张表 | 无法做增量抽取与乐观并发 |
| 软删除列 | 仅 5 张：`user`、`material`、`listing`、`material_attachment`、`sc_message` | `org`/`store`/`supplier`/`sc_enterprise`/`sc_project`/`sales_order` **无软删**，与 CASCADE 组合后不可恢复 |

```sql
-- 快速审计列缺口（可直接加入巡检）
SELECT t.table_name
FROM information_schema.tables t
WHERE t.table_schema='mats_platform_next2' AND t.table_type='BASE TABLE'
  AND NOT EXISTS (SELECT 1 FROM information_schema.columns c
                  WHERE c.table_schema=t.table_schema AND c.table_name=t.table_name
                    AND c.column_name='updated_at')
ORDER BY 1;
```

---

## 7. 迁移审计

### 7.1 文件与顺序

- **两段式目录**：基座 `001_master`…`006_seed` 只在 `database/generated/mats_platform_next2/`；增量 `007`–`046` 在 `database/` 根目录。`030` 是 `.cnf` 不是 SQL（编号被占用）。
- **顺序依赖真实存在**：`007` 依赖 `material/listings/org/store`（001–003）；`027/031/038` 依赖 `sales_order/payment/settlement/stock_txn/material/listing`（004/002/003）；`040–046` 依赖 `sc_enterprise/sc_project` 等。执行器 `bin/migration-run.php` 用**硬编码排序数组**只认 001–006，**不覆盖 007–046**（增量靠人工按序 `mysql < file`）。

### 7.2 幂等性矩阵（实测每个文件）

| 文件 | 语句类型 | 幂等 | 重跑后果 |
|---|---|---|---|
| 001–006（generated） | `CREATE TABLE IF NOT EXISTS` + `INSERT ... ON DUPLICATE/IGNORE` | ✅ | 可重跑（005/005b 例外，见下） |
| 005_migration_legacy | 含 `DROP TABLE IF EXISTS stg_materiel` + `ON DUPLICATE KEY UPDATE on_hand=VALUES(on_hand)` | ❌ | **删 staging 表 + 覆盖库存余额** |
| 005b_migration_templates | 3× `DROP TABLE IF EXISTS stg_*` + 覆盖式余额 | ❌ | 同上 |
| 007/008/009/011/013/015/016–026/032/035–037/040/041/043/044/045 | `CREATE TABLE IF NOT EXISTS` | ✅ | 幂等 |
| 010_material_image | `ALTER TABLE ... ADD COLUMN/KEY` ×2 | ❌ | `Duplicate column name` 中断 |
| 012_commission_version | `ALTER TABLE ... ADD COLUMN ×3 + ADD UNIQUE` | ❌ | 同上 |
| 014_category_catalog | `ALTER TABLE material ADD COLUMN ×2 + ADD KEY ×2` | ❌ | 同上 |
| 027_db_optimization_indexes | `CREATE INDEX ×12` | ❌ | `Duplicate key name` 中断 |
| 028_db_summary_views | `CREATE TABLE IF NOT EXISTS` + `CREATE OR REPLACE VIEW` + `CREATE EVENT IF NOT EXISTS`（体内 `REPLACE INTO`） | ⚠️ DDL 幂等，但**事件体 REPLACE 属删除语义** | 可重跑，但每 5 分钟删+插汇总行 |
| 031_second_index_batch | `CREATE INDEX ×6` | ❌ | 中断 |
| 033_commercial_fallback | `ALTER TABLE ADD FULLTEXT` | ❌ | 中断 |
| 034_finance_scope | `ALTER TABLE ADD COLUMN` + `CREATE INDEX` | ❌ | 中断 |
| 038_query_indexes | `CREATE INDEX ×3` | ❌ | 中断 |
| 039_lead_model | `ALTER TABLE ADD COLUMN ×6` + `CREATE INDEX` | ❌ | 中断 |
| 042_message_management | `ALTER TABLE ... ADD COLUMN ×8 + ADD KEY` | ❌ | 中断 |
| 046_realtime_presence | `CREATE TABLE IF NOT EXISTS` + `CREATE INDEX ×4` | 部分 ❌ | `CREATE TABLE` 幂等，`CREATE INDEX` 中断 |

**结论**：**11 个文件不可重放**（010/012/014/027/031/033/034/038/039/042/046）。当前库中这些对象**全部已存在**（逐项校验 `idx_sc_lot_available`…`idx_opportunity_source`、`commission_rule.rule_key`、`material.category_key`、`sc_enterprise.org_id`、`sc_message.status`、`sc_bill`…全部 PRESENT），所以"再跑一遍"= 立即报错停机。危险不在"跑错"，在**新环境重建时没人知道该跳到哪一步**。

### 7.3 无迁移账本（核心缺陷）

- 全库**没有 `schema_migrations` / `schema_version` / `flyway_schema_history` 类表**（139 张表逐名核对）。
- `MigrationRunner::plan()` 已经算了每个文件的 `sha256`（`app/Domain/MigrationRunner.php:50`），但**没有落库**，只在 dry-run 输出里用一次 → 白算。
- 因此"当前是第几版"只能靠对象存在性反推（本次审计即如此）。任一环境漂移都无法检测。

建议（新建表，不涉及删除）：

```sql
CREATE TABLE IF NOT EXISTS schema_migrations (
  version     VARCHAR(64)  NOT NULL COMMENT '文件名前缀，如 046',
  filename    VARCHAR(191) NOT NULL,
  checksum    CHAR(64)     NOT NULL COMMENT 'sha256(rewrite 后 SQL)',
  applied_at  DATETIME(3)  NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  applied_by  VARCHAR(120) NOT NULL,
  duration_ms INT UNSIGNED NOT NULL DEFAULT 0,
  success     TINYINT(1)   NOT NULL DEFAULT 1,
  error       VARCHAR(500) NULL,
  PRIMARY KEY (version),
  UNIQUE KEY uk_schema_migrations_file (filename)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='迁移版本账本';
```

### 7.4 幂等写法模板（替代裸 ALTER/CREATE INDEX）

```sql
-- 幂等加列（MySQL 8.0 不支持 ADD COLUMN IF NOT EXISTS）
SET @has := (SELECT COUNT(*) FROM information_schema.columns
             WHERE table_schema=DATABASE() AND table_name='commission_rule' AND column_name='rule_key');
SET @sql := IF(@has=0,
  'ALTER TABLE commission_rule ADD COLUMN rule_key VARCHAR(64) NOT NULL DEFAULT ''default'' AFTER id',
  'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- 幂等加索引
SET @has := (SELECT COUNT(*) FROM information_schema.statistics
             WHERE table_schema=DATABASE() AND table_name='sc_inventory_lot' AND index_name='idx_sc_lot_available');
SET @sql := IF(@has=0, 'CREATE INDEX idx_sc_lot_available ON sc_inventory_lot (material_part,status,quantity,reserved)', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
```

### 7.5 回滚

- **当前没有回滚脚本**：所有增量迁移都是"只加不减"，理论可回滚的点包括删除索引/列/表，但按 `DATABASE-DELETE-POLICY.md` 全部需要人工确认，因此**实际回滚策略 = 恢复备份 + 配置回指**（`docs/MIGRATION.md:51-56`、`docs/ROLLBACK.md`）。
- `005/005b` 的 `DROP TABLE IF EXISTS stg_*` 使"重跑迁移"本身成为破坏性动作，**与回滚策略矛盾**。
- 建议：每个增量迁移文件同时产出 `046_xxx.rollback.sql`（只含 `DROP INDEX`/`DROP COLUMN` 注释版本，默认不执行），并在 `schema_migrations` 记录 `success/error`。

---

## 8. 数据一致性与租户隔离

### 8.1 现有检查的表现（`app/Data/DataConsistencyChecker.php`）

| 检查 | 本次实测 | 说明 |
|---|---|---|
| 库存 `reserved > quantity` / 负数 | 0 | `sc_inventory_lot` 仅 1 行 |
| 库存流水孤儿 | 0 | `sc_inventory_txn` 4 行均有 lot |
| `sales_order` 金额不守恒 | 0 | **表 0 行，检查无意义** |
| 订单超付/超退 | 0 | 同上 |
| `paid_amount` 与支付流水不一致 | 0 | 同上 |
| 结算净额不守恒 | 0 | 同上 |
| outbox failed / 长时间 processing | 0 | 空表 |
| inbox 长时间 processing | 0 | 空表 |

**其他只读核查（本次结果）**

| 核查 | 结果 |
|---|---|
| `listing.quantity` 合计 vs `listing_stock.qty` 合计 | **395,692 vs 0；199/199 条不一致**（`listing_stock` 全空） |
| `sc_inventory_lot.quantity` vs `sc_inventory_txn` 合计 | 0 差异（1 个批次） |
| `stock_balance.on_hand` vs `stock_txn` 合计 | 0 差异（都是空表） |
| `ledger_entry` 借/贷平衡 | 0（空表） |
| `settlement_line` 合计 vs `settlement.net_amount` | 0（空表） |
| `material (brand_id,part_number,package_id)` 业务唯一 | 0 重复 ✔ |
| `listing.material_id` 孤儿 | 0 ✔ |
| `sandbox_payment.order_no` 是否存在于 `sales_order` | **1/1 孤儿**（`sandbox_payment` 无 `order_id` 外键，只有文本 `order_no`） |
| `listing.category_id` vs `material.category_id` 一致 | 0 不一致 ✔ |
| `material.legacy_id` 回填 | 0 条（旧库 0 行，迁移未产生数据） |

→ **结论**：现有"数据一致"绿灯**不覆盖真正有数据的路径**（listing↔库存、legacy_part↔category、sandbox↔order、JSON 属性）。`tests/data-consistency.php` 只跑 SQLite 内存库，`tests/db-optimization.php` 的空表断言也无法暴露这些。

### 8.2 建议补充的一致性检查（只读 SQL，可直接并入 `DataConsistencyChecker`）

```sql
-- C1 提报可售量与批次库存双轨
SELECT COUNT(*) FROM listing l
LEFT JOIN (SELECT listing_id, SUM(qty) q FROM listing_stock GROUP BY listing_id) s ON s.listing_id=l.id
WHERE ABS(l.quantity - COALESCE(s.q,0)) > 0.0001;            -- 实测 199

-- C2 无仓位的可售提报
SELECT COUNT(*) FROM listing WHERE warehouse_id IS NULL AND status='listed';  -- 实测 192

-- C3 沙箱支付缺订单（无 FK，只能靠业务键）
SELECT COUNT(*) FROM sandbox_payment p
LEFT JOIN sales_order o ON o.order_no=p.order_no WHERE o.id IS NULL;         -- 实测 1

-- C4 批次维度超预留（sc_inventory_lot 无 CHECK）
SELECT COUNT(*) FROM sc_inventory_lot WHERE reserved > quantity OR quantity < 0 OR reserved < 0;

-- C5 总账分录不平衡
SELECT COUNT(*) FROM (SELECT entry_no FROM ledger_entry GROUP BY entry_no
                      HAVING ABS(SUM(debit)-SUM(credit)) > 0.0001) x;

-- C6 幂等键重复消费（inbox 卡死）
SELECT COUNT(*) FROM integration_inbox
WHERE status='processing' AND created_at < DATE_SUB(NOW(), INTERVAL 10 MINUTE);
```

### 8.3 租户隔离字段覆盖

| 租户键 | 出现表数 | 覆盖的核心域 | **未覆盖的核心表** |
|---|---:|---|---|
| `org_id` | 9 | org/org_member/store/warehouse/project/quote/sales_order/address/verification | `material`、`listing`、`stock_*`、`settlement`、`payment` |
| `enterprise_id` | 6 | sc_enterprise、enterprise_member/metric、sc_material_request、sc_inventory_policy、sc_followup_case、sc_service_ticket | `sc_project`、`sc_demand`、`sc_material` |
| `store_id` | 10 | store、listing、sales_order、merchant_*、promotion_campaign、review 相关 | — |
| `seller_org_id` / `buyer_org_id` | 3 / 1 | sales_order、settlement、order_split | `payment`、`refund`、`invoice` 只能经 order 间接归属 |
| `user_id` 类 | 13 | 用户侧 | `payment`/`settlement` 无操作人（只有 `operator_id` 在 `stock_txn`） |

**关键缺口**

1. **`TenantGuard` 的 `tenant_id` 列不存在**（`app/Data/TenantGuard.php:44-48`；`docs/TENANT-ISOLATION.md` 也照抄了该行为）。任何接入 `guardSql()` 的查询都会 `SQLSTATE 42S22 Unknown column 'tenant_id'`。
2. **库存三表无租户维度**：`stock_txn`/`stock_balance`/`stock_lot` 只有 `material_id/warehouse_id/lot_id`；租户归属只能是 `warehouse.org_id`（且 `warehouse` 已有 3 行，其中平台仓 `org_id` 为 NULL）。**多租户下无法做行级隔离**，只能靠"一个租户一个库"或全链路 `warehouse` 间接过滤。
3. **`legacy_part` 完全没有租户/归属列**（公共目录，可接受，但需显式声明为"公共只读数据"）。
4. **`sc_material_request` 查询未按 `enterprise_id` 过滤**：`PdoEnterpriseMaterialRepository::requests()`（第 32–40 行）与 `procurements()`（第 105–108 行）**返回全平台数据**。这是当前代码里的**跨租户数据暴露**（不是 SQL 注入，是缺 WHERE）。
5. **`sc_project`/`sc_demand` 等 016 系表无 `enterprise_id`**，只有 `project_id` 链式归属；查项目列表 `SELECT * FROM sc_project ORDER BY id DESC`（`PdoSupplyChainRepository:197`）**没有租户过滤**。

**建议（不扩大范围的最小改动）**

```sql
-- 方案 A：显式租户列（推荐，改动可控）
ALTER TABLE stock_txn      ADD COLUMN org_id BIGINT UNSIGNED NULL AFTER id,
                           ADD KEY idx_txn_org_time (org_id, occurred_at);
ALTER TABLE stock_balance  ADD COLUMN org_id BIGINT UNSIGNED NULL AFTER material_id;
ALTER TABLE stock_lot      ADD COLUMN org_id BIGINT UNSIGNED NULL AFTER id;
-- 回填：UPDATE ... JOIN warehouse w ON w.id=warehouse_id SET org_id=w.org_id;（写操作，需窗口+确认）

-- 方案 B：在 §10 的仓储层强制注入 warehouse.org_id 过滤（不改表）
SELECT t.* FROM stock_txn t JOIN warehouse w ON w.id=t.warehouse_id WHERE w.org_id=?;
```

---

## 9. 归档 / 分区 / 冷热 / 预测表设计合理性

### 9.1 现状

| 组件 | 位置 | 结论 |
|---|---|---|
| `ArchivePlanner` | `app/Data/ArchivePlanner.php` | 白名单 5 表：`sales_order`/`payment`/`stock_txn`/`sc_project_event`/`integration_outbox`；只生成 `CREATE TABLE LIKE` + `INSERT SELECT` + `DELETE`，`executed=false` ✔ 符合"不自动删" |
| `DataTierPlanner` | `app/Data/DataTierPlanner.php` | 同 5 表白名单，hot=30d / warm=365d，硬编码 |
| `bin/archive-plan.php` / `bin/tier-report.php` | | 只读输出 |
| 分区 | 无 | 0 张分区表 |
| 汇总表 | `sc_inventory_summary` + 事件 | 每 5 分钟 `REPLACE INTO ... SELECT SUM(...) GROUP BY` |
| 预测表 | `sc_forecast`(2)、`sc_inventory_forecast`(0) | 见 §9.3 |

### 9.2 合理性问题（逐条）

1. **归档 SQL 会被外键直接拦死**：`ArchivePlanner` 生成 `DELETE FROM sales_order WHERE created_at < ?`，但 `sales_order` 被 9 个外键引用（`sales_order_line`/`payment`/`refund`/`shipment`/`receipt`/`contract`/`order_split`/`settlement_line`/`invoice`），其中 `sales_order_line`(CASCADE)、`order_split`(CASCADE)、`shipment`(CASCADE)、`receipt`(CASCADE)、`contract`(CASCADE) 会级联删除，`payment`/`refund`/`invoice`/`settlement_line`(NO ACTION) **直接报错**。→ **下单归档永远不可能按现在的 SQL 成功**。
2. **`CREATE TABLE LIKE` 不带外键**（MySQL 语义），归档表 `archive_sales_order` 没有外键也没有注释/分区，后续再归档 `payment` 时关联断裂。
3. **归档查询无索引**（§5.3 M1–M4）：`WHERE created_at < ?` 走全索引扫描/全表扫描，25k 行无感，5,000 万行时会拖垮主库。
4. **白名单过窄**：真正的时序大表 `stock_txn`、`payment`、`event_log`、`audit_log`、`settlement_line`、`sc_inventory_txn`、`sc_message`、`sc_service_reply`、`sc_followup_event` 只覆盖了 3 张，`audit_log`/`event_log`/`sc_message` 完全没进分层。
5. **没有分区键评估**：若按时间分区，MySQL 要求**分区键必须是所有唯一键的一部分** → 现有 `PRIMARY KEY(id)`、`uk_order_no(order_no)` 都要改成 `(id, created_at)`、`(order_no, created_at)`，这是一次大改（P2-17）。
6. **`integration_outbox` 的归档时机不对**：正确做法是 `published` 后 7–30 天按 `status+created_at` 删除，而不是按 `created_at` 无差别归档（未投递事件必须保留）。

### 9.3 预测/汇总表设计（就事论事）

| 表 | 设计 | 问题 |
|---|---|---|
| `sc_forecast` | 唯一键 `(project_id, material_part, period)`，`period CHAR(7)` | ✅ 维度合理（项目×物料×期间）；❌ `period` 无格式约束（可写 `'2026-1'`/`'abc'`），建议 `CHAR(7)` + CHECK `REGEXP '^[0-9]{4}-(0[1-9]\|1[0-2])$'` 或改 `DATE` 存月初；❌ 无 `version`/`generated_at`，重算即覆盖，**没有预测版本历史**，无法做预测准确率复盘 |
| `sc_inventory_forecast` | 唯一键 `(material_part, warehouse, horizon_days)` | ❌ **同一 horizon 重算覆盖**（无 `generated_at`/`version`），无法回溯"上周预测 vs 实际"；建议加 `snapshot_date DATE` 进唯一键 |
| `sc_inventory_policy` | 唯一键 `(material_part, warehouse, enterprise_id)` | ⚠️ `enterprise_id` 可 NULL，MySQL 唯一键对 NULL 不去重 → **同一物料+仓可插入多条 NULL 策略**；建议 `enterprise_id NOT NULL DEFAULT 0` |
| `sc_inventory_summary` | 主键 `(material_part, warehouse)` + 视图/事件 | ⚠️ 用 `REPLACE INTO` 刷新 = 删行+插行（触发级联无，但 binlog/undo 放大、行锁升级）；❌ 全表 `GROUP BY` 每 5 分钟一次，**O(n) 固定成本**；建议改增量刷新（按 `updated_at` 水位）或 `INSERT ... ON DUPLICATE KEY UPDATE`（不删行） |
| `sc_enterprise_metric` | 唯一键 `(enterprise_id, metric_date)` | ✅ 日粒度汇总合理；❌ 无 `updated_at`（只有 `created_at`），无法判断重算时间 |
| `credit_event` / `material_credit` / `merchant_credit` | 事件表 + 聚合表 | ✅ 模式正确（事件溯源）；❌ 聚合重算无幂等键，重复消费会累加（依赖 inbox 去重，而 inbox 会卡死 → §P0-07） |

**预测表最小改造建议**

```sql
ALTER TABLE sc_inventory_forecast
  DROP INDEX uk_inventory_forecast,                    -- 需人工确认
  ADD COLUMN snapshot_date DATE NOT NULL DEFAULT (CURRENT_DATE),
  ADD UNIQUE KEY uk_inventory_forecast_snap (material_part, warehouse, horizon_days, snapshot_date),
  ADD KEY idx_inventory_forecast_snap (snapshot_date, material_part);
```

---

## 10. P0 / P1 / P2 数据库优化清单

> **执行约定**：P0 涉及数据正确性/安全/迁移，需立即排期但**仍须人工确认**；P1 是性能与规模化前置项；P2 是卫生与可维护性。每条标注"证据 → SQL/动作 → 影响"。涉及 `DROP`/`DELETE` 的条目一律先备份、先给回滚 SQL、再走 `docs/DATABASE-DELETE-POLICY.md` 流程。

### 10.1 P0（14 条：正确性 / 数据安全 / 迁移可重复）

**P0-01 迁移脚本内含 DROP，违反删除确认策略**
证据：`database/generated/mats_platform_next2/005_migration_legacy.sql:47`（`DROP TABLE IF EXISTS stg_materiel`）、`005b_migration_templates.sql:19,44,76`（`DROP TABLE IF EXISTS stg_bill/stg_constitute/stg_order`）；`tests/database-delete-policy.php` 明确把 `DROP TABLE` 判为 `HUMAN_CONFIRMATION`。
动作：改为 `CREATE TABLE IF NOT EXISTS stg_*` + 唯一键 + `INSERT ... ON DUPLICATE KEY UPDATE`（不删表）；staging 数据清空改为"人工确认 + 备份"的独立脚本。
影响：迁移变成可重复、无破坏；否则任何一次"重跑迁移"都会在无人确认的情况下删表。

**P0-02 无迁移账本 + 11 个非幂等文件**
证据：全库无 `schema_migrations`；`010/012/014/027/031/033/034/038/039/042/046` 出现裸 `ALTER TABLE ADD COLUMN` / `CREATE INDEX`。当前这些对象全部已存在（`idx_sc_lot_available`…`idx_opportunity_source` 均 PRESENT）。
动作：建 `schema_migrations`（§7.3）+ 迁移器写入 `version/checksum/applied_at`；把 11 个文件改成"存在即跳过"模板（§7.4）。
影响：新环境可重复构建；漂移可检测；避免"跑到 010 报错停半途"。

**P0-03 库存预留非原子 → 可超预留**
证据：`app/Repository/PdoSupplyChainRepository.php:100-119`（`reserve`）与 `:368-405`（`autoAllocate`）：先 PHP 判断 `quantity-reserved < qty`，再 `UPDATE sc_inventory_lot SET reserved=reserved+? WHERE id=?`，**无 `quantity-reserved>=?` 守卫、无 `FOR UPDATE`**；`sc_inventory_lot` 无 CHECK。
动作：
```sql
-- 原子预留（rowCount=1 才算成功）
UPDATE sc_inventory_lot
SET reserved = reserved + :qty
WHERE id = :lot AND status='available' AND quantity - reserved >= :qty;
-- 或先 SELECT ... FOR UPDATE 再校验
```
影响：消除并发超卖/超预留；不引入新锁竞争（条件更新 = 行锁，粒度最小）。

**P0-04 可售库存双轨（listing.quantity 无批次支撑）**
证据：`listing.quantity` 合计 395,692，`listing_stock` 0 行，199/199 不一致；`PdoListingRepository` 直接展示 `l.quantity`。
动作：明确单一事实来源——(a) `listing_stock` 为真源，`listing.quantity` 降级为缓存并在写入时机同事务更新；或 (b) 声明 `listing.quantity` 为"展示快照"，在页面标注并加"库存以订单确认为准"。短期加 C1 巡检（§8.2）。
影响：避免超卖与页面虚假库存；这是上架/下单闭环的前置条件。

**P0-05 CASCADE 删除面不可控（material 11 / sc_project 10 / 三级链）**
证据：§4.3 表格与级联链查询；`material` 入向 21 个 FK 中 11 个 CASCADE（含 `material_provenance`/`material_review`/`material_credit`）。
动作：把"合规/审计类"从表改为 `ON DELETE RESTRICT`（`material_provenance`、`material_review`、`material_credit`、`material_comment`）；业务上**一律软删**（`material.deleted_at`/`listing.deleted_at` 已存在，`org`/`store`/`supplier`/`sc_project` 需补 `deleted_at`）。DDL 变更需重建外键（`ALTER TABLE ... DROP FOREIGN KEY` 属需确认动作）。
影响：把"删一条物料=删评论+信用+溯源"变成"删不动，必须显式处理"；符合项目删除策略。

**P0-06 outbox 失败事件永不重试 + 领取非原子**
证据：`app/Repository/OutboxRepository.php:57-62` `markFailed` 置 `status='failed'`；`:30` `claim` 只查 `status='pending'` → failed 不会再被捞；`:28-49` 先 SELECT 再逐条 UPDATE（无 `SKIP LOCKED`）。
动作：
```sql
-- 原子领取（MySQL 8.0 支持 SKIP LOCKED）
UPDATE integration_outbox
SET status='processing', attempts=attempts+1
WHERE status IN ('pending','failed') AND available_at <= NOW()
ORDER BY available_at, id LIMIT 20;   -- 再用 SELECT 取自己领到的行
```
影响：失败事件进入重试；多 worker 不重复领取。

**P0-07 inbox `processing` 无租约 → 事件永久卡死**
证据：`app/Repository/IdempotentConsumer.php:21-25` 一旦 `processing` 直接返回 `false`（视为"已处理"），无超时回收；`uk_inbox_consumer_event` 阻止重插。
动作：加 `lease_until DATETIME(3)`，`consume` 时 `UPDATE ... SET lease_until=DATE_ADD(NOW(3), INTERVAL 60 SECOND) WHERE status='processing' AND lease_until < NOW(3)` 允许接管；巡检至少告警（C6）。
影响：崩溃/超时后事件可恢复，而不是静默丢失。

**P0-08 迁移用 `ON DUPLICATE KEY UPDATE` 覆盖库存余额**
证据：`005_migration_legacy.sql:147-151`、`005b:149-153`：`INSERT INTO stock_balance ... ON DUPLICATE KEY UPDATE on_hand=VALUES(on_hand)` —— 用全量重算覆盖线上余额。
动作：迁移期只允许在空库/影子库执行；生产化后改为"只插入缺失行 + 差异报告"，禁止覆盖已有余额。
影响：防止迁移重跑把在途库存改错。

**P0-09 订单↔支付↔结算缺强约束，沙箱支付已出现孤儿**
证据：`sales_order` 冗余 `total/paid_amount/refund_amount` 无 CHECK/触发器；`payment` 有 `fk_payment_order`（NO ACTION）但 `sandbox_payment` **只有 `order_no` 文本**；实测 `sandbox_payment` 1/1 孤儿。
动作：加 §6.3 的 CHECK；`sandbox_payment` 增 `order_id BIGINT UNSIGNED NULL` + 回填 + `FOREIGN KEY ... REFERENCES sales_order(id)`（回填 SQL 先跑差异报告）；订单金额以"支付流水聚合"为准做每日对账（已有 `ReconciliationService`）。
影响：金额不守恒、孤儿支付在数据层不可再发生。

**P0-10 数据库账号特权过大 + 弱口令入库**
证据：`SHOW GRANTS` → `ALL PRIVILEGES ... WITH GRANT OPTION`（含 `SUPER/FILE/SHUTDOWN/DROP`）于 `*.*`，`mysql_native_password`；`docs/DB-STATUS.md` 明文记录 `DB_USER/DB_PASS`；另有 `EE@%` 同插件账号。
动作：按 `database/029_db_security_grants.sql` 模板创建 `mats_app`（仅 DML）、`mats_ro`（仅 SELECT）、`mats_migrator`（限窗口/网段 DDL）；轮换口令并**从文档移除明文**；禁用 `patent@%` 远程（需确认后执行，属高影响变更）。
影响：即使应用被注入，攻击面从"整实例"降为"单库 DML"。

**P0-11 定时事件用 `REPLACE INTO` 全表重算（既属删除语义又是 O(n) 热点）**
证据：`028_db_summary_views.sql:30-39`：`CREATE EVENT ... EVERY 5 MINUTE DO REPLACE INTO sc_inventory_summary ... SELECT ... FROM sc_inventory_lot GROUP BY material_part, warehouse`；EXPLAIN 显示该 SELECT 走全索引扫描。`REPLACE INTO` 在 `tests/database-delete-policy.php` 中被判定为需要人工确认的删除类语句。
动作：改 `INSERT ... ON DUPLICATE KEY UPDATE`（不删行）；刷新改增量（`WHERE updated_at >= 上次水位`）；长表用单独作业/消息队列而非 MySQL event。
影响：消除"每 5 分钟删插一遍汇总表"的写放大与策略冲突；50M 行时不会周期性抖动。

**P0-12 软删除覆盖不全，物理删除仍可达**
证据：仅 5 表有 `deleted_at`（`user/material/listing/material_attachment/sc_message`）；`org/store/supplier/sc_enterprise/sc_project/sales_order` 无软删，却都有 CASCADE 子表。
动作：关键主数据补 `deleted_at` + 查询统一 `AND deleted_at IS NULL`；写入口禁止 `DELETE`（`DatabaseDeleteGuard` 已存在，建议接入仓储层白名单校验）。
影响：审计与合规可追溯；删除策略可执行。

**P0-13 库存表无租户维度，多租户隔离不可实现**
证据：`stock_txn/stock_balance/stock_lot` 无 `org_id`；`warehouse.org_id` 可为 NULL（平台仓）。
动作：按 §8.3 方案 A 加 `org_id` 并回填（写操作，需窗口）；或方案 B 在仓储层强制 join `warehouse` 过滤，并在 CI 加"缺租户过滤即失败"的静态检查。
影响：多租户下库存不会串；这也是"企业/物料/项目/订单"全链路隔离的前提。

**P0-14 存在绕过迁移的直连 DDL（审计期间实测发生）**
证据：`046_realtime_presence.sql` 与 `sc_user_presence` 表在 22:05:53–22:05:57 出现（`create_time=22:05:55`），`PdoPresenceRepository.php` 同步落地 → 说明有人/进程直接对库执行 DDL。
动作：DDL 只允许 `mats_migrator`（P0-10）在窗口内执行；`schema_migrations` 与库实际对象做一致性巡检（下条 SQL）；CI 禁止 `CREATE TABLE` 出现在非迁移目录。
```sql
-- 漂移检测：库里有、迁移账本里没有
SELECT t.table_name FROM information_schema.tables t
WHERE t.table_schema='mats_platform_next2' AND t.table_type='BASE TABLE'
  AND t.table_name NOT IN (SELECT migrate_object FROM schema_migration_objects)
ORDER BY 1;
```
影响：任何环境都能发现"手改表"，避免生产与迁移基线分裂。

### 10.2 P1（24 条：性能 / 规模化前置）

**P1-01 `legacy_part` 无全文索引，目录/搜索全扫描**
证据：`PdoLegacyPartRepository` 全部查询用 `LIKE '%kw%'`（第 22–45、66–69 行）；EXPLAIN `searchAll` 为 `type=index` 全索引扫描 + `ORDER BY part_number`；该表 14.58 MB = 全库 65%。
动作：
```sql
ALTER TABLE legacy_part
  ADD FULLTEXT KEY ft_legacy_part (part_number, component_name, description, `value`) WITH PARSER ngram;
-- 查询改写
SELECT id, part_number FROM legacy_part
WHERE MATCH(part_number, component_name, description, `value`) AGAINST (:kw IN BOOLEAN MODE) LIMIT 50;
```
影响：`LIKE '%x%'` 从 O(n) 降到倒排检索；单表 100 万行量级仍可用。注意 `ngram_token_size=2` 已配置（实测），中文可用。

**P1-02 `subCounts()` 把全部行拉到 PHP 分类**
证据：`PdoLegacyPartRepository.php:91-118`，虚拟类目分支 `SELECT component_name,description,value FROM legacy_part WHERE ...` 无 LIMIT，随后在 PHP 里 `str_contains` 分类。
动作：预计算 `legacy_part_category_count(category_key, sub_key, cnt, computed_at)`，或用 SQL `CASE WHEN ... THEN` 聚合一次完成；至少加 `LIMIT` 与缓存。
影响：单次点击从"传输 2.5 万行"降到"1 行聚合"。

**P1-03 `sc_material` 搜索全表扫描**
证据：`PdoEnterpriseMaterialRepository.php:16` `(part_no LIKE ? OR name LIKE ?)`；EXPLAIN `type=ALL` + `Using filesort`。
动作：`ALTER TABLE sc_material ADD FULLTEXT KEY ft_sc_material (part_no, name) WITH PARSER ngram;` 并改 `MATCH ... AGAINST`。
影响：企业物料搜索在 10 万行后仍可用。

**P1-04 已建全文索引但代码从未使用**
证据：`material.ft_material`、`listing.ft_listing`、`sc_enterprise.ft_sc_enterprise` 存在；全仓 `MATCH(` 只出现在 `EnterpriseSearchIndexer`（且是生成 OpenSearch 查询文本，不执行）。
动作：决定路线——要么把目录搜索切到 `MATCH`（推荐先做 `material`），要么承认 FTS 现状是"为未来预留"并在文档标注，避免"建了却白占写放大"。
影响：让 3 个 FULLTEXT 索引产生价值或明确搁置。

**P1-05 删除 18 个冗余索引（§5.2 清单）**
证据：前缀覆盖 18 处（`sys.schema_redundant_indexes` 交叉一致）。
动作：先加备份、给出 `DROP INDEX` 与回滚 `CREATE INDEX`，人工确认后分批执行（每批 ≤5 个，观察 24h）。
影响：降低写放大与缓冲池压力；风险是回滚需重建（空表时成本极低，**当前是最佳窗口**）。

**P1-06 为归档/分区查询补时间前导索引**
证据：§5.3 M1–M4：`integration_outbox` 全表扫描，其余为全索引扫描。
动作：`ALTER TABLE integration_outbox ADD KEY idx_outbox_created (created_at);` 等；若确定走分区则直接建分区（P2-17），避免重复建索引。
影响：归档/清理从 O(n) 变 range；是 50M 行运维的前置条件。

**P1-07 补软删除过滤索引**
证据：`listing WHERE status='listed' AND deleted_at IS NULL` → `type=ALL`；`material(category_key)` 命中但 `deleted_at` 回表过滤。
动作：`ALTER TABLE listing ADD KEY idx_listing_live (status, deleted_at, published_at);`、`ALTER TABLE material ADD KEY idx_material_cat_live (category_key, deleted_at);`
影响：目录页从全表扫描变覆盖索引。

**P1-08 `audit_log` 缺 `org_id` 索引**
证据：EXPLAIN `WHERE org_id=1 AND created_at>...` → `type=ALL`。
动作：`ALTER TABLE audit_log ADD KEY idx_audit_org_time (org_id, created_at);`
影响：租户审计查询可走索引；审计表增长后不至于全扫。

**P1-09 库存汇总事件全表 GROUP BY**
证据：§P0-11 同源；`EXPLAIN` 显示 `sc_inventory_lot` 全索引扫描。
动作：改为增量水位刷新；或夜间全量 + 白天增量；并给 `sc_inventory_lot` 补 `(status, updated_at)` 索引。
影响：消除周期性全表扫描。

**P1-10 outbox 领取排序与索引不匹配**
证据：`ORDER BY id ASC` 使命中 `PRIMARY`（EXPLAIN `key=PRIMARY, type=index`），而非 `idx_outbox_claim(status,available_at,id)`。
动作：改 `ORDER BY available_at, id`（配合 P0-06 的原子领取）。
影响：待投递积压多时不会扫已发布历史行。

**P1-11 分类页排序跨表 filesort**
证据：`PdoCategoryCatalogRepository::offers()` 的 `ORDER BY s.rating DESC, l.price ASC, l.id DESC`；EXPLAIN `Using temporary; Using filesort`。
动作：短期 `ALTER TABLE listing ADD KEY idx_listing_cat_status_price (category_id, status, price);` + 把 `store.rating` 冗余到 `listing.store_rating`（冗余列 + 同步作业）；长期走 Redis 列表缓存。
影响：分页在 10 万 listing 后仍稳定。

**P1-12 消息未读列表 filesort**
证据：EXPLAIN `sc_message` `Using filesort`（`idx_message_status(conversation_id,status,id)`）。
动作：查询改为 `WHERE conversation_id=? AND id>?` 走 `(conversation_id,id)`（`idx_message_fanout` 已有）；未读数走 `sc_conversation_member.last_read_message_id` 计数，不做全表聚合。
影响：IM 群聊 100 万消息时仍 O(limit)。

**P1-13 无 LIMIT / `SELECT *` 的管理端查询**
证据：`PdoBuyerCrmRepository.php:47,75`（`SELECT * FROM sc_customer/sc_opportunity ORDER BY id DESC` 无 LIMIT）、`PdoCommissionRuleRepository.php:16`、`ApiTokenRepository.php:48`。
动作：统一分页（`LIMIT/OFFSET` 或游标 `id<?`），显式列裁剪。
影响：多租户数据增长后避免内存/网络爆掉。

**P1-14 `PdoOrderRepository` 与生产订单表脱节 + N+1**
证据：`PdoOrderRepository.php:20-24` 使用 **SQLite 语法 `ON CONFLICT ... DO UPDATE`** 操作 dev 表 `orders`/`order_lines`（`dev-schema.sql`），而生产订单是 `sales_order`；`:80-91` `all()` 逐单再 `find()`（N+1）。
动作：标注该仓储为 DEV-ONLY；生产订单读走 `sales_order` + `sales_order_line` 单次 JOIN 查询。
影响：避免"演示能跑、生产无表"的切换事故。

**P1-15 后半段迁移的表缺外键**
证据：`sc_message.conversation_id`、`sc_conversation_member.conversation_id/user_id`、`sc_message_receipt.message_id/user_id`、`sc_followup_event/notification.case_id`、`sc_material_approval/procurement.request_id`、`sc_service_reply.ticket_id`、`sc_enterprise.org_id`、`sc_enterprise_member.user_id`、`sc_material_request.material_id` 等 12 处纯业务引用**无 FK**（040/041/042/043/045/046 系）。
动作：补 FK（`ON DELETE RESTRICT` 或 `CASCADE` 需逐表决定，CASCADE 要遵守 P0-05 原则）；补之前先跑孤儿检查。
影响：消息/工单/审批不会出现"指向不存在父行"的脏数据。

**P1-16 `lot_id=0` 魔数破坏引用完整性**
证据：`stock_balance.lot_id`（注释 `0=无批次`）、`listing_stock.lot_id`、`stock_reservation.lot_id`、`stocktake_line.lot_id` 均 `NOT NULL DEFAULT 0`，因此**无法建 FK**。
动作：改 `lot_id BIGINT UNSIGNED NULL`，无批次用 NULL；或引入 `lot_id=0` 哨兵行（不推荐）。改列需回填 0→NULL（写操作，需确认）。
影响：库存余额可以真正引用批次，避免"0 号批次"这种 join 陷阱。

**P1-17 审计列缺口影响增量与归档**
证据：42 表缺 `created_at`（业务表 38 张）；53 表有 `created_at` 无 `updated_at`（明细表清单见 §6.5 查询）。
动作：核心表补 `created_at`/`updated_at`（`DATETIME(3)` + `ON UPDATE`）；明细表至少补 `created_at`。
影响：增量抽取（`updated_at` 水位）、归档、问题定位都有时间锚点。

**P1-18 收敛 DECIMAL 精度**
证据：147 列 17 种精度；`stg_constitute.amount/price = DECIMAL(65,10)`；金额同时存在 `(18,4)`/`(18,2)`/`(20,2)`。
动作：定规范（金额 `(18,2)`、数量 `(18,4)`、比率 `(9,6)`），新表遵守；存量表在重建窗口统一；`stg_*` 随 P2-04 移出业务库。
影响：避免跨表 SUM 溢出/隐式转换，报表数字可核对。

**P1-19 JSON 无索引，属性检索靠应用**
证据：23 个 JSON 列；`material.attributes_summary` 在 `PdoCategoryCatalogRepository::offers()` 里 `json_decode` 后随行返回，无法按属性过滤。
动作：高频过滤字段抽成真实列或生成列 + 索引（§6.2 示例）；低频字段保留 JSON。
影响：类目页按"封装/阻值/精度"筛选可走索引；JSON 体积下降。

**P1-20 `v_sc_enterprise_360` 相关子查询放大**
证据：`033_commercial_fallback.sql:6-14`：每个企业行执行 5 个相关子查询（成员数、指标天数、GMV、平均响应、平均交付）。
动作：改写为 `LEFT JOIN (SELECT enterprise_id, COUNT(*) ... GROUP BY enterprise_id)` 派生表一次聚合。
影响：企业名录 1 万行时从 5 万次索引查找降为 2 次扫描。

**P1-21 三套并行建模无映射（§3.3）**
证据：`material`(199) vs `sc_material`(0) vs `legacy_part`(25,267)；`project` vs `sc_project`；`stock_*` vs `sc_inventory_*`；三套类目键（`material.category_key` 语义键、`legacy_part.category_key` 13 个值、`sc_material.category` 文本）。审计收尾出现的 `047` 又新增第四套评论模型 `sc_comment`（`entity_type/entity_id` 多态 + `sc_comment_like`），与既有 `material_comment`（树形 `parent_id/path/depth`）并存，且 `sc_comment.entity_id` 为 `VARCHAR(64)` 无外键。
动作：确定"哪个是主数据源"（建议 `material` 为主、`legacy_part` 为来源目录、`sc_material` 为待合并），建 `material_source_map(source_table,source_key,material_id)` 映射表，类目统一走 `category` 表 + `category_key` 字典；评论统一到一套（多态表或专用表，二选一）。
影响：这是**最高结构风险**：不做映射，BOM/报价/库存/订单会长期在两套 ID 空间里漂移，评论/信用等 UGC 也会按入口分裂到不同表。

**P1-22 视图 DEFINER 绑定高权限账号**
证据：3 个视图 `DEFINER=patent@%`。
动作：重建视图为 `DEFINER='mats_app'@'%'`（或 `SQL SECURITY INVOKER`），避免账号收敛后视图失效（P0-10 执行后必踩）。
影响：账号最小权限化不会连带打挂视图。

**P1-23 实例参数与 030 模板差距**
证据：实测 `max_connections=151`、`innodb_buffer_pool_size=1GiB`、`buffer_pool_instances=1`、`io_capacity=1000`、`binlog_expire_logs_seconds=2592000`(30d)、`gtid_mode=OFF`、`require_secure_transport=OFF`、`long_query_time=1`、慢日志 `FILE/HUNTER-slow.log`。`030_mysql_tuning_recommendations.cnf` 建议 2000 连接/12G buffer/7d binlog/GTID/强制 TLS。
动作：本机保持现状；生产按 030 落地并先做容量测算（`docs/DB-OPTIMIZATION-BLUEPRINT.md` 已明确单机不可能承载 1M 在线）。
影响：避免把开发参数直接当生产基线。

**P1-24 预测表无版本/无格式约束**
证据：`sc_inventory_forecast` 唯一键 `(material_part,warehouse,horizon_days)` 无快照日期；`sc_forecast.period CHAR(7)` 无校验；`sc_inventory_policy.enterprise_id` 可 NULL 导致唯一键失效。
动作：见 §9.3 的最小改造（加分片日期进唯一键、period 加 CHECK、policy 的 enterprise_id 改 NOT NULL DEFAULT 0）。
影响：预测准确率可复盘；策略不重复。

### 10.3 P2（18 条：卫生 / 可维护性 / 可观测）

**P2-01 迁移目录两段式且编号缺档**：`001–006` 在 `generated/`，`007–046` 在 `database/`，`030` 是 `.cnf`。动作：统一到 `database/`（或 `database/migrations/`）+ 单一编号序列，`030` 改 `030a`/移 `deploy/`。影响：新人不会再漏跑 001–006。

**P2-02 `MigrationRunner` 只重写库名，不改跨库引用**：`005` 的 `CREATE TABLE stg_materiel LIKE materiel.materiel`、`INSERT ... FROM materiel.materiel`、`005b` 的 `materiel.bill/constitute/order` 仍硬编码旧库。动作：把旧库名参数化（`${LEGACY_DB}`）。影响：换机器/改名后迁移不再硬依赖 `materiel` 库名。

**P2-03 `SqlMigrationInspector` 只解析 `CREATE TABLE`**：`statements = substr_count($sql,';')` 会把注释/字符串里的分号算进去，也统计不到 `ALTER`；`REQUIRED_FILES` 只认 7 个文件。动作：改为解析 `ALTER/INDEX/VIEW/EVENT` 并纳入校验。影响：迁移审计不再"看起来 77 表通过"却漏掉增量。

**P2-04 `stg_*` 4 张 staging 表常驻业务库**：`stg_bill/stg_constitute/stg_materiel/stg_order`（均 0 行，含 `utf8_general_ci`、保留字列、`DECIMAL(65,10)`）。动作：迁到独立 `mats_staging` schema（需人工确认后 `DROP` 原表）。影响：业务库对象数/巡检噪音下降。

**P2-05 事故现场库无登记**：`mats`(77 表)、`mats_platform_next`(35 表) 仍在实例上。动作：在 `docs/` 登记用途与保留期限，禁止写入；应用 DSN 白名单只允许 `mats_platform_next2`。影响：避免误连/误迁移。

**P2-06 `dev-schema.sql` 与生产表双轨**：`materials`/`orders`/`order_lines` 与生产 `material`/`sales_order` 完全不同的建模。动作：文件头加 `DEV ONLY — DO NOT MIGRATE`，并把 `PdoOrderRepository` 标注 DEV 实现（与 P1-14 联动）。影响：减少"开发库像生产"的误解。

**P2-07 测试硬编码对象数/库名**：`tests/db-live.php:55` 断言 `对象数 141`（快照已是 142）；`tests/db-optimization.php:7` 硬编码 `USE mats_platform_next2`。动作：改为读 `DB_NAME` + 断言"≥ 期望基线"或从 `schema_migrations` 推导。影响：加一张表就红，测试失去信号价值。

**P2-08 测试产物泄漏到 storage**：`tests/migration.php` 每次 `mkdir STORAGE_PATH/migration-test-*` 且不清理（现存 40+ 个目录）。动作：`try/finally` 清理（删除同样走确认流程或改用系统临时目录）。影响：仓库膨胀、`git status` 噪音。

**P2-09 `stg_materiel` 排序规则混用**：唯一一张 `utf8_general_ci`（其余 138 张 `utf8mb4_0900_ai_ci`）。实测与 utf8mb4 比较**不报错**（MySQL 会提升到 utf8mb4），但排序/去重语义不同。动作：随 P2-04 移出或 `CONVERT TO utf8mb4`。影响：避免迁移时 `DISTINCT/GROUP BY` 结果不一致。

**P2-10 保留字列名**：`stg_*` 里有 `where/who/what/when/why/time/from/to/status/text/file`，`005b` 已不得不用反引号。动作：新表禁止保留字；`stg_*` 不迁移该结构。影响：减少 SQL 生成器的引号 bug。

**P2-11 外键自动索引未显式命名**：160 个 FK 中大量依赖 MySQL 自动创建的 `fk_*` 索引（如 `fk_listing_warehouse`），与 `idx_*` 命名并存。动作：新表显式 `KEY idx_<table>_<col>`；存量不动（改名属 DDL 确认项）。影响：`EXPLAIN`/慢日志里可读性提升。

**P2-12 `DataConsistencyChecker` 覆盖不足**：9 项检查只覆盖库存/订单/结算/outbox，**未覆盖** listing↔listing_stock、ledger 借贷平衡、sc_inventory_lot↔txn、sandbox_payment↔order、JSON 属性完整性。动作：把 §8.2 的 C1–C6 并入（其中 3 项本次已实测出问题）。影响：一致性门禁真正能拦住回归。

**P2-13 `QueryPlanAuditor` 有实现缺陷**：`$row['detail']` 在 MySQL `EXPLAIN` 结果里不存在；`if ($type==='ALL' || $detail==='' && $key==='' || ...)` 布尔优先级易读错。动作：只用 `type/key/Extra`；条件加括号。影响：审计工具不产生误导性建议。

**P2-14 `ArchivePlanner` 的归档 SQL 实际不可执行**：`DELETE` 会被 9 个外键拦截（§9.2-1）；`CREATE TABLE LIKE` 不复制外键/分区。动作：改为"导出到归档库（`mysqldump --where`）+ 按 FK 拓扑顺序删除"，或直接按时间分区后 `EXCHANGE PARTITION`/`DROP PARTITION`（`DROP PARTITION` 同样是删除，需确认）。影响：归档从"纸上方案"变成可执行流程。

**P2-15 冷热/归档白名单过窄**：5 表 vs 实际时序表 10+。动作：把 `audit_log`、`event_log`、`sc_message`、`sc_service_reply`、`sc_followup_event`、`settlement_line`、`sc_inventory_txn` 纳入分层评估（只读统计先行）。影响：分层报告不再漏掉真正会长的表。

**P2-16 备份策略未闭环**：`platform/storage/backups/` 有 3 个 `.sql` 快照（`before_031`、`before_test_data_cleanup`、`platform_test_dbs_before_cleanup`），无 checksum、无恢复演练记录；`bin/db-backup.php` 存在但无定期任务证据。动作：备份加 `sha256` + 恢复演练记录（`docs/RESTORE-DRILL.md`）+ 保留策略。影响：任何删除/迁移前"先备份"才是真的。

**P2-17 无分区表，50M 行方案未落地**：0 张分区表；按时间分区需要 `PRIMARY KEY`/唯一键含分区键（`sales_order` 的 `uk_order_no`、`stock_txn` 的 `uk_txn_ref` 都要改）。动作：先在影子库验证 `PARTITION BY RANGE (TO_DAYS(created_at))` + 唯一键改造，再决定是否上。影响：这是 50M 行的唯一可控路径（`docs/ARCHIVE-PARTITION-PLAN.md` 目前只有文字）。

**P2-18 文档数字过时**：`docs/DB-OPTIMIZATION-BLUEPRINT.md` §1 写"119 对象（117 表+2 视图）/ 估算 25,608 行 / buffer_pool 128MB / long_query_time 10s"，实测 **142 对象 / 26,072 行 / 1GiB / 1s**；`database/README.md` 写"45 张核心表 / 未连接数据库"，实际已 139 表且应用部分接入。动作：以本审计 §2 数字更新文档，并注明快照时间。影响：避免用错误基线做容量决策。

**P2-19（补充）`platform/database/README.md` 与实际迁移不符**：仍描述"只放迁移/种子脚本，尚未连接数据库""校验 77 表"。动作：更新为"001–006 基座在 generated/，007+ 增量在根目录，表数基线 139"。

---

## 11. 附录

### 11.1 复现命令（全部只读）

```powershell
# 连接（口令见 docs/DB-STATUS.md，本审计未写入新位置）
$env:DB_USER='patent'; $env:DB_PASS='<见 DB-STATUS.md>'; $env:DB_NAME='mats_platform_next2'

# 项目自带只读工具
php platform/bin/db-status.php          # 表数/种子/旧库
php platform/bin/db-check.php           # 结构与种子检查
php platform/bin/query-audit.php        # EXPLAIN 审计
php platform/bin/data-validate.php      # DataConsistencyChecker
php platform/bin/db-security-audit.php  # 账号权限审计
php platform/bin/archive-plan.php 2025-01-01   # 归档计划（只生成 SQL）
php platform/bin/tier-report.php        # 冷热分层统计
php platform/tests/db-live.php          # 只读真实库断言（会因对象数变为 142 而 FAIL，见 P2-07）
```

```sql
-- 本次审计使用的核心只读查询（节选）
SELECT table_name, table_type, engine, table_rows,
       ROUND((data_length+index_length)/1024/1024,2) mb
FROM information_schema.tables WHERE table_schema='mats_platform_next2' ORDER BY 5 DESC;

SELECT referenced_table_name, COUNT(*) total,
       SUM(delete_rule='CASCADE') nd, SUM(delete_rule='SET NULL') ns
FROM information_schema.referential_constraints
WHERE constraint_schema='mats_platform_next2' GROUP BY referenced_table_name ORDER BY total DESC;

SELECT table_name, index_name, non_unique, seq_in_index, column_name
FROM information_schema.statistics WHERE table_schema='mats_platform_next2'
ORDER BY table_name, index_name, seq_in_index;

SELECT table_name, column_name, data_type, column_type
FROM information_schema.columns
WHERE table_schema='mats_platform_next2' AND data_type IN ('json','text','enum','decimal','datetime');

EXPLAIN SELECT ...;   -- §5.3 / §9 中各热点查询
```

### 11.2 证据索引（本文引用的文件/行号）

| 结论 | 证据位置 |
|---|---|
| 迁移含 DROP | `database/generated/mats_platform_next2/005_migration_legacy.sql:47`、`005b_migration_templates.sql:19,44,76` |
| 覆盖式库存重算 | `005_migration_legacy.sql:147-151`、`005b_migration_templates.sql:149-153` |
| 非幂等 DDL | `database/010..014,027,031,033,034,038,039,042,046` |
| 汇总表事件 REPLACE | `database/028_db_summary_views.sql:30-39` |
| 超预留 | `app/Repository/PdoSupplyChainRepository.php:100-119, 368-405` |
| outbox 失败不重试 | `app/Repository/OutboxRepository.php:30, 57-62` |
| inbox 卡死 | `app/Repository/IdempotentConsumer.php:21-25` |
| 租户列不存在 | `app/Data/TenantGuard.php:44-48`、`database/014_category_catalog.sql`（无 tenant_id） |
| 跨租户查询 | `app/Repository/PdoEnterpriseMaterialRepository.php:32-40, 105-108` |
| legacy_part 全扫描 | `app/Repository/PdoLegacyPartRepository.php:22-45, 66-69, 91-118` |
| 订单仓储 SQLite 语法 | `app/Repository/PdoOrderRepository.php:20-24, 80-91`、`database/dev-schema.sql` |
| 归档/分层白名单 | `app/Data/ArchivePlanner.php:10-16`、`app/Data/DataTierPlanner.php:7-13` |
| 一致性检查项 | `app/Data/DataConsistencyChecker.php:15-32` |
| 删除策略 | `docs/DATABASE-DELETE-POLICY.md`、`AGENTS.md` |
| 迁移执行记录 | `docs/MIGRATION-EXECUTION.md`、`docs/MIGRATION.md` |
| 容量基线 | `docs/DB-OPTIMIZATION-BLUEPRINT.md`（数字已过时，见 P2-18） |

### 11.3 本次未做（明确边界）

- **未执行**任何写操作、DDL、授权、备份、恢复、分区变更、索引增删。
- **未验证**真实数据量下的性能（当前 97/139 表为空，EXPLAIN 只作结构参考）。
- **未覆盖**：应用页面层 SQL（`views/`、`api/` 内的查询）、`storage/backups/*.sql` 内容比对、MySQL 复制/备份链路、慢查询日志聚合分析。
- **需人工确认后执行**：P0-01/P0-05/P0-10 的删表/删外键/账号收敛、P1-05 的删索引、P0-13/P1-16 的列改造回填。
- 审计期间库被并行进程修改（046），若后续再变更，请以新的 `schema_migrations` 账本为准重新核对本文数字。

---

*本文件由只读审计生成，不含可自动执行的危险语句；所有 `ALTER/DROP/DELETE/GRANT` 片段仅作建议，执行前必须走人工确认流程。*
