-- 052 recommendation telemetry
CREATE TABLE IF NOT EXISTS sc_recommendation_event (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  entity_type VARCHAR(40) NOT NULL DEFAULT 'material',
  entity_id VARCHAR(80) NOT NULL,
  event ENUM('impression','click','convert') NOT NULL,
  algorithm VARCHAR(40) NOT NULL DEFAULT 'hybrid',
  score DECIMAL(10,4) NOT NULL DEFAULT 0,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  KEY idx_rec_user (user_id, created_at),
  KEY idx_rec_entity (entity_type, entity_id, event),
  KEY idx_rec_event (event, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='recommendation impression/click/convert';
