-- 112 demand settlement / payout
-- Additive only. No DELETE / TRUNCATE / DROP.

CREATE TABLE IF NOT EXISTS sc_demand_settlement (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  settlement_no VARCHAR(48) NOT NULL,
  bill_no VARCHAR(40) NOT NULL,
  rfq_no VARCHAR(40) NOT NULL DEFAULT '',
  seller_name VARCHAR(120) NOT NULL DEFAULT '',
  gross_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  commission DECIMAL(18,2) NOT NULL DEFAULT 0,
  net_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  status VARCHAR(20) NOT NULL DEFAULT 'draft' COMMENT 'draft/approved/paid/cancelled',
  period CHAR(7) NOT NULL DEFAULT '',
  approved_at DATETIME(3) NULL DEFAULT NULL,
  paid_at DATETIME(3) NULL DEFAULT NULL,
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_demand_settlement_bill (bill_no),
  UNIQUE KEY uk_sc_demand_settlement_no (settlement_no),
  KEY idx_sc_demand_settlement_status (status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='demand supplier settlement';
