-- 099 demand totals and finance bridge
-- Additive only: estimated total on demand profile + finance bridge table.
-- No DELETE / TRUNCATE / DROP. Re-runnable where possible.

ALTER TABLE sc_demand_profile ADD COLUMN estimated_total DECIMAL(18,4) NOT NULL DEFAULT 0 AFTER package_price;

CREATE TABLE IF NOT EXISTS sc_demand_finance (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  rfq_no VARCHAR(40) NOT NULL,
  buyer_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  demand_amount DECIMAL(18,4) NOT NULL DEFAULT 0 COMMENT '物料目标合计',
  package_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  contract_no VARCHAR(40) NOT NULL DEFAULT '',
  contract_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  order_count INT NOT NULL DEFAULT 0,
  order_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  deposit_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  deposit_confirmed DECIMAL(18,2) NOT NULL DEFAULT 0,
  deposit_refunded DECIMAL(18,2) NOT NULL DEFAULT 0,
  status VARCHAR(20) NOT NULL DEFAULT 'draft' COMMENT 'draft/contracted/ordered/settled',
  last_synced_at DATETIME(3) NOT NULL,
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_demand_finance_rfq (rfq_no),
  KEY idx_sc_demand_finance_buyer (buyer_id, status, id),
  KEY idx_sc_demand_finance_status (status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='demand to finance bridge';
