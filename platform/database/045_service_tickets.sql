-- 045 service tickets: cross-segment buyer/seller/merchant/enterprise support
CREATE TABLE IF NOT EXISTS sc_service_ticket (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  ticket_no VARCHAR(40) NOT NULL,
  account_type ENUM('buyer','seller','merchant','enterprise') NOT NULL,
  user_id BIGINT UNSIGNED NULL,
  enterprise_id BIGINT UNSIGNED NULL,
  category VARCHAR(60) NOT NULL,
  subject VARCHAR(200) NOT NULL,
  description TEXT NOT NULL,
  priority ENUM('low','normal','high','urgent') NOT NULL DEFAULT 'normal',
  status ENUM('open','in_progress','waiting','resolved','closed') NOT NULL DEFAULT 'open',
  assignee_user_id BIGINT UNSIGNED NULL,
  sla_due_at DATETIME(3) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_service_ticket_no (ticket_no),
  KEY idx_service_ticket_user (user_id, status, id),
  KEY idx_service_ticket_scope (account_type, status, sla_due_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='cross-segment service ticket';

CREATE TABLE IF NOT EXISTS sc_service_reply (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  ticket_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NULL,
  author_role ENUM('user','staff') NOT NULL DEFAULT 'user',
  body TEXT NOT NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  KEY idx_service_reply_ticket (ticket_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='service ticket reply';
