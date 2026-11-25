-- 023 BOM versions: project BOM header + component lines
-- Additive only. Target DB selected by caller. Re-runnable.

CREATE TABLE IF NOT EXISTS sc_bom (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id BIGINT UNSIGNED NOT NULL,
  code VARCHAR(64) NOT NULL,
  version VARCHAR(32) NOT NULL DEFAULT 'A',
  status ENUM('draft','released','obsolete') NOT NULL DEFAULT 'draft',
  note VARCHAR(500) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_bom_version (project_id, code, version),
  KEY idx_sc_bom_project (project_id, status),
  CONSTRAINT fk_sc_bom_project FOREIGN KEY (project_id) REFERENCES sc_project (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='project BOM header/version';

CREATE TABLE IF NOT EXISTS sc_bom_line (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  bom_id BIGINT UNSIGNED NOT NULL,
  component_part VARCHAR(191) NOT NULL,
  component_name VARCHAR(255) NULL,
  quantity_per DECIMAL(18,6) NOT NULL DEFAULT 1,
  unit VARCHAR(16) NOT NULL DEFAULT 'pcs',
  scrap_rate DECIMAL(6,3) NOT NULL DEFAULT 0,
  note VARCHAR(500) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  KEY idx_sc_bom_line (bom_id),
  KEY idx_sc_bom_component (component_part),
  CONSTRAINT fk_sc_bom_line_bom FOREIGN KEY (bom_id) REFERENCES sc_bom (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='project BOM component line';
