-- 068 search event telemetry (M04 F09)
-- Additive only: creates the search analytics event store used by
-- SearchAnalyticsService / PdoSearchEventRepository and /api/v1/search/analytics/*.
-- No DELETE / TRUNCATE / DROP statements. Apply once per database (CREATE TABLE IF NOT EXISTS).

CREATE TABLE IF NOT EXISTS sc_search_event (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  event_id VARCHAR(64) NOT NULL COMMENT 'client idempotency key',
  event_type VARCHAR(32) NOT NULL COMMENT 'search_query|result_click|zero_result',
  query_text VARCHAR(200) NOT NULL DEFAULT '',
  surface VARCHAR(40) NOT NULL DEFAULT 'search',
  result_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  position INT NOT NULL DEFAULT 0,
  user_hash CHAR(16) NOT NULL DEFAULT 'anon',
  shard_key VARCHAR(64) NOT NULL DEFAULT '',
  occurred_at DATETIME(3) NOT NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_search_event_event_id (event_id),
  KEY idx_sc_search_event_cursor (id),
  KEY idx_sc_search_event_type (event_type, id),
  KEY idx_sc_search_event_surface (surface, id),
  KEY idx_sc_search_event_query (query_text(64))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='search analytics events for M04 F09';
