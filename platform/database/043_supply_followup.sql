-- 043 supply follow-up: cases, events, notifications across material→payment
CREATE TABLE IF NOT EXISTS sc_followup_case (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  case_no VARCHAR(40) NOT NULL,
  enterprise_id BIGINT UNSIGNED NULL,
  project_id BIGINT UNSIGNED NULL,
  supplier_id BIGINT UNSIGNED NULL,
  material_part VARCHAR(191) NOT NULL,
  material_name VARCHAR(255) NOT NULL,
  po_ref VARCHAR(80) NULL,
  stage ENUM('material_ready','production','transport','logistics','delivery','inspection','payment','closed') NOT NULL DEFAULT 'material_ready',
  status ENUM('open','at_risk','blocked','closed') NOT NULL DEFAULT 'open',
  owner_user_id BIGINT UNSIGNED NULL,
  due_at DATETIME(3) NULL,
  last_event_at DATETIME(3) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_followup_case_no (case_no),
  KEY idx_followup_scope (enterprise_id, status, due_at),
  KEY idx_followup_supplier (supplier_id, stage)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='supply chain follow-up case';

CREATE TABLE IF NOT EXISTS sc_followup_event (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  case_id BIGINT UNSIGNED NOT NULL,
  stage VARCHAR(32) NOT NULL,
  event_type VARCHAR(40) NOT NULL DEFAULT 'stage',
  note VARCHAR(500) NULL,
  actor_user_id BIGINT UNSIGNED NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  KEY idx_followup_event_case (case_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='follow-up stage event';

CREATE TABLE IF NOT EXISTS sc_followup_notification (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  case_id BIGINT UNSIGNED NOT NULL,
  recipient_type ENUM('supplier','buyer','platform') NOT NULL,
  recipient_user_id BIGINT UNSIGNED NULL,
  channel VARCHAR(24) NOT NULL DEFAULT 'in_app',
  title VARCHAR(200) NOT NULL,
  body VARCHAR(1000) NOT NULL,
  status ENUM('pending','sent','read') NOT NULL DEFAULT 'pending',
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  sent_at DATETIME(3) NULL,
  PRIMARY KEY (id),
  KEY idx_followup_notify_case (case_id, id),
  KEY idx_followup_notify_recipient (recipient_type, status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='auto follow-up notification';
