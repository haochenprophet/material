-- 095 demand center iteration 2
-- Additive only: supplier recommendations/quote comparison/feedback/deposit expiry support.
-- No DELETE / TRUNCATE / DROP. 可重复执行。

CREATE TABLE IF NOT EXISTS sc_demand_quote_attachment (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  quote_no VARCHAR(48) NOT NULL,
  rfq_no VARCHAR(40) NOT NULL,
  file_key VARCHAR(64) NOT NULL,
  label VARCHAR(120) NOT NULL DEFAULT '',
  kind VARCHAR(24) NOT NULL DEFAULT 'datasheet',
  created_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_demand_quote_attachment (quote_no, file_key),
  KEY idx_sc_demand_quote_attachment_rfq (rfq_no, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='supplier quote attachments for demand';

CREATE TABLE IF NOT EXISTS sc_demand_feedback (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  rfq_no VARCHAR(40) NOT NULL,
  actor_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  actor_role VARCHAR(20) NOT NULL DEFAULT '',
  rating TINYINT UNSIGNED NOT NULL DEFAULT 0,
  comment VARCHAR(500) NOT NULL DEFAULT '',
  created_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_demand_feedback (rfq_no, actor_id),
  KEY idx_sc_demand_feedback_rfq (rfq_no, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='post-close demand feedback';

CREATE TABLE IF NOT EXISTS sc_demand_deposit (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  rfq_no VARCHAR(40) NOT NULL,
  supplier_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  status VARCHAR(20) NOT NULL DEFAULT 'pending' COMMENT 'pending/confirmed/waived',
  note VARCHAR(500) NOT NULL DEFAULT '',
  confirmed_by BIGINT UNSIGNED NULL DEFAULT NULL,
  confirmed_at DATETIME(3) NULL DEFAULT NULL,
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_demand_deposit (rfq_no, supplier_id),
  KEY idx_sc_demand_deposit_status (status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='supplier deposit gate for demand';
