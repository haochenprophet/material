-- 044 inventory planning: policies and forecast snapshots
CREATE TABLE IF NOT EXISTS sc_inventory_policy (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  enterprise_id BIGINT UNSIGNED NULL,
  material_part VARCHAR(191) NOT NULL,
  warehouse VARCHAR(64) NOT NULL DEFAULT 'DEFAULT',
  lead_days INT UNSIGNED NOT NULL DEFAULT 30,
  safety_days INT UNSIGNED NOT NULL DEFAULT 14,
  service_level DECIMAL(5,2) NOT NULL DEFAULT 95.00,
  reorder_point DECIMAL(18,4) NOT NULL DEFAULT 0,
  eoq DECIMAL(18,4) NOT NULL DEFAULT 0,
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_inventory_policy (material_part, warehouse, enterprise_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='inventory replenishment policy';

CREATE TABLE IF NOT EXISTS sc_inventory_forecast (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  material_part VARCHAR(191) NOT NULL,
  warehouse VARCHAR(64) NOT NULL DEFAULT 'DEFAULT',
  horizon_days INT UNSIGNED NOT NULL,
  qty_forecast DECIMAL(18,4) NOT NULL DEFAULT 0,
  price_forecast DECIMAL(18,4) NOT NULL DEFAULT 0,
  cost_forecast DECIMAL(18,4) NOT NULL DEFAULT 0,
  confidence DECIMAL(5,4) NOT NULL DEFAULT 0,
  method VARCHAR(40) NOT NULL DEFAULT 'linear_trend',
  recommendation VARCHAR(200) NULL,
  generated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_inventory_forecast (material_part, warehouse, horizon_days),
  KEY idx_inventory_forecast_part (material_part, generated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='inventory quantity/price/cost forecast snapshot';
