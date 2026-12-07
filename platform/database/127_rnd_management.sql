-- 127 R&D management domain: projects, requirements, defects, iterations, releases, gate reviews, events
-- 仅新增表（additive）：本文件仅包含建表、列与索引定义，不含跨表约束或数据变更语句。

CREATE TABLE IF NOT EXISTS sc_rnd_project (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_no VARCHAR(40) NOT NULL,
  name VARCHAR(160) NOT NULL,
  project_type VARCHAR(16) NOT NULL DEFAULT 'npi',
  stage VARCHAR(16) NOT NULL DEFAULT 'concept',
  status VARCHAR(16) NOT NULL DEFAULT 'active',
  owner VARCHAR(80) NOT NULL DEFAULT '',
  start_date DATE NULL DEFAULT NULL,
  target_date DATE NULL DEFAULT NULL,
  budget_cents BIGINT UNSIGNED NOT NULL DEFAULT 0,
  spent_cents BIGINT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_rnd_project_no (project_no),
  KEY idx_rnd_project_status (status, id),
  KEY idx_rnd_project_stage (stage, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='R&D project';

CREATE TABLE IF NOT EXISTS sc_rnd_requirement (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  req_no VARCHAR(40) NOT NULL,
  project_id BIGINT UNSIGNED NOT NULL,
  title VARCHAR(200) NOT NULL,
  description TEXT NOT NULL,
  priority VARCHAR(8) NOT NULL DEFAULT 'p2',
  status VARCHAR(16) NOT NULL DEFAULT 'draft',
  owner VARCHAR(80) NOT NULL DEFAULT '',
  acceptance_criteria TEXT NOT NULL,
  estimate_points DECIMAL(6,1) NOT NULL DEFAULT 0.0,
  iteration_id BIGINT UNSIGNED NULL DEFAULT NULL,
  release_id BIGINT UNSIGNED NULL DEFAULT NULL,
  due_date DATE NULL DEFAULT NULL,
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_rnd_requirement_no (req_no),
  KEY idx_rnd_requirement_project_status (project_id, status),
  KEY idx_rnd_requirement_release (release_id),
  KEY idx_rnd_requirement_due (due_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='R&D requirement';

CREATE TABLE IF NOT EXISTS sc_rnd_defect (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  defect_no VARCHAR(40) NOT NULL,
  project_id BIGINT UNSIGNED NOT NULL,
  requirement_id BIGINT UNSIGNED NULL DEFAULT NULL,
  title VARCHAR(200) NOT NULL,
  description TEXT NOT NULL,
  severity VARCHAR(16) NOT NULL DEFAULT 'major',
  status VARCHAR(16) NOT NULL DEFAULT 'open',
  owner VARCHAR(80) NOT NULL DEFAULT '',
  found_in_release VARCHAR(40) NOT NULL DEFAULT '',
  root_cause TEXT NOT NULL,
  resolved_in_release VARCHAR(40) NULL DEFAULT NULL,
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_rnd_defect_no (defect_no),
  KEY idx_rnd_defect_project_status_severity (project_id, status, severity),
  KEY idx_rnd_defect_requirement (requirement_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='R&D defect';

CREATE TABLE IF NOT EXISTS sc_rnd_iteration (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  iteration_no VARCHAR(40) NOT NULL,
  project_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(160) NOT NULL,
  goal TEXT NOT NULL,
  status VARCHAR(16) NOT NULL DEFAULT 'planned',
  capacity_points DECIMAL(6,1) NOT NULL DEFAULT 0.0,
  planned_points DECIMAL(6,1) NOT NULL DEFAULT 0.0,
  start_date DATE NULL DEFAULT NULL,
  end_date DATE NULL DEFAULT NULL,
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_rnd_iteration_no (iteration_no),
  KEY idx_rnd_iteration_project_status (project_id, status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='R&D iteration';

CREATE TABLE IF NOT EXISTS sc_rnd_release (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  release_no VARCHAR(40) NOT NULL,
  project_id BIGINT UNSIGNED NOT NULL,
  version VARCHAR(40) NOT NULL,
  name VARCHAR(160) NOT NULL DEFAULT '',
  status VARCHAR(16) NOT NULL DEFAULT 'draft',
  gate VARCHAR(16) NOT NULL DEFAULT 'validation',
  planned_date DATE NULL DEFAULT NULL,
  released_at DATETIME(3) NULL DEFAULT NULL,
  notes TEXT NOT NULL,
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_rnd_release_no (release_no),
  KEY idx_rnd_release_project_status (project_id, status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='R&D release';

CREATE TABLE IF NOT EXISTS sc_rnd_gate_review (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id BIGINT UNSIGNED NOT NULL,
  gate VARCHAR(16) NOT NULL,
  status VARCHAR(16) NOT NULL DEFAULT 'pending',
  reviewer VARCHAR(80) NOT NULL DEFAULT '',
  decision_note TEXT NOT NULL,
  decided_at DATETIME(3) NULL DEFAULT NULL,
  created_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_rnd_gate_review_project_gate (project_id, gate),
  KEY idx_rnd_gate_review_project (project_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='R&D stage gate review';

CREATE TABLE IF NOT EXISTS sc_rnd_event (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  entity_type VARCHAR(16) NOT NULL DEFAULT 'project',
  entity_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  actor VARCHAR(80) NOT NULL DEFAULT '',
  action VARCHAR(32) NOT NULL DEFAULT '',
  message VARCHAR(500) NOT NULL DEFAULT '',
  created_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_rnd_event_project (project_id, id),
  KEY idx_rnd_event_entity (entity_type, entity_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='R&D activity event';
