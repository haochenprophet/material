# 数据生命周期与租户安全审计（DB-AGENT-LIFECYCLE）

> 审计范围：库 `mats_platform_next2` 的 `timestamps / soft_delete / audit / tenant_scope / view_security / partition` 六项能力，以及 `material/platform` 的 PHP 查询路径。
> 执行方式：**只读 SQL** 聚合 `sc_db_optimization_task` 50,000 条任务 + `information_schema` 元数据 + PHP 静态扫描。
> 安全边界：**未修改数据库结构、未修改数据、未执行任何 DELETE / DROP / TRUNCATE / REPLACE**。本文所有 DDL 均为 **ADD / 新表 / 查询改写建议**，需评审通过后另行执行；涉及删除、DROP 索引、分区重建、数据清理的动作一律按 `docs/DATABASE-DELETE-POLICY.md` 走人工确认，**本文不提供可执行删除语句**。
> 证据时间：2026-11-26，MySQL 8.0.28，库大小 37.4 MB，161 个对象（156 张基表 + 5 个视图）。

---

## 0. 一页结论

| 能力 | 去重后检查表数 | issue 表数 | 真实缺口（需动作） | 误报 / 可豁免 | 处置建议 |
|---|---:|---:|---|---|---|
| timestamps | 147 | 103 | 31 张缺 `created_at`、40 张缺 `updated_at` | 13 张有等效时间列；19 张只追加表无需 `updated_at` | 分批 ADD 列（§4） |
| soft_delete | 147 | 55 | 21 张可变业务表需补 `deleted_at` | 25 张只追加/事件表、8 张配置字典、1 张历史表不应软删 | ADD 列 + 查询改写（§5/§10） |
| audit | 147 | 44 | `audit_log` 写点仅 3 处且 `org_id` 5/5 为 NULL；44 张缺 `created_at`（与 timestamps 同源） | 13 张有等效时间列可豁免；其余 31 张需补 `created_at` | 补写入点 + ADD 列（§4） |
| tenant_scope | 147 | 122 | 24 张主表缺租户列（含 payment/refund/sc_project/sc_material/stock_* 等）；55 张子表建议冗余租户列 | 22 张平台字典/共享主数据；12 张基础设施；9 张历史/只追加表 | 统一强制列 + 强制谓词（§3） |
| view_security | 147 | 0（**伪通过**） | 5 个视图全部 `DEFINER=patent@%` + `SQL SECURITY DEFINER`，且无租户谓词；事件 `ev_sc_inventory_summary_refresh` 同为 `patent@%` | 检查器把 `definer` 硬编码为空串、只扫基表 | 新建 INVOKER 视图 + 专用 definer（§7） |
| partition | 147 | 0（**伪通过**） | 当前无表达到分区门槛（最大 50,109 行），但事件/流水表无保留策略 | 检查器硬编码 `done` | 阈值触发分区 + 保留矩阵（§8） |

**一句话**：50,000 条任务里真正可执行的去重问题只有 **324 个（表×能力）issue 单元**；最高风险不在“表结构缺列”本身，而在 **视图 definer 提权 + 租户谓词缺失 + 软删/唯一键/审计链三处语义不统一**。

---

## 1. 审计口径与账本可信度

### 1.1 对象与去重方法

- 任务账本：`sc_db_optimization_task` 共 **50,000** 行：`done=38,899`、`issue=11,101`。
- 任务生成方式（`bin/db-capability-seed.php`）：基表 × 20 能力 × 17 使用面，按字母序截断到 50,000。
- 去重口径：同一 `table_name + capability + finding` 的 17 个 surface 任务视为 **1 个检查单元**。
  - 去重后：**2,942** 个 `table×capability` 单元；其中 **653** 个 issue 单元（653 × 17 = 11,101 条 issue 任务）。
  - 本报告 6 项能力：**882** 个单元（147 表 × 6），**324** 个 issue 单元（324 × 17 = 5,508 条 issue 任务）。
- 复现 SQL 见 §11.1。

### 1.2 账本自身的 5 个缺陷（先修账本，再谈表）

| # | 缺陷 | 证据 | 影响 |
|---|---|---|---|
| L1 | **5 个视图完全未入账** | `db-capability-seed.php` 只取 `table_type='BASE TABLE'`；`information_schema.views` 有 5 行，`sc_db_optimization_task` 中 0 行 | `view_security` 从未真正检查过视图 |
| L2 | **8 张基表完全未入账** | `supplier, supplier_material, supplier_offer, uom, user, user_identity, verification, warehouse` | 其中 `user`、`warehouse`、`verification` 含租户/软删关键列，漏检 |
| L3 | **50,000 上限截断尾表 `store`** | `store` 仅 20 条任务（`primary_key` 17 + `engine` 3），应有 340 条；`store.tenant_scope` 未生成 | “全部检查完”不成立，按字母序靠后的表被系统性漏检 |
| L4 | **`view_security` 硬编码通过** | `db-capability-worker.php:31` 将 `definer` 固定为 `''`；`DatabaseCapabilityEngine.php:37` 判断 `'' !== 'root@%'` 恒真；且只遍历基表 | 2,499 条 `done` 全部是假阴性 |
| L5 | **`partition` 硬编码通过** | `DatabaseCapabilityEngine.php:38` 无条件 `return done('未分区（可接受）')` | 2,499 条 `done` 不构成任何检查 |

补充口径缺陷：

- `tenant_scope` 白名单仅 6 个列名（`DatabaseCapabilityEngine.php:24`），无“平台字典表/子表/历史表”语义，导致 122 张 issue 中约 34 张是平台表或基础设施表。
- `timestamps` 要求 `created_at` **且** `updated_at`（引擎第 23 行），把“只有 `created_at` 的只追加表”和“用 `occurred_at/event_at/received_at` 命名的表”都判为 issue。
- `soft_delete` 有 `status` 即通过（引擎第 25 行），把“状态机列”当“软删列”，92 张 done 中含大量仅靠 `status` 的表。
- `audit` 只看 `created_at`（引擎第 39 行），不检查 `actor/org_id/request_id` 写入。

---

## 2. 数据分级（L0–L5）

分级用于决定：要不要租户列、要不要软删、保留多久、能不能归档/重建。

| 级别 | 定义 | 代表表 | 租户维度 | 软删 | 建议保留 |
|---|---|---|---|---|---|
| **L0 平台字典/共享主数据** | 全平台共享、租户只读；无归属主体 | `category, brand, manufacturer, uom, attr_def, attr_option, package, permission, role, role_permission, ledger_account, material, ad_slot, commission_rule, sc_supplier` | 无（如需私有化用 `owner_org_id NULL=平台公共`） | 否，用 `status` 停用 | 长期 |
| **L1 租户与身份主数据** | 定义“谁属于哪个租户” | `org, user, user_identity, store, warehouse, verification, address, sc_enterprise, sc_enterprise_member, project, sc_project, sc_customer, sc_material, sc_file, merchant_kyc, merchant_profile, org_member` | **必须有** `org_id` / `enterprise_id` / `store_id` | 是（`deleted_at`） | 账户生命周期 + 1 年 |
| **L2 业务单据** | 有生命周期、可撤销/关闭 | `sales_order(+line), payment, refund, payout, invoice, contract, settlement(+line), shipment, receipt, reconciliation, sc_bom(+line), sc_quote(+line), sc_demand, sc_shortage, sc_production_order, sc_material_request/approval/procurement/issue, stocktake(+line), listing, listing_media/stock/tier_price/review, material_review, review_reply, review_appeal, material_attachment/alias/attr/substitute, qc_task, qc_report, promotion_campaign, ad_bill, sc_service_ticket/reply, sc_followup_case/event/notification, sc_task(+dependency/log)` | **必须有**租户列（主表直写；子表可冗余） | 是（`deleted_at`） | 财务/合同 7 年；其余 3 年 |
| **L3 不可变流水/审计** | 只追加，不更新、不删除 | `audit_log, sc_audit_chain, event_log, ledger_entry, ledger_voucher, stock_txn, sc_inventory_txn, credit_event, sc_project_event, sc_recommendation_event, sc_task_log, payment_callback, sc_file_download, sc_file_version` | 建议有 `org_id`/`enterprise_id` 供租户过滤 | **禁止软删** | 审计 ≥7 年 / WORM |
| **L4 运行时可重建** | 汇总、缓存、心跳、幂等、消息 | `sc_inventory_summary, stock_balance, material_credit, merchant_credit, sc_enterprise_metric, sc_search_index, sc_inventory_forecast, sc_user_presence, api_rate_limit, idempotency_key, saga_instance/step, outbox, integration_inbox/outbox, sandbox_*` | 汇总表必须按租户维度重建 | 否（可重建） | 7–90 天 |
| **L5 暂存/迁移/运维** | 外部导入或历史迁移 | `stg_bill, stg_constitute, stg_materiel, stg_order, legacy_part, sc_db_optimization_run/task` | 无 | 否 | 暂存 30 天；迁移表只读保留 |

> 判定规则：能在 L1 找到归属主体 → 必须有租户列；只追加 → 不软删、不需要 `updated_at`；可由父表或事件重放重建 → 不补软删，但必须能按租户重建。

---

## 3. 租户隔离强制列

### 3.1 现状

