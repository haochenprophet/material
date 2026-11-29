-- 104 demand recommendation experiment and billing
-- Additive only. No DELETE / TRUNCATE / DROP.

CREATE TABLE IF NOT EXISTS sc_demand_match_assignment (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  rfq_no VARCHAR(40) NOT NULL,
  viewer_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  variant VARCHAR(4) NOT NULL DEFAULT 'A',
  weights_json TEXT NOT NULL,
  created_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_demand_match_assignment (rfq_no, viewer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='matching weight A/B assignment';

CREATE TABLE IF NOT EXISTS sc_demand_billing (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  bill_no VARCHAR(40) NOT NULL,
  rfq_no VARCHAR(40) NOT NULL,
  contract_no VARCHAR(40) NOT NULL DEFAULT '',
  order_no VARCHAR(40) NOT NULL DEFAULT '',
  buyer_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  seller_code VARCHAR(40) NOT NULL DEFAULT '',
  seller_name VARCHAR(120) NOT NULL DEFAULT '',
  amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  currency CHAR(3) NOT NULL DEFAULT 'CNY',
  tax_rate DECIMAL(6,4) NOT NULL DEFAULT 0.13,
  tax_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  status VARCHAR(20) NOT NULL DEFAULT 'draft' COMMENT 'draft/issued/paid/void',
  invoice_no VARCHAR(40) NOT NULL DEFAULT '',
  invoice_title VARCHAR(200) NOT NULL DEFAULT '',
  invoice_tax_no VARCHAR(40) NOT NULL DEFAULT '',
  paid_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  due_date DATE NULL DEFAULT NULL,
  issued_at DATETIME(3) NULL DEFAULT NULL,
  paid_at DATETIME(3) NULL DEFAULT NULL,
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_demand_billing_no (bill_no),
  UNIQUE KEY uk_sc_demand_billing_order (order_no),
  KEY idx_sc_demand_billing_buyer (buyer_id, status, id),
  KEY idx_sc_demand_billing_rfq (rfq_no, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='demand billing and invoice registration';
