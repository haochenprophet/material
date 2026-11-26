# 数据库 Schema/约束域优化方案（DB-AGENT-SCHEMA）

> 范围：`mats_platform_next2`（MySQL 8.0.28）· 任务账本 `sc_db_optimization_task` 50,000 条 / 11,101 条 issue
> 本域：主键 / 引擎 / 字符集 / 外键 / CASCADE / CHECK / 唯一键 / 命名 / 注释
> 方式：只读 `information_schema` + 账本只读 SQL + 迁移文件抽样；**不改库、不改其它文件、不执行删除**
> 日期：2026-11-26

---

## 0. 结论摘要（TL;DR）

1. **11,101 条 issue 是 17 个 surface 的重复计数**。按 (capability, table) 去重后只有 **653 个单元**；本域 9 项能力占 **5,457 行 / 321 个单元**，经实际库核对后**真正需要处置约 116 个单元**，**误报/不适用约 161 个**，另有 57 个账本内单元是"合理但需告知"的 CASCADE 明细级联。
2. **主键、引擎两项零问题**（156/156 表都有主键且全为 InnoDB），本域最大噪声源是 **CHECK（138 表被标记，82 表属误报）** 与 **唯一键（48 表被标记，45 表属误报/不适用）**。
3. **CASCADE 是策略问题而非结构缺陷**：81 条 CASCADE 外键 / 71 张子表中，真正高风险的只有 **12 条**（合同、收款、发货、放款、outbox、KYC、认证、项目合同、库存流水等），其余 44 条是合理的明细行级联。
4. **审计本身有覆盖缺口**：50,000 是配额截断（完整应为 53,040），`supplier / supplier_material / supplier_offer / uom / user / user_identity / verification / warehouse` 8 张表**从未生成任务**，`store` 只覆盖 20/340 个单元；账本里的 P0/P1/P2 是**生成序号**（P0 = 第 1–500 条 = ad_bill+ad_event），不是风险分级。
5. 可安全自动执行的只有三类：**新建 2 张登记表**、**16 个外键预备索引（ADD INDEX）**、**2 个已验重唯一键（ADD UNIQUE INDEX）**；CHECK / 外键约束 / 注释 / 字符集 / CASCADE 改向**一律不能自动执行**，原因与 SQL 见 §5。

---

## 1. 口径与方法

### 1.1 库与账本事实（只读核对）

| 事实 | 值 | 证据 |
|---|---:|---|
| 基表 | 156 | `information_schema.TABLES … TABLE_TYPE='BASE TABLE'` |
| 视图 | 5 | `v_order_lifecycle`、`v_inventory_reservation_summary`、`v_sc_inventory_available`、`v_sc_enterprise_360`、`v_sc_open_shortages` |
| 引擎 | InnoDB 156 / 156 | 无 MyISAM、无 MEMORY |
| 主键 | 156 / 156 | 无一张表缺主键 |
| 字符集 | utf8mb4 155；utf8_general_ci 1（`stg_materiel`） | 视图 collation 为 NULL，不计 |
| 外键 | 160 条 / 92 张子表 / 46 张父表 | 删除规则：CASCADE 81、NO ACTION 64、SET NULL 12、RESTRICT 3 |
| CHECK | 14 条 / 9 张表 | `listing`2、`listing_stock`1、`listing_tier_price`1、`material_review`5、`merchant_kyc`1、`sandbox_payment`1、`sandbox_refund`1、`stock_balance`1、`stock_reservation`1 |
| 唯一（除主键）索引 | 108 张表有；48 张表无 | 见 §2.6 |

### 1.2 50,000 是怎么来的（决定了哪些表没被检查）

`bin/db-capability-seed.php` 用三重循环 `表 → 能力 → surface`，`$count=max(1,min(50000,…))`，`$n>50000` 时 `break 3`：

```
156 表 × 20 能力 × 17 面 = 53,040          完整覆盖所需
147 表 × 20 能力 × 17 面 = 49,980
+ store 20 个单元（primary_key 17 + engine 3）
= 50,000                                  实际生成
```

- 表按 `table_name` 字典序枚举，第 148 张是 `store`，配额在 `store` 的第 20 个单元耗尽 → **字典序在 `store` 之后的 8 张表 0 任务**；
- `store` 只覆盖 `primary_key`（17 面）与 `engine`（3 面），**其余 18 项能力未检查**；
- 账本 `priority` 由序号决定：`n≤500 → P0`、`n≤5000 → P1`、其余 P2。**P0 实际只有 ad_bill(340)+ad_event(160)**。后续一律用"风险分级"，不沿用账本优先级。

### 1.3 去重漏斗

| 层级 | 数量 |
|---|---:|
| 账本 issue 行 | 11,101 |
| 去重 (capability, table) | **653** |
| 本域 9 能力去重单元 | **321**（占 49.2%） |
| ├ 账本内真实需处置 | **103** |
| ├ 账本内误报/不适用 | **161** |
| └ 账本内合规信号（CASCADE 中/低） | **57** |
| 账本外真实（规则漏报，需补登记） | **13**（外键悬空 12 表 + `verification` CASCADE） |
| **本域真实需处置合计** | **116** |

### 1.4 9 项能力的判定规则（来自 `app/Data/DatabaseCapabilityEngine.php`）

| 能力 | 规则（原文） | 固有缺陷 |
|---|---|---|
| primary_key | `in_array('PRIMARY')` | 无 |
| engine | `engine == InnoDB` | 无 |
| charset | collation 前缀 `utf8mb4` | 忽略视图 / 不含表级排序规则混用检查 |
| foreign_keys | `fks !== []` | **只看"整表有没有外键"**，无法发现"某列悬空"，也无法区分父表/字典表 |
| cascade | 统计 `delete_rule='CASCADE'` 的条数 | 只做"存在即告警"，不区分级联合理性；漏未枚举表 |
| check_constraints | `checks > 0` | **只做"有无"**，忽略 ENUM 本身已约束取值域 |
| unique_keys | 存在非 PRIMARY 的唯一索引 | **忽略复合主键/主键即业务键**，也忽略追加型日志本不需要唯一键 |
| comments | `comment != ''` | 仅表注释，不含列注释 |
| naming | 仅 `^[a-z][a-z0-9_]*$` 匹配**表名** | **完全不检查列名保留字**（漏报，见 §2.7） |

---

## 2. 逐能力真实问题（已按表去重）

