-- 094 issue attachments (additive)
CREATE TABLE IF NOT EXISTS sc_issue_attachment (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  issue_id BIGINT UNSIGNED NOT NULL,
  note_id BIGINT UNSIGNED NULL,
  uploader_user_id BIGINT UNSIGNED NULL,
  kind VARCHAR(16) NOT NULL DEFAULT 'file',
  url VARCHAR(500) NOT NULL,
  original_name VARCHAR(255) NOT NULL,
  mime VARCHAR(120) NULL,
  size_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
  sha256 CHAR(64) NULL,
  visibility VARCHAR(16) NOT NULL DEFAULT 'public',
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  KEY idx_issue_attachment_issue (issue_id,visibility,created_at),
  KEY idx_issue_attachment_note (note_id),
  KEY idx_issue_attachment_sha (sha256)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='issue attachments and evidence files';
