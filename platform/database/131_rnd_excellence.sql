-- 131 R&D excellence persistence: program assessments, portfolio focus actions, review calendar
-- 仅新增表（additive）：本文件仅包含建表、列与索引定义，不含跨表约束或数据变更语句。

CREATE TABLE IF NOT EXISTS sc_rnd_excellence_assessment (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  program_id BIGINT UNSIGNED NOT NULL,
  vision_json TEXT NOT NULL,
  team_json TEXT NOT NULL,
  craft_json TEXT NOT NULL,
  demo_json TEXT NOT NULL,
  ship_json TEXT NOT NULL,
  review_json TEXT NOT NULL,
  secrecy VARCHAR(16) NOT NULL DEFAULT 'internal',
  redlines_json TEXT NOT NULL,
  claims_json TEXT NOT NULL,
  dri_json TEXT NOT NULL,
  updated_by VARCHAR(80) NOT NULL DEFAULT '',
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_rnd_excellence_assessment_program (program_id),
  KEY idx_rnd_excellence_assessment_updated (updated_at, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='R&D product excellence assessment (one per program)';

CREATE TABLE IF NOT EXISTS sc_rnd_excellence_focus (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  program_id BIGINT UNSIGNED NULL DEFAULT NULL,
  action VARCHAR(16) NOT NULL,
  title VARCHAR(200) NOT NULL,
  reason TEXT NOT NULL,
  revisit_condition VARCHAR(500) NOT NULL DEFAULT '',
  status VARCHAR(16) NOT NULL DEFAULT 'active',
  created_by VARCHAR(80) NOT NULL DEFAULT '',
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_rnd_excellence_focus_action (action, status, id),
  KEY idx_rnd_excellence_focus_program (program_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='R&D portfolio focus action (kill/defer)';

CREATE TABLE IF NOT EXISTS sc_rnd_excellence_review (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  program_id BIGINT UNSIGNED NOT NULL,
  stage_code VARCHAR(32) NOT NULL DEFAULT '',
  review_type VARCHAR(32) NOT NULL DEFAULT 'product_review',
  status VARCHAR(16) NOT NULL DEFAULT 'planned',
  scheduled_at DATETIME(3) NOT NULL,
  attendees_json TEXT NOT NULL,
  note TEXT NOT NULL,
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_rnd_excellence_review_program (program_id, scheduled_at, id),
  KEY idx_rnd_excellence_review_status (status, scheduled_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='R&D excellence review calendar entry';

CREATE TABLE IF NOT EXISTS sc_rnd_excellence_event (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  program_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  entity_type VARCHAR(16) NOT NULL DEFAULT '',
  entity_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  action VARCHAR(40) NOT NULL DEFAULT '',
  actor VARCHAR(80) NOT NULL DEFAULT '',
  payload_json TEXT NOT NULL,
  prev_hash CHAR(64) NOT NULL DEFAULT '',
  row_hash CHAR(64) NOT NULL DEFAULT '',
  created_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_rnd_excellence_event_program (program_id, created_at, id),
  KEY idx_rnd_excellence_event_action (action, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='R&D excellence audit event';