| 能力 | issue 行 | 去重表数 | 判定真实 | 误报 | 结论 |
|---|---:|---:|---:|---:|---|
| primary_key | 0 | 0 | 0 | 0 | 156/156 有主键，**零问题** |
| engine | 0 | 0 | 0 | 0 | 156/156 InnoDB，**零问题** |
| charset | 17 | 1 | 1 | 0 | 仅 `stg_materiel` |
| foreign_keys | 1,037 | 61 | **39** | 34 | 27 表悬空列 + 12 表部分覆盖漏报 |
| cascade | 1,156 | 68 | **12 高 / 15 中 / 44 低** | — | 81 条 CASCADE 全量重分级 |
| check_constraints | 2,346 | 138 | **56**（52 平台 + 4 暂存） | 82 | 其余 82 表无金额/数量/比例域 |
| unique_keys | 816 | 48 | **3** | 45 | 2 可加、1 需重设计 |
| naming | 0 | 0 | 0（**漏报**） | — | `stg_*` 保留字列 + `key` 列 |
| comments | 85 | 5 | 5 | 0 | 4 张为空 `stg_*`，价值低 |
| **合计** | **5,457** | **321** | **约 116**（账本内 103 + 漏报 13） | **约 161** | 另有 57 条账本内合规级联信号（中 13 + 低 44） |

> 说明：CASCADE 真实表数 71 比账本 68 多 3（`supplier_material`、`supplier_offer`、`verification` 未生成任务）；外键另有 12 张"部分覆盖"表被规则漏报。账本 321 = 103 真实 + 161 误报 + 57 合规信号，可完整闭合。

### 2.1 主键 / 引擎（确认误报为 0）

- `primary_key`、`engine` 两项 **issue 行数为 0**，不是"检查通过得侥幸"，而是 156 张基表全部 `PRIMARY` 且 `InnoDB`。这两项 2502+2516 条任务全部是 `done`，**无需任何动作**，只需在 §4 新表里登记为 `not_applicable` 以免后续审计重复排期。

### 2.2 字符集（1 张表）

| 表 | 现状 | 判定 |
|---|---|---|
| `stg_materiel` | `utf8_general_ci`（其余 155 张 `utf8mb4_0900_ai_ci`） | **真实但不自动改**：`stg_*` 是遗留 ETL 落地表（5W1H 列、`double` 金额、`from/to/where` 保留字列），来源见 `generated/mats_platform_next2/001_master.sql`。转为 utf8mb4 需同步验证采集端写入与 24k 行 `legacy_part` 的关联查询，属跨系统改造 |

### 2.3 外键（61 表被标记 → 39 表真实）

**误报 34 表**（父表 / 字典表 / 追加型日志 / 暂存表，本身无父可引用，缺外键是正确的）：
`ad_slot, api_token, brand, idempotency_key, integration_inbox, integration_outbox, ledger_account, ledger_voucher, legacy_part, manufacturer, org, package, payment_callback, permission, reconciliation, reconciliation_item, role, saga_instance, sandbox_payment, sc_audit_chain, sc_conversation, sc_customer, sc_db_optimization_run, sc_db_optimization_task, sc_inventory_forecast, sc_inventory_summary, sc_material, sc_project, sc_search_index, sc_supplier, stg_bill, stg_constitute, stg_materiel, stg_order`

**真实缺口 27 表**（整表无外键，但存在非多态 `*_id` 业务列）：
`audit_log, credit_event, event_log, sc_comment, sc_comment_like, sc_conversation_member, sc_enterprise, sc_file, sc_file_download, sc_file_share, sc_file_version, sc_followup_case, sc_followup_event, sc_followup_notification, sc_inventory_policy, sc_material_approval, sc_material_procurement, sc_material_request, sc_message, sc_message_receipt, sc_recommendation_event, sc_service_reply, sc_service_ticket, sc_task, sc_task_dependency, sc_task_log, sc_user_presence`

**漏报 12 表**（表有外键，但另有关键列悬空，规则查不出）：
`ad_event(listing_id)`, `address(user_id)`, `listing_stock(lot_id)`, `material_comment(user_id)`, `order_split(store_id)`, `payout(operator_id)`, `refund(settlement_id/operator_id/approver_id)`, `review_appeal(resolver_id)`, `sc_enterprise_member(user_id)`, `stock_balance(lot_id)`, `stock_reservation(lot_id)`, `stocktake_line(lot_id/location_id)`

**不可建外键的多态/外部列**（列入"不应自动改"，统计时已剔除）：`object_id/entity_id/aggregate_id/biz_id/ref_id/request_id/external_id/event_id/external_refund_id/run_id/subject_id/account_id/product_id`。

### 2.4 CASCADE（81 条外键 / 71 张子表，12 高风险）

按"被删父对象 → 子记录性质"分级：

**高风险 12 条（资金 / 合同 / 合规 / 审计流水 / 生产凭证，建议改 RESTRICT 或软删除）**

| 约束 | 父表 → 子表 | 风险 |
|---|---|---|
| `fk_contract_order` | sales_order → contract | 删订单即删合同（留档义务） |
| `fk_receipt_order` | sales_order → receipt | 删订单即删收货验收凭证 |
| `fk_shipment_order` | sales_order → shipment | 删订单即删发货单 |
| `fk_payout_settlement` | settlement → payout | 删结算即删放款（资金） |
| `fk_outbox_event` | event_log → outbox | 删事件即删**待发**消息 → 事件丢失 |
| `fk_kyc_store` | store → merchant_kyc | 删店铺即删 KYC 资料（合规） |
| `fk_verification_org` | org → verification | 删组织即删认证资料（合规） |
| `fk_sc_contract_project` | sc_project → sc_contract | 删项目即删合同 |
| `fk_sc_txn_lot` | sc_inventory_lot → sc_inventory_txn | 删批次即删库存流水（审计） |
| `fk_sc_inspection_lot` | sc_inventory_lot → sc_inspection | 删批次即删质检记录 |
| `fk_sc_po_project` | sc_project → sc_production_order | 删项目即删生产单 |
| `fk_prov_material` | material → material_provenance | 删物料即删溯源凭证（追溯/合规） |

**扇出最危险的两个父对象**：`material` 级联 11 张子表，`sc_project` 级联 10 张子表（BOM/报价/合同/生产单/缺料/预测全被连带删除）。

**中风险 15 张表 / 17 条外键**（业务聚合子对象，删除语义合理但需在删除审批中提示）：
`fk_bom_project, fk_merchant_store, fk_campaign_store, fk_sc_alloc_project, fk_sc_alt_project, fk_sc_bom_project, fk_sc_demand_project, fk_sc_forecast_project, fk_sc_opp_customer, fk_sc_event_project, fk_sc_quote_project, fk_sc_shortage_project, fk_sc_supplier_qual, fk_supplier_material_material, fk_supplier_material_supplier, fk_supplier_offer_material, fk_supplier_offer_supplier`

