-- 022 project contracts: supplier agreement / amount / validity
-- Additive only. Target DB selected by caller. Re-runnable.

CREATE TABLE IF NOT EXISTS sc_contract (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id BIGINT UNSIGNED NOT NULL,
  contract_no VARCHAR(64) NOT NULL,
  supplier_name VARCHAR(200) NOT NULL,
  amount DECIMAL(18,4) NOT NULL DEFAULT 0,
  currency CHAR(3) NOT NULL DEFAULT 'CNY',
  status ENUM('draft','active','expired','closed') NOT NULL DEFAULT 'draft',
  start_date DATE NULL,
  end_date DATE NULL,
  terms VARCHAR(1000) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_contract_no (contract_no),
  KEY idx_sc_contract_project (project_id, status),
  CONSTRAINT fk_sc_contract_project FOREIGN KEY (project_id) REFERENCES sc_project (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='project supplier contract';
