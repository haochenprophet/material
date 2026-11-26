-- 073 RFQ & supplier quotes (M05 F02)
-- Additive only: RFQ 单头 + 需求行 + 供应商报价。No DELETE / TRUNCATE / DROP statements.
-- Re-runnable (CREATE TABLE IF NOT EXISTS). 不建 ON DELETE CASCADE 外键。

CREATE TABLE IF NOT EXISTS sc_rfq (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  rfq_no VARCHAR(40) NOT NULL COMMENT 'RFQ 编号，创建幂等键',
  requirement_no VARCHAR(40) NOT NULL DEFAULT '' COMMENT '来源采购需求编号',
  buyer_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  title VARCHAR(160) NOT NULL,
  currency CHAR(3) NOT NULL DEFAULT 'CNY',
  status VARCHAR(20) NOT NULL DEFAULT 'draft',
  deadline DATE NULL,
  invited_count INT NOT NULL DEFAULT 0,
  quote_count INT NOT NULL DEFAULT 0,
  dedupe_key VARCHAR(80) NULL DEFAULT NULL,
  note VARCHAR(500) NOT NULL DEFAULT '',
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  closed_at DATETIME(3) NULL,
  awarded_at DATETIME(3) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_rfq_rfq_no (rfq_no),
  UNIQUE KEY uk_sc_rfq_dedupe (dedupe_key),
  KEY idx_sc_rfq_cursor (id),
  KEY idx_sc_rfq_buyer_status (buyer_id, status, id),
  KEY idx_sc_rfq_deadline (status, deadline)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='RFQ header for M05 F02';

CREATE TABLE IF NOT EXISTS sc_rfq_line (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  rfq_no VARCHAR(40) NOT NULL,
  line_no INT NOT NULL,
  material_part VARCHAR(120) NOT NULL,
  material_name VARCHAR(160) NOT NULL DEFAULT '',
  quantity DECIMAL(18,4) NOT NULL DEFAULT 0,
  unit VARCHAR(16) NOT NULL DEFAULT 'pcs',
  target_price DECIMAL(18,4) NOT NULL DEFAULT 0,
  need_date DATE NULL,
  note VARCHAR(500) NOT NULL DEFAULT '',
  created_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_rfq_line (rfq_no, line_no),
  KEY idx_sc_rfq_line_part (material_part)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='RFQ demand lines for M05 F02';

CREATE TABLE IF NOT EXISTS sc_rfq_quote (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  quote_no VARCHAR(48) NOT NULL COMMENT '报价编号，同一 RFQ 内幂等',
  rfq_no VARCHAR(40) NOT NULL,
  supplier_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  supplier_code VARCHAR(40) NOT NULL,
  supplier_name VARCHAR(160) NOT NULL DEFAULT '',
  currency CHAR(3) NOT NULL DEFAULT 'CNY',
  status VARCHAR(20) NOT NULL DEFAULT 'submitted',
  tax_rate DECIMAL(6,4) NOT NULL DEFAULT 0,
  payment_days INT NOT NULL DEFAULT 0,
  lead_days_max INT NOT NULL DEFAULT 0,
  subtotal DECIMAL(18,4) NOT NULL DEFAULT 0,
  total_amount DECIMAL(18,4) NOT NULL DEFAULT 0,
  valid_until DATE NULL,
  lines_json TEXT NOT NULL,
  reasons_json TEXT NOT NULL,
  valid TINYINT(1) NOT NULL DEFAULT 1,
  dedupe_key VARCHAR(120) NULL DEFAULT NULL,
  submitted_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_rfq_quote_no (quote_no),
  UNIQUE KEY uk_sc_rfq_quote_dedupe (dedupe_key),
  KEY idx_sc_rfq_quote_cursor (rfq_no, id),
  KEY idx_sc_rfq_quote_supplier (supplier_code, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='supplier quotes for M05 F02';
