-- 074 price comparison & selection snapshot (M05 F03)
-- Additive only: 比价快照 + 授标建议留痕。No DELETE / TRUNCATE / DROP statements.
-- Re-runnable (CREATE TABLE IF NOT EXISTS). 不建 ON DELETE CASCADE 外键。

CREATE TABLE IF NOT EXISTS sc_price_comparison (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  comparison_key VARCHAR(120) NOT NULL COMMENT 'rfq_no + 报价集指纹，幂等键',
  rfq_no VARCHAR(40) NOT NULL,
  award_mode VARCHAR(16) NOT NULL DEFAULT 'auto',
  status VARCHAR(16) NOT NULL DEFAULT 'computed',
  eligible_count INT NOT NULL DEFAULT 0,
  quote_count INT NOT NULL DEFAULT 0,
  best_supplier_code VARCHAR(40) NOT NULL DEFAULT '',
  lowest_total DECIMAL(18,4) NOT NULL DEFAULT 0,
  awarded_total DECIMAL(18,4) NOT NULL DEFAULT 0,
  savings_amount DECIMAL(18,4) NOT NULL DEFAULT 0,
  ranking_json TEXT NOT NULL,
  award_json TEXT NOT NULL,
  reasons_json TEXT NOT NULL,
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_price_comparison_key (comparison_key),
  KEY idx_sc_price_comparison_cursor (id),
  KEY idx_sc_price_comparison_rfq (rfq_no, id),
  KEY idx_sc_price_comparison_mode (award_mode, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='price comparison snapshots for M05 F03';