- 全库仅 **29 张表**具备 6 个白名单列之一（含视图 `v_order_lifecycle`），其中 **25 张基表**被账本判 `done`；`store` 因截断未检查，`verification`、`warehouse` 未入账。
- 列名 6 种混用：`tenant_id / org_id / enterprise_id / store_id / buyer_org_id / seller_org_id`，**没有任何一张表有统一 `tenant_id`**。
- MySQL 8.0.28 **无行级安全（RLS）**，隔离只能靠：①表上有租户列；②每条 S/U/D 带租户谓词；③应用层绑定租户。
- 应用层虽有 `app/Data/TenantGuard.php`、`app/Data/TenantIsolationEngine.php`，但 **仅被 `tests/` 与 `bin/verify.php` 引用，所有仓储均未接线**（grep 命中 8 处，全部在测试/清单）。

### 3.2 强制模型（本报告建议）

不新增第 4 种列名，按“归属维度”三键：

| 键 | 含义 | 强制范围 |
|---|---|---|
| `enterprise_id` | SaaS 企业租户（引用 `sc_enterprise.id`） | 企业侧主数据、供应链、任务、文件、服务工单 |
| `org_id` | 组织主体（买/卖组织，引用 `org.id`） | 订单/支付/结算/库存/合同等交易域 |
| `store_id` | 商户店铺（引用 `store.id`） | 商品、评价、商家 KYC、广告、结算归属 |
| `buyer_org_id` / `seller_org_id` | 交易双方投影 | 交易单据必带，便于双边查询 |

规则：

1. **主表直写**归属列；子表**冗余**父表租户列（便于查询直接过滤，避免每次 JOIN）。
2. 所有 `SELECT/UPDATE/DELETE` 必须含租户谓词（索引首列建议租户列）。
3. `INSERT` 的租户值只能来自服务端会话（`TenantContext`），**禁止来自请求体**。
4. 平台表（L0）与基础设施表（L4 无业务归属）不进强制清单。

### 3.3 真实缺口：24 张主表必须补租户列（P0/P1）

回填来源为父链，回填需维护窗口 + 人工评审；以下仅为 ADD 建议，**不执行**。

| 表 | ADD 列 | 回填/归属来源 |
|---|---|---|
| `payment` | `buyer_org_id`, `seller_org_id` | `order_id → sales_order` |
| `refund` | `buyer_org_id`, `seller_org_id` | `order_id → sales_order` |
| `contract` | `buyer_org_id`, `seller_org_id` | `order_id → sales_order` |
| `invoice` | `buyer_org_id`, `seller_org_id` | `order_id → sales_order` |
| `payout` | `seller_org_id` | `settlement_id → settlement.seller_org_id` |
| `payment_callback` | `seller_org_id` | `payment_no → payment` |
| `reconciliation` | `seller_org_id` | 对账主体 |
| `ledger_voucher` | `org_id` | `biz_id + biz_type` 映射凭证主体（需人工确认口径） |
| `api_token` | `org_id` | token 归属组织（NULL=平台） |
| `ad_bill` | `store_id` | `campaign_id → promotion_campaign.store_id` |
| `ad_event` | `store_id` | `campaign_id → promotion_campaign.store_id` |
| `sc_project` | `enterprise_id` | 项目归属企业（当前无任何租户列，最高风险） |
| `sc_material` | `enterprise_id` | 企业物料库 |
| `sc_customer` | `enterprise_id` | 客户归属企业 |
| `sc_opportunity` | `enterprise_id` | `customer_id → sc_customer` |
| `sc_inventory_lot` | `enterprise_id` | `project_id` 映射（需人工确认口径） |
| `sc_inventory_forecast` | `enterprise_id` | 预测维度 |
| `sc_inventory_summary` | `enterprise_id` | 汇总维度；**PK 需改为 `(enterprise_id, material_part, warehouse)`，属破坏性 DDL，需人工确认** |
| `stock_balance` | `org_id` | `warehouse_id → warehouse.org_id`（PK 需评估） |
| `stock_lot` | `org_id` | `warehouse_id → warehouse.org_id` |
| `stock_reservation` | `org_id` | `warehouse_id → warehouse.org_id` |
| `stocktake` | `org_id` | `warehouse_id → warehouse.org_id` |
| `sc_comment` | `enterprise_id` | 由 `entity_type + entity_id` 反查，需人工定义私有实体口径 |
| `sc_search_index` | `enterprise_id` / `org_id` | 索引实体归属 |

### 3.4 其余 98 张的处置

| 分类 | 数量 | 处置 |
|---|---:|---|
| A1 平台字典/共享主数据 | 22 | **不改**；`material`/`sc_supplier` 若未来要“企业私有”则加 `owner_org_id NULL=平台公共` |
| A2 基础设施/会话/沙箱 | 12 | **不改**；`outbox/inbox/saga` 建议在 payload 外补 `tenant_id` 供分区消费（可选） |
| A3 子表（经父链隔离） | 55 | 不阻断；**建议**补冗余租户列并按 `(tenant_id, parent_id)` 建索引 |
| C 历史/只追加表 | 9 | 建议补 `org_id/enterprise_id` 供租户维度查询；**禁止软删、禁止 `updated_at`** |

完整清单见 **附录 A.1**。

### 3.5 强制 SQL 谓词规范（查询改写）

```sql
-- 反例：只按 id 取，谁都能读
SELECT * FROM sc_task WHERE id = ?;
SELECT * FROM sales_order WHERE order_no = ?;
SELECT * FROM sc_service_ticket WHERE id = ?;

-- 正例：资源查询必须带租户谓词（会话租户）
SELECT * FROM sc_task WHERE id = ? AND enterprise_id = ?;
SELECT * FROM sales_order WHERE order_no = ? AND (buyer_org_id = ? OR seller_org_id = ?);
SELECT * FROM sc_service_ticket WHERE id = ? AND (user_id = ? OR enterprise_id = ?);
```

```sql
-- 列表/汇总查询：租户列必须是第一过滤条件
SELECT * FROM sc_task
WHERE enterprise_id = ? AND status = ?
ORDER BY due_date IS NULL, due_date ASC, id DESC
LIMIT 300;

-- 软删表：永远带 deleted_at IS NULL
SELECT * FROM listing
WHERE store_id = ? AND status = 'listed' AND deleted_at IS NULL;
```

写入侧：`INSERT ... (enterprise_id, ...)` 的值由 `TenantContext::requireEnterpriseId()` 注入；若为空必须拒绝写入，而不是写 NULL。

---

## 4. 时间戳与审计列

### 4.1 现状统计（156 张基表）

| 列 | 拥有表数 | 占比 | 默认值规范 |
|---|---:|---:|---|
| `created_at` | 112 | 71.8% | `DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3)`（112 张默认值全部合规） |
| `updated_at` | 54 | 34.6% | `DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3)` |
| `deleted_at` | 5 | 3.2% | `DATETIME(3) NULL`，仅 `listing/material/material_attachment/sc_message/user` |
| 三者皆无 | 39 | 25.0% | 见附录 A.2（含 `stg_*`、`attr_def` 等无时间列的表） |

> 同有 `created_at + updated_at` 的基表共 **47 张**；账本只覆盖其中 44 张（`store` 被截断、`supplier`/`user` 未入账）。

### 4.2 检查器误报：时间列命名不统一

以下 13 张表**有等效时间列**（`occurred_at/received_at/refreshed_at/started_at/joined_at/read_at/updated_at`），`timestamps` 的“缺 created_at”issue 属误报：`ad_event(occurred_at)`、`payment_callback(received_at/processed_at)`、`sc_inventory_summary(refreshed_at)`、`sc_db_optimization_run(started_at)`、`org_member(joined_at)`、`sc_conversation_member(joined_at)`、`sc_message_receipt(read_at)`、`stock_balance(updated_at)`、`listing_stock(updated_at)`、`material_credit(updated_at)`、`merchant_credit(updated_at)`、`sc_inventory_policy(updated_at)`、`sc_search_index(updated_at)`。

> 另：`event_log`、`stock_txn`、`sc_project_event` 已有 `created_at`，其 issue 属于“缺 `updated_at`”而非“缺 `created_at`”，归入 §4.3 的 19 张只追加豁免表。

> 建议：检查器增加“时间列同义词”集合，或在表注释中标注 `time_semantics`；不建议为统一命名而重命名现有列（破坏兼容）。

### 4.3 真实需补列

- **补 `created_at`：31 张**（完整清单见附录 A.2）：`ad_slot, api_rate_limit, attr_def, attr_option, bom_line, brand, category, commission_rule, ledger_account, ledger_voucher, listing_tier_price, location, manufacturer, match_result, match_run, material_attr, material_substitute, package, permission, quote_line, receipt, role, role_permission, sales_order_line, sc_inventory_forecast, settlement_line, stg_*, stocktake_line`。
- **补 `updated_at`：40 张**：`ad_bill, address, api_token, bom_upload, contract, integration_inbox, integration_outbox, invoice, listing_media, material_alias, material_attachment, order_split, payment_split, payout, promotion_campaign, qc_report, reconciliation, reconciliation_item, refund, review_appeal, review_reply, sandbox_payment_split, sandbox_refund, sc_bom_line, sc_comment_like, sc_contact, sc_enterprise_member, sc_file_share, sc_followup_notification, sc_inspection, sc_material_approval, sc_material_issue, sc_quote_line, sc_service_reply, sc_supplier_qualification, sc_task_dependency, settlement, shipment, stock_lot, stocktake`。
- **只追加表无需 `updated_at`（19 张）**：`audit_log, credit_event, event_log, idempotency_key, ledger_entry, listing_review, saga_step, sc_audit_chain, sc_enterprise_metric, sc_file_download, sc_file_version, sc_followup_event, sc_inventory_txn, sc_message, sc_project_event, sc_recommendation_event, sc_task_log, sc_user_presence, stock_txn`。