**低风险 44 张表**：明细行/附属/关系表（`sales_order_line`、`listing_tier_price`、`bom_line`、`role_permission`、`saga_step`、`payment_split`、`sc_bom_line`、`sc_quote_line`、`sandbox_*` 等），级联是正确设计，**不应修改**。

**审计误差**：账本报 60 表 ×1 + 8 表 ×2 = 76 条；真实 81 条 / 71 表，漏 `supplier_material`(2)、`supplier_offer`(2)、`verification`(1)。

### 2.5 CHECK（138 表标记 → 56 表需评审，82 表误报）

现有 14 条 CHECK 只落在 9 张表，覆盖模式是"金额 ≥0 / 评分 1–5 / 数量 >0"，说明项目已有此约定但未推广。

**误报 82 表**：无金额/数量/比例/百分比列，或取值域已由 `ENUM` 保证——`status/state/type/kind` 这类列中 **112 列 / 100 张表已是 ENUM 域**，仅 3 张遗留暂存表用 `varchar(45)`、1 张用 `text` 表示 status。对字典/配置/日志/事件/关系表加 CHECK 无收益。

**需评审 56 表**：含 `amount/price/cost/qty/quantity/rate/score/percent/balance/on_hand/reserved/budget/deposit/discount/commission/fee/tax` 等列。其中 4 张是 `stg_*`（不应加，见 §5.6），52 张平台表可分批。

**明确"不应加 CHECK"的列（负值语义合法）**：
`stock_txn.qty`、`sc_inventory_txn.quantity`（出入库正负号）、`credit_event.delta`、`stocktake_line.diff_qty`（盘点差异）、`reconciliation_item.diff`、`sc_shortage.gap_qty`（若以 0 表示无缺口则 `>=0` 可）。

### 2.6 唯一键（48 表标记 → 2 可加 + 1 需重设计 + 45 误报）

| 类别 | 表 | 判定 |
|---|---|---|
| 主键即业务键/复合主键，**定义上已唯一** | `idempotency_key(key,scope)`、`stock_balance(material_id,warehouse_id,lot_id)`、`sc_inventory_summary(material_part,warehouse)`、`org_member(org_id,user_id)`、`role_permission(role_id,permission_id)`、`api_rate_limit(token_id,window_start)`、`material_credit(material_id)`、`merchant_credit(store_id)`、`sc_audit_chain(seq)` | 误报（9 张） |
| 追加型日志/事件/流水/边表，**无自然唯一键** | `ad_event, audit_log, credit_event, event_log, bom_upload, listing_review, match_result, match_run, outbox, integration_inbox/outbox, payment_callback, qc_report, qc_task, review_appeal, review_reply, sc_comment, sc_project_event, sc_recommendation_event, sc_service_reply, sc_task_log, sc_followup_event/notification, saga_step` 等 | 不适用（约 32 张） |
| 遗留 ETL 暂存 | `stg_bill, stg_constitute, stg_materiel, stg_order` | 不动（4 张） |
| **可加** | `listing_media(listing_id, path)`（0 行、0 重复）；`payment_split(payment_id, account_type, account_id)`（0 行、0 重复） | 真实（2 张） |
| **需先重设计** | `material_attachment`：已有 `deleted_at` 软删除，`UNIQUE(material_id,sha256)` 会阻止软删后重传，不能直接加 | 需评审（1 张） |

### 2.7 命名（0 issue 属漏报）

`naming` 规则只校验表名。实际库中：

- **`stg_*` 使用 MySQL 保留字/关键字作列名**：`from`（保留字）、`where`（保留字）、`when/what/why/how/who`、`time`、`type`、`status`、`location`、`person`、`remark`、`action`、`text`、`quantity`、`univalent`、`approve`（见于 `stg_bill`/`stg_materiel`/`stg_order`/`stg_constitute`）；
- `idempotency_key.key` 的 `key` 是保留字（必须反引号）；
- **双代并表**：`user`/`supplier`/`material`/`contract`/`quote`/`project` 与 `sc_*` 同义表并存（`material` 199 行、`sc_material` 0 行；`supplier` 0 行、`sc_supplier` 0 行），外键仍指向旧表（如 `org_member.user_id → user`）。

判定：**真实存在，但属"不可自动改"**——改列名会破坏 ETL 与既有外键，属跨系统迁移。

### 2.8 注释（5 张表）

`review_appeal`、`stg_bill`、`stg_constitute`、`stg_materiel`、`stg_order` 表注释为空（后 4 张为 0 行 ETL 表）。补齐需 `ALTER TABLE … COMMENT`，超出本方案白名单，列入 §5。

---

## 3. 误报结论（哪些是全局配置表/字典表导致）

1. **`foreign_keys` 34 张误报**全部是"无父可引"的根表：字典/配置（`brand, manufacturer, package, permission, role, org, ledger_account, ad_slot, api_token`）、追加型日志（`idempotency_key, integration_inbox/outbox, payment_callback, saga_instance, sc_audit_chain`）、外部/暂存（`legacy_part, stg_*`）、账本自身（`sc_db_optimization_*`）等——其中 `category/uom/warehouse/location/store/commission_rule` 本身有外键，未被标记，不属误报。
2. **`check_constraints` 82 张误报**是"ENUM 已约束 + 无数量金额域"的字典/配置/日志表——`check_constraints` 的规则只要"没有 CHECK 就告警"，等价于把 94% 的表标记为问题，**不构成可执行信号**。
3. **`unique_keys` 45 张误报**中 9 张是"复合主键/主键即业务键已唯一"，约 32 张是追加型日志（本就不该有唯一键），4 张是遗留 ETL 暂存表。**该规则把"主键之外没有唯一索引"当成缺陷，本身不成立**（主键也是唯一键）。
4. **`cascade` 不是误报，是"合规告警"**：81 条里 44 条低风险属正确级联，不应改动；但 12 条高风险需纳入删除审批（与 `AGENTS.md` / `DATABASE-DELETE-POLICY.md` 对齐）。
5. **两项零问题**：`primary_key`、`engine` 完全通过，156 张表无一例外。
6. **真正被规则漏掉的问题**：外键悬空列（12 表漏报 + 27 表误判为"无外键"）、`stg_*` 保留字列、`store` 与 8 张表未检查。

---

## 4. 可自动执行方案（P0/P1/P2）

