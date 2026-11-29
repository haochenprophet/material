-- 107 demand GL close, invoice lifecycle and payment allocation
-- Additive only. No DELETE / TRUNCATE / DROP.

CREATE TABLE IF NOT EXISTS sc_ledger_period (
  period CHAR(7) NOT NULL,
  status VARCHAR(16) NOT NULL DEFAULT 'open' COMMENT 'open/closed',
  closed_at DATETIME(3) NULL DEFAULT NULL,
  closed_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (period)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='GL accounting period';

CREATE TABLE IF NOT EXISTS sc_demand_invoice (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  invoice_no VARCHAR(40) NOT NULL,
  bill_no VARCHAR(40) NOT NULL,
  rfq_no VARCHAR(40) NOT NULL,
  invoice_type VARCHAR(12) NOT NULL DEFAULT 'blue' COMMENT 'blue/red',
  original_invoice_no VARCHAR(40) NOT NULL DEFAULT '',
  amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  tax_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  title VARCHAR(200) NOT NULL DEFAULT '',
  tax_no VARCHAR(40) NOT NULL DEFAULT '',
  status VARCHAR(16) NOT NULL DEFAULT 'issued' COMMENT 'issued/void/red',
  reason VARCHAR(500) NOT NULL DEFAULT '',
  issued_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
  issued_at DATETIME(3) NOT NULL,
  created_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_demand_invoice_no (invoice_no),
  KEY idx_sc_demand_invoice_bill (bill_no, id),
  KEY idx_sc_demand_invoice_original (original_invoice_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='demand invoice lifecycle';

CREATE TABLE IF NOT EXISTS sc_demand_billing_refund (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  bill_no VARCHAR(40) NOT NULL,
  rfq_no VARCHAR(40) NOT NULL,
  amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  reason VARCHAR(500) NOT NULL DEFAULT '',
  actor_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_sc_demand_billing_refund_bill (bill_no, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='partial refund allocation on demand bill';

CREATE TABLE IF NOT EXISTS sc_demand_payment_allocation (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  payment_no VARCHAR(40) NOT NULL,
  bill_no VARCHAR(40) NOT NULL,
  rfq_no VARCHAR(40) NOT NULL DEFAULT '',
  order_no VARCHAR(40) NOT NULL DEFAULT '',
  amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  status VARCHAR(16) NOT NULL DEFAULT 'allocated' COMMENT 'allocated/partial/reversed',
  created_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_demand_payment_allocation (payment_no, bill_no),
  KEY idx_sc_demand_payment_allocation_bill (bill_no, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='payment to bill allocation';
