-- 102 service charges: QC/fulfillment/storage as independent revenue lines (additive)
CREATE TABLE IF NOT EXISTS sc_service_charge (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  charge_no VARCHAR(64) NOT NULL,
  order_no VARCHAR(40) NULL,
  charge_type VARCHAR(24) NOT NULL DEFAULT 'quality',
  amount DECIMAL(18,4) NOT NULL DEFAULT 0,
  cost DECIMAL(18,4) NOT NULL DEFAULT 0,
  status VARCHAR(16) NOT NULL DEFAULT 'billed',
  source_ref VARCHAR(80) NULL,
  note VARCHAR(255) NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_service_charge_no (charge_no),
  KEY idx_service_charge_order (order_no),
  KEY idx_service_charge_type (charge_type,status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='QC/fulfillment/storage service revenue';
