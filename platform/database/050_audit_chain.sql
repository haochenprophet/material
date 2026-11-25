-- 050 persistent tamper-evident audit chain
CREATE TABLE IF NOT EXISTS sc_audit_chain (
  seq BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  actor VARCHAR(120) NOT NULL,
  action VARCHAR(120) NOT NULL,
  payload_json JSON NULL,
  prev_hash CHAR(64) NOT NULL,
  hash CHAR(64) NOT NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (seq),
  KEY idx_audit_action (action, seq),
  KEY idx_audit_actor (actor, seq)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='persistent audit hash chain';
