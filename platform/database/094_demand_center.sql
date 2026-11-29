-- 094 demand publishing center
-- Additive only: demand profile, supplier claims, demand trace. No DELETE / TRUNCATE / DROP.
-- Re-runnable (CREATE TABLE IF NOT EXISTS). 不建 ON DELETE CASCADE 外键。

CREATE TABLE IF NOT EXISTS sc_demand_profile (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  rfq_no VARCHAR(40) NOT NULL COMMENT '关联 sc_rfq，一条需求唯一',
  buyer_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  buyer_name VARCHAR(120) NOT NULL DEFAULT '',
  buyer_role VARCHAR(20) NOT NULL DEFAULT 'buyer',
  category_key VARCHAR(60) NOT NULL DEFAULT '',
  spec_json TEXT NOT NULL COMMENT '技术规格/核心要素',
  quality_requirements TEXT NOT NULL COMMENT '品质与交付要求',
  package_price DECIMAL(18,4) NOT NULL DEFAULT 0,
  currency CHAR(3) NOT NULL DEFAULT 'CNY',
  datasheet_file_key VARCHAR(64) NULL DEFAULT NULL,
  credit_score INT NOT NULL DEFAULT 0,
  credit_level VARCHAR(12) NOT NULL DEFAULT 'C',
  review_status VARCHAR(20) NOT NULL DEFAULT 'pending' COMMENT 'pending/approved/rejected/needs_changes',
  review_note VARCHAR(500) NOT NULL DEFAULT '',
  reviewed_by BIGINT UNSIGNED NULL DEFAULT NULL,
  reviewed_at DATETIME(3) NULL DEFAULT NULL,
  published_at DATETIME(3) NULL DEFAULT NULL,
  close_reason VARCHAR(500) NOT NULL DEFAULT '',
  closed_at DATETIME(3) NULL DEFAULT NULL,
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_demand_profile_rfq (rfq_no),
  KEY idx_sc_demand_profile_review (review_status, created_at),
  KEY idx_sc_demand_profile_buyer (buyer_id, id),
  KEY idx_sc_demand_profile_category (category_key, review_status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='demand publishing profile';

CREATE TABLE IF NOT EXISTS sc_demand_claim (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  rfq_no VARCHAR(40) NOT NULL,
  supplier_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  supplier_name VARCHAR(120) NOT NULL DEFAULT '',
  message VARCHAR(500) NOT NULL DEFAULT '',
  status VARCHAR(20) NOT NULL DEFAULT 'active',
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_demand_claim (rfq_no, supplier_id),
  KEY idx_sc_demand_claim_cursor (rfq_no, id),
  KEY idx_sc_demand_claim_supplier (supplier_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='supplier demand claims';

CREATE TABLE IF NOT EXISTS sc_demand_event (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  rfq_no VARCHAR(40) NOT NULL,
  event_type VARCHAR(32) NOT NULL,
  actor_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  actor_role VARCHAR(20) NOT NULL DEFAULT '',
  message VARCHAR(255) NOT NULL DEFAULT '',
  metadata_json TEXT NOT NULL,
  created_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_sc_demand_event_cursor (rfq_no, id),
  KEY idx_sc_demand_event_type (event_type, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='demand trace events';
