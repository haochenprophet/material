-- 070 release pipeline (M10 F07)
-- Additive only: release runs + events + quality gates for the release pipeline.
-- No DELETE / TRUNCATE / DROP statements. Apply once per database (CREATE TABLE IF NOT EXISTS).

CREATE TABLE IF NOT EXISTS sc_release_pipeline_run (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  run_key VARCHAR(64) NOT NULL COMMENT 'idempotency key of release run',
  version VARCHAR(48) NOT NULL,
  environment VARCHAR(24) NOT NULL DEFAULT 'production',
  stage VARCHAR(24) NOT NULL DEFAULT 'build',
  status VARCHAR(24) NOT NULL DEFAULT 'PLANNED',
  canary_percent INT NOT NULL DEFAULT 0,
  gates_json TEXT NOT NULL,
  created_by VARCHAR(40) NOT NULL DEFAULT 'system',
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  finished_at DATETIME(3) NULL,
  rollback_reason VARCHAR(200) NOT NULL DEFAULT '',
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_release_pipeline_run (run_key),
  KEY idx_sc_release_pipeline_cursor (id),
  KEY idx_sc_release_pipeline_status (status, id),
  KEY idx_sc_release_pipeline_stage (stage, id),
  KEY idx_sc_release_pipeline_env (environment, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='release pipeline runs for M10 F07';

CREATE TABLE IF NOT EXISTS sc_release_pipeline_event (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  run_key VARCHAR(64) NOT NULL,
  event_type VARCHAR(32) NOT NULL,
  stage VARCHAR(24) NOT NULL DEFAULT 'build',
  message VARCHAR(240) NOT NULL,
  actor VARCHAR(40) NOT NULL DEFAULT 'system',
  occurred_at DATETIME(3) NOT NULL,
  dedupe_key VARCHAR(120) NOT NULL COMMENT 'event idempotency key',
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_release_pipeline_event (dedupe_key),
  KEY idx_sc_release_pipeline_event_cursor (id),
  KEY idx_sc_release_pipeline_event_run (run_key, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='release pipeline events for M10 F07';

CREATE TABLE IF NOT EXISTS sc_release_pipeline_gate (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  run_key VARCHAR(64) NOT NULL,
  gate_key VARCHAR(32) NOT NULL,
  status VARCHAR(16) NOT NULL DEFAULT 'pending',
  detail VARCHAR(240) NOT NULL DEFAULT '',
  checked_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_release_pipeline_gate (run_key, gate_key),
  KEY idx_sc_release_pipeline_gate_run (run_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='release quality gates for M10 F07';
