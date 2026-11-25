-- 024 buyer CRM: customer, contacts, opportunities
-- Additive only. Target DB selected by caller. Re-runnable.

CREATE TABLE IF NOT EXISTS sc_customer (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code VARCHAR(64) NOT NULL,
  name VARCHAR(200) NOT NULL,
  customer_type ENUM('buyer','enterprise','distributor') NOT NULL DEFAULT 'buyer',
  owner VARCHAR(120) NULL,
  status ENUM('active','paused','closed') NOT NULL DEFAULT 'active',
  credit_limit DECIMAL(18,4) NOT NULL DEFAULT 0,
  email VARCHAR(191) NULL,
  phone VARCHAR(32) NULL,
  note VARCHAR(500) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_customer_code (code),
  KEY idx_sc_customer_status (status, customer_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='buyer/customer master';

CREATE TABLE IF NOT EXISTS sc_contact (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  customer_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL,
  role VARCHAR(64) NULL,
  email VARCHAR(191) NULL,
  phone VARCHAR(32) NULL,
  primary_flag TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  KEY idx_sc_contact_customer (customer_id),
  CONSTRAINT fk_sc_contact_customer FOREIGN KEY (customer_id) REFERENCES sc_customer (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='customer contact';

CREATE TABLE IF NOT EXISTS sc_opportunity (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  customer_id BIGINT UNSIGNED NOT NULL,
  project_id BIGINT UNSIGNED NULL,
  title VARCHAR(200) NOT NULL,
  stage VARCHAR(48) NOT NULL DEFAULT 'lead',
  amount DECIMAL(18,4) NOT NULL DEFAULT 0,
  status ENUM('open','won','lost') NOT NULL DEFAULT 'open',
  expected_date DATE NULL,
  note VARCHAR(500) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  KEY idx_sc_opp_customer (customer_id, status),
  KEY idx_sc_opp_project (project_id),
  CONSTRAINT fk_sc_opp_customer FOREIGN KEY (customer_id) REFERENCES sc_customer (id) ON DELETE CASCADE,
  CONSTRAINT fk_sc_opp_project FOREIGN KEY (project_id) REFERENCES sc_project (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='customer opportunity';
