-- 122 universal search analytics
-- Additive only. No DELETE / TRUNCATE / DROP.

CREATE TABLE IF NOT EXISTS sc_universal_search_event (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  query_text VARCHAR(200) NOT NULL DEFAULT '',
  scope VARCHAR(40) NOT NULL DEFAULT 'all',
  result_count INT NOT NULL DEFAULT 0,
  viewer_role VARCHAR(20) NOT NULL DEFAULT '',
  latency_ms DECIMAL(10,2) NOT NULL DEFAULT 0,
  created_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_universal_search_created (created_at, id),
  KEY idx_universal_search_scope (scope, created_at),
  KEY idx_universal_search_query (query_text, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='universal search events';
