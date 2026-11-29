-- 102 demand split award allocations
-- Additive only. No DELETE / TRUNCATE / DROP.

CREATE TABLE IF NOT EXISTS sc_demand_award_allocation (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  rfq_no VARCHAR(40) NOT NULL,
  line_no INT NOT NULL,
  quote_no VARCHAR(48) NOT NULL,
  supplier_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  supplier_name VARCHAR(120) NOT NULL DEFAULT '',
  amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  contract_no VARCHAR(40) NOT NULL DEFAULT '',
  order_no VARCHAR(40) NOT NULL DEFAULT '',
  created_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_demand_award_line (rfq_no, line_no),
  KEY idx_sc_demand_award_quote (rfq_no, quote_no),
  KEY idx_sc_demand_award_contract (contract_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='line-level split award allocations';
