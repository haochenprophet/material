-- 096 demand center operations wave
-- Additive only: notifications, templates, negotiation, deposit payments.
-- No DELETE / TRUNCATE / DROP. Re-runnable.

CREATE TABLE IF NOT EXISTS sc_demand_notification (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  audience_role VARCHAR(20) NOT NULL DEFAULT '' COMMENT 'admin 等角色广播',
  rfq_no VARCHAR(40) NOT NULL DEFAULT '',
  notice_type VARCHAR(32) NOT NULL,
  title VARCHAR(160) NOT NULL,
  message VARCHAR(500) NOT NULL DEFAULT '',
  link VARCHAR(255) NOT NULL DEFAULT '',
  status VARCHAR(16) NOT NULL DEFAULT 'unread' COMMENT 'unread/read',
  dedupe_key VARCHAR(120) NOT NULL,
  created_at DATETIME(3) NOT NULL,
  read_at DATETIME(3) NULL DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_demand_notification_dedupe (dedupe_key),
  KEY idx_sc_demand_notification_user (user_id, status, id),
  KEY idx_sc_demand_notification_role (audience_role, status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='demand center in-app notifications';

CREATE TABLE IF NOT EXISTS sc_demand_template (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  owner_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  name VARCHAR(120) NOT NULL,
  title VARCHAR(160) NOT NULL,
  category_key VARCHAR(60) NOT NULL DEFAULT '',
  spec_text TEXT NOT NULL,
  quality_requirements TEXT NOT NULL,
  package_price DECIMAL(18,4) NOT NULL DEFAULT 0,
  currency CHAR(3) NOT NULL DEFAULT 'CNY',
  lines_json TEXT NOT NULL,
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_sc_demand_template_owner (owner_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='buyer demand templates';

CREATE TABLE IF NOT EXISTS sc_demand_negotiation (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  rfq_no VARCHAR(40) NOT NULL,
  quote_no VARCHAR(48) NOT NULL DEFAULT '',
  supplier_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  round_no INT NOT NULL DEFAULT 1,
  actor_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  actor_role VARCHAR(20) NOT NULL DEFAULT '',
  action VARCHAR(20) NOT NULL COMMENT 'counter/accept/decline',
  amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  message VARCHAR(500) NOT NULL DEFAULT '',
  status VARCHAR(20) NOT NULL DEFAULT 'open',
  created_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_sc_demand_negotiation_rfq (rfq_no, id),
  KEY idx_sc_demand_negotiation_supplier (rfq_no, supplier_id, round_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='demand quote negotiation rounds';

CREATE TABLE IF NOT EXISTS sc_demand_deposit_payment (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  deposit_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  rfq_no VARCHAR(40) NOT NULL,
  supplier_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  payment_no VARCHAR(40) NOT NULL DEFAULT '',
  amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  status VARCHAR(20) NOT NULL DEFAULT 'created' COMMENT 'created/paid/refunded/failed',
  refunded_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  note VARCHAR(500) NOT NULL DEFAULT '',
  created_at DATETIME(3) NOT NULL,
  paid_at DATETIME(3) NULL DEFAULT NULL,
  refunded_at DATETIME(3) NULL DEFAULT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_demand_deposit_payment (rfq_no, supplier_id),
  KEY idx_sc_demand_deposit_payment_no (payment_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='demand deposit payment lifecycle';