### 4.4 审计链缺口（比列更严重）

| 发现 | 证据 |
|---|---|
| `audit_log` 有 `org_id` 列但写入端不写 | 3 个写入点（`PdoListingReview.php:61`、`PdoListingWriter.php:82`、`PdoReviewRepository.php:192`）均未包含 `org_id`；当前 `audit_log` **5 行全部 `org_id IS NULL`** |
| 审计覆盖不足 | 仅“listing 审核/提交、review 审核”写审计；**支付、退款、结算、订单状态、租户/成员变更、文件下载/分享均无审计事件** |
| `sc_audit_chain` 无租户列 | 字段仅 `seq/actor/action/payload_json/prev_hash/hash/created_at`，多租户无法按租户过滤 |
| 审计可被软删语义污染 | `audit_log` 在 `soft_delete` 检查中被判“无软删列”，这是**正确的**（只追加表不应软删）；需在检查器里显式豁免 |

查询改写/写入补齐（新增代码，不改表）：

```php
// 写入审计时强制带组织上下文；审计失败不得静默吞掉（当前 PdoReviewRepository.php:195 明确吞异常）
$audit->execute([
    'actor_id' => $actorId, 'actor_type' => $actorType,
    'org_id' => $orgId,                       // 当前缺失
    'action' => 'payment.refund.approved',
    'object_type' => 'refund', 'object_id' => (string) $refundId,
    'before_json' => $before, 'after_json' => $after,
    'request_id' => $requestId,
]);
```

### 4.5 ADD 列模板

```sql
-- 适用于 L1/L2 缺时间列的表；逐表执行，禁止一次批量 DDL
ALTER TABLE payment
  ADD COLUMN created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) AFTER id;

ALTER TABLE payment
  ADD COLUMN updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3)
    ON UPDATE CURRENT_TIMESTAMP(3) AFTER created_at;
```

> `updated_at` 仅对“可变表”添加；只追加表加 `updated_at` 会诱导错误更新，属反模式。

---

## 5. 软删策略

### 5.1 现状

- 真正 `deleted_at` 只有 5 张：`listing, material, material_attachment, sc_message, user`。
- 55 张表**既无 `deleted_at` 也无 `status`**；92 张“done”里有大量只是有 `status`（状态机，不等于软删）。
- 语义冲突案例：`sc_message` 同时用 `status='deleted'` + `deleted_at`；但 `PdoMessagingRepository::messages()` 与 `conversations()` 的 `last_body` 子查询**都不过滤 `deleted_at/status`**，软删消息仍可被读出。

### 5.2 分类处置

| 类别 | 数量 | 表 | 动作 |
|---|---:|---|---|
| SD1 可变业务实体，应补 `deleted_at` | 21 | `address, listing_media, listing_stock, listing_tier_price, material_alias, material_attr, material_provenance, qc_report, review_reply, sc_bom_line, sc_comment_like, sc_contact, sc_conversation, sc_conversation_member, sc_file_share, sc_inspection, sc_material_issue, sc_quote_line, sc_service_reply, sc_task_dependency, settlement_line` | ADD `deleted_at`（+ 建议 `deleted_by`） |
| SD2 配置/字典，用启用位而非软删 | 8 | `attr_def, attr_option, ledger_account, package, permission, role, role_permission, sc_inventory_policy` | 用 `status/enabled`，不补 `deleted_at` |
| SD3 只追加/事件/聚合，禁止软删 | 25 | `ad_event, api_rate_limit, audit_log, credit_event, event_log, idempotency_key, ledger_entry, listing_review, material_credit, merchant_credit, payment_callback, sc_audit_chain, sc_db_optimization_run, sc_enterprise_metric, sc_file_download, sc_file_version, sc_followup_event, sc_inventory_forecast, sc_inventory_summary, sc_inventory_txn, sc_material_approval, sc_recommendation_event, sc_task_log, stock_balance, stock_txn` | 不补；明确写入只追加约束 |
| SD4 历史迁移表 | 1 | `legacy_part` | 冻结只读，不补 |

### 5.3 软删规范（建议写入开发规范）

1. 软删列统一 `deleted_at DATETIME(3) NULL`，配套 `deleted_by BIGINT UNSIGNED NULL`、`delete_reason VARCHAR(200) NULL`（新增列可选但推荐）。
2. 软删 = `UPDATE ... SET deleted_at=CURRENT_TIMESTAMP(3), deleted_by=?`，**不物理删除**；恢复 = 置 NULL。
3. 所有读取路径必须 `deleted_at IS NULL`，包括 JOIN 的子表与统计计数。
4. 只追加表（L3）**禁止** `deleted_at`；需要“作废”时用状态/冲正记录，不做行删除。
5. 与 `status` 的边界：`status` 表示流程状态，`deleted_at` 表示可见性；禁止再用 `status='deleted'` 代替（现有 `sc_message` 应统一）。
6. 触发 `ON DELETE CASCADE` 的 81 条外键在软删模式下不会触发，但**一旦有人误用硬删会级联清空**；硬删必须走 `bin/delete-guard.php` 人工确认（§11.9）。

### 5.4 已知漏过滤点（PHP）

- `PdoMessagingRepository::messages()`（第 94 行）：`sc_message` 未过滤 `deleted_at`。
- `PdoMessagingRepository::conversations()`（第 83 行）：`last_body` 子查询未过滤。
- `PdoCreditRepository::materials()`（第 58 行）：`material` JOIN 未过滤 `m.deleted_at`。
- `PdoCreditRepository::recalculateMaterial()`（第 79 行）：`MAX(grade)` 取自 `listing` 未过滤 `deleted_at/status`。
- `PdoMaterialImageRepository::setPrimary()`（第 66 行）：按 id 取图未过滤 `deleted_at`，可把已软删图片设为主图；`MAX(sort)`（第 50 行）同样未过滤。
- 其余 12 处标记经复核为误报（动态 WHERE 已含 `deleted_at`，如 `PdoCategoryCatalogRepository`、`PdoSellerListingRepository`）或维护脚本/测试。

---

## 6. 软删与唯一键冲突方案

### 6.1 冲突证据（当前唯一键均不含 `deleted_at`，也不含租户列）

| 表 | 唯一键 | 冲突场景 |
|---|---|---|
| `material` | `uk_material_code(code)`、`uk_material_part(brand_id, part_number, package_id)` | 软删后同编码料号无法重建；物理删除不可能（有附件/评论级联） |
| `user` | `uk_user_email(email)`、`uk_user_phone(phone)` | 注销用户（软删）后同邮箱/手机无法再注册；且手机号可能被他人复用 |
| `sc_material` | `uk_sc_material_part(part_no)` | **租户隔离缺陷**：两家企业的同名料号 `ABC-001` 互相冲突 |
| `sc_project` | `uk_sc_project_code(code)` | 同上，跨企业项目编码冲突 |
| `sc_supplier` / `sc_customer` / `sc_quote` / `sc_contract` / `sc_production_order` / `stocktake` | `code` / `*_no` 全局唯一 | 租户业务编码被平台级唯一约束“串租户” |
| `sc_inventory_policy` | `uk_inventory_policy(material_part, warehouse, enterprise_id)` | 唯一键**设计正确**，但 `PdoInventoryForecastRepository::savePolicy()` 的 INSERT 不写 `enterprise_id`，`ON DUPLICATE KEY UPDATE` 会把所有租户的策略写成同一行（NRULL） |

> 说明：MySQL 唯一索引中 NULL 可重复，但**软删行本身不会被排除**——只要行还在，`code` 就仍占用唯一值，所以“软删 + 旧唯一键”必然导致复用冲突。

### 6.2 方案 A（默认、零 DDL 风险）：业务键永不复用

- 软删即“退役编码”，新建必须换编码；提供 `restore` 接口恢复原行。
- 适用：`invoice_no/payment_no/settlement_no` 等票据类编号（本就不可复用）。
- 优点：不动唯一键、不触发删除治理；缺点：用户体验差，编码空间需规划。

### 6.3 方案 B（推荐用于“允许复用”的主数据）：生成列 + 活跃唯一键

```sql
-- 1) 新增生成列：仅活跃行保留业务键，软删行置 NULL（NULL 不参与唯一冲突）
ALTER TABLE material
  ADD COLUMN active_code VARCHAR(64)
    GENERATED ALWAYS AS (IF(deleted_at IS NULL, code, NULL)) STORED,
  ADD UNIQUE KEY uk_material_active_code (active_code);

ALTER TABLE user
  ADD COLUMN active_email VARCHAR(190)
    GENERATED ALWAYS AS (IF(deleted_at IS NULL, email, NULL)) STORED,
  ADD UNIQUE KEY uk_user_active_email (active_email);

-- 2) 租户内唯一：活跃键 + 租户
ALTER TABLE sc_material
  ADD COLUMN enterprise_id BIGINT UNSIGNED NULL,
  ADD COLUMN active_part_no VARCHAR(191)
    GENERATED ALWAYS AS (IF(deleted_at IS NULL, part_no, NULL)) STORED,
  ADD UNIQUE KEY uk_sc_material_active (enterprise_id, active_part_no);
```

约束与边界：

