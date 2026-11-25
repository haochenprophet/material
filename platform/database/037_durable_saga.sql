-- 037 durable saga: cross-domain actions with compensation
CREATE TABLE IF NOT EXISTS saga_instance (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  saga_key VARCHAR(128) NOT NULL,
  saga_type VARCHAR(80) NOT NULL,
  status ENUM('running','completed','compensating','compensated','failed') NOT NULL DEFAULT 'running',
  payload JSON NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_saga_key (saga_key),
  KEY idx_saga_status (status, updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='durable saga instance';

CREATE TABLE IF NOT EXISTS saga_step (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  saga_id BIGINT UNSIGNED NOT NULL,
  step_no INT UNSIGNED NOT NULL,
  step_name VARCHAR(100) NOT NULL,
  status ENUM('pending','done','failed','compensated') NOT NULL DEFAULT 'pending',
  error VARCHAR(500) NULL,
  executed_at DATETIME(3) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_saga_step (saga_id, step_no),
  CONSTRAINT fk_saga_step FOREIGN KEY (saga_id) REFERENCES saga_instance (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='saga step state';
