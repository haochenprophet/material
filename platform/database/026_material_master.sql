-- 026 material master: canonical part record
-- Additive only. Target DB selected by caller. Re-runnable.

CREATE TABLE IF NOT EXISTS sc_material (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  part_no VARCHAR(191) NOT NULL,
  name VARCHAR(255) NOT NULL,
  category VARCHAR(120) NULL,
  brand VARCHAR(120) NULL,
  unit VARCHAR(16) NOT NULL DEFAULT 'pcs',
  specs VARCHAR(500) NULL,
  lifecycle ENUM('active','nrnd','eol','obsolete') NOT NULL DEFAULT 'active',
  moq DECIMAL(18,4) NOT NULL DEFAULT 1,
  reference_price DECIMAL(18,4) NOT NULL DEFAULT 0,
  image_path VARCHAR(255) NULL,
  status ENUM('draft','published','archived') NOT NULL DEFAULT 'published',
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_material_part (part_no),
  KEY idx_sc_material_category (category, lifecycle),
  KEY idx_sc_material_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='material master';