1. **保留旧唯一键**（`uk_material_code` 等），在过渡期旧键仍阻止“复用已删除编码”；新键只保证“活跃行不重复”。
2. 如确认允许复用，需 **DROP 旧唯一索引**——属破坏性 DDL，按删除治理人工确认后再做；**本文不建议、也不执行**。
3. 生成列对外不可写，`INSERT/UPDATE` 无需改代码；但 `SELECT *` 会多一列，需同步 ORM 字段白名单。
4. 生成列只解决“软删后复用”，不解决租户冲突；租户冲突必须靠 `(tenant_id, 业务键)` 复合唯一键。

### 6.4 租户唯一键修复清单（ADD 新索引，旧索引保留待人工决策）

```sql
ALTER TABLE sc_material ADD UNIQUE KEY uk_sc_material_tenant_part (enterprise_id, part_no);
ALTER TABLE sc_project  ADD UNIQUE KEY uk_sc_project_tenant_code (enterprise_id, code);
ALTER TABLE sc_supplier ADD UNIQUE KEY uk_supplier_tenant_code (owner_org_id, code);  -- 若采用 owner_org_id
ALTER TABLE reconciliation ADD UNIQUE KEY uk_recon_tenant (seller_org_id, type, biz_date);
```

> 新增唯一索引前先跑 §11.5 查重；存在重复则必须先人工归并/改编码，**不能靠删除数据解决**。

### 6.5 `ON DUPLICATE KEY` 修复

```php
// 反例（PdoInventoryForecastRepository.php:70）：enterprise_id 恒 NULL
INSERT INTO sc_inventory_policy (material_part,warehouse,lead_days,safety_days,service_level)
VALUES (?,?,?,?,?)
ON DUPLICATE KEY UPDATE lead_days=VALUES(lead_days), ...;

// 正例：显式带租户，并由会话注入
INSERT INTO sc_inventory_policy (enterprise_id,material_part,warehouse,lead_days,safety_days,service_level)
VALUES (?,?,?,?,?,?)
ON DUPLICATE KEY UPDATE lead_days=VALUES(lead_days), safety_days=VALUES(safety_days),
                        service_level=VALUES(service_level), updated_at=CURRENT_TIMESTAMP(3);
```

---

## 7. 视图 / 事件 definer 与视图安全

### 7.1 证据

| 对象 | definer | security | 风险 |
|---|---|---|---|
| `v_inventory_reservation_summary` | `patent@%` | `DEFINER` | 视图内为跨租户聚合（按 `material_id+warehouse+lot`，无企业维度） |
| `v_order_lifecycle` | `patent@%` | `DEFINER` | 列出全部订单/支付/结算，无租户谓词 |
| `v_sc_enterprise_360` | `patent@%` | `DEFINER` | 企业 360 含 GMV/响应率等敏感指标，`WHERE status='active'` 但无租户/授权过滤 |
| `v_sc_inventory_available` | `patent@%` | `DEFINER` | 按 `status='available'` 汇总，无企业维度 |
| `v_sc_open_shortages` | `patent@%` | `DEFINER` | 暴露所有项目缺口 |
| `ev_sc_inventory_summary_refresh` | `patent@%` | EVENT | 定时 `REPLACE INTO sc_inventory_summary`（REPLACE = 删除+插入语义，与删除治理冲突） |

`patent@%` 当前权限（实测）：`SUPER, WITH GRANT OPTION, DROP, FILE, ALTER, CREATE USER, EVENT, TRIGGER ... ON *.*`。

### 7.2 四类风险

1. **权限绕过**：视图 `SQL SECURITY DEFINER` 以 `patent` 身份执行。任何仅被授予 `SELECT ON 视图` 的低权账号，实际获得 `patent` 对基表的读取能力；一旦应用账号降权（029 方案），视图仍保留高权通路。
2. **definer 失效**：`patent@%` 是开发便利账号，生产应删除/禁用；删号后视图报 `The user specified as a definer does not exist`，形成隐性可用性风险。
3. **跨租户数据泄露**：5 个视图均无租户谓词，应用若直接查询视图即返回全租户数据；尤其 `v_sc_enterprise_360`、`v_inventory_reservation_summary`、`v_order_lifecycle`。
4. **事件隐式删除**：`REPLACE INTO` 在唯一键冲突时先 `DELETE` 再 `INSERT`；与 AGENTS.md“删除必须人工确认”冲突，且 `ON DELETE` 触发器/外键可能被间接触发。

### 7.3 修复建议（ADD / 新建视图，不改数据）

1. **专用 definer 账号**（新建，低权）：
   ```sql
   -- 参考 029_db_security_grants.sql，仅示例，需人工执行
   CREATE USER 'view_owner'@'10.%' IDENTIFIED BY '<STRONG_RANDOM>';
   GRANT SELECT ON mats_platform_next2.* TO 'view_owner'@'10.%';
   ```
2. **新视图 v2：`SQL SECURITY INVOKER` + 显式租户参数 + 明确列**（`CREATE OR REPLACE VIEW` 属 DDL，需评审窗口）：

   ```sql
   CREATE OR REPLACE SQL SECURITY INVOKER VIEW v_order_lifecycle_v2 AS
   SELECT o.id, o.order_no, o.buyer_org_id, o.seller_org_id, o.status AS order_status,
          o.total, o.paid_amount, o.refund_amount,
          p.payment_no, p.status AS payment_status, p.refunded_amount,
          s.settlement_no, s.status AS settlement_status, s.net_amount
   FROM sales_order o
   LEFT JOIN payment p ON p.order_id = o.id
   LEFT JOIN settlement s ON s.id = (
       SELECT sl.settlement_id FROM settlement_line sl
       WHERE sl.order_id = o.id LIMIT 1)
   WHERE o.buyer_org_id = @org_id OR o.seller_org_id = @org_id;
   ```

   > MySQL 视图不支持参数，`@org_id` 需调用方 `SET @org_id=?`；更稳妥的是**废除视图直查**，由仓储查询拼租户谓词。如果保留视图，必须同时做授权收敛。

3. **视图授权收敛**：应用账号只授业务表 SELECT/INSERT/UPDATE/DELETE，视图单独授 `SELECT`；禁止 `SELECT ON db.*` 附带视图。
4. **事件改写**（消除 REPLACE 的删除语义）：
   ```sql
   ALTER EVENT ev_sc_inventory_summary_refresh DISABLE;  -- 先停，人工确认
   -- 新事件体（INSERT ... ON DUPLICATE KEY UPDATE，不删除）：
   INSERT INTO sc_inventory_summary (material_part, warehouse, quantity, reserved, available, stock_value, refreshed_at)
   SELECT material_part, warehouse, SUM(quantity), SUM(reserved), SUM(quantity-reserved),
          SUM(quantity*unit_cost), NOW(3)
   FROM sc_inventory_lot WHERE status='available'
   GROUP BY material_part, warehouse
   ON DUPLICATE KEY UPDATE
     quantity=VALUES(quantity), reserved=VALUES(reserved), available=VALUES(available),
     stock_value=VALUES(stock_value), refreshed_at=VALUES(refreshed_at);
   ```
   > `ALTER EVENT` 与 DROP 同属破坏性变更，需人工确认；本文不执行。

---

## 8. 保留 / 归档 / 分区策略

### 8.1 容量基线（实测）

| 指标 | 值 |
|---|---:|
| 基表数 / 视图数 | 156 / 5 |
| 库大小 | 37.4 MB |
| 最大表 | `sc_db_optimization_task` 50,109 行；`legacy_part` 24,774 行；`material` 199 行；其余 < 200 行 |
| `max_connections` / buffer pool | 151 / 1024 MB（实测 `@@innodb_buffer_pool_size` = 1024 MB） |
| 事件调度器 | ON |

**结论：当前没有任何表达到分区门槛，不应为了“能力通过”而分区。** 先建立保留期与归档通道。

### 8.2 分区门槛与设计

- 触发条件（AND 满足其一）：单表 `table_rows ≥ 5,000,000`、`data+index ≥ 20 GB`、或按天写入且保留 > 12 个月。
- 候选：`event_log, stock_txn, sc_inventory_txn, audit_log, payment, sales_order, sc_message, integration_outbox`。
- MySQL 8.0 限制：分区表的**每个唯一键（含主键）必须包含分区列**，因此现有表 `ALTER ... PARTITION BY` 基本不可行（PK 不含 `created_at`）。
- 推荐：**新建分区影子表**（同构 + 复合主键 `(id, created_at)`），双写/回填后切换；旧表保留为只读归档，**删除旧表需人工确认**。

```sql
-- 仅示例，未执行；按 created_at 月分区、复合主键
CREATE TABLE event_log_p (
  id BIGINT UNSIGNED NOT NULL,
  event_type VARCHAR(64) NOT NULL,
  aggregate_type VARCHAR(64) NOT NULL,
  aggregate_id VARCHAR(64) NOT NULL,
  payload JSON NULL,
  occurred_at DATETIME(3) NOT NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id, created_at),
  KEY idx_event_p_time (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
PARTITION BY RANGE COLUMNS(created_at) (
  PARTITION p2026m11 VALUES LESS THAN ('2026-12-01'),
  PARTITION p2026m12 VALUES LESS THAN ('2027-01-01'),
  PARTITION p2027m01 VALUES LESS THAN ('2027-02-01'),
  PARTITION pmax VALUES LESS THAN (MAXVALUE)
);
```

### 8.3 保留期矩阵（建议写入 `sc_data_retention_policy`）

