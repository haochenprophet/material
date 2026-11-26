-- 062 material scale: attribute index, hot/cold metadata, cross-db reference ledger, import batches
-- Additive only. 目标：1000 万物料可查询/可筛选/可冷热分层，跨库只存引用不建外键。

CREATE TABLE IF NOT EXISTS sc_material_attr_index (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  material_id BIGINT UNSIGNED NOT NULL,
  attr_code VARCHAR(64) NOT NULL,
  value_text VARCHAR(191) NULL,
  value_num DECIMAL(18,4) NULL,
  weight TINYINT UNSIGNED NOT NULL DEFAULT 100,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_material_attr (material_id, attr_code, value_text),
  KEY idx_sc_material_attr_filter (attr_code, value_num),
  KEY idx_sc_material_attr_text (attr_code, value_text),
  KEY idx_sc_material_attr_material (material_id, attr_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='denormalized hot attribute index for 10M materials (facets)';

CREATE TABLE IF NOT EXISTS sc_material_scale_meta (
  material_id BIGINT UNSIGNED NOT NULL,
  hot_score DECIMAL(10,4) NOT NULL DEFAULT 0,
  last_access_at DATETIME(3) NULL,
  archive_status ENUM('hot','warm','cold') NOT NULL DEFAULT 'hot',
  detail_shard SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (material_id),
  KEY idx_sc_material_meta_archive (archive_status, last_access_at),
  KEY idx_sc_material_meta_hot (hot_score)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='material hot/cold tiering and detail shard';

CREATE TABLE IF NOT EXISTS sc_material_ref (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  ref_type VARCHAR(32) NOT NULL,
  ref_id VARCHAR(64) NOT NULL,
  material_id BIGINT UNSIGNED NOT NULL,
  shard_no SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_material_ref (ref_type, ref_id, material_id),
  KEY idx_sc_material_ref_material (material_id, ref_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='cross-db reference ledger (no FK by design)';

CREATE TABLE IF NOT EXISTS sc_material_import_batch (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  batch_no VARCHAR(64) NOT NULL,
  source VARCHAR(64) NOT NULL,
  total_rows INT UNSIGNED NOT NULL DEFAULT 0,
  ok_rows INT UNSIGNED NOT NULL DEFAULT 0,
  failed_rows INT UNSIGNED NOT NULL DEFAULT 0,
  status ENUM('pending','running','done','failed','rolled_back') NOT NULL DEFAULT 'pending',
  report_path VARCHAR(255) NULL,
  started_at DATETIME(3) NULL,
  finished_at DATETIME(3) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_material_import_batch (batch_no),
  KEY idx_sc_material_import_status (status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='10M material import batch ledger';
