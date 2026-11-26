-- 069 search degradation & fallback (M04 F10)
-- Additive only: health snapshots + last-known-good fallback result snapshots.
-- No DELETE / TRUNCATE / DROP statements. Apply once per database (CREATE TABLE IF NOT EXISTS).

CREATE TABLE IF NOT EXISTS sc_search_health_snapshot (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  snapshot_id VARCHAR(64) NOT NULL COMMENT 'probe idempotency key',
  search_ok TINYINT(1) NOT NULL DEFAULT 1,
  cache_ok TINYINT(1) NOT NULL DEFAULT 1,
  db_ok TINYINT(1) NOT NULL DEFAULT 1,
  index_lag_seconds INT NOT NULL DEFAULT 0,
  mode VARCHAR(24) NOT NULL DEFAULT 'normal',
  notice VARCHAR(255) NOT NULL DEFAULT '',
  shard_key VARCHAR(64) NOT NULL DEFAULT '',
  captured_at DATETIME(3) NOT NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_search_health_snapshot (snapshot_id),
  KEY idx_sc_search_health_cursor (id),
  KEY idx_sc_search_health_mode (mode, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='search dependency health snapshots for M04 F10';

CREATE TABLE IF NOT EXISTS sc_search_fallback_result (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  cache_key VARCHAR(80) NOT NULL COMMENT 'SearchCachePolicy::key()',
  query_text VARCHAR(200) NOT NULL DEFAULT '',
  mode VARCHAR(24) NOT NULL DEFAULT 'cache_only',
  payload MEDIUMTEXT NOT NULL,
  result_count INT NOT NULL DEFAULT 0,
  expires_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_search_fallback_result (cache_key),
  KEY idx_sc_search_fallback_cursor (id),
  KEY idx_sc_search_fallback_mode (mode, id),
  KEY idx_sc_search_fallback_expiry (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='last-known-good search result snapshots for M04 F10';
