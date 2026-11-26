-- 071 rollback drill (M10 F08)
-- Additive only: rollback drills + steps + checkpoints.
-- No DELETE / TRUNCATE / DROP statements. Apply once per database (CREATE TABLE IF NOT EXISTS).

CREATE TABLE IF NOT EXISTS sc_rollback_drill (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  drill_key VARCHAR(64) NOT NULL COMMENT 'idempotency key of rollback drill',
  service VARCHAR(40) NOT NULL,
  target_version VARCHAR(32) NOT NULL,
  rollback_version VARCHAR(32) NOT NULL,
  status VARCHAR(24) NOT NULL DEFAULT 'PLANNED',
  steps_total INT NOT NULL DEFAULT 0,
  steps_done INT NOT NULL DEFAULT 0,
  reason VARCHAR(200) NOT NULL DEFAULT '',
  created_by VARCHAR(40) NOT NULL DEFAULT 'system',
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  finished_at DATETIME(3) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_rollback_drill (drill_key),
  KEY idx_sc_rollback_drill_cursor (id),
  KEY idx_sc_rollback_drill_status (status, id),
  KEY idx_sc_rollback_drill_service (service, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='rollback drills for M10 F08';

CREATE TABLE IF NOT EXISTS sc_rollback_drill_step (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  drill_key VARCHAR(64) NOT NULL,
  step_no INT NOT NULL,
  name VARCHAR(80) NOT NULL,
  status VARCHAR(16) NOT NULL DEFAULT 'pending',
  detail VARCHAR(240) NOT NULL DEFAULT '',
  started_at DATETIME(3) NOT NULL,
  finished_at DATETIME(3) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_rollback_drill_step (drill_key, step_no),
  KEY idx_sc_rollback_drill_step_drill (drill_key, step_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='rollback drill steps for M10 F08';

CREATE TABLE IF NOT EXISTS sc_rollback_drill_checkpoint (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  drill_key VARCHAR(64) NOT NULL,
  checkpoint_key VARCHAR(80) NOT NULL COMMENT 'checkpoint idempotency key',
  metric VARCHAR(32) NOT NULL,
  baseline DECIMAL(14,4) NOT NULL DEFAULT 0,
  observed DECIMAL(14,4) NOT NULL DEFAULT 0,
  tolerance DECIMAL(6,2) NOT NULL DEFAULT 20,
  ok TINYINT(1) NOT NULL DEFAULT 1,
  captured_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_rollback_drill_checkpoint (checkpoint_key),
  KEY idx_sc_rollback_drill_checkpoint_cursor (id),
  KEY idx_sc_rollback_drill_checkpoint_drill (drill_key, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='rollback drill metric checkpoints for M10 F08';