| 数据 | 热（主库索引） | 温（只读副本） | 保留上限 | 处置 |
|---|---|---|---|---|
| `audit_log` / `sc_audit_chain` | 90 天 | 1 年 | ≥ 7 年（WORM） | 不清理；归档到只读存储 |
| `sales_order` / `payment` / `refund` / `payout` / `invoice` / `contract` / `settlement` | 90 天 | 1 年 | 7 年（会计档案） | 归档表 + 校验后人工清理 |
| `stock_txn` / `sc_inventory_txn` / `event_log` | 30 天 | 180 天 | 2 年 | 按月归档 |
| `integration_outbox` / `integration_inbox` | 7 天 | 30 天 | 90 天 | 已发布/已消费归档 |
| `sc_message` | 30 天 | 1 年 | 3 年 | 软删行保留 180 天后人工评估 |
| `sc_user_presence` / `api_rate_limit` / `idempotency_key` | 7 天 | 30 天 | 30–90 天 | 可重建/可清理（人工确认） |
| `stg_*` | 7 天 | 30 天 | 30 天 | 导入完成后人工清理 |
| `legacy_part` | — | — | 只读保留 | 不清理 |
| `sc_db_optimization_*` | 最近 10 次 run | 全量 task 快照 | 1 年 | 归档后人工清理 |

### 8.4 归档流程（只做“读取 + 搬运”，删除永远最后人工确认）

1. 先用 `bin/archive-plan.php <cutoff>` 生成 `total/eligible/archive_ddl/move_sql`（现有 `ArchivePlanner` 的时间列定义**正确**：`sales_order.created_at, payment.created_at, stock_txn.occurred_at, sc_project_event.event_at, integration_outbox.created_at`）。
2. 新建归档表 `CREATE TABLE archive_<table> LIKE <table>`（如已存在则跳过）。
3. `INSERT INTO archive_x SELECT * FROM x WHERE 时间列 < cutoff`，记录行数 + `SHA-256` 校验。
4. 写 `sc_archive_manifest`（§9.1）留存批次、备份路径、审批人。
5. **删除源数据必须人工确认**，按 `DATABASE-DELETE-POLICY.md` 备份、展示 SQL/影响行数/回滚方案后执行；本文不提供 DELETE。

> 注意：`REPLACE INTO` 也属删除语义；§7.3 已建议改为 `ON DUPLICATE KEY UPDATE`，避免归档/汇总链路出现隐式删除。

---

## 9. 新表与索引建议（ADD ONLY，未执行）

### 9.1 `sc_archive_manifest`（归档批次账本，支撑人工确认留痕）

```sql
CREATE TABLE sc_archive_manifest (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  archive_table VARCHAR(64) NOT NULL,
  source_table VARCHAR(64) NOT NULL,
  cutoff DATE NOT NULL,
  rows_total BIGINT UNSIGNED NOT NULL DEFAULT 0,
  rows_archived BIGINT UNSIGNED NOT NULL DEFAULT 0,
  checksum_sha256 CHAR(64) NULL,
  backup_path VARCHAR(500) NULL,
  status ENUM('planned','archived','verified','failed') NOT NULL DEFAULT 'planned',
  approved_by VARCHAR(64) NULL,
  approved_at DATETIME(3) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_archive_batch (archive_table, cutoff),
  KEY idx_archive_status (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
COMMENT='归档批次账本（人工确认留痕）';
```

### 9.2 `sc_data_retention_policy`（保留策略注册表）

```sql
CREATE TABLE sc_data_retention_policy (
  table_name VARCHAR(64) NOT NULL,
  data_tier ENUM('L0','L1','L2','L3','L4','L5') NOT NULL,
  tenant_column VARCHAR(64) NULL,
  hot_days INT UNSIGNED NOT NULL DEFAULT 30,
  retain_days INT UNSIGNED NOT NULL DEFAULT 365,
  partition_key VARCHAR(64) NULL,
  soft_delete_mode ENUM('deleted_at','status','none') NOT NULL DEFAULT 'none',
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (table_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
COMMENT='数据保留与分区策略注册表';
```

### 9.3 索引建议（补租户列之后执行）

```sql
ALTER TABLE sc_task          ADD INDEX idx_task_tenant_status (enterprise_id, status, id);
ALTER TABLE sc_followup_case ADD INDEX idx_fu_tenant_status (enterprise_id, status, id);
ALTER TABLE sc_service_ticket ADD INDEX idx_ticket_tenant_status (enterprise_id, status, id);
ALTER TABLE sales_order      ADD INDEX idx_order_seller_org_closed (seller_org_id, status, created_at);
ALTER TABLE payment          ADD INDEX idx_payment_buyer_org (buyer_org_id, created_at);
ALTER TABLE sc_message       ADD INDEX idx_message_conv_active (conversation_id, deleted_at, id);
ALTER TABLE listing          ADD INDEX idx_listing_store_active (store_id, deleted_at, status);
```

> 说明：`create/update` 类查询必须命中租户列首列索引；避免新增重复索引，执行前用 `SHOW INDEX` 核对。

---

## 10. PHP 查询审计（material/platform）

### 10.1 扫描口径

- 扫描 516 个 PHP 文件，提取 829 条完整 SQL 语句（516 文件 / 915 个含 SQL 关键字字面量）。
- 标记规则：目标表在 `information_schema` 中存在租户列但语句无 6 类租户列 → 候选；目标表有 `deleted_at` 但语句无 → 候选。
- 误报主要来自：动态拼接 WHERE（如 `PdoCategoryCatalogRepository`）、维护/种子脚本（`bin/`）、测试文件（`tests/`）、全表一致性扫描（`DataConsistencyChecker`）。

### 10.2 已复核的真实问题（按风险排序）

| # | 位置 | 问题 | 影响 | 改写 |
|---|---|---|---|---|
| P0-1 | `views/pages/tasks.php:5` → `PdoTaskRepository::list()`（第 25 行）、`summary()`（第 79 行） | `list('', null, $status)` 与 `SELECT * FROM sc_task` 无 `enterprise_id/owner_user_id` 过滤；`/tasks` 页面路由（`Router.php:69`）**无 `permission` 也无 `Auth::check`**，匿名可访问 | 任何访问者可读**全部租户任务**及全局统计 | 增加 `enterprise_id=?`（会话租户）+ `owner_user_id` 可见性；页面路由补权限点；`summary` 按租户聚合 |
| P0-2 | `views/pages/enterprise-followup.php:4` → `PdoSupplyFollowupRepository::cases()`（55）、`find()`（63）、`summary()`（94） | 列表/详情/统计均无 `enterprise_id`；`/enterprise/followup`（`Router.php:64`）无鉴权 | 跨租户读跟单、事件、通知 | `WHERE enterprise_id=? AND status=?`；`find` 增加 `AND enterprise_id=?`；页面补权限点 |
| P0-3 | `views/pages/support.php:7` → `PdoServiceTicketRepository::find()`（46） | 以 URL `?t=` 直接按 id 取工单，无 `user_id/enterprise_id` 校验；`/support`（`Router.php:66`）无鉴权 | 任意访问者可查看他人工单及回复（IDOR） | `WHERE id=? AND (user_id=? OR enterprise_id=?)`；页面补登录与权限；`summary` 按租户 |
| P0-4 | `PdoInventoryForecastRepository::policy()`（76）、`savePolicy()`（70） | `sc_inventory_policy` 的 INSERT/SELECT 均忽略 `enterprise_id`，`ON DUPLICATE KEY` 全局覆盖 | 一家企业可覆盖他企业补货策略 | INSERT 带 `enterprise_id`，查询 `AND enterprise_id=?` |
| P1-1 | `PdoEnterpriseMaterialRepository::requests()`（32） | `$enterpriseId` 可空；为空时返回**全量申请**；`approve/procure`（56/79）在 `enterpriseId=null` 时跳过跨租户校验 | 无企业归属用户越权签核/采购 | 入口强制 `requireEnterpriseId()`，空则拒绝 |
| P1-2 | `PdoSalesOrderRepository::find()`（48）、`updateStatus()`（62） | 仅按 `order_no` 查询/更新，无买家/卖家归属过滤 | 订单号可枚举 → 越权读/改状态 | 增加 `AND (buyer_org_id=? OR seller_org_id=?)` |
| P1-3 | `PdoCreditRepository::materials()`（58）、`recalculateMaterial()`（79） | 未过滤 `material.deleted_at`、`listing.deleted_at/status` | 已删物料/下架商品进入信用评分 | JOIN 加 `m.deleted_at IS NULL`；`MAX(grade)` 加 `status='listed' AND deleted_at IS NULL` |
| P1-4 | `PdoMessagingRepository::messages()`（94）、`conversations()`（83） | `sc_message` 未过滤 `deleted_at`（仅 unread 子查询过滤了 `status`） | 软删消息仍返回正文 | 加 `AND deleted_at IS NULL AND status<>'deleted'` |
| P2-1 | `PdoMaterialImageRepository::setPrimary()`（66）、`MAX(sort)`（50） | 未过滤 `material_attachment.deleted_at` | 已删图片可设为主图/排序位错乱 | 加 `AND deleted_at IS NULL` |
| P2-2 | `PdoListingReview.php:61`、`PdoListingWriter.php:82`、`PdoReviewRepository.php:192` | 写 `audit_log` 不含 `org_id`（实测 5/5 NULL）；`PdoReviewRepository.php:195` 明确吞掉审计异常 | 租户级审计不可用 | 写入 `org_id/request_id`；审计失败至少降级告警，不静默 |
| P2-3 | `Router.php:448` 评论入口 | `entity_type/entity_id` 取自 `$_GET`，未校验实体归属 | 可对他租户实体评论 | 校验实体归属（material 公共、tenant 私有区分） |

