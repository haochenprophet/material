-- 015 legacy parts: import Greatwall CIS full rows for category pages/search
-- Additive; caller selects target DB.

CREATE TABLE IF NOT EXISTS legacy_part (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  source_key CHAR(64) NOT NULL,
  source_table VARCHAR(64) NOT NULL DEFAULT 'Greatwall CIS',
  part_type VARCHAR(32) NOT NULL,
  category_key VARCHAR(64) NOT NULL,
  subcategory_key VARCHAR(64) NOT NULL,
  part_number VARCHAR(191) NOT NULL,
  greatwall_number VARCHAR(191) NULL,
  component_name VARCHAR(255) NOT NULL,
  description VARCHAR(500) NULL,
  value VARCHAR(128) NULL,
  package_type VARCHAR(64) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_legacy_source_key (source_key),
  KEY idx_legacy_category (category_key, subcategory_key),
  KEY idx_legacy_part_number (part_number),
  KEY idx_legacy_type (part_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='Greatwall CIS legacy parts';
