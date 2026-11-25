-- 016 supply chain core: project/NPI-IPD, demand, inventory, inspection, production issue
-- Additive only. Target DB must be selected by the caller. Re-runnable via IF NOT EXISTS.

CREATE TABLE IF NOT EXISTS sc_project (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code VARCHAR(64) NOT NULL,
  name VARCHAR(200) NOT NULL,
  project_type ENUM('npi','ipd','trade','internal') NOT NULL DEFAULT 'npi',
  stage VARCHAR(64) NOT NULL DEFAULT 'concept',
  status ENUM('active','paused','closed','archived') NOT NULL DEFAULT 'active',
  owner VARCHAR(120) NOT NULL,
  customer VARCHAR(200) NULL,
  target_cost DECIMAL(18,4) NOT NULL DEFAULT 0,
  start_date DATE NULL,
  target_date DATE NULL,
  metadata JSON NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_project_code (code),
  KEY idx_sc_project_status (status, project_type),
  KEY idx_sc_project_stage (stage)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='project / NPI / IPD header';

CREATE TABLE IF NOT EXISTS sc_project_event (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id BIGINT UNSIGNED NOT NULL,
  event_type VARCHAR(48) NOT NULL,
  title VARCHAR(200) NOT NULL,
  event_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  actor VARCHAR(120) NULL,
  status ENUM('pending','done','blocked') NOT NULL DEFAULT 'done',
  ref_type VARCHAR(48) NULL,
  ref_id VARCHAR(64) NULL,
  payload JSON NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  KEY idx_sc_event_project (project_id, event_at),
  KEY idx_sc_event_type (event_type, status),
  CONSTRAINT fk_sc_event_project FOREIGN KEY (project_id) REFERENCES sc_project (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='project timeline';

CREATE TABLE IF NOT EXISTS sc_demand (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id BIGINT UNSIGNED NOT NULL,
  material_part VARCHAR(191) NOT NULL,
  material_name VARCHAR(255) NOT NULL DEFAULT '',
  quantity DECIMAL(18,4) NOT NULL,
  need_date DATE NULL,
  source VARCHAR(48) NOT NULL DEFAULT 'project',
  status ENUM('open','sourcing','quoted','covered','closed') NOT NULL DEFAULT 'open',
  note VARCHAR(500) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  KEY idx_sc_demand_project (project_id, status),
  KEY idx_sc_demand_part (material_part),
  CONSTRAINT fk_sc_demand_project FOREIGN KEY (project_id) REFERENCES sc_project (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='project demand line';

CREATE TABLE IF NOT EXISTS sc_inventory_lot (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id BIGINT UNSIGNED NULL,
  material_part VARCHAR(191) NOT NULL,
  material_name VARCHAR(255) NOT NULL DEFAULT '',
  warehouse VARCHAR(64) NOT NULL DEFAULT 'DEFAULT',
  lot_no VARCHAR(100) NOT NULL DEFAULT 'NA',
  quantity DECIMAL(18,4) NOT NULL DEFAULT 0,
  reserved DECIMAL(18,4) NOT NULL DEFAULT 0,
  unit_cost DECIMAL(18,4) NOT NULL DEFAULT 0,
  status ENUM('available','quarantine','blocked','scrapped') NOT NULL DEFAULT 'available',
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_lot (material_part, warehouse, lot_no),
  KEY idx_sc_lot_project (project_id, status),
  KEY idx_sc_lot_part (material_part, status),
  CONSTRAINT fk_sc_lot_project FOREIGN KEY (project_id) REFERENCES sc_project (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='inventory lot and reservation';

CREATE TABLE IF NOT EXISTS sc_inventory_txn (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  lot_id BIGINT UNSIGNED NOT NULL,
  project_id BIGINT UNSIGNED NULL,
  txn_type ENUM('receive','reserve','release','issue','return','adjust','scrap') NOT NULL,
  quantity DECIMAL(18,4) NOT NULL,
  ref_type VARCHAR(48) NULL,
  ref_id VARCHAR(64) NULL,
  idempotency_key VARCHAR(128) NOT NULL,
  note VARCHAR(500) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_txn_idem (idempotency_key),
  KEY idx_sc_txn_lot (lot_id, created_at),
  KEY idx_sc_txn_project (project_id, created_at),
  CONSTRAINT fk_sc_txn_lot FOREIGN KEY (lot_id) REFERENCES sc_inventory_lot (id) ON DELETE CASCADE,
  CONSTRAINT fk_sc_txn_project FOREIGN KEY (project_id) REFERENCES sc_project (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='inventory transactions';

CREATE TABLE IF NOT EXISTS sc_inspection (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  lot_id BIGINT UNSIGNED NOT NULL,
  project_id BIGINT UNSIGNED NULL,
  inspection_type ENUM('IQC','IPQC','FQC','OQC') NOT NULL DEFAULT 'IQC',
  quantity DECIMAL(18,4) NOT NULL,
  result ENUM('pending','pass','fail','concession') NOT NULL DEFAULT 'pending',
  inspector VARCHAR(120) NULL,
  defect_code VARCHAR(64) NULL,
  notes VARCHAR(1000) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  KEY idx_sc_inspection_lot (lot_id, created_at),
  KEY idx_sc_inspection_result (inspection_type, result),
  CONSTRAINT fk_sc_inspection_lot FOREIGN KEY (lot_id) REFERENCES sc_inventory_lot (id) ON DELETE CASCADE,
  CONSTRAINT fk_sc_inspection_project FOREIGN KEY (project_id) REFERENCES sc_project (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='IQC/IPQC/FQC/OQC records';

CREATE TABLE IF NOT EXISTS sc_production_order (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id BIGINT UNSIGNED NOT NULL,
  code VARCHAR(64) NOT NULL,
  material_part VARCHAR(191) NOT NULL,
  quantity DECIMAL(18,4) NOT NULL,
  status ENUM('draft','released','in_progress','completed','cancelled') NOT NULL DEFAULT 'draft',
  planned_start DATE NULL,
  planned_end DATE NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_po_code (code),
  KEY idx_sc_po_project (project_id, status),
  CONSTRAINT fk_sc_po_project FOREIGN KEY (project_id) REFERENCES sc_project (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='production order';

CREATE TABLE IF NOT EXISTS sc_material_issue (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  production_order_id BIGINT UNSIGNED NOT NULL,
  lot_id BIGINT UNSIGNED NOT NULL,
  issue_type ENUM('issue','return') NOT NULL DEFAULT 'issue',
  quantity DECIMAL(18,4) NOT NULL,
  idempotency_key VARCHAR(128) NOT NULL,
  operator VARCHAR(120) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_issue_idem (idempotency_key),
  KEY idx_sc_issue_po (production_order_id, created_at),
  CONSTRAINT fk_sc_issue_po FOREIGN KEY (production_order_id) REFERENCES sc_production_order (id) ON DELETE CASCADE,
  CONSTRAINT fk_sc_issue_lot FOREIGN KEY (lot_id) REFERENCES sc_inventory_lot (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='production material issue / return';
