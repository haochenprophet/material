-- 091 issue operations: SLA pause/snapshot, CSAT, saved views (additive)
-- 仅新增表，不修改 086-090 既有表；应用前先备份。

CREATE TABLE IF NOT EXISTS sc_issue_sla (
  issue_id BIGINT UNSIGNED NOT NULL,
  policy_code VARCHAR(32) NOT NULL DEFAULT 'default',
  first_response_due_at DATETIME(3) NULL,
  resolution_due_at DATETIME(3) NULL,
  first_response_at DATETIME(3) NULL,
  resolved_at DATETIME(3) NULL,
  paused_at DATETIME(3) NULL,
  paused_seconds INT UNSIGNED NOT NULL DEFAULT 0,
  pause_reason VARCHAR(255) NULL,
  escalation_level TINYINT UNSIGNED NOT NULL DEFAULT 0,
  last_escalated_at DATETIME(3) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (issue_id),
  KEY idx_issue_sla_escalation (escalation_level, last_escalated_at),
  KEY idx_issue_sla_paused (paused_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='issue SLA snapshot and pause state';

CREATE TABLE IF NOT EXISTS sc_issue_csat (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  issue_id BIGINT UNSIGNED NOT NULL,
  token CHAR(64) NOT NULL,
  score TINYINT UNSIGNED NULL,
  comment VARCHAR(2000) NULL,
  invited_at DATETIME(3) NULL,
  submitted_at DATETIME(3) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_issue_csat_token (token),
  UNIQUE KEY uk_issue_csat_issue (issue_id),
  KEY idx_issue_csat_score (score, submitted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='issue CSAT invitation and response';

CREATE TABLE IF NOT EXISTS sc_issue_saved_view (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  owner_user_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(80) NOT NULL,
  scope_type VARCHAR(24) NOT NULL DEFAULT 'platform',
  filters_json JSON NULL,
  columns_json JSON NULL,
  sort_code VARCHAR(32) NOT NULL DEFAULT 'updated',
  view_mode VARCHAR(16) NOT NULL DEFAULT 'list',
  visibility VARCHAR(16) NOT NULL DEFAULT 'private',
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  KEY idx_issue_saved_view_owner (owner_user_id, updated_at),
  KEY idx_issue_saved_view_scope (scope_type, visibility, updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='issue saved views';
