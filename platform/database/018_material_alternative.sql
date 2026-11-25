-- 018 material alternatives: approved/proposed substitutes within a project
-- Additive only. Target DB selected by caller. Re-runnable.

CREATE TABLE IF NOT EXISTS sc_alternative (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id BIGINT UNSIGNED NOT NULL,
  primary_part VARCHAR(191) NOT NULL,
  alternative_part VARCHAR(191) NOT NULL,
  alternative_name VARCHAR(255) NULL,
  reason VARCHAR(200) NULL,
  status ENUM('proposed','validating','approved','rejected','expired') NOT NULL DEFAULT 'proposed',
  validated_by VARCHAR(120) NULL,
  validated_at DATETIME(3) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_alt_pair (project_id, primary_part, alternative_part),
  KEY idx_sc_alt_project (project_id, status),
  KEY idx_sc_alt_part (primary_part),
  CONSTRAINT fk_sc_alt_project FOREIGN KEY (project_id) REFERENCES sc_project (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='material alternative / substitute';
