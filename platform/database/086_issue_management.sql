-- 086 issue management: unified cross-role issue center (MVP)
-- Additive DDL only: CREATE TABLE IF NOT EXISTS; no DROP/DELETE/UPDATE.
-- Apply only after backup and migration review.

CREATE TABLE IF NOT EXISTS sc_issue (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  issue_no VARCHAR(40) NOT NULL,
  issue_type VARCHAR(32) NOT NULL DEFAULT 'customer',
  scope_type VARCHAR(24) NOT NULL DEFAULT 'buyer',
  owner_party_id BIGINT UNSIGNED NULL,
  title VARCHAR(200) NOT NULL,
  description TEXT NOT NULL,
  source_channel VARCHAR(32) NOT NULL DEFAULT 'web',
  source_ref_type VARCHAR(32) NULL,
  source_ref_id VARCHAR(80) NULL,
  reporter_user_id BIGINT UNSIGNED NULL,
  reporter_role VARCHAR(24) NOT NULL DEFAULT 'buyer',
  reporter_contact VARCHAR(191) NULL,
  assignee_user_id BIGINT UNSIGNED NULL,
  queue_code VARCHAR(32) NOT NULL DEFAULT 'triage',
  priority ENUM('low','normal','high','urgent') NOT NULL DEFAULT 'normal',
  severity VARCHAR(8) NOT NULL DEFAULT 'S3',
  status_code VARCHAR(32) NOT NULL DEFAULT 'triage',
  state ENUM('open','closed') NOT NULL DEFAULT 'open',
  labels_json JSON NULL,
  sla_due_at DATETIME(3) NULL,
  first_response_at DATETIME(3) NULL,
  resolved_at DATETIME(3) NULL,
  closed_at DATETIME(3) NULL,
  reopen_count INT UNSIGNED NOT NULL DEFAULT 0,
  duplicate_of_id BIGINT UNSIGNED NULL,
  idempotency_key CHAR(64) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_issue_no (issue_no),
  UNIQUE KEY uk_issue_idempotency (idempotency_key),
  KEY idx_issue_queue (state, status_code, priority, sla_due_at),
  KEY idx_issue_assignee (assignee_user_id, state, updated_at),
  KEY idx_issue_reporter (reporter_user_id, state, created_at),
  KEY idx_issue_scope (scope_type, owner_party_id, state, created_at),
  KEY idx_issue_source (source_ref_type, source_ref_id),
  KEY idx_issue_updated (updated_at, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='unified issue/work item';

CREATE TABLE IF NOT EXISTS sc_issue_note (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  issue_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NULL,
  note_type ENUM('public','internal','system') NOT NULL DEFAULT 'public',
  body TEXT NOT NULL,
  meta_json JSON NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  KEY idx_issue_note_issue (issue_id, id),
  KEY idx_issue_note_type (issue_id, note_type, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='issue discussion / internal note / system note';

CREATE TABLE IF NOT EXISTS sc_issue_event (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  issue_id BIGINT UNSIGNED NOT NULL,
  actor_user_id BIGINT UNSIGNED NULL,
  event_type VARCHAR(48) NOT NULL,
  from_json JSON NULL,
  to_json JSON NULL,
  note VARCHAR(500) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  KEY idx_issue_event_issue (issue_id, id),
  KEY idx_issue_event_type (event_type, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='append-only issue timeline event';

CREATE TABLE IF NOT EXISTS sc_issue_link (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  issue_id BIGINT UNSIGNED NOT NULL,
  linked_issue_id BIGINT UNSIGNED NOT NULL,
  relation ENUM('related','duplicate','blocks','blocked_by') NOT NULL DEFAULT 'related',
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_issue_link (issue_id, linked_issue_id, relation),
  KEY idx_issue_link_target (linked_issue_id, relation)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='issue relationship graph';

CREATE TABLE IF NOT EXISTS sc_issue_watcher (
  issue_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (issue_id, user_id),
  KEY idx_issue_watcher_user (user_id, issue_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='issue watcher';

CREATE TABLE IF NOT EXISTS sc_todo (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  issue_id BIGINT UNSIGNED NULL,
  action VARCHAR(32) NOT NULL DEFAULT 'assigned',
  state ENUM('pending','done','snoozed') NOT NULL DEFAULT 'pending',
  dedupe_key CHAR(64) NOT NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  done_at DATETIME(3) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_todo_dedupe (dedupe_key),
  KEY idx_todo_user (user_id, state, created_at),
  KEY idx_todo_issue (issue_id, state)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='issue to-do';
