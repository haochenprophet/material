-- 017 supply quotes: RFQ response lines for demand/project sourcing
-- Additive only. Target DB selected by caller. Re-runnable.

CREATE TABLE IF NOT EXISTS sc_quote (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code VARCHAR(64) NOT NULL,
  project_id BIGINT UNSIGNED NOT NULL,
  supplier_name VARCHAR(200) NOT NULL,
  supplier_code VARCHAR(64) NULL,
  status ENUM('draft','sent','accepted','rejected','expired') NOT NULL DEFAULT 'draft',
  currency CHAR(3) NOT NULL DEFAULT 'CNY',
  lead_days INT NOT NULL DEFAULT 0,
  valid_until DATE NULL,
  total_amount DECIMAL(18,4) NOT NULL DEFAULT 0,
  notes VARCHAR(500) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_quote_code (code),
  KEY idx_sc_quote_project (project_id, status),
  CONSTRAINT fk_sc_quote_project FOREIGN KEY (project_id) REFERENCES sc_project (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='supplier quote header';

CREATE TABLE IF NOT EXISTS sc_quote_line (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  quote_id BIGINT UNSIGNED NOT NULL,
  demand_id BIGINT UNSIGNED NULL,
  material_part VARCHAR(191) NOT NULL,
  quantity DECIMAL(18,4) NOT NULL,
  unit_price DECIMAL(18,4) NOT NULL,
  lead_days INT NOT NULL DEFAULT 0,
  moq DECIMAL(18,4) NOT NULL DEFAULT 1,
  note VARCHAR(500) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  KEY idx_sc_quote_line (quote_id),
  KEY idx_sc_quote_part (material_part),
  CONSTRAINT fk_sc_quote_line_quote FOREIGN KEY (quote_id) REFERENCES sc_quote (id) ON DELETE CASCADE,
  CONSTRAINT fk_sc_quote_line_demand FOREIGN KEY (demand_id) REFERENCES sc_demand (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='supplier quote line';
