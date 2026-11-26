-- 054 payment hardening: callback events, refund approval, payout approval, reconciliation, ledger vouchers
CREATE TABLE IF NOT EXISTS payment_callback (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  provider VARCHAR(32) NOT NULL,
  event_id VARCHAR(128) NOT NULL,
  event_type VARCHAR(64) NOT NULL,
  payment_no VARCHAR(32) NULL,
  external_id VARCHAR(128) NULL,
  amount DECIMAL(18,4) NULL,
  currency CHAR(3) NULL,
  raw_body MEDIUMTEXT NULL,
  headers_json JSON NULL,
  verify_status ENUM('verified','invalid','unknown') NOT NULL DEFAULT 'unknown',
  process_status ENUM('received','processed','duplicate','ignored','failed') NOT NULL DEFAULT 'received',
  biz_date DATE NULL,
  received_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  processed_at DATETIME(3) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_callback_provider_event (provider, event_id),
  KEY idx_callback_payment (payment_no, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='payment callback raw event';

CREATE TABLE IF NOT EXISTS reconciliation_item (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  batch_no VARCHAR(40) NOT NULL,
  channel VARCHAR(32) NOT NULL,
  biz_date DATE NOT NULL,
  external_id VARCHAR(128) NULL,
  payment_no VARCHAR(32) NULL,
  diff_type ENUM('long','short','status_mismatch','duplicate','orphan','fee_mismatch') NOT NULL,
  expected_amount DECIMAL(18,4) NOT NULL DEFAULT 0,
  actual_amount DECIMAL(18,4) NOT NULL DEFAULT 0,
  diff DECIMAL(18,4) NOT NULL DEFAULT 0,
  status ENUM('open','resolved','ignored') NOT NULL DEFAULT 'open',
  ticket_no VARCHAR(40) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  resolved_at DATETIME(3) NULL,
  PRIMARY KEY (id),
  KEY idx_recon_batch (batch_no, status),
  KEY idx_recon_external (external_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='reconciliation differences';

CREATE TABLE IF NOT EXISTS ledger_voucher (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  entry_no VARCHAR(32) NOT NULL,
  event_key VARCHAR(160) NOT NULL,
  biz_type VARCHAR(32) NOT NULL,
  biz_id VARCHAR(64) NOT NULL,
  currency CHAR(3) NOT NULL DEFAULT 'CNY',
  status ENUM('posted','reversed') NOT NULL DEFAULT 'posted',
  posted_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  reversed_by VARCHAR(32) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_voucher_entry_no (entry_no),
  UNIQUE KEY uk_voucher_event (event_key),
  KEY idx_voucher_biz (biz_type, biz_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='ledger voucher header';

ALTER TABLE refund
  ADD COLUMN idempotency_key VARCHAR(128) NULL AFTER refund_no,
  ADD COLUMN operator_id BIGINT UNSIGNED NULL AFTER reason,
  ADD COLUMN approver_id BIGINT UNSIGNED NULL AFTER operator_id,
  ADD COLUMN approved_at DATETIME(3) NULL AFTER approver_id,
  ADD COLUMN external_refund_id VARCHAR(128) NULL AFTER status,
  ADD COLUMN refund_type ENUM('original','balance','offline','manual') NOT NULL DEFAULT 'original' AFTER external_refund_id,
  ADD COLUMN settlement_id BIGINT UNSIGNED NULL AFTER refund_type,
  ADD COLUMN version INT UNSIGNED NOT NULL DEFAULT 0 AFTER settlement_id,
  ADD UNIQUE KEY uk_refund_idem (payment_id, idempotency_key);

ALTER TABLE refund
  MODIFY COLUMN status ENUM('created','pending_approval','approved','rejected','processing','succeeded','failed') NOT NULL DEFAULT 'created';

ALTER TABLE payout
  ADD COLUMN payout_no VARCHAR(32) NULL AFTER id,
  ADD COLUMN idempotency_key VARCHAR(128) NULL AFTER payout_no,
  ADD COLUMN operator_id BIGINT UNSIGNED NULL AFTER status,
  ADD COLUMN approved_by BIGINT UNSIGNED NULL AFTER operator_id,
  ADD COLUMN approved_at DATETIME(3) NULL AFTER approved_by,
  ADD COLUMN bank_file VARCHAR(255) NULL AFTER approved_at,
  ADD COLUMN version INT UNSIGNED NOT NULL DEFAULT 0 AFTER bank_file,
  ADD UNIQUE KEY uk_payout_no (payout_no),
  ADD UNIQUE KEY uk_payout_idem (idempotency_key);

ALTER TABLE payout
  MODIFY COLUMN status ENUM('pending','approved','processing','paid','failed') NOT NULL DEFAULT 'pending';

ALTER TABLE payment_split
  ADD COLUMN reversed_amount DECIMAL(18,4) NOT NULL DEFAULT 0 AFTER amount;
