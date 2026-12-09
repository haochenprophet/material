-- 139 task center detail: editable task overlay + trace timeline + multimedia evidence
-- Additive only: CREATE TABLE IF NOT EXISTS; no DROP / DELETE / ALTER.
-- Apply only after backup and human approval in shared/production environments.
CREATE TABLE IF NOT EXISTS sc_task_center_task (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  task_key VARCHAR(120) NOT NULL COMMENT 'unified task key, e.g. issue:3 / task:12 / rnd-final:4',
  title VARCHAR(300) NULL COMMENT 'task title override',
  status VARCHAR(24) NULL COMMENT 'task status override',
  priority VARCHAR(24) NULL COMMENT 'level / priority override',
  progress TINYINT UNSIGNED NULL COMMENT '0-100 progress override',
  owner VARCHAR(160) NULL COMMENT 'assignment owner override',
  due_date DATE NULL COMMENT 'deadline override',
  updated_by BIGINT UNSIGNED NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_task_center_task_key (task_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='task center editable overlay';

CREATE TABLE IF NOT EXISTS sc_task_center_trace (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  task_key VARCHAR(120) NOT NULL,
  entry_type VARCHAR(24) NOT NULL DEFAULT 'note' COMMENT 'note / update / status / progress / assignment / evidence',
  body TEXT NULL,
  status_from VARCHAR(24) NULL,
  status_to VARCHAR(24) NULL,
  progress_from TINYINT UNSIGNED NULL,
  progress_to TINYINT UNSIGNED NULL,
  actor_user_id BIGINT UNSIGNED NULL,
  actor_name VARCHAR(160) NOT NULL DEFAULT '',
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  KEY idx_task_center_trace_key (task_key, created_at, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='task center timeline entry';

CREATE TABLE IF NOT EXISTS sc_task_center_trace_media (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  trace_id BIGINT UNSIGNED NOT NULL,
  kind VARCHAR(16) NOT NULL DEFAULT 'file' COMMENT 'image / video / file',
  url VARCHAR(500) NOT NULL,
  original_name VARCHAR(255) NOT NULL DEFAULT '',
  mime VARCHAR(120) NOT NULL DEFAULT '',
  size_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  KEY idx_task_center_trace_media (trace_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='task center trace multimedia';