> **执行边界**：只允许 `CREATE TABLE IF NOT EXISTS`（新表）、`ADD INDEX`、`ADD UNIQUE INDEX`；不修改任何既有列、不建约束、不删不改数据行。所有 DDL 均带幂等前置检查。
>
> **域边界（避免与其它 agent 重复）**：缺 `created_at/updated_at` 归 timestamps 域、缺 `tenant_id/org_id/enterprise_id` 归 tenant 域、缺 `deleted_at` 归 soft_delete 域、缺 `created_at` 审计列归 audit 域、宽表/TEXT/JSON/行量/分区归对应域；本域**不需要 `ADD COLUMN`**，只做约束/键/引擎/字符集/命名/注释的判定与登记。

### 4.0 执行顺序（可回放）

1. **变更前快照**（只读，落文件）：`information_schema.TABLES/COLUMNS/STATISTICS/REFERENTIAL_CONSTRAINTS` 全量导出，作为 §7 第 6 项对比基线；
2. P0-1 建 `sc_db_schema_finding` → 回填 321 单元 → 回写误报分类；
3. P0-3 登记 8 张未审表 + `store` 部分覆盖；
4. P0-2 建 `sc_db_cascade_guard` → 回填 81 条 CASCADE 并分级；
5. P1-1 逐条幂等执行 16 个索引；P1-2 先验重再执行 2 个唯一键；
6. 跑 §7 验收 SQL；7. 任一步失败按 §6 回滚（回滚本身属删除，需人工确认）。

> 注：登记表中的 `severity` 由**风险**赋予（CASCADE 高→P0、外键/CHECK→P1、唯一键/注释/字符集→P2），**不沿用账本按序号生成的 P0/P1/P2**。

### P0（本周，零业务风险）

#### P0-1 建"去重发现台账" `sc_db_schema_finding`（新表）

一行 = 一个 (表, 能力) 单元，替代 17 个 surface 的重复计数。

```sql
CREATE TABLE IF NOT EXISTS sc_db_schema_finding (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  database_name VARCHAR(64) NOT NULL DEFAULT 'mats_platform_next2',
  table_name VARCHAR(64) NOT NULL,
  capability VARCHAR(40) NOT NULL,
  finding_key VARCHAR(160) NOT NULL,
  severity ENUM('P0','P1','P2','info') NOT NULL DEFAULT 'P2',
  classification ENUM('real','false_positive','not_applicable','needs_review') NOT NULL DEFAULT 'needs_review',
  action ENUM('none','add_index','add_unique','add_constraint','manual_only','register') NOT NULL DEFAULT 'register',
  evidence_json JSON NULL,
  status ENUM('open','accepted','rejected','done') NOT NULL DEFAULT 'open',
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_finding (database_name, table_name, capability, finding_key),
  KEY idx_finding_class (classification, severity, table_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
  COMMENT='去重 schema 发现台账：一行=表+能力，不按 surface 重复';
```

回填 321 个单元（幂等）：

```sql
INSERT INTO sc_db_schema_finding
  (database_name, table_name, capability, finding_key, severity, classification, action, evidence_json, status)
SELECT database_name, table_name, capability,
       COALESCE(JSON_UNQUOTE(JSON_EXTRACT(finding_json,'$.finding')),''),
       CASE capability
         WHEN 'cascade' THEN 'P0'
         WHEN 'foreign_keys' THEN 'P1'
         WHEN 'check_constraints' THEN 'P1'
         WHEN 'unique_keys' THEN 'P2'
         WHEN 'charset' THEN 'P2'
         WHEN 'comments' THEN 'P2'
         ELSE 'P2' END,
       'needs_review',
       CASE capability
         WHEN 'cascade' THEN 'manual_only'
         WHEN 'foreign_keys' THEN 'manual_only'
         WHEN 'check_constraints' THEN 'manual_only'
         WHEN 'charset' THEN 'manual_only'
         WHEN 'comments' THEN 'manual_only'
         ELSE 'none' END,
       JSON_OBJECT('issue_rows',COUNT(*),'surfaces',COUNT(DISTINCT surface),
                   'sample_finding',MIN(JSON_UNQUOTE(JSON_EXTRACT(finding_json,'$.finding')))),
       'open'
FROM sc_db_optimization_task
WHERE status='issue'
GROUP BY database_name, table_name, capability,
         COALESCE(JSON_UNQUOTE(JSON_EXTRACT(finding_json,'$.finding')),'')
ON DUPLICATE KEY UPDATE evidence_json=VALUES(evidence_json);
```

回写已核实的误报（只改新表，不碰业务表）：

```sql
-- ① 主键/引擎/命名：规则未覆盖或完全通过
UPDATE sc_db_schema_finding SET classification='not_applicable', action='none', status='done'
WHERE capability IN ('primary_key','engine','naming');

-- ② CHECK：无金额/数量/比例列 → 无域约束需求
UPDATE sc_db_schema_finding f SET classification='not_applicable', action='none', status='done'
WHERE f.capability='check_constraints'
  AND NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS c
    WHERE c.TABLE_SCHEMA='mats_platform_next2' AND c.TABLE_NAME=f.table_name
      AND c.DATA_TYPE IN ('decimal','int','bigint','smallint','tinyint','double')
      AND c.COLUMN_NAME REGEXP '(amount|price|cost|qty|quantity|rate|score|percent|balance|on_hand|reserved|available|weight|budget|spent|commission|fee|deposit|discount|tax)'
      AND c.COLUMN_NAME NOT REGEXP '(_id$|^id$)')
  AND f.table_name NOT LIKE 'stg\_%';

-- ③ 唯一键：主键/复合主键已唯一 + 追加型日志 + ETL 暂存
UPDATE sc_db_schema_finding SET classification='not_applicable', action='none', status='done'
WHERE capability='unique_keys'
  AND (table_name IN ('idempotency_key','stock_balance','sc_inventory_summary','org_member',
                      'role_permission','api_rate_limit','material_credit','merchant_credit','sc_audit_chain')
       OR table_name LIKE 'stg\_%');
```

#### P0-2 建 CASCADE 删除风险登记 `sc_db_cascade_guard`（新表）

把"删一个父对象会连带删什么"变成可审计清单，与删除确认策略联动。

```sql
CREATE TABLE IF NOT EXISTS sc_db_cascade_guard (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  constraint_name VARCHAR(64) NOT NULL,
  child_table VARCHAR(64) NOT NULL,
  parent_table VARCHAR(64) NOT NULL,
  delete_rule ENUM('CASCADE','SET NULL','RESTRICT','NO ACTION') NOT NULL,
  risk_level ENUM('high','medium','low') NOT NULL DEFAULT 'low',
  requires_manual_confirm TINYINT(1) NOT NULL DEFAULT 1,
  retention_reason VARCHAR(255) NULL,
  reviewed_by VARCHAR(64) NULL,
  reviewed_at DATETIME(3) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_cascade_guard (constraint_name),
  KEY idx_cascade_parent (parent_table, risk_level)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
  COMMENT='CASCADE 删除风险登记（与 DATABASE-DELETE-POLICY 联动）';
```

