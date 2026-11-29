-- 113 payment readiness audit
-- Additive only. No DELETE / TRUNCATE / DROP.

CREATE TABLE IF NOT EXISTS sc_payment_readiness_check (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  mode VARCHAR(16) NOT NULL DEFAULT 'mock',
  providers_ready INT NOT NULL DEFAULT 0,
  providers_total INT NOT NULL DEFAULT 0,
  snapshot_json LONGTEXT NOT NULL,
  created_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_sc_payment_readiness_created (created_at, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='payment readiness audit snapshots';
