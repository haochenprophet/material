-- 134 R&D function matrix / product concept / finance snapshots
-- 仅新增表（additive）：本文件只包含建表、列与索引定义，不含跨表约束或数据变更语句。
-- 数据库删除仍需人工确认；本迁移不包含 DELETE/TRUNCATE/DROP/ALTER DROP。

CREATE TABLE IF NOT EXISTS sc_rnd_function_item (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  program_id BIGINT UNSIGNED NOT NULL,
  function_key VARCHAR(32) NOT NULL,
  title VARCHAR(200) NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'planned',
  critical TINYINT(1) NOT NULL DEFAULT 0,
  deliverable VARCHAR(120) NOT NULL DEFAULT '',
  owner VARCHAR(80) NOT NULL DEFAULT '',
  evidence TEXT NULL,
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_rnd_function_item_program (program_id, function_key, status),
  KEY idx_rnd_function_item_status (status, updated_at, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='R&D function matrix work item';

CREATE TABLE IF NOT EXISTS sc_rnd_concept_feature (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  program_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(200) NOT NULL,
  function_key VARCHAR(32) NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'defined',
  critical TINYINT(1) NOT NULL DEFAULT 0,
  evidence TEXT NULL,
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_rnd_concept_feature_program (program_id, status, id),
  KEY idx_rnd_concept_feature_function (function_key, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='Final product concept feature';

CREATE TABLE IF NOT EXISTS sc_rnd_finance_snapshot (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  program_id BIGINT UNSIGNED NOT NULL,
  budget DECIMAL(18,2) NOT NULL DEFAULT 0,
  committed DECIMAL(18,2) NOT NULL DEFAULT 0,
  spent DECIMAL(18,2) NOT NULL DEFAULT 0,
  forecast DECIMAL(18,2) NOT NULL DEFAULT 0,
  unit_cost DECIMAL(18,2) NOT NULL DEFAULT 0,
  price DECIMAL(18,2) NOT NULL DEFAULT 0,
  volume INT UNSIGNED NOT NULL DEFAULT 0,
  note VARCHAR(500) NOT NULL DEFAULT '',
  captured_by VARCHAR(80) NOT NULL DEFAULT '',
  created_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_rnd_finance_snapshot_program (program_id, created_at, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='R&D finance snapshot (append-only)';
