-- 149 rich resource access-controlled media (additive only)
CREATE TABLE IF NOT EXISTS sc_rich_resource (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  owner_type VARCHAR(24) NOT NULL,
  owner_id VARCHAR(80) NOT NULL,
  uploader_user_id BIGINT UNSIGNED NULL,
  media_type VARCHAR(16) NOT NULL,
  storage_key VARCHAR(160) NOT NULL,
  title VARCHAR(200) NOT NULL,
  mime VARCHAR(120) NOT NULL,
  size_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
  sha256 CHAR(64) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_rich_resource_owner (owner_type, owner_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
