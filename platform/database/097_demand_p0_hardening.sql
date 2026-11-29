-- 097 demand P0 hardening
-- Additive only: quote versions, deposit callbacks, notification preferences.
-- No DELETE / TRUNCATE / DROP. Re-runnable.

CREATE TABLE IF NOT EXISTS sc_demand_quote_version (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  rfq_no VARCHAR(40) NOT NULL,
  quote_no VARCHAR(48) NOT NULL,
  supplier_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  version_no INT NOT NULL DEFAULT 1,
  total_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  lines_json TEXT NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'active' COMMENT 'active/superseded',
  source VARCHAR(20) NOT NULL DEFAULT 'quote' COMMENT 'quote/negotiation',
  negotiation_id BIGINT UNSIGNED NULL DEFAULT NULL,
  created_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_demand_quote_version (quote_no, version_no),
  KEY idx_sc_demand_quote_version_active (quote_no, status, version_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='immutable quote versions';

CREATE TABLE IF NOT EXISTS sc_demand_deposit_callback (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  provider VARCHAR(32) NOT NULL,
  event_id VARCHAR(120) NOT NULL,
  payment_no VARCHAR(40) NOT NULL,
  external_id VARCHAR(80) NOT NULL DEFAULT '',
  amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  status VARCHAR(20) NOT NULL,
  raw_json TEXT NOT NULL,
  process_status VARCHAR(20) NOT NULL DEFAULT 'received' COMMENT 'received/processed/duplicate/failed',
  created_at DATETIME(3) NOT NULL,
  processed_at DATETIME(3) NULL DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_demand_deposit_callback (provider, event_id),
  KEY idx_sc_demand_deposit_callback_payment (payment_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='deposit payment callbacks';

CREATE TABLE IF NOT EXISTS sc_demand_notification_pref (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  email VARCHAR(191) NOT NULL DEFAULT '',
  phone VARCHAR(32) NOT NULL DEFAULT '',
  im_webhook VARCHAR(255) NOT NULL DEFAULT '',
  email_enabled TINYINT(1) NOT NULL DEFAULT 0,
  sms_enabled TINYINT(1) NOT NULL DEFAULT 0,
  im_enabled TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_demand_notification_pref (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='demand notification channel preferences';
