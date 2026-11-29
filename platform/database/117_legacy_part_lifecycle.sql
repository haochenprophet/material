-- 117 legacy part lifecycle
-- Additive only. No DELETE / TRUNCATE / DROP.

CREATE TABLE IF NOT EXISTS sc_legacy_part_lifecycle (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  part_number VARCHAR(191) NOT NULL,
  lifecycle_status VARCHAR(20) NOT NULL DEFAULT 'unknown' COMMENT 'active/nrnd/eol/unknown',
  replacement_part_no VARCHAR(191) NOT NULL DEFAULT '',
  note VARCHAR(500) NOT NULL DEFAULT '',
  updated_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_legacy_lifecycle_part (part_number),
  KEY idx_sc_legacy_lifecycle_status (lifecycle_status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='legacy part lifecycle and replacement';
