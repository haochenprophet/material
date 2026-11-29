-- 111 demand collection task
-- Additive only. No DELETE / TRUNCATE / DROP.

CREATE TABLE IF NOT EXISTS sc_demand_collection_task (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  bill_no VARCHAR(40) NOT NULL,
  rfq_no VARCHAR(40) NOT NULL DEFAULT '',
  buyer_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  overdue_days INT NOT NULL DEFAULT 0,
  outstanding DECIMAL(18,2) NOT NULL DEFAULT 0,
  level INT NOT NULL DEFAULT 1 COMMENT '1/2/3 escalation',
  status VARCHAR(20) NOT NULL DEFAULT 'open' COMMENT 'open/contacted/promised/closed',
  assignee_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  promise_date DATE NULL DEFAULT NULL,
  note VARCHAR(500) NOT NULL DEFAULT '',
  last_notified_at DATETIME(3) NULL DEFAULT NULL,
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_demand_collection_bill (bill_no),
  KEY idx_sc_demand_collection_status (status, level, id),
  KEY idx_sc_demand_collection_buyer (buyer_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='demand overdue collection task';