> 页面鉴权现状：`Router.php:1380-1396` 只校验带 `permission` 的路由；`/tasks`、`/enterprise/followup`、`/support`、`/inventory`、`/comments` 等页面**既无 `permission` 也无 `Auth::check`**，匿名即可渲染并触发上述仓储查询。

### 10.3 已确认误报 / 已正确处理（避免误伤）

- `PdoCategoryCatalogRepository`、`PdoSellerListingRepository`、`PdoStoreRepository`：动态 WHERE 已含 `deleted_at IS NULL`，扫描器只看到字符串片段，**误报**。
- `PdoAuthRepository::attempt()`：已过滤 `u.deleted_at IS NULL`，**正确处理**（正面案例）。
- `DataConsistencyChecker`：全表扫描属设计意图，**非租户缺陷**。
- `bin/*`、`tests/*`：维护/测试 SQL，**不计入**。
- `MerchantContext`：`org_member → store` 解析店铺，`canAccessStore` 做校验，**正确处理**（正面案例，可作为统一租户上下文的实现参照）。
- `PdoFileRepository`：按 `owner_user_id + visibility` 过滤，`visibility='tenant'` 走 `enterprise_id`，**基本正确**。

### 10.4 统一接线建议（代码侧，非 DB 变更）

1. 新增 `TenantContext`（或复用 `TenantGuard`），在 `Api::dispatch` / `Router` 入口绑定 `org_id/enterprise_id/store_id`，**禁止从请求参数取租户**。
2. 仓储方法签名统一为 `method(..., TenantScope $scope)`；`list/search/export/report/aggregate` 类接口必须带 scope。
3. `bin/verify.php` 增加静态检查：仓储 SQL 若目标表在租户强制清单内，必须出现租户列（白名单例外）。
4. `tests/tenant-guard.php`、`tests/tenant-isolation.php` 保留并扩展为仓储级集成测试。

---

## 11. 验收 SQL（只读，可直接执行）

> 约定：所有查询均只读；期望值为本次实测基线，修复后应满足“期望”。

### 11.1 账本去重与覆盖

```sql
-- 去重单元 / issue 单元（期望：50,000 / 2,942 / 653 / 11,101）
SELECT COUNT(*) AS tasks,
       COUNT(DISTINCT table_name, capability) AS dedup_units,
       COUNT(DISTINCT CASE WHEN status='issue' THEN CONCAT(table_name,'|',capability) END) AS issue_units,
       SUM(status='issue') AS issue_tasks
FROM sc_db_optimization_task;

-- 本报告 6 能力：期望 882 单元 / 324 issue 单元 / 5,508 issue 任务
SELECT COUNT(DISTINCT table_name, capability) AS units,
       COUNT(DISTINCT CASE WHEN status='issue' THEN CONCAT(table_name,'|',capability) END) AS issue_units,
       SUM(status='issue') AS issue_tasks
FROM sc_db_optimization_task
WHERE capability IN ('timestamps','soft_delete','audit','tenant_scope','view_security','partition');

-- 未入账的基表（期望：8 行）
SELECT t.table_name
FROM information_schema.tables t
LEFT JOIN (SELECT DISTINCT table_name FROM sc_db_optimization_task) x
       ON x.table_name = t.table_name
WHERE t.table_schema = DATABASE() AND t.table_type = 'BASE TABLE'
  AND x.table_name IS NULL
ORDER BY t.table_name;

-- 未入账的视图（期望：5 行）
SELECT v.table_name
FROM information_schema.tables v
LEFT JOIN (SELECT DISTINCT table_name FROM sc_db_optimization_task) x
       ON x.table_name = v.table_name
WHERE v.table_schema = DATABASE() AND v.table_type = 'VIEW'
  AND x.table_name IS NULL;

-- 截断受害表（期望：store=20，其余 340）
SELECT table_name, COUNT(*) AS tasks
FROM sc_db_optimization_task
GROUP BY table_name
HAVING COUNT(*) < 340
ORDER BY tasks ASC;
```

### 11.2 租户隔离列（期望：0 行缺失；见附录 A.1 B 清单）

```sql
WITH must AS (
  SELECT 'ad_bill' AS t, 'store_id' AS c UNION ALL
  SELECT 'ad_event','store_id' UNION ALL
  SELECT 'api_token','org_id' UNION ALL
  SELECT 'contract','buyer_org_id' UNION ALL
  SELECT 'contract','seller_org_id' UNION ALL
  SELECT 'invoice','buyer_org_id' UNION ALL
  SELECT 'invoice','seller_org_id' UNION ALL
  SELECT 'ledger_voucher','org_id' UNION ALL
  SELECT 'payment','buyer_org_id' UNION ALL
  SELECT 'payment','seller_org_id' UNION ALL
  SELECT 'payment_callback','seller_org_id' UNION ALL
  SELECT 'payout','seller_org_id' UNION ALL
  SELECT 'reconciliation','seller_org_id' UNION ALL
  SELECT 'refund','buyer_org_id' UNION ALL
  SELECT 'refund','seller_org_id' UNION ALL
  SELECT 'sc_comment','enterprise_id' UNION ALL
  SELECT 'sc_customer','enterprise_id' UNION ALL
  SELECT 'sc_inventory_forecast','enterprise_id' UNION ALL
  SELECT 'sc_inventory_lot','enterprise_id' UNION ALL
  SELECT 'sc_inventory_summary','enterprise_id' UNION ALL
  SELECT 'sc_material','enterprise_id' UNION ALL
  SELECT 'sc_opportunity','enterprise_id' UNION ALL
  SELECT 'sc_project','enterprise_id' UNION ALL
  SELECT 'sc_search_index','enterprise_id' UNION ALL
  SELECT 'stock_balance','org_id' UNION ALL
  SELECT 'stock_lot','org_id' UNION ALL
  SELECT 'stock_reservation','org_id' UNION ALL
  SELECT 'stocktake','org_id'
)
SELECT m.t AS table_name, m.c AS missing_column
FROM must m
WHERE NOT EXISTS (
  SELECT 1 FROM information_schema.columns x
  WHERE x.table_schema = DATABASE() AND x.table_name = m.t AND x.column_name = m.c
)
ORDER BY m.t, m.c;
```

```sql
-- 全库租户列覆盖（当前期望：29 张，含 1 视图）
SELECT COUNT(DISTINCT table_name) AS tenant_tables
FROM information_schema.columns
WHERE table_schema = DATABASE()
  AND column_name IN ('tenant_id','org_id','enterprise_id','store_id','buyer_org_id','seller_org_id');
```

### 11.3 跨租户一致性 / 孤儿检查

```sql
-- 结算单与订单卖方不一致（期望 0）
SELECT COUNT(*) AS bad
FROM settlement s
JOIN settlement_line l ON l.settlement_id = s.id
JOIN sales_order o ON o.id = l.order_id
WHERE s.seller_org_id <> o.seller_org_id;

-- 拆单卖方与订单卖方不一致（期望 0）
SELECT COUNT(*) AS bad
FROM order_split x JOIN sales_order o ON o.id = x.order_id
WHERE x.seller_org_id <> o.seller_org_id;

-- 支付/订单孤儿（期望 0）
SELECT COUNT(*) AS bad FROM payment p LEFT JOIN sales_order o ON o.id = p.order_id WHERE o.id IS NULL;
SELECT COUNT(*) AS bad FROM listing l LEFT JOIN material m ON m.id = l.material_id WHERE m.id IS NULL;

-- 父软删、子可见（期望 0，发现即代表展示层缺陷）
SELECT COUNT(*) AS bad
FROM listing l JOIN material m ON m.id = l.material_id
WHERE l.deleted_at IS NULL AND m.deleted_at IS NOT NULL;

-- 补齐租户列后的模板（列存在后逐表执行）
-- SELECT COUNT(*) FROM sales_order_line c JOIN sales_order p ON p.id=c.order_id
--  WHERE c.enterprise_id IS NULL OR c.enterprise_id <> p.enterprise_id;
```

### 11.4 软删完整性

```sql
-- 各软删表当前软删行数（基线）
SELECT 'listing' AS t, COUNT(*) AS deleted FROM listing WHERE deleted_at IS NOT NULL
UNION ALL SELECT 'material', COUNT(*) FROM material WHERE deleted_at IS NOT NULL
UNION ALL SELECT 'material_attachment', COUNT(*) FROM material_attachment WHERE deleted_at IS NOT NULL
UNION ALL SELECT 'sc_message', COUNT(*) FROM sc_message WHERE deleted_at IS NOT NULL
UNION ALL SELECT 'user', COUNT(*) FROM user WHERE deleted_at IS NOT NULL;

-- 软删与 status 双写不一致（sc_message 期望：deleted_at 非空但 status<>'deleted' 为 0）
SELECT COUNT(*) AS inconsistent
FROM sc_message
WHERE (deleted_at IS NOT NULL AND status <> 'deleted')
   OR (deleted_at IS NULL AND status = 'deleted');
```

代码侧（PowerShell）：

```powershell
# 目标表读取是否漏 deleted_at：结果应逐条人工确认或为 0
Select-String -Path material/platform/app/**/*.php -Pattern 'FROM (listing|material|material_attachment|sc_message|`user`)' |
  Where-Object { $_.Line -notmatch 'deleted_at' }
```

### 11.5 唯一键冲突

