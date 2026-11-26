-- 064 material operations: partition plan, dedup candidates, quality issues
-- Additive only. 为 1000 万物料准备分区计划、去重候选与数据质量账本；不在此文件中建大分区表。

CREATE TABLE IF NOT EXISTS sc_material_partition_plan (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  table_name VARCHAR(64) NOT NULL,
  partition_name VARCHAR(32) NOT NULL,
  range_min BIGINT UNSIGNED NOT NULL,
  range_max BIGINT UNSIGNED NOT NULL,
  strategy ENUM('range_id','range_date','list_category') NOT NULL DEFAULT 'range_id',
  status ENUM('planned','applied','retired') NOT NULL DEFAULT 'planned',
  ddl_text TEXT NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_material_partition (table_name, partition_name),
  KEY idx_sc_material_partition_status (table_name, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='partition plan for 10M material tables (DDL reviewed, not auto-run)';

CREATE TABLE IF NOT EXISTS sc_material_dedup_candidate (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  dedup_key CHAR(64) NOT NULL,
  material_id BIGINT UNSIGNED NOT NULL,
  matched_material_id BIGINT UNSIGNED NOT NULL,
  score DECIMAL(5,2) NOT NULL DEFAULT 0,
  status ENUM('open','merged','dismissed') NOT NULL DEFAULT 'open',
  reviewed_by BIGINT UNSIGNED NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_material_dedup (dedup_key, material_id, matched_material_id),
  KEY idx_sc_material_dedup_status (status, id),
  KEY idx_sc_material_dedup_material (material_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='duplicate material candidates (human review, never auto-delete)';

CREATE TABLE IF NOT EXISTS sc_material_quality_issue (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  material_id BIGINT UNSIGNED NOT NULL,
  rule_code VARCHAR(64) NOT NULL,
  severity ENUM('info','warn','error') NOT NULL DEFAULT 'warn',
  detail VARCHAR(1000) NULL,
  status ENUM('open','fixed','ignored') NOT NULL DEFAULT 'open',
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  KEY idx_sc_material_quality_status (status, severity, id),
  KEY idx_sc_material_quality_material (material_id, rule_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='material data quality issue ledger';
