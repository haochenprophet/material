-- 128 R&D enterprise program domain: programs, phases, disciplines, deliverables, gate reviews, events
-- 仅新增表（additive）：本文件仅包含建表、列与索引定义，不含跨表约束或数据变更语句。

CREATE TABLE IF NOT EXISTS sc_rnd_program (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  program_no VARCHAR(40) NOT NULL,
  name VARCHAR(160) NOT NULL,
  industry VARCHAR(32) NOT NULL,
  product_type VARCHAR(40) NOT NULL DEFAULT '',
  customer VARCHAR(160) NOT NULL DEFAULT '',
  pm_owner VARCHAR(80) NOT NULL DEFAULT '',
  status VARCHAR(16) NOT NULL DEFAULT 'active',
  current_phase VARCHAR(16) NOT NULL DEFAULT 'rfi',
  health_score INT NOT NULL DEFAULT 0,
  start_date DATE NULL DEFAULT NULL,
  target_date DATE NULL DEFAULT NULL,
  budget_cents BIGINT UNSIGNED NOT NULL DEFAULT 0,
  spent_cents BIGINT UNSIGNED NOT NULL DEFAULT 0,
  project_id BIGINT UNSIGNED NULL DEFAULT NULL,
  description TEXT NOT NULL,
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_rnd_program_no (program_no),
  KEY idx_rnd_program_industry (industry, status, id),
  KEY idx_rnd_program_phase (current_phase),
  KEY idx_rnd_program_project (project_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='R&D program header';

CREATE TABLE IF NOT EXISTS sc_rnd_program_phase (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  program_id BIGINT UNSIGNED NOT NULL,
  phase VARCHAR(16) NOT NULL,
  seq SMALLINT UNSIGNED NOT NULL DEFAULT 0,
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
  UNIQUE KEY uk_rnd_program_phase (program_id, phase),
  KEY idx_rnd_program_phase_seq (program_id, seq)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='R&D program phase gate';

CREATE TABLE IF NOT EXISTS sc_rnd_program_discipline (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  program_id BIGINT UNSIGNED NOT NULL,
  phase VARCHAR(16) NOT NULL,
  discipline VARCHAR(16) NOT NULL,
  status VARCHAR(16) NOT NULL DEFAULT 'not_started',
  owner VARCHAR(80) NOT NULL DEFAULT '',
  progress SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  note TEXT NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_rnd_program_discipline (program_id, phase, discipline),
  KEY idx_rnd_program_discipline_phase (program_id, phase)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='R&D program discipline matrix cell';

CREATE TABLE IF NOT EXISTS sc_rnd_deliverable (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  program_id BIGINT UNSIGNED NOT NULL,
  phase VARCHAR(16) NOT NULL,
  discipline VARCHAR(16) NOT NULL,
  name VARCHAR(200) NOT NULL,
  doc_type VARCHAR(16) NOT NULL DEFAULT 'doc',
  is_required TINYINT(1) NOT NULL DEFAULT 0,
  status VARCHAR(16) NOT NULL DEFAULT 'draft',
  owner VARCHAR(80) NOT NULL DEFAULT '',
  due_date DATE NULL DEFAULT NULL,
  version VARCHAR(40) NOT NULL DEFAULT 'v1',
  file_ref VARCHAR(255) NOT NULL DEFAULT '',
  note TEXT NOT NULL,
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_rnd_deliverable_scope (program_id, phase, discipline),
  KEY idx_rnd_deliverable_status (program_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='R&D program deliverable';

CREATE TABLE IF NOT EXISTS sc_rnd_program_review (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  program_id BIGINT UNSIGNED NOT NULL,
  phase VARCHAR(16) NOT NULL,
  status VARCHAR(16) NOT NULL DEFAULT 'pending',
  reviewer VARCHAR(80) NOT NULL DEFAULT '',
  qa_signoff TINYINT(1) NOT NULL DEFAULT 0,
  dqa_signoff TINYINT(1) NOT NULL DEFAULT 0,
  ca_signoff TINYINT(1) NOT NULL DEFAULT 0,
  decision_note TEXT NOT NULL,
  decided_at DATETIME(3) NULL DEFAULT NULL,
  created_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_rnd_program_review (program_id, phase),
  KEY idx_rnd_program_review_status (program_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='R&D program gate review';

CREATE TABLE IF NOT EXISTS sc_rnd_program_event (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  program_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  entity_type VARCHAR(16) NOT NULL DEFAULT 'program',
  entity_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  actor VARCHAR(80) NOT NULL DEFAULT '',
  action VARCHAR(32) NOT NULL DEFAULT '',
  message VARCHAR(500) NOT NULL DEFAULT '',
  created_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_rnd_program_event (program_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='R&D program activity event';
