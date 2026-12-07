-- 130 global laptop NPI platform: templates, programs, stages, checks, tasks, risks, decisions, events
-- 仅新增表（additive）：本文件仅包含建表、列与索引定义，不含跨表约束或数据变更语句。

CREATE TABLE IF NOT EXISTS sc_laptop_npi_template (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code VARCHAR(64) NOT NULL,
  name VARCHAR(160) NOT NULL,
  base_profile VARCHAR(32) NOT NULL,
  lifecycle_model VARCHAR(32) NOT NULL,
  config_json TEXT NOT NULL,
  is_system TINYINT(1) NOT NULL DEFAULT 1,
  status VARCHAR(16) NOT NULL DEFAULT 'active',
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_laptop_npi_template_code (code),
  KEY idx_laptop_npi_template_profile (base_profile, status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='laptop NPI profile template';

CREATE TABLE IF NOT EXISTS sc_laptop_npi_program (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  program_no VARCHAR(40) NOT NULL,
  name VARCHAR(160) NOT NULL,
  template_code VARCHAR(64) NOT NULL DEFAULT '',
  base_profile VARCHAR(32) NOT NULL,
  company_type VARCHAR(80) NOT NULL DEFAULT '',
  product_line VARCHAR(80) NOT NULL DEFAULT '',
  product_type VARCHAR(80) NOT NULL DEFAULT '',
  customer VARCHAR(160) NOT NULL DEFAULT '',
  markets TEXT NOT NULL,
  lifecycle_model VARCHAR(32) NOT NULL,
  current_stage VARCHAR(32) NOT NULL DEFAULT '',
  status VARCHAR(16) NOT NULL DEFAULT 'active',
  pm_owner VARCHAR(80) NOT NULL DEFAULT '',
  start_date DATE NULL DEFAULT NULL,
  target_launch DATE NULL DEFAULT NULL,
  budget_cents BIGINT UNSIGNED NOT NULL DEFAULT 0,
  currency VARCHAR(8) NOT NULL DEFAULT 'CNY',
  demand_qty BIGINT UNSIGNED NOT NULL DEFAULT 0,
  project_id BIGINT UNSIGNED NULL DEFAULT NULL,
  config_json TEXT NOT NULL,
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_laptop_npi_program_no (program_no),
  KEY idx_laptop_npi_program_profile (base_profile, status, current_stage),
  KEY idx_laptop_npi_program_project (project_id),
  KEY idx_laptop_npi_program_updated (updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='laptop NPI program';

CREATE TABLE IF NOT EXISTS sc_laptop_npi_stage (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  program_id BIGINT UNSIGNED NOT NULL,
  stage_code VARCHAR(32) NOT NULL,
  seq SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  name VARCHAR(80) NOT NULL DEFAULT '',
  status VARCHAR(16) NOT NULL DEFAULT 'not_started',
  planned_start DATE NULL DEFAULT NULL,
  planned_end DATE NULL DEFAULT NULL,
  actual_start DATE NULL DEFAULT NULL,
  actual_end DATE NULL DEFAULT NULL,
  gate_decision VARCHAR(16) NOT NULL DEFAULT '',
  gate_reviewer VARCHAR(80) NOT NULL DEFAULT '',
  gate_note TEXT NOT NULL,
  decided_at DATETIME(3) NULL DEFAULT NULL,
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_laptop_npi_stage (program_id, stage_code),
  KEY idx_laptop_npi_stage_seq (program_id, seq)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='laptop NPI lifecycle stage';

CREATE TABLE IF NOT EXISTS sc_laptop_npi_check (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  program_id BIGINT UNSIGNED NOT NULL,
  stage_code VARCHAR(32) NOT NULL,
  workstream VARCHAR(32) NOT NULL,
  check_code VARCHAR(40) NOT NULL,
  name VARCHAR(160) NOT NULL,
  description TEXT NOT NULL,
  is_required TINYINT(1) NOT NULL DEFAULT 0,
  status VARCHAR(16) NOT NULL DEFAULT 'not_started',
  owner_role VARCHAR(40) NOT NULL DEFAULT '',
  owner VARCHAR(80) NOT NULL DEFAULT '',
  evidence VARCHAR(300) NOT NULL DEFAULT '',
  due_date DATE NULL DEFAULT NULL,
  verified_at DATETIME(3) NULL DEFAULT NULL,
  note VARCHAR(500) NOT NULL DEFAULT '',
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_laptop_npi_check (program_id, stage_code, check_code),
  KEY idx_laptop_npi_check_ws (program_id, stage_code, workstream, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='laptop NPI gate check item';

CREATE TABLE IF NOT EXISTS sc_laptop_npi_task (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  program_id BIGINT UNSIGNED NOT NULL,
  stage_code VARCHAR(32) NOT NULL,
  workstream VARCHAR(32) NOT NULL DEFAULT '',
  task_code VARCHAR(40) NOT NULL,
  title VARCHAR(200) NOT NULL,
  description TEXT NOT NULL,
  owner_role VARCHAR(40) NOT NULL DEFAULT '',
  owner VARCHAR(80) NOT NULL DEFAULT '',
  priority VARCHAR(16) NOT NULL DEFAULT 'normal',
  status VARCHAR(16) NOT NULL DEFAULT 'todo',
  due_date DATE NULL DEFAULT NULL,
  evidence VARCHAR(300) NOT NULL DEFAULT '',
  note VARCHAR(500) NOT NULL DEFAULT '',
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_laptop_npi_task (program_id, stage_code, task_code),
  KEY idx_laptop_npi_task_status (program_id, status, due_date),
  KEY idx_laptop_npi_task_stage (program_id, stage_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='laptop NPI task';

CREATE TABLE IF NOT EXISTS sc_laptop_npi_risk (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  program_id BIGINT UNSIGNED NOT NULL,
  stage_code VARCHAR(32) NOT NULL DEFAULT '',
  workstream VARCHAR(32) NOT NULL DEFAULT '',
  kind VARCHAR(16) NOT NULL DEFAULT 'risk',
  title VARCHAR(200) NOT NULL,
  description TEXT NOT NULL,
  probability TINYINT UNSIGNED NOT NULL DEFAULT 3,
  impact TINYINT UNSIGNED NOT NULL DEFAULT 3,
  severity VARCHAR(16) NOT NULL DEFAULT 'medium',
  status VARCHAR(16) NOT NULL DEFAULT 'open',
  owner VARCHAR(80) NOT NULL DEFAULT '',
  mitigation TEXT NOT NULL,
  due_date DATE NULL DEFAULT NULL,
  linked_issue_id BIGINT UNSIGNED NULL DEFAULT NULL,
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_laptop_npi_risk_severity (program_id, severity, status),
  KEY idx_laptop_npi_risk_stage (program_id, stage_code, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='laptop NPI risk/issue/change';

CREATE TABLE IF NOT EXISTS sc_laptop_npi_decision (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  program_id BIGINT UNSIGNED NOT NULL,
  stage_code VARCHAR(32) NOT NULL,
  decision VARCHAR(16) NOT NULL,
  rationale TEXT NOT NULL,
  reviewer VARCHAR(80) NOT NULL DEFAULT '',
  evidence VARCHAR(300) NOT NULL DEFAULT '',
  decided_at DATETIME(3) NOT NULL,
  created_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_laptop_npi_decision_program (program_id, stage_code, id),
  KEY idx_laptop_npi_decision_time (program_id, decided_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='laptop NPI gate/decision log (append only)';

CREATE TABLE IF NOT EXISTS sc_laptop_npi_event (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  program_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  entity_type VARCHAR(16) NOT NULL DEFAULT 'program',
  entity_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  action VARCHAR(32) NOT NULL DEFAULT '',
  actor VARCHAR(80) NOT NULL DEFAULT '',
  message VARCHAR(500) NOT NULL DEFAULT '',
  created_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_laptop_npi_event_program (program_id, created_at, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='laptop NPI activity event';
