-- 019 short gaps: persisted demand shortage derived from available stock
-- Additive only. Target DB selected by caller. Re-runnable.

CREATE TABLE IF NOT EXISTS sc_shortage (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id BIGINT UNSIGNED NOT NULL,
  demand_id BIGINT UNSIGNED NOT NULL,
  material_part VARCHAR(191) NOT NULL,
  gap_qty DECIMAL(18,4) NOT NULL DEFAULT 0,
  status ENUM('open','sourcing','covered','closed') NOT NULL DEFAULT 'open',
  source VARCHAR(48) NOT NULL DEFAULT 'mrp',
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_shortage_demand (project_id, demand_id),
  KEY idx_sc_shortage_project (project_id, status),
  KEY idx_sc_shortage_part (material_part, status),
  CONSTRAINT fk_sc_shortage_project FOREIGN KEY (project_id) REFERENCES sc_project (id) ON DELETE CASCADE,
  CONSTRAINT fk_sc_shortage_demand FOREIGN KEY (demand_id) REFERENCES sc_demand (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='demand shortage / gap';
