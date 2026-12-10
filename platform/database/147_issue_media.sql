-- 147 issue multimedia description media (additive only)
CREATE TABLE IF NOT EXISTS sc_issue_media (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  issue_id BIGINT UNSIGNED NOT NULL,
  uploader_user_id BIGINT UNSIGNED NULL,
  media_type VARCHAR(16) NOT NULL,
  storage_key VARCHAR(255) NULL,
  external_url VARCHAR(1000) NULL,
  title VARCHAR(255) NOT NULL DEFAULT '',
  mime VARCHAR(120) NULL,
  size_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
  sha256 CHAR(64) NULL,
  visibility VARCHAR(16) NOT NULL DEFAULT 'public',
  sort_order INT NOT NULL DEFAULT 0,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  KEY idx_issue_media_issue (issue_id, sort_order, id),
  KEY idx_issue_media_sha (sha256)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='issue multimedia description items';
