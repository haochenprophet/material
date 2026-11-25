-- 032 commercial scale: enterprise accounts, members, daily metrics
-- Additive only. Target DB selected by caller. Apply once per database.

CREATE TABLE IF NOT EXISTS sc_enterprise (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code VARCHAR(64) NOT NULL,
  name VARCHAR(200) NOT NULL,
  enterprise_type ENUM('buyer','seller','both') NOT NULL DEFAULT 'both',
  status ENUM('pending','active','paused','closed') NOT NULL DEFAULT 'pending',
  industry VARCHAR(120) NULL,
  region VARCHAR(120) NULL,
  scale ENUM('micro','small','medium','large','key') NOT NULL DEFAULT 'small',
  employee_count INT NOT NULL DEFAULT 0,
  credit_level ENUM('new','A','B','C','D') NOT NULL DEFAULT 'new',
  public_summary VARCHAR(1000) NULL,
  logo_path VARCHAR(255) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_enterprise_code (code),
  KEY idx_sc_enterprise_public (status, enterprise_type, id),
  KEY idx_sc_enterprise_industry (industry, region, status),
  KEY idx_sc_enterprise_name (name),
  KEY idx_sc_enterprise_scale (scale, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='enterprise account for 100k-tenant scale';

CREATE TABLE IF NOT EXISTS sc_enterprise_member (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  enterprise_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  member_role ENUM('owner','admin','buyer','seller','viewer') NOT NULL DEFAULT 'buyer',
  status ENUM('invited','active','disabled') NOT NULL DEFAULT 'invited',
  joined_at DATETIME(3) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_enterprise_member (enterprise_id, user_id),
  KEY idx_sc_enterprise_member_user (user_id, status),
  CONSTRAINT fk_sc_enterprise_member FOREIGN KEY (enterprise_id) REFERENCES sc_enterprise (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='enterprise team membership';

CREATE TABLE IF NOT EXISTS sc_enterprise_metric (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  enterprise_id BIGINT UNSIGNED NOT NULL,
  metric_date DATE NOT NULL,
  gmv DECIMAL(18,2) NOT NULL DEFAULT 0,
  order_count INT NOT NULL DEFAULT 0,
  response_rate DECIMAL(6,3) NOT NULL DEFAULT 0,
  delivery_score DECIMAL(4,2) NOT NULL DEFAULT 0,
  quality_score DECIMAL(4,2) NOT NULL DEFAULT 0,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_enterprise_metric (enterprise_id, metric_date),
  KEY idx_sc_enterprise_metric_date (metric_date, gmv),
  CONSTRAINT fk_sc_enterprise_metric FOREIGN KEY (enterprise_id) REFERENCES sc_enterprise (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='enterprise daily metrics';
