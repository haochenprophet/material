-- 021 allocation: reserve inventory against demand lines
-- Additive only. Target DB selected by caller. Re-runnable.

CREATE TABLE IF NOT EXISTS sc_allocation (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id BIGINT UNSIGNED NOT NULL,
  demand_id BIGINT UNSIGNED NOT NULL,
  lot_id BIGINT UNSIGNED NOT NULL,
  quantity DECIMAL(18,4) NOT NULL,
  status ENUM('reserved','released','consumed') NOT NULL DEFAULT 'reserved',
  idempotency_key VARCHAR(128) NOT NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_alloc_idem (idempotency_key),
  KEY idx_sc_alloc_project (project_id, status),
  KEY idx_sc_alloc_demand (demand_id),
  CONSTRAINT fk_sc_alloc_project FOREIGN KEY (project_id) REFERENCES sc_project (id) ON DELETE CASCADE,
  CONSTRAINT fk_sc_alloc_demand FOREIGN KEY (demand_id) REFERENCES sc_demand (id) ON DELETE CASCADE,
  CONSTRAINT fk_sc_alloc_lot FOREIGN KEY (lot_id) REFERENCES sc_inventory_lot (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='demand-to-lot allocation';
