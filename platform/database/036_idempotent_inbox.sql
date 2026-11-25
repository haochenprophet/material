-- 036 idempotent consumer inbox: dedupe at-least-once delivery per consumer
CREATE TABLE IF NOT EXISTS integration_inbox (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  consumer_name VARCHAR(80) NOT NULL,
  event_key VARCHAR(128) NOT NULL,
  status ENUM('processing','processed','failed') NOT NULL DEFAULT 'processing',
  error VARCHAR(500) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  processed_at DATETIME(3) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_inbox_consumer_event (consumer_name, event_key),
  KEY idx_inbox_status (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='consumer idempotency inbox';
