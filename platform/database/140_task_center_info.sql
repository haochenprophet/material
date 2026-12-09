-- 140 task center task info overlay: editable role/function/project/location
-- Additive only: CREATE TABLE IF NOT EXISTS; no DROP / DELETE / ALTER.
CREATE TABLE IF NOT EXISTS sc_task_center_task_info (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  task_key VARCHAR(120) NOT NULL,
  role VARCHAR(32) NULL,
  function_name VARCHAR(120) NULL,
  project VARCHAR(300) NULL,
  location VARCHAR(300) NULL,
  updated_by BIGINT UNSIGNED NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_task_center_task_info_key (task_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='task center editable task info';
