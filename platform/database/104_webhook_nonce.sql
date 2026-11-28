-- 104 webhook replay guard (additive): nonce ledger, append-only
CREATE TABLE IF NOT EXISTS webhook_nonce (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  provider VARCHAR(24) NOT NULL,
  nonce VARCHAR(80) NOT NULL,
  received_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  expires_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_webhook_nonce (provider, nonce),
  KEY idx_webhook_nonce_expiry (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='webhook nonce replay guard (append only)';
