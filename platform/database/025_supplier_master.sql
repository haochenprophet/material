-- 025 supplier master: supplier profile, qualification, performance baseline
-- Additive only. Target DB selected by caller. Re-runnable.

CREATE TABLE IF NOT EXISTS sc_supplier (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code VARCHAR(64) NOT NULL,
  name VARCHAR(200) NOT NULL,
  supplier_type ENUM('manufacturer','distributor','broker','service') NOT NULL DEFAULT 'distributor',
  owner VARCHAR(120) NULL,
  status ENUM('prospect','qualified','active','paused','blacklisted') NOT NULL DEFAULT 'prospect',
  rating DECIMAL(4,2) NOT NULL DEFAULT 0,
  lead_days INT NOT NULL DEFAULT 0,
  credit_days INT NOT NULL DEFAULT 0,
  email VARCHAR(191) NULL,
  phone VARCHAR(32) NULL,
  note VARCHAR(500) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_supplier_code (code),
  KEY idx_sc_supplier_status (status, supplier_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='supplier master';

CREATE TABLE IF NOT EXISTS sc_supplier_qualification (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  supplier_id BIGINT UNSIGNED NOT NULL,
  qualification_type VARCHAR(64) NOT NULL,
  certificate_no VARCHAR(120) NULL,
  valid_until DATE NULL,
  status ENUM('pending','valid','expired','rejected') NOT NULL DEFAULT 'pending',
  note VARCHAR(500) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  KEY idx_sc_supplier_qual (supplier_id, status),
  CONSTRAINT fk_sc_supplier_qual FOREIGN KEY (supplier_id) REFERENCES sc_supplier (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='supplier qualification';
