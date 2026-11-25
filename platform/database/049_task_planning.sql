-- 049 task planning: tasks, dependencies, activity log
CREATE TABLE IF NOT EXISTS sc_task (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  task_no VARCHAR(40) NOT NULL,
  title VARCHAR(200) NOT NULL,
  description TEXT NULL,
  role ENUM('buyer','seller','merchant','enterprise','platform') NOT NULL DEFAULT 'buyer',
  owner_user_id BIGINT UNSIGNED NULL,
  enterprise_id BIGINT UNSIGNED NULL,
  project_id BIGINT UNSIGNED NULL,
  parent_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  priority ENUM('low','normal','high','urgent') NOT NULL DEFAULT 'normal',
  status ENUM('todo','doing','blocked','review','done','cancelled') NOT NULL DEFAULT 'todo',
  progress TINYINT UNSIGNED NOT NULL DEFAULT 0,
  start_date DATE NULL,
  due_date DATE NULL,
  estimate_hours DECIMAL(8,2) NOT NULL DEFAULT 0,
  actual_hours DECIMAL(8,2) NOT NULL DEFAULT 0,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_task_no (task_no),
  KEY idx_task_owner (owner_user_id, status, due_date),
  KEY idx_task_scope (role, enterprise_id, status, due_date),
  KEY idx_task_project (project_id, status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='cross-role task';

CREATE TABLE IF NOT EXISTS sc_task_dependency (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  task_id BIGINT UNSIGNED NOT NULL,
  depends_on_id BIGINT UNSIGNED NOT NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_task_dependency (task_id, depends_on_id),
  KEY idx_task_depends (depends_on_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='task dependency edge';

CREATE TABLE IF NOT EXISTS sc_task_log (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  task_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NULL,
  action VARCHAR(40) NOT NULL,
  note VARCHAR(500) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  KEY idx_task_log (task_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='task activity log';
