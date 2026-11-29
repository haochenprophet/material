-- 109 demand automation scheduling, bank exceptions, bad debt provision
-- Additive only. No DELETE / TRUNCATE / DROP.

CREATE TABLE IF NOT EXISTS sc_demand_automation_run (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  run_no VARCHAR(48) NOT NULL,
  trigger_type VARCHAR(20) NOT NULL DEFAULT 'manual',
  status VARCHAR(16) NOT NULL DEFAULT 'running' COMMENT 'running/success/failed',
  started_at DATETIME(3) NOT NULL,
  finished_at DATETIME(3) NULL DEFAULT NULL,
  duration_ms INT NOT NULL DEFAULT 0,
  metrics_json TEXT NOT NULL,
  error_message VARCHAR(1000) NOT NULL DEFAULT '',
  actor_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_demand_automation_run_no (run_no),
  KEY idx_sc_demand_automation_run_status (status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='demand automation run log';

CREATE TABLE IF NOT EXISTS sc_demand_bank_exception (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  statement_id BIGINT UNSIGNED NOT NULL,
  bank_ref VARCHAR(80) NOT NULL,
  status VARCHAR(16) NOT NULL DEFAULT 'open' COMMENT 'open/assigned/resolved',
  assigned_to BIGINT UNSIGNED NOT NULL DEFAULT 0,
  note VARCHAR(500) NOT NULL DEFAULT '',
  resolution VARCHAR(500) NOT NULL DEFAULT '',
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_demand_bank_exception_statement (statement_id),
  KEY idx_sc_demand_bank_exception_status (status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='bank statement exception pool';

CREATE TABLE IF NOT EXISTS sc_demand_bad_debt_provision (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  period CHAR(7) NOT NULL,
  buyer_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  status VARCHAR(16) NOT NULL DEFAULT 'posted' COMMENT 'posted/reversed',
  entry_no VARCHAR(32) NOT NULL DEFAULT '',
  reversal_entry_no VARCHAR(32) NOT NULL DEFAULT '',
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_demand_bad_debt_period_buyer (period, buyer_id),
  KEY idx_sc_demand_bad_debt_status (status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='demand bad debt provision';