```sql
-- 软删行与活跃行同业务键（material/user 重点关注，期望 0）
SELECT code, COUNT(*) AS c, SUM(deleted_at IS NULL) AS active
FROM material GROUP BY code HAVING COUNT(*) > 1;
SELECT email, COUNT(*) AS c, SUM(deleted_at IS NULL) AS active
FROM user GROUP BY email HAVING COUNT(*) > 1;

-- 跨租户业务键冲突（补齐 enterprise_id 后执行；当前可先按料号观察）
SELECT part_no, COUNT(*) AS c FROM sc_material GROUP BY part_no HAVING COUNT(*) > 1;
SELECT code, COUNT(*) AS c FROM sc_project GROUP BY code HAVING COUNT(*) > 1;
SELECT code, COUNT(*) AS c FROM sc_supplier GROUP BY code HAVING COUNT(*) > 1;

-- 策略表租户维度（期望：enterprise_id 非空行数 = 总行数）
SELECT COUNT(*) AS total, SUM(enterprise_id IS NULL) AS null_tenant FROM sc_inventory_policy;
```

### 11.6 视图 / 事件 definer 与安全

```sql
-- 期望修复后 0 行：非专用 definer 或非 INVOKER
SELECT table_name, definer, security_type
FROM information_schema.views
WHERE table_schema = DATABASE()
  AND (definer NOT LIKE 'view_owner@%' OR security_type <> 'INVOKER');

-- 当前基线：5 行 patent@% DEFINER（用于留证）
SELECT table_name, definer, security_type
FROM information_schema.views WHERE table_schema = DATABASE();

-- 事件 definer 与 REPLACE 语义（期望整改后：definer 非 patent@%，无 REPLACE）
SELECT event_name, definer, status,
       event_definition LIKE '%REPLACE INTO%' AS has_replace
FROM information_schema.events WHERE event_schema = DATABASE();

-- 高权账号（期望整改后无 SUPER / GRANT OPTION）
SHOW GRANTS FOR CURRENT_USER();
```

### 11.7 审计列

```sql
-- 租户强制表缺 created_at（期望 0；表清单取附录 A.1 B + L1/L2）
SELECT t.table_name
FROM information_schema.tables t
WHERE t.table_schema = DATABASE() AND t.table_type='BASE TABLE'
  AND t.table_name IN ('payment','refund','payout','invoice','contract','sc_project','sc_material','sc_customer','stock_balance','stock_lot','stocktake')
  AND NOT EXISTS (SELECT 1 FROM information_schema.columns c
    WHERE c.table_schema=DATABASE() AND c.table_name=t.table_name AND c.column_name='created_at');

-- 审计行租户归属（当前基线：5 / 5 为 NULL，整改后期望 0）
SELECT COUNT(*) AS total, SUM(org_id IS NULL) AS null_org,
       SUM(actor_id IS NULL) AS null_actor, SUM(request_id IS NULL) AS null_request
FROM audit_log;
```

### 11.8 归档 / 分区候选

```sql
-- 分区门槛（期望 0 行；超过阈值才进入分区设计）
SELECT table_name, table_rows,
       ROUND((data_length + index_length) / 1024 / 1024, 1) AS mb
FROM information_schema.tables
WHERE table_schema = DATABASE() AND table_type='BASE TABLE'
  AND (table_rows >= 5000000 OR (data_length + index_length) >= 20 * 1024 * 1024 * 1024)
ORDER BY table_rows DESC;

-- 归档候选（以 365 天为界，只读统计，不删除）
SELECT 'sales_order' AS t, COUNT(*) AS eligible FROM sales_order WHERE created_at < DATE_SUB(NOW(), INTERVAL 365 DAY)
UNION ALL SELECT 'payment', COUNT(*) FROM payment WHERE created_at < DATE_SUB(NOW(), INTERVAL 365 DAY)
UNION ALL SELECT 'stock_txn', COUNT(*) FROM stock_txn WHERE occurred_at < DATE_SUB(NOW(), INTERVAL 365 DAY)
UNION ALL SELECT 'integration_outbox', COUNT(*) FROM integration_outbox WHERE created_at < DATE_SUB(NOW(), INTERVAL 90 DAY);
```

### 11.9 删除治理（只验证，不执行删除）

```powershell
# 应被拒绝：任何 DELETE / REPLACE / ON DELETE CASCADE
php material/platform/bin/delete-guard.php --sql="DELETE FROM sc_project WHERE id=1"
php material/platform/bin/delete-guard.php --sql="REPLACE INTO sc_project (id) VALUES (1)"
php material/platform/bin/delete-guard.php --sql="ALTER TABLE x ADD FOREIGN KEY (id) REFERENCES y(id) ON DELETE CASCADE"
```

```sql
-- 当前库内 CASCADE 外键（81 条，软删模式下不触发；硬删禁止）
SELECT table_name, constraint_name, referenced_table_name, delete_rule
FROM information_schema.referential_constraints
WHERE constraint_schema = DATABASE() AND delete_rule = 'CASCADE'
ORDER BY table_name;
```

---

## 12. 最高价值 5 项（建议优先修复）

| 优先级 | 问题 | 证据 | 动作 |
|---|---|---|---|
| **P0-1** | **视图/事件 definer 提权 + 视图无租户谓词** | 5 视图 `DEFINER=patent@%`、`SQL SECURITY DEFINER`；`patent@%` 有 `SUPER/WITH GRANT OPTION/DROP`；`v_sc_enterprise_360`/`v_order_lifecycle` 无租户过滤；事件 `REPLACE INTO` 含删除语义 | 新建 `view_owner@%` 低权账号；视图改 `SQL SECURITY INVOKER` 或仓储直查带租户谓词；事件改 `ON DUPLICATE KEY UPDATE`；应用账号按 029 收敛 |
| **P0-2** | **24 张主表缺租户列 + PHP 查询实际越权（页面无鉴权）** | `payment/refund/payout/invoice/contract/sc_project/sc_material/stock_*` 无租户列；`/tasks`、`/enterprise/followup`、`/support?t=` 等页面无 `permission/Auth` 校验，`sc_inventory_policy` 无租户过滤 | 按 §3.3 ADD 列并回填；`TenantGuard` 接线；仓储 SQL 强制租户谓词；页面路由补权限点 |
| **P1-3** | **软删语义碎片化 + 读取漏过滤** | `deleted_at` 仅 5 表；21 张可变表无软删；`sc_message` 软删后仍被 `messages()/last_body` 读出；`status='deleted'` 与 `deleted_at` 双轨 | 按 §5 补列并统一语义；补齐 5 处读取过滤；只追加表显式豁免 |
| **P1-4** | **唯一键与软删/租户冲突** | `user.email/phone`、`material.code`、`sc_material.part_no`、`sc_project.code`、`sc_supplier.code` 全局唯一；`sc_inventory_policy` 唯一键含 `enterprise_id` 但代码不写该列 | 默认“编码不复用”；允许复用时用生成列唯一键（§6.3）；租户唯一键补 `(tenant, code)`；`savePolicy` 补 `enterprise_id` |
| **P2-5** | **审计链不可用 + 任务账本失真** | `audit_log.org_id` 5/5 NULL、仅 3 个写点；支付/退款/结算/租户变更无审计；50,000 任务仅 2,942 去重单元、5 视图 + 8 表未入账、`view_security/partition` 硬编码通过、`store` 被截断 | 审计写入补 `org_id/request_id` 并覆盖资金/租户动作；账本改为“去重单元 + 视图/全表覆盖 + 真实 definer/分区检查” |

---

## 13. 边界与人工确认

1. **本文不执行任何写操作**：所有 DDL/DML 均为建议文本；落库前需 DBA/负责人评审。
2. 以下动作属于**破坏性变更**，必须按 `docs/DATABASE-DELETE-POLICY.md` 人工确认：`DROP INDEX`、`ALTER ... DROP COLUMN`、`ALTER TABLE ... PARTITION`、`CREATE OR REPLACE VIEW`（覆盖旧定义）、`ALTER EVENT`、归档后 `DELETE`、以及任何 `REPLACE INTO`。
3. 本文的“回填”指 `UPDATE ... JOIN` 补租户列，属于数据写入，需维护窗口 + 备份 + 行数预估 + 回滚 SQL，**不在本任务执行范围**。
4. 软删不触发 `ON DELETE CASCADE`，但硬删会级联清空 81 条外键的子孙表；禁止用 `DELETE` 做“清理测试数据”。
5. 分区/归档的收益需要真实数据量支撑；当前库 37.4 MB、最大表 5 万行，**不建议现在分区**，先补保留策略与归档账本。
6. 应用账号现状 `patent@%` 为开发高权账号；生产按 `029_db_security_grants.sql` 建 `mats_app/mats_ro/mats_migrator/view_owner` 四类最小权限账号。
7. 检查器改造（§1.2）属代码变更，不在本次“只读审计”范围；建议作为独立任务排期。

---

## 附录 A 分类清单（去重后，按表）

### A.1 租户范围（122 张 issue 表 → 5 类）

**A1 平台字典 / 共享主数据（22，不强制租户列，误报）**
`category, brand, manufacturer, attr_def, attr_option, package, permission, role, role_permission, ledger_account, org, material, commission_rule, ad_slot, legacy_part, stg_bill, stg_constitute, stg_materiel, stg_order, sc_db_optimization_run, sc_db_optimization_task, sc_supplier`

> 说明：`org` 是租户根表（`id` 即租户）；`material`/`sc_supplier` 为平台共享目录，若未来需要企业私有，用 `owner_org_id NULL=平台公共` 而不是强制 `org_id`。

**A2 基础设施 / 会话 / 沙箱（12，不强制租户列）**
`api_rate_limit, idempotency_key, outbox, integration_inbox, integration_outbox, saga_instance, saga_step, sandbox_payment, sandbox_payment_split, sandbox_refund, sc_conversation, sc_user_presence`