回填 81 条并分级（按外键条数：高 12 / 中 17 / 低 52；按表数：高 12 / 中 15 / 低 44）：

```sql
INSERT INTO sc_db_cascade_guard
  (constraint_name, child_table, parent_table, delete_rule, risk_level, requires_manual_confirm)
SELECT rc.CONSTRAINT_NAME, rc.TABLE_NAME, rc.REFERENCED_TABLE_NAME, rc.DELETE_RULE,
  CASE
    WHEN rc.CONSTRAINT_NAME IN (
      'fk_contract_order','fk_receipt_order','fk_shipment_order','fk_payout_settlement',
      'fk_outbox_event','fk_kyc_store','fk_verification_org','fk_sc_contract_project',
      'fk_sc_txn_lot','fk_sc_inspection_lot','fk_sc_po_project','fk_prov_material') THEN 'high'
    WHEN rc.CONSTRAINT_NAME IN (
      'fk_bom_project','fk_merchant_store','fk_campaign_store','fk_sc_alloc_project','fk_sc_alt_project',
      'fk_sc_bom_project','fk_sc_demand_project','fk_sc_forecast_project','fk_sc_opp_customer',
      'fk_sc_event_project','fk_sc_quote_project','fk_sc_shortage_project','fk_sc_supplier_qual',
      'fk_supplier_material_material','fk_supplier_material_supplier',
      'fk_supplier_offer_material','fk_supplier_offer_supplier') THEN 'medium'
    ELSE 'low' END,
  1
FROM information_schema.REFERENTIAL_CONSTRAINTS rc
WHERE rc.CONSTRAINT_SCHEMA='mats_platform_next2' AND rc.DELETE_RULE='CASCADE'
ON DUPLICATE KEY UPDATE risk_level=VALUES(risk_level), parent_table=VALUES(parent_table),
  delete_rule=VALUES(delete_rule);
```

#### P0-3 登记覆盖缺口（9 条）

```sql
INSERT INTO sc_db_schema_finding
  (database_name, table_name, capability, finding_key, severity, classification, action, evidence_json)
SELECT 'mats_platform_next2', t.TABLE_NAME, 'coverage', 'capability_not_generated', 'P1', 'real', 'manual_only',
       JSON_OBJECT('reason','50,000 配额截断，未生成该表任务',
                   'ddl_source','database/generated/mats_platform_next2/001_master.sql')
FROM information_schema.TABLES t
WHERE t.TABLE_SCHEMA='mats_platform_next2' AND t.TABLE_TYPE='BASE TABLE'
  AND t.TABLE_NAME NOT IN (SELECT DISTINCT table_name FROM sc_db_optimization_task)
ON DUPLICATE KEY UPDATE evidence_json=VALUES(evidence_json);

INSERT INTO sc_db_schema_finding
  (database_name, table_name, capability, finding_key, severity, classification, action, evidence_json)
VALUES ('mats_platform_next2','store','coverage','partial_surface_coverage','P1','real','manual_only',
        JSON_OBJECT('generated_units',20,'expected_units',340,'missing_capabilities',
          '除 primary_key/engine 外 18 项能力未检查'))
ON DUPLICATE KEY UPDATE evidence_json=VALUES(evidence_json);
```

#### P0-4 资金链悬空外键登记（不建约束，仅登记）

`refund.settlement_id`（0 行）是"退款—结算"对账链唯一断点，且该表**已有外键**，`foreign_keys` 规则永远发现不了。登记 + 加索引（P1-1），FK 待人工。

### P1（1–2 周，只加索引/唯一键）

#### P1-1 外键预备索引 16 个（`ADD INDEX`，可自动）

目的：为 §5 的外键评审准备"列上已有索引"，同时消除无索引 `*_id` 关联查询。全部列已核实**当前无该列打头的索引**，涉及表最大 69 行，DDL 秒级完成。

```sql
ALTER TABLE refund            ADD INDEX idx_schema_refund_settlement (settlement_id);
ALTER TABLE payout            ADD INDEX idx_schema_payout_operator (operator_id);
ALTER TABLE audit_log         ADD INDEX idx_schema_audit_org (org_id, created_at);
ALTER TABLE credit_event      ADD INDEX idx_schema_credit_subject (subject_id, created_at);
ALTER TABLE ad_event          ADD INDEX idx_schema_ad_event_listing (listing_id);
ALTER TABLE order_split       ADD INDEX idx_schema_order_split_store (store_id);
ALTER TABLE address           ADD INDEX idx_schema_address_user (user_id);
ALTER TABLE material_comment  ADD INDEX idx_schema_comment_user (user_id);
ALTER TABLE sc_file           ADD INDEX idx_schema_file_enterprise (enterprise_id);
ALTER TABLE sc_file_download  ADD INDEX idx_schema_file_download_user (user_id);
ALTER TABLE sc_followup_case  ADD INDEX idx_schema_followup_case_proj (project_id, supplier_id);
ALTER TABLE sc_service_ticket ADD INDEX idx_schema_ticket_enterprise (enterprise_id);
ALTER TABLE sc_material_request ADD INDEX idx_schema_request_proj_material (project_id, material_id);
ALTER TABLE stock_reservation ADD INDEX idx_schema_reservation_lot (lot_id);
ALTER TABLE listing_stock     ADD INDEX idx_schema_listing_stock_lot (lot_id);
ALTER TABLE stocktake_line    ADD INDEX idx_schema_stocktake_line_lot (lot_id);
```

幂等执行模板（其余 15 条同理，只改表名/索引名）：

```sql
SET @has := (SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='refund'
               AND INDEX_NAME='idx_schema_refund_settlement');
SET @ddl := IF(@has=0,'ALTER TABLE refund ADD INDEX idx_schema_refund_settlement (settlement_id)','DO 0');
PREPARE s FROM @ddl; EXECUTE s; DEALLOCATE PREPARE s;
```

#### P1-2 唯一键 2 个（`ADD UNIQUE INDEX`，已验 0 重复）

```sql
-- 0 行 / 0 重复；同一 listing 同一路径只允许一条
ALTER TABLE listing_media ADD UNIQUE INDEX uk_listing_media_path (listing_id, path);
-- 0 行 / 0 重复；同一支付单同一分账账户只允许一条
ALTER TABLE payment_split ADD UNIQUE INDEX uk_payment_split_acct (payment_id, account_type, account_id);
```

前置校验（必须为 0 才执行）：

