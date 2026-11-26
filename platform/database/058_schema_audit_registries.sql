-- 058 schema audit registries produced by db-schema-agent (additive, no deletion)
CREATE TABLE IF NOT EXISTS sc_db_schema_finding (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  database_name VARCHAR(64) NOT NULL DEFAULT 'mats_platform_next2',
  table_name VARCHAR(64) NOT NULL,
  capability VARCHAR(40) NOT NULL,
  finding_key VARCHAR(160) NOT NULL,
  severity ENUM('P0','P1','P2','info') NOT NULL DEFAULT 'P2',
  classification ENUM('real','false_positive','not_applicable','needs_review') NOT NULL DEFAULT 'needs_review',
  action ENUM('none','add_index','add_unique','add_constraint','manual_only','register') NOT NULL DEFAULT 'register',
  evidence_json JSON NULL,
  status ENUM('open','accepted','rejected','done') NOT NULL DEFAULT 'open',
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_finding (database_name, table_name, capability, finding_key),
  KEY idx_finding_class (classification, severity, table_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='去重 schema 发现台账';

CREATE TABLE IF NOT EXISTS sc_db_cascade_guard (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  constraint_name VARCHAR(64) NOT NULL,
  child_table VARCHAR(64) NOT NULL,
  parent_table VARCHAR(64) NOT NULL,
  delete_rule ENUM('CASCADE','SET NULL','RESTRICT','NO ACTION') NOT NULL,
  risk_level ENUM('high','medium','low') NOT NULL DEFAULT 'low',
  requires_manual_confirm TINYINT(1) NOT NULL DEFAULT 1,
  retention_reason VARCHAR(255) NULL,
  reviewed_by VARCHAR(64) NULL,
  reviewed_at DATETIME(3) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_cascade_guard (constraint_name),
  KEY idx_cascade_parent (parent_table, risk_level)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='CASCADE 删除风险登记，配合删除政策';

CREATE TABLE IF NOT EXISTS sc_db_schema_change (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  change_no VARCHAR(48) NOT NULL,
  change_type ENUM('create_table','add_index','add_unique','add_check','add_fk','backfill','other') NOT NULL,
  object_name VARCHAR(128) NOT NULL,
  ddl_text TEXT NOT NULL,
  rollback_sql TEXT NULL,
  status ENUM('applied','skipped','failed') NOT NULL DEFAULT 'applied',
  detail_json JSON NULL,
  applied_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_change_no (change_no),
  KEY idx_change_object (object_name, change_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='已执行 schema 变更台账';
