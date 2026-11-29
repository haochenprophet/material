-- 105 demand AR/AP subledger
-- Additive only. No DELETE / TRUNCATE / DROP.

CREATE TABLE IF NOT EXISTS sc_demand_receivable (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  bill_no VARCHAR(40) NOT NULL,
  rfq_no VARCHAR(40) NOT NULL,
  buyer_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  order_no VARCHAR(40) NOT NULL DEFAULT '',
  amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  received_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  status VARCHAR(20) NOT NULL DEFAULT 'open' COMMENT 'open/partial/settled/overdue/void',
  due_date DATE NULL DEFAULT NULL,
  last_receipt_at DATETIME(3) NULL DEFAULT NULL,
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_demand_receivable_bill (bill_no),
  KEY idx_sc_demand_receivable_buyer (buyer_id, status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='demand accounts receivable';

CREATE TABLE IF NOT EXISTS sc_demand_payable (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  bill_no VARCHAR(40) NOT NULL,
  rfq_no VARCHAR(40) NOT NULL,
  seller_code VARCHAR(40) NOT NULL DEFAULT '',
  seller_name VARCHAR(120) NOT NULL DEFAULT '',
  order_no VARCHAR(40) NOT NULL DEFAULT '',
  amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  paid_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  status VARCHAR(20) NOT NULL DEFAULT 'open' COMMENT 'open/partial/settled/overdue/void',
  due_date DATE NULL DEFAULT NULL,
  last_payment_at DATETIME(3) NULL DEFAULT NULL,
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_demand_payable_bill (bill_no),
  KEY idx_sc_demand_payable_seller (seller_code, status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='demand accounts payable';

CREATE TABLE IF NOT EXISTS sc_demand_finance_txn (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  side VARCHAR(12) NOT NULL COMMENT 'receivable/payable',
  bill_no VARCHAR(40) NOT NULL,
  txn_type VARCHAR(20) NOT NULL COMMENT 'receipt/refund/red/payment',
  amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  note VARCHAR(500) NOT NULL DEFAULT '',
  actor_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_sc_demand_finance_txn_bill (side, bill_no, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='AR/AP transactions';