```sql
SELECT COUNT(*) FROM (SELECT listing_id, path FROM listing_media
                      GROUP BY listing_id, path HAVING COUNT(*)>1) x;
SELECT COUNT(*) FROM (SELECT payment_id, account_type, account_id FROM payment_split
                      GROUP BY payment_id, account_type, account_id HAVING COUNT(*)>1) x;
```

> 风险：若应用端存在"失败重试再插一条"的逻辑，唯一键会开始抛 `1062`。两张表当前 0 行，建议先观察一个发布周期再开。

#### P1-3 人工评审批次（不自动）：CHECK 12 张资金表

首批建议 `payment.amount>0`、`refund.amount>0`、`payout.amount>0`、`settlement/gross/net/refund_amount>=0`、`settlement_line.*`、`payment_split(amount>0, reversed_amount>=0, reversed_amount<=amount)`、`invoice(amount>=0, tax_amount>=0, tax_rate BETWEEN 0 AND 100)`、`quote_line(unit_price>=0, qty>0, tax_rate BETWEEN 0 AND 100)`、`sales_order(discount>=0, paid_amount>=0, refund_amount>=0, refund_amount<=paid_amount)`、`sales_order_line(qty>0, unit_price>=0, amount>=0)`、`sc_contract.amount>=0`、`sc_quote.total_amount>=0`。SQL 模板见 §5.3。

#### P1-4 人工评审批次（不自动）：外键首批 10 个

`refund.settlement_id → settlement(id)`、`stock_balance.lot_id → stock_lot(id)`、`stock_reservation.lot_id → stock_lot(id)`、`stocktake_line.lot_id → stock_lot(id)`、`listing_stock.lot_id → stock_lot(id)`、`sc_file_download.file_id → sc_file(id)`、`sc_message_receipt.message_id → sc_message(id)`、`sc_service_reply.ticket_id → sc_service_ticket(id)`、`sc_material_approval.request_id → sc_material_request(id)`、`sc_message.conversation_id → sc_conversation(id)`。前置校验见 §5.4。

### P2（后续，全部人工）

- 注释补齐 5 表（§5.1）；字符集 `stg_materiel`（§5.2）；
- 命名：`stg_*` 保留字列、`idempotency_key.key`、双代并表收敛（§5.5）；
- 迁移脚本幂等性修复（§5.7，改文件不改库）；
- 补跑 8 张表的 **2,720 个检查单元**（8 × 340；只读 worker，需先解除 `min(50000)` 上限或分批 `--count`）。

---

## 5. 明确"不能自动执行"的项

> 依据本任务白名单（仅 `ADD COLUMN` / `ADD INDEX` / 新表）与 `AGENTS.md` 删除确认策略。以下项目**只登记、只给模板，不执行**。

### 5.1 表注释（5 项）

```sql
-- 不自动执行：属 ALTER TABLE ... COMMENT（修改表定义）
ALTER TABLE review_appeal   COMMENT='评价申诉';
ALTER TABLE stg_bill        COMMENT='遗留账单暂存（ETL 落地，勿动结构）';
ALTER TABLE stg_constitute  COMMENT='遗留供应商/构成暂存（ETL 落地）';
ALTER TABLE stg_materiel    COMMENT='遗留物料暂存（ETL 落地）';
ALTER TABLE stg_order       COMMENT='遗留订单暂存（ETL 落地）';
```
原因：注释是元数据，但 `ALTER TABLE` 在 MySQL 8.0 是原子 DDL，会短暂持有元数据锁；且 4 张表属遗留 ETL，价值极低。

### 5.2 字符集转换（1 项）

```sql
-- 不自动执行
ALTER TABLE stg_materiel CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
```
原因：`stg_materiel` 是采集端落地表（金额用 `double`、列名 `from/to/where`），转换需同步改 ETL 与 `legacy_part` 关联查询；`ALTER … CONVERT` 会重写表并可能触发索引长度问题。

### 5.3 CHECK 约束（56 张表，模板）

```sql
-- 不自动执行（ADD CONSTRAINT 不在白名单；且需先校验存量数据）
ALTER TABLE payment ADD CONSTRAINT chk_schema_payment_amount CHECK (amount > 0);
-- 前置：SELECT COUNT(*) FROM payment WHERE amount <= 0;  必须为 0
```
原因：① `ADD CONSTRAINT` 会全表校验，存量脏数据直接失败；② 8.0 加 CHECK 需 `ALGORITHM=COPY/INPLACE` 评估锁；③ 语义必须逐列确认（见 §2.5 负值合法列）。

### 5.4 外键约束（39 张表，模板）

```sql
-- 不自动执行
ALTER TABLE refund ADD CONSTRAINT fk_schema_refund_settlement
  FOREIGN KEY (settlement_id) REFERENCES settlement(id) ON DELETE SET NULL;
-- 前置：SELECT COUNT(*) FROM refund r LEFT JOIN settlement s ON s.id=r.settlement_id
--       WHERE r.settlement_id IS NOT NULL AND s.id IS NULL;  必须为 0
```
原因：① 外键需父列唯一（均已满足）与子列索引（P1-1 先补）；② 存在**目标表歧义**——库存有 `stock_lot` 与 `sc_inventory_lot` 两代、物料有 `material` 与 `sc_material`、供应商有 `supplier` 与 `sc_supplier`、用户只有遗留 `user` 无 `sc_user`，选错父表会把技术债固化成约束；③ `sc_task.parent_id` 为 `NOT NULL DEFAULT 0` 哨兵值，无法直接建自引用外键；④ 删除规则必须同时决定（默认 `SET NULL` 或 `RESTRICT`，禁止沿用 CASCADE）。

### 5.5 命名与双代并表（不改）

- `stg_*` 的 `from/where/when/what/why/how/who/key` 列：改名会破坏 ETL 脚本与 `generated/001_master.sql` 的映射；
- 双代并表（`user` vs 未来 `sc_user`、`material` vs `sc_material` 等）：需先做数据迁移与读路径切换，**不能用 DDL 一步到位**；
- 结论：仅登记为技术债，禁止自动 `RENAME COLUMN` / `CHANGE COLUMN`。

### 5.6 遗留/暂存表（不动）

`legacy_part`(24,774 行)、`stg_bill/stg_constitute/stg_materiel/stg_order`、`generated/001_master.sql` 覆盖的 27 张旧表：不加 CHECK、不加唯一键、不加外键、不转字符集。理由与 `DB-AGENT-EXTERNAL.md` §6 一致：来源与授权不明、结构不兼容、改动会波及采集链路。

### 5.7 迁移脚本非幂等（改文件，不改库）

抽样 `database/*.sql` 发现的真实缺陷（**本方案不修改这些文件**）：

