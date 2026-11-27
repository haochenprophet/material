-- 092 issue participants (additive)
CREATE TABLE IF NOT EXISTS sc_issue_participant (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  issue_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  participant_role VARCHAR(24) NOT NULL DEFAULT 'follower',
  active TINYINT UNSIGNED NOT NULL DEFAULT 1,
  added_by BIGINT UNSIGNED NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_issue_participant (issue_id,user_id),
  KEY idx_issue_participant_user (user_id,active,updated_at),
  KEY idx_issue_participant_role (issue_id,participant_role,active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='issue participants and collaborator roles';