**A3 子表 / 派生表（55，经父链表隔离；建议补冗余租户列）**
`bom(project_id), bom_line(bom_id), bom_upload(bom_id), listing_media(listing_id), listing_review(listing_id), listing_stock(listing_id), listing_tier_price(listing_id), location(warehouse_id), match_result(match_run_id/bom_line_id), match_run(bom_id), material_alias(material_id), material_attachment(material_id), material_attr(material_id), material_comment(material_id), material_credit(material_id), material_provenance(material_id), material_substitute(material_id), payment_split(payment_id), qc_report(qc_task_id/listing_id), qc_task(listing_id), quote_line(quote_id), receipt(order_id), reconciliation_item(reconciliation_id), sales_order_line(order_id), sc_allocation(sc_demand_id/sc_project_id), sc_alternative(sc_project_id), sc_bom(sc_project_id), sc_bom_line(sc_bom_id), sc_comment_like(sc_comment_id), sc_contact(sc_customer_id), sc_contract(sc_project_id), sc_conversation_member(conversation_id), sc_demand(sc_project_id), sc_file_download(file_id), sc_file_share(file_id), sc_file_version(file_id), sc_followup_event(case_id), sc_followup_notification(case_id), sc_forecast(sc_project_id), sc_inspection(sc_inventory_lot_id), sc_material_approval(request_id), sc_material_issue(production_order_id), sc_material_procurement(request_id), sc_message(conversation_id), sc_message_receipt(message_id), sc_production_order(sc_project_id), sc_quote(sc_project_id), sc_quote_line(sc_quote_id), sc_service_reply(ticket_id), sc_shortage(sc_project_id), sc_supplier_qualification(supplier_id), sc_task_dependency(task_id), settlement_line(settlement_id), shipment(order_id), stocktake_line(stocktake_id)`

> 注意：A3 的“可接受”前提是**父表已有租户列**。当前 `sc_project`、`sc_customer`、`sc_material`、`stocktake` 等父表缺列，因此这些子表在父表修复前**不构成有效隔离**，实际风险与 B 类同级。

**B 真实缺口主表（24，必须补，见 §3.3 目标列）**
`ad_bill, ad_event, api_token, contract, invoice, ledger_voucher, payment, payment_callback, payout, reconciliation, refund, sc_comment, sc_customer, sc_inventory_forecast, sc_inventory_lot, sc_inventory_summary, sc_material, sc_opportunity, sc_project, sc_search_index, stock_balance, stock_lot, stock_reservation, stocktake`

**C 历史 / 只追加表（9，建议补租户维度，禁止软删/updated_at）**
`credit_event, event_log, ledger_entry, sc_audit_chain, sc_inventory_txn, sc_project_event, sc_recommendation_event, sc_task_log, stock_txn`

### A.2 时间戳（103 张 issue 表 → 4 类）

**需补 `created_at`（31）**
`ad_slot, api_rate_limit, attr_def, attr_option, bom_line, brand, category, commission_rule, ledger_account, ledger_voucher, listing_tier_price, location, manufacturer, match_result, match_run, material_attr, material_substitute, package, permission, quote_line, receipt, role, role_permission, sales_order_line, sc_inventory_forecast, settlement_line, stg_bill, stg_constitute, stg_materiel, stg_order, stocktake_line`

**有等效时间列，`created_at` 可豁免（13）**
`ad_event, payment_callback, sc_inventory_summary, sc_db_optimization_run, org_member, sc_conversation_member, sc_message_receipt, stock_balance, listing_stock, material_credit, merchant_credit, sc_inventory_policy, sc_search_index`

**需补 `updated_at`（40）**
`ad_bill, address, api_token, bom_upload, contract, integration_inbox, integration_outbox, invoice, listing_media, material_alias, material_attachment, order_split, payment_split, payout, promotion_campaign, qc_report, reconciliation, reconciliation_item, refund, review_appeal, review_reply, sandbox_payment_split, sandbox_refund, sc_bom_line, sc_comment_like, sc_contact, sc_enterprise_member, sc_file_share, sc_followup_notification, sc_inspection, sc_material_approval, sc_material_issue, sc_quote_line, sc_service_reply, sc_supplier_qualification, sc_task_dependency, settlement, shipment, stock_lot, stocktake`

**只追加表，无需 `updated_at`（19）**
`audit_log, credit_event, event_log, idempotency_key, ledger_entry, listing_review, saga_step, sc_audit_chain, sc_enterprise_metric, sc_file_download, sc_file_version, sc_followup_event, sc_inventory_txn, sc_message, sc_project_event, sc_recommendation_event, sc_task_log, sc_user_presence, stock_txn`

**已达标（47，同时有 `created_at` + `updated_at`；账本内 44 张）**
`bom, legacy_part, listing, material, material_comment, material_provenance, material_review, merchant_kyc, merchant_profile, org, outbox, payment, project, qc_task, quote, saga_instance, sales_order, sandbox_payment, sc_allocation, sc_alternative, sc_bom, sc_comment, sc_contract, sc_conversation, sc_customer, sc_db_optimization_task, sc_demand, sc_enterprise, sc_file, sc_followup_case, sc_forecast, sc_inventory_lot, sc_material, sc_material_procurement, sc_material_request, sc_opportunity, sc_production_order, sc_project, sc_quote, sc_service_ticket, sc_shortage, sc_supplier, sc_task, stock_reservation, store, supplier, user`

### A.3 软删（55 张 issue 表 → 4 类）

**SD1 应补 `deleted_at`（21）**
`address, listing_media, listing_stock, listing_tier_price, material_alias, material_attr, material_provenance, qc_report, review_reply, sc_bom_line, sc_comment_like, sc_contact, sc_conversation, sc_conversation_member, sc_file_share, sc_inspection, sc_material_issue, sc_quote_line, sc_service_reply, sc_task_dependency, settlement_line`

**SD2 配置/字典，用启用位（8）**
`attr_def, attr_option, ledger_account, package, permission, role, role_permission, sc_inventory_policy`

**SD3 只追加/事件/聚合，禁止软删（25）**
`ad_event, api_rate_limit, audit_log, credit_event, event_log, idempotency_key, ledger_entry, listing_review, material_credit, merchant_credit, payment_callback, sc_audit_chain, sc_db_optimization_run, sc_enterprise_metric, sc_file_download, sc_file_version, sc_followup_event, sc_inventory_forecast, sc_inventory_summary, sc_inventory_txn, sc_material_approval, sc_recommendation_event, sc_task_log, stock_balance, stock_txn`

**SD4 历史迁移表（1）**
`legacy_part`（冻结只读，不补）

---

## 附录 B 证据复现命令

```powershell
# 只读连接与基线（PHP 已配置：patent/patent → mats_platform_next2）
php -r "new PDO('mysql:host=127.0.0.1;port=3306;dbname=mats_platform_next2;charset=utf8mb4','patent','patent');"

# 账本统计
php material/platform/bin/db-opt-queue-status.php

# 能力执行器状态（注意：view_security/partition 为伪通过）
php material/platform/bin/db-status.php

# 视图/事件 definer
mysql -upatent -ppatent mats_platform_next2 -e "SELECT table_name,definer,security_type FROM information_schema.views WHERE table_schema=DATABASE();"

# PHP 仓储接线检查（TenantGuard 是否被真正使用）
Select-String -Path material/platform/app/**/*.php -Pattern 'TenantGuard|TenantIsolationEngine'
```

关键源码位置：

- `material/platform/bin/db-capability-seed.php:8`（只取 BASE TABLE）、`:19`（50,000 截断）
- `material/platform/bin/db-capability-worker.php:31`（`definer` 硬编码 `''`）
- `material/platform/app/Data/DatabaseCapabilityEngine.php:23,24,25,37,38,39`（五项检查口径）
- `material/platform/database/028_db_summary_views.sql`（视图 + 事件 + REPLACE）
- `material/platform/database/029_db_security_grants.sql`（权限收敛参考，未执行）
- `material/platform/app/Data/TenantGuard.php`、`app/Data/TenantIsolationEngine.php`（已实现、未接线）
- `material/platform/app/Security/MerchantContext.php`（店铺租户解析正面案例）
- `material/platform/app/Router.php:64-69`（无鉴权页面路由）、`:1380-1396`（仅 `permission` 路由被校验）、`:448`（评论实体参数来自 `$_GET`）
- `material/platform/views/pages/tasks.php:5`、`enterprise-followup.php:4`、`support.php:7`（仓储调用未带租户）

---

## 附录 C 账本覆盖差异（用于修复任务生成器）

| 差异 | 明细 |
|---|---|
| 未入账基表（8） | `supplier, supplier_material, supplier_offer, uom, user, user_identity, verification, warehouse` |
| 未入账视图（5） | `v_inventory_reservation_summary, v_order_lifecycle, v_sc_enterprise_360, v_sc_inventory_available, v_sc_open_shortages` |
| 截断尾表（1） | `store`：仅 20 条任务（`primary_key` ×17 + `engine` ×3），应有 340 条；其 `tenant_scope` 未生成 |
| 伪通过（2 能力 × 2,499） | `view_security`（definer 置空 + 只扫基表）、`partition`（无条件 done） |
| 建议 | 任务生成改为“基表 + 视图 + 每个 `(表,能力)` 只生成 1 条（surface 作为 evidence 字段）”，即从 50,000 条压缩为约 3,000 单元，避免重复与截断 |