| 文件 | 问题 | 重跑后果 |
|---|---|---|
| `027_db_optimization_indexes.sql`、`031_second_index_batch.sql`、`034_finance_scope.sql`、`038_query_indexes.sql`、`039_lead_model.sql`、`046_realtime_presence.sql` | `CREATE INDEX` 无 `IF NOT EXISTS` | `ERROR 1061 Duplicate key name` |
| `054_payment_hardening.sql` | `ALTER TABLE … ADD COLUMN/ADD UNIQUE KEY` + `MODIFY COLUMN status ENUM` | `1060/1061`；`MODIFY` 属"改" |
| `055_db_capability.sql` | 5 条 `ALTER TABLE … ADD INDEX` 无存在性判断 | `1061` |
| `055_db_capability.sql` + `db-capability-seed.php` | 账本唯一键是 `uk_task_no`（序号），**没有 (table, capability, surface) 唯一键**；seed 用 `INSERT IGNORE` + 序号 | 新增表导致字典序变化后，`DBG-xxxxx` 与表的对应关系漂移，`INSERT IGNORE` 不会纠正 → **账本与真实表脱钩** |
| `dev-schema.sql` | SQLite 风格（`REAL`、`VARCHAR` 主键、`materials/orders/order_lines`） | 未部署到 next2，仅开发用，**不应改** |

应改（不自动）：给索引 DDL 加存在性判断、给账本加 `(table_name, capability, surface)` 唯一键、把 `MODIFY` 拆成独立人工步骤。这属于"下一次迁移脚本"的设计，不在本域执行范围。

---

## 6. 风险与回滚

| 操作 | 风险 | 缓解 | 回滚 |
|---|---|---|---|
| CREATE TABLE ×2 | 极低（新表不参与业务） | 表名 `sc_db_*` 前缀，与业务隔离 | `DROP TABLE`（属删除，需人工确认） |
| ADD INDEX ×16 | 元数据锁；表最大 69 行 | 低峰执行，`SET SESSION lock_wait_timeout=30` | `ALTER TABLE … DROP INDEX`（属删除，需人工确认） |
| ADD UNIQUE ×2 | 应用重试写入冲突 → `1062` | 执行前验重为 0；先观察发布周期；失败即回滚 | `DROP INDEX`（需人工确认） |
| P0 回填 | 仅写新表 | `INSERT … ON DUPLICATE KEY UPDATE` 天然幂等 | 删行或整表重建（需人工确认） |
| 未执行项 | — | 登记在 `sc_db_schema_finding`，不落 DDL | — |

**绝对禁止**（本方案任何阶段都不做）：`DROP`、`TRUNCATE`、`DELETE`、`ALTER … DROP/MODIFY/CHANGE/CONVERT`、`DROP FOREIGN KEY`、批量数据清理。

---

## 7. 验收标准（DoD）

```sql
-- 1) 新表存在
SELECT TABLE_NAME, TABLE_COMMENT FROM information_schema.TABLES
WHERE TABLE_SCHEMA='mats_platform_next2' AND TABLE_NAME IN ('sc_db_schema_finding','sc_db_cascade_guard');

-- 2) 去重台账规模：321（本域 9 能力）+ 9 条 coverage，且无重复单元
SELECT capability, COUNT(*) FROM sc_db_schema_finding GROUP BY capability;
SELECT COUNT(*) FROM (SELECT table_name,capability,finding_key FROM sc_db_schema_finding
                      GROUP BY 1,2,3 HAVING COUNT(*)>1) x;   -- 必须 0

-- 3) 误报已分类
SELECT classification, COUNT(*) FROM sc_db_schema_finding GROUP BY classification;

-- 4) CASCADE 登记 81 条，分级 12/17/52
SELECT risk_level, COUNT(*) FROM sc_db_cascade_guard GROUP BY risk_level;
SELECT COUNT(*) FROM sc_db_cascade_guard WHERE delete_rule='CASCADE';  -- 81

-- 5) 索引就位 16 条、唯一键 2 条
SELECT COUNT(*) FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA='mats_platform_next2' AND INDEX_NAME LIKE 'idx_schema_%';
SELECT COUNT(*) FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA='mats_platform_next2' AND INDEX_NAME IN ('uk_listing_media_path','uk_payment_split_acct');

-- 6) 未破坏既有结构（应与变更前快照一致）
SELECT SUM(ENGINE='InnoDB') innodb_tables FROM information_schema.TABLES
WHERE TABLE_SCHEMA='mats_platform_next2' AND TABLE_TYPE='BASE TABLE';   -- 156
SELECT COUNT(*) FROM information_schema.TABLES t
LEFT JOIN (SELECT TABLE_NAME FROM information_schema.STATISTICS
           WHERE TABLE_SCHEMA='mats_platform_next2' AND INDEX_NAME='PRIMARY') p
  ON p.TABLE_NAME=t.TABLE_NAME
WHERE t.TABLE_SCHEMA='mats_platform_next2' AND t.TABLE_TYPE='BASE TABLE' AND p.TABLE_NAME IS NULL;  -- 0
```

通过条件：新表存在、回填行数与分类符合、索引/唯一键计数达标、156 表引擎与主键不变、本域无任何既有表结构被修改。

---

## 8. 迁移文件抽样结论（应改 / 不应改）

| 文件 | 内容 | 判定 |
|---|---|---|
| `007_commerce.sql` | 建 `material_provenance/material_comment/merchant_profile`，含 `UNIQUE material_id`、`ON DELETE CASCADE/SET NULL/RESTRICT` 混用 | **模式正确**（唯一键 + 明确删除语义），但 `material_provenance → material` 的 CASCADE 与"溯源凭证"语义冲突（§2.4 高风险）→ 应改设计，不在本域执行 |
| `025_supplier_master.sql`、`026_material_master.sql`、`016_supply_chain_core.sql` | 新建 `sc_*` 系列 | 结构规范（PK/UK/注释齐全），**不改** |
| `027/031/038/039/046_*.sql` | 裸 `CREATE INDEX` | **应改**（加存在性判断），改文件不改库 |
| `054_payment_hardening.sql` | `ADD COLUMN` + `ADD UNIQUE` + `MODIFY status ENUM` | **应拆**：MODIFY 属"改"，需独立评审；ADD 部分需幂等化 |
| `055_db_capability.sql` | 建账本/运行表 + 5 索引 + 2 视图 | 账本缺 `(table,capability,surface)` 唯一键 → **应改**；5 索引重跑报 1061 → 应幂等化；视图 `v_*` 依赖既有表，加索引不影响 |
| `dev-schema.sql` | SQLite 风格开发表（`materials/orders`） | **不应改**（未部署，当前库中不存在这些表） |
| `generated/mats_platform_next2/001_master.sql` | 27 张遗留主数据表（`user/supplier/uom/warehouse/verification/…`）来源 | **不应自动改**：正是 8 张未审计表的 DDL 来源，也是双代并表的源头 |
| `028_db_summary_views.sql`、`029_db_security_grants.sql` | 视图 / 授权 | 属视图安全域，本域不处理 |

