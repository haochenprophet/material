-- 093 issue API request log (additive)
CREATE TABLE IF NOT EXISTS sc_issue_api_request (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  request_key VARCHAR(80) NULL,
  method VARCHAR(8) NULL,
  path VARCHAR(160) NULL,
  status_code INT NULL,
  issue_id BIGINT UNSIGNED NULL,
  ip_hash CHAR(64) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  KEY idx_issue_api_request_created (created_at),
  KEY idx_issue_api_request_issue (issue_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='issue API request audit log';
