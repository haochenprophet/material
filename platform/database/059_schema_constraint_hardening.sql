-- 059 schema / constraint hardening（原 056，因编号冲突重编号；执行器：bin/db-schema-apply.php）
-- 目标库：mats_platform_next2（由调用方选择数据库；本文件不含 CREATE DATABASE / USE）
-- 性质：只新增（表 / 唯一索引 / CHECK / 外键），不删除、不修改既有列。
-- 执行：推荐 `php platform/bin/db-schema-apply.php`（幂等 + 变更台账 + 回滚 SQL）。
--       本文件等价于该脚本的 DDL 镜像，供人工审阅或其它环境重放。
-- 生成：2026-11-26（DB-AGENT-SCHEMA）

-- ---------------------------------------------------------------------------
-- 1. 登记表：去重发现台账 / CASCADE 删除风险 / 已执行变更（含回滚 SQL）
-- ---------------------------------------------------------------------------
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

CREATE TABLE IF NOT EXISTS sc_db_schema_change (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  change_no VARCHAR(48) NOT NULL,
  change_type ENUM('create_table','add_index','add_unique','add_check','add_fk','backfill','other') NOT NULL,
  object_name VARCHAR(128) NOT NULL,
  ddl_text TEXT NOT NULL,
  rollback_sql TEXT NULL,
  status ENUM('applied','skipped','failed') NOT NULL DEFAULT 'applied',
  detail_json JSON NULL,
  applied_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_change_no (change_no),
  KEY idx_change_object (object_name, change_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
  COMMENT='已执行 schema 变更台账（含回滚 SQL）';

-- ---------------------------------------------------------------------------
-- 2. 唯一键（执行前已校验 0 重复；忽略 1061/1060 表示已存在）
-- ---------------------------------------------------------------------------
ALTER TABLE sc_db_optimization_task ADD UNIQUE INDEX uk_task_natural (table_name, capability, surface);

-- ---------------------------------------------------------------------------
-- 3. CHECK：资金/金额/税率域（执行前已校验 0 违规）
-- ---------------------------------------------------------------------------
ALTER TABLE payment             ADD CONSTRAINT chk_schema_payment_amount CHECK (amount > 0);
ALTER TABLE refund              ADD CONSTRAINT chk_schema_refund_amount CHECK (amount > 0);
ALTER TABLE payout              ADD CONSTRAINT chk_schema_payout_amount CHECK (amount > 0);
ALTER TABLE payment_split       ADD CONSTRAINT chk_schema_split_amount CHECK (amount > 0 AND reversed_amount >= 0 AND reversed_amount <= amount);
ALTER TABLE settlement          ADD CONSTRAINT chk_schema_settlement_amount CHECK (gross_amount >= 0 AND net_amount >= 0 AND refund_amount >= 0 AND refund_amount <= gross_amount);
ALTER TABLE settlement_line     ADD CONSTRAINT chk_schema_settlement_line_amount CHECK (gross_amount >= 0 AND net_amount >= 0 AND refund_amount >= 0 AND refund_amount <= gross_amount);
ALTER TABLE invoice             ADD CONSTRAINT chk_schema_invoice_amount CHECK (amount >= 0 AND tax_amount >= 0 AND tax_rate BETWEEN 0 AND 100);
ALTER TABLE quote_line          ADD CONSTRAINT chk_schema_quote_line_amount CHECK (unit_price >= 0 AND qty > 0 AND tax_rate BETWEEN 0 AND 100);
ALTER TABLE sales_order         ADD CONSTRAINT chk_schema_order_amount CHECK (discount >= 0 AND paid_amount >= 0 AND refund_amount >= 0 AND refund_amount <= paid_amount);
ALTER TABLE sales_order_line    ADD CONSTRAINT chk_schema_order_line_amount CHECK (qty > 0 AND unit_price >= 0 AND amount >= 0);
ALTER TABLE sc_contract         ADD CONSTRAINT chk_schema_contract_amount CHECK (amount >= 0);
ALTER TABLE sc_quote            ADD CONSTRAINT chk_schema_sc_quote_amount CHECK (total_amount >= 0);
ALTER TABLE reconciliation_item ADD CONSTRAINT chk_schema_recon_amount CHECK (expected_amount >= 0 AND actual_amount >= 0);

-- ---------------------------------------------------------------------------
-- 4. 外键：空表/无孤儿 + 类型匹配；删除规则用 RESTRICT/SET NULL（保守）
--    库存 lot_id 为 NOT NULL DEFAULT 0 哨兵，本批不加外键（见方案 §5.4）。
-- ---------------------------------------------------------------------------
ALTER TABLE refund                   ADD CONSTRAINT fk_schema_refund_settlement FOREIGN KEY (settlement_id) REFERENCES settlement (id) ON DELETE SET NULL ON UPDATE NO ACTION;
ALTER TABLE sc_comment_like          ADD CONSTRAINT fk_schema_comment_like_comment FOREIGN KEY (comment_id) REFERENCES sc_comment (id) ON DELETE RESTRICT ON UPDATE NO ACTION;
ALTER TABLE sc_conversation_member   ADD CONSTRAINT fk_schema_conv_member_conversation FOREIGN KEY (conversation_id) REFERENCES sc_conversation (id) ON DELETE RESTRICT ON UPDATE NO ACTION;
ALTER TABLE sc_file_download         ADD CONSTRAINT fk_schema_file_download_file FOREIGN KEY (file_id) REFERENCES sc_file (id) ON DELETE RESTRICT ON UPDATE NO ACTION;
ALTER TABLE sc_file_share            ADD CONSTRAINT fk_schema_file_share_file FOREIGN KEY (file_id) REFERENCES sc_file (id) ON DELETE RESTRICT ON UPDATE NO ACTION;
ALTER TABLE sc_file_version          ADD CONSTRAINT fk_schema_file_version_file FOREIGN KEY (file_id) REFERENCES sc_file (id) ON DELETE RESTRICT ON UPDATE NO ACTION;
ALTER TABLE sc_followup_event        ADD CONSTRAINT fk_schema_followup_event_case FOREIGN KEY (case_id) REFERENCES sc_followup_case (id) ON DELETE RESTRICT ON UPDATE NO ACTION;
ALTER TABLE sc_followup_notification ADD CONSTRAINT fk_schema_followup_notification_case FOREIGN KEY (case_id) REFERENCES sc_followup_case (id) ON DELETE RESTRICT ON UPDATE NO ACTION;
ALTER TABLE sc_material_approval     ADD CONSTRAINT fk_schema_material_approval_request FOREIGN KEY (request_id) REFERENCES sc_material_request (id) ON DELETE RESTRICT ON UPDATE NO ACTION;
ALTER TABLE sc_message_receipt       ADD CONSTRAINT fk_schema_message_receipt_message FOREIGN KEY (message_id) REFERENCES sc_message (id) ON DELETE RESTRICT ON UPDATE NO ACTION;
ALTER TABLE sc_service_reply         ADD CONSTRAINT fk_schema_service_reply_ticket FOREIGN KEY (ticket_id) REFERENCES sc_service_ticket (id) ON DELETE RESTRICT ON UPDATE NO ACTION;
ALTER TABLE sc_task_dependency       ADD CONSTRAINT fk_schema_task_dep_task FOREIGN KEY (task_id) REFERENCES sc_task (id) ON DELETE RESTRICT ON UPDATE NO ACTION;
ALTER TABLE sc_task_dependency       ADD CONSTRAINT fk_schema_task_dep_depends FOREIGN KEY (depends_on_id) REFERENCES sc_task (id) ON DELETE RESTRICT ON UPDATE NO ACTION;
ALTER TABLE sc_task_log              ADD CONSTRAINT fk_schema_task_log_task FOREIGN KEY (task_id) REFERENCES sc_task (id) ON DELETE RESTRICT ON UPDATE NO ACTION;

-- ---------------------------------------------------------------------------
-- 5. 回填（由脚本 --backfill 执行，等价 SQL 见 bin/db-schema-apply.php）
--    - sc_db_schema_finding：从 sc_db_optimization_task 去重 + 误报分类；
--    - sc_db_cascade_guard：从 information_schema 回填 81 条 CASCADE 并分级；
--    - 覆盖缺口：账本未登记的表。
-- ---------------------------------------------------------------------------
