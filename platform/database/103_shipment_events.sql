-- 103 shipment tracking events (additive): append-only logistics timeline
CREATE TABLE IF NOT EXISTS shipment_event (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  shipment_id BIGINT UNSIGNED NOT NULL,
  status VARCHAR(24) NOT NULL,
  source VARCHAR(16) NOT NULL DEFAULT 'manual',
  reason_code VARCHAR(40) NULL,
  note VARCHAR(255) NULL,
  occurred_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  payload_json JSON NULL,
  uuid CHAR(36) NOT NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_shipment_event_uuid (uuid),
  KEY idx_shipment_event_shipment (shipment_id, occurred_at),
  KEY idx_shipment_event_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='shipment tracking timeline (append only)';
