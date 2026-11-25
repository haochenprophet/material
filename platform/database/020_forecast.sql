-- 020 demand forecast: project/material/period demand projections
-- Additive only. Target DB selected by caller. Re-runnable.

CREATE TABLE IF NOT EXISTS sc_forecast (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id BIGINT UNSIGNED NOT NULL,
  material_part VARCHAR(191) NOT NULL,
  period CHAR(7) NOT NULL,
  quantity DECIMAL(18,4) NOT NULL,
  confidence DECIMAL(5,2) NOT NULL DEFAULT 60,
  source VARCHAR(48) NOT NULL DEFAULT 'manual',
  status ENUM('draft','approved','closed') NOT NULL DEFAULT 'draft',
  notes VARCHAR(500) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_forecast (project_id, material_part, period),
  KEY idx_sc_forecast_project (project_id, period),
  KEY idx_sc_forecast_part (material_part, period),
  CONSTRAINT fk_sc_forecast_project FOREIGN KEY (project_id) REFERENCES sc_project (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='demand forecast by material/period';
