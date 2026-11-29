-- 103 demand recommendation feedback and finance matching
-- Additive only. No DELETE / TRUNCATE / DROP.

CREATE TABLE IF NOT EXISTS sc_demand_recommendation_event (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  rfq_no VARCHAR(40) NOT NULL,
  supplier_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  event_type VARCHAR(20) NOT NULL COMMENT 'exposure/click/claim/quote/award',
  rank_no INT NOT NULL DEFAULT 0,
  score DECIMAL(6,2) NOT NULL DEFAULT 0,
  actor_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  metadata_json TEXT NOT NULL,
  dedupe_key VARCHAR(160) NOT NULL,
  created_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_demand_rec_event (dedupe_key),
  KEY idx_sc_demand_rec_event_rfq (rfq_no, supplier_id, event_type),
  KEY idx_sc_demand_rec_event_supplier (supplier_id, event_type, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='matching feedback events';

CREATE TABLE IF NOT EXISTS sc_demand_finance_match (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  rfq_no VARCHAR(40) NOT NULL,
  contract_no VARCHAR(40) NOT NULL DEFAULT '',
  order_count INT NOT NULL DEFAULT 0,
  order_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  payment_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  contract_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  demand_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  contract_variance DECIMAL(18,2) NOT NULL DEFAULT 0,
  order_variance DECIMAL(18,2) NOT NULL DEFAULT 0,
  payment_variance DECIMAL(18,2) NOT NULL DEFAULT 0,
  status VARCHAR(20) NOT NULL DEFAULT 'incomplete' COMMENT 'matched/mismatch/incomplete',
  findings_json TEXT NOT NULL,
  matched_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_demand_finance_match (rfq_no),
  KEY idx_sc_demand_finance_match_status (status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='demand finance multi-document matching';