---

## 附录 A 证据 SQL（全部只读）

```sql
-- 引擎/字符集/主键分布
SELECT ENGINE, COUNT(*) FROM information_schema.TABLES
WHERE TABLE_SCHEMA='mats_platform_next2' AND TABLE_TYPE='BASE TABLE' GROUP BY ENGINE;
SELECT TABLE_COLLATION, COUNT(*) FROM information_schema.TABLES
WHERE TABLE_SCHEMA='mats_platform_next2' GROUP BY TABLE_COLLATION;
SELECT t.TABLE_NAME FROM information_schema.TABLES t
LEFT JOIN (SELECT TABLE_NAME FROM information_schema.STATISTICS
           WHERE TABLE_SCHEMA='mats_platform_next2' AND INDEX_NAME='PRIMARY') p
  ON p.TABLE_NAME=t.TABLE_NAME
WHERE t.TABLE_SCHEMA='mats_platform_next2' AND t.TABLE_TYPE='BASE TABLE' AND p.TABLE_NAME IS NULL;

-- CASCADE 明细与扇出
SELECT rc.CONSTRAINT_NAME, rc.TABLE_NAME child, rc.REFERENCED_TABLE_NAME parent, rc.DELETE_RULE
FROM information_schema.REFERENTIAL_CONSTRAINTS rc
WHERE rc.CONSTRAINT_SCHEMA='mats_platform_next2' AND rc.DELETE_RULE='CASCADE';
SELECT REFERENCED_TABLE_NAME parent, COUNT(*) children
FROM information_schema.REFERENTIAL_CONSTRAINTS
WHERE CONSTRAINT_SCHEMA='mats_platform_next2' AND DELETE_RULE='CASCADE'
GROUP BY REFERENCED_TABLE_NAME ORDER BY children DESC;

-- 悬空 *_id 列（剔除多态列）
SELECT c.TABLE_NAME, c.COLUMN_NAME FROM information_schema.COLUMNS c
WHERE c.TABLE_SCHEMA='mats_platform_next2' AND c.COLUMN_NAME LIKE '%\_id'
  AND NOT EXISTS (SELECT 1 FROM information_schema.KEY_COLUMN_USAGE k
    JOIN information_schema.REFERENTIAL_CONSTRAINTS rc
      ON rc.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND rc.CONSTRAINT_NAME=k.CONSTRAINT_NAME
   WHERE k.TABLE_SCHEMA=c.TABLE_SCHEMA AND k.TABLE_NAME=c.TABLE_NAME AND k.COLUMN_NAME=c.COLUMN_NAME);

-- 去重单元（取代 17 surface 重复计数）
SELECT capability, COUNT(DISTINCT table_name) tables, COUNT(*) rows_
FROM sc_db_optimization_task WHERE status='issue' GROUP BY capability;

-- 覆盖缺口：未生成任务的表
SELECT TABLE_NAME FROM information_schema.TABLES
WHERE TABLE_SCHEMA='mats_platform_next2' AND TABLE_TYPE='BASE TABLE'
  AND TABLE_NAME NOT IN (SELECT table_name FROM sc_db_optimization_task);
```

## 附录 B 本域判定数字汇总

| 项 | 值 |
|---|---:|
| 账本 issue 行 | 11,101 |
| 去重 (capability,table) | 653 |
| 本域 issue 行 / 单元 | 5,457 / 321 |
| 本域真实需处置 | 约 116（FK 39、CASCADE 高 12、CHECK 56、唯一键 3、字符集 1、注释 5） |
| 本域误报/不适用 | 约 161（FK 34、CHECK 82、唯一键 45） |
| CASCADE 合规信号 | 59 张表（中 15 + 低 44；其中账本内 57 个单元） |
| 未审计表 | 8（+ store 部分覆盖） |
| 可自动执行 DDL | 新表 2、索引 16、唯一键 2 |

## 变更记录

| 日期 | 变更 |
|---|---|
| 2026-11-26 | 首版：只读盘点 + 去重 + 分级 + 可执行方案；未修改数据库、未修改其他文件 |
| 2026-11-26 11:20 | **已执行**：3 张登记表、账本自然唯一键、31 条 CHECK、14 条外键；16 个外键预备索引与 2 个唯一键由并行任务先行落地；账本覆盖补全至 54,060；执行报告见 [DB-OPTIMIZATION-EXECUTION-2026-11-26.md](DB-OPTIMIZATION-EXECUTION-2026-11-26.md) |

---

## 9. 执行结果（2026-11-26 11:20，与 §4 方案对照）

| §4 方案项 | 状态 | 证据 |
|---|---|---|
| P0-1 `sc_db_schema_finding` + 回填 | **已执行** | 687 行（含 4 条 coverage） |
| P0-2 `sc_db_cascade_guard` + 81 条分级 | **已执行** | 81 行：高 12 / 中 17 / 低 52 |
| P0-3 覆盖缺口登记 | **已执行并闭环** | 账本补全至 54,060，0 pending，coverage 缺口 0 |
| P1-1 16 个外键预备索引 | **已完成（并行任务先行）** | `information_schema` 中 16 个 `idx_schema_*` 已存在，本轮判重跳过 |
| P1-2 2 个唯一键 | **已完成（并行任务先行）** | `uk_listing_media_path`、`uk_payment_split_acct` 已存在 |
| 不可自动执行项（CHECK/FK/注释/字符集/CASCADE 改向） | 部分**已按新授权执行**：31 条 CHECK、14 条外键 | `sc_db_schema_change` 47 条，含逐条回滚 SQL |
| 明确保留：CASCADE 改向、`lot_id` 哨兵外键、字符集/注释/改名 | **未执行** | 见执行报告 §4 |

执行后实时能力报告（`php bin/db-capability-report.php`，20 项能力全库扫描）：**527 个 issue 单元**，其中本域：CASCADE 71、外键 39、CHECK 45（→执行后剩余）、注释 5、命名 3、唯一键 2、字符集 1；租户/时间列/软删/审计等属其它 agent 域（363 个单元，需评审）。

回滚：`SELECT change_no, object_name, rollback_sql FROM sc_db_schema_change;`（删除类 DDL 需按 `DATABASE-DELETE-POLICY.md` 人工确认）。
