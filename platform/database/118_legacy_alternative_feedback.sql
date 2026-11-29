-- 118 legacy alternative feedback
-- Additive only. No DELETE / TRUNCATE / DROP.

CREATE TABLE IF NOT EXISTS sc_legacy_alternative_feedback (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  source_part VARCHAR(191) NOT NULL,
  candidate_part VARCHAR(191) NOT NULL,
  useful TINYINT(1) NOT NULL DEFAULT 1,
  actor_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_sc_alt_feedback_pair (source_part, candidate_part),
  KEY idx_sc_alt_feedback_created (created_at, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='legacy alternative feedback';
