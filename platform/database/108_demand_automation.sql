-- 108 demand automation: period reopen, credit control, bank reconciliation
-- Additive only. No DELETE / TRUNCATE / DROP.

CREATE TABLE IF NOT EXISTS sc_ledger_reopen_request (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  period CHAR(7) NOT NULL,
  reason VARCHAR(500) NOT NULL DEFAULT '',
  requested_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
  status VARCHAR(16) NOT NULL DEFAULT 'pending' COMMENT 'pending/approved/rejected',
  approved_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
  approved_at DATETIME(3) NULL DEFAULT NULL,
  created_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_sc_ledger_reopen_period (period, status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='GL reopen approval requests';

CREATE TABLE IF NOT EXISTS sc_demand_credit_event (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  buyer_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  event_type VARCHAR(32) NOT NULL,
  amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  message VARCHAR(500) NOT NULL DEFAULT '',
  created_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_sc_demand_credit_event_buyer (buyer_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='demand credit control events';

CREATE TABLE IF NOT EXISTS sc_demand_bank_statement (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  bank_ref VARCHAR(80) NOT NULL,
  bank_name VARCHAR(80) NOT NULL DEFAULT '',
  direction VARCHAR(12) NOT NULL DEFAULT 'in' COMMENT 'in/out',
  amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  currency CHAR(3) NOT NULL DEFAULT 'CNY',
  occurred_at DATE NULL DEFAULT NULL,
  status VARCHAR(16) NOT NULL DEFAULT 'unmatched' COMMENT 'unmatched/matched/exception',
  matched_payment_no VARCHAR(40) NOT NULL DEFAULT '',
  matched_bill_no VARCHAR(40) NOT NULL DEFAULT '',
  note VARCHAR(500) NOT NULL DEFAULT '',
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_demand_bank_ref (bank_ref),
  KEY idx_sc_demand_bank_status (status, id),
  KEY idx_sc_demand_bank_amount (amount, direction)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='bank statement lines for demand reconciliation';
