-- 041 platform realtime messaging: conversations, members, messages
CREATE TABLE IF NOT EXISTS sc_conversation (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  type ENUM('direct','group') NOT NULL DEFAULT 'direct',
  title VARCHAR(120) NULL,
  direct_key VARCHAR(160) NULL,
  created_by BIGINT UNSIGNED NULL,
  last_message_at DATETIME(3) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_conversation_direct (direct_key),
  KEY idx_conversation_last (last_message_at, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='communication conversation';

CREATE TABLE IF NOT EXISTS sc_conversation_member (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  conversation_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  role VARCHAR(24) NOT NULL DEFAULT 'member',
  last_read_message_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  joined_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_conversation_member (conversation_id, user_id),
  KEY idx_member_user (user_id, conversation_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='conversation membership';

CREATE TABLE IF NOT EXISTS sc_message (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  conversation_id BIGINT UNSIGNED NOT NULL,
  sender_user_id BIGINT UNSIGNED NOT NULL,
  body TEXT NOT NULL,
  content_type VARCHAR(24) NOT NULL DEFAULT 'text',
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  KEY idx_message_conversation (conversation_id, id),
  KEY idx_message_sender (sender_user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='conversation message';
