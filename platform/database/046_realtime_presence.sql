-- 046 realtime presence and high-concurrency hot-path indexes
CREATE TABLE IF NOT EXISTS sc_user_presence (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  role VARCHAR(24) NOT NULL DEFAULT 'buyer',
  status ENUM('online','away','offline') NOT NULL DEFAULT 'online',
  last_seen_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_presence_user (user_id),
  KEY idx_presence_role (role, status, last_seen_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='online presence heartbeat';

CREATE INDEX idx_message_fanout ON sc_message (conversation_id, id, sender_user_id);
CREATE INDEX idx_conversation_member_active ON sc_conversation_member (user_id, left_at, pinned);
CREATE INDEX idx_service_ticket_assignee ON sc_service_ticket (assignee_user_id, status, sla_due_at);
CREATE INDEX idx_followup_due ON sc_followup_case (status, due_at, supplier_id);
